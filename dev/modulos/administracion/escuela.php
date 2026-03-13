<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/AppLayout.php';

auth_require_login('/dev');
auth_require_module_access('administracion', '/dev');

$currentUser = auth_current_user() ?? [
    'name' => 'Usuario',
    'role' => 'ADMIN',
    'is_superrole' => false,
];

$menu = auth_menu_for_user('/dev', $currentUser);
$homeUrl = auth_home_path_for_user($currentUser);
$redirectPath = '/dev/modulos/administracion/escuela.php';

$okMessage = isset($_GET['ok']) ? trim((string)($_GET['ok'] ?? '')) : null;
$errMessage = isset($_GET['err']) ? trim((string)($_GET['err'] ?? '')) : null;

$requiredColumns = [
    'id',
    'clave_plantel',
    'tipo_tramite',
    'nombre',
    'siglas',
    'clave_cct',
    'profesion_director',
    'director_nombre',
    'calle',
    'numero_exterior',
    'colonia',
    'municipio',
    'codigo_postal',
    'telefono',
    'correo',
    'activa',
];

$schemaIssues = [];
$tableExists = $link->query("SHOW TABLES LIKE 'vinc_plantel_config'");
if (!$tableExists || (int)$tableExists->num_rows === 0) {
    $schemaIssues[] = 'Tabla faltante: vinc_plantel_config';
} else {
    foreach ($requiredColumns as $column) {
        $columnEscaped = $link->real_escape_string($column);
        $columnExists = $link->query("SHOW COLUMNS FROM vinc_plantel_config LIKE '{$columnEscaped}'");
        if (!$columnExists || (int)$columnExists->num_rows === 0) {
            $schemaIssues[] = 'Columna faltante: vinc_plantel_config.' . $column;
        }
    }
}

$operationsEnabled = ($schemaIssues === []);
if (!$operationsEnabled && $errMessage === null) {
    $errMessage = 'No se pudo habilitar la edicion de datos de escuela. Ejecuta 007_vinculacion_phase1.sql. ' . implode(' | ', $schemaIssues);
}

$defaultSchoolData = [
    'clave_plantel' => 'CBTIS242',
    'nombre' => 'CENTRO DE BACHILLERATO TECNOLOGICO INDUSTRIAL Y DE SERVICIOS NO. 242',
    'siglas' => 'CBTis No. 242',
    'clave_cct' => '21DCT0242R',
    'profesion_director' => 'MTRA.',
    'director_nombre' => 'MARIA DEL CARMEN LOPEZ ROMERO',
    'calle' => 'CARRETERA CUETZALAN - ZACAPOAXTLA',
    'numero_exterior' => 'KM. 2.5',
    'colonia' => 'PAHPATAPAN',
    'municipio' => 'CUETZALAN DEL PROGRESO, PUE.',
    'codigo_postal' => '73560',
    'telefono' => '2333310581',
    'correo' => 'cbtis242_dir@dgeti.edu.mx',
];

$toNull = static function (string $value): ?string {
    $value = trim($value);
    return $value === '' ? null : $value;
};

$fetchGeneralConfig = static function (mysqli $db): ?array {
    $result = $db->query(
        "SELECT
            id,
            clave_plantel,
            tipo_tramite,
            nombre,
            siglas,
            clave_cct,
            profesion_director,
            director_nombre,
            calle,
            numero_exterior,
            colonia,
            municipio,
            codigo_postal,
            telefono,
            correo,
            activa
         FROM vinc_plantel_config
         WHERE tipo_tramite = 'GENERAL'
         LIMIT 1"
    );

    $row = $result ? $result->fetch_assoc() : null;
    return is_array($row) ? $row : null;
};

