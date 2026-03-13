<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/AppLayout.php';
require_once __DIR__ . '/../../app/Core/Periodo.php';
require_once __DIR__ . '/../../app/Core/DocentePortal.php';
require_once __DIR__ . '/_reportes_docente_shared.php';

auth_require_login('/dev');

$currentUser = auth_current_user() ?? [
    'name' => 'Usuario',
    'role' => 'ROL',
    'is_superrole' => false,
];

$canAdminAccess = auth_can_access_module('administracion', $currentUser);
$isDocenteAccess = ((string)($currentUser['role'] ?? '') === 'DOCENTE')
    && auth_can_access_module('docentes', $currentUser);

if (!$canAdminAccess && !$isDocenteAccess) {
    header('Location: /dev/index.php?denied=1');
    exit;
}

$docenteLockedId = 0;
$docenteLockedLabel = '';
if ($isDocenteAccess) {
    $docenteContext = docente_fetch_context($link, $currentUser);
    if (!is_array($docenteContext)) {
        http_response_code(403);
        echo 'Tu usuario no esta vinculado a un docente activo para consultar este analisis.';
        exit;
    }

    $docenteLockedId = (int)($docenteContext['docente_id'] ?? 0);
    if ($docenteLockedId <= 0) {
        http_response_code(403);
        echo 'No se encontro un identificador de docente valido para tu cuenta.';
        exit;
    }

    $docenteNombre = docente_build_person_name($docenteContext);
    if ($docenteNombre === '') {
        $docenteNombre = 'Docente #' . $docenteLockedId;
    }

    $numeroEmpleado = trim((string)($docenteContext['numero_empleado'] ?? ''));
    $docenteLockedLabel = $numeroEmpleado !== ''
        ? ($docenteNombre . ' | ' . $numeroEmpleado)
        : $docenteNombre;
}

$menu = auth_menu_for_user('/dev', $currentUser);
$homeUrl = auth_home_path_for_user($currentUser);

$okMessage = isset($_GET['ok']) ? trim((string)$_GET['ok']) : null;
$errMessage = isset($_GET['err']) ? trim((string)$_GET['err']) : null;

$filters = reportes_docente_parse_filters($_GET);
if ($docenteLockedId > 0) {
    $filters['docente_id'] = $docenteLockedId;
}

$periodoParamPresent = array_key_exists('periodo', $_GET);
$requestedSearch = isset($_GET['buscar']);

$requiredStructures = [
    'sisemss_calificaciones',
    'vw_sisemss_calificaciones_resueltas',
    'docentes',
    'personas',
    'carreras',
    'grupos',
    'periodos_escolares',
];

$missingStructures = reportes_docente_required_structures_missing($link, $requiredStructures);
$operationsEnabled = ($missingStructures === []);
if (!$operationsEnabled && $errMessage === null) {
    $errMessage = 'No se puede generar el analisis EE. Faltan estructuras: ' . implode(', ', $missingStructures);
}

$options = [
    'docentes' => [],
    'periodos' => [],
    'semestres' => [],
    'carreras' => [],
    'grupos' => [],
];
$rows = [];

if ($operationsEnabled) {
    $options = reportes_docente_fetch_options($link);

    if (!$periodoParamPresent && $filters['periodo'] === '') {
        $filters['periodo'] = periodo_match_option_from_list($options['periodos'], periodo_clave_vigente($link));
    }

    $requestedSearch = $requestedSearch || $filters['periodo'] !== '';

    if ($requestedSearch) {
        if ($filters['periodo'] === '') {
            $errMessage = 'Selecciona un periodo para consultar eficiencia y eficacia.';
        } else {
            $rows = reportes_docente_fetch_eficiencia($link, $filters);
            if ($rows === [] && $okMessage === null && $errMessage === null) {
                $okMessage = 'No se encontraron resultados para los filtros seleccionados.';
            }
        }
    }
}

$summary = [
    'filas' => count($rows),
    'total_registros' => 0,
    'aprobados' => 0,
    'reprobados' => 0,
];

