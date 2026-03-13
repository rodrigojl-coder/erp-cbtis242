<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/AppLayout.php';

auth_require_login('/dev');
auth_require_module_access('administracion', '/dev');

$currentUser = auth_current_user() ?? [
    'name' => 'Usuario',
    'role' => 'ROL',
    'is_superrole' => false,
];

$menu = auth_menu_for_user('/dev', $currentUser);
$homeUrl = auth_home_path_for_user($currentUser);

$okMessage = isset($_GET['ok']) ? trim((string)($_GET['ok'])) : null;
$errMessage = isset($_GET['err']) ? trim((string)($_GET['err'])) : null;

$stats = [
    'total_usuarios' => 0,
    'usuarios_activos' => 0,
    'password_temporal' => 0,
    'roles_activos' => 0,
];

$moduleStatus = [
    'usuarios' => false,
    'membretadas' => false,
    'plantel_vinculacion' => false,
    'sisemss' => false,
    'materias' => false,
    'escolares' => false,
    'orientacion' => false,
];

$tableChecks = [
    'usuarios' => ['usuarios', 'personas', 'roles', 'usuarios_roles'],
    'membretadas' => ['membretadas'],
    'plantel_vinculacion' => ['vinc_plantel_config'],
    'sisemss' => ['sisemss_calificaciones', 'sisemss_grupos_equivalencia', 'sisemss_materias_equivalencia'],
    'materias' => ['sisemss_calificaciones', 'sisemss_materias_equivalencia', 'materias', 'cargas_docentes', 'docentes', 'grupos'],
    'escolares' => ['carreras', 'grupos', 'periodos_escolares'],
    'orientacion' => ['incidencias_aula', 'tipos_incidencia', 'alumnos', 'personas'],
];

foreach ($tableChecks as $moduleKey => $tables) {
    $missing = 0;
    foreach ($tables as $table) {
        $escaped = $link->real_escape_string($table);
        $existsResult = $link->query("SHOW TABLES LIKE '{$escaped}'");
        if (!$existsResult || (int)$existsResult->num_rows === 0) {
            $missing++;
        }
    }
    $moduleStatus[$moduleKey] = ($missing === 0);
}

$statsResult = $link->query(
    'SELECT
        COUNT(*) AS total_usuarios,
        SUM(activo = 1) AS usuarios_activos,
        SUM(must_change_password = 1) AS password_temporal,
        (SELECT COUNT(*) FROM roles WHERE activo = 1) AS roles_activos
     FROM usuarios'
);

