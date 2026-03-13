<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/AlumnoPortal.php';
require_once __DIR__ . '/../../app/Core/AppLayout.php';

auth_require_login('/dev');
auth_require_module_access('mi_servicio_social', '/dev');

$currentUser = auth_current_user() ?? [
    'name' => 'Alumno',
    'role' => 'ALUMNO',
    'is_superrole' => false,
];

$menu = auth_menu_for_user('/dev', $currentUser);
$homeUrl = auth_home_path_for_user($currentUser);
$alumno = alumno_fetch_context($link, $currentUser);
$semestreActual = (int)($alumno['semestre'] ?? 0);
$semestrePermitido = is_array($alumno) && alumno_semestre_vinculacion_permitido($alumno);

if (!$semestrePermitido) {
    header('Location: /dev/modulos/alumno/vinculacion.php?err=' . urlencode('Servicio Social solo esta disponible para 5 y 6 semestre'));
    exit;
}

$redirectPath = '/dev/modulos/alumno/servicio_social.php';
$okMessage = isset($_GET['ok']) ? trim((string)$_GET['ok']) : null;
$errMessage = isset($_GET['err']) ? trim((string)$_GET['err']) : null;

$requiredTables = [
    'vinc_expedientes',
    'vinc_expediente_servicio_social',
    'vinc_control_documental',
    'vinc_catalogo_documentos',
    'periodos_escolares',
    'vinc_dependencias',
    'vinc_encargados_dependencia',
];

$missingTables = [];
foreach ($requiredTables as $tableName) {
    $escaped = $link->real_escape_string($tableName);
    $exists = $link->query("SHOW TABLES LIKE '{$escaped}'");
    if (!$exists || (int)$exists->num_rows === 0) {
        $missingTables[] = $tableName;
    }
}

$ready = ($missingTables === []);

if ($ready) {
    $colResult = $link->query(
        "SELECT COUNT(*) AS total
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'vinc_encargados_dependencia'
           AND COLUMN_NAME = 'es_firmante'"
    );
    $colRow = $colResult ? $colResult->fetch_assoc() : null;
    $hasFirmanteColumn = (int)($colRow['total'] ?? 0) > 0;

    if (!$hasFirmanteColumn) {
        $missingTables[] = 'vinc_encargados_dependencia.es_firmante';
    }

    $ready = ($missingTables === []);
}

$expediente = null;
$documentos = [];
$dependencias = [];
$firmantesPorDependencia = [];
$periodoVigente = null;
$selectedDependenciaId = 0;
$selectedEncargadoId = 0;
$perfilInicialCompleto = false;
$camposInicialesPendientes = [];

