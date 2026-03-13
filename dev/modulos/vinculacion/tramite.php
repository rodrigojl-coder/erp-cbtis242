<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/AppLayout.php';
require_once __DIR__ . '/menu.php';

auth_require_login('/dev');
auth_require_module_access('vinculacion', '/dev');

$currentUser = auth_current_user() ?? [
    'name' => 'Usuario',
    'role' => 'VINCULACION',
    'is_superrole' => false,
];

$menu = auth_menu_for_user('/dev', $currentUser);
$moduleMenu = vinculacion_module_menu();
$homeUrl = auth_home_path_for_user($currentUser);

$tipoTramite = defined('VINC_TIPO_TRAMITE') ? (string)constant('VINC_TIPO_TRAMITE') : 'SERVICIO_SOCIAL';
if (!in_array($tipoTramite, ['SERVICIO_SOCIAL', 'PRACTICAS_PROFESIONALES'], true)) {
    $tipoTramite = 'SERVICIO_SOCIAL';
}

$tipoLabelMap = [
    'SERVICIO_SOCIAL' => 'Servicio Social',
    'PRACTICAS_PROFESIONALES' => 'Practicas Profesionales',
];
$tipoLabel = $tipoLabelMap[$tipoTramite];

$activeMenu = defined('VINC_ACTIVE_MENU') ? (string)constant('VINC_ACTIVE_MENU') : 'vinc_servicio_social';
$pageTitle = defined('VINC_PAGE_TITLE') ? (string)constant('VINC_PAGE_TITLE') : $tipoLabel;
$redirectPath = '/dev/modulos/vinculacion/' . (($tipoTramite === 'SERVICIO_SOCIAL') ? 'servicio_social.php' : 'practicas_profesionales.php');

$okMessage = isset($_GET['ok']) ? trim((string)$_GET['ok']) : null;
$errMessage = isset($_GET['err']) ? trim((string)$_GET['err']) : null;

