<?php
declare(strict_types=1);

if (!function_exists('auth_start_session')) {
    function auth_start_session(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }
}

if (!function_exists('auth_current_user')) {
    function auth_current_user(): ?array
    {
        auth_start_session();
        $user = $_SESSION['dev_auth_user'] ?? null;
        return is_array($user) ? $user : null;
    }
}

if (!function_exists('auth_is_logged_in')) {
    function auth_is_logged_in(): bool
    {
        return auth_current_user() !== null;
    }
}

if (!function_exists('auth_home_path_for_user')) {
    function auth_home_path_for_user(?array $user = null): string
    {
        $user = $user ?? auth_current_user();
        if (!is_array($user)) {
            return '/index.php';
        }

        $role = (string)($user['role'] ?? '');
        if ($role === 'ALUMNO') {
            return '/modulos/alumno/portal.php';
        }

        if ($role === 'DOCENTE') {
            return '/modulos/docentes/index.php';
        }

        if ($role === 'VINCULACION') {
            return '/modulos/vinculacion/index.php';
        }

        return '/index.php';
    }
}

if (!function_exists('auth_base_menu')) {
    function auth_base_menu(): array
    {
        return [
            [
                'key' => 'dashboard',
                'label' => 'Dashboard',
                'href' => '/index.php',
                'icon' => 'bi-grid-1x2-fill',
                'roles' => ['ADMIN', 'CONTROL_ESCOLAR', 'ORIENTACION_EDUCATIVA'],
            ],
            [
                'key' => 'administracion',
                'label' => 'Administracion',
                'href' => '/modulos/administracion/index.php',
                'icon' => 'bi-shield-lock-fill',
                'roles' => ['ADMIN'],
            ],
            [
                'key' => 'escolares',
                'label' => 'Escolares',
                'href' => '/modulos/escolares/index.php',
                'icon' => 'bi-journal-bookmark-fill',
                'roles' => ['ADMIN', 'CONTROL_ESCOLAR'],
            ],
            [
                'key' => 'docentes',
                'label' => 'Docentes',
                'href' => '/modulos/docentes/index.php',
                'icon' => 'bi-person-workspace',
                'roles' => ['ADMIN', 'CONTROL_ESCOLAR', 'DOCENTE'],
            ],
            [
                'key' => 'analisis_ee',
                'label' => 'Analisis EE',
                'href' => '/modulos/administracion/analisisee.php',
                'icon' => 'bi-bar-chart-line-fill',
                'roles' => ['DOCENTE'],
            ],
            [
                'key' => 'panorama_grupo',
                'label' => 'Panorama grupo',
                'href' => '/modulos/docentes/panorama.php',
                'icon' => 'bi-people-fill',
                'roles' => ['DOCENTE'],
            ],
            [
                'key' => 'aspirantes',
                'label' => 'Aspirantes',
                'href' => '/modulos/aspirantes/index.php',
                'icon' => 'bi-person-vcard-fill',
                'roles' => ['ADMIN', 'CONTROL_ESCOLAR', 'ORIENTACION_EDUCATIVA'],
            ],
            [
                'key' => 'alumnos',
                'label' => 'Alumnos',
                'href' => '/modulos/alumnos/index.php',
                'icon' => 'bi-mortarboard-fill',
                'roles' => ['ADMIN', 'CONTROL_ESCOLAR', 'ORIENTACION_EDUCATIVA'],
            ],
            [
                'key' => 'orientacion',
                'label' => 'Orientacion',
                'href' => '/modulos/orientacion/index.php',
                'icon' => 'bi-clipboard2-heart-fill',
                'roles' => ['ADMIN', 'ORIENTACION_EDUCATIVA'],
            ],
            [
                'key' => 'vinculacion',
                'label' => 'Vinculacion',
                'href' => '/modulos/vinculacion/index.php',
                'icon' => 'bi-briefcase-fill',
                'roles' => ['ADMIN', 'CONTROL_ESCOLAR', 'VINCULACION'],
            ],
            [
                'key' => 'alumno_portal',
                'label' => 'Mi panel',
                'href' => '/modulos/alumno/portal.php',
                'icon' => 'bi-house-door-fill',
                'roles' => ['ALUMNO'],
            ],
            [
                'key' => 'mi_calificaciones',
                'label' => 'Mis calificaciones',
                'href' => '/modulos/alumno/calificaciones.php',
                'icon' => 'bi-journal-check',
                'roles' => ['ALUMNO'],
            ],
            [
                'key' => 'mi_inasistencias',
                'label' => 'Mis inasistencias',
                'href' => '/modulos/alumno/inasistencias.php',
                'icon' => 'bi-calendar-x-fill',
                'roles' => ['ALUMNO'],
            ],
            [
                'key' => 'mi_permisos',
                'label' => 'Permisos inasistencia',
                'href' => '/modulos/alumno/permisos.php',
                'icon' => 'bi-calendar2-check-fill',
                'roles' => ['ALUMNO'],
            ],
            [
                'key' => 'mi_incidencias',
                'label' => 'Mis incidencias',
                'href' => '/modulos/alumno/incidencias.php',
                'icon' => 'bi-clipboard2-pulse-fill',
                'roles' => ['ALUMNO'],
            ],
            [
                'key' => 'mi_perfil',
                'label' => 'Mi perfil',
                'href' => '/modulos/alumno/perfil.php',
                'icon' => 'bi-person-lines-fill',
                'roles' => ['ALUMNO'],
            ],
            [
                'key' => 'mi_vinculacion',
                'label' => 'Mi vinculacion',
                'href' => '/modulos/alumno/vinculacion.php',
                'icon' => 'bi-link-45deg',
                'roles' => ['ALUMNO'],
            ],
            [
                'key' => 'mi_servicio_social',
                'label' => 'Mi servicio social',
                'href' => '/modulos/alumno/servicio_social.php',
                'icon' => 'bi-file-earmark-text-fill',
                'roles' => ['ALUMNO'],
            ],
            [
                'key' => 'mi_practicas',
                'label' => 'Mis practicas',
                'href' => '/modulos/alumno/practicas.php',
                'icon' => 'bi-file-earmark-medical-fill',
                'roles' => ['ALUMNO'],
            ],
        ];
    }
}