$normalizeField = static function (mixed $value, int $maxLength = 190): string {
    $normalized = trim((string)$value);
    if ($normalized === '') {
        return '';
    }

    if ($maxLength > 0 && strlen($normalized) > $maxLength) {
        $normalized = substr($normalized, 0, $maxLength);
    }

    return $normalized;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ready) {
    if (!$semestrePermitido) {
        header('Location: ' . $redirectPath . '?err=' . urlencode('Solo alumnos de 5 y 6 semestre pueden capturar Servicio Social'));
        exit;
    }

    $action = trim((string)($_POST['action'] ?? ''));

    if ($action === 'guardar_firma') {
        $alumnoId = (int)($alumno['alumno_id'] ?? 0);
        $dependenciaId = (int)($_POST['dependencia_id'] ?? 0);
        $encargadoId = (int)($_POST['encargado_id'] ?? 0);

        if ($alumnoId <= 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo identificar al alumno para guardar la seleccion de firma'));
            exit;
        }

        if ($dependenciaId <= 0 || $encargadoId <= 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Selecciona una dependencia y un encargado de firma'));
            exit;
        }

        $periodoId = alumno_resolve_periodo_id($link, $alumno ?? []);
        if ($periodoId === null || $periodoId <= 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se encontro un periodo escolar vigente para registrar el expediente'));
            exit;
        }

        $stmtDep = $link->prepare('SELECT id FROM vinc_dependencias WHERE id = ? AND activa = 1 LIMIT 1');
        if (!$stmtDep) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo validar la dependencia seleccionada'));
            exit;
        }
        $stmtDep->bind_param('i', $dependenciaId);
        $stmtDep->execute();
        $depResult = $stmtDep->get_result();
        $depRow = $depResult ? $depResult->fetch_assoc() : null;
        $stmtDep->close();

        if (!is_array($depRow)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('La dependencia seleccionada no esta disponible'));
            exit;
        }

        $stmtEnc = $link->prepare(
            'SELECT id
             FROM vinc_encargados_dependencia
             WHERE id = ?
               AND dependencia_id = ?
               AND activo = 1
               AND es_firmante = 1
             LIMIT 1'
        );

        if (!$stmtEnc) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo validar el encargado de firma seleccionado'));
            exit;
        }

        $stmtEnc->bind_param('ii', $encargadoId, $dependenciaId);
        $stmtEnc->execute();
        $encResult = $stmtEnc->get_result();
        $encRow = $encResult ? $encResult->fetch_assoc() : null;
        $stmtEnc->close();

        if (!is_array($encRow)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('El encargado de firma no pertenece a la dependencia seleccionada'));
            exit;
        }

        $tipoTramite = 'SERVICIO_SOCIAL';
        $stmtUpsert = $link->prepare(
            'INSERT INTO vinc_expedientes (
                alumno_id,
                tipo_tramite,
                periodo_id,
                dependencia_id,
                encargado_id
             ) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                dependencia_id = VALUES(dependencia_id),
                encargado_id = VALUES(encargado_id),
                updated_at = CURRENT_TIMESTAMP'
        );

        if (!$stmtUpsert) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar el guardado del encargado de firma'));
            exit;
        }

        $stmtUpsert->bind_param('isiii', $alumnoId, $tipoTramite, $periodoId, $dependenciaId, $encargadoId);
        if (!$stmtUpsert->execute()) {
            $stmtUpsert->close();
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo guardar tu seleccion de dependencia y firma'));
            exit;
        }
        $stmtUpsert->close();

        header('Location: ' . $redirectPath . '?ok=' . urlencode('Seleccion de dependencia y encargado de firma guardada correctamente'));
        exit;
    }

    if ($action === 'guardar_datos_iniciales') {
        $alumnoId = (int)($alumno['alumno_id'] ?? 0);
        if ($alumnoId <= 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo identificar al alumno para guardar los datos iniciales'));
            exit;
        }

        $periodoId = alumno_resolve_periodo_id($link, $alumno ?? []);
        if ($periodoId === null || $periodoId <= 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se encontro un periodo escolar vigente para guardar tus datos'));
            exit;
        }

        $numeroLista = $normalizeField($_POST['numero_lista'] ?? '', 20);
        $creditosAprobados = $normalizeField($_POST['creditos_aprobados'] ?? '', 20);
        $modalidad = $normalizeField($_POST['modalidad'] ?? '', 60);
        $area = $normalizeField($_POST['area'] ?? '', 120);
        $programaNombre = $normalizeField($_POST['programa_nombre'] ?? '', 190);
        $subprogramaNombre = $normalizeField($_POST['subprograma_nombre'] ?? '', 190);
        $actividadBasica = $normalizeField($_POST['actividad_basica'] ?? '', 190);
        $areaDependencia = $normalizeField($_POST['area_dependencia'] ?? '', 190);

        if (
            $numeroLista === ''
            || $modalidad === ''
            || $area === ''
            || $programaNombre === ''
            || $subprogramaNombre === ''
            || $actividadBasica === ''
            || $areaDependencia === ''
        ) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Completa todos los datos iniciales requeridos para continuar'));
            exit;
        }

        $stmtExpediente = $link->prepare(
            'SELECT id, dependencia_id, encargado_id
             FROM vinc_expedientes
             WHERE alumno_id = ?
               AND tipo_tramite = "SERVICIO_SOCIAL"
               AND periodo_id = ?
             LIMIT 1'
        );

        if (!$stmtExpediente) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo validar tu expediente para guardar los datos iniciales'));
            exit;
        }

        $stmtExpediente->bind_param('ii', $alumnoId, $periodoId);
        $stmtExpediente->execute();
        $expResult = $stmtExpediente->get_result();
        $expRow = $expResult ? $expResult->fetch_assoc() : null;
        $stmtExpediente->close();

        if (!is_array($expRow) || (int)($expRow['dependencia_id'] ?? 0) <= 0 || (int)($expRow['encargado_id'] ?? 0) <= 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Primero selecciona tu dependencia y encargado de firma'));
            exit;
        }

        $expedienteId = (int)($expRow['id'] ?? 0);
        if ($expedienteId <= 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo resolver el expediente para actualizar tus datos'));
            exit;
        }

        $stmtUpdateExp = $link->prepare(
            'UPDATE vinc_expedientes
             SET numero_lista = NULLIF(?, ""),
                 creditos_aprobados = NULLIF(?, ""),
                 modalidad = NULLIF(?, ""),
                 area = NULLIF(?, ""),
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = ?
             LIMIT 1'
        );

        if (!$stmtUpdateExp) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar la actualizacion de datos iniciales'));
            exit;
        }

        $stmtUpdateExp->bind_param('ssssi', $numeroLista, $creditosAprobados, $modalidad, $area, $expedienteId);
        if (!$stmtUpdateExp->execute()) {
            $stmtUpdateExp->close();
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudieron guardar los datos iniciales del expediente'));
            exit;
        }
        $stmtUpdateExp->close();

        $stmtServicioSocial = $link->prepare(
            'INSERT INTO vinc_expediente_servicio_social (
                expediente_id,
                programa_nombre,
                subprograma_nombre,
                actividad_basica,
                area_dependencia
             ) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                programa_nombre = VALUES(programa_nombre),
                subprograma_nombre = VALUES(subprograma_nombre),
                actividad_basica = VALUES(actividad_basica),
                area_dependencia = VALUES(area_dependencia),
                updated_at = CURRENT_TIMESTAMP'
        );

        if (!$stmtServicioSocial) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar el guardado de datos de servicio social'));
            exit;
        }

        $stmtServicioSocial->bind_param(
            'issss',
            $expedienteId,
            $programaNombre,
            $subprogramaNombre,
            $actividadBasica,
            $areaDependencia
        );

        if (!$stmtServicioSocial->execute()) {
            $stmtServicioSocial->close();
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudieron guardar los datos especificos de servicio social'));
            exit;
        }
        $stmtServicioSocial->close();

        header('Location: ' . $redirectPath . '?ok=' . urlencode('Datos iniciales de servicio social guardados correctamente'));
        exit;
    }

    header('Location: ' . $redirectPath . '?err=' . urlencode('Accion no reconocida'));
    exit;
}

