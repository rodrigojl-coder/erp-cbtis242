<?php
declare(strict_types=1);

require_once __DIR__ . '/../_core/mobile_api.php';

mobile_bootstrap();
mobile_require_method('POST');

if (auth_is_logged_in()) {
    auth_logout();
}

api_success([], 'Sesion cerrada.');