if (!function_exists('auth_can_access_module')) {
    function auth_can_access_module(string $moduleKey, ?array $user = null): bool
    {
        $user = $user ?? auth_current_user();
        if ($user === null) {
            return false;
        }

        $isSuperRole = !empty($user['is_superrole']);
        if ($isSuperRole) {
            return true;
        }

        $role = (string)($user['role'] ?? '');

        foreach (auth_base_menu() as $item) {
            if (($item['key'] ?? '') !== $moduleKey) {
                continue;
            }

            $roles = is_array($item['roles'] ?? null) ? $item['roles'] : [];
            return in_array($role, $roles, true);
        }

        return false;
    }
}

if (!function_exists('auth_menu_for_user')) {
    function auth_menu_for_user(string $basePath = '/dev', ?array $user = null): array
    {
        $user = $user ?? auth_current_user();
        if ($user === null) {
            return [];
        }

        $isSuperRole = !empty($user['is_superrole']);
        $role = (string)($user['role'] ?? '');

        $menu = [];
        foreach (auth_base_menu() as $item) {
            $roles = is_array($item['roles'] ?? null) ? $item['roles'] : [];

            $isAlumnoOnly = (count($roles) === 1 && (string)($roles[0] ?? '') === 'ALUMNO');
            if ($isAlumnoOnly && $role !== 'ALUMNO') {
                continue;
            }

            if (!$isSuperRole && !in_array($role, $roles, true)) {
                continue;
            }

            $menu[] = [
                'key' => (string)($item['key'] ?? ''),
                'label' => (string)($item['label'] ?? 'Modulo'),
                'href' => (string)($item['href'] ?? '/'),
                'icon' => (string)($item['icon'] ?? 'bi-grid'),
            ];
        }

        return $menu;
    }
}