if ($ready && $semestrePermitido && is_array($alumno) && isset($alumno['alumno_id'])) {
    $alumnoId = (int)$alumno['alumno_id'];

    $periodoVigenteId = alumno_resolve_periodo_id($link, $alumno);
    if ($periodoVigenteId !== null && $periodoVigenteId > 0) {
        $stmtPeriodo = $link->prepare('SELECT id, clave, nombre FROM periodos_escolares WHERE id = ? LIMIT 1');
        if ($stmtPeriodo) {
            $stmtPeriodo->bind_param('i', $periodoVigenteId);
            $stmtPeriodo->execute();
            $periodoResult = $stmtPeriodo->get_result();
            $periodoRow = $periodoResult ? $periodoResult->fetch_assoc() : null;
            if (is_array($periodoRow)) {
                $periodoVigente = $periodoRow;
            }
            $stmtPeriodo->close();
        }
    }

    $depResult = $link->query('SELECT id, nombre FROM vinc_dependencias WHERE activa = 1 ORDER BY nombre ASC');
    if ($depResult) {
        while ($depRow = $depResult->fetch_assoc()) {
            if (is_array($depRow)) {
                $dependencias[] = $depRow;
            }
        }
    }

    $firmantesSql = 'SELECT
                        e.id,
                        e.dependencia_id,
                        e.profesion_siglas,
                        e.nombre,
                        e.cargo,
                        e.es_principal
                     FROM vinc_encargados_dependencia e
                     INNER JOIN vinc_dependencias d ON d.id = e.dependencia_id
                     WHERE e.activo = 1
                       AND e.es_firmante = 1
                       AND d.activa = 1
                     ORDER BY d.nombre ASC, e.es_principal DESC, e.nombre ASC';
    $firmantesResult = $link->query($firmantesSql);
    if ($firmantesResult) {
        while ($firmante = $firmantesResult->fetch_assoc()) {
            if (!is_array($firmante)) {
                continue;
            }

            $dependenciaKey = (string)((int)($firmante['dependencia_id'] ?? 0));
            if ($dependenciaKey === '0') {
                continue;
            }

            $nombreFirmante = trim(implode(' ', array_filter([
                (string)($firmante['profesion_siglas'] ?? ''),
                (string)($firmante['nombre'] ?? ''),
            ])));

            if ($nombreFirmante === '') {
                $nombreFirmante = 'Encargado #' . (int)($firmante['id'] ?? 0);
            }

            $cargoFirmante = trim((string)($firmante['cargo'] ?? ''));
            $displayFirmante = $nombreFirmante;
            if ($cargoFirmante !== '') {
                $displayFirmante .= ' - ' . $cargoFirmante;
            }
            if ((int)($firmante['es_principal'] ?? 0) === 1) {
                $displayFirmante .= ' (Principal)';
            }

            if (!array_key_exists($dependenciaKey, $firmantesPorDependencia)) {
                $firmantesPorDependencia[$dependenciaKey] = [];
            }

            $firmantesPorDependencia[$dependenciaKey][] = [
                'id' => (int)($firmante['id'] ?? 0),
                'display' => $displayFirmante,
            ];
        }
    }

    $stmtExp = $link->prepare(
        'SELECT
            ve.id,
            ve.estatus,
            ve.periodo_id,
            ve.dependencia_id,
            ve.encargado_id,
            ve.numero_lista,
            ve.creditos_aprobados,
            ve.modalidad,
            ve.area,
            pe.clave AS periodo_clave,
            vd.nombre AS dependencia_nombre,
            CONCAT_WS(" ", ved.profesion_siglas, ved.nombre) AS encargado_nombre,
            ss.programa_nombre,
            ss.subprograma_nombre,
            ss.actividad_basica,
            ss.area_dependencia,
            ss.periodo_inicio,
            ss.periodo_fin
         FROM vinc_expedientes ve
         INNER JOIN periodos_escolares pe ON pe.id = ve.periodo_id
         INNER JOIN vinc_dependencias vd ON vd.id = ve.dependencia_id
         LEFT JOIN vinc_encargados_dependencia ved ON ved.id = ve.encargado_id
         LEFT JOIN vinc_expediente_servicio_social ss ON ss.expediente_id = ve.id
         WHERE ve.alumno_id = ?
           AND ve.tipo_tramite = "SERVICIO_SOCIAL"
                 ORDER BY (ve.periodo_id = ?) DESC, ve.created_at DESC
         LIMIT 1'
    );

    if ($stmtExp) {
                $periodoVigenteIdForOrder = (int)($periodoVigente['id'] ?? 0);
                $stmtExp->bind_param('ii', $alumnoId, $periodoVigenteIdForOrder);
        $stmtExp->execute();
        $resultExp = $stmtExp->get_result();
        if ($resultExp) {
            $rowExp = $resultExp->fetch_assoc();
            if (is_array($rowExp)) {
                $expediente = $rowExp;
            }
        }
        $stmtExp->close();
    }

    if (is_array($expediente)) {
        $selectedDependenciaId = (int)($expediente['dependencia_id'] ?? 0);
        $selectedEncargadoId = (int)($expediente['encargado_id'] ?? 0);
    }

    if ($selectedDependenciaId <= 0 && $dependencias !== []) {
        foreach ($dependencias as $dep) {
            $depId = (int)($dep['id'] ?? 0);
            $depKey = (string)$depId;
            if ($depId > 0 && isset($firmantesPorDependencia[$depKey]) && $firmantesPorDependencia[$depKey] !== []) {
                $selectedDependenciaId = $depId;
                break;
            }
        }

        if ($selectedDependenciaId <= 0) {
            $selectedDependenciaId = (int)($dependencias[0]['id'] ?? 0);
        }
    }

    if (is_array($expediente) && isset($expediente['id'])) {
        $expedienteId = (int)$expediente['id'];

        $stmtDocs = $link->prepare(
            'SELECT
                d.codigo,
                d.nombre,
                d.orden_visual,
                d.requiere_periodo,
                COALESCE(c.estatus, "PENDIENTE") AS estatus,
                c.fecha_entrega,
                c.horas_reportadas,
                c.observaciones
             FROM vinc_catalogo_documentos d
             LEFT JOIN vinc_control_documental c
               ON c.documento_id = d.id
              AND c.expediente_id = ?
             WHERE d.tipo_tramite = "SERVICIO_SOCIAL"
               AND d.activo = 1
             ORDER BY d.orden_visual ASC'
        );

        if ($stmtDocs) {
            $stmtDocs->bind_param('i', $expedienteId);
            $stmtDocs->execute();
            $resultDocs = $stmtDocs->get_result();
            if ($resultDocs) {
                while ($row = $resultDocs->fetch_assoc()) {
                    if (is_array($row)) {
                        $documentos[] = $row;
                    }
                }
            }
            $stmtDocs->close();
        }
    }
}

