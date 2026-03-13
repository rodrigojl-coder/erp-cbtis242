<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/AlumnoPortal.php';
require_once __DIR__ . '/../../app/Core/AppLayout.php';

auth_require_login('/dev');
auth_require_module_access('mi_perfil', '/dev');

$currentUser = auth_current_user() ?? [
    'name' => 'Alumno',
    'role' => 'ALUMNO',
    'is_superrole' => false,
];

$menu = auth_menu_for_user('/dev', $currentUser);
$homeUrl = auth_home_path_for_user($currentUser);
$alumno = alumno_fetch_context($link, $currentUser);
$tutor = null;

if (is_array($alumno) && isset($alumno['alumno_id'])) {
    $tutor = alumno_fetch_tutor_contact($link, (int)$alumno['alumno_id']);
}

$form = [
    'alumno_correo' => (string)($alumno['correo'] ?? ''),
    'alumno_telefono' => (string)($alumno['telefono'] ?? ''),
    'alumno_telefono_secundario' => (string)($alumno['telefono_secundario'] ?? ''),

    'alumno_domicilio_codigo_postal' => (string)($alumno['domicilio_codigo_postal'] ?? ''),
    'alumno_domicilio_estado' => (string)($alumno['domicilio_estado'] ?? ''),
    'alumno_domicilio_municipio' => (string)($alumno['domicilio_municipio'] ?? ''),
    'alumno_domicilio_localidad' => (string)($alumno['domicilio_localidad'] ?? ''),
    'alumno_domicilio_colonia' => (string)($alumno['domicilio_colonia'] ?? ''),
    'alumno_domicilio_calle' => (string)($alumno['domicilio_calle'] ?? ''),
    'alumno_domicilio_numero_exterior' => (string)($alumno['domicilio_numero_exterior'] ?? ''),
    'alumno_domicilio_numero_interior' => (string)($alumno['domicilio_numero_interior'] ?? ''),
    'alumno_domicilio_referencias' => (string)($alumno['domicilio_referencias'] ?? ''),
    'alumno_domicilio_libre' => (string)($alumno['domicilio_libre'] ?? ''),

    'tutor_nombre' => (string)($tutor['tutor_nombre'] ?? ''),
    'tutor_apellido_paterno' => (string)($tutor['tutor_apellido_paterno'] ?? ''),
    'tutor_apellido_materno' => (string)($tutor['tutor_apellido_materno'] ?? ''),
    'tutor_correo' => (string)($tutor['tutor_correo'] ?? ''),
    'tutor_telefono' => (string)($tutor['tutor_telefono'] ?? ''),
    'tutor_telefono_secundario' => (string)($tutor['tutor_telefono_secundario'] ?? ''),
    'tutor_parentesco' => (string)($tutor['parentesco'] ?? 'TUTOR_LEGAL'),
    'tutor_autorizado_recoger' => (string)((int)($tutor['autorizado_recoger'] ?? 0)),
    'tutor_vive_con_alumno' => (string)((int)($tutor['vive_con_alumno'] ?? 0)),
    'tutor_comentario' => (string)($tutor['comentario'] ?? ''),

    'tutor_domicilio_codigo_postal' => (string)($tutor['tutor_domicilio_codigo_postal'] ?? ''),
    'tutor_domicilio_estado' => (string)($tutor['tutor_domicilio_estado'] ?? ''),
    'tutor_domicilio_municipio' => (string)($tutor['tutor_domicilio_municipio'] ?? ''),
    'tutor_domicilio_localidad' => (string)($tutor['tutor_domicilio_localidad'] ?? ''),
    'tutor_domicilio_colonia' => (string)($tutor['tutor_domicilio_colonia'] ?? ''),
    'tutor_domicilio_calle' => (string)($tutor['tutor_domicilio_calle'] ?? ''),
    'tutor_domicilio_numero_exterior' => (string)($tutor['tutor_domicilio_numero_exterior'] ?? ''),
    'tutor_domicilio_numero_interior' => (string)($tutor['tutor_domicilio_numero_interior'] ?? ''),
    'tutor_domicilio_referencias' => (string)($tutor['tutor_domicilio_referencias'] ?? ''),
    'tutor_domicilio_libre' => (string)($tutor['tutor_domicilio_libre'] ?? ''),
];

