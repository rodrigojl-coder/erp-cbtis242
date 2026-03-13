<?php
/** @var array<string,string> $currentUser */
/** @var array<int,array<string,string>> $breadcrumbs */
/** @var string $basePath */
/** @var string $logoutUrl */
?>
<header class="topbar">
    <div class="topbar-left">
        <button id="btnSidebarToggle" class="btn btn-outline-light btn-sm d-lg-none" type="button">
            <i class="bi bi-list"></i>
        </button>

        <?php if (!empty($breadcrumbs)): ?>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb custom-breadcrumb mb-0">
                    <?php foreach ($breadcrumbs as $crumb): ?>
                        <li class="breadcrumb-item"><?php echo htmlspecialchars($crumb['label'] ?? ''); ?></li>
                    <?php endforeach; ?>
                </ol>
            </nav>
        <?php else: ?>
            <p class="topbar-title mb-0">Panel institucional</p>
        <?php endif; ?>
    </div>

    <div class="topbar-right">
        <span class="role-badge"><?php echo htmlspecialchars($currentUser['role'] ?? 'ROL'); ?></span>
        <span class="user-name"><?php echo htmlspecialchars($currentUser['name'] ?? 'Usuario'); ?></span>
        <a class="btn btn-outline-light btn-sm" href="<?php echo htmlspecialchars($basePath . $logoutUrl); ?>">
            <i class="bi bi-box-arrow-right me-1"></i> Salir
        </a>
    </div>
</header>
