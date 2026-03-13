<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/AppLayout.php';
require_once __DIR__ . '/../../app/Core/Periodo.php';

auth_require_login('/dev');
auth_require_module_access('alumnos', '/dev');

$currentUser = auth_current_user() ?? [
    'name' => 'Usuario',
    'role' => 'ROL',
    'is_superrole' => false,
];

$menu = auth_menu_for_user('/dev', $currentUser);
$homeUrl = auth_home_path_for_user($currentUser);

$search = trim((string)($_GET['q'] ?? ''));
$statusFilter = strtoupper(trim((string)($_GET['estatus'] ?? '')));
$allowedStatus = ['ACTIVO', 'BAJA_TEMPORAL', 'BAJA_DEFINITIVA', 'EGRESADO'];
if (!in_array($statusFilter, $allowedStatus, true)) {
    $statusFilter = '';
}

$periodoVigenteId = periodo_id_vigente($link);
$periodoFilterId = (int)($_GET['periodo_id'] ?? $periodoVigenteId);
$carreraFilterId = (int)($_GET['carrera_id'] ?? 0);
$grupoFilterId = (int)($_GET['grupo_id'] ?? 0);
$semestreFilter = (int)($_GET['semestre'] ?? 0);
if ($semestreFilter < 1 || $semestreFilter > 6) {
    $semestreFilter = 0;
}

$turnoFilter = strtoupper(trim((string)($_GET['turno'] ?? '')));
$allowedTurnos = ['MATUTINO', 'VESPERTINO', 'MIXTO'];
if (!in_array($turnoFilter, $allowedTurnos, true)) {
    $turnoFilter = '';
}

$inscripcionStatusFilter = strtoupper(trim((string)($_GET['inscripcion_estatus'] ?? '')));
$allowedInscripcionStatus = ['INSCRITO', 'BAJA', 'REINSCRITO', 'CONCLUIDO', 'SIN_INSCRIPCION'];
if (!in_array($inscripcionStatusFilter, $allowedInscripcionStatus, true)) {
    $inscripcionStatusFilter = '';
}

$stats = [
    'total' => 0,
    'activos' => 0,
    'baja_temporal' => 0,
    'baja_definitiva' => 0,
    'egresados' => 0,
];

$statsSql = 'SELECT
                COUNT(*) AS total,
                SUM(estatus_actual = "ACTIVO") AS activos,
                SUM(estatus_actual = "BAJA_TEMPORAL") AS baja_temporal,
                SUM(estatus_actual = "BAJA_DEFINITIVA") AS baja_definitiva,
                SUM(estatus_actual = "EGRESADO") AS egresados
             FROM alumnos';
$statsResult = $link->query($statsSql);
if ($statsResult) {
    $statsRow = $statsResult->fetch_assoc();
    if (is_array($statsRow)) {
        $stats = [
            'total' => (int)($statsRow['total'] ?? 0),
            'activos' => (int)($statsRow['activos'] ?? 0),
            'baja_temporal' => (int)($statsRow['baja_temporal'] ?? 0),
            'baja_definitiva' => (int)($statsRow['baja_definitiva'] ?? 0),
            'egresados' => (int)($statsRow['egresados'] ?? 0),
        ];
    }
}

$periodosOptions = [];
$periodosOptionIds = [];
$periodosResult = $link->query(
    'SELECT id, clave, nombre, estado
     FROM periodos_escolares
     ORDER BY fecha_inicio DESC, id DESC
     LIMIT 300'
);
if ($periodosResult) {
    while ($row = $periodosResult->fetch_assoc()) {
        if (is_array($row)) {
            $periodosOptions[] = $row;
            $periodoIdOption = (int)($row['id'] ?? 0);
            if ($periodoIdOption > 0) {
                $periodosOptionIds[$periodoIdOption] = true;
            }
        }
    }
}

if ($periodoFilterId > 0 && !isset($periodosOptionIds[$periodoFilterId])) {
    $periodoFilterId = 0;
}

$carrerasOptions = [];
$carrerasResult = $link->query(
    'SELECT id, clave, nombre
     FROM carreras
     ORDER BY nombre ASC
     LIMIT 500'
);
if ($carrerasResult) {
    while ($row = $carrerasResult->fetch_assoc()) {
        if (is_array($row)) {
            $carrerasOptions[] = $row;
        }
    }
}

$gruposOptions = [];
$gruposResult = $link->query(
    'SELECT
        g.id,
        g.semestre,
        g.grupo,
        g.turno,
        c.clave AS carrera_clave,
        c.nombre AS carrera_nombre,
        pe.clave AS periodo_clave
     FROM grupos g
     INNER JOIN carreras c ON c.id = g.carrera_id
     INNER JOIN periodos_escolares pe ON pe.id = g.periodo_id
     ORDER BY pe.fecha_inicio DESC, c.nombre ASC, g.semestre ASC, g.grupo ASC
     LIMIT 2000'
);
if ($gruposResult) {
    while ($row = $gruposResult->fetch_assoc()) {
        if (is_array($row)) {
            $gruposOptions[] = $row;
        }
    }
}

