<?php
declare(strict_types=1);

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/app/Core/Auth.php';
require_once __DIR__ . '/app/Core/AppLayout.php';

auth_require_login('/dev');

$currentUser = auth_current_user() ?? [
    'name' => 'Usuario',
    'role' => 'ROL',
    'is_superrole' => false,
];

$role = (string)($currentUser['role'] ?? '');
$accessDenied = isset($_GET['denied']) && $_GET['denied'] === '1';

if ($role === 'ALUMNO') {
    header('Location: /dev/modulos/alumno/portal.php');
    exit;
}

if ($role === 'DOCENTE') {
    $redirect = '/dev/modulos/docentes/index.php';
    if ($accessDenied) {
        $redirect .= '?err=' . urlencode('Tu rol actual no tiene acceso a ese modulo.');
    }

    header('Location: ' . $redirect);
    exit;
}

$menu = auth_menu_for_user('/dev', $currentUser);

$tableExists = static function (mysqli $db, string $tableName): bool {
    $escaped = $db->real_escape_string($tableName);
    $result = $db->query("SHOW TABLES LIKE '{$escaped}'");
    return $result !== false && (int)$result->num_rows > 0;
};

$fetchScalarInt = static function (mysqli $db, string $sql): ?int {
    $result = $db->query($sql);
    if (!$result) {
        return null;
    }

    $row = $result->fetch_row();
    if (!is_array($row) || !array_key_exists(0, $row) || $row[0] === null) {
        return null;
    }

    return (int)$row[0];
};

$formatMetric = static function (?int $value): string {
    return $value === null ? '--' : number_format($value);
};

$stats = [
    'usuarios_activos' => null,
    'alumnos_activos' => null,
    'docentes_con_carga' => null,
    'incidencias_abiertas' => null,
];

if ($tableExists($link, 'usuarios')) {
    $stats['usuarios_activos'] = $fetchScalarInt($link, 'SELECT COUNT(*) FROM usuarios WHERE activo = 1');
}

if ($tableExists($link, 'alumnos')) {
    $stats['alumnos_activos'] = $fetchScalarInt($link, 'SELECT COUNT(*) FROM alumnos WHERE activo = 1');
}

if ($tableExists($link, 'cargas_docentes')) {
    $stats['docentes_con_carga'] = $fetchScalarInt($link, 'SELECT COUNT(DISTINCT docente_id) FROM cargas_docentes');
}

if ($tableExists($link, 'incidencias_alumnos')) {
    $stats['incidencias_abiertas'] = $fetchScalarInt(
        $link,
        'SELECT COUNT(*) FROM incidencias_alumnos WHERE UPPER(estatus) IN ("ABIERTA", "EN_SEGUIMIENTO")'
    );
}

$actionMap = [
    [
        'module' => 'administracion',
        'label' => 'Panel administracion',
        'href' => '/dev/modulos/administracion/index.php',
        'icon' => 'bi-shield-lock-fill',
    ],
    [
        'module' => 'escolares',
        'label' => 'Modulo escolares',
        'href' => '/dev/modulos/escolares/index.php',
        'icon' => 'bi-journal-bookmark-fill',
    ],
    [
        'module' => 'docentes',
        'label' => 'Centro docentes',
        'href' => '/dev/modulos/docentes/index.php',
        'icon' => 'bi-person-workspace',
    ],
    [
        'module' => 'orientacion',
        'label' => 'Panel orientacion',
        'href' => '/dev/modulos/orientacion/index.php',
        'icon' => 'bi-clipboard2-heart-fill',
    ],
    [
        'module' => 'aspirantes',
        'label' => 'Registro aspirantes',
        'href' => '/dev/modulos/aspirantes/index.php',
        'icon' => 'bi-person-plus-fill',
    ],
    [
        'module' => 'alumnos',
        'label' => 'Gestion alumnos',
        'href' => '/dev/modulos/alumnos/index.php',
        'icon' => 'bi-mortarboard-fill',
    ],
];

$quickActions = [];
foreach ($actionMap as $action) {
    $moduleKey = (string)($action['module'] ?? '');
    if ($moduleKey === '' || !auth_can_access_module($moduleKey, $currentUser)) {
        continue;
    }

    $quickActions[] = $action;
}

