<?php
/** @var string $basePath */
/** @var string $activeMenu */
/** @var array<int,array<string,string>> $menu */
/** @var array<int,array<string,mixed>> $moduleMenu */
/** @var string|null $brandLogoUrl */
/** @var string $homeUrl */
?>
<a class="sidebar-brand" href="<?php echo htmlspecialchars($basePath . $homeUrl); ?>">
    <?php if (!empty($brandLogoUrl)): ?>
        <img src="<?php echo htmlspecialchars((string)$brandLogoUrl); ?>" alt="Logo institucional" class="brand-logo">
    <?php else: ?>
        <div class="brand-mark">CB</div>
    <?php endif; ?>
    <div>
        <p class="brand-title">ERP CBTIS 242</p>
        <p class="brand-subtitle">Plantilla institucional</p>
    </div>
</a>

<div class="sidebar-scroll">
    <nav class="sidebar-nav">
        <?php foreach ($menu as $item): ?>
            <?php
                $key = $item['key'] ?? '';
                $href = $item['href'] ?? '/';
                $icon = $item['icon'] ?? 'bi-grid';
                $label = $item['label'] ?? 'Modulo';
                $isVinculacionContext = ($key === 'vinculacion' && strpos($activeMenu, 'vinc_') === 0);
                $isActive = ($activeMenu === $key) || $isVinculacionContext;
            ?>
            <a class="nav-entry <?php echo $isActive ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($basePath . $href); ?>">
                <i class="bi <?php echo htmlspecialchars($icon); ?>"></i>
                <span><?php echo htmlspecialchars($label); ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <?php if (!empty($moduleMenu)): ?>
        <div class="sidebar-divider"></div>
        <nav class="sidebar-subnav">
            <?php foreach ($moduleMenu as $section): ?>
                <?php
                    $sectionTitle = isset($section['section']) ? (string)$section['section'] : '';
                    $items = is_array($section['items'] ?? null) ? $section['items'] : [];
                    if ($items === []) {
                        continue;
                    }
                ?>
                <?php if ($sectionTitle !== ''): ?>
                    <p class="sidebar-section-title"><?php echo htmlspecialchars($sectionTitle); ?></p>
                <?php endif; ?>
                <?php foreach ($items as $subItem): ?>
                    <?php
                        $subKey = isset($subItem['key']) ? (string)$subItem['key'] : '';
                        $subHref = isset($subItem['href']) ? (string)$subItem['href'] : '/';
                        $subIcon = isset($subItem['icon']) ? (string)$subItem['icon'] : 'bi-dot';
                        $subLabel = isset($subItem['label']) ? (string)$subItem['label'] : 'Vista';
                        $subActive = ($activeMenu === $subKey);
                    ?>
                    <a class="nav-entry nav-entry-sub <?php echo $subActive ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($basePath . $subHref); ?>">
                        <i class="bi <?php echo htmlspecialchars($subIcon); ?>"></i>
                        <span><?php echo htmlspecialchars($subLabel); ?></span>
                    </a>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
</div>

<div class="sidebar-footer">
    <small>Version 1.0</small>
</div>
