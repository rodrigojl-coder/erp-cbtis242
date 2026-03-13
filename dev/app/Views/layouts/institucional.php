<?php
/** @var string $pageTitle */
/** @var string $basePath */
/** @var string $activeMenu */
/** @var string $contentHtml */
/** @var array<int,array<string,string>> $menu */
/** @var array<int,array<string,string>> $breadcrumbs */
/** @var array<string,string> $currentUser */
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo htmlspecialchars($pageTitle); ?> | ERP CBTIS 242</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?php echo htmlspecialchars($basePath . '/assets/css/institucional.css'); ?>" rel="stylesheet">
</head>
<body>
    <div class="app-bg-layer"></div>

    <div class="app-shell">
        <aside id="appSidebar" class="app-sidebar">
            <?php require __DIR__ . '/../partials/sidebar.php'; ?>
        </aside>

        <div class="app-main">
            <?php require __DIR__ . '/../partials/topbar.php'; ?>

            <main class="app-content container-fluid py-4">
                <?php echo $contentHtml; ?>
            </main>

            <footer class="app-footer">
                <span>CBTIS 242 - ERP Institucional</span>
                <span>Diseño unificado</span>
            </footer>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="<?php echo htmlspecialchars($basePath . '/assets/js/app.js'); ?>"></script>
</body>
</html>
