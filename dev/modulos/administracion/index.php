<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/AppLayout.php';

auth_require_login('/dev');
auth_require_module_access('administracion', '/dev');

$currentUser = auth_current_user() ?? [
    'name' => 'Usuario',
    'role' => 'ROL',
    'is_superrole' => false,
];

$menu = auth_menu_for_user('/dev', $currentUser);
$homeUrl = auth_home_path_for_user($currentUser);
$redirectPath = '/dev/modulos/administracion/index.php';
$sessionUserId = (int)($currentUser['id'] ?? 0);

$okMessage = isset($_GET['ok']) ? trim((string)($_GET['ok'])) : null;
$errMessage = isset($_GET['err']) ? trim((string)($_GET['err'])) : null;

$schemaRequirements = [
    'usuarios' => ['id', 'persona_id', 'username', 'password_hash', 'activo', 'must_change_password', 'ultimo_acceso'],
    'personas' => ['id', 'curp', 'nombre', 'apellido_paterno', 'apellido_materno', 'correo', 'telefono'],
    'roles' => ['id', 'codigo', 'nombre', 'activo'],
    'usuarios_roles' => ['usuario_id', 'rol_id', 'asignado_por_usuario_id'],
];

$schemaIssues = [];
foreach ($schemaRequirements as $table => $columns) {
    $tableEscaped = $link->real_escape_string($table);
    $tableResult = $link->query("SHOW TABLES LIKE '{$tableEscaped}'");
    if (!$tableResult || (int)$tableResult->num_rows === 0) {
        $schemaIssues[] = "Tabla faltante: {$table}";
        continue;
    }

    foreach ($columns as $column) {
        $columnEscaped = $link->real_escape_string($column);
        $columnResult = $link->query("SHOW COLUMNS FROM `{$table}` LIKE '{$columnEscaped}'");
        if (!$columnResult || (int)$columnResult->num_rows === 0) {
            $schemaIssues[] = "Columna faltante: {$table}.{$column}";
        }
    }
}

