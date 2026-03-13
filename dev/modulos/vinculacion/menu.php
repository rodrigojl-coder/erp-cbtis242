<?php
declare(strict_types=1);

if (!function_exists('vinculacion_module_menu')) {
    /**
     * Submenu contextual para organizar Vinculacion por bloques funcionales.
     *
     * @return array<int,array<string,mixed>>
     */
    function vinculacion_module_menu(): array
    {
        return [
            [
                'section' => 'General',
                'items' => [
                    [
                        'key' => 'vinc_panel',
                        'label' => 'Panel',
                        'href' => '/modulos/vinculacion/index.php',
                        'icon' => 'bi-speedometer2',
                    ],
                    [
                        'key' => 'vinc_dependencias',
                        'label' => 'Dependencias',
                        'href' => '/modulos/vinculacion/dependencias.php',
                        'icon' => 'bi-buildings-fill',
                    ],
                ],
            ],
            [
                'section' => 'Servicio Social',
                'items' => [
                    [
                        'key' => 'vinc_servicio_social',
                        'label' => 'Vista SS',
                        'href' => '/modulos/vinculacion/servicio_social.php',
                        'icon' => 'bi-journal-text',
                    ],
                    [
                        'key' => 'vinc_servicio_social_periodo',
                        'label' => 'Periodo SS',
                        'href' => '/modulos/vinculacion/periodo_servicio_social.php',
                        'icon' => 'bi-calendar-range-fill',
                    ],
                ],
            ],
            [
                'section' => 'Practicas Profesionales',
                'items' => [
                    [
                        'key' => 'vinc_practicas',
                        'label' => 'Vista PP',
                        'href' => '/modulos/vinculacion/practicas_profesionales.php',
                        'icon' => 'bi-briefcase-fill',
                    ],
                    [
                        'key' => 'vinc_practicas_periodo',
                        'label' => 'Periodo PP',
                        'href' => '/modulos/vinculacion/periodo_practicas.php',
                        'icon' => 'bi-calendar-range-fill',
                    ],
                ],
            ],
        ];
    }
}
