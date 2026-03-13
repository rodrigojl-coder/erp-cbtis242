<?php
declare(strict_types=1);

if (!function_exists('periodo_resolver_vigente')) {
    function periodo_resolver_vigente(mysqli $db): ?array
    {
        static $loaded = false;
        static $cached = null;

        if ($loaded) {
            return is_array($cached) ? $cached : null;
        }
        $loaded = true;

        $tableCheck = $db->query('SHOW TABLES LIKE "periodos_escolares"');
        if (!$tableCheck || (int)$tableCheck->num_rows === 0) {
            return null;
        }

        $queries = [
            'SELECT id, clave, nombre, estado, fecha_inicio, fecha_fin
             FROM periodos_escolares
             ORDER BY
                CASE
                    WHEN UPPER(TRIM(COALESCE(estado, ""))) = "ACTIVO" THEN 0
                    WHEN CURDATE() BETWEEN COALESCE(fecha_inicio, CURDATE()) AND COALESCE(fecha_fin, CURDATE()) THEN 1
                    ELSE 2
                END ASC,
                fecha_inicio DESC,
                id DESC
             LIMIT 1',
            'SELECT id, clave, nombre, estado, fecha_inicio, fecha_fin
             FROM periodos_escolares
             ORDER BY fecha_inicio DESC, id DESC
             LIMIT 1',
            'SELECT id, clave, nombre, estado, NULL AS fecha_inicio, NULL AS fecha_fin
             FROM periodos_escolares
             ORDER BY id DESC
             LIMIT 1',
        ];

        foreach ($queries as $sql) {
            $result = $db->query($sql);
            if (!$result) {
                continue;
            }

            $row = $result->fetch_assoc();
            if (!is_array($row)) {
                continue;
            }

            $periodoId = (int)($row['id'] ?? 0);
            if ($periodoId <= 0) {
                continue;
            }

            $cached = $row;
            return $cached;
        }

        return null;
    }
}

if (!function_exists('periodo_id_vigente')) {
    function periodo_id_vigente(mysqli $db, int $fallback = 0): int
    {
        $row = periodo_resolver_vigente($db);
        if (!is_array($row)) {
            return $fallback;
        }

        $periodoId = (int)($row['id'] ?? 0);
        return $periodoId > 0 ? $periodoId : $fallback;
    }
}

if (!function_exists('periodo_clave_vigente')) {
    function periodo_clave_vigente(mysqli $db, string $fallback = ''): string
    {
        $row = periodo_resolver_vigente($db);
        if (!is_array($row)) {
            return $fallback;
        }

        $clave = trim((string)($row['clave'] ?? ''));
        return $clave !== '' ? $clave : $fallback;
    }
}

if (!function_exists('periodo_match_option_from_list')) {
    function periodo_match_option_from_list(array $options, string $periodoClave, string $fallback = ''): string
    {
        $normalizedOptions = [];
        foreach ($options as $option) {
            $value = trim((string)$option);
            if ($value !== '') {
                $normalizedOptions[] = $value;
            }
        }

        if ($normalizedOptions === []) {
            return $fallback;
        }

        $clave = trim($periodoClave);
        if ($clave === '') {
            return $normalizedOptions[0];
        }

        foreach ($normalizedOptions as $option) {
            if (strcasecmp($option, $clave) === 0) {
                return $option;
            }
        }

        $claveLower = strtolower($clave);
        foreach ($normalizedOptions as $option) {
            if (strpos(strtolower($option), $claveLower) !== false) {
                return $option;
            }
        }

        return $normalizedOptions[0];
    }
}
