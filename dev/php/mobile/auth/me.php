<?php
declare(strict_types=1);

require_once __DIR__ . '/../_core/mobile_api.php';

mobile_bootstrap();
mobile_require_method('GET');

$user = mobile_require_authenticated_user();
$mobileRole = mobile_role_for_user($user);

if ($mobileRole === null) {
    api_error('Tu rol no esta habilitado en la app movil.', 403, 'ROLE_UNSUPPORTED');
    exit;
}

api_success([
    'user' => mobile_build_user_payload($user, $mobileRole),
], 'Sesion activa.');
