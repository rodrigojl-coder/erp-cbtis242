<?php
declare(strict_types=1);

require_once __DIR__ . '/app/Core/Auth.php';

auth_logout();

header('Location: /dev/login.php');
exit;