if ($statsResult) {
    $row = $statsResult->fetch_assoc();
    if (is_array($row)) {
        $stats['total_usuarios'] = (int)($row['total_usuarios'] ?? 0);
        $stats['usuarios_activos'] = (int)($row['usuarios_activos'] ?? 0);
        $stats['password_temporal'] = (int)($row['password_temporal'] ?? 0);
        $stats['roles_activos'] = (int)($row['roles_activos'] ?? 0);
    }
} elseif ($errMessage === null) {
    $errMessage = 'No se pudieron cargar metricas de administracion para la BD activa.';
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

<div class="row g-3 mb-3">
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Usuarios registrados</p>
            <p class="metric-value"><?php echo $stats['total_usuarios']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Usuarios activos</p>
            <p class="metric-value"><?php echo $stats['usuarios_activos']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Password temporal</p>
            <p class="metric-value"><?php echo $stats['password_temporal']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Roles activos</p>
            <p class="metric-value"><?php echo $stats['roles_activos']; ?></p>
        </div>
    </div>
</div>

<div class="card card-institucional reveal mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Panel de administracion</span>
        <small class="text-muted">Accesos organizados por secciones</small>
    </div>
    <div class="card-body">
        <p class="text-muted mb-0">
            Este modulo funciona como un hub, similar al ERP anterior: cada proceso administrativo vive en su propia pantalla.
        </p>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-12 col-xl-4 reveal">
        <div class="card card-institucional h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Usuarios y seguridad</span>
                <span class="status-pill <?php echo $moduleStatus['usuarios'] ? 'success' : 'warning'; ?>">
                    <?php echo $moduleStatus['usuarios'] ? 'LISTO' : 'REVISION'; ?>
                </span>
            </div>
            <div class="card-body d-flex flex-column gap-2">
                <p class="text-muted mb-2">Altas, edicion, reset de password temporal y eliminacion de usuarios.</p>
                <a class="btn btn-brand" href="/dev/modulos/administracion/usuarios.php">Administrar usuarios</a>
                <a class="btn btn-outline-brand" href="/dev/modulos/administracion/usuarios.php">Actualizar mi perfil</a>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-4 reveal">
        <div class="card card-institucional h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Documentos membretados</span>
                <span class="status-pill <?php echo $moduleStatus['membretadas'] ? 'success' : 'warning'; ?>">
                    <?php echo $moduleStatus['membretadas'] ? 'LISTO' : 'REVISION'; ?>
                </span>
            </div>
            <div class="card-body d-flex flex-column gap-2">
                <p class="text-muted mb-2">Carga membretadas vertical/horizontal y define la hoja vigente por orientacion.</p>
                <a class="btn btn-brand" href="/dev/modulos/administracion/membretadas.php">Administrar membretadas</a>
                <a class="btn btn-outline-brand" href="/dev/modulos/administracion/membretadas.php?estado=VIGENTES">Ver vigentes</a>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-4 reveal">
        <div class="card card-institucional h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Datos institucionales escuela</span>
                <span class="status-pill <?php echo $moduleStatus['plantel_vinculacion'] ? 'success' : 'warning'; ?>">
                    <?php echo $moduleStatus['plantel_vinculacion'] ? 'LISTO' : 'REVISION'; ?>
                </span>
            </div>
            <div class="card-body d-flex flex-column gap-2">
                <p class="text-muted mb-2">Edita nombre oficial, CCT, siglas, direccion y datos directivos para cartas SS/PP.</p>
                <a class="btn btn-brand" href="/dev/modulos/administracion/escuela.php">Editar datos de escuela</a>
                <a class="btn btn-outline-brand" href="/dev/modulos/vinculacion/periodo_servicio_social.php">Periodo Servicio Social</a>
                <a class="btn btn-outline-brand" href="/dev/modulos/vinculacion/periodo_practicas.php">Periodo Practicas</a>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-4 reveal">
        <div class="card card-institucional h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Integracion academica</span>
                <span class="status-pill <?php echo $moduleStatus['sisemss'] ? 'success' : 'warning'; ?>">
                    <?php echo $moduleStatus['sisemss'] ? 'LISTO' : 'REVISION'; ?>
                </span>
            </div>
            <div class="card-body d-flex flex-column gap-2">
                <p class="text-muted mb-2">Importacion de calificaciones SISEMSS y administracion de equivalencias.</p>
                <a class="btn btn-brand" href="/dev/modulos/administracion/sisemss.php">Integracion SISEMSS</a>
                <a class="btn btn-outline-brand" href="/dev/modulos/administracion/sisemss.php">Revisar resultados resueltos</a>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-4 reveal">
        <div class="card card-institucional h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Materias y carga docente</span>
                <span class="status-pill <?php echo $moduleStatus['materias'] ? 'success' : 'warning'; ?>">
                    <?php echo $moduleStatus['materias'] ? 'LISTO' : 'REVISION'; ?>
                </span>
            </div>
            <div class="card-body d-flex flex-column gap-2">
                <p class="text-muted mb-2">Crear materias desde asignaturas SISEMSS y asignarlas a docentes por grupo.</p>
                <a class="btn btn-brand" href="/dev/modulos/administracion/materias.php">Administrar materias</a>
                <a class="btn btn-outline-brand" href="/dev/modulos/escolares/index.php">Administrar grupos</a>
                <a class="btn btn-outline-brand" href="/dev/modulos/docentes/index.php">Centro Docentes</a>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-4 reveal">
        <div class="card card-institucional h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Estructura escolar</span>
                <span class="status-pill <?php echo $moduleStatus['escolares'] ? 'success' : 'warning'; ?>">
                    <?php echo $moduleStatus['escolares'] ? 'LISTO' : 'REVISION'; ?>
                </span>
            </div>
            <div class="card-body d-flex flex-column gap-2">
                <p class="text-muted mb-2">Catalogos de carreras, grupos, periodos y relaciones academicas base.</p>
                <a class="btn btn-brand" href="/dev/modulos/escolares/index.php">Ir a escolares</a>
                <a class="btn btn-outline-brand" href="/dev/modulos/escolares/index.php">Configurar ciclos y periodos</a>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-4 reveal">
        <div class="card card-institucional h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Orientacion y seguimiento</span>
                <span class="status-pill <?php echo $moduleStatus['orientacion'] ? 'success' : 'warning'; ?>">
                    <?php echo $moduleStatus['orientacion'] ? 'LISTO' : 'REVISION'; ?>
                </span>
            </div>
            <div class="card-body d-flex flex-column gap-2">
                <p class="text-muted mb-2">Detecta alumnos con mas faltas o incidencias y usa vistas filtradas para seguimiento oportuno.</p>
                <a class="btn btn-brand" href="/dev/modulos/orientacion/index.php">Abrir panel de orientacion</a>
                <a class="btn btn-outline-brand" href="/dev/modulos/orientacion/index.php?vista=faltas&limite=30">Top faltas</a>
                <a class="btn btn-outline-brand" href="/dev/modulos/orientacion/index.php?vista=incidencias&limite=30">Top incidencias</a>
                <a class="btn btn-outline-brand" href="/dev/modulos/orientacion/index.php?vista=alertas&limite=30">Alertas</a>
                <a class="btn btn-outline-brand" href="/dev/modulos/orientacion/index.php?vista=semaforo&limite=30">Semaforo de riesgo</a>
                <a class="btn btn-outline-brand" href="/dev/modulos/orientacion/index.php?vista=detalle&limite=50">Bitacora por docente/materia</a>
            </div>
        </div>
    </div>

</div>

<div class="card card-institucional reveal">
    <div class="card-header">Mapa rapido de modulos</div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-institucional mb-0">
                <thead>
                    <tr>
                        <th>Seccion</th>
                        <th>Pantalla principal</th>
                        <th>Objetivo</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Usuarios y seguridad</td>
                        <td>/dev/modulos/administracion/usuarios.php</td>
                        <td>Gestion de cuentas, roles, datos personales y passwords temporales.</td>
                    </tr>
                    <tr>
                        <td>Documentos membretados</td>
                        <td>/dev/modulos/administracion/membretadas.php</td>
                        <td>Gestionar hojas membretadas y seleccionar la vigente por orientacion.</td>
                    </tr>
                    <tr>
                        <td>Datos institucionales escuela</td>
                        <td>/dev/modulos/administracion/escuela.php</td>
                        <td>Configurar datos oficiales del plantel y habilitar base de periodos SS/PP.</td>
                    </tr>
                    <tr>
                        <td>Integracion academica</td>
                        <td>/dev/modulos/administracion/sisemss.php</td>
                        <td>Importar datos SISEMSS y resolver equivalencias locales.</td>
                    </tr>
                    <tr>
                        <td>Materias y carga docente</td>
                        <td>/dev/modulos/administracion/materias.php</td>
                        <td>Crear materias desde SISEMSS y asignar docente por grupo.</td>
                    </tr>
                    <tr>
                        <td>Estructura escolar</td>
                        <td>/dev/modulos/escolares/index.php</td>
                        <td>Configurar carreras, grupos, periodos y su relacion.</td>
                    </tr>
                    <tr>
                        <td>Orientacion y seguimiento</td>
                        <td>/dev/modulos/orientacion/index.php</td>
                        <td>Monitorear alumnos con filtros y accesos directos a vistas de faltas, incidencias y alertas.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php
$contentHtml = (string)ob_get_clean();

render_app_layout([
    'pageTitle' => 'Modulo Administracion',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'administracion',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio', 'url' => '/dev/index.php'],
        ['label' => 'Administracion'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