if (is_array($expediente)) {
    $requiredInitialFields = [
        'dependencia_id' => (int)($expediente['dependencia_id'] ?? 0) > 0,
        'encargado_id' => (int)($expediente['encargado_id'] ?? 0) > 0,
        'numero_lista' => trim((string)($expediente['numero_lista'] ?? '')) !== '',
        'modalidad' => trim((string)($expediente['modalidad'] ?? '')) !== '',
        'area' => trim((string)($expediente['area'] ?? '')) !== '',
        'programa_nombre' => trim((string)($expediente['programa_nombre'] ?? '')) !== '',
        'subprograma_nombre' => trim((string)($expediente['subprograma_nombre'] ?? '')) !== '',
        'actividad_basica' => trim((string)($expediente['actividad_basica'] ?? '')) !== '',
        'area_dependencia' => trim((string)($expediente['area_dependencia'] ?? '')) !== '',
    ];

    $perfilInicialCompleto = true;
    foreach ($requiredInitialFields as $fieldName => $isFilled) {
        if (!$isFilled) {
            $perfilInicialCompleto = false;
            $camposInicialesPendientes[] = $fieldName;
        }
    }
}

$statusClass = static function (string $status): string {
    return match ($status) {
        'VALIDADO', 'CERRADO', 'ENTREGADO' => 'success',
        'EN_REVISION', 'PENDIENTE' => 'warning',
        default => 'danger',
    };
};