$ensureGeneralConfig = static function (mysqli $db, array $defaults) use ($fetchGeneralConfig): ?array {
    $config = $fetchGeneralConfig($db);
    if (is_array($config)) {
        return $config;
    }

    $stmt = $db->prepare(
        'INSERT INTO vinc_plantel_config (
            clave_plantel,
            tipo_tramite,
            nombre,
            siglas,
            clave_cct,
            profesion_director,
            director_nombre,
            calle,
            numero_exterior,
            colonia,
            municipio,
            codigo_postal,
            telefono,
            correo,
            activa
         ) VALUES (?, "GENERAL", ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
    );

    if (!$stmt) {
        return null;
    }

    $clavePlantel = (string)($defaults['clave_plantel'] ?? 'CBTIS242');
    $nombre = (string)($defaults['nombre'] ?? 'PLANTEL CBTIS 242');
    $siglas = (string)($defaults['siglas'] ?? 'CBTIS 242');
    $claveCct = (string)($defaults['clave_cct'] ?? '');
    $profesionDirector = (string)($defaults['profesion_director'] ?? '');
    $directorNombre = (string)($defaults['director_nombre'] ?? '');
    $calle = (string)($defaults['calle'] ?? '');
    $numeroExterior = (string)($defaults['numero_exterior'] ?? '');
    $colonia = (string)($defaults['colonia'] ?? '');
    $municipio = (string)($defaults['municipio'] ?? '');
    $codigoPostal = (string)($defaults['codigo_postal'] ?? '');
    $telefono = (string)($defaults['telefono'] ?? '');
    $correo = (string)($defaults['correo'] ?? '');

    $stmt->bind_param(
        'sssssssssssss',
        $clavePlantel,
        $nombre,
        $siglas,
        $claveCct,
        $profesionDirector,
        $directorNombre,
        $calle,
        $numeroExterior,
        $colonia,
        $municipio,
        $codigoPostal,
        $telefono,
        $correo
    );

    $stmt->execute();
    $stmt->close();

    return $fetchGeneralConfig($db);
};

$ensureTramiteRows = static function (mysqli $db, array $general): void {
    $tipos = ['SERVICIO_SOCIAL', 'PRACTICAS_PROFESIONALES'];

    $stmt = $db->prepare(
        'INSERT INTO vinc_plantel_config (
            clave_plantel,
            tipo_tramite,
            nombre,
            siglas,
            clave_cct,
            profesion_director,
            director_nombre,
            calle,
            numero_exterior,
            colonia,
            municipio,
            codigo_postal,
            telefono,
            correo,
            activa
         ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
         ON DUPLICATE KEY UPDATE updated_at = updated_at'
    );

    if (!$stmt) {
        throw new RuntimeException('No se pudo preparar la inicializacion de filas SS/PP.');
    }

    foreach ($tipos as $tipo) {
        $clavePlantel = (string)($general['clave_plantel'] ?? 'CBTIS242');
        $nombre = (string)($general['nombre'] ?? 'PLANTEL CBTIS 242');
        $siglas = (string)($general['siglas'] ?? '');
        $claveCct = (string)($general['clave_cct'] ?? '');
        $profesionDirector = (string)($general['profesion_director'] ?? '');
        $directorNombre = (string)($general['director_nombre'] ?? '');
        $calle = (string)($general['calle'] ?? '');
        $numeroExterior = (string)($general['numero_exterior'] ?? '');
        $colonia = (string)($general['colonia'] ?? '');
        $municipio = (string)($general['municipio'] ?? '');
        $codigoPostal = (string)($general['codigo_postal'] ?? '');
        $telefono = (string)($general['telefono'] ?? '');
        $correo = (string)($general['correo'] ?? '');

        $stmt->bind_param(
            'ssssssssssssss',
            $clavePlantel,
            $tipo,
            $nombre,
            $siglas,
            $claveCct,
            $profesionDirector,
            $directorNombre,
            $calle,
            $numeroExterior,
            $colonia,
            $municipio,
            $codigoPostal,
            $telefono,
            $correo
        );

        if (!$stmt->execute()) {
            $stmt->close();
            throw new RuntimeException('No se pudo inicializar configuracion para ' . $tipo . '.');
        }
    }

    $stmt->close();
};