$flashMessage = null;
$flashType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['accion'] ?? '') === 'guardar_perfil') {
    foreach ($form as $key => $value) {
        if (in_array($key, ['tutor_autorizado_recoger', 'tutor_vive_con_alumno'], true)) {
            continue;
        }

        $form[$key] = trim((string)($_POST[$key] ?? ''));
    }

    $form['tutor_autorizado_recoger'] = isset($_POST['tutor_autorizado_recoger']) ? '1' : '0';
    $form['tutor_vive_con_alumno'] = isset($_POST['tutor_vive_con_alumno']) ? '1' : '0';

    if (!is_array($alumno) || !isset($alumno['alumno_id'])) {
        $flashMessage = 'No se encontro expediente de alumno para actualizar tu perfil.';
        $flashType = 'danger';
    } else {
        $result = alumno_save_profile($link, $alumno, [
            'alumno_correo' => $form['alumno_correo'],
            'alumno_telefono' => $form['alumno_telefono'],
            'alumno_telefono_secundario' => $form['alumno_telefono_secundario'],
            'alumno_domicilio' => [
                'codigo_postal' => $form['alumno_domicilio_codigo_postal'],
                'estado' => $form['alumno_domicilio_estado'],
                'municipio' => $form['alumno_domicilio_municipio'],
                'localidad' => $form['alumno_domicilio_localidad'],
                'colonia' => $form['alumno_domicilio_colonia'],
                'calle' => $form['alumno_domicilio_calle'],
                'numero_exterior' => $form['alumno_domicilio_numero_exterior'],
                'numero_interior' => $form['alumno_domicilio_numero_interior'],
                'referencias' => $form['alumno_domicilio_referencias'],
                'domicilio_libre' => $form['alumno_domicilio_libre'],
            ],
            'tutor' => [
                'nombre' => $form['tutor_nombre'],
                'apellido_paterno' => $form['tutor_apellido_paterno'],
                'apellido_materno' => $form['tutor_apellido_materno'],
                'correo' => $form['tutor_correo'],
                'telefono' => $form['tutor_telefono'],
                'telefono_secundario' => $form['tutor_telefono_secundario'],
                'parentesco' => $form['tutor_parentesco'],
                'autorizado_recoger' => $form['tutor_autorizado_recoger'],
                'vive_con_alumno' => $form['tutor_vive_con_alumno'],
                'comentario' => $form['tutor_comentario'],
                'domicilio' => [
                    'codigo_postal' => $form['tutor_domicilio_codigo_postal'],
                    'estado' => $form['tutor_domicilio_estado'],
                    'municipio' => $form['tutor_domicilio_municipio'],
                    'localidad' => $form['tutor_domicilio_localidad'],
                    'colonia' => $form['tutor_domicilio_colonia'],
                    'calle' => $form['tutor_domicilio_calle'],
                    'numero_exterior' => $form['tutor_domicilio_numero_exterior'],
                    'numero_interior' => $form['tutor_domicilio_numero_interior'],
                    'referencias' => $form['tutor_domicilio_referencias'],
                    'domicilio_libre' => $form['tutor_domicilio_libre'],
                ],
            ],
        ]);

        $ok = !empty($result['ok']);
        $flashType = $ok ? 'success' : 'danger';
        $flashMessage = (string)($result['message'] ?? 'No se pudieron actualizar los datos.');

        if ($ok) {
            $alumno = alumno_fetch_context($link, $currentUser);
            if (is_array($alumno) && isset($alumno['alumno_id'])) {
                $tutor = alumno_fetch_tutor_contact($link, (int)$alumno['alumno_id']);
            } else {
                $tutor = null;
            }

            $form['alumno_correo'] = (string)($alumno['correo'] ?? '');
            $form['alumno_telefono'] = (string)($alumno['telefono'] ?? '');
            $form['alumno_telefono_secundario'] = (string)($alumno['telefono_secundario'] ?? '');

            $form['alumno_domicilio_codigo_postal'] = (string)($alumno['domicilio_codigo_postal'] ?? '');
            $form['alumno_domicilio_estado'] = (string)($alumno['domicilio_estado'] ?? '');
            $form['alumno_domicilio_municipio'] = (string)($alumno['domicilio_municipio'] ?? '');
            $form['alumno_domicilio_localidad'] = (string)($alumno['domicilio_localidad'] ?? '');
            $form['alumno_domicilio_colonia'] = (string)($alumno['domicilio_colonia'] ?? '');
            $form['alumno_domicilio_calle'] = (string)($alumno['domicilio_calle'] ?? '');
            $form['alumno_domicilio_numero_exterior'] = (string)($alumno['domicilio_numero_exterior'] ?? '');
            $form['alumno_domicilio_numero_interior'] = (string)($alumno['domicilio_numero_interior'] ?? '');
            $form['alumno_domicilio_referencias'] = (string)($alumno['domicilio_referencias'] ?? '');
            $form['alumno_domicilio_libre'] = (string)($alumno['domicilio_libre'] ?? '');

            $form['tutor_nombre'] = (string)($tutor['tutor_nombre'] ?? '');
            $form['tutor_apellido_paterno'] = (string)($tutor['tutor_apellido_paterno'] ?? '');
            $form['tutor_apellido_materno'] = (string)($tutor['tutor_apellido_materno'] ?? '');
            $form['tutor_correo'] = (string)($tutor['tutor_correo'] ?? '');
            $form['tutor_telefono'] = (string)($tutor['tutor_telefono'] ?? '');
            $form['tutor_telefono_secundario'] = (string)($tutor['tutor_telefono_secundario'] ?? '');
            $form['tutor_parentesco'] = (string)($tutor['parentesco'] ?? 'TUTOR_LEGAL');
            $form['tutor_autorizado_recoger'] = (string)((int)($tutor['autorizado_recoger'] ?? 0));
            $form['tutor_vive_con_alumno'] = (string)((int)($tutor['vive_con_alumno'] ?? 0));
            $form['tutor_comentario'] = (string)($tutor['comentario'] ?? '');

            $form['tutor_domicilio_codigo_postal'] = (string)($tutor['tutor_domicilio_codigo_postal'] ?? '');
            $form['tutor_domicilio_estado'] = (string)($tutor['tutor_domicilio_estado'] ?? '');
            $form['tutor_domicilio_municipio'] = (string)($tutor['tutor_domicilio_municipio'] ?? '');
            $form['tutor_domicilio_localidad'] = (string)($tutor['tutor_domicilio_localidad'] ?? '');
            $form['tutor_domicilio_colonia'] = (string)($tutor['tutor_domicilio_colonia'] ?? '');
            $form['tutor_domicilio_calle'] = (string)($tutor['tutor_domicilio_calle'] ?? '');
            $form['tutor_domicilio_numero_exterior'] = (string)($tutor['tutor_domicilio_numero_exterior'] ?? '');
            $form['tutor_domicilio_numero_interior'] = (string)($tutor['tutor_domicilio_numero_interior'] ?? '');
            $form['tutor_domicilio_referencias'] = (string)($tutor['tutor_domicilio_referencias'] ?? '');
            $form['tutor_domicilio_libre'] = (string)($tutor['tutor_domicilio_libre'] ?? '');
        }
    }
}

