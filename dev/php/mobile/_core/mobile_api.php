<?php
declare(strict_types=1);

require_once __DIR__ . '/../../_core/api_response.php';
require_once __DIR__ . '/../../../app/Core/Auth.php';

if (!function_exists('mobile_bootstrap')) {
    function mobile_bootstrap(): void
    {
        api_set_headers();

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
    }
}

if (!function_exists('mobile_require_method')) {
    function mobile_require_method(string $method): void
    {
        $currentMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($currentMethod === strtoupper($method)) {
            return;
        }

        api_error('Metodo no permitido.', 405, 'METHOD_NOT_ALLOWED', [
            'expected' => strtoupper($method),
            'received' => $currentMethod,
        ]);
        exit;
    }
}

if (!function_exists('mobile_read_json_body')) {
    function mobile_read_json_body(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }

        return $decoded;
    }
}

if (!function_exists('mobile_require_authenticated_user')) {
    function mobile_require_authenticated_user(): array
    {
        $user = auth_current_user();
        if (is_array($user)) {
            return $user;
        }

        api_error('Sesion no valida o expirada.', 401, 'AUTH_REQUIRED');
        exit;
    }
}

if (!function_exists('mobile_role_for_user')) {
    function mobile_role_for_user(array $user): ?string
    {
        $role = strtoupper(trim((string)($user['role'] ?? '')));

        return match ($role) {
            'DOCENTE' => 'docente',
            'ALUMNO' => 'alumno',
            'ORIENTACION_EDUCATIVA', 'ADMIN', 'CONTROL_ESCOLAR' => 'orientacion',
            default => null,
        };
    }
}

if (!function_exists('mobile_require_mobile_role')) {
    function mobile_require_mobile_role(array $allowedRoles, ?array $user = null): array
    {
        $user = $user ?? mobile_require_authenticated_user();
        $mobileRole = mobile_role_for_user($user);

        if ($mobileRole === null) {
            api_error('Tu rol no esta habilitado en la app movil.', 403, 'ROLE_UNSUPPORTED');
            exit;
        }

        if (in_array($mobileRole, $allowedRoles, true)) {
            return [
                'user' => $user,
                'mobile_role' => $mobileRole,
            ];
        }

        api_error('No tienes permisos para consultar este modulo.', 403, 'ROLE_FORBIDDEN', [
            'required_roles' => $allowedRoles,
            'current_role' => $mobileRole,
        ]);
        exit;
    }
}

if (!function_exists('mobile_build_user_payload')) {
    function mobile_build_user_payload(array $user, ?string $mobileRole = null): array
    {
        $resolvedMobileRole = $mobileRole ?? mobile_role_for_user($user);

        return [
            'id' => isset($user['id']) && is_numeric($user['id']) ? (int)$user['id'] : null,
            'username' => (string)($user['username'] ?? ''),
            'name' => (string)($user['name'] ?? ''),
            'role' => (string)($user['role'] ?? ''),
            'role_name' => (string)($user['role_name'] ?? ''),
            'mobile_role' => $resolvedMobileRole,
            'persona_id' => isset($user['persona_id']) && $user['persona_id'] !== null ? (int)$user['persona_id'] : null,
            'alumno_id' => isset($user['alumno_id']) && $user['alumno_id'] !== null ? (int)$user['alumno_id'] : null,
            'curp' => (string)($user['curp'] ?? ''),
            'no_control' => (string)($user['no_control'] ?? ''),
            'must_change_password' => !empty($user['must_change_password']),
        ];
    }
}

if (!function_exists('mobile_normalize_date')) {
    function mobile_normalize_date(string $value): ?string
    {
        $value = trim($value);
        if ($value === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = DateTime::createFromFormat('Y-m-d', $value);
        if (!($date instanceof DateTime) || $date->format('Y-m-d') !== $value) {
            return null;
        }

        return $value;
    }
}

if (!function_exists('mobile_resolve_periodo_vigente_id')) {
    function mobile_resolve_periodo_vigente_id(mysqli $db): ?int
    {
        $stmt = $db->prepare(
            'SELECT id
             FROM periodos_escolares
             WHERE CURDATE() BETWEEN fecha_inicio AND fecha_fin
             ORDER BY fecha_inicio DESC, id DESC
             LIMIT 1'
        );

        if ($stmt) {
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result ? $result->fetch_assoc() : null;
            $stmt->close();

            if (is_array($row) && isset($row['id'])) {
                $periodoId = (int)$row['id'];
                if ($periodoId > 0) {
                    return $periodoId;
                }
            }
        }

        $result = $db->query('SELECT id FROM periodos_escolares ORDER BY fecha_fin DESC, id DESC LIMIT 1');
        $row = $result ? $result->fetch_assoc() : null;
        if (!is_array($row) || !isset($row['id'])) {
            return null;
        }

        $periodoId = (int)$row['id'];
        return $periodoId > 0 ? $periodoId : null;
    }
}