foreach ($rows as $row) {
    $summary['total_registros'] += (int)($row['total_registros'] ?? 0);
    $summary['aprobados'] += (int)($row['aprobados'] ?? 0);
    $summary['reprobados'] += (int)($row['reprobados'] ?? 0);
}

$summary['porcentaje_aprobados'] = $summary['total_registros'] > 0
    ? round(($summary['aprobados'] / $summary['total_registros']) * 100, 2)
    : 0.0;
$summary['porcentaje_reprobados'] = $summary['total_registros'] > 0
    ? round(($summary['reprobados'] / $summary['total_registros']) * 100, 2)
    : 0.0;

$pdfParams = [
    'periodo' => $filters['periodo'],
    'docente_id' => $docenteLockedId > 0 ? $docenteLockedId : $filters['docente_id'],
    'semestre_local' => $filters['semestre_local'],
    'carrera_local_id' => $filters['carrera_local_id'],
    'grupo_local_id' => $filters['grupo_local_id'],
    'parcial' => $filters['parcial'],
];
$pdfHref = '/dev/modulos/administracion/reporte_ee_pdf.php?' . http_build_query($pdfParams);
$canExportPdf = $operationsEnabled && $filters['periodo'] !== '';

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

<?php if ($docenteLockedId > 0): ?>
    <div class="alert alert-info reveal" role="alert">
        Vista docente habilitada: este analisis solo muestra informacion asociada a tu cuenta.
    </div>
<?php endif; ?>

