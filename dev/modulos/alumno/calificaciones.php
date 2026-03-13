<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/AlumnoPortal.php';
require_once __DIR__ . '/../../app/Core/AppLayout.php';

auth_require_login('/dev');
auth_require_module_access('mi_calificaciones', '/dev');

$currentUser = auth_current_user() ?? [
    'name' => 'Alumno',
    'role' => 'ALUMNO',
    'is_superrole' => false,
];

$menu = auth_menu_for_user('/dev', $currentUser);
$homeUrl = auth_home_path_for_user($currentUser);
$alumno = alumno_fetch_context($link, $currentUser);
$summary = [
    'total_calificaciones' => 0,
    'promedio_general' => null,
    'total_inasistencias' => 0,
    'incidencias_abiertas' => 0,
];
$rows = [];

if (is_array($alumno) && isset($alumno['alumno_id'])) {
    $alumnoId = (int)$alumno['alumno_id'];
    $summary = alumno_fetch_summary($link, $alumnoId);
    $rows = alumno_fetch_calificaciones($link, $alumnoId, 200);
}

$calificacionClass = static function (float $value): string {
    if ($value >= 8.0) {
        return 'success';
    }

    if ($value >= 6.0) {
        return 'warning';
    }

    return 'danger';
};

ob_start();
?>
<div class="card card-institucional reveal mb-3">
    <div class="card-body d-flex flex-wrap justify-content-between gap-2">
        <div>
            <h5 class="mb-1">Mis calificaciones</h5>
            <p class="mb-0 text-muted">Consulta por materia y parcial.</p>
        </div>
        <div class="text-muted small">
            <div>Total registradas: <strong><?php echo (int)$summary['total_calificaciones']; ?></strong></div>
            <div>Promedio general: <strong><?php echo htmlspecialchars($summary['promedio_general'] !== null ? number_format((float)$summary['promedio_general'], 2) : 'N/D'); ?></strong></div>
        </div>
    </div>
</div>

<div class="card card-institucional reveal">
    <div class="card-header">Detalle de calificaciones</div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-institucional mb-0">
                <thead>
                    <tr>
                        <th>Periodo</th>
                        <th>Materia</th>
                        <th>Grupo</th>
                        <th>Parcial</th>
                        <th>Calificacion</th>
                        <th>Fecha</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!is_array($alumno)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-3">No se encontro expediente de alumno</td></tr>
                    <?php elseif ($rows === []): ?>
                        <tr><td colspan="6" class="text-center text-muted py-3">No hay calificaciones capturadas</td></tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <?php
                                $calificacion = (float)($row['calificacion'] ?? 0);
                                $grupo = isset($row['semestre'], $row['grupo'])
                                    ? ((string)$row['semestre'] . (string)$row['grupo'])
                                    : 'N/D';
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars((string)($row['periodo_nombre'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['materia_nombre'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars($grupo); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['parcial'] ?? '')); ?></td>
                                <td><span class="status-pill <?php echo htmlspecialchars($calificacionClass($calificacion)); ?>"><?php echo htmlspecialchars(number_format($calificacion, 2)); ?></span></td>
                                <td><?php echo htmlspecialchars((string)($row['fecha_captura'] ?? '')); ?></td>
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
    'pageTitle' => 'Mis Calificaciones',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'mi_calificaciones',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio'],
        ['label' => 'Mis calificaciones'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
