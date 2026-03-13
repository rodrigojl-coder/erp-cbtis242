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

$pageTitle = defined('VINC_PAGE_TITLE') ? (string)constant('VINC_PAGE_TITLE') : ('Vinculacion - Periodo ' . $tipoLabel);
$activeMenu = defined('VINC_ACTIVE_MENU') ? (string)constant('VINC_ACTIVE_MENU') : 'vinc_servicio_social_periodo';
$redirectPath = '/dev/modulos/vinculacion/' . (($tipoTramite === 'SERVICIO_SOCIAL') ? 'periodo_servicio_social.php' : 'periodo_practicas.php');

$okMessage = isset($_GET['ok']) ? trim((string)$_GET['ok']) : null;
$errMessage = isset($_GET['err']) ? trim((string)$_GET['err']) : null;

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
    'periodo_inicio',
    'periodo_fin',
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
    $errMessage = 'No se pudo habilitar la configuracion de periodos. Ejecuta 007_vinculacion_phase1.sql y 009_vinculacion_plantel_periodos.sql. ' . implode(' | ', $schemaIssues);
}

$isValidDate = static function (string $value): bool {
    if ($value === '') {
        return false;
    }

    $date = DateTime::createFromFormat('Y-m-d', $value);
    return $date instanceof DateTime && $date->format('Y-m-d') === $value;
};

$defaultGeneralConfig = [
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

$fetchConfigByTipo = static function (mysqli $db, string $tipo): ?array {
    $tipoEsc = $db->real_escape_string($tipo);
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
            periodo_inicio,
            periodo_fin,
            activa
         FROM vinc_plantel_config
         WHERE tipo_tramite = '{$tipoEsc}'
         LIMIT 1"
    );

    $row = $result ? $result->fetch_assoc() : null;
    return is_array($row) ? $row : null;
};

$configGeneral = null;
$configTramite = null;

if ($operationsEnabled) {
    $configGeneral = $fetchConfigByTipo($link, 'GENERAL');

    if (!is_array($configGeneral)) {
        $stmtInsertGeneral = $link->prepare(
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
                periodo_inicio,
                periodo_fin,
                activa
             ) VALUES (?, "GENERAL", ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, NULL, 1)'
        );

        if ($stmtInsertGeneral) {
            $clavePlantel = (string)$defaultGeneralConfig['clave_plantel'];
            $nombre = (string)$defaultGeneralConfig['nombre'];
            $siglas = (string)$defaultGeneralConfig['siglas'];
            $claveCct = (string)$defaultGeneralConfig['clave_cct'];
            $profesionDirector = (string)$defaultGeneralConfig['profesion_director'];
            $directorNombre = (string)$defaultGeneralConfig['director_nombre'];
            $calle = (string)$defaultGeneralConfig['calle'];
            $numeroExterior = (string)$defaultGeneralConfig['numero_exterior'];
            $colonia = (string)$defaultGeneralConfig['colonia'];
            $municipio = (string)$defaultGeneralConfig['municipio'];
            $codigoPostal = (string)$defaultGeneralConfig['codigo_postal'];
            $telefono = (string)$defaultGeneralConfig['telefono'];
            $correo = (string)$defaultGeneralConfig['correo'];

            $stmtInsertGeneral->bind_param(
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
            $stmtInsertGeneral->execute();
            $stmtInsertGeneral->close();
        }

        $configGeneral = $fetchConfigByTipo($link, 'GENERAL');
    }

    if (!is_array($configGeneral)) {
        $operationsEnabled = false;
        $schemaIssues[] = 'No existe registro GENERAL en vinc_plantel_config';
        if ($errMessage === null) {
            $errMessage = 'No se pudo inicializar la configuracion GENERAL del plantel.';
        }
    }
}

