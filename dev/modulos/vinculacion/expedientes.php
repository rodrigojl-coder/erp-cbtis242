<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/AppLayout.php';

auth_require_login('/dev');
auth_require_module_access('vinculacion', '/dev');

$currentUser = auth_current_user() ?? [
    'name' => 'Usuario',
    'role' => 'VINCULACION',
    'is_superrole' => false,
];

$menu = auth_menu_for_user('/dev', $currentUser);
$homeUrl = auth_home_path_for_user($currentUser);

$requiredTables = [
    'vinc_expedientes',
    'alumnos',
    'personas',
    'periodos_escolares',
    'vinc_dependencias',
    'vinc_encargados_dependencia',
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
$rows = [];

if ($ready) {
    $sql = 'SELECT
                ve.id,
                ve.tipo_tramite,
                ve.estatus,
                ve.numero_lista,
                ve.creditos_aprobados,
                ve.modalidad,
                ve.area,
                ve.created_at,
                a.no_control,
                p.curp,
                p.nombre,
                p.apellido_paterno,
                p.apellido_materno,
                pe.clave AS periodo_clave,
                vd.nombre AS dependencia_nombre,
                CONCAT_WS(" ", ved.profesion_siglas, ved.nombre) AS encargado_nombre
            FROM vinc_expedientes ve
            INNER JOIN alumnos a ON a.id = ve.alumno_id
            INNER JOIN personas p ON p.id = a.persona_id
            INNER JOIN periodos_escolares pe ON pe.id = ve.periodo_id
            INNER JOIN vinc_dependencias vd ON vd.id = ve.dependencia_id
            LEFT JOIN vinc_encargados_dependencia ved ON ved.id = ve.encargado_id
            ORDER BY ve.created_at DESC
            LIMIT 300';

    $result = $link->query($sql);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }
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
<?php if (!$ready): ?>
    <div class="alert alert-warning reveal" role="alert">
        Faltan tablas para operar expedientes: <?php echo htmlspecialchars(implode(', ', $missingTables)); ?>
    </div>
<?php endif; ?>

<div class="card card-institucional reveal mb-3">
    <div class="card-body">
        <h5 class="mb-1">Expedientes SS/PP</h5>
        <p class="mb-0 text-muted">
            Vista consolidada por alumno para seguimiento operativo de vinculacion.
        </p>
    </div>
</div>

<div class="card card-institucional reveal">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Ultimos expedientes</span>
        <small class="text-muted">Fase 1: lectura y trazabilidad</small>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-institucional mb-0">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Alumno</th>
                        <th>Tramite</th>
                        <th>Periodo</th>
                        <th>Dependencia</th>
                        <th>Encargado</th>
                        <th>Datos base</th>
                        <th>Estatus</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$ready): ?>
                        <tr><td colspan="8" class="text-center text-muted py-3">Pendiente de migracion</td></tr>
                    <?php elseif ($rows === []): ?>
                        <tr><td colspan="8" class="text-center text-muted py-3">No hay expedientes capturados</td></tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <?php $estatus = strtoupper((string)($row['estatus'] ?? 'CAPTURADO')); ?>
                            <tr>
                                <td><?php echo (int)($row['id'] ?? 0); ?></td>
                                <td>
                                    <div><?php echo htmlspecialchars((string)($row['no_control'] ?? '')); ?></div>
                                    <div class="text-muted small"><?php echo htmlspecialchars((string)($row['curp'] ?? '')); ?></div>
                                    <div class="text-muted small">
                                        <?php echo htmlspecialchars(trim((string)($row['nombre'] ?? '') . ' ' . (string)($row['apellido_paterno'] ?? '') . ' ' . (string)($row['apellido_materno'] ?? ''))); ?>
                                    </div>
                                </td>
                                <td><?php echo htmlspecialchars((string)($row['tipo_tramite'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['periodo_clave'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['dependencia_nombre'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['encargado_nombre'] ?? 'No asignado')); ?></td>
                                <td>
                                    <div>Lista: <?php echo htmlspecialchars((string)($row['numero_lista'] ?? '')); ?></div>
                                    <div>Creditos: <?php echo htmlspecialchars((string)($row['creditos_aprobados'] ?? '')); ?></div>
                                    <div>Modalidad: <?php echo htmlspecialchars((string)($row['modalidad'] ?? '')); ?></div>
                                    <div>Area: <?php echo htmlspecialchars((string)($row['area'] ?? '')); ?></div>
                                </td>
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
    'pageTitle' => 'Expedientes Vinculacion',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'vinculacion',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio'],
        ['label' => 'Vinculacion'],
        ['label' => 'Expedientes'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
