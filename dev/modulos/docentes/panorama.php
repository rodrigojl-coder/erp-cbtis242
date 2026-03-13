<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/DocentePortal.php';
require_once __DIR__ . '/../../app/Core/AppLayout.php';

auth_require_login('/dev');
auth_require_module_access('panorama_grupo', '/dev');

$currentUser = auth_current_user() ?? [
    'name' => 'Usuario',
    'role' => 'ROL',
    'is_superrole' => false,
];

$menu = auth_menu_for_user('/dev', $currentUser);
$homeUrl = auth_home_path_for_user($currentUser);

$selectedCargaId = (int)($_GET['carga_id'] ?? 0);

$docente = docente_fetch_context($link, $currentUser);
$cargas = [];
$selectedCarga = null;
$panorama = [
    'mas_reportes' => [],
    'mas_faltas' => [],
    'bajo_aprovechamiento' => [],
];

if (is_array($docente)) {
    $docenteId = (int)($docente['docente_id'] ?? 0);
    $cargas = docente_fetch_cargas($link, $docenteId);

    $cargaIds = [];
    foreach ($cargas as $cargaRow) {
        $id = (int)($cargaRow['carga_docente_id'] ?? 0);
        if ($id > 0) {
            $cargaIds[$id] = true;
        }
    }

    if ($selectedCargaId <= 0 || !isset($cargaIds[$selectedCargaId])) {
        if ($cargas !== []) {
            $selectedCargaId = (int)($cargas[0]['carga_docente_id'] ?? 0);
        }
    }

    if ($selectedCargaId > 0) {
        $selectedCarga = docente_fetch_carga_detail($link, $selectedCargaId, $docenteId);
        if (is_array($selectedCarga)) {
            $panorama = docente_fetch_panorama($link, $selectedCargaId);
        }
    }
}

$renderPersonLabel = static function (array $row): string {
    $fullName = docente_build_person_name($row);
    if ($fullName === '') {
        return (string)($row['no_control'] ?? 'Alumno sin nombre');
    }

    $noControl = trim((string)($row['no_control'] ?? ''));
    return $noControl === '' ? $fullName : ($noControl . ' - ' . $fullName);
};

ob_start();
?>
<?php if (!is_array($docente)): ?>
    <div class="card card-institucional reveal mb-3">
        <div class="card-header">Panorama del grupo</div>
        <div class="card-body">
            <p class="mb-1">Tu usuario no esta vinculado a un expediente de docente activo.</p>
            <p class="text-muted mb-0">Solicita en Administracion vincular tu usuario a una persona registrada como docente.</p>
        </div>
    </div>
