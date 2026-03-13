<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/AlumnoPortal.php';
require_once __DIR__ . '/../../app/Core/AppLayout.php';

auth_require_login('/dev');
auth_require_module_access('mi_incidencias', '/dev');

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
    $rows = alumno_fetch_incidencias($link, $alumnoId, 200, false);
    $rows = array_values(array_filter($rows, static function (array $row): bool {
        return (string)($row['tipo_codigo'] ?? '') !== 'ASISTENCIA';
    }));
}

$estatusClass = static function (string $estatus): string {
    return match ($estatus) {
        'CERRADA' => 'success',
        'EN_SEGUIMIENTO' => 'warning',
        default => 'danger',
    };
};

ob_start();
?>
<div class="card card-institucional reveal mb-3">
    <div class="card-body d-flex flex-wrap justify-content-between gap-2">
        <div>
            <h5 class="mb-1">Mis incidencias</h5>
            <p class="mb-0 text-muted">Incidencias academicas y de conducta registradas para tu expediente.</p>
        </div>
        <div class="text-muted small">
            <div>Incidencias abiertas: <strong><?php echo (int)$summary['incidencias_abiertas']; ?></strong></div>
        </div>
    </div>
</div>

<div class="card card-institucional reveal">
    <div class="card-header">Detalle de incidencias</div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-institucional mb-0">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Tipo</th>
                        <th>Gravedad</th>
                        <th>Estatus</th>
                        <th>Detalle</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!is_array($alumno)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-3">No se encontro expediente de alumno</td></tr>
                    <?php elseif ($rows === []): ?>
                        <tr><td colspan="5" class="text-center text-muted py-3">No hay incidencias registradas</td></tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <?php $estatus = (string)($row['estatus'] ?? 'ABIERTA'); ?>
                            <tr>
                                <td><?php echo htmlspecialchars((string)($row['fecha_hora'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['tipo_nombre'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['gravedad'] ?? '')); ?></td>
                                <td><span class="status-pill <?php echo htmlspecialchars($estatusClass($estatus)); ?>"><?php echo htmlspecialchars($estatus); ?></span></td>
                                <td><?php echo htmlspecialchars((string)($row['descripcion'] ?? '')); ?></td>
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
    'pageTitle' => 'Mis Incidencias',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'mi_incidencias',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio'],
        ['label' => 'Mis incidencias'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
