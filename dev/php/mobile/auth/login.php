<?php
declare(strict_types=1);

require_once __DIR__ . '/../_core/mobile_api.php';
require_once __DIR__ . '/../../../conexion.php';

mobile_bootstrap();
mobile_require_method('POST');

$payload = mobile_read_json_body();
$username = trim((string)($payload['username'] ?? ''));
$password = trim((string)($payload['password'] ?? ''));

if ($username === '' || $password === '') {
    api_error('Captura usuario y password.', 422, 'INVALID_CREDENTIALS');
    exit;
}

$loginResult = auth_login($link, $username, $password);
if (!((bool)($loginResult['ok'] ?? false))) {
    api_error((string)($loginResult['message'] ?? 'No fue posible iniciar sesion.'), 401, 'AUTH_FAILED');
    exit;
}

$user = $loginResult['user'] ?? auth_current_user();
if (!is_array($user)) {
    api_error('No fue posible obtener la sesion del usuario.', 500, 'AUTH_SESSION_ERROR');
    exit;
}

$mobileRole = mobile_role_for_user($user);
if ($mobileRole === null) {
    auth_logout();
    api_error('Tu rol no esta habilitado en la app movil.', 403, 'ROLE_UNSUPPORTED');
    exit;
}

api_success([
    'user' => mobile_build_user_payload($user, $mobileRole),
], (string)($loginResult['message'] ?? 'Login correcto'));
