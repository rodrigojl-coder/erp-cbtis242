<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/AlumnoPortal.php';
require_once __DIR__ . '/../../app/Core/AppLayout.php';

auth_require_login('/dev');
auth_require_module_access('mi_permisos', '/dev');

$currentUser = auth_current_user() ?? [
    'name' => 'Alumno',
    'role' => 'ALUMNO',
    'is_superrole' => false,
];

$menu = auth_menu_for_user('/dev', $currentUser);
$homeUrl = auth_home_path_for_user($currentUser);
$alumno = alumno_fetch_context($link, $currentUser);
$flashMessage = null;
$flashType = 'success';

$formFecha = date('Y-m-d');
$formMotivo = '';
$formDetalle = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['accion'] ?? '') === 'registrar_permiso') {
    $formFecha = trim((string)($_POST['fecha_permiso'] ?? ''));
    $formMotivo = trim((string)($_POST['motivo_permiso'] ?? ''));
    $formDetalle = trim((string)($_POST['detalle_permiso'] ?? ''));

    if (!is_array($alumno) || !isset($alumno['alumno_id'])) {
        $flashMessage = 'No se encontro expediente de alumno para registrar el permiso de inasistencia.';
        $flashType = 'danger';
    } else {
        $result = alumno_register_permiso_inasistencia($link, $alumno, [
            'fecha' => $formFecha,
            'motivo' => $formMotivo,
            'detalle' => $formDetalle,
        ]);

        $ok = !empty($result['ok']);
        $flashType = $ok ? 'success' : 'danger';
        $flashMessage = (string)($result['message'] ?? 'No se pudo registrar el permiso de inasistencia.');

        if ($ok) {
            $formFecha = date('Y-m-d');
            $formMotivo = '';
            $formDetalle = '';
        }
    }
}

$summary = [
    'total_calificaciones' => 0,
    'promedio_general' => null,
    'total_inasistencias' => 0,
    'total_permisos' => 0,
    'incidencias_abiertas' => 0,
];
$rows = [];
$permisosAbiertos = 0;

if (is_array($alumno) && isset($alumno['alumno_id'])) {
    $alumnoId = (int)$alumno['alumno_id'];
    $summary = alumno_fetch_summary($link, $alumnoId);
    $rows = alumno_fetch_permisos($link, $alumnoId, 200);

    foreach ($rows as $row) {
        $estatus = strtoupper((string)($row['estatus'] ?? 'ABIERTA'));
        if ($estatus !== 'CERRADA') {
            $permisosAbiertos++;
        }
    }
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
            <h5 class="mb-1">Permisos de inasistencia</h5>
            <p class="mb-0 text-muted">Registra solicitudes para faltar y consulta su seguimiento.</p>
        </div>
        <div class="text-muted small">
            <div>Total permisos: <strong><?php echo (int)($summary['total_permisos'] ?? 0); ?></strong></div>
            <div>Permisos abiertos: <strong><?php echo $permisosAbiertos; ?></strong></div>
        </div>
    </div>
</div>

<?php if ($flashMessage !== null): ?>
    <div class="alert alert-<?php echo htmlspecialchars($flashType); ?> reveal" role="alert">
        <?php echo htmlspecialchars($flashMessage); ?>
    </div>
<?php endif; ?>

<div class="card card-institucional reveal mb-3">
    <div class="card-header">Registrar permiso de inasistencia</div>
    <div class="card-body">
        <form method="post" class="row g-3">
            <input type="hidden" name="accion" value="registrar_permiso">
            <div class="col-12 col-md-4">
                <label class="form-label" for="fecha_permiso">Fecha de inasistencia</label>
                <input
                    type="date"
                    id="fecha_permiso"
                    name="fecha_permiso"
                    class="form-control"
                    value="<?php echo htmlspecialchars($formFecha); ?>"
                    required
                >
            </div>
            <div class="col-12 col-md-8">
                <label class="form-label" for="motivo_permiso">Motivo</label>
                <input
                    type="text"
                    id="motivo_permiso"
                    name="motivo_permiso"
                    class="form-control"
                    maxlength="600"
                    placeholder="Ejemplo: cita medica, tramite oficial, situacion familiar"
                    value="<?php echo htmlspecialchars($formMotivo); ?>"
                    required
                >
            </div>
            <div class="col-12">
                <label class="form-label" for="detalle_permiso">Detalle adicional (opcional)</label>
                <textarea
                    id="detalle_permiso"
                    name="detalle_permiso"
                    class="form-control"
                    rows="3"
                    maxlength="1500"
                    placeholder="Describe datos de apoyo para orientacion o control escolar"
                ><?php echo htmlspecialchars($formDetalle); ?></textarea>
            </div>
            <div class="col-12 d-flex justify-content-end">
                <button class="btn btn-brand" type="submit">
                    <i class="bi bi-send-check me-1"></i> Registrar permiso
                </button>
            </div>
        </form>
    </div>
</div>

<div class="card card-institucional reveal">
    <div class="card-header">Historial de permisos registrados</div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-institucional mb-0">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Materia</th>
                        <th>Periodo</th>
                        <th>Estatus</th>
                        <th>Detalle</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!is_array($alumno)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-3">No se encontro expediente de alumno</td></tr>
                    <?php elseif ($rows === []): ?>
                        <tr><td colspan="6" class="text-center text-muted py-3">Aun no has registrado permisos de inasistencia</td></tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <?php $estatus = strtoupper((string)($row['estatus'] ?? 'ABIERTA')); ?>
                            <tr>
                                <td><?php echo htmlspecialchars((string)($row['fecha_hora'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['materia_nombre'] ?? 'Sin materia')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['periodo_nombre'] ?? '')); ?></td>
                                <td><span class="status-pill <?php echo htmlspecialchars($estatusClass($estatus)); ?>"><?php echo htmlspecialchars($estatus); ?></span></td>
                                <td><?php echo htmlspecialchars((string)($row['descripcion'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['acciones_tomadas'] ?? '')); ?></td>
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
    'pageTitle' => 'Mis Permisos',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'mi_permisos',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio'],
        ['label' => 'Mis permisos'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
