<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/AlumnoPortal.php';
require_once __DIR__ . '/../../app/Core/AppLayout.php';

auth_require_login('/dev');
auth_require_module_access('alumno_portal', '/dev');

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
    'total_permisos' => 0,
    'incidencias_abiertas' => 0,
];
$calificaciones = [];
$inasistencias = [];
$permisos = [];
$incidencias = [];

if (is_array($alumno) && isset($alumno['alumno_id'])) {
    $alumnoId = (int)$alumno['alumno_id'];
    $summary = alumno_fetch_summary($link, $alumnoId);
    $calificaciones = alumno_fetch_calificaciones($link, $alumnoId, 5);
    $inasistencias = alumno_fetch_incidencias($link, $alumnoId, 5, true);
    $permisos = alumno_fetch_permisos($link, $alumnoId, 5);
    $incidencias = alumno_fetch_incidencias($link, $alumnoId, 5, false);
}

$nombreCompleto = trim(implode(' ', array_filter([
    (string)($alumno['nombre'] ?? ''),
    (string)($alumno['apellido_paterno'] ?? ''),
    (string)($alumno['apellido_materno'] ?? ''),
])));

if ($nombreCompleto === '') {
    $nombreCompleto = (string)($currentUser['name'] ?? 'Alumno');
}

$estatusClass = static function (string $estatus): string {
    return match ($estatus) {
        'CERRADA', 'ACTIVO', 'INSCRITO' => 'success',
        'EN_SEGUIMIENTO' => 'warning',
        default => 'danger',
    };
};

ob_start();
?>
<?php if (!is_array($alumno)): ?>
    <div class="alert alert-warning reveal" role="alert">
        No se encontro expediente de alumno para la sesion actual.
    </div>
