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
    'vinc_control_documental',
    'vinc_expedientes',
    'vinc_catalogo_documentos',
    'alumnos',
    'personas',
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
                vcd.id,
                vcd.estatus,
                vcd.fecha_entrega,
                vcd.horas_reportadas,
                vcd.observaciones,
                vcd.updated_at,
                ve.tipo_tramite,
                a.no_control,
                p.curp,
                p.nombre,
                p.apellido_paterno,
                p.apellido_materno,
                d.codigo AS documento_codigo,
                d.nombre AS documento_nombre
            FROM vinc_control_documental vcd
            INNER JOIN vinc_expedientes ve ON ve.id = vcd.expediente_id
            INNER JOIN alumnos a ON a.id = ve.alumno_id
            INNER JOIN personas p ON p.id = a.persona_id
            INNER JOIN vinc_catalogo_documentos d ON d.id = vcd.documento_id
            ORDER BY vcd.updated_at DESC
            LIMIT 350';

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
        'VALIDADO', 'ENTREGADO' => 'success',
        'PENDIENTE' => 'warning',
        default => 'danger',
    };
};

ob_start();
?>
<?php if (!$ready): ?>
    <div class="alert alert-warning reveal" role="alert">
        Faltan tablas para control documental: <?php echo htmlspecialchars(implode(', ', $missingTables)); ?>
    </div>
<?php endif; ?>

<div class="card card-institucional reveal mb-3">
    <div class="card-body">
        <h5 class="mb-1">Control documental</h5>
        <p class="mb-0 text-muted">
            Estado de entregas por expediente y documento en SS/PP.
        </p>
    </div>
</div>

<div class="card card-institucional reveal">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Movimientos recientes</span>
        <small class="text-muted">Fase 1: seguimiento base</small>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-institucional mb-0">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Alumno</th>
                        <th>Tramite</th>
                        <th>Documento</th>
                        <th>Entrega</th>
                        <th>Horas</th>
                        <th>Estatus</th>
                        <th>Observaciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$ready): ?>
                        <tr><td colspan="8" class="text-center text-muted py-3">Pendiente de migracion</td></tr>
                    <?php elseif ($rows === []): ?>
                        <tr><td colspan="8" class="text-center text-muted py-3">Sin movimientos documentales</td></tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <?php $estatus = strtoupper((string)($row['estatus'] ?? 'PENDIENTE')); ?>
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
                                <td>
                                    <div><?php echo htmlspecialchars((string)($row['documento_codigo'] ?? '')); ?></div>
                                    <div class="text-muted small"><?php echo htmlspecialchars((string)($row['documento_nombre'] ?? '')); ?></div>
                                </td>
                                <td><?php echo htmlspecialchars((string)($row['fecha_entrega'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['horas_reportadas'] ?? '')); ?></td>
                                <td>
                                    <span class="status-pill <?php echo htmlspecialchars($statusClass($estatus)); ?>">
                                        <?php echo htmlspecialchars($estatus); ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars((string)($row['observaciones'] ?? '')); ?></td>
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
    'pageTitle' => 'Control Documental',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'vinculacion',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio'],
        ['label' => 'Vinculacion'],
        ['label' => 'Control documental'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