ob_start();
?>
<?php if ($okMessage !== null && $okMessage !== ''): ?>
    <div class="alert alert-success reveal" role="alert">
        <?php echo htmlspecialchars($okMessage); ?>
    </div>
<?php endif; ?>

<?php if ($errMessage !== null && $errMessage !== ''): ?>
    <div class="alert alert-warning reveal" role="alert">
        <?php echo htmlspecialchars($errMessage); ?>
    </div>
<?php endif; ?>

<?php if (!$ready): ?>
    <div class="alert alert-warning reveal" role="alert">
        Servicio social estara disponible cuando se aplique la Fase 1 de vinculacion.
    </div>
<?php endif; ?>

<?php if ($ready && !$semestrePermitido): ?>
    <div class="alert alert-warning reveal" role="alert">
        Solo alumnos de 5 y 6 semestre tienen acceso a Servicio Social.
        Semestre actual detectado: <strong><?php echo $semestreActual > 0 ? $semestreActual : 'No disponible'; ?></strong>.
    </div>
<?php endif; ?>

<div class="card card-institucional reveal mb-3">
    <div class="card-body d-flex flex-wrap justify-content-between gap-2">
        <div>
            <h5 class="mb-1">Mi Servicio Social</h5>
            <p class="mb-0 text-muted">Resumen de expediente y avance documental.</p>
        </div>
        <div>
            <a class="btn btn-outline-brand" href="/dev/modulos/alumno/vinculacion.php">Volver a vinculacion</a>
        </div>
    </div>
</div>

