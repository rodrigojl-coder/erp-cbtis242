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
$redirectPath = '/dev/modulos/vinculacion/dependencias.php';
$okMessage = isset($_GET['ok']) ? trim((string)$_GET['ok']) : null;
$errMessage = isset($_GET['err']) ? trim((string)$_GET['err']) : null;

$requiredTables = ['vinc_dependencias', 'vinc_encargados_dependencia'];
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
    $requiredColumns = ['es_firmante'];
    foreach ($requiredColumns as $columnName) {
        $columnEscaped = $link->real_escape_string($columnName);
        $columnResult = $link->query(
            "SELECT COUNT(*) AS total
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'vinc_encargados_dependencia'
               AND COLUMN_NAME = '{$columnEscaped}'"
        );

        $columnRow = $columnResult ? $columnResult->fetch_assoc() : null;
        $hasColumn = (int)($columnRow['total'] ?? 0) > 0;

        if (!$hasColumn) {
            $missingTables[] = 'vinc_encargados_dependencia.' . $columnName;
        }
    }

    $ready = ($missingTables === []);
}

$toNull = static function (string $value): ?string {
    $value = trim($value);
    return $value === '' ? null : $value;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ready) {
    $action = trim((string)($_POST['action'] ?? ''));

    if ($action === 'crear_dependencia') {
        $claveLegacy = strtoupper(trim((string)($_POST['clave_legacy'] ?? '')));
        $nombre = trim((string)($_POST['nombre'] ?? ''));
        $municipio = trim((string)($_POST['municipio'] ?? ''));
        $calle = trim((string)($_POST['calle'] ?? ''));
        $numeroExterior = trim((string)($_POST['numero_exterior'] ?? ''));
        $colonia = trim((string)($_POST['colonia'] ?? ''));
        $codigoPostal = trim((string)($_POST['codigo_postal'] ?? ''));
        $correo = trim((string)($_POST['correo'] ?? ''));
        $telefono = trim((string)($_POST['telefono'] ?? ''));
        $activa = isset($_POST['activa']) ? 1 : 0;

        if ($nombre === '') {
            header('Location: ' . $redirectPath . '?err=' . urlencode('El nombre de la dependencia es obligatorio'));
            exit;
        }

        $stmt = $link->prepare(
            'INSERT INTO vinc_dependencias (
                plantel_clave,
                clave_legacy,
                nombre,
                municipio,
                calle,
                numero_exterior,
                colonia,
                codigo_postal,
                correo,
                telefono,
                activa
            ) VALUES (
                "CBTIS242", ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
            )'
        );

        if (!$stmt) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar el alta de dependencia'));
            exit;
        }

        $claveLegacyDb = $toNull($claveLegacy);
        $municipioDb = $toNull($municipio);
        $calleDb = $toNull($calle);
        $numeroExteriorDb = $toNull($numeroExterior);
        $coloniaDb = $toNull($colonia);
        $codigoPostalDb = $toNull($codigoPostal);
        $correoDb = $toNull($correo);
        $telefonoDb = $toNull($telefono);

        $stmt->bind_param(
            'sssssssssi',
            $claveLegacyDb,
            $nombre,
            $municipioDb,
            $calleDb,
            $numeroExteriorDb,
            $coloniaDb,
            $codigoPostalDb,
            $correoDb,
            $telefonoDb,
            $activa
        );

        if (!$stmt->execute()) {
            $msg = ((int)$link->errno === 1062)
                ? 'La clave legacy ya existe para otra dependencia'
                : 'No se pudo registrar la dependencia';
            $stmt->close();
            header('Location: ' . $redirectPath . '?err=' . urlencode($msg));
            exit;
        }

        $stmt->close();
        header('Location: ' . $redirectPath . '?ok=' . urlencode('Dependencia registrada correctamente'));
        exit;
    }

    if ($action === 'actualizar_dependencia') {
        $dependenciaId = (int)($_POST['dependencia_id'] ?? 0);
        $claveLegacy = strtoupper(trim((string)($_POST['clave_legacy'] ?? '')));
        $nombre = trim((string)($_POST['nombre'] ?? ''));
        $municipio = trim((string)($_POST['municipio'] ?? ''));
        $calle = trim((string)($_POST['calle'] ?? ''));
        $numeroExterior = trim((string)($_POST['numero_exterior'] ?? ''));
        $colonia = trim((string)($_POST['colonia'] ?? ''));
        $codigoPostal = trim((string)($_POST['codigo_postal'] ?? ''));
        $correo = trim((string)($_POST['correo'] ?? ''));
        $telefono = trim((string)($_POST['telefono'] ?? ''));
        $activa = isset($_POST['activa']) ? 1 : 0;

        if ($dependenciaId <= 0 || $nombre === '') {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Selecciona dependencia y captura un nombre valido'));
            exit;
        }

        $stmt = $link->prepare(
            'UPDATE vinc_dependencias
             SET clave_legacy = ?,
                 nombre = ?,
                 municipio = ?,
                 calle = ?,
                 numero_exterior = ?,
                 colonia = ?,
                 codigo_postal = ?,
                 correo = ?,
                 telefono = ?,
                 activa = ?
             WHERE id = ?
             LIMIT 1'
        );

        if (!$stmt) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar la actualizacion de dependencia'));
            exit;
        }

        $claveLegacyDb = $toNull($claveLegacy);
        $municipioDb = $toNull($municipio);
        $calleDb = $toNull($calle);
        $numeroExteriorDb = $toNull($numeroExterior);
        $coloniaDb = $toNull($colonia);
        $codigoPostalDb = $toNull($codigoPostal);
        $correoDb = $toNull($correo);
        $telefonoDb = $toNull($telefono);

        $stmt->bind_param(
            'sssssssssii',
            $claveLegacyDb,
            $nombre,
            $municipioDb,
            $calleDb,
            $numeroExteriorDb,
            $coloniaDb,
            $codigoPostalDb,
            $correoDb,
            $telefonoDb,
            $activa,
            $dependenciaId
        );

        if (!$stmt->execute()) {
            $msg = ((int)$link->errno === 1062)
                ? 'La clave legacy ya existe para otra dependencia'
                : 'No se pudo actualizar la dependencia';
            $stmt->close();
            header('Location: ' . $redirectPath . '?err=' . urlencode($msg));
            exit;
        }

        $stmt->close();
        header('Location: ' . $redirectPath . '?ok=' . urlencode('Dependencia actualizada correctamente'));
        exit;
    }

    if ($action === 'cambiar_estado_dependencia') {
        $dependenciaId = (int)($_POST['dependencia_id'] ?? 0);
        $nuevoEstado = isset($_POST['nuevo_estado']) ? (int)$_POST['nuevo_estado'] : -1;

        if ($dependenciaId <= 0 || ($nuevoEstado !== 0 && $nuevoEstado !== 1)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Solicitud invalida para cambiar estado de dependencia'));
            exit;
        }

        $stmt = $link->prepare('UPDATE vinc_dependencias SET activa = ? WHERE id = ? LIMIT 1');
        if (!$stmt) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar cambio de estado de dependencia'));
            exit;
        }

        $stmt->bind_param('ii', $nuevoEstado, $dependenciaId);
        $ok = $stmt->execute();
        $stmt->close();

        if (!$ok) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo cambiar el estado de la dependencia'));
            exit;
        }

        $msg = ($nuevoEstado === 1) ? 'Dependencia activada' : 'Dependencia inactivada';
        header('Location: ' . $redirectPath . '?ok=' . urlencode($msg));
        exit;
    }

    if ($action === 'crear_encargado') {
        $dependenciaId = (int)($_POST['dependencia_id'] ?? 0);
        $profesionSiglas = strtoupper(trim((string)($_POST['profesion_siglas'] ?? '')));
        $nombre = trim((string)($_POST['nombre_encargado'] ?? ''));
        $cargo = trim((string)($_POST['cargo'] ?? ''));
        $correo = trim((string)($_POST['correo_encargado'] ?? ''));
        $telefono = trim((string)($_POST['telefono_encargado'] ?? ''));
        $esPrincipal = isset($_POST['es_principal']) ? 1 : 0;
        $esFirmante = isset($_POST['es_firmante']) ? 1 : 0;
        $activo = isset($_POST['activo_encargado']) ? 1 : 0;

        if ($dependenciaId <= 0 || $nombre === '') {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Selecciona dependencia y captura nombre del encargado'));
            exit;
        }

        $ok = false;
        $msg = '';
        $profesionDb = $toNull($profesionSiglas);
        $cargoDb = $toNull($cargo);
        $correoDb = $toNull($correo);
        $telefonoDb = $toNull($telefono);

        try {
            $link->begin_transaction();

            if ($esPrincipal === 1) {
                $resetStmt = $link->prepare('UPDATE vinc_encargados_dependencia SET es_principal = 0 WHERE dependencia_id = ?');
                if (!$resetStmt) {
                    throw new RuntimeException('No se pudo preparar ajuste de principal');
                }
                $resetStmt->bind_param('i', $dependenciaId);
                $resetStmt->execute();
                $resetStmt->close();
            }

            $stmt = $link->prepare(
                'INSERT INTO vinc_encargados_dependencia (
                    dependencia_id,
                    profesion_siglas,
                    nombre,
                    cargo,
                    correo,
                    telefono,
                    es_principal,
                    es_firmante,
                    activo
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );

            if (!$stmt) {
                throw new RuntimeException('No se pudo preparar el alta de encargado');
            }

            $stmt->bind_param(
                'isssssiii',
                $dependenciaId,
                $profesionDb,
                $nombre,
                $cargoDb,
                $correoDb,
                $telefonoDb,
                $esPrincipal,
                $esFirmante,
                $activo
            );

            if (!$stmt->execute()) {
                throw new RuntimeException(((int)$link->errno === 1062)
                    ? 'El encargado ya existe en esa dependencia'
                    : 'No se pudo registrar el encargado');
            }
            $stmt->close();

            $link->commit();
            $ok = true;
        } catch (Throwable $e) {
            $link->rollback();
            $msg = $e->getMessage();
        }

        if (!$ok) {
            $err = $msg !== '' ? $msg : 'No se pudo registrar el encargado';
            header('Location: ' . $redirectPath . '?err=' . urlencode($err));
            exit;
        }

        header('Location: ' . $redirectPath . '?ok=' . urlencode('Encargado registrado correctamente'));
        exit;
    }

    if ($action === 'actualizar_encargado') {
        $encargadoId = (int)($_POST['encargado_id'] ?? 0);
        $dependenciaId = (int)($_POST['dependencia_id_encargado'] ?? 0);
        $profesionSiglas = strtoupper(trim((string)($_POST['profesion_siglas'] ?? '')));
        $nombre = trim((string)($_POST['nombre_encargado'] ?? ''));
        $cargo = trim((string)($_POST['cargo'] ?? ''));
        $correo = trim((string)($_POST['correo_encargado'] ?? ''));
        $telefono = trim((string)($_POST['telefono_encargado'] ?? ''));
        $esPrincipal = isset($_POST['es_principal']) ? 1 : 0;
        $esFirmante = isset($_POST['es_firmante']) ? 1 : 0;
        $activo = isset($_POST['activo_encargado']) ? 1 : 0;

        if ($encargadoId <= 0 || $dependenciaId <= 0 || $nombre === '') {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Selecciona encargado/dependencia y captura un nombre valido'));
            exit;
        }

        $ok = false;
        $msg = '';
        $profesionDb = $toNull($profesionSiglas);
        $cargoDb = $toNull($cargo);
        $correoDb = $toNull($correo);
        $telefonoDb = $toNull($telefono);

        try {
            $link->begin_transaction();

            if ($esPrincipal === 1) {
                $resetStmt = $link->prepare(
                    'UPDATE vinc_encargados_dependencia
                     SET es_principal = 0
                     WHERE dependencia_id = ? AND id <> ?'
                );
                if (!$resetStmt) {
                    throw new RuntimeException('No se pudo preparar ajuste de principal');
                }
                $resetStmt->bind_param('ii', $dependenciaId, $encargadoId);
                $resetStmt->execute();
                $resetStmt->close();
            }

            $stmt = $link->prepare(
                'UPDATE vinc_encargados_dependencia
                 SET dependencia_id = ?,
                     profesion_siglas = ?,
                     nombre = ?,
                     cargo = ?,
                     correo = ?,
                     telefono = ?,
                     es_principal = ?,
                     es_firmante = ?,
                     activo = ?
                 WHERE id = ?
                 LIMIT 1'
            );

            if (!$stmt) {
                throw new RuntimeException('No se pudo preparar actualizacion de encargado');
            }

            $stmt->bind_param(
                'isssssiiii',
                $dependenciaId,
                $profesionDb,
                $nombre,
                $cargoDb,
                $correoDb,
                $telefonoDb,
                $esPrincipal,
                $esFirmante,
                $activo,
                $encargadoId
            );

            if (!$stmt->execute()) {
                throw new RuntimeException(((int)$link->errno === 1062)
                    ? 'El encargado ya existe en esa dependencia'
                    : 'No se pudo actualizar el encargado');
            }
            $stmt->close();

            $link->commit();
            $ok = true;
        } catch (Throwable $e) {
            $link->rollback();
            $msg = $e->getMessage();
        }

        if (!$ok) {
            $err = $msg !== '' ? $msg : 'No se pudo actualizar el encargado';
            header('Location: ' . $redirectPath . '?err=' . urlencode($err));
            exit;
        }

        header('Location: ' . $redirectPath . '?ok=' . urlencode('Encargado actualizado correctamente'));
        exit;
    }

    if ($action === 'definir_principal') {
        $encargadoId = (int)($_POST['encargado_id'] ?? 0);
        $dependenciaId = (int)($_POST['dependencia_id'] ?? 0);

        if ($encargadoId <= 0 || $dependenciaId <= 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Solicitud invalida para definir encargado principal'));
            exit;
        }

        $ok = false;
        try {
            $link->begin_transaction();

            $resetStmt = $link->prepare('UPDATE vinc_encargados_dependencia SET es_principal = 0 WHERE dependencia_id = ?');
            if (!$resetStmt) {
                throw new RuntimeException('No se pudo preparar ajuste de principal');
            }
            $resetStmt->bind_param('i', $dependenciaId);
            $resetStmt->execute();
            $resetStmt->close();

            $setStmt = $link->prepare(
                'UPDATE vinc_encargados_dependencia
                 SET es_principal = 1, activo = 1
                 WHERE id = ? AND dependencia_id = ?
                 LIMIT 1'
            );
            if (!$setStmt) {
                throw new RuntimeException('No se pudo preparar asignacion de principal');
            }
            $setStmt->bind_param('ii', $encargadoId, $dependenciaId);
            $setStmt->execute();
            $setStmt->close();

            $link->commit();
            $ok = true;
        } catch (Throwable $e) {
            $link->rollback();
        }

        if (!$ok) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo definir encargado principal'));
            exit;
        }

        header('Location: ' . $redirectPath . '?ok=' . urlencode('Encargado principal actualizado'));
        exit;
    }

    if ($action === 'cambiar_estado_encargado') {
        $encargadoId = (int)($_POST['encargado_id'] ?? 0);
        $nuevoEstado = isset($_POST['nuevo_estado']) ? (int)$_POST['nuevo_estado'] : -1;

        if ($encargadoId <= 0 || ($nuevoEstado !== 0 && $nuevoEstado !== 1)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Solicitud invalida para cambiar estado de encargado'));
            exit;
        }

        $stmt = $link->prepare('UPDATE vinc_encargados_dependencia SET activo = ? WHERE id = ? LIMIT 1');
        if (!$stmt) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar cambio de estado de encargado'));
            exit;
        }

        $stmt->bind_param('ii', $nuevoEstado, $encargadoId);
        $ok = $stmt->execute();
        $stmt->close();

        if (!$ok) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo cambiar el estado del encargado'));
            exit;
        }

        $msg = ($nuevoEstado === 1) ? 'Encargado activado' : 'Encargado inactivado';
        header('Location: ' . $redirectPath . '?ok=' . urlencode($msg));
        exit;
    }

    header('Location: ' . $redirectPath . '?err=' . urlencode('Accion no reconocida'));
    exit;
}

