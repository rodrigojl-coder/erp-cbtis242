<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/AppLayout.php';
require_once __DIR__ . '/../../app/Core/Periodo.php';

auth_require_login('/dev');
auth_require_module_access('escolares', '/dev');

$currentUser = auth_current_user() ?? [
    'name' => 'Usuario',
    'role' => 'ROL',
    'is_superrole' => false,
];

$menu = auth_menu_for_user('/dev', $currentUser);
$homeUrl = auth_home_path_for_user($currentUser);
$redirectPath = '/dev/modulos/escolares/index.php';

$okMessage = isset($_GET['ok']) ? trim((string)$_GET['ok']) : null;
$errMessage = isset($_GET['err']) ? trim((string)$_GET['err']) : null;
$periodoVigenteId = periodo_id_vigente($link);

$requiredTables = ['carreras', 'grupos', 'periodos_escolares'];
$missingTables = [];
foreach ($requiredTables as $tableName) {
    $escapedTable = $link->real_escape_string($tableName);
    $checkResult = $link->query("SHOW TABLES LIKE '{$escapedTable}'");
    if (!$checkResult || (int)$checkResult->num_rows === 0) {
        $missingTables[] = $tableName;
    }
}

$operationsEnabled = ($missingTables === []);
if (!$operationsEnabled && $errMessage === null) {
    $errMessage = 'No se encontraron tablas requeridas para este modulo en la base actual: ' . implode(', ', $missingTables);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $operationsEnabled) {
    $action = trim((string)($_POST['action'] ?? ''));

    if ($action === 'crear_periodo') {
        $clave = strtoupper(trim((string)($_POST['clave_periodo'] ?? '')));
        $nombre = trim((string)($_POST['nombre_periodo'] ?? ''));
        $fechaInicio = trim((string)($_POST['fecha_inicio'] ?? ''));
        $fechaFin = trim((string)($_POST['fecha_fin'] ?? ''));
        $estado = strtoupper(trim((string)($_POST['estado_periodo'] ?? 'PLANEADO')));

        if ($clave === '' || $nombre === '' || $fechaInicio === '' || $fechaFin === '') {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Clave, nombre y vigencia del periodo son obligatorios'));
            exit;
        }

        $inicioDate = DateTime::createFromFormat('Y-m-d', $fechaInicio);
        $finDate = DateTime::createFromFormat('Y-m-d', $fechaFin);
        $fechasValidas = $inicioDate instanceof DateTime
            && $finDate instanceof DateTime
            && $inicioDate->format('Y-m-d') === $fechaInicio
            && $finDate->format('Y-m-d') === $fechaFin;

        if (!$fechasValidas) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Formato de fechas invalido para el periodo'));
            exit;
        }

        if ($fechaFin < $fechaInicio) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('La fecha fin no puede ser menor a la fecha inicio'));
            exit;
        }

        $validEstados = ['PLANEADO', 'ACTIVO', 'CERRADO'];
        if (!in_array($estado, $validEstados, true)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Estado de periodo invalido'));
            exit;
        }

        $stmt = $link->prepare(
            'INSERT INTO periodos_escolares (clave, nombre, fecha_inicio, fecha_fin, estado)
             VALUES (?, ?, ?, ?, ?)'
        );
        if (!$stmt) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar el registro de periodo'));
            exit;
        }

        $stmt->bind_param('sssss', $clave, $nombre, $fechaInicio, $fechaFin, $estado);
        if (!$stmt->execute()) {
            $msg = ((int)$link->errno === 1062)
                ? 'La clave del periodo ya existe'
                : 'No se pudo registrar el periodo';
            $stmt->close();
            header('Location: ' . $redirectPath . '?err=' . urlencode($msg));
            exit;
        }

        $stmt->close();
        header('Location: ' . $redirectPath . '?ok=' . urlencode('Periodo escolar registrado correctamente'));
        exit;
    }

    if ($action === 'crear_carrera') {
        $clave = strtoupper(trim((string)($_POST['clave'] ?? '')));
        $nombre = trim((string)($_POST['nombre'] ?? ''));
        $descripcion = trim((string)($_POST['descripcion'] ?? ''));
        $descripcionValue = $descripcion === '' ? null : $descripcion;

        if ($clave === '' || $nombre === '') {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Clave y nombre de carrera son obligatorios'));
            exit;
        }

        $stmt = $link->prepare('INSERT INTO carreras (clave, nombre, descripcion, activa) VALUES (?, ?, ?, 1)');
        if (!$stmt) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar el registro de carrera'));
            exit;
        }

        $stmt->bind_param('sss', $clave, $nombre, $descripcionValue);
        if (!$stmt->execute()) {
            $msg = ((int)$link->errno === 1062)
                ? 'La clave de carrera ya existe'
                : 'No se pudo registrar la carrera';
            $stmt->close();
            header('Location: ' . $redirectPath . '?err=' . urlencode($msg));
            exit;
        }

        $stmt->close();
        header('Location: ' . $redirectPath . '?ok=' . urlencode('Carrera registrada correctamente'));
        exit;
    }

    if ($action === 'crear_grupo') {
        $periodoId = (int)($_POST['periodo_id'] ?? 0);
        $carreraId = (int)($_POST['carrera_id'] ?? 0);
        $semestre = (int)($_POST['semestre'] ?? 0);
        $grupo = strtoupper(trim((string)($_POST['grupo'] ?? '')));
        $turno = strtoupper(trim((string)($_POST['turno'] ?? '')));

        if ($periodoId <= 0) {
            $periodoId = $periodoVigenteId;
        }

        if ($periodoId <= 0 || $carreraId <= 0 || $semestre < 1 || $semestre > 6) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Periodo, carrera y semestre son obligatorios'));
            exit;
        }

        if (preg_match('/^[A-Z0-9]{1,10}$/', $grupo) !== 1) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Grupo invalido. Ejemplo valido: A, B, C, D, 2A'));
            exit;
        }

        $validTurnos = ['MATUTINO', 'VESPERTINO', 'MIXTO'];
        if (!in_array($turno, $validTurnos, true)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Turno invalido'));
            exit;
        }

        $stmt = $link->prepare(
            'INSERT INTO grupos (periodo_id, carrera_id, semestre, grupo, turno, estatus)
             VALUES (?, ?, ?, ?, ?, "ACTIVO")'
        );
        if (!$stmt) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar el registro de grupo'));
            exit;
        }

        $stmt->bind_param('iiiss', $periodoId, $carreraId, $semestre, $grupo, $turno);
        if (!$stmt->execute()) {
            $msg = ((int)$link->errno === 1062)
                ? 'Ya existe ese grupo para el periodo y carrera seleccionados'
                : 'No se pudo registrar el grupo';
            $stmt->close();
            header('Location: ' . $redirectPath . '?err=' . urlencode($msg));
            exit;
        }

        $stmt->close();
        header('Location: ' . $redirectPath . '?ok=' . urlencode('Grupo registrado y asociado a carrera'));
        exit;
    }

    if ($action === 'asignar_grupo_carrera') {
        $grupoId = (int)($_POST['grupo_id'] ?? 0);
        $carreraId = (int)($_POST['carrera_id'] ?? 0);

        if ($grupoId <= 0 || $carreraId <= 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Selecciona grupo y carrera para asociar'));
            exit;
        }

        $stmt = $link->prepare('UPDATE grupos SET carrera_id = ? WHERE id = ?');
        if (!$stmt) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar la asociacion'));
            exit;
        }

        $stmt->bind_param('ii', $carreraId, $grupoId);
        if (!$stmt->execute()) {
            $msg = ((int)$link->errno === 1062)
                ? 'La asociacion genera conflicto con un grupo ya existente'
                : 'No se pudo asociar el grupo a la carrera';
            $stmt->close();
            header('Location: ' . $redirectPath . '?err=' . urlencode($msg));
            exit;
        }

        $stmt->close();
        header('Location: ' . $redirectPath . '?ok=' . urlencode('Grupo asociado a carrera correctamente'));
        exit;
    }

    if ($action === 'actualizar_periodo') {
        $periodoId = (int)($_POST['periodo_id'] ?? 0);
        $clave = strtoupper(trim((string)($_POST['clave_periodo'] ?? '')));
        $nombre = trim((string)($_POST['nombre_periodo'] ?? ''));
        $fechaInicio = trim((string)($_POST['fecha_inicio'] ?? ''));
        $fechaFin = trim((string)($_POST['fecha_fin'] ?? ''));
        $estado = strtoupper(trim((string)($_POST['estado_periodo'] ?? 'PLANEADO')));

        if ($periodoId <= 0 || $clave === '' || $nombre === '' || $fechaInicio === '' || $fechaFin === '') {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Datos incompletos para actualizar periodo'));
            exit;
        }

        $inicioDate = DateTime::createFromFormat('Y-m-d', $fechaInicio);
        $finDate = DateTime::createFromFormat('Y-m-d', $fechaFin);
        $fechasValidas = $inicioDate instanceof DateTime
            && $finDate instanceof DateTime
            && $inicioDate->format('Y-m-d') === $fechaInicio
            && $finDate->format('Y-m-d') === $fechaFin;

        if (!$fechasValidas) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Formato de fechas invalido para el periodo'));
            exit;
        }

        if ($fechaFin < $fechaInicio) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('La fecha fin no puede ser menor a la fecha inicio'));
            exit;
        }

        $validEstados = ['PLANEADO', 'ACTIVO', 'CERRADO'];
        if (!in_array($estado, $validEstados, true)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Estado de periodo invalido'));
            exit;
        }

        $stmt = $link->prepare(
            'UPDATE periodos_escolares
             SET clave = ?, nombre = ?, fecha_inicio = ?, fecha_fin = ?, estado = ?
             WHERE id = ?
             LIMIT 1'
        );
        if (!$stmt) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar actualizacion de periodo'));
            exit;
        }

        $stmt->bind_param('sssssi', $clave, $nombre, $fechaInicio, $fechaFin, $estado, $periodoId);
        if (!$stmt->execute()) {
            $msg = ((int)$link->errno === 1062)
                ? 'La clave del periodo ya existe'
                : 'No se pudo actualizar el periodo';
            $stmt->close();
            header('Location: ' . $redirectPath . '?err=' . urlencode($msg));
            exit;
        }

        $stmt->close();
        header('Location: ' . $redirectPath . '?ok=' . urlencode('Periodo escolar actualizado correctamente'));
        exit;
    }

    if ($action === 'actualizar_carrera') {
        $carreraId = (int)($_POST['carrera_id'] ?? 0);
        $clave = strtoupper(trim((string)($_POST['clave'] ?? '')));
        $nombre = trim((string)($_POST['nombre'] ?? ''));
        $descripcion = trim((string)($_POST['descripcion'] ?? ''));
        $descripcionValue = ($descripcion === '') ? null : $descripcion;
        $activa = isset($_POST['carrera_activa']) ? 1 : 0;

        if ($carreraId <= 0 || $clave === '' || $nombre === '') {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Clave y nombre son obligatorios para actualizar carrera'));
            exit;
        }

        $stmt = $link->prepare(
            'UPDATE carreras
             SET clave = ?, nombre = ?, descripcion = ?, activa = ?
             WHERE id = ?
             LIMIT 1'
        );
        if (!$stmt) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar actualizacion de carrera'));
            exit;
        }

        $stmt->bind_param('sssii', $clave, $nombre, $descripcionValue, $activa, $carreraId);
        if (!$stmt->execute()) {
            $msg = ((int)$link->errno === 1062)
                ? 'La clave de carrera ya existe'
                : 'No se pudo actualizar la carrera';
            $stmt->close();
            header('Location: ' . $redirectPath . '?err=' . urlencode($msg));
            exit;
        }

        $stmt->close();
        header('Location: ' . $redirectPath . '?ok=' . urlencode('Carrera actualizada correctamente'));
        exit;
    }

    if ($action === 'actualizar_grupo') {
        $grupoId = (int)($_POST['grupo_id'] ?? 0);
        $periodoId = (int)($_POST['periodo_id'] ?? 0);
        $carreraId = (int)($_POST['carrera_id'] ?? 0);
        $semestre = (int)($_POST['semestre'] ?? 0);
        $grupo = strtoupper(trim((string)($_POST['grupo'] ?? '')));
        $turno = strtoupper(trim((string)($_POST['turno'] ?? '')));
        $estatus = strtoupper(trim((string)($_POST['estatus'] ?? 'ACTIVO')));

        if ($grupoId <= 0 || $periodoId <= 0 || $carreraId <= 0 || $semestre < 1 || $semestre > 6) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Datos incompletos para actualizar grupo'));
            exit;
        }

        if (preg_match('/^[A-Z0-9]{1,10}$/', $grupo) !== 1) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Grupo invalido. Ejemplo valido: A, B, C, D, 2A'));
            exit;
        }

        $validTurnos = ['MATUTINO', 'VESPERTINO', 'MIXTO'];
        if (!in_array($turno, $validTurnos, true)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Turno invalido'));
            exit;
        }

        $validEstatus = ['ACTIVO', 'CERRADO'];
        if (!in_array($estatus, $validEstatus, true)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Estatus de grupo invalido'));
            exit;
        }

        $stmt = $link->prepare(
            'UPDATE grupos
             SET periodo_id = ?, carrera_id = ?, semestre = ?, grupo = ?, turno = ?, estatus = ?
             WHERE id = ?
             LIMIT 1'
        );
        if (!$stmt) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar actualizacion de grupo'));
            exit;
        }

        $stmt->bind_param('iiisssi', $periodoId, $carreraId, $semestre, $grupo, $turno, $estatus, $grupoId);
        if (!$stmt->execute()) {
            $msg = ((int)$link->errno === 1062)
                ? 'La configuracion de grupo ya existe para ese periodo y carrera'
                : 'No se pudo actualizar el grupo';
            $stmt->close();
            header('Location: ' . $redirectPath . '?err=' . urlencode($msg));
            exit;
        }

        $stmt->close();
        header('Location: ' . $redirectPath . '?ok=' . urlencode('Grupo actualizado correctamente'));
        exit;
    }

    header('Location: ' . $redirectPath . '?err=' . urlencode('Accion no reconocida'));
    exit;
}