$requiredTables = [
    'vinc_catalogo_documentos',
    'vinc_documentos_reglas',
    'periodos_escolares',
    'membretadas',
    'vinc_expedientes',
    'vinc_control_documental',
    'alumnos',
    'personas',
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

$isValidDate = static function (string $value): bool {
    if ($value === '') {
        return false;
    }

    $date = DateTime::createFromFormat('Y-m-d', $value);
    return $date instanceof DateTime && $date->format('Y-m-d') === $value;
};

$toNull = static function (string $value): ?string {
    $value = trim($value);
    return $value === '' ? null : $value;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ready) {
    $action = trim((string)($_POST['action'] ?? ''));

    if ($action === 'guardar_regla') {
        $documentoId = (int)($_POST['documento_id'] ?? 0);
        $periodoId = (int)($_POST['periodo_id'] ?? 0);
        $fechaDocumento = trim((string)($_POST['fecha_documento'] ?? ''));
        $periodoInicioRaw = trim((string)($_POST['periodo_inicio'] ?? ''));
        $periodoFinRaw = trim((string)($_POST['periodo_fin'] ?? ''));
        $membreteId = (int)($_POST['membrete_id'] ?? 0);
        $activa = isset($_POST['activa']) ? 1 : 0;

        if ($documentoId <= 0 || $periodoId <= 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Selecciona documento y periodo para guardar la configuracion'));
            exit;
        }

        if (!$isValidDate($fechaDocumento)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Captura una fecha de documento valida (AAAA-MM-DD)'));
            exit;
        }

        $docIdEsc = (int)$documentoId;
        $tipoEsc = $link->real_escape_string($tipoTramite);
        $docResult = $link->query(
            "SELECT id, nombre, requiere_periodo
             FROM vinc_catalogo_documentos
             WHERE id = {$docIdEsc} AND tipo_tramite = '{$tipoEsc}'
             LIMIT 1"
        );
        $docRow = $docResult ? $docResult->fetch_assoc() : null;

        if (!is_array($docRow)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('El documento no corresponde al tramite seleccionado'));
            exit;
        }

        $requierePeriodo = ((int)($docRow['requiere_periodo'] ?? 0) === 1);

        if ($periodoInicioRaw !== '' && !$isValidDate($periodoInicioRaw)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Fecha de inicio de reporte invalida'));
            exit;
        }

        if ($periodoFinRaw !== '' && !$isValidDate($periodoFinRaw)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Fecha de fin de reporte invalida'));
            exit;
        }

        if ($requierePeriodo && ($periodoInicioRaw === '' || $periodoFinRaw === '')) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Los reportes requieren fecha de inicio y fin'));
            exit;
        }

        if ($periodoInicioRaw !== '' && $periodoFinRaw !== '' && strcmp($periodoFinRaw, $periodoInicioRaw) < 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('La fecha de fin no puede ser menor a la fecha de inicio'));
            exit;
        }

        $periodoResult = $link->query('SELECT id FROM periodos_escolares WHERE id = ' . (int)$periodoId . ' LIMIT 1');
        $periodoRow = $periodoResult ? $periodoResult->fetch_assoc() : null;

        if (!is_array($periodoRow)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('El periodo seleccionado no existe'));
            exit;
        }

        if ($membreteId > 0) {
            $membreteResult = $link->query('SELECT id FROM membretadas WHERE id = ' . (int)$membreteId . ' AND activa = 1 LIMIT 1');
            $membreteRow = $membreteResult ? $membreteResult->fetch_assoc() : null;

            if (!is_array($membreteRow)) {
                header('Location: ' . $redirectPath . '?err=' . urlencode('Selecciona una hoja membretada activa'));
                exit;
            }
        }

        $periodoInicio = $requierePeriodo ? $toNull($periodoInicioRaw) : null;
        $periodoFin = $requierePeriodo ? $toNull($periodoFinRaw) : null;

        $stmtRegla = $link->prepare(
            'INSERT INTO vinc_documentos_reglas (
                documento_id,
                periodo_id,
                fecha_documento,
                periodo_inicio,
                periodo_fin,
                membrete_id,
                activa
             ) VALUES (?, ?, ?, ?, ?, NULLIF(?, 0), ?)
             ON DUPLICATE KEY UPDATE
                fecha_documento = VALUES(fecha_documento),
                periodo_inicio = VALUES(periodo_inicio),
                periodo_fin = VALUES(periodo_fin),
                membrete_id = VALUES(membrete_id),
                activa = VALUES(activa),
                updated_at = CURRENT_TIMESTAMP'
        );

        if (!$stmtRegla) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar el guardado de reglas'));
            exit;
        }

        $stmtRegla->bind_param(
            'iisssii',
            $documentoId,
            $periodoId,
            $fechaDocumento,
            $periodoInicio,
            $periodoFin,
            $membreteId,
            $activa
        );

        if (!$stmtRegla->execute()) {
            $stmtRegla->close();
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo guardar la configuracion del documento'));
            exit;
        }

        $stmtRegla->close();
        header('Location: ' . $redirectPath . '?ok=' . urlencode('Configuracion guardada correctamente'));
        exit;
    }

    if ($action === 'cambiar_estado_regla') {
        $reglaId = (int)($_POST['regla_id'] ?? 0);
        $nuevoEstado = isset($_POST['nuevo_estado']) ? (int)$_POST['nuevo_estado'] : -1;

        if ($reglaId <= 0 || ($nuevoEstado !== 0 && $nuevoEstado !== 1)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Solicitud invalida para cambio de estatus'));
            exit;
        }

        $stmtEstado = $link->prepare(
            'UPDATE vinc_documentos_reglas dr
             INNER JOIN vinc_catalogo_documentos cd ON cd.id = dr.documento_id
             SET dr.activa = ?
             WHERE dr.id = ?
               AND cd.tipo_tramite = ?
             LIMIT 1'
        );

        if (!$stmtEstado) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar el cambio de estatus'));
            exit;
        }

        $stmtEstado->bind_param('iis', $nuevoEstado, $reglaId, $tipoTramite);
        $ok = $stmtEstado->execute();
        $stmtEstado->close();

        if (!$ok) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo actualizar el estatus de la regla'));
            exit;
        }

        $msg = ($nuevoEstado === 1) ? 'Regla activada' : 'Regla inactivada';
        header('Location: ' . $redirectPath . '?ok=' . urlencode($msg));
        exit;
    }

    header('Location: ' . $redirectPath . '?err=' . urlencode('Accion no reconocida'));
    exit;
}

