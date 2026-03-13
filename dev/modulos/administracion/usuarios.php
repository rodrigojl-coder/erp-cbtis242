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
$redirectPath = '/dev/modulos/administracion/usuarios.php';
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

$normalizeUsernameInput = static function (string $username): ?string {
    $username = trim($username);
    if ($username === '') {
        return null;
    }

    $isClassicUsername = (preg_match('/^[A-Za-z0-9._-]{4,60}$/', $username) === 1);
    if ($isClassicUsername) {
        return $username;
    }

    $isEmailUsername = (filter_var($username, FILTER_VALIDATE_EMAIL) !== false && strlen($username) <= 60);
    if ($isEmailUsername) {
        return strtolower($username);
    }

    return null;
};

$hasDocentesSchema = static function (mysqli $db): bool {
    static $cached = null;
    if (is_bool($cached)) {
        return $cached;
    }

    $tableResult = $db->query('SHOW TABLES LIKE "docentes"');
    if (!$tableResult || (int)$tableResult->num_rows === 0) {
        $cached = false;
        return false;
    }

    foreach (['id', 'persona_id', 'numero_empleado', 'activo'] as $columnName) {
        $columnEscaped = $db->real_escape_string($columnName);
        $columnResult = $db->query("SHOW COLUMNS FROM `docentes` LIKE '{$columnEscaped}'");
        if (!$columnResult || (int)$columnResult->num_rows === 0) {
            $cached = false;
            return false;
        }
    }

    $cached = true;
    return true;
};

$isDocenteRoleCode = static function (?string $roleCode): bool {
    return strtoupper(trim((string)$roleCode)) === 'DOCENTE';
};

$buildNumeroEmpleadoDocente = static function (mysqli $db, int $personaId): string {
    if ($personaId <= 0) {
        throw new RuntimeException('No se pudo generar numero de empleado para docente. Persona invalida.');
    }

    $base = 'DOC' . str_pad((string)$personaId, 8, '0', STR_PAD_LEFT);

    for ($attempt = 0; $attempt < 1000; $attempt++) {
        $candidate = $base;
        if ($attempt > 0) {
            $suffix = str_pad((string)$attempt, 3, '0', STR_PAD_LEFT);
            $candidate = substr($base, 0, 27) . $suffix;
        }

        $checkNumero = $db->prepare('SELECT persona_id FROM docentes WHERE numero_empleado = ? LIMIT 1');
        if (!$checkNumero) {
            throw new RuntimeException('No se pudo validar numero de empleado para docente.');
        }

        $checkNumero->bind_param('s', $candidate);
        $checkNumero->execute();
        $checkResult = $checkNumero->get_result();
        $row = $checkResult ? $checkResult->fetch_assoc() : null;
        $checkNumero->close();

        if (!is_array($row) || (int)($row['persona_id'] ?? 0) === $personaId) {
            return $candidate;
        }
    }

    throw new RuntimeException('No se pudo generar numero de empleado unico para docente.');
};