$parentescos = [
    'PADRE' => 'Padre',
    'MADRE' => 'Madre',
    'ABUELO' => 'Abuelo',
    'ABUELA' => 'Abuela',
    'HERMANO' => 'Hermano',
    'HERMANA' => 'Hermana',
    'TUTOR_LEGAL' => 'Tutor legal',
    'OTRO' => 'Otro',
];

ob_start();
?>
<?php if (!is_array($alumno)): ?>
    <div class="alert alert-warning reveal" role="alert">
        No se encontro expediente de alumno para la sesion actual.
    </div>
<?php else: ?>
    <div class="card card-institucional reveal mb-3">
        <div class="card-body d-flex flex-wrap justify-content-between gap-2">
            <div>
                <h5 class="mb-1">Mi perfil de contacto</h5>
                <p class="mb-0 text-muted">Actualiza domicilio y datos del tutor principal para seguimiento escolar.</p>
            </div>
            <div class="text-muted small">
                <div>Alumno: <strong><?php echo htmlspecialchars((string)($alumno['no_control'] ?? '')); ?></strong></div>
                <div>CURP: <strong><?php echo htmlspecialchars((string)($alumno['curp'] ?? '')); ?></strong></div>
            </div>
        </div>
    </div>

    <?php if ($flashMessage !== null): ?>
        <div class="alert alert-<?php echo htmlspecialchars($flashType); ?> reveal" role="alert">
            <?php echo htmlspecialchars($flashMessage); ?>
        </div>
    <?php endif; ?>

    <form method="post" class="d-grid gap-3">
        <input type="hidden" name="accion" value="guardar_perfil">

        <div class="card card-institucional reveal">
            <div class="card-header">Datos de contacto del alumno</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="alumno_correo">Correo</label>
                        <input type="email" id="alumno_correo" name="alumno_correo" class="form-control" maxlength="190" value="<?php echo htmlspecialchars($form['alumno_correo']); ?>">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="alumno_telefono">Telefono</label>
                        <input type="text" id="alumno_telefono" name="alumno_telefono" class="form-control" maxlength="20" value="<?php echo htmlspecialchars($form['alumno_telefono']); ?>">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="alumno_telefono_secundario">Telefono secundario</label>
                        <input type="text" id="alumno_telefono_secundario" name="alumno_telefono_secundario" class="form-control" maxlength="20" value="<?php echo htmlspecialchars($form['alumno_telefono_secundario']); ?>">
                    </div>
                </div>
            </div>
        </div>

        <div class="card card-institucional reveal">
            <div class="card-header">Domicilio del alumno</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="alumno_domicilio_codigo_postal">Codigo postal</label>
                        <input type="text" id="alumno_domicilio_codigo_postal" name="alumno_domicilio_codigo_postal" class="form-control" maxlength="10" value="<?php echo htmlspecialchars($form['alumno_domicilio_codigo_postal']); ?>">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="alumno_domicilio_estado">Estado</label>
                        <input type="text" id="alumno_domicilio_estado" name="alumno_domicilio_estado" class="form-control" maxlength="120" value="<?php echo htmlspecialchars($form['alumno_domicilio_estado']); ?>">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="alumno_domicilio_municipio">Municipio</label>
                        <input type="text" id="alumno_domicilio_municipio" name="alumno_domicilio_municipio" class="form-control" maxlength="120" value="<?php echo htmlspecialchars($form['alumno_domicilio_municipio']); ?>">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="alumno_domicilio_localidad">Localidad</label>
                        <input type="text" id="alumno_domicilio_localidad" name="alumno_domicilio_localidad" class="form-control" maxlength="120" value="<?php echo htmlspecialchars($form['alumno_domicilio_localidad']); ?>">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label" for="alumno_domicilio_colonia">Colonia</label>
                        <input type="text" id="alumno_domicilio_colonia" name="alumno_domicilio_colonia" class="form-control" maxlength="120" value="<?php echo htmlspecialchars($form['alumno_domicilio_colonia']); ?>">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label" for="alumno_domicilio_calle">Calle</label>
                        <input type="text" id="alumno_domicilio_calle" name="alumno_domicilio_calle" class="form-control" maxlength="150" value="<?php echo htmlspecialchars($form['alumno_domicilio_calle']); ?>">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label" for="alumno_domicilio_numero_exterior">No. exterior</label>
                        <input type="text" id="alumno_domicilio_numero_exterior" name="alumno_domicilio_numero_exterior" class="form-control" maxlength="20" value="<?php echo htmlspecialchars($form['alumno_domicilio_numero_exterior']); ?>">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label" for="alumno_domicilio_numero_interior">No. interior</label>
                        <input type="text" id="alumno_domicilio_numero_interior" name="alumno_domicilio_numero_interior" class="form-control" maxlength="20" value="<?php echo htmlspecialchars($form['alumno_domicilio_numero_interior']); ?>">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="alumno_domicilio_referencias">Referencias</label>
                        <input type="text" id="alumno_domicilio_referencias" name="alumno_domicilio_referencias" class="form-control" maxlength="255" value="<?php echo htmlspecialchars($form['alumno_domicilio_referencias']); ?>">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="alumno_domicilio_libre">Domicilio libre</label>
                        <input type="text" id="alumno_domicilio_libre" name="alumno_domicilio_libre" class="form-control" maxlength="255" value="<?php echo htmlspecialchars($form['alumno_domicilio_libre']); ?>">
                    </div>
                </div>
            </div>
        </div>

        <div class="card card-institucional reveal">
            <div class="card-header">Tutor principal</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-12 col-md-4">
                        <label class="form-label" for="tutor_nombre">Nombre</label>
                        <input type="text" id="tutor_nombre" name="tutor_nombre" class="form-control" maxlength="120" value="<?php echo htmlspecialchars($form['tutor_nombre']); ?>">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label" for="tutor_apellido_paterno">Apellido paterno</label>
                        <input type="text" id="tutor_apellido_paterno" name="tutor_apellido_paterno" class="form-control" maxlength="120" value="<?php echo htmlspecialchars($form['tutor_apellido_paterno']); ?>">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label" for="tutor_apellido_materno">Apellido materno</label>
                        <input type="text" id="tutor_apellido_materno" name="tutor_apellido_materno" class="form-control" maxlength="120" value="<?php echo htmlspecialchars($form['tutor_apellido_materno']); ?>">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label" for="tutor_correo">Correo</label>
                        <input type="email" id="tutor_correo" name="tutor_correo" class="form-control" maxlength="190" value="<?php echo htmlspecialchars($form['tutor_correo']); ?>">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="tutor_telefono">Telefono</label>
                        <input type="text" id="tutor_telefono" name="tutor_telefono" class="form-control" maxlength="20" value="<?php echo htmlspecialchars($form['tutor_telefono']); ?>">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="tutor_telefono_secundario">Telefono secundario</label>
                        <input type="text" id="tutor_telefono_secundario" name="tutor_telefono_secundario" class="form-control" maxlength="20" value="<?php echo htmlspecialchars($form['tutor_telefono_secundario']); ?>">
                    </div>
                    <div class="col-12 col-md-2">
                        <label class="form-label" for="tutor_parentesco">Parentesco</label>
                        <select id="tutor_parentesco" name="tutor_parentesco" class="form-select">
                            <?php foreach ($parentescos as $key => $label): ?>
                                <option value="<?php echo htmlspecialchars($key); ?>" <?php echo $form['tutor_parentesco'] === $key ? 'selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-6 d-flex align-items-end">
                        <div class="form-check me-4">
                            <input class="form-check-input" type="checkbox" id="tutor_autorizado_recoger" name="tutor_autorizado_recoger" value="1" <?php echo $form['tutor_autorizado_recoger'] === '1' ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="tutor_autorizado_recoger">Autorizado para recoger</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="tutor_vive_con_alumno" name="tutor_vive_con_alumno" value="1" <?php echo $form['tutor_vive_con_alumno'] === '1' ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="tutor_vive_con_alumno">Vive con el alumno</label>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="tutor_comentario">Comentario</label>
                        <input type="text" id="tutor_comentario" name="tutor_comentario" class="form-control" maxlength="255" value="<?php echo htmlspecialchars($form['tutor_comentario']); ?>">
                    </div>
                </div>
            </div>
        </div>

        <div class="card card-institucional reveal">
            <div class="card-header">Domicilio del tutor</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="tutor_domicilio_codigo_postal">Codigo postal</label>
                        <input type="text" id="tutor_domicilio_codigo_postal" name="tutor_domicilio_codigo_postal" class="form-control" maxlength="10" value="<?php echo htmlspecialchars($form['tutor_domicilio_codigo_postal']); ?>">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="tutor_domicilio_estado">Estado</label>
                        <input type="text" id="tutor_domicilio_estado" name="tutor_domicilio_estado" class="form-control" maxlength="120" value="<?php echo htmlspecialchars($form['tutor_domicilio_estado']); ?>">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="tutor_domicilio_municipio">Municipio</label>
                        <input type="text" id="tutor_domicilio_municipio" name="tutor_domicilio_municipio" class="form-control" maxlength="120" value="<?php echo htmlspecialchars($form['tutor_domicilio_municipio']); ?>">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="tutor_domicilio_localidad">Localidad</label>
                        <input type="text" id="tutor_domicilio_localidad" name="tutor_domicilio_localidad" class="form-control" maxlength="120" value="<?php echo htmlspecialchars($form['tutor_domicilio_localidad']); ?>">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label" for="tutor_domicilio_colonia">Colonia</label>
                        <input type="text" id="tutor_domicilio_colonia" name="tutor_domicilio_colonia" class="form-control" maxlength="120" value="<?php echo htmlspecialchars($form['tutor_domicilio_colonia']); ?>">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label" for="tutor_domicilio_calle">Calle</label>
                        <input type="text" id="tutor_domicilio_calle" name="tutor_domicilio_calle" class="form-control" maxlength="150" value="<?php echo htmlspecialchars($form['tutor_domicilio_calle']); ?>">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label" for="tutor_domicilio_numero_exterior">No. exterior</label>
                        <input type="text" id="tutor_domicilio_numero_exterior" name="tutor_domicilio_numero_exterior" class="form-control" maxlength="20" value="<?php echo htmlspecialchars($form['tutor_domicilio_numero_exterior']); ?>">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label" for="tutor_domicilio_numero_interior">No. interior</label>
                        <input type="text" id="tutor_domicilio_numero_interior" name="tutor_domicilio_numero_interior" class="form-control" maxlength="20" value="<?php echo htmlspecialchars($form['tutor_domicilio_numero_interior']); ?>">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="tutor_domicilio_referencias">Referencias</label>
                        <input type="text" id="tutor_domicilio_referencias" name="tutor_domicilio_referencias" class="form-control" maxlength="255" value="<?php echo htmlspecialchars($form['tutor_domicilio_referencias']); ?>">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label" for="tutor_domicilio_libre">Domicilio libre</label>
                        <input type="text" id="tutor_domicilio_libre" name="tutor_domicilio_libre" class="form-control" maxlength="255" value="<?php echo htmlspecialchars($form['tutor_domicilio_libre']); ?>">
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-end reveal">
            <button type="submit" class="btn btn-brand">
                <i class="bi bi-floppy me-1"></i> Guardar cambios
            </button>
        </div>
    </form>
<?php endif; ?>
<?php
$contentHtml = (string)ob_get_clean();

render_app_layout([
    'pageTitle' => 'Mi Perfil',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'mi_perfil',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio'],
        ['label' => 'Mi perfil'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
