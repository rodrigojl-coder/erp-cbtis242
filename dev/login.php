<?php
declare(strict_types=1);

require_once __DIR__ . '/app/Core/Auth.php';
require_once __DIR__ . '/conexion.php';

auth_start_session();

if (auth_is_logged_in()) {
    $redirectPath = auth_home_path_for_user(auth_current_user());
    header('Location: /dev' . $redirectPath);
    exit;
}

$errorMessage = null;
$usernameInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usernameInput = trim((string)($_POST['username'] ?? ''));
    $passwordInput = (string)($_POST['password'] ?? '');

    $result = auth_login($link, $usernameInput, $passwordInput);
    if (!empty($result['ok'])) {
        $redirectPath = auth_home_path_for_user(is_array($result['user'] ?? null) ? $result['user'] : null);
        header('Location: /dev' . $redirectPath);
        exit;
    }

    $errorMessage = (string)($result['message'] ?? 'No se pudo iniciar sesion');
}

$logoFile = __DIR__ . '/assets/img/logo.png';
$logoUrl = is_file($logoFile) ? '/dev/assets/img/logo.png' : null;
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login | CBTIS 242</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="/dev/assets/css/institucional.css" rel="stylesheet">
</head>
<body>
    <div class="app-bg-layer"></div>

    <main class="auth-page">
        <section class="auth-card">
            <header class="auth-header">
                <?php if ($logoUrl !== null): ?>
                    <img src="<?php echo htmlspecialchars($logoUrl); ?>" alt="CBTIS 242" class="auth-logo">
                <?php else: ?>
                    <div class="brand-mark">CB</div>
                <?php endif; ?>
                <div>
                    <h1 class="auth-title">CBTIS 242</h1>
                    <p class="auth-subtitle">Acceso institucional</p>
                </div>
            </header>

            <?php if ($errorMessage !== null): ?>
                <div class="alert alert-danger py-2"><?php echo htmlspecialchars($errorMessage); ?></div>
            <?php endif; ?>

            <form method="POST" class="auth-form">
                <div>
                    <label class="form-label">Usuario o CURP</label>
                    <input class="form-control" type="text" name="username" value="<?php echo htmlspecialchars($usernameInput); ?>" required>
                </div>

                <div>
                    <label class="form-label">Password o No. de control</label>
                    <input class="form-control" type="password" name="password" required>
                </div>

                <button class="btn btn-brand w-100" type="submit">Entrar</button>
            </form>

            <p class="auth-hint">Administrativo: usuario + password del sistema.</p>
            <p class="auth-hint">Alumno: usuario = <strong>CURP</strong>, password = <strong>No. de control</strong>.</p>
        </section>
    </main>
</body>
</html>