if (!function_exists('auth_require_login')) {
    function auth_require_login(string $basePath = '/dev'): void
    {
        if (auth_is_logged_in()) {
            return;
        }

        header('Location: ' . rtrim($basePath, '/') . '/login.php');
        exit;
    }
}

if (!function_exists('auth_require_module_access')) {
    function auth_require_module_access(string $moduleKey, string $basePath = '/dev'): void
    {
        $user = auth_current_user();
        if ($user !== null && auth_can_access_module($moduleKey, $user)) {
            return;
        }

        header('Location: ' . rtrim($basePath, '/') . '/index.php?denied=1');
        exit;
    }
}

if (!function_exists('auth_build_display_name')) {
    function auth_build_display_name(array $row): string
    {
        $displayName = trim(implode(' ', array_filter([
            (string)($row['nombre'] ?? ''),
            (string)($row['apellido_paterno'] ?? ''),
            (string)($row['apellido_materno'] ?? ''),
        ])));

        if ($displayName !== '') {
            return $displayName;
        }

        if (!empty($row['username'])) {
            return (string)$row['username'];
        }

        if (!empty($row['curp'])) {
            return (string)$row['curp'];
        }

        return 'Alumno';
    }
}

if (!function_exists('auth_student_login')) {
    function auth_student_login(mysqli $db, string $curp, string $noControl): array
    {
        $curp = strtoupper(trim($curp));
        $noControl = trim($noControl);

        if ($curp === '' || $noControl === '') {
            return [
                'ok' => false,
                'message' => 'Credenciales invalidas',
            ];
        }

        $sql = 'SELECT
                    a.id AS alumno_id,
                    a.persona_id,
                    a.no_control,
                    a.estatus_actual,
                    a.activo AS alumno_activo,
                    p.curp,
                    p.nombre,
                    p.apellido_paterno,
                    p.apellido_materno
                FROM alumnos a
                INNER JOIN personas p ON p.id = a.persona_id
                WHERE UPPER(p.curp) = ?
                  AND a.no_control = ?
                LIMIT 1';

        $stmt = $db->prepare($sql);
        if (!$stmt) {
            return [
                'ok' => false,
                'message' => 'No se pudo procesar el inicio de sesion',
            ];
        }

        $stmt->bind_param('ss', $curp, $noControl);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result ? $result->fetch_assoc() : null;
        $stmt->close();

        if (!is_array($row)) {
            return [
                'ok' => false,
                'message' => 'Credenciales invalidas',
            ];
        }

        if ((int)($row['alumno_activo'] ?? 0) !== 1) {
            return [
                'ok' => false,
                'message' => 'Alumno inactivo',
            ];
        }

        auth_start_session();
        session_regenerate_id(true);

        $_SESSION['dev_auth_user'] = [
            'id' => (int)$row['alumno_id'],
            'username' => (string)($row['curp'] ?? $curp),
            'name' => auth_build_display_name($row),
            'role' => 'ALUMNO',
            'role_name' => 'Alumno',
            'is_superrole' => false,
            'must_change_password' => false,
            'persona_id' => (int)$row['persona_id'],
            'alumno_id' => (int)$row['alumno_id'],
            'curp' => (string)($row['curp'] ?? $curp),
            'no_control' => (string)($row['no_control'] ?? ''),
            'auth_type' => 'alumno_curp_no_control',
        ];

        return [
            'ok' => true,
            'message' => 'Login correcto',
            'user' => $_SESSION['dev_auth_user'],
        ];
    }
}

