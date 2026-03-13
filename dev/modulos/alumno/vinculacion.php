<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/AlumnoPortal.php';
require_once __DIR__ . '/../../app/Core/AppLayout.php';

auth_require_login('/dev');
auth_require_module_access('mi_vinculacion', '/dev');

$currentUser = auth_current_user() ?? [
    'name' => 'Alumno',
    'role' => 'ALUMNO',
    'is_superrole' => false,
];

$menu = auth_menu_for_user('/dev', $currentUser);
$homeUrl = auth_home_path_for_user($currentUser);
$alumno = alumno_fetch_context($link, $currentUser);
$okMessage = isset($_GET['ok']) ? trim((string)$_GET['ok']) : null;
$errMessage = isset($_GET['err']) ? trim((string)$_GET['err']) : null;
$semestreActual = (int)($alumno['semestre'] ?? 0);
$semestrePermitido = is_array($alumno) && alumno_semestre_vinculacion_permitido($alumno);

$requiredTables = [
    'vinc_expedientes',
    'vinc_control_documental',
    'vinc_catalogo_documentos',
];

$missingTables = [];
foreach ($requiredTables as $tableName) {
    $escaped = $link->real_escape_string($tableName);
    $exists = $link->query("SHOW TABLES LIKE '{$escaped}'");
    if (!$exists || (int)$exists->num_rows === 0) {
        $missingTables[] = $tableName;
    }
}

$ready = ($missingTables === []);
$stats = [
    'expedientes' => 0,
    'documentos_pendientes' => 0,
    'documentos_entregados' => 0,
];
$expedientes = [];

if ($ready && $semestrePermitido && is_array($alumno) && isset($alumno['alumno_id'])) {
    $alumnoId = (int)$alumno['alumno_id'];

    $stmtStats = $link->prepare(
        'SELECT
            COUNT(DISTINCT ve.id) AS expedientes,
            SUM(CASE WHEN vcd.estatus = "PENDIENTE" THEN 1 ELSE 0 END) AS documentos_pendientes,
            SUM(CASE WHEN vcd.estatus IN ("ENTREGADO", "VALIDADO") THEN 1 ELSE 0 END) AS documentos_entregados
         FROM vinc_expedientes ve
         LEFT JOIN vinc_control_documental vcd ON vcd.expediente_id = ve.id
         WHERE ve.alumno_id = ?'
    );

    if ($stmtStats) {
        $stmtStats->bind_param('i', $alumnoId);
        $stmtStats->execute();
        $resultStats = $stmtStats->get_result();
        if ($resultStats) {
            $rowStats = $resultStats->fetch_assoc();
            $stats['expedientes'] = (int)($rowStats['expedientes'] ?? 0);
            $stats['documentos_pendientes'] = (int)($rowStats['documentos_pendientes'] ?? 0);
            $stats['documentos_entregados'] = (int)($rowStats['documentos_entregados'] ?? 0);
        }
        $stmtStats->close();
    }

    $stmt = $link->prepare(
        'SELECT
            ve.id,
            ve.tipo_tramite,
            ve.estatus,
            ve.created_at,
            pe.clave AS periodo_clave,
            vd.nombre AS dependencia_nombre,
            CONCAT_WS(" ", ved.profesion_siglas, ved.nombre) AS encargado_nombre
         FROM vinc_expedientes ve
         INNER JOIN periodos_escolares pe ON pe.id = ve.periodo_id
         INNER JOIN vinc_dependencias vd ON vd.id = ve.dependencia_id
         LEFT JOIN vinc_encargados_dependencia ved ON ved.id = ve.encargado_id
         WHERE ve.alumno_id = ?
         ORDER BY ve.created_at DESC
         LIMIT 20'
    );

    if ($stmt) {
        $stmt->bind_param('i', $alumnoId);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                if (is_array($row)) {
                    $expedientes[] = $row;
                }
            }
        }
        $stmt->close();
    }
}

