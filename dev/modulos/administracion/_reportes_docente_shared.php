<?php
declare(strict_types=1);

if (!function_exists('reportes_docente_required_structures_missing')) {
    function reportes_docente_required_structures_missing(mysqli $db, array $structures): array
    {
        $missing = [];
        foreach ($structures as $name) {
            $escaped = $db->real_escape_string((string)$name);
            $result = $db->query("SHOW TABLES LIKE '{$escaped}'");
            if ($result && (int)$result->num_rows > 0) {
                continue;
            }

            $missing[] = (string)$name;
        }

        return $missing;
    }
}

if (!function_exists('reportes_docente_normalize_parcial')) {
    function reportes_docente_normalize_parcial(string $value): string
    {
        $parcial = strtoupper(trim($value));
        if ($parcial === 'CALIFICACION') {
            $parcial = 'FINAL';
        }

        $allowed = ['PARCIAL1', 'PARCIAL2', 'PARCIAL3', 'FINAL'];
        if (!in_array($parcial, $allowed, true)) {
            return 'FINAL';
        }

        return $parcial;
    }
}

if (!function_exists('reportes_docente_parcial_label')) {
    function reportes_docente_parcial_label(string $parcial): string
    {
        return match (reportes_docente_normalize_parcial($parcial)) {
            'PARCIAL1' => 'Parcial 1',
            'PARCIAL2' => 'Parcial 2',
            'PARCIAL3' => 'Parcial 3',
            default => 'Final',
        };
    }
}

if (!function_exists('reportes_docente_parcial_sql_expr')) {
    function reportes_docente_parcial_sql_expr(string $parcial, string $alias = 'v'): string
    {
        $safeAlias = preg_replace('/[^a-zA-Z0-9_]/', '', $alias);
        if ($safeAlias === null || $safeAlias === '') {
            $safeAlias = 'v';
        }

        return match (reportes_docente_normalize_parcial($parcial)) {
            'PARCIAL1' => $safeAlias . '.parcial1',
            'PARCIAL2' => $safeAlias . '.parcial2',
            'PARCIAL3' => $safeAlias . '.parcial3',
            default => $safeAlias . '.calificacion_final',
        };
    }
}

if (!function_exists('reportes_docente_parse_filters')) {
    function reportes_docente_parse_filters(array $input): array
    {
        return [
            'periodo' => trim((string)($input['periodo'] ?? '')),
            'docente_id' => (int)($input['docente_id'] ?? 0),
            'semestre_local' => (int)($input['semestre_local'] ?? 0),
            'carrera_local_id' => (int)($input['carrera_local_id'] ?? 0),
            'grupo_local_id' => (int)($input['grupo_local_id'] ?? 0),
            'parcial' => reportes_docente_normalize_parcial((string)($input['parcial'] ?? 'FINAL')),
        ];
    }
}

if (!function_exists('reportes_docente_fetch_options')) {
    function reportes_docente_fetch_options(mysqli $db): array
    {
        $options = [
            'docentes' => [],
            'periodos' => [],
            'semestres' => [],
            'carreras' => [],
            'grupos' => [],
        ];

        $docentesResult = $db->query(
            'SELECT
                d.id,
                d.numero_empleado,
                TRIM(CONCAT_WS(" ", p.nombre, p.apellido_paterno, p.apellido_materno)) AS nombre_completo
             FROM docentes d
             INNER JOIN personas p ON p.id = d.persona_id
             WHERE d.activo = 1
             ORDER BY p.nombre ASC, p.apellido_paterno ASC, p.apellido_materno ASC
             LIMIT 1500'
        );
        if ($docentesResult) {
            while ($row = $docentesResult->fetch_assoc()) {
                if (is_array($row)) {
                    $options['docentes'][] = $row;
                }
            }
        }

        $periodosResult = $db->query('SELECT DISTINCT periodo FROM sisemss_calificaciones WHERE TRIM(periodo) <> "" ORDER BY periodo DESC');
        if ($periodosResult) {
            while ($row = $periodosResult->fetch_assoc()) {
                $value = trim((string)($row['periodo'] ?? ''));
                if ($value !== '') {
                    $options['periodos'][] = $value;
                }
            }
        }

        $semestresResult = $db->query('SELECT DISTINCT semestre_local FROM vw_sisemss_calificaciones_resueltas WHERE semestre_local IS NOT NULL ORDER BY semestre_local ASC');
        if ($semestresResult) {
            while ($row = $semestresResult->fetch_assoc()) {
                $value = (int)($row['semestre_local'] ?? 0);
                if ($value > 0) {
                    $options['semestres'][] = $value;
                }
            }
        }

        $carrerasResult = $db->query('SELECT id, clave, nombre FROM carreras WHERE activa = 1 ORDER BY nombre ASC LIMIT 1000');
        if ($carrerasResult) {
            while ($row = $carrerasResult->fetch_assoc()) {
                if (is_array($row)) {
                    $options['carreras'][] = $row;
                }
            }
        }

        $gruposResult = $db->query(
            'SELECT
                g.id,
                g.semestre,
                g.grupo,
                g.turno,
                c.clave AS carrera_clave,
                c.nombre AS carrera_nombre,
                pe.clave AS periodo_clave
             FROM grupos g
             INNER JOIN carreras c ON c.id = g.carrera_id
             INNER JOIN periodos_escolares pe ON pe.id = g.periodo_id
             ORDER BY pe.fecha_inicio DESC, c.nombre ASC, g.semestre ASC, g.grupo ASC
             LIMIT 2000'
        );
        if ($gruposResult) {
            while ($row = $gruposResult->fetch_assoc()) {
                if (is_array($row)) {
                    $options['grupos'][] = $row;
                }
            }
        }

        return $options;
    }
}