if (!function_exists('auth_login')) {
    function auth_login(mysqli $db, string $username, string $password): array
    {
        $username = trim($username);

        if ($username === '' || $password === '') {
            return [
                'ok' => false,
                'message' => 'Usuario y password son obligatorios',
            ];
        }

        $sql = 'SELECT
                    u.id AS usuario_id,
                    u.persona_id,
                    u.username,
                    u.password_hash,
                    u.activo,
                    u.must_change_password,
                    p.curp,
                    p.nombre,
                    p.apellido_paterno,
                    p.apellido_materno,
                    r.codigo AS rol_codigo,
                    r.nombre AS rol_nombre,
                    r.es_superrol,
                    a.id AS alumno_id,
                    a.no_control,
                    a.activo AS alumno_activo,
                    a.estatus_actual AS alumno_estatus
                FROM usuarios u
                LEFT JOIN personas p ON p.id = u.persona_id
                LEFT JOIN alumnos a ON a.persona_id = u.persona_id
                LEFT JOIN usuarios_roles ur ON ur.usuario_id = u.id
                LEFT JOIN roles r ON r.id = ur.rol_id AND r.activo = 1
                WHERE u.username = ?
                ORDER BY r.es_superrol DESC, (r.codigo = "ADMIN") DESC, r.id ASC
                LIMIT 1';

        $stmt = $db->prepare($sql);
        if (!$stmt) {
            return [
                'ok' => false,
                'message' => 'No se pudo procesar el inicio de sesion',
            ];
        }

        $stmt->bind_param('s', $username);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();

        if (!$row) {
            return auth_student_login($db, $username, $password);
        }

        if ((int)$row['activo'] !== 1) {
            return [
                'ok' => false,
                'message' => 'Usuario inactivo',
            ];
        }

        if (empty($row['rol_codigo'])) {
            return [
                'ok' => false,
                'message' => 'El usuario no tiene rol asignado',
            ];
        }

        $isAlumnoRole = ((string)$row['rol_codigo'] === 'ALUMNO');
        $passwordOk = password_verify($password, (string)$row['password_hash']);

        if (!$passwordOk && $isAlumnoRole && !empty($row['no_control'])) {
            $passwordOk = hash_equals((string)$row['no_control'], $password);
        }

        if (!$passwordOk) {
            return [
                'ok' => false,
                'message' => 'Credenciales invalidas',
            ];
        }

        if ($isAlumnoRole && (int)($row['alumno_activo'] ?? 0) !== 1) {
            return [
                'ok' => false,
                'message' => 'Alumno inactivo',
            ];
        }

        auth_start_session();
        session_regenerate_id(true);

        $_SESSION['dev_auth_user'] = [
            'id' => (int)$row['usuario_id'],
            'username' => (string)$row['username'],
            'name' => auth_build_display_name($row),
            'role' => (string)$row['rol_codigo'],
            'role_name' => (string)($row['rol_nombre'] ?? $row['rol_codigo']),
            'is_superrole' => ((int)($row['es_superrol'] ?? 0)) === 1,
            'must_change_password' => ((int)($row['must_change_password'] ?? 0)) === 1,
            'persona_id' => isset($row['persona_id']) ? (int)$row['persona_id'] : null,
            'alumno_id' => isset($row['alumno_id']) && $row['alumno_id'] !== null ? (int)$row['alumno_id'] : null,
            'curp' => (string)($row['curp'] ?? ''),
            'no_control' => (string)($row['no_control'] ?? ''),
            'auth_type' => 'usuario',
        ];

        $usuarioId = (int)$row['usuario_id'];
        $update = $db->prepare('UPDATE usuarios SET ultimo_acceso = NOW() WHERE id = ?');
        $update->bind_param('i', $usuarioId);
        $update->execute();
        $update->close();

        return [
            'ok' => true,
            'message' => 'Login correcto',
            'user' => $_SESSION['dev_auth_user'],
        ];
    }
}

if (!function_exists('auth_logout')) {
    function auth_logout(): void
    {
        auth_start_session();
        unset($_SESSION['dev_auth_user']);
        session_regenerate_id(true);
    }
}
