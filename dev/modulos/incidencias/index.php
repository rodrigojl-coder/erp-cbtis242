<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/AppLayout.php';

auth_require_login('/dev');
auth_require_module_access('incidencias', '/dev');

$currentUser = auth_current_user() ?? [
    'name' => 'Usuario',
    'role' => 'ROL',
    'is_superrole' => false,
];

$menu = auth_menu_for_user('/dev', $currentUser);
$homeUrl = auth_home_path_for_user($currentUser);

ob_start();
?>
<div class="card card-institucional reveal">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Incidencias en aula</span>
        <button class="btn btn-brand btn-sm" type="button">
            <i class="bi bi-plus-circle me-1"></i> Nueva incidencia
        </button>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-institucional mb-0">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Alumno</th>
                        <th>Tipo</th>
                        <th>Estatus</th>
                        <th>Responsable</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>2026-03-09 07:30</td>
                        <td>24200123 - Ana Lopez</td>
                        <td>Asistencia</td>
                        <td><span class="status-pill warning">En seguimiento</span></td>
                        <td>Orientacion</td>
                    </tr>
                    <tr>
                        <td>2026-03-09 08:20</td>
                        <td>24200124 - Juan Perez</td>
                        <td>Conducta</td>
                        <td><span class="status-pill danger">Abierta</span></td>
                        <td>Control Escolar</td>
                    </tr>
                    <tr>
                        <td>2026-03-09 09:10</td>
                        <td>24200125 - Maria Ruiz</td>
                        <td>Tarea</td>
                        <td><span class="status-pill success">Cerrada</span></td>
                        <td>Docente Tutor</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php
$contentHtml = (string)ob_get_clean();

render_app_layout([
    'pageTitle' => 'Modulo Incidencias',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'incidencias',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio'],
        ['label' => 'Incidencias'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