if (!function_exists('reportes_docente_bind_dynamic_params')) {
    function reportes_docente_bind_dynamic_params(mysqli_stmt $stmt, string $types, array &$values): bool
    {
        if ($types === '') {
            return true;
        }

        $bindParams = [$types];
        foreach (array_keys($values) as $index) {
            $bindParams[] = &$values[$index];
        }

        return (bool)call_user_func_array([$stmt, 'bind_param'], $bindParams);
    }
}

if (!function_exists('reportes_docente_build_conditions')) {
    function reportes_docente_build_conditions(array $filters): array
    {
        $clauses = [
            'v.tiene_equivalencia_grupo = 1',
            'v.tiene_docente_local = 1',
        ];
        $types = '';
        $params = [];

        $periodo = trim((string)($filters['periodo'] ?? ''));
        if ($periodo !== '') {
            $clauses[] = 'v.periodo = ?';
            $types .= 's';
            $params[] = $periodo;
        }

        $docenteId = (int)($filters['docente_id'] ?? 0);
        if ($docenteId > 0) {
            $clauses[] = 'v.docente_id_local = ?';
            $types .= 'i';
            $params[] = $docenteId;
        }

        $semestreLocal = (int)($filters['semestre_local'] ?? 0);
        if ($semestreLocal > 0) {
            $clauses[] = 'v.semestre_local = ?';
            $types .= 'i';
            $params[] = $semestreLocal;
        }

        $carreraLocalId = (int)($filters['carrera_local_id'] ?? 0);
        if ($carreraLocalId > 0) {
            $clauses[] = 'v.carrera_id_local = ?';
            $types .= 'i';
            $params[] = $carreraLocalId;
        }

        $grupoLocalId = (int)($filters['grupo_local_id'] ?? 0);
        if ($grupoLocalId > 0) {
            $clauses[] = 'v.grupo_id_local = ?';
            $types .= 'i';
            $params[] = $grupoLocalId;
        }

        return [
            'where' => implode(' AND ', $clauses),
            'types' => $types,
            'params' => $params,
        ];
    }
}

if (!function_exists('reportes_docente_fetch_reprobados')) {
    function reportes_docente_fetch_reprobados(mysqli $db, array $filters): array
    {
        $periodo = trim((string)($filters['periodo'] ?? ''));
        if ($periodo === '') {
            return [];
        }

        $parcialExpr = reportes_docente_parcial_sql_expr((string)($filters['parcial'] ?? 'FINAL'));
        $conditions = reportes_docente_build_conditions($filters);

        $sql = 'SELECT
                    v.docente_id_local,
                    TRIM(CONCAT_WS(" ", p.nombre, p.apellido_paterno, p.apellido_materno)) AS docente_nombre,
                    COUNT(*) AS total_registros,
                    SUM(CASE WHEN ' . $parcialExpr . ' IS NULL OR ' . $parcialExpr . ' < 6 THEN 1 ELSE 0 END) AS reprobados
                FROM vw_sisemss_calificaciones_resueltas v
                LEFT JOIN docentes d ON d.id = v.docente_id_local
                LEFT JOIN personas p ON p.id = d.persona_id
                WHERE ' . $conditions['where'] . '
                GROUP BY v.docente_id_local, docente_nombre
                ORDER BY docente_nombre ASC';

        $stmt = $db->prepare($sql);
        if (!$stmt) {
            return [];
        }

        $params = $conditions['params'];
        if (!reportes_docente_bind_dynamic_params($stmt, (string)$conditions['types'], $params)) {
            $stmt->close();
            return [];
        }

        if (!$stmt->execute()) {
            $stmt->close();
            return [];
        }

        $result = $stmt->get_result();
        $rows = [];
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $total = (int)($row['total_registros'] ?? 0);
                $reprobados = (int)($row['reprobados'] ?? 0);
                $docente = trim((string)($row['docente_nombre'] ?? ''));
                if ($docente === '') {
                    $docente = 'Docente #' . (string)((int)($row['docente_id_local'] ?? 0));
                }

                $rows[] = [
                    'docente_id_local' => (int)($row['docente_id_local'] ?? 0),
                    'docente_nombre' => $docente,
                    'total_registros' => $total,
                    'reprobados' => $reprobados,
                    'porcentaje_reprobados' => $total > 0 ? round(($reprobados / $total) * 100, 2) : 0.0,
                ];
            }
        }

        $stmt->close();

        return $rows;
    }
}