$stats = [
    'carreras_activas' => 0,
    'periodos_activos' => 0,
    'grupos_activos' => 0,
    'grupos_totales' => 0,
];
$carreras = [];
$periodos = [];
$grupos = [];

$searchPeriodos = trim((string)($_GET['q_periodos'] ?? ''));
$searchCarreras = trim((string)($_GET['q_carreras'] ?? ''));
$searchGrupos = trim((string)($_GET['q_grupos'] ?? ''));

$buildFilterUrl = static function (string $basePath, array $params): string {
    $sanitized = [];
    foreach ($params as $key => $value) {
        $text = trim((string)$value);
        if ($text !== '') {
            $sanitized[$key] = $text;
        }
    }

    if ($sanitized === []) {
        return $basePath;
    }

    return $basePath . '?' . http_build_query($sanitized);
};

$periodosClearUrl = $buildFilterUrl($redirectPath, [
    'q_carreras' => $searchCarreras,
    'q_grupos' => $searchGrupos,
]);
$carrerasClearUrl = $buildFilterUrl($redirectPath, [
    'q_periodos' => $searchPeriodos,
    'q_grupos' => $searchGrupos,
]);
$gruposClearUrl = $buildFilterUrl($redirectPath, [
    'q_periodos' => $searchPeriodos,
    'q_carreras' => $searchCarreras,
]);