$plantelConfig = null;

if ($operationsEnabled) {
    $plantelConfig = $ensureGeneralConfig($link, $defaultSchoolData);

    if (!is_array($plantelConfig)) {
        $operationsEnabled = false;
        if ($errMessage === null) {
            $errMessage = 'No se pudo inicializar la configuracion GENERAL del plantel.';
        }
    } else {
        try {
            $ensureTramiteRows($link, $plantelConfig);
        } catch (Throwable $e) {
            $operationsEnabled = false;
            if ($errMessage === null) {
                $errMessage = $e->getMessage();
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $operationsEnabled && is_array($plantelConfig)) {
    $action = trim((string)($_POST['action'] ?? ''));

    if ($action === 'guardar_escuela') {
        $nombre = trim((string)($_POST['nombre'] ?? ''));
        $claveCct = strtoupper(trim((string)($_POST['clave_cct'] ?? '')));
        $siglas = trim((string)($_POST['siglas'] ?? ''));
        $profesionDirector = strtoupper(trim((string)($_POST['profesion_director'] ?? '')));
        $directorNombre = trim((string)($_POST['director_nombre'] ?? ''));
        $calle = trim((string)($_POST['calle'] ?? ''));
        $numeroExterior = trim((string)($_POST['numero_exterior'] ?? ''));
        $colonia = trim((string)($_POST['colonia'] ?? ''));
        $municipio = trim((string)($_POST['municipio'] ?? ''));
        $codigoPostal = trim((string)($_POST['codigo_postal'] ?? ''));
        $telefono = trim((string)($_POST['telefono'] ?? ''));
        $correo = strtolower(trim((string)($_POST['correo'] ?? '')));

        if ($nombre === '') {
            header('Location: ' . $redirectPath . '?err=' . urlencode('El nombre de la escuela es obligatorio'));
            exit;
        }

        if (strlen($nombre) > 190 || strlen($siglas) > 60 || strlen($claveCct) > 40 || strlen($profesionDirector) > 60 || strlen($directorNombre) > 190) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Revisa longitudes: nombre, siglas, CCT, profesion o director exceden el maximo permitido'));
            exit;
        }

        if (strlen($calle) > 150 || strlen($numeroExterior) > 20 || strlen($colonia) > 120 || strlen($municipio) > 120 || strlen($codigoPostal) > 10 || strlen($telefono) > 20 || strlen($correo) > 190) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Revisa longitudes en direccion, contacto o correo'));
            exit;
        }

        if ($correo !== '' && filter_var($correo, FILTER_VALIDATE_EMAIL) === false) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('El correo no tiene formato valido'));
            exit;
        }

        $nombreDb = $nombre;
        $siglasDb = $toNull($siglas);
        $claveCctDb = $toNull($claveCct);
        $profesionDirectorDb = $toNull($profesionDirector);
        $directorNombreDb = $toNull($directorNombre);
        $calleDb = $toNull($calle);
        $numeroExteriorDb = $toNull($numeroExterior);
        $coloniaDb = $toNull($colonia);
        $municipioDb = $toNull($municipio);
        $codigoPostalDb = $toNull($codigoPostal);
        $telefonoDb = $toNull($telefono);
        $correoDb = $toNull($correo);
        $clavePlantel = (string)($plantelConfig['clave_plantel'] ?? 'CBTIS242');

        try {
            $link->begin_transaction();

            $ensureTramiteRows($link, $plantelConfig);

            $stmtUpdate = $link->prepare(
                'UPDATE vinc_plantel_config
                 SET nombre = ?,
                     siglas = ?,
                     clave_cct = ?,
                     profesion_director = ?,
                     director_nombre = ?,
                     calle = ?,
                     numero_exterior = ?,
                     colonia = ?,
                     municipio = ?,
                     codigo_postal = ?,
                     telefono = ?,
                     correo = ?,
                     activa = 1,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE clave_plantel = ?'
            );

            if (!$stmtUpdate) {
                throw new RuntimeException('No se pudo preparar la actualizacion de datos de escuela.');
            }

            $stmtUpdate->bind_param(
                'sssssssssssss',
                $nombreDb,
                $siglasDb,
                $claveCctDb,
                $profesionDirectorDb,
                $directorNombreDb,
                $calleDb,
                $numeroExteriorDb,
                $coloniaDb,
                $municipioDb,
                $codigoPostalDb,
                $telefonoDb,
                $correoDb,
                $clavePlantel
            );

            if (!$stmtUpdate->execute()) {
                $stmtUpdate->close();
                throw new RuntimeException('No se pudieron guardar los datos de escuela.');
            }

            $stmtUpdate->close();
            $link->commit();

            header('Location: ' . $redirectPath . '?ok=' . urlencode('Datos de escuela guardados correctamente'));
            exit;
        } catch (Throwable $e) {
            $link->rollback();
            header('Location: ' . $redirectPath . '?err=' . urlencode($e->getMessage()));
            exit;
        }
    }

    header('Location: ' . $redirectPath . '?err=' . urlencode('Accion no reconocida'));
    exit;
}

