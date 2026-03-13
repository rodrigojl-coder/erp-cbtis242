<?php
declare(strict_types=1);

if (!function_exists('resolve_brand_logo_url')) {
    function resolve_brand_logo_url(string $basePath): ?string
    {
        $imgDir = __DIR__ . '/../../assets/img';
        if (!is_dir($imgDir)) {
            return null;
        }

        $candidates = ['logo.svg', 'logo.png', 'logo.webp', 'logo.jpg', 'logo.jpeg'];
        foreach ($candidates as $file) {
            if (is_file($imgDir . '/' . $file)) {
                return rtrim($basePath, '/') . '/assets/img/' . $file;
            }
        }

        $files = scandir($imgDir);
        if (!is_array($files)) {
            return null;
        }

        foreach ($files as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }

            if (preg_match('/\.(png|jpg|jpeg|svg|webp)$/i', $file) === 1) {
                return rtrim($basePath, '/') . '/assets/img/' . $file;
            }
        }

        return null;
    }
}

if (!function_exists('render_app_layout')) {
    /**
     * Renderiza la plantilla institucional para todos los modulos.
     */
    function render_app_layout(array $config): void
    {
        $pageTitle = (string)($config['pageTitle'] ?? 'ERP CBTIS 242');
        $basePath = rtrim((string)($config['basePath'] ?? '/dev'), '/');
        $activeMenu = (string)($config['activeMenu'] ?? 'dashboard');
        $contentHtml = (string)($config['contentHtml'] ?? '');
        $menu = is_array($config['menu'] ?? null) ? $config['menu'] : [];
        $moduleMenu = is_array($config['moduleMenu'] ?? null) ? $config['moduleMenu'] : [];
        $breadcrumbs = is_array($config['breadcrumbs'] ?? null) ? $config['breadcrumbs'] : [];
        $homeUrl = (string)($config['homeUrl'] ?? '/index.php');
        $logoutUrl = (string)($config['logoutUrl'] ?? '/logout.php');
        $brandLogoUrl = $config['brandLogoUrl'] ?? resolve_brand_logo_url($basePath);

        $currentUser = $config['currentUser'] ?? [
            'name' => 'Usuario Demo',
            'role' => 'ADMIN',
        ];

        if (!is_array($currentUser)) {
            $currentUser = [
                'name' => 'Usuario Demo',
                'role' => 'ADMIN',
            ];
        }

        require __DIR__ . '/../Views/layouts/institucional.php';
    }
}