$statusClass = static function (string $status): string {
    return match ($status) {
        'CERRADO', 'VALIDADO' => 'success',
        'EN_REVISION' => 'warning',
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

<?php if (!$ready): ?>
    <div class="alert alert-warning reveal" role="alert">
        Tu panel de vinculacion estara disponible cuando se aplique la migracion Fase 1.
    </div>
<?php endif; ?>

<?php if ($ready && !$semestrePermitido): ?>
    <div class="alert alert-warning reveal" role="alert">
        El acceso a Servicio Social y Practicas Profesionales se habilita unicamente para 5 y 6 semestre.
        Semestre actual detectado: <strong><?php echo $semestreActual > 0 ? $semestreActual : 'No disponible'; ?></strong>.
    </div>
<?php endif; ?>

<div class="card card-institucional reveal mb-3">
    <div class="card-body d-flex flex-wrap justify-content-between gap-2">
        <div>
            <h5 class="mb-1">Mi Vinculacion</h5>
            <p class="mb-0 text-muted">Seguimiento de Servicio Social y Practicas Profesionales.</p>
        </div>
        <div class="text-muted small">
            <div>Alumno: <strong><?php echo htmlspecialchars((string)($alumno['no_control'] ?? '')); ?></strong></div>
            <div>CURP: <strong><?php echo htmlspecialchars((string)($alumno['curp'] ?? '')); ?></strong></div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-12 col-md-4 reveal">
        <div class="metric-card">
            <p class="metric-label">Expedientes</p>
            <p class="metric-value"><?php echo $stats['expedientes']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-4 reveal">
        <div class="metric-card">
            <p class="metric-label">Documentos pendientes</p>
            <p class="metric-value"><?php echo $stats['documentos_pendientes']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-4 reveal">
        <div class="metric-card">
            <p class="metric-label">Documentos entregados/validados</p>
            <p class="metric-value"><?php echo $stats['documentos_entregados']; ?></p>
        </div>
    </div>
</div>

<div class="card card-institucional reveal mb-3">
    <div class="card-header">Accesos rapidos</div>
    <div class="card-body d-flex flex-wrap gap-2">
        <?php if ($semestrePermitido): ?>
            <a class="btn btn-brand" href="/dev/modulos/alumno/servicio_social.php">Mi servicio social</a>
            <a class="btn btn-outline-brand" href="/dev/modulos/alumno/practicas.php">Mis practicas profesionales</a>
        <?php else: ?>
            <button class="btn btn-brand" type="button" disabled>Mi servicio social (bloqueado)</button>
            <button class="btn btn-outline-brand" type="button" disabled>Mis practicas profesionales (bloqueado)</button>
        <?php endif; ?>
    </div>
</div>

<div class="card card-institucional reveal">
    <div class="card-header">Mis expedientes recientes</div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-institucional mb-0">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Tramite</th>
                        <th>Periodo</th>
                        <th>Dependencia</th>
                        <th>Encargado</th>
                        <th>Estatus</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$ready): ?>
                        <tr><td colspan="6" class="text-center text-muted py-3">Pendiente de migracion</td></tr>
                    <?php elseif ($expedientes === []): ?>
                        <tr><td colspan="6" class="text-center text-muted py-3">Aun no tienes expedientes registrados</td></tr>
                    <?php else: ?>
                        <?php foreach ($expedientes as $row): ?>
                            <?php $estatus = strtoupper((string)($row['estatus'] ?? 'CAPTURADO')); ?>
                            <tr>
                                <td><?php echo (int)($row['id'] ?? 0); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['tipo_tramite'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['periodo_clave'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['dependencia_nombre'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['encargado_nombre'] ?? 'No asignado')); ?></td>
                                <td>
                                    <span class="status-pill <?php echo htmlspecialchars($statusClass($estatus)); ?>">
                                        <?php echo htmlspecialchars($estatus); ?>
                                    </span>
                                </td>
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
    'pageTitle' => 'Mi Vinculacion',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'mi_vinculacion',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio'],
        ['label' => 'Mi vinculacion'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