if ($operationsEnabled) {
    $statsResult = $link->query(
        'SELECT
            (SELECT COUNT(*) FROM carreras WHERE activa = 1) AS carreras_activas,
            (SELECT COUNT(*) FROM periodos_escolares WHERE estado = "ACTIVO") AS periodos_activos,
            (SELECT COUNT(*) FROM grupos WHERE estatus = "ACTIVO") AS grupos_activos,
            (SELECT COUNT(*) FROM grupos) AS grupos_totales'
    );
    if ($statsResult) {
        $statsRow = $statsResult->fetch_assoc();
        if (is_array($statsRow)) {
            $stats = [
                'carreras_activas' => (int)($statsRow['carreras_activas'] ?? 0),
                'periodos_activos' => (int)($statsRow['periodos_activos'] ?? 0),
                'grupos_activos' => (int)($statsRow['grupos_activos'] ?? 0),
                'grupos_totales' => (int)($statsRow['grupos_totales'] ?? 0),
            ];
        }
    }

    $carrerasResult = $link->query(
        'SELECT id, clave, nombre, descripcion, activa
         FROM carreras
         ORDER BY activa DESC, nombre ASC
         LIMIT 500'
    );
    if ($carrerasResult) {
        while ($row = $carrerasResult->fetch_assoc()) {
            if (is_array($row)) {
                $carreras[] = $row;
            }
        }
    }

    $periodosResult = $link->query(
        'SELECT id, clave, nombre, estado, fecha_inicio, fecha_fin
         FROM periodos_escolares
         ORDER BY fecha_inicio DESC, id DESC
         LIMIT 100'
    );
    if ($periodosResult) {
        while ($row = $periodosResult->fetch_assoc()) {
            if (is_array($row)) {
                $periodos[] = $row;
            }
        }
    }

    $gruposResult = $link->query(
        'SELECT
            g.id,
            g.periodo_id,
            g.carrera_id,
            g.semestre,
            g.grupo,
            g.turno,
            g.estatus,
            c.clave AS carrera_clave,
            c.nombre AS carrera_nombre,
            pe.clave AS periodo_clave,
            pe.nombre AS periodo_nombre
         FROM grupos g
         INNER JOIN carreras c ON c.id = g.carrera_id
         INNER JOIN periodos_escolares pe ON pe.id = g.periodo_id
         ORDER BY pe.id DESC, g.semestre ASC, g.grupo ASC
         LIMIT 500'
    );
    if ($gruposResult) {
        while ($row = $gruposResult->fetch_assoc()) {
            if (is_array($row)) {
                $grupos[] = $row;
            }
        }
    }
}