<div class="card card-institucional reveal mb-3">
    <div class="card-header">Paso 1: Selecciona dependencia y encargado de firma</div>
    <div class="card-body">
        <?php if (!$ready): ?>
            <p class="text-muted mb-0">Pendiente de migracion.</p>
        <?php elseif (!$semestrePermitido): ?>
            <p class="text-muted mb-0">Acceso bloqueado por semestre. Este paso se habilita en 5 y 6 semestre.</p>
        <?php elseif ($dependencias === []): ?>
            <p class="text-muted mb-0">No hay dependencias activas disponibles.</p>
        <?php elseif ($firmantesPorDependencia === []): ?>
            <p class="text-muted mb-0">No hay encargados de firma activos para seleccionar.</p>
        <?php else: ?>
            <p class="text-muted mb-2">Primero guarda tu dependencia y encargado de firma para continuar con la captura inicial.</p>
            <?php if (is_array($periodoVigente)): ?>
                <p class="text-muted small mb-2">
                    Periodo vigente: <strong>
                        <?php
                        $periodoDesc = trim((string)($periodoVigente['clave'] ?? '') . ' - ' . (string)($periodoVigente['nombre'] ?? ''));
                        echo htmlspecialchars($periodoDesc !== '' ? $periodoDesc : (string)($periodoVigente['id'] ?? ''));
                        ?>
                    </strong>
                </p>
            <?php endif; ?>

            <form class="row g-2" method="POST">
                <input type="hidden" name="action" value="guardar_firma">
                <div class="col-12 col-md-6">
                    <label class="form-label" for="ss-dependencia-id">Dependencia</label>
                    <select class="form-select" name="dependencia_id" id="ss-dependencia-id" required>
                        <option value="">Selecciona dependencia</option>
                        <?php foreach ($dependencias as $dep): ?>
                            <?php $depId = (int)($dep['id'] ?? 0); ?>
                            <option value="<?php echo $depId; ?>" <?php echo ($depId === $selectedDependenciaId) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars((string)($dep['nombre'] ?? '')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label" for="ss-encargado-id">Encargado de firma</label>
                    <select class="form-select" name="encargado_id" id="ss-encargado-id" data-selected="<?php echo $selectedEncargadoId; ?>" required>
                        <option value="">Selecciona encargado de firma</option>
                    </select>
                    <small class="text-muted">Si el encargado principal tambien firma, puedes seleccionarlo aqui.</small>
                </div>
                <div class="col-12 d-flex justify-content-end mt-2">
                    <button class="btn btn-brand" type="submit">Guardar seleccion</button>
                </div>
            </form>

            <script>
            (() => {
                const depSelect = document.getElementById('ss-dependencia-id');
                const encSelect = document.getElementById('ss-encargado-id');
                if (!depSelect || !encSelect) {
                    return;
                }

                const firmantesPorDependencia = <?php echo json_encode($firmantesPorDependencia, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
                let selectedEncargado = Number(encSelect.dataset.selected || 0);

                const renderEncargados = () => {
                    const dependenciaId = depSelect.value;
                    const firmantes = Object.prototype.hasOwnProperty.call(firmantesPorDependencia, dependenciaId)
                        ? firmantesPorDependencia[dependenciaId]
                        : [];

                    encSelect.innerHTML = '';

                    const placeholder = document.createElement('option');
                    placeholder.value = '';
                    placeholder.textContent = firmantes.length > 0
                        ? 'Selecciona encargado de firma'
                        : 'Sin encargados de firma disponibles';
                    encSelect.appendChild(placeholder);

                    let selectedFound = false;
                    firmantes.forEach((firmante) => {
                        const option = document.createElement('option');
                        option.value = String(firmante.id || '');
                        option.textContent = String(firmante.display || 'Encargado de firma');

                        if (selectedEncargado > 0 && Number(firmante.id) === selectedEncargado) {
                            option.selected = true;
                            selectedFound = true;
                        }

                        encSelect.appendChild(option);
                    });

                    if (!selectedFound) {
                        selectedEncargado = 0;
                    }
                };

                depSelect.addEventListener('change', () => {
                    selectedEncargado = 0;
                    renderEncargados();
                });

                renderEncargados();
            })();
            </script>
        <?php endif; ?>
    </div>
</div>

<div class="card card-institucional reveal mb-3">
    <div class="card-header">Paso 2: Completa tus datos iniciales</div>
    <div class="card-body">
        <?php if (!$ready): ?>
            <p class="text-muted mb-0">Pendiente de migracion.</p>
        <?php elseif (!$semestrePermitido): ?>
            <p class="text-muted mb-0">Acceso bloqueado por semestre. Este paso se habilita en 5 y 6 semestre.</p>
        <?php elseif (!is_array($expediente)): ?>
            <p class="text-muted mb-0">Primero guarda tu dependencia y encargado de firma para crear el expediente del periodo actual.</p>
        <?php elseif ((int)($expediente['dependencia_id'] ?? 0) <= 0 || (int)($expediente['encargado_id'] ?? 0) <= 0): ?>
            <p class="text-muted mb-0">Necesitas seleccionar dependencia y encargado de firma antes de capturar datos iniciales.</p>
        <?php else: ?>
            <?php if ($perfilInicialCompleto): ?>
                <div class="alert alert-success mb-3" role="alert">
                    Tus datos iniciales estan completos. Ya puedes pasar al Paso 3 para generar documentos.
                </div>
            <?php else: ?>
                <?php
                $fieldLabels = [
                    'dependencia_id' => 'Dependencia',
                    'encargado_id' => 'Encargado de firma',
                    'numero_lista' => 'Numero de lista',
                    'modalidad' => 'Modalidad',
                    'area' => 'Area',
                    'programa_nombre' => 'Programa',
                    'subprograma_nombre' => 'Subprograma',
                    'actividad_basica' => 'Actividad basica',
                    'area_dependencia' => 'Area en la dependencia',
                ];
                $missingLabels = [];
                foreach ($camposInicialesPendientes as $pendingField) {
                    if (isset($fieldLabels[$pendingField])) {
                        $missingLabels[] = $fieldLabels[$pendingField];
                    }
                }
                ?>
                <div class="alert alert-warning mb-3" role="alert">
                    Te faltan campos por completar: <strong><?php echo htmlspecialchars(implode(', ', $missingLabels)); ?></strong>.
                </div>
            <?php endif; ?>

            <?php
            $modalidadValue = trim((string)($expediente['modalidad'] ?? ''));
            $areaValue = trim((string)($expediente['area'] ?? ''));
            $allowedModalidades = ['INDIVIDUAL', 'GRUPAL', 'OTRO'];
            $allowedAreas = ['RURAL', 'URBANA', 'SEMIURBANA'];
            ?>

            <form class="row g-2" method="POST">
                <input type="hidden" name="action" value="guardar_datos_iniciales">

                <div class="col-12 col-md-3">
                    <label class="form-label" for="ss-numero-lista">Numero de lista</label>
                    <input
                        class="form-control"
                        id="ss-numero-lista"
                        type="text"
                        name="numero_lista"
                        maxlength="20"
                        required
                        value="<?php echo htmlspecialchars((string)($expediente['numero_lista'] ?? '')); ?>"
                    >
                </div>

                <div class="col-12 col-md-3">
                    <label class="form-label" for="ss-creditos">Creditos aprobados (%)</label>
                    <input
                        class="form-control"
                        id="ss-creditos"
                        type="text"
                        name="creditos_aprobados"
                        maxlength="20"
                        value="<?php echo htmlspecialchars((string)($expediente['creditos_aprobados'] ?? '')); ?>"
                        placeholder="Ej. 70%"
                    >
                </div>

                <div class="col-12 col-md-3">
                    <label class="form-label" for="ss-modalidad">Modalidad</label>
                    <select class="form-select" id="ss-modalidad" name="modalidad" required>
                        <option value="">Selecciona modalidad</option>
                        <?php foreach ($allowedModalidades as $modalidadOption): ?>
                            <option value="<?php echo htmlspecialchars($modalidadOption); ?>" <?php echo strtoupper($modalidadValue) === $modalidadOption ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($modalidadOption); ?>
                            </option>
                        <?php endforeach; ?>
                        <?php if ($modalidadValue !== '' && !in_array(strtoupper($modalidadValue), $allowedModalidades, true)): ?>
                            <option value="<?php echo htmlspecialchars($modalidadValue); ?>" selected>
                                <?php echo htmlspecialchars(strtoupper($modalidadValue)); ?>
                            </option>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="col-12 col-md-3">
                    <label class="form-label" for="ss-area">Area</label>
                    <select class="form-select" id="ss-area" name="area" required>
                        <option value="">Selecciona area</option>
                        <?php foreach ($allowedAreas as $areaOption): ?>
                            <option value="<?php echo htmlspecialchars($areaOption); ?>" <?php echo strtoupper($areaValue) === $areaOption ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($areaOption); ?>
                            </option>
                        <?php endforeach; ?>
                        <?php if ($areaValue !== '' && !in_array(strtoupper($areaValue), $allowedAreas, true)): ?>
                            <option value="<?php echo htmlspecialchars($areaValue); ?>" selected>
                                <?php echo htmlspecialchars(strtoupper($areaValue)); ?>
                            </option>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label" for="ss-subprograma">Subprograma</label>
                    <input
                        class="form-control"
                        id="ss-subprograma"
                        type="text"
                        name="subprograma_nombre"
                        maxlength="190"
                        required
                        value="<?php echo htmlspecialchars((string)($expediente['subprograma_nombre'] ?? '')); ?>"
                    >
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label" for="ss-programa">Programa</label>
                    <input
                        class="form-control"
                        id="ss-programa"
                        type="text"
                        name="programa_nombre"
                        maxlength="190"
                        required
                        value="<?php echo htmlspecialchars((string)($expediente['programa_nombre'] ?? '')); ?>"
                    >
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label" for="ss-area-dependencia">Area en la dependencia</label>
                    <input
                        class="form-control"
                        id="ss-area-dependencia"
                        type="text"
                        name="area_dependencia"
                        maxlength="190"
                        required
                        value="<?php echo htmlspecialchars((string)($expediente['area_dependencia'] ?? '')); ?>"
                    >
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label" for="ss-actividad-basica">Actividad basica</label>
                    <input
                        class="form-control"
                        id="ss-actividad-basica"
                        type="text"
                        name="actividad_basica"
                        maxlength="190"
                        required
                        value="<?php echo htmlspecialchars((string)($expediente['actividad_basica'] ?? '')); ?>"
                    >
                </div>

                <div class="col-12 d-flex justify-content-end mt-2">
                    <button class="btn btn-brand" type="submit">Guardar datos iniciales</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="card card-institucional reveal mb-3">
    <div class="card-header">Paso 3: Genera tu documentacion</div>
    <div class="card-body">
        <?php if (!$ready): ?>
            <p class="text-muted mb-0">Pendiente de migracion.</p>
        <?php elseif (!$semestrePermitido): ?>
            <p class="text-muted mb-0">Acceso bloqueado por semestre. Este paso se habilita en 5 y 6 semestre.</p>
        <?php elseif (!$perfilInicialCompleto): ?>
            <p class="text-muted mb-0">Completa primero el Paso 1 y Paso 2 para habilitar la generacion de documentos.</p>
        <?php elseif ($documentos === []): ?>
            <p class="text-muted mb-0">No hay documentos activos configurados para este tramite.</p>
        <?php else: ?>
            <p class="text-muted mb-3">Tus datos iniciales estan completos. Ya puedes generar e imprimir tus formatos.</p>
            <div class="row g-2">
                <?php foreach ($documentos as $doc): ?>
                    <?php
                    $docCodigo = (string)($doc['codigo'] ?? '');
                    $docNombre = (string)($doc['nombre'] ?? 'Documento');
                    $docUrl = '/dev/modulos/alumno/documento_vinculacion.php?tramite=SERVICIO_SOCIAL&codigo=' . rawurlencode($docCodigo);
                    ?>
                    <div class="col-12 col-md-6 col-xl-4">
                        <div class="border rounded p-3 h-100 d-flex flex-column">
                            <div class="fw-semibold mb-1"><?php echo htmlspecialchars($docNombre); ?></div>
                            <div class="text-muted small mb-3">
                                <?php echo htmlspecialchars($docCodigo); ?>
                                <?php if ((int)($doc['requiere_periodo'] ?? 0) === 1): ?>
                                    | Requiere periodo de reporte
                                <?php endif; ?>
                            </div>
                            <a class="btn btn-brand btn-sm mt-auto" href="<?php echo htmlspecialchars($docUrl); ?>" target="_blank" rel="noopener">Generar documento</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="card card-institucional reveal mb-3">
    <div class="card-header">Expediente activo</div>
    <div class="card-body">
        <?php if (!$ready): ?>
            <p class="text-muted mb-0">Pendiente de migracion.</p>
        <?php elseif (!$semestrePermitido): ?>
            <p class="text-muted mb-0">Sin acceso por semestre.</p>
        <?php elseif (!is_array($expediente)): ?>
            <p class="text-muted mb-0">No tienes expediente de servicio social registrado para el periodo actual.</p>
        <?php else: ?>
            <?php $estatus = strtoupper((string)($expediente['estatus'] ?? 'CAPTURADO')); ?>
            <div class="row g-3">
                <div class="col-12 col-md-3"><strong>Periodo:</strong> <?php echo htmlspecialchars((string)($expediente['periodo_clave'] ?? '')); ?></div>
                <div class="col-12 col-md-3"><strong>Dependencia:</strong> <?php echo htmlspecialchars((string)($expediente['dependencia_nombre'] ?? '')); ?></div>
                <div class="col-12 col-md-3"><strong>Encargado:</strong> <?php echo htmlspecialchars((string)($expediente['encargado_nombre'] ?? 'No asignado')); ?></div>
                <div class="col-12 col-md-3">
                    <strong>Estatus:</strong>
                    <span class="status-pill <?php echo htmlspecialchars($statusClass($estatus)); ?>"><?php echo htmlspecialchars($estatus); ?></span>
                </div>
                <div class="col-12 col-md-3"><strong>No. lista:</strong> <?php echo htmlspecialchars((string)($expediente['numero_lista'] ?? '')); ?></div>
                <div class="col-12 col-md-3"><strong>Creditos:</strong> <?php echo htmlspecialchars((string)($expediente['creditos_aprobados'] ?? '')); ?></div>
                <div class="col-12 col-md-3"><strong>Programa:</strong> <?php echo htmlspecialchars((string)($expediente['programa_nombre'] ?? '')); ?></div>
                <div class="col-12 col-md-3"><strong>Subprograma:</strong> <?php echo htmlspecialchars((string)($expediente['subprograma_nombre'] ?? '')); ?></div>
                <div class="col-12 col-md-3"><strong>Actividad:</strong> <?php echo htmlspecialchars((string)($expediente['actividad_basica'] ?? '')); ?></div>
                <div class="col-12 col-md-3"><strong>Area dependencia:</strong> <?php echo htmlspecialchars((string)($expediente['area_dependencia'] ?? '')); ?></div>
                <div class="col-12 col-md-3"><strong>Inicio:</strong> <?php echo htmlspecialchars((string)($expediente['periodo_inicio'] ?? '')); ?></div>
                <div class="col-12 col-md-3"><strong>Fin:</strong> <?php echo htmlspecialchars((string)($expediente['periodo_fin'] ?? '')); ?></div>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="card card-institucional reveal">
    <div class="card-header">Control de documentos</div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-institucional mb-0">
                <thead>
                    <tr>
                        <th>Codigo</th>
                        <th>Documento</th>
                        <th>Estatus</th>
                        <th>Entrega</th>
                        <th>Horas</th>
                        <th>Observaciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$ready): ?>
                        <tr><td colspan="6" class="text-center text-muted py-3">Pendiente de migracion</td></tr>
                    <?php elseif (!$semestrePermitido): ?>
                        <tr><td colspan="6" class="text-center text-muted py-3">Sin acceso por semestre</td></tr>
                    <?php elseif ($documentos === []): ?>
                        <tr><td colspan="6" class="text-center text-muted py-3">Sin documentos registrados para este expediente</td></tr>
                    <?php else: ?>
                        <?php foreach ($documentos as $row): ?>
                            <?php $estatus = strtoupper((string)($row['estatus'] ?? 'PENDIENTE')); ?>
                            <tr>
                                <td><?php echo htmlspecialchars((string)($row['codigo'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['nombre'] ?? '')); ?></td>
                                <td><span class="status-pill <?php echo htmlspecialchars($statusClass($estatus)); ?>"><?php echo htmlspecialchars($estatus); ?></span></td>
                                <td><?php echo htmlspecialchars((string)($row['fecha_entrega'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['horas_reportadas'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['observaciones'] ?? '')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php
$contentHtml = (string)ob_get_clean();

render_app_layout([
    'pageTitle' => 'Mi Servicio Social',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'mi_servicio_social',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio'],
        ['label' => 'Mi vinculacion'],
        ['label' => 'Servicio social'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
