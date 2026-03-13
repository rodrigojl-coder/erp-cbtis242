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
    'vinc_catalogo_documentos',
    'vinc_documentos_reglas',
    'periodos_escolares',
    'membretadas',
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
$docs = [];
$rules = [];

if ($ready) {
    $sqlDocs = 'SELECT
                    cd.id,
                    cd.codigo,
                    cd.nombre,
                    cd.tipo_tramite,
                    cd.papel_id_legacy,
                    cd.requiere_periodo,
                    cd.orden_visual,
                    cd.activo,
                    COUNT(dr.id) AS total_reglas
                FROM vinc_catalogo_documentos cd
                LEFT JOIN vinc_documentos_reglas dr ON dr.documento_id = cd.id
                GROUP BY
                    cd.id,
                    cd.codigo,
                    cd.nombre,
                    cd.tipo_tramite,
                    cd.papel_id_legacy,
                    cd.requiere_periodo,
                    cd.orden_visual,
                    cd.activo
                ORDER BY cd.tipo_tramite ASC, cd.orden_visual ASC';

    $resultDocs = $link->query($sqlDocs);
    if ($resultDocs) {
        while ($row = $resultDocs->fetch_assoc()) {
            if (is_array($row)) {
                $docs[] = $row;
            }
        }
    }

    $sqlRules = 'SELECT
                    dr.id,
                    cd.codigo,
                    cd.nombre,
                    pe.clave AS periodo_clave,
                    pe.nombre AS periodo_nombre,
                    dr.fecha_documento,
                    dr.periodo_inicio,
                    dr.periodo_fin,
                    m.nombre AS membrete_nombre,
                    dr.activa
                 FROM vinc_documentos_reglas dr
                 INNER JOIN vinc_catalogo_documentos cd ON cd.id = dr.documento_id
                 INNER JOIN periodos_escolares pe ON pe.id = dr.periodo_id
                 LEFT JOIN membretadas m ON m.id = dr.membrete_id
                 ORDER BY pe.fecha_inicio DESC, cd.tipo_tramite ASC, cd.orden_visual ASC
                 LIMIT 300';

    $resultRules = $link->query($sqlRules);
    if ($resultRules) {
        while ($row = $resultRules->fetch_assoc()) {
            if (is_array($row)) {
                $rules[] = $row;
            }
        }
    }
}

ob_start();
?>
<?php if (!$ready): ?>
    <div class="alert alert-warning reveal" role="alert">
        Faltan tablas para administrar documentos de vinculacion: <?php echo htmlspecialchars(implode(', ', $missingTables)); ?>
    </div>
<?php endif; ?>

<div class="card card-institucional reveal mb-3">
    <div class="card-body">
        <h5 class="mb-1">Documentos, fechas y membretes</h5>
        <p class="mb-0 text-muted">
            Catalogo de formatos SS/PP con reglas por periodo escolar y membrete activo.
        </p>
    </div>
</div>

<div class="card card-institucional reveal mb-3">
    <div class="card-header">Catalogo de documentos</div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-institucional mb-0">
                <thead>
                    <tr>
                        <th>Codigo</th>
                        <th>Documento</th>
                        <th>Tramite</th>
                        <th>Papel legacy</th>
                        <th>Req. periodo</th>
                        <th>Reglas</th>
                        <th>Estatus</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$ready): ?>
                        <tr><td colspan="7" class="text-center text-muted py-3">Pendiente de migracion</td></tr>
                    <?php elseif ($docs === []): ?>
                        <tr><td colspan="7" class="text-center text-muted py-3">No hay documentos registrados</td></tr>
                    <?php else: ?>
                        <?php foreach ($docs as $row): ?>
                            <tr>
                                <td><?php echo htmlspecialchars((string)($row['codigo'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['nombre'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['tipo_tramite'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['papel_id_legacy'] ?? '')); ?></td>
                                <td><?php echo ((int)($row['requiere_periodo'] ?? 0) === 1) ? 'SI' : 'NO'; ?></td>
                                <td><?php echo (int)($row['total_reglas'] ?? 0); ?></td>
                                <td>
                                    <?php if ((int)($row['activo'] ?? 0) === 1): ?>
                                        <span class="status-pill success">ACTIVO</span>
                                    <?php else: ?>
                                        <span class="status-pill danger">INACTIVO</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card card-institucional reveal">
    <div class="card-header">Reglas por periodo</div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-institucional mb-0">
                <thead>
                    <tr>
                        <th>Documento</th>
                        <th>Periodo</th>
                        <th>Fecha doc</th>
                        <th>Inicio reporte</th>
                        <th>Fin reporte</th>
                        <th>Membrete</th>
                        <th>Estatus</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$ready): ?>
                        <tr><td colspan="7" class="text-center text-muted py-3">Pendiente de migracion</td></tr>
                    <?php elseif ($rules === []): ?>
                        <tr><td colspan="7" class="text-center text-muted py-3">No hay reglas configuradas</td></tr>
                    <?php else: ?>
                        <?php foreach ($rules as $row): ?>
                            <tr>
                                <td>
                                    <div><?php echo htmlspecialchars((string)($row['codigo'] ?? '')); ?></div>
                                    <div class="text-muted small"><?php echo htmlspecialchars((string)($row['nombre'] ?? '')); ?></div>
                                </td>
                                <td>
                                    <div><?php echo htmlspecialchars((string)($row['periodo_clave'] ?? '')); ?></div>
                                    <div class="text-muted small"><?php echo htmlspecialchars((string)($row['periodo_nombre'] ?? '')); ?></div>
                                </td>
                                <td><?php echo htmlspecialchars((string)($row['fecha_documento'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['periodo_inicio'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['periodo_fin'] ?? '')); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['membrete_nombre'] ?? 'Sin membrete')); ?></td>
                                <td>
                                    <?php if ((int)($row['activa'] ?? 0) === 1): ?>
                                        <span class="status-pill success">ACTIVA</span>
                                    <?php else: ?>
                                        <span class="status-pill danger">INACTIVA</span>
                                    <?php endif; ?>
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
    'pageTitle' => 'Documentos Vinculacion',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'vinculacion',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio'],
        ['label' => 'Vinculacion'],
        ['label' => 'Documentos'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