<?php else: ?>
    <div class="card card-institucional reveal mb-3">
        <div class="card-body d-flex flex-wrap justify-content-between gap-2">
            <div>
                <h5 class="mb-1"><?php echo htmlspecialchars($nombreCompleto); ?></h5>
                <p class="mb-0 text-muted">
                    CURP: <strong><?php echo htmlspecialchars((string)($alumno['curp'] ?? '')); ?></strong>
                    | No. Control: <strong><?php echo htmlspecialchars((string)($alumno['no_control'] ?? '')); ?></strong>
                </p>
            </div>
            <div class="text-muted small">
                <div>Periodo: <?php echo htmlspecialchars((string)($alumno['periodo_nombre'] ?? 'Sin asignar')); ?></div>
                <div>Grupo: <?php echo htmlspecialchars(isset($alumno['semestre'], $alumno['grupo']) ? ((string)$alumno['semestre'] . (string)$alumno['grupo']) : 'Sin grupo'); ?></div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-md-6 col-xl-3 reveal">
            <div class="metric-card">
                <p class="metric-label">Promedio general</p>
                <p class="metric-value"><?php echo htmlspecialchars($summary['promedio_general'] !== null ? number_format((float)$summary['promedio_general'], 2) : 'N/D'); ?></p>
            </div>
        </div>
        <div class="col-12 col-md-6 col-xl-3 reveal">
            <div class="metric-card">
                <p class="metric-label">Calificaciones capturadas</p>
                <p class="metric-value"><?php echo (int)$summary['total_calificaciones']; ?></p>
            </div>
        </div>
        <div class="col-12 col-md-6 col-xl-3 reveal">
            <div class="metric-card">
                <p class="metric-label">Inasistencias</p>
                <p class="metric-value"><?php echo (int)$summary['total_inasistencias']; ?></p>
            </div>
        </div>
        <div class="col-12 col-md-6 col-xl-3 reveal">
            <div class="metric-card">
                <p class="metric-label">Permisos de inasistencia</p>
                <p class="metric-value"><?php echo (int)$summary['total_permisos']; ?></p>
            </div>
        </div>
    </div>

    <div class="card card-institucional reveal mb-3">
        <div class="card-header">Accesos del alumno</div>
        <div class="card-body d-flex flex-wrap gap-2">
            <a class="btn btn-brand" href="/dev/modulos/alumno/calificaciones.php"><i class="bi bi-journal-check me-1"></i> Mis calificaciones</a>
            <a class="btn btn-outline-brand" href="/dev/modulos/alumno/inasistencias.php"><i class="bi bi-calendar-x-fill me-1"></i> Mis inasistencias</a>
            <a class="btn btn-outline-brand" href="/dev/modulos/alumno/permisos.php"><i class="bi bi-calendar2-check-fill me-1"></i> Mis permisos</a>
            <a class="btn btn-outline-brand" href="/dev/modulos/alumno/incidencias.php"><i class="bi bi-clipboard2-pulse-fill me-1"></i> Mis incidencias</a>
            <a class="btn btn-outline-brand" href="/dev/modulos/alumno/perfil.php"><i class="bi bi-person-lines-fill me-1"></i> Mi perfil</a>
            <a class="btn btn-outline-brand" href="/dev/modulos/alumno/vinculacion.php"><i class="bi bi-link-45deg me-1"></i> Mi vinculacion</a>
            <a class="btn btn-outline-brand" href="/dev/modulos/alumno/servicio_social.php"><i class="bi bi-file-earmark-text-fill me-1"></i> Mi servicio social</a>
            <a class="btn btn-outline-brand" href="/dev/modulos/alumno/practicas.php"><i class="bi bi-file-earmark-medical-fill me-1"></i> Mis practicas</a>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-xl-4 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Ultimas calificaciones</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-institucional mb-0">
                            <thead>
                                <tr>
                                    <th>Materia</th>
                                    <th>Parcial</th>
                                    <th>Calificacion</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($calificaciones === []): ?>
                                    <tr><td colspan="3" class="text-center text-muted py-3">Sin calificaciones registradas</td></tr>
                                <?php else: ?>
                                    <?php foreach ($calificaciones as $row): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars((string)($row['materia_nombre'] ?? '')); ?></td>
                                            <td><?php echo htmlspecialchars((string)($row['parcial'] ?? '')); ?></td>
                                            <td><?php echo htmlspecialchars(number_format((float)($row['calificacion'] ?? 0), 2)); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-4 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Ultimas faltas</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-institucional mb-0">
                            <thead>
                                <tr>
                                    <th>Fecha</th>
                                    <th>Estatus</th>
                                    <th>Detalle</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($inasistencias === []): ?>
                                    <tr><td colspan="3" class="text-center text-muted py-3">Sin inasistencias registradas</td></tr>
                                <?php else: ?>
                                    <?php foreach ($inasistencias as $row): ?>
                                        <?php $estatus = (string)($row['estatus'] ?? 'ABIERTA'); ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars((string)($row['fecha_hora'] ?? '')); ?></td>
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
        </div>

        <div class="col-12 col-xl-4 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Permisos de inasistencia recientes</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-institucional mb-0">
                            <thead>
                                <tr>
                                    <th>Fecha</th>
                                    <th>Estatus</th>
                                    <th>Motivo</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($permisos === []): ?>
                                    <tr><td colspan="3" class="text-center text-muted py-3">Sin permisos registrados</td></tr>
                                <?php else: ?>
                                    <?php foreach ($permisos as $row): ?>
                                        <?php $estatus = (string)($row['estatus'] ?? 'ABIERTA'); ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars((string)($row['fecha_hora'] ?? '')); ?></td>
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
        </div>
    </div>

    <div class="card card-institucional mt-3 reveal">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Incidencias recientes</span>
            <span class="status-pill <?php echo (int)$summary['incidencias_abiertas'] > 0 ? 'danger' : 'success'; ?>">
                Abiertas: <?php echo (int)$summary['incidencias_abiertas']; ?>
            </span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-institucional mb-0">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Tipo</th>
                            <th>Estatus</th>
                            <th>Descripcion</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($incidencias === []): ?>
                            <tr><td colspan="4" class="text-center text-muted py-3">Sin incidencias registradas</td></tr>
                        <?php else: ?>
                            <?php foreach ($incidencias as $row): ?>
                                <?php $estatus = (string)($row['estatus'] ?? 'ABIERTA'); ?>
                                <tr>
                                    <td><?php echo htmlspecialchars((string)($row['fecha_hora'] ?? '')); ?></td>
                                    <td><?php echo htmlspecialchars((string)($row['tipo_nombre'] ?? '')); ?></td>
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
<?php endif; ?>
<?php
$contentHtml = (string)ob_get_clean();

render_app_layout([
    'pageTitle' => 'Portal del Alumno',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'alumno_portal',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio'],
        ['label' => 'Mi panel'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
