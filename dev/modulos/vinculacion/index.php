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

$requiredTables = [
    'vinc_dependencias',
    'vinc_encargados_dependencia',
    'vinc_catalogo_documentos',
    'vinc_documentos_reglas',
    'vinc_expedientes',
    'vinc_control_documental',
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

$stats = [
    'dependencias_activas' => 0,
    'encargados_activos' => 0,
    'expedientes_abiertos' => 0,
    'documentos_pendientes' => 0,
];

if ($ready) {
    $queries = [
        'dependencias_activas' => 'SELECT COUNT(*) AS total FROM vinc_dependencias WHERE activa = 1',
        'encargados_activos' => 'SELECT COUNT(*) AS total FROM vinc_encargados_dependencia WHERE activo = 1',
        'expedientes_abiertos' => 'SELECT COUNT(*) AS total FROM vinc_expedientes WHERE estatus <> "CERRADO"',
        'documentos_pendientes' => 'SELECT COUNT(*) AS total FROM vinc_control_documental WHERE estatus = "PENDIENTE"',
    ];

    foreach ($queries as $key => $sql) {
        $result = $link->query($sql);
        if ($result) {
            $row = $result->fetch_assoc();
            $stats[$key] = (int)($row['total'] ?? 0);
        }
    }
}

ob_start();
?>
<?php if (!$ready): ?>
    <div class="alert alert-warning reveal" role="alert">
        Fase 1 de Vinculacion detectada como pendiente en BD. Ejecuta el script
        <strong>dev/database/007_vinculacion_phase1.sql</strong> para habilitar el modulo.
        <br>
        Tablas faltantes: <?php echo htmlspecialchars(implode(', ', $missingTables)); ?>
    </div>
<?php endif; ?>

<div class="card card-institucional reveal mb-3">
    <div class="card-body d-flex flex-wrap justify-content-between gap-2">
        <div>
            <h5 class="mb-1">Panel de Vinculacion</h5>
            <p class="mb-0 text-muted">
                Gestion central de Servicio Social y Practicas Profesionales dentro del ERP.
            </p>
        </div>
        <div class="text-muted small">
            <div>Rol: <strong><?php echo htmlspecialchars((string)($currentUser['role'] ?? '')); ?></strong></div>
            <div>Fase activa: <strong>Fase 1</strong></div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Dependencias activas</p>
            <p class="metric-value"><?php echo $stats['dependencias_activas']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Encargados activos</p>
            <p class="metric-value"><?php echo $stats['encargados_activos']; ?></p>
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

<div class="row g-3">
    <div class="col-12 col-xl-4 reveal">
        <div class="card card-institucional h-100">
            <div class="card-header">Catalogos</div>
            <div class="card-body d-grid gap-2">
                <a class="btn btn-brand" href="/dev/modulos/vinculacion/dependencias.php">Dependencias y encargados</a>
                <p class="mb-0 text-muted small">Las dependencias son compartidas para SS y Practicas Profesionales.</p>
            </div>
        </div>
    </div>
    <div class="col-12 col-xl-4 reveal">
        <div class="card card-institucional h-100">
            <div class="card-header">Servicio Social</div>
            <div class="card-body d-grid gap-2">
                <a class="btn btn-brand" href="/dev/modulos/vinculacion/servicio_social.php">Abrir vista de Servicio Social</a>
                <a class="btn btn-outline-brand" href="/dev/modulos/vinculacion/periodo_servicio_social.php">Configurar periodo SS</a>
                <p class="mb-0 text-muted small">Documentos, fechas de reportes, membretes, expedientes y control.</p>
            </div>
        </div>
    </div>
    <div class="col-12 col-xl-4 reveal">
        <div class="card card-institucional h-100">
            <div class="card-header">Practicas Profesionales</div>
            <div class="card-body d-grid gap-2">
                <a class="btn btn-brand" href="/dev/modulos/vinculacion/practicas_profesionales.php">Abrir vista de Practicas</a>
                <a class="btn btn-outline-brand" href="/dev/modulos/vinculacion/periodo_practicas.php">Configurar periodo PP</a>
                <p class="mb-0 text-muted small">Gestion separada para evitar mezclar papeles y seguimiento de SS.</p>
            </div>
        </div>
    </div>
</div>
<?php
$contentHtml = (string)ob_get_clean();

render_app_layout([
    'pageTitle' => 'Vinculacion',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'vinc_panel',
    'menu' => $menu,
    'moduleMenu' => $moduleMenu,
    'breadcrumbs' => [
        ['label' => 'Inicio'],
        ['label' => 'Vinculacion'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