if ($operationsEnabled) {
    $configTramite = $fetchConfigByTipo($link, $tipoTramite);

    if (!is_array($configTramite) && is_array($configGeneral)) {
        $stmtInsertTramite = $link->prepare(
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
                periodo_inicio,
                periodo_fin,
                activa
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, NULL, 1)
             ON DUPLICATE KEY UPDATE updated_at = CURRENT_TIMESTAMP'
        );

        if ($stmtInsertTramite) {
            $clavePlantel = (string)($configGeneral['clave_plantel'] ?? 'CBTIS242');
            $nombre = (string)($configGeneral['nombre'] ?? $defaultGeneralConfig['nombre']);
            $siglas = (string)($configGeneral['siglas'] ?? $defaultGeneralConfig['siglas']);
            $claveCct = (string)($configGeneral['clave_cct'] ?? $defaultGeneralConfig['clave_cct']);
            $profesionDirector = (string)($configGeneral['profesion_director'] ?? $defaultGeneralConfig['profesion_director']);
            $directorNombre = (string)($configGeneral['director_nombre'] ?? $defaultGeneralConfig['director_nombre']);
            $calle = (string)($configGeneral['calle'] ?? $defaultGeneralConfig['calle']);
            $numeroExterior = (string)($configGeneral['numero_exterior'] ?? $defaultGeneralConfig['numero_exterior']);
            $colonia = (string)($configGeneral['colonia'] ?? $defaultGeneralConfig['colonia']);
            $municipio = (string)($configGeneral['municipio'] ?? $defaultGeneralConfig['municipio']);
            $codigoPostal = (string)($configGeneral['codigo_postal'] ?? $defaultGeneralConfig['codigo_postal']);
            $telefono = (string)($configGeneral['telefono'] ?? $defaultGeneralConfig['telefono']);
            $correo = (string)($configGeneral['correo'] ?? $defaultGeneralConfig['correo']);

            $stmtInsertTramite->bind_param(
                'ssssssssssssss',
                $clavePlantel,
                $tipoTramite,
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
            $stmtInsertTramite->execute();
            $stmtInsertTramite->close();
        }

        $configTramite = $fetchConfigByTipo($link, $tipoTramite);
    }

    if (!is_array($configTramite)) {
        $operationsEnabled = false;
        $schemaIssues[] = 'No se pudo crear/obtener configuracion para ' . $tipoTramite;
        if ($errMessage === null) {
            $errMessage = 'No se pudo cargar la configuracion del tramite.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $operationsEnabled && is_array($configTramite)) {
    $action = trim((string)($_POST['action'] ?? ''));

    if ($action === 'guardar_periodo') {
        $periodoInicio = trim((string)($_POST['periodo_inicio'] ?? ''));
        $periodoFin = trim((string)($_POST['periodo_fin'] ?? ''));
        $configId = (int)($configTramite['id'] ?? 0);

        if ($configId <= 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se encontro configuracion valida para guardar'));
            exit;
        }

        if ($periodoInicio === '' || $periodoFin === '') {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Captura fecha de inicio y fecha de termino'));
            exit;
        }

        if (!$isValidDate($periodoInicio) || !$isValidDate($periodoFin)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Las fechas deben tener formato valido AAAA-MM-DD'));
            exit;
        }

        if (strcmp($periodoFin, $periodoInicio) < 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('La fecha de termino no puede ser menor a la fecha de inicio'));
            exit;
        }

        $stmtUpdate = $link->prepare(
            'UPDATE vinc_plantel_config
             SET periodo_inicio = ?,
                 periodo_fin = ?,
                 activa = 1,
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = ?
             LIMIT 1'
        );

        if (!$stmtUpdate) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar la actualizacion de periodo'));
            exit;
        }

        $stmtUpdate->bind_param('ssi', $periodoInicio, $periodoFin, $configId);
        if (!$stmtUpdate->execute()) {
            $stmtUpdate->close();
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo guardar el periodo'));
            exit;
        }

        $stmtUpdate->close();
        header('Location: ' . $redirectPath . '?ok=' . urlencode('Periodo de ' . $tipoLabel . ' guardado correctamente'));
        exit;
    }

    header('Location: ' . $redirectPath . '?err=' . urlencode('Accion no reconocida'));
    exit;
}