$recentAccess = [];
if ($tableExists($link, 'usuarios')) {
    if ($tableExists($link, 'usuarios_roles') && $tableExists($link, 'roles')) {
        $recentSql = 'SELECT
                        u.username,
                        COALESCE(MAX(r.codigo), "SIN_ROL") AS rol_codigo,
                        MAX(u.ultimo_acceso) AS ultimo_acceso,
                        u.activo
                      FROM usuarios u
                      LEFT JOIN usuarios_roles ur ON ur.usuario_id = u.id
                      LEFT JOIN roles r ON r.id = ur.rol_id
                      GROUP BY u.id, u.username, u.activo
                      ORDER BY ultimo_acceso IS NULL, ultimo_acceso DESC
                      LIMIT 10';
    } else {
        $recentSql = 'SELECT
                        username,
                        "SIN_ROL" AS rol_codigo,
                        ultimo_acceso,
                        activo
                      FROM usuarios
                      ORDER BY ultimo_acceso IS NULL, ultimo_acceso DESC
                      LIMIT 10';
    }

    $recentResult = $link->query($recentSql);
    if ($recentResult) {
        while ($row = $recentResult->fetch_assoc()) {
            if (is_array($row)) {
                $recentAccess[] = $row;
            }
        }
    }
}

$roleLabel = trim((string)($currentUser['role_name'] ?? $role));
if ($roleLabel === '') {
    $roleLabel = 'Usuario';
}

ob_start();
?>
<?php if ($accessDenied): ?>
    <div class="alert alert-warning reveal" role="alert">
        Tu rol actual no tiene acceso a ese modulo.
    </div>
<?php endif; ?>

<div class="card card-institucional reveal mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Dashboard institucional</span>
        <small class="text-muted">Rol actual: <?php echo htmlspecialchars($roleLabel); ?></small>
    </div>
    <div class="card-body">
        <p class="mb-0 text-muted">Este panel muestra metricas y accesos segun los permisos de tu cuenta.</p>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Usuarios activos</p>
            <p class="metric-value"><?php echo $formatMetric($stats['usuarios_activos']); ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Alumnos activos</p>
            <p class="metric-value"><?php echo $formatMetric($stats['alumnos_activos']); ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Docentes con carga</p>
            <p class="metric-value"><?php echo $formatMetric($stats['docentes_con_carga']); ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Incidencias abiertas</p>
            <p class="metric-value"><?php echo $formatMetric($stats['incidencias_abiertas']); ?></p>
        </div>
    </div>
</div>

<div class="card card-institucional reveal">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Acciones rapidas habilitadas</span>
        <small class="text-muted"><?php echo count($quickActions); ?> modulo(s) disponible(s)</small>
    </div>
    <div class="card-body">
        <?php if ($quickActions === []): ?>
            <p class="mb-0 text-muted">No hay acciones directas para tu rol en este panel.</p>
        <?php else: ?>
            <div class="d-flex flex-wrap gap-2">
                <?php foreach ($quickActions as $action): ?>
                    <a class="btn btn-brand" href="<?php echo htmlspecialchars((string)($action['href'] ?? '/dev/index.php')); ?>">
                        <i class="bi <?php echo htmlspecialchars((string)($action['icon'] ?? 'bi-grid')); ?> me-1"></i>
                        <?php echo htmlspecialchars((string)($action['label'] ?? 'Modulo')); ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="card card-institucional mt-3 reveal">
    <div class="card-header">Ultimos accesos del sistema</div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-institucional mb-0">
                <thead>
                    <tr>
                        <th>Usuario</th>
                        <th>Rol</th>
                        <th>Estatus</th>
                        <th>Ultimo acceso</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($recentAccess === []): ?>
                        <tr>
                            <td colspan="4" class="text-center text-muted py-3">Sin datos de accesos para mostrar.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recentAccess as $row): ?>
                            <?php
                            $active = ((int)($row['activo'] ?? 0)) === 1;
                            $ultimoAcceso = trim((string)($row['ultimo_acceso'] ?? ''));
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars((string)($row['username'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['rol_codigo'] ?? 'SIN_ROL')); ?></td>
                                <td>
                                    <span class="status-pill <?php echo $active ? 'success' : 'warning'; ?>">
                                        <?php echo $active ? 'Activo' : 'Inactivo'; ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($ultimoAcceso === '' ? 'Sin acceso registrado' : $ultimoAcceso); ?></td>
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
    'pageTitle' => 'Dashboard',
    'basePath' => '/dev',
    'homeUrl' => '/index.php',
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'dashboard',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio'],
        ['label' => 'Dashboard'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