<?php else: ?>
    <?php if ($cargas === []): ?>
        <div class="alert alert-warning reveal" role="alert">
            No tienes cargas docentes activas. Solicita asignacion de grupo/materia para habilitar este panorama.
        </div>
    <?php else: ?>
        <div class="card card-institucional reveal mb-3">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>Panorama actual del grupo</span>
                <a class="btn btn-outline-brand btn-sm" href="/dev/modulos/docentes/index.php">Volver a pase de lista</a>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3">Selecciona una carga para consultar reportes, faltas y bajo aprovechamiento.</p>

                <form class="row g-2 align-items-end" method="GET">
                    <div class="col-12 col-lg-9">
                        <label class="form-label">Grupo y materia asignada</label>
                        <select class="form-select" name="carga_id" required>
                            <?php foreach ($cargas as $cargaOption): ?>
                                <?php
                                $cargaOptionId = (int)($cargaOption['carga_docente_id'] ?? 0);
                                $cargaLabel = trim(
                                    (string)($cargaOption['semestre'] ?? '')
                                    . (string)($cargaOption['grupo'] ?? '')
                                    . ' | '
                                    . (string)($cargaOption['materia_nombre'] ?? '')
                                    . ' | '
                                    . (string)($cargaOption['periodo_clave'] ?? '')
                                );
                                ?>
                                <option value="<?php echo $cargaOptionId; ?>" <?php echo ($cargaOptionId === $selectedCargaId) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cargaLabel); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-lg-3 d-grid">
                        <button class="btn btn-brand" type="submit">Cargar panorama</button>
                    </div>
                </form>
            </div>
        </div>

        <?php if (is_array($selectedCarga)): ?>
            <?php
            $cargaResumen = trim(
                (string)($selectedCarga['semestre'] ?? '')
                . (string)($selectedCarga['grupo'] ?? '')
                . ' | '
                . (string)($selectedCarga['materia_nombre'] ?? '')
                . ' | '
                . (string)($selectedCarga['periodo_clave'] ?? '')
            );
            ?>

            <div class="card card-institucional reveal mb-3">
                <div class="card-body">
                    <p class="mb-0"><strong>Carga actual:</strong> <?php echo htmlspecialchars($cargaResumen); ?></p>
                </div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-12 col-xl-4 reveal">
                    <div class="card card-institucional h-100">
                        <div class="card-header">Mas reportes</div>
                        <div class="card-body">
                            <ul class="list-group list-group-flush">
                                <?php if (($panorama['mas_reportes'] ?? []) === []): ?>
                                    <li class="list-group-item text-muted small">Sin reportes registrados</li>
                                <?php else: ?>
                                    <?php foreach ($panorama['mas_reportes'] as $row): ?>
                                        <li class="list-group-item d-flex justify-content-between align-items-center">
                                            <span class="small"><?php echo htmlspecialchars($renderPersonLabel($row)); ?></span>
                                            <span class="status-pill danger"><?php echo (int)($row['total_reportes'] ?? 0); ?></span>
                                        </li>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </ul>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-xl-4 reveal">
                    <div class="card card-institucional h-100">
                        <div class="card-header">Mas faltas</div>
                        <div class="card-body">
                            <ul class="list-group list-group-flush">
                                <?php if (($panorama['mas_faltas'] ?? []) === []): ?>
                                    <li class="list-group-item text-muted small">Sin faltas registradas</li>
                                <?php else: ?>
                                    <?php foreach ($panorama['mas_faltas'] as $row): ?>
                                        <li class="list-group-item d-flex justify-content-between align-items-center">
                                            <span class="small"><?php echo htmlspecialchars($renderPersonLabel($row)); ?></span>
                                            <span class="status-pill warning"><?php echo (int)($row['total_faltas'] ?? 0); ?></span>
                                        </li>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </ul>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-xl-4 reveal">
                    <div class="card card-institucional h-100">
                        <div class="card-header">Bajo aprovechamiento</div>
                        <div class="card-body">
                            <ul class="list-group list-group-flush">
                                <?php if (($panorama['bajo_aprovechamiento'] ?? []) === []): ?>
                                    <li class="list-group-item text-muted small">Sin datos de calificacion</li>
                                <?php else: ?>
                                    <?php foreach ($panorama['bajo_aprovechamiento'] as $row): ?>
                                        <?php
                                        $promedio = $row['promedio_materia'];
                                        $promedioLabel = ($promedio === null) ? 'Sin calif.' : number_format((float)$promedio, 2);
                                        $pillClass = ($promedio === null || (float)$promedio < 7.0) ? 'danger' : 'success';
                                        ?>
                                        <li class="list-group-item d-flex justify-content-between align-items-center">
                                            <span class="small"><?php echo htmlspecialchars($renderPersonLabel($row)); ?></span>
                                            <span class="status-pill <?php echo $pillClass; ?>"><?php echo htmlspecialchars($promedioLabel); ?></span>
                                        </li>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
<?php endif; ?>
<?php
$contentHtml = (string)ob_get_clean();

render_app_layout([
    'pageTitle' => 'Panorama del grupo',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'panorama_grupo',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio', 'url' => '/dev/index.php'],
        ['label' => 'Panel docente', 'url' => '/dev/modulos/docentes/index.php'],
        ['label' => 'Panorama del grupo'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