$tipoSql = $link->real_escape_string($tipoTramite);
$stats = [
    'documentos_activos' => 0,
    'reglas_activas' => 0,
    'expedientes_abiertos' => 0,
    'documentos_pendientes' => 0,
];

$documentos = [];
$periodos = [];
$membretadas = [];
$reglas = [];
$expedientes = [];
$controles = [];

if ($ready) {
    $statsQueries = [
        'documentos_activos' => "SELECT COUNT(*) AS total FROM vinc_catalogo_documentos WHERE tipo_tramite = '{$tipoSql}' AND activo = 1",
        'reglas_activas' => "SELECT COUNT(*) AS total FROM vinc_documentos_reglas dr INNER JOIN vinc_catalogo_documentos cd ON cd.id = dr.documento_id WHERE cd.tipo_tramite = '{$tipoSql}' AND dr.activa = 1",
        'expedientes_abiertos' => "SELECT COUNT(*) AS total FROM vinc_expedientes WHERE tipo_tramite = '{$tipoSql}' AND estatus <> 'CERRADO'",
        'documentos_pendientes' => "SELECT COUNT(*) AS total FROM vinc_control_documental vcd INNER JOIN vinc_expedientes ve ON ve.id = vcd.expediente_id WHERE ve.tipo_tramite = '{$tipoSql}' AND vcd.estatus = 'PENDIENTE'",
    ];

    foreach ($statsQueries as $key => $sql) {
        $result = $link->query($sql);
        if ($result) {
            $row = $result->fetch_assoc();
            $stats[$key] = (int)($row['total'] ?? 0);
        }
    }

    $documentosSql = "SELECT
                        id,
                        codigo,
                        nombre,
                        papel_id_legacy,
                        requiere_periodo,
                        orden_visual,
                        activo
                      FROM vinc_catalogo_documentos
                      WHERE tipo_tramite = '{$tipoSql}'
                      ORDER BY orden_visual ASC, nombre ASC";

    $documentosResult = $link->query($documentosSql);
    if ($documentosResult) {
        while ($row = $documentosResult->fetch_assoc()) {
            if (is_array($row)) {
                $documentos[] = $row;
            }
        }
    }

    $periodosResult = $link->query('SELECT id, clave, nombre, fecha_inicio, fecha_fin, estado FROM periodos_escolares ORDER BY fecha_inicio DESC LIMIT 30');
    if ($periodosResult) {
        while ($row = $periodosResult->fetch_assoc()) {
            if (is_array($row)) {
                $periodos[] = $row;
            }
        }
    }

    $membretadasResult = $link->query('SELECT id, nombre, anio, orientacion, es_vigente, activa FROM membretadas WHERE activa = 1 ORDER BY es_vigente DESC, anio DESC, id DESC LIMIT 80');
    if ($membretadasResult) {
        while ($row = $membretadasResult->fetch_assoc()) {
            if (is_array($row)) {
                $membretadas[] = $row;
            }
        }
    }

    $reglasSql = "SELECT
                    dr.id,
                    cd.codigo,
                    cd.nombre,
                    cd.requiere_periodo,
                    pe.clave AS periodo_clave,
                    pe.nombre AS periodo_nombre,
                    dr.fecha_documento,
                    dr.periodo_inicio,
                    dr.periodo_fin,
                    dr.activa,
                    m.nombre AS membrete_nombre,
                    m.anio AS membrete_anio,
                    m.orientacion AS membrete_orientacion
                  FROM vinc_documentos_reglas dr
                  INNER JOIN vinc_catalogo_documentos cd ON cd.id = dr.documento_id
                  INNER JOIN periodos_escolares pe ON pe.id = dr.periodo_id
                  LEFT JOIN membretadas m ON m.id = dr.membrete_id
                  WHERE cd.tipo_tramite = '{$tipoSql}'
                  ORDER BY pe.fecha_inicio DESC, cd.orden_visual ASC
                  LIMIT 350";

    $reglasResult = $link->query($reglasSql);
    if ($reglasResult) {
        while ($row = $reglasResult->fetch_assoc()) {
            if (is_array($row)) {
                $reglas[] = $row;
            }
        }
    }

    $expedientesSql = "SELECT
                            ve.id,
                            ve.estatus,
                            ve.numero_lista,
                            ve.creditos_aprobados,
                            ve.modalidad,
                            ve.area,
                            a.no_control,
                            p.curp,
                            p.nombre,
                            p.apellido_paterno,
                            p.apellido_materno,
                            pe.clave AS periodo_clave,
                            vd.nombre AS dependencia_nombre,
                            CONCAT_WS(' ', ved.profesion_siglas, ved.nombre) AS encargado_nombre
                        FROM vinc_expedientes ve
                        INNER JOIN alumnos a ON a.id = ve.alumno_id
                        INNER JOIN personas p ON p.id = a.persona_id
                        INNER JOIN periodos_escolares pe ON pe.id = ve.periodo_id
                        INNER JOIN vinc_dependencias vd ON vd.id = ve.dependencia_id
                        LEFT JOIN vinc_encargados_dependencia ved ON ved.id = ve.encargado_id
                        WHERE ve.tipo_tramite = '{$tipoSql}'
                        ORDER BY ve.created_at DESC
                        LIMIT 260";

    $expedientesResult = $link->query($expedientesSql);
    if ($expedientesResult) {
        while ($row = $expedientesResult->fetch_assoc()) {
            if (is_array($row)) {
                $expedientes[] = $row;
            }
        }
    }

    $controlesSql = "SELECT
                        vcd.id,
                        vcd.estatus,
                        vcd.fecha_entrega,
                        vcd.horas_reportadas,
                        vcd.observaciones,
                        a.no_control,
                        p.curp,
                        p.nombre,
                        p.apellido_paterno,
                        p.apellido_materno,
                        d.codigo AS documento_codigo,
                        d.nombre AS documento_nombre
                     FROM vinc_control_documental vcd
                     INNER JOIN vinc_expedientes ve ON ve.id = vcd.expediente_id
                     INNER JOIN alumnos a ON a.id = ve.alumno_id
                     INNER JOIN personas p ON p.id = a.persona_id
                     INNER JOIN vinc_catalogo_documentos d ON d.id = vcd.documento_id
                     WHERE ve.tipo_tramite = '{$tipoSql}'
                     ORDER BY vcd.updated_at DESC
                     LIMIT 320";

    $controlesResult = $link->query($controlesSql);
    if ($controlesResult) {
        while ($row = $controlesResult->fetch_assoc()) {
            if (is_array($row)) {
                $controles[] = $row;
            }
        }
    }
}