$rows = [];
$encargadosRows = [];
$totales = [
    'dependencias' => 0,
    'encargados_total' => 0,
    'encargados_activos' => 0,
    'firmantes_activos' => 0,
];

if ($ready) {
    $queryDep = $link->query('SELECT COUNT(*) AS total FROM vinc_dependencias');
    if ($queryDep) {
        $dep = $queryDep->fetch_assoc();
        $totales['dependencias'] = (int)($dep['total'] ?? 0);
    }

    $queryEnc = $link->query('SELECT COUNT(*) AS total FROM vinc_encargados_dependencia');
    if ($queryEnc) {
        $enc = $queryEnc->fetch_assoc();
        $totales['encargados_total'] = (int)($enc['total'] ?? 0);
    }

    $queryEncActivos = $link->query('SELECT COUNT(*) AS total FROM vinc_encargados_dependencia WHERE activo = 1');
    if ($queryEncActivos) {
        $encActivos = $queryEncActivos->fetch_assoc();
        $totales['encargados_activos'] = (int)($encActivos['total'] ?? 0);
    }

    $queryFirmantes = $link->query('SELECT COUNT(*) AS total FROM vinc_encargados_dependencia WHERE activo = 1 AND es_firmante = 1');
    if ($queryFirmantes) {
        $firmantesActivos = $queryFirmantes->fetch_assoc();
        $totales['firmantes_activos'] = (int)($firmantesActivos['total'] ?? 0);
    }

    $sql = 'SELECT
                d.id,
                d.clave_legacy,
                d.nombre,
                d.municipio,
                d.telefono,
                d.correo,
                d.activa,
                (
                    SELECT CONCAT_WS(" ", e.profesion_siglas, e.nombre)
                    FROM vinc_encargados_dependencia e
                    WHERE e.dependencia_id = d.id AND e.activo = 1
                    ORDER BY e.es_principal DESC, e.id ASC
                    LIMIT 1
                ) AS encargado_principal
            FROM vinc_dependencias d
            ORDER BY d.activa DESC, d.nombre ASC
            LIMIT 250';

    $result = $link->query($sql);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }
    }

    $encargadosSql = 'SELECT
                        e.id,
                        e.dependencia_id,
                        e.profesion_siglas,
                        e.nombre,
                        e.cargo,
                        e.correo,
                        e.telefono,
                        e.es_principal,
                                                e.es_firmante,
                        e.activo,
                        d.nombre AS dependencia_nombre
                      FROM vinc_encargados_dependencia e
                      INNER JOIN vinc_dependencias d ON d.id = e.dependencia_id
                      ORDER BY d.nombre ASC, e.es_principal DESC, e.activo DESC, e.nombre ASC
                      LIMIT 400';

    $encargadosResult = $link->query($encargadosSql);
    if ($encargadosResult) {
        while ($row = $encargadosResult->fetch_assoc()) {
            if (is_array($row)) {
                $encargadosRows[] = $row;
            }
        }
    }
}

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
        Ejecuta el script de Fase 1 para habilitar este apartado. Faltan tablas:
        <?php echo htmlspecialchars(implode(', ', $missingTables)); ?>
    </div>