$operationsEnabled = ($schemaIssues === []);
if (!$operationsEnabled && $errMessage === null) {
    $errMessage = 'No se pudo habilitar administracion de usuarios en la BD activa. ' . implode(' | ', $schemaIssues);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $operationsEnabled) {
    $action = trim((string)($_POST['action'] ?? ''));

    if ($sessionUserId <= 0) {
        header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo identificar al usuario en sesion'));
        exit;
    }

    if ($action === 'actualizar_mi_perfil') {
        $nombre = trim((string)($_POST['mi_nombre'] ?? ''));
        $apellidoPaterno = trim((string)($_POST['mi_apellido_paterno'] ?? ''));
        $apellidoMaterno = trim((string)($_POST['mi_apellido_materno'] ?? ''));
        $curp = strtoupper(trim((string)($_POST['mi_curp'] ?? '')));
        $correo = trim((string)($_POST['mi_correo'] ?? ''));
        $telefono = trim((string)($_POST['mi_telefono'] ?? ''));
        $newPassword = (string)($_POST['mi_new_password'] ?? '');
        $confirmPassword = (string)($_POST['mi_confirm_password'] ?? '');

        if ($nombre === '') {
            header('Location: ' . $redirectPath . '?err=' . urlencode('El nombre es obligatorio para actualizar perfil'));
            exit;
        }

        if ($curp !== '' && preg_match('/^[A-Z0-9]{18}$/', $curp) !== 1) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('CURP invalida, debe tener 18 caracteres alfanumericos'));
            exit;
        }

        if ($correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Correo invalido'));
            exit;
        }

        $willChangePassword = ($newPassword !== '' || $confirmPassword !== '');
        if ($willChangePassword) {
            if ($newPassword !== $confirmPassword) {
                header('Location: ' . $redirectPath . '?err=' . urlencode('La confirmacion de password no coincide'));
                exit;
            }

            if (strlen($newPassword) < 8) {
                header('Location: ' . $redirectPath . '?err=' . urlencode('La nueva password debe tener al menos 8 caracteres'));
                exit;
            }
        }

        try {
            $link->begin_transaction();

            $selectUser = $link->prepare('SELECT persona_id, username FROM usuarios WHERE id = ? LIMIT 1 FOR UPDATE');
            if (!$selectUser) {
                throw new RuntimeException('No se pudo preparar consulta de usuario');
            }

            $selectUser->bind_param('i', $sessionUserId);
            $selectUser->execute();
            $userResult = $selectUser->get_result();
            $userRow = $userResult ? $userResult->fetch_assoc() : null;
            $selectUser->close();

            if (!is_array($userRow)) {
                throw new RuntimeException('Usuario en sesion no encontrado');
            }

            $personaId = isset($userRow['persona_id']) ? (int)$userRow['persona_id'] : 0;
            $curpValue = $curp === '' ? null : $curp;
            $correoValue = $correo === '' ? null : $correo;
            $telefonoValue = $telefono === '' ? null : $telefono;
            $apellidoPaternoValue = $apellidoPaterno === '' ? null : $apellidoPaterno;
            $apellidoMaternoValue = $apellidoMaterno === '' ? null : $apellidoMaterno;

            if ($personaId > 0) {
                $updatePersona = $link->prepare(
                    'UPDATE personas
                     SET curp = ?, nombre = ?, apellido_paterno = ?, apellido_materno = ?, correo = ?, telefono = ?
                     WHERE id = ?'
                );
                if (!$updatePersona) {
                    throw new RuntimeException('No se pudo preparar actualizacion de persona');
                }

                $updatePersona->bind_param(
                    'ssssssi',
                    $curpValue,
                    $nombre,
                    $apellidoPaternoValue,
                    $apellidoMaternoValue,
                    $correoValue,
                    $telefonoValue,
                    $personaId
                );
                if (!$updatePersona->execute()) {
                    $updatePersona->close();
                    throw new RuntimeException('No se pudo actualizar persona');
                }
                $updatePersona->close();
            } else {
                $insertPersona = $link->prepare(
                    'INSERT INTO personas (curp, nombre, apellido_paterno, apellido_materno, correo, telefono)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                if (!$insertPersona) {
                    throw new RuntimeException('No se pudo preparar insercion de persona');
                }

                $insertPersona->bind_param(
                    'ssssss',
                    $curpValue,
                    $nombre,
                    $apellidoPaternoValue,
                    $apellidoMaternoValue,
                    $correoValue,
                    $telefonoValue
                );
                if (!$insertPersona->execute()) {
                    $insertPersona->close();
                    throw new RuntimeException('No se pudo insertar persona');
                }
                $insertPersona->close();

                $personaId = (int)$link->insert_id;
                $updateUsuario = $link->prepare('UPDATE usuarios SET persona_id = ? WHERE id = ?');
                if (!$updateUsuario) {
                    throw new RuntimeException('No se pudo asociar persona al usuario');
                }

                $updateUsuario->bind_param('ii', $personaId, $sessionUserId);
                if (!$updateUsuario->execute()) {
                    $updateUsuario->close();
                    throw new RuntimeException('No se pudo asociar persona al usuario');
                }
                $updateUsuario->close();
            }

            if ($willChangePassword) {
                $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
                $updatePassword = $link->prepare('UPDATE usuarios SET password_hash = ?, must_change_password = 0 WHERE id = ?');
                if (!$updatePassword) {
                    throw new RuntimeException('No se pudo preparar cambio de password');
                }

                $updatePassword->bind_param('si', $newHash, $sessionUserId);
                if (!$updatePassword->execute()) {
                    $updatePassword->close();
                    throw new RuntimeException('No se pudo cambiar password');
                }
                $updatePassword->close();
            }

            $link->commit();

            auth_start_session();
            $fullName = trim(implode(' ', array_filter([
                $nombre,
                $apellidoPaterno,
                $apellidoMaterno,
            ])));

            $_SESSION['dev_auth_user']['name'] = ($fullName !== '') ? $fullName : $nombre;
            $_SESSION['dev_auth_user']['persona_id'] = $personaId;
            $_SESSION['dev_auth_user']['curp'] = $curp;

            header('Location: ' . $redirectPath . '?ok=' . urlencode('Perfil actualizado correctamente'));
            exit;
        } catch (Throwable $e) {
            $link->rollback();
            $errorCode = (int)$link->errno;
            $message = ($errorCode === 1062)
                ? 'No se pudo guardar perfil por datos duplicados (CURP o correo)'
                : 'No se pudo actualizar tu perfil';
            header('Location: ' . $redirectPath . '?err=' . urlencode($message));
            exit;
        }
    }

    if ($action === 'registrar_usuario') {
        $roleId = (int)($_POST['nuevo_role_id'] ?? 0);
        $username = trim((string)($_POST['nuevo_username'] ?? ''));
        $password = (string)($_POST['nuevo_password'] ?? '');
        $nombre = trim((string)($_POST['nuevo_nombre'] ?? ''));
        $apellidoPaterno = trim((string)($_POST['nuevo_apellido_paterno'] ?? ''));
        $apellidoMaterno = trim((string)($_POST['nuevo_apellido_materno'] ?? ''));
        $curp = strtoupper(trim((string)($_POST['nuevo_curp'] ?? '')));
        $correo = trim((string)($_POST['nuevo_correo'] ?? ''));
        $telefono = trim((string)($_POST['nuevo_telefono'] ?? ''));
        $activo = isset($_POST['nuevo_activo']) ? 1 : 0;

        if ($roleId <= 0 || $username === '' || $password === '' || $nombre === '') {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Rol, username, password y nombre son obligatorios'));
            exit;
        }

        $isClassicUsername = (preg_match('/^[A-Za-z0-9._-]{4,60}$/', $username) === 1);
        $isEmailUsername = (filter_var($username, FILTER_VALIDATE_EMAIL) !== false && strlen($username) <= 60);
        if (!$isClassicUsername && !$isEmailUsername) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Username invalido. Usa 4-60 caracteres alfanumericos (., -, _) o un correo electronico valido'));
            exit;
        }

        if ($isEmailUsername) {
            $username = strtolower($username);
        }

        if (strlen($password) < 8) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('La password temporal debe tener al menos 8 caracteres'));
            exit;
        }

        if ($curp !== '' && preg_match('/^[A-Z0-9]{18}$/', $curp) !== 1) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('CURP invalida, debe tener 18 caracteres alfanumericos'));
            exit;
        }

        if ($correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Correo invalido'));
            exit;
        }

        $roleCheck = $link->prepare('SELECT id FROM roles WHERE id = ? AND activo = 1 LIMIT 1');
        if (!$roleCheck) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo validar el rol seleccionado'));
            exit;
        }

        $roleCheck->bind_param('i', $roleId);
        $roleCheck->execute();
        $roleResult = $roleCheck->get_result();
        $roleRow = $roleResult ? $roleResult->fetch_assoc() : null;
        $roleCheck->close();

        if (!is_array($roleRow)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Rol seleccionado no valido o inactivo'));
            exit;
        }

        $passwordHash = password_hash($password, PASSWORD_BCRYPT);

        try {
            $link->begin_transaction();

            $curpValue = $curp === '' ? null : $curp;
            $correoValue = $correo === '' ? null : $correo;
            $telefonoValue = $telefono === '' ? null : $telefono;
            $apellidoPaternoValue = $apellidoPaterno === '' ? null : $apellidoPaterno;
            $apellidoMaternoValue = $apellidoMaterno === '' ? null : $apellidoMaterno;

            $insertPersona = $link->prepare(
                'INSERT INTO personas (curp, nombre, apellido_paterno, apellido_materno, correo, telefono)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            if (!$insertPersona) {
                throw new RuntimeException('No se pudo preparar insercion de persona');
            }

            $insertPersona->bind_param(
                'ssssss',
                $curpValue,
                $nombre,
                $apellidoPaternoValue,
                $apellidoMaternoValue,
                $correoValue,
                $telefonoValue
            );
            if (!$insertPersona->execute()) {
                $insertPersona->close();
                throw new RuntimeException('No se pudo insertar persona');
            }
            $insertPersona->close();

            $personaId = (int)$link->insert_id;

            $insertUsuario = $link->prepare(
                'INSERT INTO usuarios (persona_id, username, password_hash, activo, must_change_password)
                 VALUES (?, ?, ?, ?, 1)'
            );
            if (!$insertUsuario) {
                throw new RuntimeException('No se pudo preparar insercion de usuario');
            }

            $insertUsuario->bind_param('issi', $personaId, $username, $passwordHash, $activo);
            if (!$insertUsuario->execute()) {
                $insertUsuario->close();
                throw new RuntimeException('No se pudo insertar usuario');
            }
            $insertUsuario->close();

            $newUserId = (int)$link->insert_id;
            $assignRole = $link->prepare(
                'INSERT INTO usuarios_roles (usuario_id, rol_id, asignado_por_usuario_id)
                 VALUES (?, ?, ?)'
            );
            if (!$assignRole) {
                throw new RuntimeException('No se pudo preparar asignacion de rol');
            }

            $assignRole->bind_param('iii', $newUserId, $roleId, $sessionUserId);
            if (!$assignRole->execute()) {
                $assignRole->close();
                throw new RuntimeException('No se pudo asignar rol al usuario');
            }
            $assignRole->close();

            $link->commit();

            header('Location: ' . $redirectPath . '?ok=' . urlencode('Usuario registrado correctamente'));
            exit;
        } catch (Throwable $e) {
            $link->rollback();
            $errorCode = (int)$link->errno;
            $message = ($errorCode === 1062)
                ? 'No se pudo registrar por datos duplicados (username, CURP o correo)'
                : 'No se pudo registrar el usuario';
            header('Location: ' . $redirectPath . '?err=' . urlencode($message));
            exit;
        }
    }

    header('Location: ' . $redirectPath . '?err=' . urlencode('Accion no reconocida'));
    exit;
}