$sql = 'SELECT
            a.id,
            a.no_control,
            a.estatus_actual,
            a.activo,
            p.curp,
            p.nombre,
            p.apellido_paterno,
            p.apellido_materno,
            i.id AS inscripcion_id,
            i.estatus AS inscripcion_estatus,
            g.id AS grupo_id,
            g.semestre,
            g.grupo,
            g.turno,
            c.id AS carrera_id,
            c.clave AS carrera_clave,
            c.nombre AS carrera_nombre,
            pe.id AS periodo_id,
            pe.nombre AS periodo_nombre
        FROM alumnos a
        INNER JOIN personas p ON p.id = a.persona_id
        LEFT JOIN inscripciones i ON i.id = (
            SELECT i2.id
            FROM inscripciones i2
            WHERE i2.alumno_id = a.id
            ORDER BY i2.id DESC
            LIMIT 1
        )
        LEFT JOIN grupos g ON g.id = i.grupo_id
                LEFT JOIN carreras c ON c.id = g.carrera_id
        LEFT JOIN periodos_escolares pe ON pe.id = g.periodo_id
        WHERE (
            ? = ""
            OR a.no_control LIKE CONCAT("%", ?, "%")
            OR p.curp LIKE CONCAT("%", ?, "%")
            OR CONCAT_WS(" ", p.nombre, p.apellido_paterno, p.apellido_materno) LIKE CONCAT("%", ?, "%")
        )
          AND (
            ? = ""
            OR a.estatus_actual = ?
                )
                    AND (
                        ? = 0
                        OR pe.id = ?
                )
                    AND (
                        ? = 0
                        OR c.id = ?
                )
                    AND (
                        ? = 0
                        OR g.id = ?
                )
                    AND (
                        ? = 0
                        OR g.semestre = ?
                )
                    AND (
                        ? = ""
                        OR g.turno = ?
                )
                    AND (
                        ? = ""
                        OR (? = "SIN_INSCRIPCION" AND i.id IS NULL)
                        OR i.estatus = ?
        )
        ORDER BY a.created_at DESC
        LIMIT 250';

$rows = [];
$stmt = $link->prepare($sql);
if ($stmt) {
    $stmt->bind_param(
        'ssssssiiiiiiiisssss',
        $search,
        $search,
        $search,
        $search,
        $statusFilter,
        $statusFilter,
        $periodoFilterId,
        $periodoFilterId,
        $carreraFilterId,
        $carreraFilterId,
        $grupoFilterId,
        $grupoFilterId,
        $semestreFilter,
        $semestreFilter,
        $turnoFilter,
        $turnoFilter,
        $inscripcionStatusFilter,
        $inscripcionStatusFilter,
        $inscripcionStatusFilter
    );
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }
    }
    $stmt->close();
}

$estatusClass = static function (string $estatus): string {
    return match ($estatus) {
        'ACTIVO', 'INSCRITO', 'REINSCRITO', 'CONCLUIDO', 'EGRESADO' => 'success',
        'BAJA_TEMPORAL' => 'warning',
        default => 'danger',
    };
};

ob_start();
?>
<div class="row g-3 mb-3">
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Total alumnos</p>
            <p class="metric-value"><?php echo $stats['total']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Activos</p>
            <p class="metric-value"><?php echo $stats['activos']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Baja temporal</p>
            <p class="metric-value"><?php echo $stats['baja_temporal']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Baja definitiva</p>
            <p class="metric-value"><?php echo $stats['baja_definitiva']; ?></p>
        </div>
    </div>
</div>