<?php endif; ?>

<div class="card card-institucional reveal mb-3">
    <div class="card-body d-flex flex-wrap justify-content-between gap-2">
        <div>
            <h5 class="mb-1">Dependencias y encargados</h5>
            <p class="mb-0 text-muted">Catalogo base de vinculacion para SS y Practicas.</p>
        </div>
        <div class="text-muted small">
            <div>Dependencias: <strong><?php echo $totales['dependencias']; ?></strong></div>
            <div>Encargados activos: <strong><?php echo $totales['encargados_activos']; ?></strong></div>
            <div>Firmantes activos: <strong><?php echo $totales['firmantes_activos']; ?></strong></div>
            <div>Total encargados: <strong><?php echo $totales['encargados_total']; ?></strong></div>
        </div>
    </div>
</div>

<?php if ($ready): ?>
    <div class="row g-3 mb-3">
        <div class="col-12 col-xl-6 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Registrar dependencia</div>
                <div class="card-body">
                    <form class="row g-2" method="POST">
                        <input type="hidden" name="action" value="crear_dependencia">
                        <div class="col-12 col-md-4">
                            <label class="form-label">Clave legacy</label>
                            <input class="form-control" type="text" name="clave_legacy" maxlength="60" placeholder="Opcional">
                        </div>
                        <div class="col-12 col-md-8">
                            <label class="form-label">Nombre</label>
                            <input class="form-control" type="text" name="nombre" maxlength="190" required>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">Municipio</label>
                            <input class="form-control" type="text" name="municipio" maxlength="120">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">Telefono</label>
                            <input class="form-control" type="text" name="telefono" maxlength="20">
                        </div>
                        <div class="col-12 col-md-8">
                            <label class="form-label">Correo</label>
                            <input class="form-control" type="email" name="correo" maxlength="190">
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Codigo postal</label>
                            <input class="form-control" type="text" name="codigo_postal" maxlength="10">
                        </div>
                        <div class="col-12 col-md-5">
                            <label class="form-label">Calle</label>
                            <input class="form-control" type="text" name="calle" maxlength="150">
                        </div>
                        <div class="col-12 col-md-3">
                            <label class="form-label">Numero exterior</label>
                            <input class="form-control" type="text" name="numero_exterior" maxlength="20">
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Colonia</label>
                            <input class="form-control" type="text" name="colonia" maxlength="120">
                        </div>
                        <div class="col-12 d-flex justify-content-between align-items-center mt-2">
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" name="activa" id="dep-activa" checked>
                                <label class="form-check-label" for="dep-activa">Dependencia activa</label>
                            </div>
                            <button class="btn btn-brand" type="submit">Guardar dependencia</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-6 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Registrar encargado</div>
                <div class="card-body">
                    <form class="row g-2" method="POST">
                        <input type="hidden" name="action" value="crear_encargado">
                        <div class="col-12">
                            <label class="form-label">Dependencia</label>
                            <select class="form-select" name="dependencia_id" required>
                                <option value="">Selecciona dependencia</option>
                                <?php foreach ($rows as $dep): ?>
                                    <option value="<?php echo (int)($dep['id'] ?? 0); ?>">
                                        <?php echo htmlspecialchars((string)($dep['nombre'] ?? '')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Profesion (siglas)</label>
                            <input class="form-control" type="text" name="profesion_siglas" maxlength="20" placeholder="LIC., ING.">
                        </div>
                        <div class="col-12 col-md-8">
                            <label class="form-label">Nombre</label>
                            <input class="form-control" type="text" name="nombre_encargado" maxlength="190" required>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">Cargo</label>
                            <input class="form-control" type="text" name="cargo" maxlength="150">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">Telefono</label>
                            <input class="form-control" type="text" name="telefono_encargado" maxlength="20">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Correo</label>
                            <input class="form-control" type="email" name="correo_encargado" maxlength="190">
                        </div>
                        <div class="col-12 d-flex gap-3 align-items-center mt-2">
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" name="es_principal" id="enc-principal" checked>
                                <label class="form-check-label" for="enc-principal">Marcar como principal</label>
                            </div>
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" name="es_firmante" id="enc-firmante" checked>
                                <label class="form-check-label" for="enc-firmante">Encargado de firma</label>
                            </div>
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" name="activo_encargado" id="enc-activo" checked>
                                <label class="form-check-label" for="enc-activo">Activo</label>
                            </div>
                        </div>
                        <div class="col-12 d-flex justify-content-end mt-2">
                            <button class="btn btn-brand" type="submit">Guardar encargado</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-xl-6 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Actualizar dependencia</div>
                <div class="card-body">
                    <form class="row g-2" method="POST">
                        <input type="hidden" name="action" value="actualizar_dependencia">
                        <div class="col-12">
                            <label class="form-label">Dependencia</label>
                            <select class="form-select" name="dependencia_id" required>
                                <option value="">Selecciona dependencia</option>
                                <?php foreach ($rows as $dep): ?>
                                    <option value="<?php echo (int)($dep['id'] ?? 0); ?>">
                                        <?php echo htmlspecialchars((string)($dep['nombre'] ?? '')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Clave legacy</label>
                            <input class="form-control" type="text" name="clave_legacy" maxlength="60">
                        </div>
                        <div class="col-12 col-md-8">
                            <label class="form-label">Nombre</label>
                            <input class="form-control" type="text" name="nombre" maxlength="190" required>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">Municipio</label>
                            <input class="form-control" type="text" name="municipio" maxlength="120">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">Telefono</label>
                            <input class="form-control" type="text" name="telefono" maxlength="20">
                        </div>
                        <div class="col-12 col-md-8">
                            <label class="form-label">Correo</label>
                            <input class="form-control" type="email" name="correo" maxlength="190">
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Codigo postal</label>
                            <input class="form-control" type="text" name="codigo_postal" maxlength="10">
                        </div>
                        <div class="col-12 col-md-5">
                            <label class="form-label">Calle</label>
                            <input class="form-control" type="text" name="calle" maxlength="150">
                        </div>
                        <div class="col-12 col-md-3">
                            <label class="form-label">Numero exterior</label>
                            <input class="form-control" type="text" name="numero_exterior" maxlength="20">
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Colonia</label>
                            <input class="form-control" type="text" name="colonia" maxlength="120">
                        </div>
                        <div class="col-12 d-flex justify-content-between align-items-center mt-2">
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" name="activa" id="dep-activa-edit" checked>
                                <label class="form-check-label" for="dep-activa-edit">Dependencia activa</label>
                            </div>
                            <button class="btn btn-outline-brand" type="submit">Actualizar dependencia</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-6 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Actualizar encargado</div>
                <div class="card-body">
                    <form class="row g-2" method="POST">
                        <input type="hidden" name="action" value="actualizar_encargado">
                        <div class="col-12">
                            <label class="form-label">Encargado</label>
                            <select class="form-select" name="encargado_id" required>
                                <option value="">Selecciona encargado</option>
                                <?php foreach ($encargadosRows as $enc): ?>
                                    <option value="<?php echo (int)($enc['id'] ?? 0); ?>">
                                        <?php
                                        $labelEnc = trim(implode(' | ', array_filter([
                                            (string)($enc['dependencia_nombre'] ?? ''),
                                            (string)($enc['nombre'] ?? ''),
                                            (string)($enc['cargo'] ?? ''),
                                        ])));
                                        echo htmlspecialchars($labelEnc);
                                        ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Dependencia</label>
                            <select class="form-select" name="dependencia_id_encargado" required>
                                <option value="">Selecciona dependencia</option>
                                <?php foreach ($rows as $dep): ?>
                                    <option value="<?php echo (int)($dep['id'] ?? 0); ?>">
                                        <?php echo htmlspecialchars((string)($dep['nombre'] ?? '')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Profesion (siglas)</label>
                            <input class="form-control" type="text" name="profesion_siglas" maxlength="20">
                        </div>
                        <div class="col-12 col-md-8">
                            <label class="form-label">Nombre</label>
                            <input class="form-control" type="text" name="nombre_encargado" maxlength="190" required>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">Cargo</label>
                            <input class="form-control" type="text" name="cargo" maxlength="150">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">Telefono</label>
                            <input class="form-control" type="text" name="telefono_encargado" maxlength="20">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Correo</label>
                            <input class="form-control" type="email" name="correo_encargado" maxlength="190">
                        </div>
                        <div class="col-12 d-flex gap-3 align-items-center mt-2">
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" name="es_principal" id="enc-principal-edit">
                                <label class="form-check-label" for="enc-principal-edit">Principal</label>
                            </div>
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" name="es_firmante" id="enc-firmante-edit" checked>
                                <label class="form-check-label" for="enc-firmante-edit">Encargado de firma</label>
                            </div>
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" name="activo_encargado" id="enc-activo-edit" checked>
                                <label class="form-check-label" for="enc-activo-edit">Activo</label>
                            </div>
                        </div>
                        <div class="col-12 d-flex justify-content-end mt-2">
                            <button class="btn btn-outline-brand" type="submit">Actualizar encargado</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="card card-institucional reveal mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Dependencias</span>
        <small class="text-muted">Fase 1: operacion controlada</small>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-institucional mb-0">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Clave legacy</th>
                        <th>Dependencia</th>
                        <th>Municipio</th>
                        <th>Encargado principal</th>
                        <th>Contacto</th>
                        <th>Estatus</th>
                        <th class="text-end">Accion rapida</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$ready): ?>
                        <tr><td colspan="8" class="text-center text-muted py-3">Modulo pendiente de migracion</td></tr>
                    <?php elseif ($rows === []): ?>
                        <tr><td colspan="8" class="text-center text-muted py-3">Sin dependencias registradas</td></tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td><?php echo (int)($row['id'] ?? 0); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['clave_legacy'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['nombre'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['municipio'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['encargado_principal'] ?? 'No asignado')); ?></td>
                                <td>
                                    <div><?php echo htmlspecialchars((string)($row['telefono'] ?? '')); ?></div>
                                    <div><?php echo htmlspecialchars((string)($row['correo'] ?? '')); ?></div>
                                </td>
                                <td>
                                    <?php if ((int)($row['activa'] ?? 0) === 1): ?>
                                        <span class="status-pill success">ACTIVA</span>
                                    <?php else: ?>
                                        <span class="status-pill danger">INACTIVA</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="action" value="cambiar_estado_dependencia">
                                        <input type="hidden" name="dependencia_id" value="<?php echo (int)($row['id'] ?? 0); ?>">
                                        <input type="hidden" name="nuevo_estado" value="<?php echo ((int)($row['activa'] ?? 0) === 1) ? '0' : '1'; ?>">
                                        <button class="btn btn-sm <?php echo ((int)($row['activa'] ?? 0) === 1) ? 'btn-outline-danger' : 'btn-outline-success'; ?>" type="submit">
                                            <?php echo ((int)($row['activa'] ?? 0) === 1) ? 'Inactivar' : 'Activar'; ?>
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

<div class="card card-institucional reveal">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Encargados</span>
        <small class="text-muted">Gestion de principal y estatus</small>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-institucional mb-0">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Dependencia</th>
                        <th>Nombre</th>
                        <th>Cargo</th>
                        <th>Contacto</th>
                        <th>Principal</th>
                        <th>Firma</th>
                        <th>Estatus</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$ready): ?>
                        <tr><td colspan="9" class="text-center text-muted py-3">Modulo pendiente de migracion</td></tr>
                    <?php elseif ($encargadosRows === []): ?>
                        <tr><td colspan="9" class="text-center text-muted py-3">Sin encargados registrados</td></tr>
                    <?php else: ?>
                        <?php foreach ($encargadosRows as $enc): ?>
                            <tr>
                                <td><?php echo (int)($enc['id'] ?? 0); ?></td>
                                <td><?php echo htmlspecialchars((string)($enc['dependencia_nombre'] ?? '')); ?></td>
                                <td>
                                    <?php
                                    $nombreEnc = trim(implode(' ', array_filter([
                                        (string)($enc['profesion_siglas'] ?? ''),
                                        (string)($enc['nombre'] ?? ''),
                                    ])));
                                    echo htmlspecialchars($nombreEnc);
                                    ?>
                                </td>
                                <td><?php echo htmlspecialchars((string)($enc['cargo'] ?? '')); ?></td>
                                <td>
                                    <div><?php echo htmlspecialchars((string)($enc['telefono'] ?? '')); ?></div>
                                    <div><?php echo htmlspecialchars((string)($enc['correo'] ?? '')); ?></div>
                                </td>
                                <td>
                                    <?php if ((int)($enc['es_principal'] ?? 0) === 1): ?>
                                        <span class="status-pill success">SI</span>
                                    <?php else: ?>
                                        <span class="status-pill warning">NO</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ((int)($enc['es_firmante'] ?? 0) === 1): ?>
                                        <span class="status-pill success">SI</span>
                                    <?php else: ?>
                                        <span class="status-pill warning">NO</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ((int)($enc['activo'] ?? 0) === 1): ?>
                                        <span class="status-pill success">ACTIVO</span>
                                    <?php else: ?>
                                        <span class="status-pill danger">INACTIVO</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="action" value="definir_principal">
                                            <input type="hidden" name="encargado_id" value="<?php echo (int)($enc['id'] ?? 0); ?>">
                                            <input type="hidden" name="dependencia_id" value="<?php echo (int)($enc['dependencia_id'] ?? 0); ?>">
                                            <button class="btn btn-sm btn-outline-brand" type="submit">Principal</button>
                                        </form>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="action" value="cambiar_estado_encargado">
                                            <input type="hidden" name="encargado_id" value="<?php echo (int)($enc['id'] ?? 0); ?>">
                                            <input type="hidden" name="nuevo_estado" value="<?php echo ((int)($enc['activo'] ?? 0) === 1) ? '0' : '1'; ?>">
                                            <button class="btn btn-sm <?php echo ((int)($enc['activo'] ?? 0) === 1) ? 'btn-outline-danger' : 'btn-outline-success'; ?>" type="submit">
                                                <?php echo ((int)($enc['activo'] ?? 0) === 1) ? 'Inactivar' : 'Activar'; ?>
                                            </button>
                                        </form>
                                    </div>
                                </td>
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
    'pageTitle' => 'Dependencias',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'vinc_dependencias',
    'menu' => $menu,
    'moduleMenu' => $moduleMenu,
    'breadcrumbs' => [
        ['label' => 'Inicio'],
        ['label' => 'Vinculacion'],
        ['label' => 'Dependencias'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
