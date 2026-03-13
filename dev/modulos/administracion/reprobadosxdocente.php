<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/AppLayout.php';
require_once __DIR__ . '/../../app/Core/Periodo.php';
require_once __DIR__ . '/_reportes_docente_shared.php';

auth_require_login('/dev');
auth_require_module_access('administracion', '/dev');

$currentUser = auth_current_user() ?? [
    'name' => 'Usuario',
    'role' => 'ROL',
    'is_superrole' => false,
];

$menu = auth_menu_for_user('/dev', $currentUser);
$homeUrl = auth_home_path_for_user($currentUser);

$okMessage = isset($_GET['ok']) ? trim((string)$_GET['ok']) : null;
$errMessage = isset($_GET['err']) ? trim((string)$_GET['err']) : null;

$filters = reportes_docente_parse_filters($_GET);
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
    $errMessage = 'No se puede generar el reporte. Faltan estructuras: ' . implode(', ', $missingStructures);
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
            $errMessage = 'Selecciona un periodo para generar el reporte de reprobacion.';
        } else {
            $rows = reportes_docente_fetch_reprobados($link, $filters);
            if ($rows === [] && $okMessage === null && $errMessage === null) {
                $okMessage = 'No se encontraron resultados con los filtros seleccionados.';
            }
        }
    }
}

$summary = [
    'docentes' => count($rows),
    'total_registros' => 0,
    'total_reprobados' => 0,
];

$chartPayload = [
    'labels' => [],
    'values' => [],
];

foreach ($rows as $row) {
    $summary['total_registros'] += (int)($row['total_registros'] ?? 0);
    $summary['total_reprobados'] += (int)($row['reprobados'] ?? 0);

    $chartPayload['labels'][] = (string)($row['docente_nombre'] ?? '');
    $chartPayload['values'][] = (float)($row['porcentaje_reprobados'] ?? 0.0);
}

$summary['porcentaje_global'] = $summary['total_registros'] > 0
    ? round(($summary['total_reprobados'] / $summary['total_registros']) * 100, 2)
    : 0.0;

$chartPayloadJson = json_encode(
    $chartPayload,
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
if (!is_string($chartPayloadJson)) {
    $chartPayloadJson = '{"labels":[],"values":[]}';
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

<?php if ($operationsEnabled): ?>
    <?php if ($rows !== []): ?>
        <div class="row g-3 mb-3">
            <div class="col-12 col-md-4 reveal">
                <div class="metric-card">
                    <p class="metric-label">Docentes analizados</p>
                    <p class="metric-value"><?php echo (int)$summary['docentes']; ?></p>
                </div>
            </div>
            <div class="col-12 col-md-4 reveal">
                <div class="metric-card">
                    <p class="metric-label">Registros evaluados</p>
                    <p class="metric-value"><?php echo (int)$summary['total_registros']; ?></p>
                </div>
            </div>
            <div class="col-12 col-md-4 reveal">
                <div class="metric-card">
                    <p class="metric-label">Reprobacion global</p>
                    <p class="metric-value"><?php echo number_format((float)$summary['porcentaje_global'], 2); ?>%</p>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="card card-institucional reveal mb-3">
        <div class="card-header">Reporte de reprobacion por docente</div>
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
                    <a class="btn btn-outline-brand w-100" href="/dev/modulos/administracion/reprobadosxdocente.php">Limpiar filtros</a>
                    <a class="btn btn-outline-brand w-100" href="/dev/modulos/administracion/analisisee.php?<?php echo htmlspecialchars((string)http_build_query($_GET)); ?>">Abrir analisis EE</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card card-institucional reveal mb-3">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Resultados por docente</span>
            <small class="text-muted">Parcial analizado: <?php echo htmlspecialchars(reportes_docente_parcial_label((string)$filters['parcial'])); ?></small>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-institucional mb-0">
                    <thead>
                        <tr>
                            <th>Docente</th>
                            <th class="text-center">Total registros</th>
                            <th class="text-center">Reprobados</th>
                            <th class="text-center">% Reprobacion</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($rows === []): ?>
                            <tr>
                                <td colspan="4" class="text-center text-muted py-3">
                                    <?php echo $requestedSearch ? 'No hay resultados para los filtros seleccionados.' : 'Aplica filtros para visualizar resultados.'; ?>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($rows as $row): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars((string)($row['docente_nombre'] ?? '')); ?></td>
                                    <td class="text-center"><?php echo (int)($row['total_registros'] ?? 0); ?></td>
                                    <td class="text-center"><?php echo (int)($row['reprobados'] ?? 0); ?></td>
                                    <td class="text-center"><strong><?php echo number_format((float)($row['porcentaje_reprobados'] ?? 0), 2); ?>%</strong></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php if ($rows !== []): ?>
        <div class="card card-institucional reveal">
            <div class="card-header">Grafica de porcentaje de reprobacion</div>
            <div class="card-body">
                <canvas id="reprobacionChart" height="130"></canvas>
            </div>
        </div>

        <script id="chartReprobadosData" type="application/json"><?php echo $chartPayloadJson; ?></script>
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
        <script>
        document.addEventListener('DOMContentLoaded', function () {
            var dataNode = document.getElementById('chartReprobadosData');
            var chartNode = document.getElementById('reprobacionChart');
            if (!dataNode || !chartNode) {
                return;
            }

            var payload = { labels: [], values: [] };
            try {
                payload = JSON.parse(dataNode.textContent || '{}');
            } catch (error) {
                payload = { labels: [], values: [] };
            }

            var labels = Array.isArray(payload.labels) ? payload.labels : [];
            var values = Array.isArray(payload.values) ? payload.values : [];
            if (labels.length === 0 || values.length === 0 || typeof Chart === 'undefined') {
                return;
            }

            var maxValue = Math.max.apply(null, values.concat([10]));
            var maxAxis = Math.ceil(maxValue / 10) * 10;

            new Chart(chartNode.getContext('2d'), {
                type: 'bar',
                data: {
                    labels: labels,
                    datasets: [{
                        label: '% Reprobacion',
                        data: values,
                        backgroundColor: 'rgba(184, 39, 61, 0.75)',
                        borderColor: 'rgba(184, 39, 61, 1)',
                        borderWidth: 1,
                        borderRadius: 6
                    }]
                },
                options: {
                    responsive: true,
                    scales: {
                        y: {
                            beginAtZero: true,
                            max: maxAxis,
                            title: {
                                display: true,
                                text: 'Porcentaje (%)'
                            }
                        },
                        x: {
                            ticks: {
                                autoSkip: false,
                                maxRotation: 50,
                                minRotation: 20
                            }
                        }
                    },
                    plugins: {
                        legend: {
                            display: false
                        },
                        tooltip: {
                            callbacks: {
                                label: function (context) {
                                    return String(context.raw) + '%';
                                }
                            }
                        }
                    }
                }
            });
        });
        </script>
    <?php endif; ?>
<?php else: ?>
    <div class="card card-institucional reveal">
        <div class="card-header">Reporte de reprobacion por docente</div>
        <div class="card-body">
            <p class="text-muted mb-0">No se pudieron habilitar las consultas para este reporte en la base activa.</p>
        </div>
    </div>
<?php endif; ?>
<?php
$contentHtml = (string)ob_get_clean();

render_app_layout([
    'pageTitle' => 'Reprobacion por Docente',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'administracion',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio', 'url' => '/dev/index.php'],
        ['label' => 'Administracion', 'url' => '/dev/modulos/administracion/index.php'],
        ['label' => 'Reprobacion por docente'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