if ($operationsEnabled) {
    $configGeneral = $fetchConfigByTipo($link, 'GENERAL');
    $configTramite = $fetchConfigByTipo($link, $tipoTramite);

    if (!is_array($configGeneral) || !is_array($configTramite)) {
        $operationsEnabled = false;
        $schemaIssues[] = 'No se pudo recargar configuracion de plantel/tramite';
        if ($errMessage === null) {
            $errMessage = 'No se pudo recargar la configuracion despues de guardar.';
        }
    }
}

$periodoInicioActual = is_array($configTramite) ? trim((string)($configTramite['periodo_inicio'] ?? '')) : '';
$periodoFinActual = is_array($configTramite) ? trim((string)($configTramite['periodo_fin'] ?? '')) : '';
$periodoConfigurado = ($periodoInicioActual !== '' && $periodoFinActual !== '');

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
            <h5 class="mb-1">Periodo de <?php echo htmlspecialchars($tipoLabel); ?></h5>
            <p class="mb-0 text-muted">Configura la fecha de inicio y termino global para este tramite.</p>
        </div>
        <div class="text-muted small">
            <div>Tramite: <strong><?php echo htmlspecialchars($tipoLabel); ?></strong></div>
            <div>Estatus: <strong><?php echo $periodoConfigurado ? 'CONFIGURADO' : 'PENDIENTE'; ?></strong></div>
        </div>
    </div>
</div>

<?php if (!$operationsEnabled): ?>
    <div class="alert alert-warning reveal" role="alert">
        Pendiente de habilitar esquema para periodos de tramite. Detalle: <?php echo htmlspecialchars(implode(' | ', $schemaIssues)); ?>
    </div>
<?php else: ?>
    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-6 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Datos de referencia del plantel</div>
                <div class="card-body">
                    <div><strong>Escuela:</strong> <?php echo htmlspecialchars((string)($configGeneral['nombre'] ?? '')); ?></div>
                    <div><strong>CCT:</strong> <?php echo htmlspecialchars((string)($configGeneral['clave_cct'] ?? '')); ?></div>
                    <div><strong>Siglas:</strong> <?php echo htmlspecialchars((string)($configGeneral['siglas'] ?? '')); ?></div>
                    <div><strong>Director(a):</strong> <?php echo htmlspecialchars(trim((string)($configGeneral['profesion_director'] ?? '') . ' ' . (string)($configGeneral['director_nombre'] ?? ''))); ?></div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Periodo actual</div>
                <div class="card-body">
                    <?php if ($periodoConfigurado): ?>
                        <div><strong>Inicio:</strong> <?php echo htmlspecialchars($periodoInicioActual); ?></div>
                        <div><strong>Termino:</strong> <?php echo htmlspecialchars($periodoFinActual); ?></div>
                    <?php else: ?>
                        <p class="text-muted mb-0">Aun no hay periodo configurado para este tramite.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="card card-institucional reveal">
        <div class="card-header">Guardar periodo de <?php echo htmlspecialchars($tipoLabel); ?></div>
        <div class="card-body">
            <form method="POST" class="row g-2">
                <input type="hidden" name="action" value="guardar_periodo">
                <div class="col-12 col-md-6">
                    <label class="form-label">Fecha de inicio</label>
                    <input
                        class="form-control"
                        type="date"
                        name="periodo_inicio"
                        value="<?php echo htmlspecialchars($periodoInicioActual); ?>"
                        required
                    >
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label">Fecha de termino</label>
                    <input
                        class="form-control"
                        type="date"
                        name="periodo_fin"
                        value="<?php echo htmlspecialchars($periodoFinActual); ?>"
                        required
                    >
                </div>
                <div class="col-12 d-flex justify-content-between align-items-center mt-2">
                    <small class="text-muted">Este periodo es independiente para <?php echo htmlspecialchars($tipoLabel); ?>.</small>
                    <button class="btn btn-brand" type="submit">Guardar periodo</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>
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
        ['label' => 'Periodo'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