$periodosTable = $periodos;
if ($searchPeriodos !== '') {
    $periodosTable = array_values(array_filter(
        $periodos,
        static function (array $periodo) use ($searchPeriodos): bool {
            $needle = strtolower($searchPeriodos);
            $haystack = strtolower(trim(implode(' ', [
                (string)($periodo['clave'] ?? ''),
                (string)($periodo['nombre'] ?? ''),
                (string)($periodo['estado'] ?? ''),
            ])));
            return $needle === '' || str_contains($haystack, $needle);
        }
    ));
}

$carrerasTable = $carreras;
if ($searchCarreras !== '') {
    $carrerasTable = array_values(array_filter(
        $carreras,
        static function (array $carrera) use ($searchCarreras): bool {
            $needle = strtolower($searchCarreras);
            $haystack = strtolower(trim(implode(' ', [
                (string)($carrera['clave'] ?? ''),
                (string)($carrera['nombre'] ?? ''),
                (string)($carrera['descripcion'] ?? ''),
            ])));
            return $needle === '' || str_contains($haystack, $needle);
        }
    ));
}

$gruposTable = $grupos;
if ($searchGrupos !== '') {
    $gruposTable = array_values(array_filter(
        $grupos,
        static function (array $grupo) use ($searchGrupos): bool {
            $needle = strtolower($searchGrupos);
            $haystack = strtolower(trim(implode(' ', [
                (string)($grupo['semestre'] ?? '') . (string)($grupo['grupo'] ?? ''),
                (string)($grupo['carrera_clave'] ?? ''),
                (string)($grupo['carrera_nombre'] ?? ''),
                (string)($grupo['periodo_clave'] ?? ''),
                (string)($grupo['periodo_nombre'] ?? ''),
                (string)($grupo['turno'] ?? ''),
                (string)($grupo['estatus'] ?? ''),
            ])));
            return $needle === '' || str_contains($haystack, $needle);
        }
    ));
}

$estatusClass = static function (string $estatus): string {
    return match ($estatus) {
        'ACTIVO' => 'success',
        'PLANEADO' => 'warning',
        default => 'danger',
    };
};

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
    <div class="col-12 col-md-4 reveal">
        <div class="metric-card">
            <p class="metric-label">Carreras activas</p>
            <p class="metric-value"><?php echo $stats['carreras_activas']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-4 reveal">
        <div class="metric-card">
            <p class="metric-label">Grupos abiertos</p>
            <p class="metric-value"><?php echo $stats['grupos_activos']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-4 reveal">
        <div class="metric-card">
            <p class="metric-label">Periodos activos</p>
            <p class="metric-value"><?php echo $stats['periodos_activos']; ?></p>
        </div>
    </div>
</div>