$expedienteStatusClass = static function (string $status): string {
    return match ($status) {
        'CERRADO', 'VALIDADO' => 'success',
        'EN_REVISION' => 'warning',
        default => 'danger',
    };
};

$controlStatusClass = static function (string $status): string {
    return match ($status) {
        'VALIDADO', 'ENTREGADO' => 'success',
        'PENDIENTE' => 'warning',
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
        Faltan tablas para operar este apartado: <?php echo htmlspecialchars(implode(', ', $missingTables)); ?>
    </div>
<?php endif; ?>

<div class="card card-institucional reveal mb-3">
    <div class="card-body d-flex flex-wrap justify-content-between gap-2">
        <div>
            <h5 class="mb-1"><?php echo htmlspecialchars($tipoLabel); ?></h5>
            <p class="mb-0 text-muted">
                Vista separada para documentos, reportes, expedientes y control documental.
            </p>
        </div>
        <div class="text-muted small">
            <div>Tramite: <strong><?php echo htmlspecialchars($tipoLabel); ?></strong></div>
            <div>Rol: <strong><?php echo htmlspecialchars((string)($currentUser['role'] ?? '')); ?></strong></div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Documentos activos</p>
            <p class="metric-value"><?php echo $stats['documentos_activos']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Reglas activas</p>
            <p class="metric-value"><?php echo $stats['reglas_activas']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Expedientes abiertos</p>
            <p class="metric-value"><?php echo $stats['expedientes_abiertos']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Documentos pendientes</p>
            <p class="metric-value"><?php echo $stats['documentos_pendientes']; ?></p>
        </div>
    </div>
</div>

<?php if ($ready): ?>
    <div class="card card-institucional reveal mb-3">
        <div class="card-header">Configurar fecha de documento, periodo de reporte y membrete</div>
        <div class="card-body">
            <form class="row g-2" method="POST">
                <input type="hidden" name="action" value="guardar_regla">
                <div class="col-12 col-xl-4">
                    <label class="form-label">Documento</label>
                    <select class="form-select" name="documento_id" required>
                        <option value="">Selecciona documento</option>
                        <?php foreach ($documentos as $doc): ?>
                            <option value="<?php echo (int)($doc['id'] ?? 0); ?>">
                                <?php echo htmlspecialchars((string)($doc['codigo'] ?? '') . ' - ' . (string)($doc['nombre'] ?? '')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted">Los documentos de informe requieren inicio y fin de reporte.</small>
                </div>
                <div class="col-12 col-xl-4">
                    <label class="form-label">Periodo escolar</label>
                    <select class="form-select" name="periodo_id" required>
                        <option value="">Selecciona periodo</option>
                        <?php foreach ($periodos as $periodo): ?>
                            <option value="<?php echo (int)($periodo['id'] ?? 0); ?>">
                                <?php
                                $periodoLabel = trim((string)($periodo['clave'] ?? '') . ' - ' . (string)($periodo['nombre'] ?? ''));
                                echo htmlspecialchars($periodoLabel);
                                ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-xl-4">
                    <label class="form-label">Fecha de documento</label>
                    <input class="form-control" type="date" name="fecha_documento" required>
                </div>

                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label">Inicio de reporte</label>
                    <input class="form-control" type="date" name="periodo_inicio">
                </div>
                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label">Fin de reporte</label>
                    <input class="form-control" type="date" name="periodo_fin">
                </div>
                <div class="col-12 col-xl-6">
                    <label class="form-label">Hoja membretada</label>
                    <select class="form-select" name="membrete_id">
                        <option value="0">Sin membrete especifico</option>
                        <?php foreach ($membretadas as $membrete): ?>
                            <option value="<?php echo (int)($membrete['id'] ?? 0); ?>">
                                <?php
                                $membreteTag = ((int)($membrete['es_vigente'] ?? 0) === 1) ? ' [VIGENTE]' : '';
                                $membreteLabel = (string)($membrete['nombre'] ?? '') . ' (' . (string)($membrete['anio'] ?? '') . ' - ' . (string)($membrete['orientacion'] ?? '') . ')' . $membreteTag;
                                echo htmlspecialchars($membreteLabel);
                                ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12 d-flex justify-content-between align-items-center mt-2">
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" name="activa" id="regla-activa" checked>
                        <label class="form-check-label" for="regla-activa">Regla activa</label>
                    </div>
                    <button class="btn btn-brand" type="submit">Guardar configuracion</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="card card-institucional reveal mb-3">
    <div class="card-header">Reglas configuradas</div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-institucional mb-0">
                <thead>
                    <tr>
                        <th>Documento</th>
                        <th>Periodo</th>
                        <th>Fecha doc</th>
                        <th>Inicio reporte</th>
                        <th>Fin reporte</th>
                        <th>Membrete</th>
                        <th>Estatus</th>
                        <th class="text-end">Accion</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$ready): ?>
                        <tr><td colspan="8" class="text-center text-muted py-3">Pendiente de migracion</td></tr>
                    <?php elseif ($reglas === []): ?>
                        <tr><td colspan="8" class="text-center text-muted py-3">No hay reglas configuradas para este tramite</td></tr>
                    <?php else: ?>
                        <?php foreach ($reglas as $regla): ?>
                            <tr>
                                <td>
                                    <div><?php echo htmlspecialchars((string)($regla['codigo'] ?? '')); ?></div>
                                    <div class="text-muted small"><?php echo htmlspecialchars((string)($regla['nombre'] ?? '')); ?></div>
                                </td>
                                <td>
                                    <div><?php echo htmlspecialchars((string)($regla['periodo_clave'] ?? '')); ?></div>
                                    <div class="text-muted small"><?php echo htmlspecialchars((string)($regla['periodo_nombre'] ?? '')); ?></div>
                                </td>
                                <td><?php echo htmlspecialchars((string)($regla['fecha_documento'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($regla['periodo_inicio'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($regla['periodo_fin'] ?? '')); ?></td>
                                <td>
                                    <?php
                                    $membreteDesc = (string)($regla['membrete_nombre'] ?? 'Sin membrete');
                                    if ($membreteDesc !== 'Sin membrete') {
                                        $membreteDesc .= ' (' . (string)($regla['membrete_anio'] ?? '') . ' - ' . (string)($regla['membrete_orientacion'] ?? '') . ')';
                                    }
                                    echo htmlspecialchars($membreteDesc);
                                    ?>
                                </td>
                                <td>
                                    <?php if ((int)($regla['activa'] ?? 0) === 1): ?>
                                        <span class="status-pill success">ACTIVA</span>
                                    <?php else: ?>
                                        <span class="status-pill danger">INACTIVA</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="action" value="cambiar_estado_regla">
                                        <input type="hidden" name="regla_id" value="<?php echo (int)($regla['id'] ?? 0); ?>">
                                        <input type="hidden" name="nuevo_estado" value="<?php echo ((int)($regla['activa'] ?? 0) === 1) ? '0' : '1'; ?>">
                                        <button class="btn btn-sm <?php echo ((int)($regla['activa'] ?? 0) === 1) ? 'btn-outline-danger' : 'btn-outline-success'; ?>" type="submit">
                                            <?php echo ((int)($regla['activa'] ?? 0) === 1) ? 'Inactivar' : 'Activar'; ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card card-institucional reveal mb-3">
    <div class="card-header">Catalogo de documentos</div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-institucional mb-0">
                <thead>
                    <tr>
                        <th>Codigo</th>
                        <th>Documento</th>
                        <th>Papel legacy</th>
                        <th>Requiere periodo reporte</th>
                        <th>Estatus</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$ready): ?>
                        <tr><td colspan="5" class="text-center text-muted py-3">Pendiente de migracion</td></tr>
                    <?php elseif ($documentos === []): ?>
                        <tr><td colspan="5" class="text-center text-muted py-3">No hay documentos para este tramite</td></tr>
                    <?php else: ?>
                        <?php foreach ($documentos as $doc): ?>
                            <tr>
                                <td><?php echo htmlspecialchars((string)($doc['codigo'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($doc['nombre'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($doc['papel_id_legacy'] ?? '')); ?></td>
                                <td><?php echo ((int)($doc['requiere_periodo'] ?? 0) === 1) ? 'SI' : 'NO'; ?></td>
                                <td>
                                    <?php if ((int)($doc['activo'] ?? 0) === 1): ?>
                                        <span class="status-pill success">ACTIVO</span>
                                    <?php else: ?>
                                        <span class="status-pill danger">INACTIVO</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card card-institucional reveal mb-3">
    <div class="card-header">Expedientes del tramite</div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-institucional mb-0">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Alumno</th>
                        <th>Periodo</th>
                        <th>Dependencia</th>
                        <th>Encargado</th>
                        <th>Datos base</th>
                        <th>Estatus</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$ready): ?>
                        <tr><td colspan="7" class="text-center text-muted py-3">Pendiente de migracion</td></tr>
                    <?php elseif ($expedientes === []): ?>
                        <tr><td colspan="7" class="text-center text-muted py-3">Sin expedientes capturados</td></tr>
                    <?php else: ?>
                        <?php foreach ($expedientes as $row): ?>
                            <?php $estatus = strtoupper((string)($row['estatus'] ?? 'CAPTURADO')); ?>
                            <tr>
                                <td><?php echo (int)($row['id'] ?? 0); ?></td>
                                <td>
                                    <div><?php echo htmlspecialchars((string)($row['no_control'] ?? '')); ?></div>
                                    <div class="text-muted small"><?php echo htmlspecialchars((string)($row['curp'] ?? '')); ?></div>
                                    <div class="text-muted small">
                                        <?php echo htmlspecialchars(trim((string)($row['nombre'] ?? '') . ' ' . (string)($row['apellido_paterno'] ?? '') . ' ' . (string)($row['apellido_materno'] ?? ''))); ?>
                                    </div>
                                </td>
                                <td><?php echo htmlspecialchars((string)($row['periodo_clave'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['dependencia_nombre'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['encargado_nombre'] ?? 'No asignado')); ?></td>
                                <td>
                                    <div>Lista: <?php echo htmlspecialchars((string)($row['numero_lista'] ?? '')); ?></div>
                                    <div>Creditos: <?php echo htmlspecialchars((string)($row['creditos_aprobados'] ?? '')); ?></div>
                                    <div>Modalidad: <?php echo htmlspecialchars((string)($row['modalidad'] ?? '')); ?></div>
                                    <div>Area: <?php echo htmlspecialchars((string)($row['area'] ?? '')); ?></div>
                                </td>
                                <td>
                                    <span class="status-pill <?php echo htmlspecialchars($expedienteStatusClass($estatus)); ?>">
                                        <?php echo htmlspecialchars($estatus); ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card card-institucional reveal">
    <div class="card-header">Control documental del tramite</div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-institucional mb-0">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Alumno</th>
                        <th>Documento</th>
                        <th>Fecha entrega</th>
                        <th>Horas</th>
                        <th>Estatus</th>
                        <th>Observaciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$ready): ?>
                        <tr><td colspan="7" class="text-center text-muted py-3">Pendiente de migracion</td></tr>
                    <?php elseif ($controles === []): ?>
                        <tr><td colspan="7" class="text-center text-muted py-3">Sin movimientos documentales</td></tr>
                    <?php else: ?>
                        <?php foreach ($controles as $row): ?>
                            <?php $estatus = strtoupper((string)($row['estatus'] ?? 'PENDIENTE')); ?>
                            <tr>
                                <td><?php echo (int)($row['id'] ?? 0); ?></td>
                                <td>
                                    <div><?php echo htmlspecialchars((string)($row['no_control'] ?? '')); ?></div>
                                    <div class="text-muted small"><?php echo htmlspecialchars((string)($row['curp'] ?? '')); ?></div>
                                    <div class="text-muted small">
                                        <?php echo htmlspecialchars(trim((string)($row['nombre'] ?? '') . ' ' . (string)($row['apellido_paterno'] ?? '') . ' ' . (string)($row['apellido_materno'] ?? ''))); ?>
                                    </div>
                                </td>
                                <td>
                                    <div><?php echo htmlspecialchars((string)($row['documento_codigo'] ?? '')); ?></div>
                                    <div class="text-muted small"><?php echo htmlspecialchars((string)($row['documento_nombre'] ?? '')); ?></div>
                                </td>
                                <td><?php echo htmlspecialchars((string)($row['fecha_entrega'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['horas_reportadas'] ?? '')); ?></td>
                                <td>
                                    <span class="status-pill <?php echo htmlspecialchars($controlStatusClass($estatus)); ?>">
                                        <?php echo htmlspecialchars($estatus); ?>
                                    </span>
                                </td>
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
    'pageTitle' => $pageTitle,
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => $activeMenu,
    'menu' => $menu,
    'moduleMenu' => $moduleMenu,
    'breadcrumbs' => [
        ['label' => 'Inicio'],
        ['label' => 'Vinculacion'],
        ['label' => $tipoLabel],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