<div class="card card-institucional reveal mb-3">
    <div class="card-header">Filtros de consulta</div>
    <div class="card-body">
        <form class="row g-2" method="GET">
            <div class="col-12 col-md-6">
                <label class="form-label">Buscar por no. control, CURP o nombre</label>
                <input class="form-control" type="text" name="q" value="<?php echo htmlspecialchars($search); ?>">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label">Estatus alumno</label>
                <select class="form-select" name="estatus">
                    <option value="">Todos</option>
                    <?php foreach ($allowedStatus as $status): ?>
                        <option value="<?php echo htmlspecialchars($status); ?>" <?php echo $statusFilter === $status ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($status); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label">Estatus inscripcion</label>
                <select class="form-select" name="inscripcion_estatus">
                    <option value="">Todos</option>
                    <?php foreach ($allowedInscripcionStatus as $inscripcionStatus): ?>
                        <option value="<?php echo htmlspecialchars($inscripcionStatus); ?>" <?php echo $inscripcionStatusFilter === $inscripcionStatus ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars(str_replace('_', ' ', $inscripcionStatus)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label">Periodo</label>
                <select class="form-select" name="periodo_id">
                    <option value="0">Todos</option>
                    <?php foreach ($periodosOptions as $periodo): ?>
                        <?php
                            $periodoLabel = (string)$periodo['clave']
                                . ' - '
                                . (string)$periodo['nombre']
                                . ' (' . (string)$periodo['estado'] . ')';
                        ?>
                        <option value="<?php echo (int)$periodo['id']; ?>" <?php echo $periodoFilterId === (int)$periodo['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($periodoLabel); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label">Carrera</label>
                <select class="form-select" name="carrera_id">
                    <option value="0">Todas</option>
                    <?php foreach ($carrerasOptions as $carrera): ?>
                        <option value="<?php echo (int)$carrera['id']; ?>" <?php echo $carreraFilterId === (int)$carrera['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars((string)$carrera['clave'] . ' - ' . (string)$carrera['nombre']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label">Semestre</label>
                <select class="form-select" name="semestre">
                    <option value="0">Todos</option>
                    <?php for ($semestre = 1; $semestre <= 6; $semestre++): ?>
                        <option value="<?php echo $semestre; ?>" <?php echo $semestreFilter === $semestre ? 'selected' : ''; ?>><?php echo $semestre; ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label">Turno</label>
                <select class="form-select" name="turno">
                    <option value="">Todos</option>
                    <?php foreach ($allowedTurnos as $turno): ?>
                        <option value="<?php echo htmlspecialchars($turno); ?>" <?php echo $turnoFilter === $turno ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($turno); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-5">
                <label class="form-label">Grupo</label>
                <select class="form-select" name="grupo_id">
                    <option value="0">Todos</option>
                    <?php foreach ($gruposOptions as $grupoOption): ?>
                        <?php
                            $grupoLabel = (string)$grupoOption['semestre']
                                . (string)$grupoOption['grupo']
                                . ' | '
                                . (string)$grupoOption['turno']
                                . ' | '
                                . (string)$grupoOption['carrera_clave']
                                . ' | '
                                . (string)$grupoOption['periodo_clave'];
                        ?>
                        <option value="<?php echo (int)$grupoOption['id']; ?>" <?php echo $grupoFilterId === (int)$grupoOption['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($grupoLabel); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-3 d-flex align-items-end gap-2">
                <button class="btn btn-brand w-100" type="submit"><i class="bi bi-search me-1"></i> Buscar</button>
                <a class="btn btn-outline-brand" href="/dev/modulos/alumnos/index.php">Limpiar</a>
            </div>
        </form>
    </div>
</div>

<div class="card card-institucional reveal">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Listado de alumnos</span>
        <small class="text-muted">Registros mostrados: <?php echo count($rows); ?></small>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-institucional mb-0">
                <thead>
                    <tr>
                        <th>No Control</th>
                        <th>Alumno</th>
                        <th>CURP</th>
                        <th>Carrera</th>
                        <th>Grupo</th>
                        <th>Periodo</th>
                        <th>Estatus alumno</th>
                        <th>Estatus inscripcion</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($rows === []): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">No se encontraron alumnos con los filtros seleccionados.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <?php
                                $fullName = trim(implode(' ', array_filter([
                                    (string)($row['nombre'] ?? ''),
                                    (string)($row['apellido_paterno'] ?? ''),
                                    (string)($row['apellido_materno'] ?? ''),
                                ])));
                                $grupo = isset($row['semestre'], $row['grupo'])
                                    ? ((string)$row['semestre'] . (string)$row['grupo'] . ' | ' . (string)($row['turno'] ?? ''))
                                    : 'Sin grupo';
                                $carreraLabel = isset($row['carrera_clave'], $row['carrera_nombre'])
                                    ? ((string)$row['carrera_clave'] . ' - ' . (string)$row['carrera_nombre'])
                                    : 'Sin carrera';
                                $estatusAlumno = (string)($row['estatus_actual'] ?? 'N/D');
                                $estatusInscripcion = (string)($row['inscripcion_estatus'] ?? 'SIN_INSCRIPCION');
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars((string)($row['no_control'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars($fullName !== '' ? $fullName : 'Sin nombre'); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['curp'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars($carreraLabel); ?></td>
                                <td><?php echo htmlspecialchars($grupo); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['periodo_nombre'] ?? 'Sin periodo')); ?></td>
                                <td><span class="status-pill <?php echo htmlspecialchars($estatusClass($estatusAlumno)); ?>"><?php echo htmlspecialchars($estatusAlumno); ?></span></td>
                                <td><span class="status-pill <?php echo htmlspecialchars($estatusClass($estatusInscripcion)); ?>"><?php echo htmlspecialchars($estatusInscripcion); ?></span></td>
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
    'pageTitle' => 'Modulo Alumnos',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'alumnos',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio'],
        ['label' => 'Alumnos'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