if ($operationsEnabled) {
    $plantelConfig = $fetchGeneralConfig($link);
    if (!is_array($plantelConfig)) {
        $operationsEnabled = false;
        if ($errMessage === null) {
            $errMessage = 'No se pudo recuperar configuracion general despues de cargar la pagina.';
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

<div class="card card-institucional reveal mb-3">
    <div class="card-body d-flex flex-wrap justify-content-between gap-2">
        <div>
            <h5 class="mb-1">Datos institucionales de la escuela</h5>
            <p class="mb-0 text-muted">Configura informacion oficial para cartas, membretes y reportes de Vinculacion.</p>
        </div>
        <div class="text-muted small">
            <div>Modulo: <strong>Administracion</strong></div>
            <div>Ambito: <strong>GENERAL + SS + PP</strong></div>
        </div>
    </div>
</div>

<?php if (!$operationsEnabled): ?>
    <div class="alert alert-warning reveal" role="alert">
        Pendiente habilitar esquema de plantel para Vinculacion. Detalle: <?php echo htmlspecialchars(implode(' | ', $schemaIssues)); ?>
    </div>
<?php else: ?>
    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-8 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Editar informacion de escuela</div>
                <div class="card-body">
                    <form method="POST" class="row g-2">
                        <input type="hidden" name="action" value="guardar_escuela">

                        <div class="col-12">
                            <label class="form-label">Nombre oficial de la escuela</label>
                            <input
                                class="form-control"
                                type="text"
                                name="nombre"
                                maxlength="190"
                                value="<?php echo htmlspecialchars((string)($plantelConfig['nombre'] ?? '')); ?>"
                                required
                            >
                        </div>

                        <div class="col-12 col-md-6">
                            <label class="form-label">Clave de su escuela (CCT)</label>
                            <input
                                class="form-control"
                                type="text"
                                name="clave_cct"
                                maxlength="40"
                                value="<?php echo htmlspecialchars((string)($plantelConfig['clave_cct'] ?? '')); ?>"
                            >
                        </div>

                        <div class="col-12 col-md-6">
                            <label class="form-label">Siglas de su escuela</label>
                            <input
                                class="form-control"
                                type="text"
                                name="siglas"
                                maxlength="60"
                                value="<?php echo htmlspecialchars((string)($plantelConfig['siglas'] ?? '')); ?>"
                            >
                        </div>

                        <div class="col-12 col-md-4">
                            <label class="form-label">Profesion</label>
                            <input
                                class="form-control"
                                type="text"
                                name="profesion_director"
                                maxlength="60"
                                placeholder="MTRA., LIC., ING."
                                value="<?php echo htmlspecialchars((string)($plantelConfig['profesion_director'] ?? '')); ?>"
                            >
                        </div>

                        <div class="col-12 col-md-8">
                            <label class="form-label">Nombre del Director(a)</label>
                            <input
                                class="form-control"
                                type="text"
                                name="director_nombre"
                                maxlength="190"
                                value="<?php echo htmlspecialchars((string)($plantelConfig['director_nombre'] ?? '')); ?>"
                            >
                        </div>

                        <div class="col-12 col-md-8">
                            <label class="form-label">Calle</label>
                            <input
                                class="form-control"
                                type="text"
                                name="calle"
                                maxlength="150"
                                value="<?php echo htmlspecialchars((string)($plantelConfig['calle'] ?? '')); ?>"
                            >
                        </div>

                        <div class="col-12 col-md-4">
                            <label class="form-label">Numero</label>
                            <input
                                class="form-control"
                                type="text"
                                name="numero_exterior"
                                maxlength="20"
                                value="<?php echo htmlspecialchars((string)($plantelConfig['numero_exterior'] ?? '')); ?>"
                            >
                        </div>

                        <div class="col-12 col-md-6">
                            <label class="form-label">Colonia</label>
                            <input
                                class="form-control"
                                type="text"
                                name="colonia"
                                maxlength="120"
                                value="<?php echo htmlspecialchars((string)($plantelConfig['colonia'] ?? '')); ?>"
                            >
                        </div>

                        <div class="col-12 col-md-4">
                            <label class="form-label">Municipio</label>
                            <input
                                class="form-control"
                                type="text"
                                name="municipio"
                                maxlength="120"
                                value="<?php echo htmlspecialchars((string)($plantelConfig['municipio'] ?? '')); ?>"
                            >
                        </div>

                        <div class="col-12 col-md-2">
                            <label class="form-label">C.P.</label>
                            <input
                                class="form-control"
                                type="text"
                                name="codigo_postal"
                                maxlength="10"
                                value="<?php echo htmlspecialchars((string)($plantelConfig['codigo_postal'] ?? '')); ?>"
                            >
                        </div>

                        <div class="col-12 col-md-6">
                            <label class="form-label">Telefono</label>
                            <input
                                class="form-control"
                                type="text"
                                name="telefono"
                                maxlength="20"
                                value="<?php echo htmlspecialchars((string)($plantelConfig['telefono'] ?? '')); ?>"
                            >
                        </div>

                        <div class="col-12 col-md-6">
                            <label class="form-label">E-mail</label>
                            <input
                                class="form-control"
                                type="email"
                                name="correo"
                                maxlength="190"
                                value="<?php echo htmlspecialchars((string)($plantelConfig['correo'] ?? '')); ?>"
                            >
                        </div>

                        <div class="col-12 d-flex justify-content-between align-items-center mt-2">
                            <small class="text-muted">Clave plantel interna: <?php echo htmlspecialchars((string)($plantelConfig['clave_plantel'] ?? 'CBTIS242')); ?></small>
                            <button class="btn btn-brand" type="submit">Guardar datos de escuela</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-4 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Accesos relacionados</div>
                <div class="card-body d-grid gap-2">
                    <a class="btn btn-outline-brand" href="/dev/modulos/vinculacion/periodo_servicio_social.php">Configurar periodo de Servicio Social</a>
                    <a class="btn btn-outline-brand" href="/dev/modulos/vinculacion/periodo_practicas.php">Configurar periodo de Practicas</a>
                    <a class="btn btn-outline-brand" href="/dev/modulos/administracion/membretadas.php">Administrar membretadas</a>
                    <p class="mb-0 text-muted small">Los periodos de SS/PP se gestionan por tramite desde Vinculacion.</p>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>
<?php
$contentHtml = (string)ob_get_clean();

render_app_layout([
    'pageTitle' => 'Administracion - Datos de escuela',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'administracion',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio', 'url' => '/dev/index.php'],
        ['label' => 'Administracion', 'url' => '/dev/modulos/administracion/index.php'],
        ['label' => 'Datos de escuela'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