if (!function_exists('reportes_docente_fetch_eficiencia')) {
    function reportes_docente_fetch_eficiencia(mysqli $db, array $filters): array
    {
        $periodo = trim((string)($filters['periodo'] ?? ''));
        if ($periodo === '') {
            return [];
        }

        $parcialExpr = reportes_docente_parcial_sql_expr((string)($filters['parcial'] ?? 'FINAL'));
        $materiaExpr = 'COALESCE(NULLIF(TRIM(v.materia_nombre_local), ""), v.asignatura_sisemss)';
        $conditions = reportes_docente_build_conditions($filters);

        $sql = 'SELECT
                    v.docente_id_local,
                    TRIM(CONCAT_WS(" ", p.nombre, p.apellido_paterno, p.apellido_materno)) AS docente_nombre,
                    COALESCE(v.carrera_nombre_local, "Sin carrera local") AS carrera_nombre,
                    COALESCE(v.grupo_local, "Sin grupo local") AS grupo_local,
                    COALESCE(v.turno_local, "SIN TURNO") AS turno_local,
                    ' . $materiaExpr . ' AS materia_nombre,
                    COUNT(*) AS total_registros,
                    SUM(CASE WHEN ' . $parcialExpr . ' >= 6 THEN 1 ELSE 0 END) AS aprobados,
                    SUM(CASE WHEN ' . $parcialExpr . ' IS NULL OR ' . $parcialExpr . ' < 6 THEN 1 ELSE 0 END) AS reprobados,
                    ROUND(AVG(CASE WHEN ' . $parcialExpr . ' IS NOT NULL THEN ' . $parcialExpr . ' END), 2) AS promedio
                FROM vw_sisemss_calificaciones_resueltas v
                LEFT JOIN docentes d ON d.id = v.docente_id_local
                LEFT JOIN personas p ON p.id = d.persona_id
                WHERE ' . $conditions['where'] . '
                GROUP BY
                    v.docente_id_local,
                    docente_nombre,
                    carrera_nombre,
                    grupo_local,
                    turno_local,
                    materia_nombre
                ORDER BY
                    docente_nombre ASC,
                    carrera_nombre ASC,
                    grupo_local ASC,
                    materia_nombre ASC';

        $stmt = $db->prepare($sql);
        if (!$stmt) {
            return [];
        }

        $params = $conditions['params'];
        if (!reportes_docente_bind_dynamic_params($stmt, (string)$conditions['types'], $params)) {
            $stmt->close();
            return [];
        }

        if (!$stmt->execute()) {
            $stmt->close();
            return [];
        }

        $result = $stmt->get_result();
        $rows = [];
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $total = (int)($row['total_registros'] ?? 0);
                $aprobados = (int)($row['aprobados'] ?? 0);
                $reprobados = (int)($row['reprobados'] ?? 0);
                $docente = trim((string)($row['docente_nombre'] ?? ''));
                if ($docente === '') {
                    $docente = 'Docente #' . (string)((int)($row['docente_id_local'] ?? 0));
                }

                $rows[] = [
                    'docente_id_local' => (int)($row['docente_id_local'] ?? 0),
                    'docente_nombre' => $docente,
                    'carrera_nombre' => (string)($row['carrera_nombre'] ?? 'Sin carrera local'),
                    'grupo_local' => (string)($row['grupo_local'] ?? 'Sin grupo local'),
                    'turno_local' => (string)($row['turno_local'] ?? 'SIN TURNO'),
                    'materia_nombre' => (string)($row['materia_nombre'] ?? 'Sin materia'),
                    'total_registros' => $total,
                    'aprobados' => $aprobados,
                    'reprobados' => $reprobados,
                    'porcentaje_aprobados' => $total > 0 ? round(($aprobados / $total) * 100, 2) : 0.0,
                    'porcentaje_reprobados' => $total > 0 ? round(($reprobados / $total) * 100, 2) : 0.0,
                    'promedio' => ($row['promedio'] === null) ? null : (float)$row['promedio'],
                ];
            }
        }

        $stmt->close();

        return $rows;
    }
}