$stats = [
    'total_usuarios' => 0,
    'usuarios_activos' => 0,
    'roles_activos' => 0,
    'accesos_hoy' => 0,
];
$roles = [];
$users = [];
$search = trim((string)($_GET['q'] ?? ''));
$myProfile = [
    'username' => (string)($currentUser['username'] ?? ''),
    'curp' => (string)($currentUser['curp'] ?? ''),
    'nombre' => '',
    'apellido_paterno' => '',
    'apellido_materno' => '',
    'correo' => '',
    'telefono' => '',
];

if ($operationsEnabled) {
    if ($sessionUserId > 0) {
        $myProfileStmt = $link->prepare(
            'SELECT
                u.username,
                p.curp,
                p.nombre,
                p.apellido_paterno,
                p.apellido_materno,
                p.correo,
                p.telefono
             FROM usuarios u
             LEFT JOIN personas p ON p.id = u.persona_id
             WHERE u.id = ?
             LIMIT 1'
        );

        if ($myProfileStmt) {
            $myProfileStmt->bind_param('i', $sessionUserId);
            $myProfileStmt->execute();
            $myProfileResult = $myProfileStmt->get_result();
            $myProfileRow = $myProfileResult ? $myProfileResult->fetch_assoc() : null;
            $myProfileStmt->close();

            if (is_array($myProfileRow)) {
                $myProfile['username'] = (string)($myProfileRow['username'] ?? $myProfile['username']);
                $myProfile['curp'] = (string)($myProfileRow['curp'] ?? '');
                $myProfile['nombre'] = (string)($myProfileRow['nombre'] ?? '');
                $myProfile['apellido_paterno'] = (string)($myProfileRow['apellido_paterno'] ?? '');
                $myProfile['apellido_materno'] = (string)($myProfileRow['apellido_materno'] ?? '');
                $myProfile['correo'] = (string)($myProfileRow['correo'] ?? '');
                $myProfile['telefono'] = (string)($myProfileRow['telefono'] ?? '');
            }
        }
    }

    $statsResult = $link->query(
        'SELECT
            COUNT(*) AS total_usuarios,
            SUM(activo = 1) AS usuarios_activos,
            SUM(CASE WHEN ultimo_acceso IS NOT NULL AND DATE(ultimo_acceso) = CURDATE() THEN 1 ELSE 0 END) AS accesos_hoy,
            (SELECT COUNT(*) FROM roles WHERE activo = 1) AS roles_activos
         FROM usuarios'
    );

    if ($statsResult) {
        $statsRow = $statsResult->fetch_assoc();
        if (is_array($statsRow)) {
            $stats = [
                'total_usuarios' => (int)($statsRow['total_usuarios'] ?? 0),
                'usuarios_activos' => (int)($statsRow['usuarios_activos'] ?? 0),
                'roles_activos' => (int)($statsRow['roles_activos'] ?? 0),
                'accesos_hoy' => (int)($statsRow['accesos_hoy'] ?? 0),
            ];
        }
    }

    $rolesResult = $link->query(
        'SELECT id, codigo, nombre, es_superrol
         FROM roles
         WHERE activo = 1
         ORDER BY es_superrol DESC, codigo ASC'
    );
    if ($rolesResult) {
        while ($row = $rolesResult->fetch_assoc()) {
            if (is_array($row)) {
                $roles[] = $row;
            }
        }
    }

    $usersStmt = $link->prepare(
        'SELECT
            u.id,
            u.username,
            u.activo,
            u.must_change_password,
            u.ultimo_acceso,
            p.curp,
            p.nombre,
            p.apellido_paterno,
            p.apellido_materno,
            (
                SELECT r.codigo
                FROM usuarios_roles ur
                INNER JOIN roles r ON r.id = ur.rol_id
                WHERE ur.usuario_id = u.id AND r.activo = 1
                ORDER BY r.es_superrol DESC, (r.codigo = "ADMIN") DESC, r.id ASC
                LIMIT 1
            ) AS rol_codigo,
            (
                SELECT r.nombre
                FROM usuarios_roles ur
                INNER JOIN roles r ON r.id = ur.rol_id
                WHERE ur.usuario_id = u.id AND r.activo = 1
                ORDER BY r.es_superrol DESC, (r.codigo = "ADMIN") DESC, r.id ASC
                LIMIT 1
            ) AS rol_nombre
         FROM usuarios u
         LEFT JOIN personas p ON p.id = u.persona_id
         WHERE (
            ? = ""
            OR u.username LIKE CONCAT("%", ?, "%")
            OR p.curp LIKE CONCAT("%", ?, "%")
            OR CONCAT_WS(" ", p.nombre, p.apellido_paterno, p.apellido_materno) LIKE CONCAT("%", ?, "%")
         )
         ORDER BY u.id DESC
         LIMIT 250'
    );

    if ($usersStmt) {
        $usersStmt->bind_param('ssss', $search, $search, $search, $search);
        $usersStmt->execute();
        $usersResult = $usersStmt->get_result();
        if ($usersResult) {
            while ($row = $usersResult->fetch_assoc()) {
                if (is_array($row)) {
                    $users[] = $row;
                }
            }
        }
        $usersStmt->close();
    }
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

<div class="row g-3 mb-3">
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Total usuarios</p>
            <p class="metric-value"><?php echo $stats['total_usuarios']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Usuarios activos</p>
            <p class="metric-value"><?php echo $stats['usuarios_activos']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Roles activos</p>
            <p class="metric-value"><?php echo $stats['roles_activos']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Accesos hoy</p>
            <p class="metric-value"><?php echo $stats['accesos_hoy']; ?></p>
        </div>
    </div>
</div>

<?php if ($operationsEnabled): ?>
    <div class="row g-3 mb-3">
        <div class="col-12 col-xl-6 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Mi perfil de administrador</div>
                <div class="card-body">
                    <form class="row g-2" method="POST">
                        <input type="hidden" name="action" value="actualizar_mi_perfil">
                        <div class="col-12">
                            <label class="form-label">Usuario</label>
                            <input class="form-control" type="text" value="<?php echo htmlspecialchars($myProfile['username']); ?>" disabled>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Nombre</label>
                            <input class="form-control" type="text" name="mi_nombre" value="<?php echo htmlspecialchars($myProfile['nombre']); ?>" required>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Apellido paterno</label>
                            <input class="form-control" type="text" name="mi_apellido_paterno" value="<?php echo htmlspecialchars($myProfile['apellido_paterno']); ?>">
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Apellido materno</label>
                            <input class="form-control" type="text" name="mi_apellido_materno" value="<?php echo htmlspecialchars($myProfile['apellido_materno']); ?>">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">CURP</label>
                            <input class="form-control" type="text" name="mi_curp" maxlength="18" value="<?php echo htmlspecialchars($myProfile['curp']); ?>">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">Telefono</label>
                            <input class="form-control" type="text" name="mi_telefono" maxlength="20" value="<?php echo htmlspecialchars($myProfile['telefono']); ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Correo</label>
                            <input class="form-control" type="email" name="mi_correo" value="<?php echo htmlspecialchars($myProfile['correo']); ?>">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">Nueva password (opcional)</label>
                            <input class="form-control" type="password" name="mi_new_password" minlength="8">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">Confirmar password</label>
                            <input class="form-control" type="password" name="mi_confirm_password" minlength="8">
                        </div>
                        <div class="col-12">
                            <button class="btn btn-brand w-100" type="submit">Guardar mis cambios</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-6 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Registrar nuevo usuario</div>
                <div class="card-body">
                    <form class="row g-2" method="POST">
                        <input type="hidden" name="action" value="registrar_usuario">
                        <div class="col-12 col-md-6">
                            <label class="form-label">Username o correo</label>
                            <input class="form-control" type="text" name="nuevo_username" maxlength="60" required>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">Password temporal</label>
                            <input class="form-control" type="password" name="nuevo_password" minlength="8" required>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">Rol</label>
                            <select class="form-select" name="nuevo_role_id" required>
                                <option value="">Selecciona rol</option>
                                <?php foreach ($roles as $role): ?>
                                    <option value="<?php echo (int)$role['id']; ?>">
                                        <?php
                                            $roleLabel = (string)$role['codigo'] . ' - ' . (string)$role['nombre'];
                                            echo htmlspecialchars($roleLabel);
                                        ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-6 d-flex align-items-end">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="nuevo_activo" id="nuevo_activo" checked>
                                <label class="form-check-label" for="nuevo_activo">Usuario activo</label>
                            </div>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Nombre</label>
                            <input class="form-control" type="text" name="nuevo_nombre" maxlength="120" required>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Apellido paterno</label>
                            <input class="form-control" type="text" name="nuevo_apellido_paterno" maxlength="120">
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Apellido materno</label>
                            <input class="form-control" type="text" name="nuevo_apellido_materno" maxlength="120">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">CURP</label>
                            <input class="form-control" type="text" name="nuevo_curp" maxlength="18">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">Telefono</label>
                            <input class="form-control" type="text" name="nuevo_telefono" maxlength="20">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Correo</label>
                            <input class="form-control" type="email" name="nuevo_correo" maxlength="190">
                        </div>
                        <div class="col-12">
                            <button class="btn btn-brand w-100" type="submit">Registrar usuario</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="card card-institucional reveal mb-3">
        <div class="card-header">Buscar usuarios registrados</div>
        <div class="card-body">
            <form class="row g-2" method="GET">
                <div class="col-12 col-md-9">
                    <label class="form-label">Buscar por username, CURP o nombre</label>
                    <input class="form-control" type="text" name="q" value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <div class="col-12 col-md-3 d-flex align-items-end gap-2">
                    <button class="btn btn-brand w-100" type="submit">Buscar</button>
                    <a class="btn btn-outline-brand" href="<?php echo htmlspecialchars($redirectPath); ?>">Limpiar</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card card-institucional reveal">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Usuarios del sistema</span>
            <small class="text-muted">Registros mostrados: <?php echo count($users); ?></small>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-institucional mb-0">
                    <thead>
                        <tr>
                            <th>Username</th>
                            <th>Persona</th>
                            <th>Rol principal</th>
                            <th>Estatus</th>
                            <th>Password</th>
                            <th>Ultimo acceso</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($users === []): ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted py-3">No hay usuarios para mostrar</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($users as $user): ?>
                                <?php
                                    $fullName = trim(implode(' ', array_filter([
                                        (string)($user['nombre'] ?? ''),
                                        (string)($user['apellido_paterno'] ?? ''),
                                        (string)($user['apellido_materno'] ?? ''),
                                    ])));
                                    $isActive = ((int)($user['activo'] ?? 0) === 1);
                                    $mustChange = ((int)($user['must_change_password'] ?? 0) === 1);
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars((string)($user['username'] ?? '')); ?></td>
                                    <td>
                                        <?php echo htmlspecialchars($fullName !== '' ? $fullName : 'Sin datos'); ?>
                                        <small class="text-muted d-block"><?php echo htmlspecialchars((string)($user['curp'] ?? '')); ?></small>
                                    </td>
                                    <td>
                                        <?php echo htmlspecialchars((string)($user['rol_codigo'] ?? 'SIN_ROL')); ?>
                                        <small class="text-muted d-block"><?php echo htmlspecialchars((string)($user['rol_nombre'] ?? '')); ?></small>
                                    </td>
                                    <td>
                                        <span class="status-pill <?php echo $isActive ? 'success' : 'danger'; ?>">
                                            <?php echo $isActive ? 'ACTIVO' : 'INACTIVO'; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="status-pill <?php echo $mustChange ? 'warning' : 'success'; ?>">
                                            <?php echo $mustChange ? 'TEMPORAL' : 'ACTUALIZADA'; ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars((string)($user['ultimo_acceso'] ?? 'SIN_ACCESO')); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card card-institucional mt-3 reveal">
        <div class="card-header">Accesos de administracion</div>
        <div class="card-body">
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-outline-brand" href="/dev/modulos/escolares/index.php">Ir a carreras y grupos</a>
                <a class="btn btn-outline-brand" href="/dev/modulos/administracion/sisemss.php">Integracion SISEMSS</a>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="card card-institucional reveal">
        <div class="card-header">Modulo Administracion</div>
        <div class="card-body">
            <p class="text-muted mb-0">
                No se pudieron habilitar operaciones de administracion en la base actual.
            </p>
        </div>
    </div>
<?php endif; ?>
<?php
$contentHtml = (string)ob_get_clean();

render_app_layout([
    'pageTitle' => 'Modulo Administracion',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'administracion',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio'],
        ['label' => 'Administracion'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
