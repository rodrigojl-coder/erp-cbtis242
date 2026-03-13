<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/AppLayout.php';

auth_require_login('/dev');
auth_require_module_access('aspirantes', '/dev');

$currentUser = auth_current_user() ?? [
    'name' => 'Usuario',
    'role' => 'ROL',
    'is_superrole' => false,
];

$menu = auth_menu_for_user('/dev', $currentUser);
$homeUrl = auth_home_path_for_user($currentUser);

ob_start();
?>
<div class="card card-institucional reveal">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Registro de aspirantes</span>
        <a class="btn btn-brand btn-sm" href="<?php echo '/dev' . $homeUrl; ?>">
            <i class="bi bi-house-door-fill me-1"></i> Volver al panel
        </a>
    </div>
    <div class="card-body">
        <form class="row g-3" action="/dev/php/aspirantes/guardar_aspirante.php" method="POST">
            <div class="col-12 col-md-6">
                <label class="form-label">Nombre completo</label>
                <input class="form-control" type="text" name="nombre" required>
            </div>
            <div class="col-12 col-md-3">
                <label class="form-label">CURP</label>
                <input class="form-control" type="text" name="curp" maxlength="18" required>
            </div>
            <div class="col-12 col-md-3">
                <label class="form-label">Fecha nacimiento</label>
                <input class="form-control" type="date" name="fecha_nacimiento" required>
            </div>

            <div class="col-12 col-md-4">
                <label class="form-label">Sexo</label>
                <select class="form-select" name="sexo" required>
                    <option value="">Selecciona</option>
                    <option value="Masculino">Masculino</option>
                    <option value="Femenino">Femenino</option>
                </select>
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label">Telefono</label>
                <input class="form-control" type="text" name="telefono">
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label">Correo</label>
                <input class="form-control" type="email" name="correo">
            </div>

            <div class="col-12 col-md-4">
                <label class="form-label">Opcion 1</label>
                <input class="form-control" type="text" name="opcion1" required>
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label">Opcion 2</label>
                <input class="form-control" type="text" name="opcion2">
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label">Opcion 3</label>
                <input class="form-control" type="text" name="opcion3">
            </div>

            <div class="col-12 d-flex gap-2">
                <button class="btn btn-brand" type="submit">
                    <i class="bi bi-check-circle-fill me-1"></i> Guardar aspirante
                </button>
                <button class="btn btn-outline-brand" type="reset">Limpiar</button>
            </div>
        </form>
    </div>
</div>
<?php
$contentHtml = (string)ob_get_clean();

render_app_layout([
    'pageTitle' => 'Modulo Aspirantes',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'aspirantes',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio'],
        ['label' => 'Aspirantes'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