$syncDocenteByRole = static function (mysqli $db, int $personaId, ?string $roleCode) use ($hasDocentesSchema, $isDocenteRoleCode, $buildNumeroEmpleadoDocente): string {
    if ($personaId <= 0 || !$isDocenteRoleCode($roleCode)) {
        return 'skip';
    }

    if (!$hasDocentesSchema($db)) {
        throw new RuntimeException('No se pudo sincronizar DOCENTE porque falta tabla docentes en la BD activa.');
    }

    $selectDocente = $db->prepare('SELECT id, activo, numero_empleado FROM docentes WHERE persona_id = ? LIMIT 1 FOR UPDATE');
    if (!$selectDocente) {
        throw new RuntimeException('No se pudo consultar docente por persona.');
    }

    $selectDocente->bind_param('i', $personaId);
    $selectDocente->execute();
    $docenteResult = $selectDocente->get_result();
    $docenteRow = $docenteResult ? $docenteResult->fetch_assoc() : null;
    $selectDocente->close();

    if (is_array($docenteRow)) {
        $docenteId = (int)($docenteRow['id'] ?? 0);
        $docenteActivo = ((int)($docenteRow['activo'] ?? 0) === 1);
        $numeroEmpleado = trim((string)($docenteRow['numero_empleado'] ?? ''));

        if ($docenteActivo && $numeroEmpleado !== '') {
            return 'already';
        }

        if ($numeroEmpleado === '') {
            $numeroEmpleado = $buildNumeroEmpleadoDocente($db, $personaId);
            $updateDocente = $db->prepare('UPDATE docentes SET numero_empleado = ?, activo = 1 WHERE id = ?');
            if (!$updateDocente) {
                throw new RuntimeException('No se pudo preparar actualizacion de docente.');
            }

            $updateDocente->bind_param('si', $numeroEmpleado, $docenteId);
            if (!$updateDocente->execute()) {
                $updateDocente->close();
                throw new RuntimeException('No se pudo actualizar registro docente.');
            }
            $updateDocente->close();

            return $docenteActivo ? 'updated' : 'reactivated';
        }

        $reactivateDocente = $db->prepare('UPDATE docentes SET activo = 1 WHERE id = ?');
        if (!$reactivateDocente) {
            throw new RuntimeException('No se pudo preparar reactivacion de docente.');
        }

        $reactivateDocente->bind_param('i', $docenteId);
        if (!$reactivateDocente->execute()) {
            $reactivateDocente->close();
            throw new RuntimeException('No se pudo reactivar docente.');
        }
        $reactivateDocente->close();

        return 'reactivated';
    }

    $numeroEmpleado = $buildNumeroEmpleadoDocente($db, $personaId);
    $insertDocente = $db->prepare('INSERT INTO docentes (persona_id, numero_empleado, activo) VALUES (?, ?, 1)');
    if (!$insertDocente) {
        throw new RuntimeException('No se pudo preparar alta de docente.');
    }

    $insertDocente->bind_param('is', $personaId, $numeroEmpleado);
    if (!$insertDocente->execute()) {
        $insertDocente->close();
        throw new RuntimeException('No se pudo crear registro docente.');
    }
    $insertDocente->close();

    return 'created';
};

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

        $usernameNormalized = $normalizeUsernameInput($username);
        if ($usernameNormalized === null) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Username invalido. Usa 4-60 caracteres alfanumericos (., -, _) o un correo electronico valido'));
            exit;
        }

        $username = $usernameNormalized;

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

        $roleCheck = $link->prepare('SELECT id, codigo FROM roles WHERE id = ? AND activo = 1 LIMIT 1');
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

        $roleCode = (string)($roleRow['codigo'] ?? '');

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

            $syncDocenteByRole($link, $personaId, $roleCode);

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

    if ($action === 'actualizar_usuario') {
        $targetUserId = (int)($_POST['usuario_id'] ?? 0);
        $roleId = (int)($_POST['editar_role_id'] ?? 0);
        $username = trim((string)($_POST['editar_username'] ?? ''));
        $nombre = trim((string)($_POST['editar_nombre'] ?? ''));
        $apellidoPaterno = trim((string)($_POST['editar_apellido_paterno'] ?? ''));
        $apellidoMaterno = trim((string)($_POST['editar_apellido_materno'] ?? ''));
        $curp = strtoupper(trim((string)($_POST['editar_curp'] ?? '')));
        $correo = trim((string)($_POST['editar_correo'] ?? ''));
        $telefono = trim((string)($_POST['editar_telefono'] ?? ''));
        $activo = isset($_POST['editar_activo']) ? 1 : 0;

        $usernameNormalized = $normalizeUsernameInput($username);
        if ($targetUserId <= 0 || $roleId <= 0 || $usernameNormalized === null || $nombre === '') {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Usuario, rol, username y nombre son obligatorios'));
            exit;
        }

        $username = $usernameNormalized;

        if ($curp !== '' && preg_match('/^[A-Z0-9]{18}$/', $curp) !== 1) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('CURP invalida, debe tener 18 caracteres alfanumericos'));
            exit;
        }

        if ($correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Correo invalido'));
            exit;
        }

        $roleCheck = $link->prepare('SELECT id, codigo FROM roles WHERE id = ? AND activo = 1 LIMIT 1');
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

        $roleCode = (string)($roleRow['codigo'] ?? '');

        try {
            $link->begin_transaction();

            $targetUserStmt = $link->prepare(
                'SELECT
                    u.id,
                    u.persona_id,
                    u.activo,
                    (
                        SELECT ur.rol_id
                        FROM usuarios_roles ur
                        INNER JOIN roles r ON r.id = ur.rol_id
                        WHERE ur.usuario_id = u.id AND r.activo = 1
                        ORDER BY r.es_superrol DESC, (r.codigo = "ADMIN") DESC, r.id ASC
                        LIMIT 1
                    ) AS rol_id_principal
                 FROM usuarios u
                 WHERE u.id = ?
                 LIMIT 1
                 FOR UPDATE'
            );
            if (!$targetUserStmt) {
                throw new RuntimeException('No se pudo consultar el usuario objetivo');
            }

            $targetUserStmt->bind_param('i', $targetUserId);
            $targetUserStmt->execute();
            $targetUserResult = $targetUserStmt->get_result();
            $targetUser = $targetUserResult ? $targetUserResult->fetch_assoc() : null;
            $targetUserStmt->close();

            if (!is_array($targetUser)) {
                throw new RuntimeException('El usuario que intentas actualizar no existe');
            }

            $currentRoleId = isset($targetUser['rol_id_principal']) ? (int)$targetUser['rol_id_principal'] : 0;
            if ($targetUserId === $sessionUserId) {
                if ($activo !== 1) {
                    throw new RuntimeException('No puedes desactivar tu propio usuario');
                }

                if ($currentRoleId > 0 && $roleId !== $currentRoleId) {
                    throw new RuntimeException('Tu rol solo puede cambiarlo otro administrador');
                }
            }

            $personaId = isset($targetUser['persona_id']) ? (int)$targetUser['persona_id'] : 0;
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
                    throw new RuntimeException('No se pudo preparar actualizacion de datos personales');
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
                    $personaError = $updatePersona->error;
                    $updatePersona->close();
                    throw new RuntimeException($personaError !== '' ? $personaError : 'No se pudo actualizar datos personales');
                }
                $updatePersona->close();
            } else {
                $insertPersona = $link->prepare(
                    'INSERT INTO personas (curp, nombre, apellido_paterno, apellido_materno, correo, telefono)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                if (!$insertPersona) {
                    throw new RuntimeException('No se pudo preparar insercion de datos personales');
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
                    $personaInsertError = $insertPersona->error;
                    $insertPersona->close();
                    throw new RuntimeException($personaInsertError !== '' ? $personaInsertError : 'No se pudo guardar datos personales');
                }
                $insertPersona->close();

                $personaId = (int)$link->insert_id;
                $updatePersonaId = $link->prepare('UPDATE usuarios SET persona_id = ? WHERE id = ?');
                if (!$updatePersonaId) {
                    throw new RuntimeException('No se pudo vincular persona con usuario');
                }

                $updatePersonaId->bind_param('ii', $personaId, $targetUserId);
                if (!$updatePersonaId->execute()) {
                    $personaIdError = $updatePersonaId->error;
                    $updatePersonaId->close();
                    throw new RuntimeException($personaIdError !== '' ? $personaIdError : 'No se pudo vincular persona con usuario');
                }
                $updatePersonaId->close();
            }

            $updateUsuario = $link->prepare('UPDATE usuarios SET username = ?, activo = ? WHERE id = ?');
            if (!$updateUsuario) {
                throw new RuntimeException('No se pudo preparar actualizacion de usuario');
            }

            $updateUsuario->bind_param('sii', $username, $activo, $targetUserId);
            if (!$updateUsuario->execute()) {
                $userUpdateError = $updateUsuario->error;
                $updateUsuario->close();
                throw new RuntimeException($userUpdateError !== '' ? $userUpdateError : 'No se pudo actualizar usuario');
            }
            $updateUsuario->close();

            $ensureRole = $link->prepare(
                'INSERT IGNORE INTO usuarios_roles (usuario_id, rol_id, asignado_por_usuario_id)
                 VALUES (?, ?, ?)'
            );
            if (!$ensureRole) {
                throw new RuntimeException('No se pudo preparar asignacion de rol');
            }

            $ensureRole->bind_param('iii', $targetUserId, $roleId, $sessionUserId);
            if (!$ensureRole->execute()) {
                $ensureRoleError = $ensureRole->error;
                $ensureRole->close();
                throw new RuntimeException($ensureRoleError !== '' ? $ensureRoleError : 'No se pudo asignar rol al usuario');
            }
            $ensureRole->close();

            $cleanupRoles = $link->prepare('DELETE FROM usuarios_roles WHERE usuario_id = ? AND rol_id <> ?');
            if (!$cleanupRoles) {
                throw new RuntimeException('No se pudo preparar limpieza de roles');
            }

            $cleanupRoles->bind_param('ii', $targetUserId, $roleId);
            if (!$cleanupRoles->execute()) {
                $cleanupError = $cleanupRoles->error;
                $cleanupRoles->close();
                throw new RuntimeException($cleanupError !== '' ? $cleanupError : 'No se pudo actualizar rol principal');
            }
            $cleanupRoles->close();

            $syncDocenteByRole($link, $personaId, $roleCode);

            $link->commit();

            if ($targetUserId === $sessionUserId) {
                auth_start_session();
                $fullName = trim(implode(' ', array_filter([
                    $nombre,
                    $apellidoPaterno,
                    $apellidoMaterno,
                ])));

                $_SESSION['dev_auth_user']['name'] = ($fullName !== '') ? $fullName : $nombre;
                $_SESSION['dev_auth_user']['username'] = $username;
                $_SESSION['dev_auth_user']['persona_id'] = $personaId;
                $_SESSION['dev_auth_user']['curp'] = $curp;
            }

            header('Location: ' . $redirectPath . '?ok=' . urlencode('Usuario actualizado correctamente'));
            exit;
        } catch (Throwable $e) {
            $link->rollback();
            $errorCode = (int)$link->errno;
            $message = 'No se pudo actualizar el usuario';

            if ($errorCode === 1062) {
                $message = 'No se pudo guardar por datos duplicados (username, CURP o correo)';
            } elseif ($errorCode === 1644 && trim((string)$link->error) !== '') {
                $message = trim((string)$link->error);
            }

            $rawMessage = trim($e->getMessage());
            if ($rawMessage !== '' && (
                strpos($rawMessage, 'No puedes ') === 0
                || strpos($rawMessage, 'Tu rol ') === 0
                || strpos($rawMessage, 'No se puede ') === 0
            )) {
                $message = $rawMessage;
            }

            header('Location: ' . $redirectPath . '?err=' . urlencode($message));
            exit;
        }
    }

    if ($action === 'sincronizar_docentes_desde_roles') {
        try {
            $link->begin_transaction();

            if (!$hasDocentesSchema($link)) {
                throw new RuntimeException('No se pudo sincronizar docentes. Verifica tabla docentes en la BD activa.');
            }

            $syncResult = $link->query(
                'SELECT DISTINCT u.persona_id, r.codigo AS rol_codigo
                 FROM usuarios u
                 INNER JOIN usuarios_roles ur ON ur.usuario_id = u.id
                 INNER JOIN roles r ON r.id = ur.rol_id
                 WHERE u.activo = 1
                   AND u.persona_id IS NOT NULL
                   AND r.activo = 1
                   AND r.codigo = "DOCENTE"'
            );

            if (!$syncResult) {
                throw new RuntimeException('No se pudo consultar usuarios con rol DOCENTE para sincronizacion.');
            }

            $created = 0;
            $reactivated = 0;
            $updated = 0;
            $already = 0;

            while ($row = $syncResult->fetch_assoc()) {
                if (!is_array($row)) {
                    continue;
                }

                $syncState = $syncDocenteByRole(
                    $link,
                    (int)($row['persona_id'] ?? 0),
                    (string)($row['rol_codigo'] ?? '')
                );

                if ($syncState === 'created') {
                    $created++;
                } elseif ($syncState === 'reactivated') {
                    $reactivated++;
                } elseif ($syncState === 'updated') {
                    $updated++;
                } elseif ($syncState === 'already') {
                    $already++;
                }
            }

            $link->commit();

            $message = 'Sincronizacion DOCENTE completada. Creados: ' . $created
                . ', reactivados: ' . $reactivated
                . ', actualizados: ' . $updated
                . ', ya activos: ' . $already;

            header('Location: ' . $redirectPath . '?ok=' . urlencode($message));
            exit;
        } catch (Throwable $e) {
            $link->rollback();
            $rawMessage = trim($e->getMessage());
            $message = $rawMessage !== ''
                ? $rawMessage
                : 'No se pudo sincronizar docentes desde roles';

            header('Location: ' . $redirectPath . '?err=' . urlencode($message));
            exit;
        }
    }

    if ($action === 'restablecer_password_temporal') {
        $targetUserId = (int)($_POST['usuario_id'] ?? 0);
        $newPassword = (string)($_POST['reset_password'] ?? '');
        $confirmPassword = (string)($_POST['reset_password_confirm'] ?? '');

        if ($targetUserId <= 0 || $newPassword === '' || $confirmPassword === '') {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Usuario y nueva password son obligatorios'));
            exit;
        }

        if ($newPassword !== $confirmPassword) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('La confirmacion de password temporal no coincide'));
            exit;
        }

        if (strlen($newPassword) < 8) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('La password temporal debe tener al menos 8 caracteres'));
            exit;
        }

        $passwordHash = password_hash($newPassword, PASSWORD_BCRYPT);

        try {
            $checkStmt = $link->prepare('SELECT id FROM usuarios WHERE id = ? LIMIT 1');
            if (!$checkStmt) {
                throw new RuntimeException('No se pudo validar el usuario objetivo');
            }

            $checkStmt->bind_param('i', $targetUserId);
            $checkStmt->execute();
            $checkResult = $checkStmt->get_result();
            $userRow = $checkResult ? $checkResult->fetch_assoc() : null;
            $checkStmt->close();

            if (!is_array($userRow)) {
                throw new RuntimeException('El usuario que intentas actualizar no existe');
            }

            $resetStmt = $link->prepare('UPDATE usuarios SET password_hash = ?, must_change_password = 1 WHERE id = ?');
            if (!$resetStmt) {
                throw new RuntimeException('No se pudo preparar reset de password');
            }

            $resetStmt->bind_param('si', $passwordHash, $targetUserId);
            if (!$resetStmt->execute()) {
                $resetError = $resetStmt->error;
                $resetStmt->close();
                throw new RuntimeException($resetError !== '' ? $resetError : 'No se pudo restablecer password temporal');
            }
            $resetStmt->close();

            if ($targetUserId === $sessionUserId) {
                auth_start_session();
                $_SESSION['dev_auth_user']['must_change_password'] = true;
            }

            header('Location: ' . $redirectPath . '?ok=' . urlencode('Password temporal actualizada correctamente'));
            exit;
        } catch (Throwable $e) {
            $errorCode = (int)$link->errno;
            $message = 'No se pudo restablecer la password temporal';

            if ($errorCode === 1644 && trim((string)$link->error) !== '') {
                $message = trim((string)$link->error);
            }

            $rawMessage = trim($e->getMessage());
            if ($rawMessage !== '' && strpos($rawMessage, 'El usuario ') === 0) {
                $message = $rawMessage;
            }

            header('Location: ' . $redirectPath . '?err=' . urlencode($message));
            exit;
        }
    }

    if ($action === 'eliminar_usuario') {
        $targetUserId = (int)($_POST['usuario_id'] ?? 0);

        if ($targetUserId <= 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Usuario invalido para eliminar'));
            exit;
        }

        if ($targetUserId === $sessionUserId) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No puedes eliminar tu propio usuario'));
            exit;
        }

        try {
            $link->begin_transaction();

            $checkStmt = $link->prepare('SELECT id FROM usuarios WHERE id = ? LIMIT 1 FOR UPDATE');
            if (!$checkStmt) {
                throw new RuntimeException('No se pudo validar el usuario a eliminar');
            }

            $checkStmt->bind_param('i', $targetUserId);
            $checkStmt->execute();
            $checkResult = $checkStmt->get_result();
            $userRow = $checkResult ? $checkResult->fetch_assoc() : null;
            $checkStmt->close();

            if (!is_array($userRow)) {
                throw new RuntimeException('El usuario que intentas eliminar no existe');
            }

            $deleteStmt = $link->prepare('DELETE FROM usuarios WHERE id = ? LIMIT 1');
            if (!$deleteStmt) {
                throw new RuntimeException('No se pudo preparar eliminacion de usuario');
            }

            $deleteStmt->bind_param('i', $targetUserId);
            if (!$deleteStmt->execute()) {
                $deleteError = $deleteStmt->error;
                $deleteStmt->close();
                throw new RuntimeException($deleteError !== '' ? $deleteError : 'No se pudo eliminar usuario');
            }

            if ((int)$deleteStmt->affected_rows !== 1) {
                $deleteStmt->close();
                throw new RuntimeException('No se pudo eliminar usuario');
            }
            $deleteStmt->close();

            $link->commit();

            header('Location: ' . $redirectPath . '?ok=' . urlencode('Usuario eliminado correctamente'));
            exit;
        } catch (Throwable $e) {
            $link->rollback();
            $errorCode = (int)$link->errno;
            $message = 'No se pudo eliminar el usuario';

            if ($errorCode === 1644 && trim((string)$link->error) !== '') {
                $message = trim((string)$link->error);
            }

            $rawMessage = trim($e->getMessage());
            if ($rawMessage !== '' && strpos($rawMessage, 'El usuario ') === 0) {
                $message = $rawMessage;
            }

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
            p.correo,
            p.telefono,
            (
                SELECT ur.rol_id
                FROM usuarios_roles ur
                INNER JOIN roles r ON r.id = ur.rol_id
                WHERE ur.usuario_id = u.id AND r.activo = 1
                ORDER BY r.es_superrol DESC, (r.codigo = "ADMIN") DESC, r.id ASC
                LIMIT 1
            ) AS rol_id_principal,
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
    <div class="card card-institucional reveal mb-3">
        <div class="card-body d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2">
            <div>
                <strong>Sincronizacion de docentes</strong>
                <small class="d-block text-muted">Convierte usuarios con rol DOCENTE en registros de la tabla docentes para asignaciones academicas.</small>
            </div>
            <form method="POST" class="m-0">
                <input type="hidden" name="action" value="sincronizar_docentes_desde_roles">
                <button class="btn btn-outline-brand" type="submit">Sincronizar docentes desde roles</button>
            </form>
        </div>
    </div>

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
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($users === []): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-3">No hay usuarios para mostrar</td>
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
                                    $rolePrincipalId = (int)($user['rol_id_principal'] ?? 0);
                                    $isCurrentRowUser = ((int)($user['id'] ?? 0) === $sessionUserId);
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
                                    <td>
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-brand"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalGestionarUsuario"
                                            data-user-id="<?php echo (int)$user['id']; ?>"
                                            data-username="<?php echo htmlspecialchars((string)($user['username'] ?? ''), ENT_QUOTES); ?>"
                                            data-full-name="<?php echo htmlspecialchars($fullName !== '' ? $fullName : 'Sin datos personales', ENT_QUOTES); ?>"
                                            data-role-id="<?php echo $rolePrincipalId; ?>"
                                            data-is-active="<?php echo $isActive ? '1' : '0'; ?>"
                                            data-is-current-user="<?php echo $isCurrentRowUser ? '1' : '0'; ?>"
                                            data-nombre="<?php echo htmlspecialchars((string)($user['nombre'] ?? ''), ENT_QUOTES); ?>"
                                            data-apellido-paterno="<?php echo htmlspecialchars((string)($user['apellido_paterno'] ?? ''), ENT_QUOTES); ?>"
                                            data-apellido-materno="<?php echo htmlspecialchars((string)($user['apellido_materno'] ?? ''), ENT_QUOTES); ?>"
                                            data-curp="<?php echo htmlspecialchars((string)($user['curp'] ?? ''), ENT_QUOTES); ?>"
                                            data-telefono="<?php echo htmlspecialchars((string)($user['telefono'] ?? ''), ENT_QUOTES); ?>"
                                            data-correo="<?php echo htmlspecialchars((string)($user['correo'] ?? ''), ENT_QUOTES); ?>"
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

    <div class="modal fade" id="modalGestionarUsuario" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalGestionarUsuarioTitle">Gestionar usuario</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-3" id="modalGestionarUsuarioSubtitle">Sin datos personales</p>
                    <div class="row g-3">
                        <div class="col-12 col-xl-7">
                            <form class="border rounded p-3 bg-white" method="POST">
                                <input type="hidden" name="action" value="actualizar_usuario">
                                <input type="hidden" name="usuario_id" id="modalEditarUsuarioId" value="">
                                <input type="hidden" name="editar_role_id" id="modalEditarRoleIdHidden" value="" disabled>
                                <input type="hidden" name="editar_activo" id="modalEditarActivoHidden" value="1" disabled>

                                <div class="mb-2">
                                    <label class="form-label small mb-1">Username o correo</label>
                                    <input class="form-control form-control-sm" type="text" name="editar_username" id="modalEditarUsername" maxlength="60" required>
                                </div>

                                <div class="mb-2">
                                    <label class="form-label small mb-1">Rol principal</label>
                                    <select class="form-select form-select-sm" name="editar_role_id" id="modalEditarRoleId" required>
                                        <option value="">Selecciona rol</option>
                                        <?php foreach ($roles as $role): ?>
                                            <?php
                                                $roleOptionId = (int)$role['id'];
                                                $roleLabel = (string)$role['codigo'] . ' - ' . (string)$role['nombre'];
                                            ?>
                                            <option value="<?php echo $roleOptionId; ?>">
                                                <?php echo htmlspecialchars($roleLabel); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <small class="text-muted d-none mt-1" id="modalEditarRoleHelp">Tu rol solo puede cambiarlo otro administrador.</small>
                                </div>

                                <div class="mb-2">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="editar_activo" id="modalEditarActivo">
                                        <label class="form-check-label small" for="modalEditarActivo">Usuario activo</label>
                                    </div>
                                </div>

                                <div class="row g-1 mb-2">
                                    <div class="col-12 col-md-4">
                                        <label class="form-label small mb-1">Nombre</label>
                                        <input class="form-control form-control-sm" type="text" name="editar_nombre" id="modalEditarNombre" maxlength="120" required>
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <label class="form-label small mb-1">Apellido paterno</label>
                                        <input class="form-control form-control-sm" type="text" name="editar_apellido_paterno" id="modalEditarApellidoPaterno" maxlength="120">
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <label class="form-label small mb-1">Apellido materno</label>
                                        <input class="form-control form-control-sm" type="text" name="editar_apellido_materno" id="modalEditarApellidoMaterno" maxlength="120">
                                    </div>
                                </div>

                                <div class="row g-1 mb-2">
                                    <div class="col-12 col-md-4">
                                        <label class="form-label small mb-1">CURP</label>
                                        <input class="form-control form-control-sm" type="text" name="editar_curp" id="modalEditarCurp" maxlength="18">
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <label class="form-label small mb-1">Telefono</label>
                                        <input class="form-control form-control-sm" type="text" name="editar_telefono" id="modalEditarTelefono" maxlength="20">
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <label class="form-label small mb-1">Correo</label>
                                        <input class="form-control form-control-sm" type="email" name="editar_correo" id="modalEditarCorreo" maxlength="190">
                                    </div>
                                </div>

                                <button class="btn btn-sm btn-brand w-100" type="submit">Guardar cambios del usuario</button>
                            </form>
                        </div>

                        <div class="col-12 col-xl-5 d-grid gap-3">
                            <form class="border rounded p-3 bg-white" method="POST">
                                <input type="hidden" name="action" value="restablecer_password_temporal">
                                <input type="hidden" name="usuario_id" id="modalResetUsuarioId" value="">

                                <div class="mb-2">
                                    <label class="form-label small mb-1">Nueva password temporal</label>
                                    <input class="form-control form-control-sm" type="password" name="reset_password" id="modalResetPassword" minlength="8" required>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small mb-1">Confirmar password temporal</label>
                                    <input class="form-control form-control-sm" type="password" name="reset_password_confirm" id="modalResetPasswordConfirm" minlength="8" required>
                                </div>
                                <button class="btn btn-sm btn-warning w-100" type="submit">Restablecer password temporal</button>
                            </form>

                            <form class="border rounded p-3 bg-white" method="POST" onsubmit="return confirm('Esta accion eliminara el usuario seleccionado. Deseas continuar?');">
                                <input type="hidden" name="action" value="eliminar_usuario">
                                <input type="hidden" name="usuario_id" id="modalEliminarUsuarioId" value="">
                                <button class="btn btn-sm btn-outline-danger w-100" type="submit" id="modalEliminarUsuarioBtn">Eliminar usuario</button>
                                <small class="text-muted d-none mt-2" id="modalEliminarUsuarioHelp">No puedes eliminar tu propio usuario.</small>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var modalEl = document.getElementById('modalGestionarUsuario');
        if (!modalEl) {
            return;
        }

        var titleEl = document.getElementById('modalGestionarUsuarioTitle');
        var subtitleEl = document.getElementById('modalGestionarUsuarioSubtitle');

        var editarUsuarioIdEl = document.getElementById('modalEditarUsuarioId');
        var resetUsuarioIdEl = document.getElementById('modalResetUsuarioId');
        var eliminarUsuarioIdEl = document.getElementById('modalEliminarUsuarioId');

        var usernameEl = document.getElementById('modalEditarUsername');
        var roleSelectEl = document.getElementById('modalEditarRoleId');
        var roleHiddenEl = document.getElementById('modalEditarRoleIdHidden');
        var roleHelpEl = document.getElementById('modalEditarRoleHelp');

        var activoCheckboxEl = document.getElementById('modalEditarActivo');
        var activoHiddenEl = document.getElementById('modalEditarActivoHidden');

        var nombreEl = document.getElementById('modalEditarNombre');
        var apellidoPaternoEl = document.getElementById('modalEditarApellidoPaterno');
        var apellidoMaternoEl = document.getElementById('modalEditarApellidoMaterno');
        var curpEl = document.getElementById('modalEditarCurp');
        var telefonoEl = document.getElementById('modalEditarTelefono');
        var correoEl = document.getElementById('modalEditarCorreo');

        var resetPasswordEl = document.getElementById('modalResetPassword');
        var resetPasswordConfirmEl = document.getElementById('modalResetPasswordConfirm');

        var eliminarBtnEl = document.getElementById('modalEliminarUsuarioBtn');
        var eliminarHelpEl = document.getElementById('modalEliminarUsuarioHelp');

        modalEl.addEventListener('show.bs.modal', function (event) {
            var trigger = event.relatedTarget;
            if (!trigger) {
                return;
            }

            var userId = trigger.getAttribute('data-user-id') || '';
            var username = trigger.getAttribute('data-username') || '';
            var fullName = trigger.getAttribute('data-full-name') || 'Sin datos personales';
            var roleId = trigger.getAttribute('data-role-id') || '';
            var isActive = trigger.getAttribute('data-is-active') === '1';
            var isCurrentUser = trigger.getAttribute('data-is-current-user') === '1';

            if (titleEl) {
                titleEl.textContent = 'Gestionar usuario: ' + username;
            }
            if (subtitleEl) {
                subtitleEl.textContent = fullName;
            }

            if (editarUsuarioIdEl) {
                editarUsuarioIdEl.value = userId;
            }
            if (resetUsuarioIdEl) {
                resetUsuarioIdEl.value = userId;
            }
            if (eliminarUsuarioIdEl) {
                eliminarUsuarioIdEl.value = userId;
            }

            if (usernameEl) {
                usernameEl.value = username;
            }
            if (roleSelectEl) {
                roleSelectEl.value = roleId;
            }
            if (activoCheckboxEl) {
                activoCheckboxEl.checked = isActive;
            }

            if (nombreEl) {
                nombreEl.value = trigger.getAttribute('data-nombre') || '';
            }
            if (apellidoPaternoEl) {
                apellidoPaternoEl.value = trigger.getAttribute('data-apellido-paterno') || '';
            }
            if (apellidoMaternoEl) {
                apellidoMaternoEl.value = trigger.getAttribute('data-apellido-materno') || '';
            }
            if (curpEl) {
                curpEl.value = trigger.getAttribute('data-curp') || '';
            }
            if (telefonoEl) {
                telefonoEl.value = trigger.getAttribute('data-telefono') || '';
            }
            if (correoEl) {
                correoEl.value = trigger.getAttribute('data-correo') || '';
            }

            if (isCurrentUser) {
                if (roleSelectEl) {
                    roleSelectEl.disabled = true;
                }
                if (roleHiddenEl) {
                    roleHiddenEl.disabled = false;
                    roleHiddenEl.value = roleId;
                }
                if (roleHelpEl) {
                    roleHelpEl.classList.remove('d-none');
                }

                if (activoCheckboxEl) {
                    activoCheckboxEl.checked = true;
                    activoCheckboxEl.disabled = true;
                }
                if (activoHiddenEl) {
                    activoHiddenEl.disabled = false;
                }

                if (eliminarBtnEl) {
                    eliminarBtnEl.disabled = true;
                }
                if (eliminarHelpEl) {
                    eliminarHelpEl.classList.remove('d-none');
                }
            } else {
                if (roleSelectEl) {
                    roleSelectEl.disabled = false;
                }
                if (roleHiddenEl) {
                    roleHiddenEl.disabled = true;
                    roleHiddenEl.value = '';
                }
                if (roleHelpEl) {
                    roleHelpEl.classList.add('d-none');
                }

                if (activoCheckboxEl) {
                    activoCheckboxEl.disabled = false;
                }
                if (activoHiddenEl) {
                    activoHiddenEl.disabled = true;
                }

                if (eliminarBtnEl) {
                    eliminarBtnEl.disabled = false;
                }
                if (eliminarHelpEl) {
                    eliminarHelpEl.classList.add('d-none');
                }
            }

            if (resetPasswordEl) {
                resetPasswordEl.value = '';
            }
            if (resetPasswordConfirmEl) {
                resetPasswordConfirmEl.value = '';
            }
        });
    });
    </script>

    <div class="card card-institucional mt-3 reveal">
        <div class="card-header">Navegacion de administracion</div>
        <div class="card-body">
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-outline-brand" href="/dev/modulos/administracion/index.php">Panel administracion</a>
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
    'pageTitle' => 'Administracion de Usuarios',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'administracion',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio', 'url' => '/dev/index.php'],
        ['label' => 'Administracion', 'url' => '/dev/modulos/administracion/index.php'],
        ['label' => 'Usuarios'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