<?php if ($operationsEnabled): ?>
    <?php if ($rows !== []): ?>
        <div class="row g-3 mb-3">
            <div class="col-12 col-md-3 reveal">
                <div class="metric-card">
                    <p class="metric-label">Filas de reporte</p>
                    <p class="metric-value"><?php echo (int)$summary['filas']; ?></p>
                </div>
            </div>
            <div class="col-12 col-md-3 reveal">
                <div class="metric-card">
                    <p class="metric-label">Registros evaluados</p>
                    <p class="metric-value"><?php echo (int)$summary['total_registros']; ?></p>
                </div>
            </div>
            <div class="col-12 col-md-3 reveal">
                <div class="metric-card">
                    <p class="metric-label">% Aprobados</p>
                    <p class="metric-value"><?php echo number_format((float)$summary['porcentaje_aprobados'], 2); ?>%</p>
                </div>
            </div>
            <div class="col-12 col-md-3 reveal">
                <div class="metric-card">
                    <p class="metric-label">% Reprobados</p>
                    <p class="metric-value"><?php echo number_format((float)$summary['porcentaje_reprobados'], 2); ?>%</p>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="card card-institucional reveal mb-3">
        <div class="card-header">Analisis de Eficiencia y Eficacia por Docente</div>
        <div class="card-body">
            <form method="GET" class="row g-3 align-items-end">
                <input type="hidden" name="buscar" value="1">

                <div class="col-12 col-md-3">
                    <label class="form-label">Periodo</label>
                    <select class="form-select" name="periodo" required>
                        <option value="">Selecciona periodo...</option>
                        <?php foreach ($options['periodos'] as $periodo): ?>
                            <option value="<?php echo htmlspecialchars((string)$periodo); ?>" <?php echo ($filters['periodo'] === (string)$periodo) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars((string)$periodo); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php if ($docenteLockedId > 0): ?>
                    <div class="col-12 col-md-3">
                        <label class="form-label">Docente</label>
                        <input class="form-control" type="text" value="<?php echo htmlspecialchars($docenteLockedLabel); ?>" readonly>
                        <input type="hidden" name="docente_id" value="<?php echo $docenteLockedId; ?>">
                    </div>
                <?php else: ?>
                    <div class="col-12 col-md-3">
                        <label class="form-label">Docente (opcional)</label>
                        <select class="form-select" name="docente_id">
                            <option value="0">Todos los docentes</option>
                            <?php foreach ($options['docentes'] as $docente): ?>
                                <?php
                                    $docenteId = (int)($docente['id'] ?? 0);
                                    $docenteNombre = trim((string)($docente['nombre_completo'] ?? ''));
                                    if ($docenteNombre === '') {
                                        $docenteNombre = 'Docente #' . $docenteId;
                                    }
                                    $docenteLabel = $docenteNombre . ' | ' . (string)($docente['numero_empleado'] ?? 'SIN NUMERO');
                                ?>
                                <option value="<?php echo $docenteId; ?>" <?php echo ((int)$filters['docente_id'] === $docenteId) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($docenteLabel); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <div class="col-6 col-md-2">
                    <label class="form-label">Semestre</label>
                    <select class="form-select" name="semestre_local">
                        <option value="0">Todos</option>
                        <?php foreach ($options['semestres'] as $semestre): ?>
                            <option value="<?php echo (int)$semestre; ?>" <?php echo ((int)$filters['semestre_local'] === (int)$semestre) ? 'selected' : ''; ?>>
                                <?php echo (int)$semestre; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-6 col-md-2">
                    <label class="form-label">Parcial</label>
                    <select class="form-select" name="parcial" required>
                        <option value="FINAL" <?php echo ($filters['parcial'] === 'FINAL') ? 'selected' : ''; ?>>Final</option>
                        <option value="PARCIAL1" <?php echo ($filters['parcial'] === 'PARCIAL1') ? 'selected' : ''; ?>>Parcial 1</option>
                        <option value="PARCIAL2" <?php echo ($filters['parcial'] === 'PARCIAL2') ? 'selected' : ''; ?>>Parcial 2</option>
                        <option value="PARCIAL3" <?php echo ($filters['parcial'] === 'PARCIAL3') ? 'selected' : ''; ?>>Parcial 3</option>
                    </select>
                </div>

                <div class="col-12 col-md-2">
                    <button class="btn btn-brand w-100" type="submit">Mostrar</button>
                </div>

                <div class="col-12 col-md-4">
                    <label class="form-label">Carrera local</label>
                    <select class="form-select" name="carrera_local_id">
                        <option value="0">Todas las carreras</option>
                        <?php foreach ($options['carreras'] as $carrera): ?>
                            <?php $carreraId = (int)($carrera['id'] ?? 0); ?>
                            <option value="<?php echo $carreraId; ?>" <?php echo ((int)$filters['carrera_local_id'] === $carreraId) ? 'selected' : ''; ?>>
                                <?php
                                    echo htmlspecialchars(
                                        (string)($carrera['clave'] ?? '') . ' - ' . (string)($carrera['nombre'] ?? '')
                                    );
                                ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12 col-md-4">
                    <label class="form-label">Grupo local</label>
                    <select class="form-select" name="grupo_local_id">
                        <option value="0">Todos los grupos</option>
                        <?php foreach ($options['grupos'] as $grupo): ?>
                            <?php
                                $grupoId = (int)($grupo['id'] ?? 0);
                                $grupoLabel = (string)($grupo['semestre'] ?? '')
                                    . (string)($grupo['grupo'] ?? '')
                                    . ' | '
                                    . (string)($grupo['turno'] ?? '')
                                    . ' | '
                                    . (string)($grupo['carrera_clave'] ?? '')
                                    . ' | '
                                    . (string)($grupo['periodo_clave'] ?? '');
                            ?>
                            <option value="<?php echo $grupoId; ?>" <?php echo ((int)$filters['grupo_local_id'] === $grupoId) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($grupoLabel); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12 col-md-4 d-flex gap-2">
                    <a class="btn btn-outline-brand w-100" href="/dev/modulos/administracion/analisisee.php">Limpiar filtros</a>
                    <?php if ($canAdminAccess): ?>
                        <a class="btn btn-outline-brand w-100" href="/dev/modulos/administracion/reprobadosxdocente.php?<?php echo htmlspecialchars((string)http_build_query($_GET)); ?>">Ir a reprobacion</a>
                    <?php endif; ?>
                </div>

                <div class="col-12">
                    <div class="d-flex flex-wrap gap-2">
                        <a class="btn btn-danger <?php echo $canExportPdf ? '' : 'disabled'; ?>" <?php echo $canExportPdf ? 'href="' . htmlspecialchars($pdfHref) . '" target="_blank"' : 'href="#" aria-disabled="true"'; ?>>
                            Generar PDF
                        </a>
                        <small class="text-muted d-flex align-items-center">
                            Nota: las celdas sin calificacion numerica se contabilizan como no aprobadas.
                        </small>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card card-institucional reveal">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Detalle por docente, grupo y materia</span>
            <small class="text-muted">Parcial analizado: <?php echo htmlspecialchars(reportes_docente_parcial_label((string)$filters['parcial'])); ?></small>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-institucional mb-0">
                    <thead>
                        <tr>
                            <th>Docente</th>
                            <th>Carrera</th>
                            <th>Grupo</th>
                            <th>Asignatura</th>
                            <th class="text-center">Total</th>
                            <th class="text-center">Aprobados</th>
                            <th class="text-center">No aprobados</th>
                            <th class="text-center">% No aprobados</th>
                            <th class="text-center">Promedio</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($rows === []): ?>
                            <tr>
                                <td colspan="9" class="text-center text-muted py-3">
                                    <?php echo $requestedSearch ? 'No hay resultados para los filtros seleccionados.' : 'Aplica filtros para visualizar resultados.'; ?>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($rows as $row): ?>
                                <?php
                                    $grupoLabel = (string)($row['grupo_local'] ?? 'Sin grupo local')
                                        . ' | '
                                        . (string)($row['turno_local'] ?? 'SIN TURNO');
                                    $promedio = ($row['promedio'] === null)
                                        ? 'NA'
                                        : number_format((float)$row['promedio'], 2);
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars((string)($row['docente_nombre'] ?? '')); ?></td>
                                    <td><?php echo htmlspecialchars((string)($row['carrera_nombre'] ?? 'Sin carrera local')); ?></td>
                                    <td><?php echo htmlspecialchars($grupoLabel); ?></td>
                                    <td><?php echo htmlspecialchars((string)($row['materia_nombre'] ?? 'Sin materia')); ?></td>
                                    <td class="text-center"><?php echo (int)($row['total_registros'] ?? 0); ?></td>
                                    <td class="text-center"><?php echo (int)($row['aprobados'] ?? 0); ?></td>
                                    <td class="text-center"><?php echo (int)($row['reprobados'] ?? 0); ?></td>
                                    <td class="text-center"><strong><?php echo number_format((float)($row['porcentaje_reprobados'] ?? 0), 2); ?>%</strong></td>
                                    <td class="text-center"><?php echo $promedio; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="card card-institucional reveal">
        <div class="card-header">Analisis de Eficiencia y Eficacia</div>
        <div class="card-body">
            <p class="text-muted mb-0">No se pudieron habilitar las consultas para este reporte en la base activa.</p>
        </div>
    </div>
<?php endif; ?>
<?php
$contentHtml = (string)ob_get_clean();

$activeMenuKey = $isDocenteAccess ? 'analisis_ee' : 'administracion';
$breadcrumbs = [
    ['label' => 'Inicio', 'url' => '/dev/index.php'],
];
if ($isDocenteAccess) {
    $breadcrumbs[] = ['label' => 'Panel docente', 'url' => '/dev/modulos/docentes/index.php'];
} else {
    $breadcrumbs[] = ['label' => 'Administracion', 'url' => '/dev/modulos/administracion/index.php'];
}
$breadcrumbs[] = ['label' => 'Analisis EE'];

render_app_layout([
    'pageTitle' => 'Analisis de Eficiencia y Eficacia',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => $activeMenuKey,
    'menu' => $menu,
    'breadcrumbs' => $breadcrumbs,
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