<?php if ($operationsEnabled): ?>
    <div class="row g-3 mb-3">
        <div class="col-12 col-xl-3 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Crear periodo escolar</div>
                <div class="card-body">
                    <form class="row g-2" method="POST">
                        <input type="hidden" name="action" value="crear_periodo">
                        <div class="col-12">
                            <label class="form-label">Clave</label>
                            <input class="form-control" type="text" name="clave_periodo" maxlength="20" placeholder="2026-A" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Nombre</label>
                            <input class="form-control" type="text" name="nombre_periodo" maxlength="120" placeholder="Ciclo 2026-A" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Inicio</label>
                            <input class="form-control" type="date" name="fecha_inicio" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Fin</label>
                            <input class="form-control" type="date" name="fecha_fin" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Estado</label>
                            <select class="form-select" name="estado_periodo" required>
                                <option value="PLANEADO">PLANEADO</option>
                                <option value="ACTIVO">ACTIVO</option>
                                <option value="CERRADO">CERRADO</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <button class="btn btn-brand w-100" type="submit">Guardar periodo</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-3 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Registrar carrera</div>
                <div class="card-body">
                    <form class="row g-2" method="POST">
                        <input type="hidden" name="action" value="crear_carrera">
                        <div class="col-12">
                            <label class="form-label">Clave</label>
                            <input class="form-control" type="text" name="clave" maxlength="20" placeholder="PROG" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Nombre</label>
                            <input class="form-control" type="text" name="nombre" maxlength="150" placeholder="Programacion" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Descripcion</label>
                            <textarea class="form-control" name="descripcion" rows="2" maxlength="255" placeholder="Opcional"></textarea>
                        </div>
                        <div class="col-12">
                            <button class="btn btn-brand w-100" type="submit">Guardar carrera</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-3 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Crear grupo asociado a carrera</div>
                <div class="card-body">
                    <form class="row g-2" method="POST">
                        <input type="hidden" name="action" value="crear_grupo">
                        <div class="col-12">
                            <label class="form-label">Periodo</label>
                            <select class="form-select" name="periodo_id" required>
                                <option value="">Selecciona periodo</option>
                                <?php foreach ($periodos as $periodo): ?>
                                    <option value="<?php echo (int)$periodo['id']; ?>" <?php echo $periodoVigenteId === (int)$periodo['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars((string)$periodo['clave'] . ' - ' . (string)$periodo['nombre']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Carrera</label>
                            <select class="form-select" name="carrera_id" required>
                                <option value="">Selecciona carrera</option>
                                <?php foreach ($carreras as $carrera): ?>
                                    <option value="<?php echo (int)$carrera['id']; ?>">
                                        <?php echo htmlspecialchars((string)$carrera['clave'] . ' - ' . (string)$carrera['nombre']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Semestre</label>
                            <select class="form-select" name="semestre" required>
                                <option value="">Sem</option>
                                <?php for ($s = 1; $s <= 6; $s++): ?>
                                    <option value="<?php echo $s; ?>"><?php echo $s; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Grupo</label>
                            <input class="form-control" type="text" name="grupo" maxlength="10" placeholder="D" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Turno</label>
                            <select class="form-select" name="turno" required>
                                <option value="">Selecciona turno</option>
                                <option value="MATUTINO">MATUTINO</option>
                                <option value="VESPERTINO">VESPERTINO</option>
                                <option value="MIXTO">MIXTO</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <button class="btn btn-brand w-100" type="submit">Crear grupo</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-3 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Asociar grupo existente a carrera</div>
                <div class="card-body">
                    <form class="row g-2" method="POST">
                        <input type="hidden" name="action" value="asignar_grupo_carrera">
                        <div class="col-12">
                            <label class="form-label">Grupo</label>
                            <select class="form-select" name="grupo_id" required>
                                <option value="">Selecciona grupo</option>
                                <?php foreach ($grupos as $grupo): ?>
                                    <?php $grupoLabel = (string)$grupo['semestre'] . (string)$grupo['grupo']; ?>
                                    <option value="<?php echo (int)$grupo['id']; ?>">
                                        <?php echo htmlspecialchars($grupoLabel . ' | ' . (string)$grupo['periodo_clave'] . ' | ' . (string)$grupo['carrera_nombre']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Nueva carrera</label>
                            <select class="form-select" name="carrera_id" required>
                                <option value="">Selecciona carrera</option>
                                <?php foreach ($carreras as $carrera): ?>
                                    <option value="<?php echo (int)$carrera['id']; ?>">
                                        <?php echo htmlspecialchars((string)$carrera['clave'] . ' - ' . (string)$carrera['nombre']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <button class="btn btn-outline-brand w-100" type="submit">Asociar carrera</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="card card-institucional mb-3 reveal">
        <div class="card-header">Periodos escolares registrados</div>
        <div class="card-body p-0">
            <form class="p-3 border-bottom" method="GET">
                <input type="hidden" name="q_carreras" value="<?php echo htmlspecialchars($searchCarreras); ?>">
                <input type="hidden" name="q_grupos" value="<?php echo htmlspecialchars($searchGrupos); ?>">
                <div class="row g-2">
                    <div class="col-12 col-md-8">
                        <label class="form-label mb-1">Filtrar periodos (clave, nombre o estado)</label>
                        <input class="form-control" type="text" name="q_periodos" value="<?php echo htmlspecialchars($searchPeriodos); ?>" placeholder="Ej. 2026-A, Activo">
                    </div>
                    <div class="col-12 col-md-4 d-flex align-items-end gap-2">
                        <button class="btn btn-brand w-100" type="submit">Filtrar</button>
                        <a class="btn btn-outline-brand" href="<?php echo htmlspecialchars($periodosClearUrl); ?>">Limpiar</a>
                    </div>
                </div>
            </form>
            <div class="table-responsive">
                <table class="table table-institucional mb-0">
                    <thead>
                        <tr>
                            <th>Clave</th>
                            <th>Nombre</th>
                            <th>Vigencia</th>
                            <th>Estado</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($periodosTable === []): ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted py-3">Sin periodos registrados</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($periodosTable as $periodo): ?>
                                <?php $estadoPeriodo = (string)($periodo['estado'] ?? 'PLANEADO'); ?>
                                <tr>
                                    <td><?php echo htmlspecialchars((string)($periodo['clave'] ?? '')); ?></td>
                                    <td><?php echo htmlspecialchars((string)($periodo['nombre'] ?? '')); ?></td>
                                    <td>
                                        <?php
                                            $vigencia = trim((string)($periodo['fecha_inicio'] ?? '') . ' a ' . (string)($periodo['fecha_fin'] ?? ''));
                                            echo htmlspecialchars($vigencia);
                                        ?>
                                    </td>
                                    <td>
                                        <span class="status-pill <?php echo htmlspecialchars($estatusClass($estadoPeriodo)); ?>">
                                            <?php echo htmlspecialchars($estadoPeriodo); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-brand"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalEditarPeriodo"
                                            data-periodo-id="<?php echo (int)$periodo['id']; ?>"
                                            data-clave="<?php echo htmlspecialchars((string)($periodo['clave'] ?? ''), ENT_QUOTES); ?>"
                                            data-nombre="<?php echo htmlspecialchars((string)($periodo['nombre'] ?? ''), ENT_QUOTES); ?>"
                                            data-fecha-inicio="<?php echo htmlspecialchars((string)($periodo['fecha_inicio'] ?? ''), ENT_QUOTES); ?>"
                                            data-fecha-fin="<?php echo htmlspecialchars((string)($periodo['fecha_fin'] ?? ''), ENT_QUOTES); ?>"
                                            data-estado="<?php echo htmlspecialchars($estadoPeriodo, ENT_QUOTES); ?>"
                                        >
                                            Gestionar
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-xl-5 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Carreras registradas</div>
                <div class="card-body p-0">
                    <form class="p-3 border-bottom" method="GET">
                        <input type="hidden" name="q_periodos" value="<?php echo htmlspecialchars($searchPeriodos); ?>">
                        <input type="hidden" name="q_grupos" value="<?php echo htmlspecialchars($searchGrupos); ?>">
                        <div class="row g-2">
                            <div class="col-12 col-md-8">
                                <label class="form-label mb-1">Filtrar carreras (clave, nombre o descripcion)</label>
                                <input class="form-control" type="text" name="q_carreras" value="<?php echo htmlspecialchars($searchCarreras); ?>" placeholder="Ej. PROG, Programacion">
                            </div>
                            <div class="col-12 col-md-4 d-flex align-items-end gap-2">
                                <button class="btn btn-brand w-100" type="submit">Filtrar</button>
                                <a class="btn btn-outline-brand" href="<?php echo htmlspecialchars($carrerasClearUrl); ?>">Limpiar</a>
                            </div>
                        </div>
                    </form>
                    <div class="table-responsive">
                        <table class="table table-institucional mb-0">
                            <thead>
                                <tr>
                                    <th>Clave</th>
                                    <th>Nombre</th>
                                    <th>Estatus</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($carrerasTable === []): ?>
                                    <tr>
                                        <td colspan="4" class="text-center text-muted py-3">Sin carreras registradas</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($carrerasTable as $carrera): ?>
                                        <?php $activa = ((int)($carrera['activa'] ?? 0) === 1); ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars((string)$carrera['clave']); ?></td>
                                            <td>
                                                <?php echo htmlspecialchars((string)$carrera['nombre']); ?>
                                                <small class="text-muted d-block"><?php echo htmlspecialchars((string)($carrera['descripcion'] ?? '')); ?></small>
                                            </td>
                                            <td>
                                                <span class="status-pill <?php echo $activa ? 'success' : 'danger'; ?>">
                                                    <?php echo $activa ? 'ACTIVA' : 'INACTIVA'; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-outline-brand"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#modalEditarCarrera"
                                                    data-carrera-id="<?php echo (int)$carrera['id']; ?>"
                                                    data-clave="<?php echo htmlspecialchars((string)($carrera['clave'] ?? ''), ENT_QUOTES); ?>"
                                                    data-nombre="<?php echo htmlspecialchars((string)($carrera['nombre'] ?? ''), ENT_QUOTES); ?>"
                                                    data-descripcion="<?php echo htmlspecialchars((string)($carrera['descripcion'] ?? ''), ENT_QUOTES); ?>"
                                                    data-activa="<?php echo $activa ? '1' : '0'; ?>"
                                                >
                                                    Gestionar
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-7 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Grupos y su carrera asociada</div>
                <div class="card-body p-0">
                    <form class="p-3 border-bottom" method="GET">
                        <input type="hidden" name="q_periodos" value="<?php echo htmlspecialchars($searchPeriodos); ?>">
                        <input type="hidden" name="q_carreras" value="<?php echo htmlspecialchars($searchCarreras); ?>">
                        <div class="row g-2">
                            <div class="col-12 col-md-8">
                                <label class="form-label mb-1">Filtrar grupos (grupo, carrera, periodo, turno o estatus)</label>
                                <input class="form-control" type="text" name="q_grupos" value="<?php echo htmlspecialchars($searchGrupos); ?>" placeholder="Ej. 2A, Matutino, Activo">
                            </div>
                            <div class="col-12 col-md-4 d-flex align-items-end gap-2">
                                <button class="btn btn-brand w-100" type="submit">Filtrar</button>
                                <a class="btn btn-outline-brand" href="<?php echo htmlspecialchars($gruposClearUrl); ?>">Limpiar</a>
                            </div>
                        </div>
                    </form>
                    <div class="table-responsive">
                        <table class="table table-institucional mb-0">
                            <thead>
                                <tr>
                                    <th>Grupo</th>
                                    <th>Carrera</th>
                                    <th>Periodo</th>
                                    <th>Turno</th>
                                    <th>Estatus</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($gruposTable === []): ?>
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-3">Sin grupos registrados</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($gruposTable as $grupo): ?>
                                        <?php $grupoLabel = (string)$grupo['semestre'] . (string)$grupo['grupo']; ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($grupoLabel); ?></td>
                                            <td>
                                                <?php echo htmlspecialchars((string)$grupo['carrera_nombre']); ?>
                                                <small class="text-muted d-block"><?php echo htmlspecialchars((string)$grupo['carrera_clave']); ?></small>
                                            </td>
                                            <td><?php echo htmlspecialchars((string)$grupo['periodo_nombre']); ?></td>
                                            <td><?php echo htmlspecialchars((string)$grupo['turno']); ?></td>
                                            <td>
                                                <span class="status-pill <?php echo htmlspecialchars($estatusClass((string)$grupo['estatus'])); ?>">
                                                    <?php echo htmlspecialchars((string)$grupo['estatus']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-outline-brand"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#modalEditarGrupo"
                                                    data-grupo-id="<?php echo (int)$grupo['id']; ?>"
                                                    data-periodo-id="<?php echo (int)$grupo['periodo_id']; ?>"
                                                    data-carrera-id="<?php echo (int)$grupo['carrera_id']; ?>"
                                                    data-semestre="<?php echo (int)$grupo['semestre']; ?>"
                                                    data-grupo="<?php echo htmlspecialchars((string)$grupo['grupo'], ENT_QUOTES); ?>"
                                                    data-turno="<?php echo htmlspecialchars((string)$grupo['turno'], ENT_QUOTES); ?>"
                                                    data-estatus="<?php echo htmlspecialchars((string)$grupo['estatus'], ENT_QUOTES); ?>"
                                                >
                                                    Gestionar
                                                </button>
                                            </td>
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

    <div class="modal fade" id="modalEditarPeriodo" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Gestionar periodo escolar</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <form class="row g-2" method="POST">
                        <input type="hidden" name="action" value="actualizar_periodo">
                        <input type="hidden" name="periodo_id" id="editar_periodo_id" value="">
                        <div class="col-12 col-md-4">
                            <label class="form-label">Clave</label>
                            <input class="form-control" type="text" name="clave_periodo" id="editar_clave_periodo" maxlength="20" required>
                        </div>
                        <div class="col-12 col-md-8">
                            <label class="form-label">Nombre</label>
                            <input class="form-control" type="text" name="nombre_periodo" id="editar_nombre_periodo" maxlength="120" required>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Inicio</label>
                            <input class="form-control" type="date" name="fecha_inicio" id="editar_fecha_inicio" required>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Fin</label>
                            <input class="form-control" type="date" name="fecha_fin" id="editar_fecha_fin" required>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Estado</label>
                            <select class="form-select" name="estado_periodo" id="editar_estado_periodo" required>
                                <option value="PLANEADO">PLANEADO</option>
                                <option value="ACTIVO">ACTIVO</option>
                                <option value="CERRADO">CERRADO</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <button class="btn btn-brand w-100" type="submit">Guardar cambios del periodo</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modalEditarCarrera" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Gestionar carrera</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <form class="row g-2" method="POST">
                        <input type="hidden" name="action" value="actualizar_carrera">
                        <input type="hidden" name="carrera_id" id="editar_carrera_id" value="">
                        <div class="col-12 col-md-4">
                            <label class="form-label">Clave</label>
                            <input class="form-control" type="text" name="clave" id="editar_carrera_clave" maxlength="20" required>
                        </div>
                        <div class="col-12 col-md-8">
                            <label class="form-label">Nombre</label>
                            <input class="form-control" type="text" name="nombre" id="editar_carrera_nombre" maxlength="150" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Descripcion</label>
                            <textarea class="form-control" name="descripcion" id="editar_carrera_descripcion" rows="2" maxlength="255"></textarea>
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="carrera_activa" id="editar_carrera_activa" value="1">
                                <label class="form-check-label" for="editar_carrera_activa">Carrera activa</label>
                            </div>
                        </div>
                        <div class="col-12">
                            <button class="btn btn-brand w-100" type="submit">Guardar cambios de carrera</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modalEditarGrupo" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Gestionar grupo y carrera asociada</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <form class="row g-2" method="POST">
                        <input type="hidden" name="action" value="actualizar_grupo">
                        <input type="hidden" name="grupo_id" id="editar_grupo_id" value="">
                        <div class="col-12 col-md-6">
                            <label class="form-label">Periodo</label>
                            <select class="form-select" name="periodo_id" id="editar_grupo_periodo_id" required>
                                <option value="">Selecciona periodo</option>
                                <?php foreach ($periodos as $periodo): ?>
                                    <option value="<?php echo (int)$periodo['id']; ?>">
                                        <?php echo htmlspecialchars((string)$periodo['clave'] . ' - ' . (string)$periodo['nombre']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">Carrera</label>
                            <select class="form-select" name="carrera_id" id="editar_grupo_carrera_id" required>
                                <option value="">Selecciona carrera</option>
                                <?php foreach ($carreras as $carrera): ?>
                                    <option value="<?php echo (int)$carrera['id']; ?>">
                                        <?php echo htmlspecialchars((string)$carrera['clave'] . ' - ' . (string)$carrera['nombre']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Semestre</label>
                            <select class="form-select" name="semestre" id="editar_grupo_semestre" required>
                                <option value="">Sem</option>
                                <?php for ($s = 1; $s <= 6; $s++): ?>
                                    <option value="<?php echo $s; ?>"><?php echo $s; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Grupo</label>
                            <input class="form-control" type="text" name="grupo" id="editar_grupo_clave" maxlength="10" required>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Turno</label>
                            <select class="form-select" name="turno" id="editar_grupo_turno" required>
                                <option value="">Selecciona turno</option>
                                <option value="MATUTINO">MATUTINO</option>
                                <option value="VESPERTINO">VESPERTINO</option>
                                <option value="MIXTO">MIXTO</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Estatus</label>
                            <select class="form-select" name="estatus" id="editar_grupo_estatus" required>
                                <option value="ACTIVO">ACTIVO</option>
                                <option value="CERRADO">CERRADO</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <button class="btn btn-brand w-100" type="submit">Guardar cambios del grupo</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var modalPeriodo = document.getElementById('modalEditarPeriodo');
        if (modalPeriodo) {
            modalPeriodo.addEventListener('show.bs.modal', function (event) {
                var button = event.relatedTarget;
                if (!button) {
                    return;
                }

                document.getElementById('editar_periodo_id').value = button.getAttribute('data-periodo-id') || '';
                document.getElementById('editar_clave_periodo').value = button.getAttribute('data-clave') || '';
                document.getElementById('editar_nombre_periodo').value = button.getAttribute('data-nombre') || '';
                document.getElementById('editar_fecha_inicio').value = button.getAttribute('data-fecha-inicio') || '';
                document.getElementById('editar_fecha_fin').value = button.getAttribute('data-fecha-fin') || '';
                document.getElementById('editar_estado_periodo').value = button.getAttribute('data-estado') || 'PLANEADO';
            });
        }

        var modalCarrera = document.getElementById('modalEditarCarrera');
        if (modalCarrera) {
            modalCarrera.addEventListener('show.bs.modal', function (event) {
                var button = event.relatedTarget;
                if (!button) {
                    return;
                }

                document.getElementById('editar_carrera_id').value = button.getAttribute('data-carrera-id') || '';
                document.getElementById('editar_carrera_clave').value = button.getAttribute('data-clave') || '';
                document.getElementById('editar_carrera_nombre').value = button.getAttribute('data-nombre') || '';
                document.getElementById('editar_carrera_descripcion').value = button.getAttribute('data-descripcion') || '';
                document.getElementById('editar_carrera_activa').checked = (button.getAttribute('data-activa') || '0') === '1';
            });
        }

        var modalGrupo = document.getElementById('modalEditarGrupo');
        if (modalGrupo) {
            modalGrupo.addEventListener('show.bs.modal', function (event) {
                var button = event.relatedTarget;
                if (!button) {
                    return;
                }

                document.getElementById('editar_grupo_id').value = button.getAttribute('data-grupo-id') || '';
                document.getElementById('editar_grupo_periodo_id').value = button.getAttribute('data-periodo-id') || '';
                document.getElementById('editar_grupo_carrera_id').value = button.getAttribute('data-carrera-id') || '';
                document.getElementById('editar_grupo_semestre').value = button.getAttribute('data-semestre') || '';
                document.getElementById('editar_grupo_clave').value = button.getAttribute('data-grupo') || '';
                document.getElementById('editar_grupo_turno').value = button.getAttribute('data-turno') || '';
                document.getElementById('editar_grupo_estatus').value = button.getAttribute('data-estatus') || 'ACTIVO';
            });
        }
    });
    </script>
<?php else: ?>
    <div class="card card-institucional reveal">
        <div class="card-header">Modulo Escolares</div>
        <div class="card-body">
            <p class="text-muted mb-0">
                No se pudieron habilitar operaciones de carreras y grupos porque faltan tablas en la base de datos activa.
            </p>
        </div>
    </div>
<?php endif; ?>
<?php
$contentHtml = (string)ob_get_clean();

render_app_layout([
    'pageTitle' => 'Modulo Escolares',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'escolares',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio'],
        ['label' => 'Escolares'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
