<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/AppLayout.php';
require_once __DIR__ . '/../../app/Core/Periodo.php';

auth_require_login('/dev');
auth_require_module_access('orientacion', '/dev');

$currentUser = auth_current_user() ?? [
    'name' => 'Usuario',
    'role' => 'ROL',
    'is_superrole' => false,
];

$menu = auth_menu_for_user('/dev', $currentUser);
$homeUrl = auth_home_path_for_user($currentUser);

$allowedViews = ['resumen', 'faltas', 'incidencias', 'alertas', 'detalle', 'semaforo'];
$viewRaw = strtolower(trim((string)($_GET['vista'] ?? 'resumen')));
$vista = in_array($viewRaw, $allowedViews, true) ? $viewRaw : 'resumen';

$periodoVigenteId = periodo_id_vigente($link);
$periodoFilterId = (int)($_GET['periodo_id'] ?? $periodoVigenteId);
$carreraFilterId = (int)($_GET['carrera_id'] ?? 0);
$grupoFilterId = (int)($_GET['grupo_id'] ?? 0);
$alumnoFilterId = (int)($_GET['alumno_id'] ?? 0);
$materiaFilterId = (int)($_GET['materia_id'] ?? 0);
$docenteFilterId = (int)($_GET['docente_id'] ?? 0);

$fechaDesdeRaw = trim((string)($_GET['fecha_desde'] ?? ''));
$fechaHastaRaw = trim((string)($_GET['fecha_hasta'] ?? ''));
$fechaDesde = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaDesdeRaw) === 1 ? $fechaDesdeRaw : '';
$fechaHasta = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaHastaRaw) === 1 ? $fechaHastaRaw : '';
if ($fechaDesde !== '' && $fechaHasta !== '' && $fechaDesde > $fechaHasta) {
    [$fechaDesde, $fechaHasta] = [$fechaHasta, $fechaDesde];
}

$sesionRaw = (int)($_GET['sesion'] ?? 0);
$sesionFilter = in_array($sesionRaw, [0, 1, 2, 3, 4], true) ? $sesionRaw : 0;

$tipoCodigoRaw = strtoupper(trim((string)($_GET['tipo_codigo'] ?? '')));
$tipoCodigo = '';

$estatusOptions = [
    '' => 'Todos los estatus',
    'INSCRITO' => 'Inscrito',
    'REINSCRITO' => 'Reinscrito',
    'BAJA' => 'Baja',
    'CONCLUIDO' => 'Concluido',
    'SIN_INSCRIPCION' => 'Sin inscripcion',
];

$estatusFilterRaw = strtoupper(trim((string)($_GET['estatus_inscripcion'] ?? '')));
$estatusInscripcion = array_key_exists($estatusFilterRaw, $estatusOptions) ? $estatusFilterRaw : '';

$limiteRaw = (int)($_GET['limite'] ?? 15);
$limitesPermitidos = [10, 15, 20, 30, 50];
$limite = in_array($limiteRaw, $limitesPermitidos, true) ? $limiteRaw : 15;

$umbralFaltasRaw = (int)($_GET['umbral_faltas'] ?? 3);
$umbralIncidenciasRaw = (int)($_GET['umbral_incidencias'] ?? 2);
$umbralFaltas = ($umbralFaltasRaw >= 1 && $umbralFaltasRaw <= 20) ? $umbralFaltasRaw : 3;
$umbralIncidencias = ($umbralIncidenciasRaw >= 1 && $umbralIncidenciasRaw <= 20) ? $umbralIncidenciasRaw : 2;

$tableExists = static function (mysqli $db, string $tableName): bool {
    $escaped = $db->real_escape_string($tableName);
    $result = $db->query("SHOW TABLES LIKE '{$escaped}'");
    return $result !== false && (int)$result->num_rows > 0;
};

$fetchScalarInt = static function (mysqli $db, string $sql): ?int {
    $result = $db->query($sql);
    if (!$result) {
        return null;
    }

    $row = $result ? $result->fetch_row() : null;

    if (!is_array($row) || !array_key_exists(0, $row) || $row[0] === null) {
        return null;
    }

    return (int)$row[0];
};

$fetchRows = static function (mysqli $db, string $sql): array {
    $result = $db->query($sql);
    if (!$result) {
        return [];
    }

    $rows = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }
    }

    return $rows;
};

$formatMetric = static function (?int $value): string {
    return $value === null ? '--' : number_format($value);
};

$buildPersonName = static function (array $row): string {
    $name = trim(implode(' ', array_filter([
        (string)($row['nombre'] ?? ''),
        (string)($row['apellido_paterno'] ?? ''),
        (string)($row['apellido_materno'] ?? ''),
    ])));

    return $name !== '' ? $name : 'Alumno sin nombre';
};

$buildGroupCareerLabel = static function (array $row): array {
    $grupoLabel = trim((string)($row['grupo_label'] ?? ''));
    $carreraNombre = trim((string)($row['carrera_nombre'] ?? ''));
    $estatusInscripcionRow = trim((string)($row['estatus_inscripcion'] ?? ''));

    $grupoCarrera = $grupoLabel === ''
        ? ($carreraNombre === '' ? 'Sin grupo asignado' : $carreraNombre)
        : ($carreraNombre === '' ? $grupoLabel : ($grupoLabel . ' | ' . $carreraNombre));

    if ($estatusInscripcionRow === '') {
        $estatusInscripcionRow = 'SIN_DATOS';
    }

    return [$grupoCarrera, $estatusInscripcionRow];
};

$buildOrientationUrl = static function (array $params): string {
    $normalized = [];
    foreach ($params as $key => $value) {
        if ($value === null || $value === '') {
            continue;
        }
        $normalized[$key] = (string)$value;
    }

    $query = http_build_query($normalized);
    return '/dev/modulos/orientacion/index.php' . ($query !== '' ? '?' . $query : '');
};

$requiredTables = ['incidencias_aula', 'tipos_incidencia', 'alumnos', 'personas', 'periodos_escolares'];
$missingTables = [];
foreach ($requiredTables as $tableName) {
    if (!$tableExists($link, $tableName)) {
        $missingTables[] = $tableName;
    }
}

$operationsEnabled = ($missingTables === []);

$hasEnrollmentContext = $tableExists($link, 'inscripciones')
    && $tableExists($link, 'grupos')
    && $tableExists($link, 'carreras');

$hasDocenteMateriaContext = $tableExists($link, 'cargas_docentes')
    && $tableExists($link, 'materias')
    && $tableExists($link, 'docentes');

if (!$hasEnrollmentContext) {
    $carreraFilterId = 0;
    $grupoFilterId = 0;
    $estatusInscripcion = '';
}

if (!$hasDocenteMateriaContext) {
    $materiaFilterId = 0;
    $docenteFilterId = 0;
}

$periodos = [];
$periodoLabels = [];
if ($tableExists($link, 'periodos_escolares')) {
    $periodosResult = $link->query(
        'SELECT id, clave, nombre, estado
         FROM periodos_escolares
         ORDER BY fecha_inicio DESC, id DESC
         LIMIT 300'
    );

    if ($periodosResult) {
        while ($row = $periodosResult->fetch_assoc()) {
            if (!is_array($row)) {
                continue;
            }

            $periodos[] = $row;
            $periodoId = (int)($row['id'] ?? 0);
            if ($periodoId > 0) {
                $periodoLabels[$periodoId] = trim((string)($row['clave'] ?? '') . ' - ' . (string)($row['nombre'] ?? 'Periodo'));
            }
        }
    }
}

if ($periodoFilterId > 0 && !isset($periodoLabels[$periodoFilterId])) {
    $periodoFilterId = 0;
}

$carreras = [];
$carreraLabels = [];
if ($hasEnrollmentContext) {
    $carrerasResult = $link->query(
        'SELECT id, clave, nombre
         FROM carreras
         ORDER BY nombre ASC
         LIMIT 300'
    );

    if ($carrerasResult) {
        while ($row = $carrerasResult->fetch_assoc()) {
            if (!is_array($row)) {
                continue;
            }

            $carreras[] = $row;
            $carreraId = (int)($row['id'] ?? 0);
            if ($carreraId > 0) {
                $carreraLabels[$carreraId] = trim((string)($row['clave'] ?? '') . ' - ' . (string)($row['nombre'] ?? 'Carrera'));
            }
        }
    }
}

if ($carreraFilterId > 0 && !isset($carreraLabels[$carreraFilterId])) {
    $carreraFilterId = 0;
}

$grupos = [];
$grupoLabels = [];
if ($hasEnrollmentContext) {
    $groupFilters = [];
    if ($periodoFilterId > 0) {
        $groupFilters[] = 'g.periodo_id = ' . $periodoFilterId;
    }
    if ($carreraFilterId > 0) {
        $groupFilters[] = 'g.carrera_id = ' . $carreraFilterId;
    }
    $groupWhereSql = $groupFilters === [] ? '' : ('WHERE ' . implode(' AND ', $groupFilters));

    $gruposResult = $link->query(
        'SELECT
            g.id,
            g.semestre,
            g.grupo,
            g.turno,
            c.nombre AS carrera_nombre
         FROM grupos g
         LEFT JOIN carreras c ON c.id = g.carrera_id
         ' . $groupWhereSql . '
         ORDER BY g.semestre ASC, g.grupo ASC, c.nombre ASC
         LIMIT 400'
    );

    if ($gruposResult) {
        while ($row = $gruposResult->fetch_assoc()) {
            if (!is_array($row)) {
                continue;
            }

            $grupos[] = $row;
            $grupoId = (int)($row['id'] ?? 0);
            if ($grupoId > 0) {
                $semestre = (string)($row['semestre'] ?? '');
                $grupo = (string)($row['grupo'] ?? '');
                $turno = (string)($row['turno'] ?? '');
                $carreraNombre = (string)($row['carrera_nombre'] ?? '');
                $grupoLabels[$grupoId] = trim($semestre . $grupo . ' ' . $turno . ' | ' . $carreraNombre);
            }
        }
    }
}

if ($grupoFilterId > 0 && !isset($grupoLabels[$grupoFilterId])) {
    $grupoFilterId = 0;
}

$materias = [];
$materiaLabels = [];
if ($hasDocenteMateriaContext) {
    $materiasResult = $link->query(
        'SELECT id, clave, nombre
         FROM materias
         WHERE activa = 1
         ORDER BY nombre ASC
         LIMIT 400'
    );

    if ($materiasResult) {
        while ($row = $materiasResult->fetch_assoc()) {
            if (!is_array($row)) {
                continue;
            }

            $materias[] = $row;
            $materiaId = (int)($row['id'] ?? 0);
            if ($materiaId > 0) {
                $materiaLabels[$materiaId] = trim((string)($row['clave'] ?? '') . ' - ' . (string)($row['nombre'] ?? 'Materia'));
            }
        }
    }
}

if ($materiaFilterId > 0 && !isset($materiaLabels[$materiaFilterId])) {
    $materiaFilterId = 0;
}

$docentes = [];
$docenteLabels = [];
if ($hasDocenteMateriaContext) {
    $docentesResult = $link->query(
        'SELECT
            d.id,
            d.numero_empleado,
            p.nombre,
            p.apellido_paterno,
            p.apellido_materno
         FROM docentes d
         INNER JOIN personas p ON p.id = d.persona_id
         WHERE d.activo = 1
         ORDER BY p.apellido_paterno ASC, p.apellido_materno ASC, p.nombre ASC
         LIMIT 400'
    );

    if ($docentesResult) {
        while ($row = $docentesResult->fetch_assoc()) {
            if (!is_array($row)) {
                continue;
            }

            $docentes[] = $row;
            $docenteId = (int)($row['id'] ?? 0);
            if ($docenteId > 0) {
                $docenteNombre = trim(implode(' ', array_filter([
                    (string)($row['nombre'] ?? ''),
                    (string)($row['apellido_paterno'] ?? ''),
                    (string)($row['apellido_materno'] ?? ''),
                ])));

                $docenteLabels[$docenteId] = trim((string)($row['numero_empleado'] ?? '') . ' - ' . ($docenteNombre !== '' ? $docenteNombre : 'Docente'));
            }
        }
    }
}

if ($docenteFilterId > 0 && !isset($docenteLabels[$docenteFilterId])) {
    $docenteFilterId = 0;
}

$tipoOptions = ['' => 'Todos los tipos'];
if ($tableExists($link, 'tipos_incidencia')) {
    $tiposResult = $link->query(
        'SELECT codigo, nombre
         FROM tipos_incidencia
         WHERE activa = 1
         ORDER BY nombre ASC'
    );

    if ($tiposResult) {
        while ($row = $tiposResult->fetch_assoc()) {
            if (!is_array($row)) {
                continue;
            }

            $codigo = strtoupper(trim((string)($row['codigo'] ?? '')));
            if ($codigo === '') {
                continue;
            }

            $tipoOptions[$codigo] = trim($codigo . ' - ' . (string)($row['nombre'] ?? 'Tipo'));
        }
    }
}

if (array_key_exists($tipoCodigoRaw, $tipoOptions)) {
    $tipoCodigo = $tipoCodigoRaw;
}

$selectedAlumno = null;
if ($alumnoFilterId > 0 && $tableExists($link, 'alumnos') && $tableExists($link, 'personas')) {
    $stmtAlumno = $link->prepare(
        'SELECT
            a.id,
            a.no_control,
            p.nombre,
            p.apellido_paterno,
            p.apellido_materno
         FROM alumnos a
         INNER JOIN personas p ON p.id = a.persona_id
         WHERE a.id = ?
         LIMIT 1'
    );

    if ($stmtAlumno) {
        $stmtAlumno->bind_param('i', $alumnoFilterId);
        $stmtAlumno->execute();
        $resultAlumno = $stmtAlumno->get_result();
        $selectedAlumno = $resultAlumno ? $resultAlumno->fetch_assoc() : null;
        $stmtAlumno->close();
    }

    if (!is_array($selectedAlumno)) {
        $alumnoFilterId = 0;
        $selectedAlumno = null;
    }
}

$periodoSeleccionadoLabel = $periodoFilterId > 0
    ? (string)($periodoLabels[$periodoFilterId] ?? 'Periodo filtrado')
    : 'Todos los periodos';

$carreraSeleccionadaLabel = $carreraFilterId > 0
    ? (string)($carreraLabels[$carreraFilterId] ?? 'Carrera filtrada')
    : 'Todas las carreras';

$grupoSeleccionadoLabel = $grupoFilterId > 0
    ? (string)($grupoLabels[$grupoFilterId] ?? 'Grupo filtrado')
    : 'Todos los grupos';

$estatusSeleccionadoLabel = $estatusInscripcion !== ''
    ? (string)($estatusOptions[$estatusInscripcion] ?? 'Estatus filtrado')
    : 'Todos los estatus';

$materiaSeleccionadaLabel = $materiaFilterId > 0
    ? (string)($materiaLabels[$materiaFilterId] ?? 'Materia filtrada')
    : 'Todas las materias';

$docenteSeleccionadoLabel = $docenteFilterId > 0
    ? (string)($docenteLabels[$docenteFilterId] ?? 'Docente filtrado')
    : 'Todos los docentes';

$tipoSeleccionadoLabel = $tipoCodigo !== ''
    ? (string)($tipoOptions[$tipoCodigo] ?? 'Tipo filtrado')
    : 'Todos los tipos';

$sesionSeleccionadaLabel = $sesionFilter > 0
    ? ('Sesion ' . $sesionFilter)
    : 'Todas las sesiones';

$fechaSeleccionadaLabel = ($fechaDesde !== '' || $fechaHasta !== '')
    ? (($fechaDesde !== '' ? $fechaDesde : '...') . ' a ' . ($fechaHasta !== '' ? $fechaHasta : '...'))
    : 'Todas las fechas';

$alumnoSeleccionadoLabel = 'Todos los alumnos';
if (is_array($selectedAlumno)) {
    $alumnoNombre = $buildPersonName($selectedAlumno);
    $alumnoNoControl = trim((string)($selectedAlumno['no_control'] ?? ''));
    $alumnoSeleccionadoLabel = trim($alumnoNoControl . ' - ' . $alumnoNombre);
}

$viewMeta = [
    'resumen' => [
        'title' => 'Resumen de seguimiento',
        'description' => 'Vista consolidada para detectar de inmediato faltas, incidencias y alertas de intervencion.',
    ],
    'faltas' => [
        'title' => 'Top de faltas',
        'description' => 'Analiza a los alumnos con mayor acumulado de faltas para anticipar acciones tutoriales.',
    ],
    'incidencias' => [
        'title' => 'Top de incidencias',
        'description' => 'Prioriza incidencias academicas y disciplinarias abiertas en estudiantes con mayor recurrencia.',
    ],
    'alertas' => [
        'title' => 'Alertas de orientacion',
        'description' => 'Lista de alumnos que superan los umbrales de riesgo definidos para faltas e incidencias.',
    ],
    'detalle' => [
        'title' => 'Bitacora por sesion, materia y docente',
        'description' => 'Consulta quien registro cada falta, retardo o incidencia, con materia, grupo y hora de sesion.',
    ],
    'semaforo' => [
        'title' => 'Semaforo de riesgo academico',
        'description' => 'Prioriza intervenciones con base en faltas por sesion, recurrencia semanal y carga de incidencias abiertas.',
    ],
];

$currentViewMeta = $viewMeta[$vista] ?? $viewMeta['resumen'];

$showFaltasTable = ($vista === 'resumen' || $vista === 'faltas');
$showIncidenciasTable = ($vista === 'resumen' || $vista === 'incidencias');
$showAlertasTable = ($vista === 'resumen' || $vista === 'alertas');
$showDetalleTable = ($vista === 'detalle');
$showSemaforoSection = ($vista === 'resumen' || $vista === 'semaforo');

$stats = [
    'casos_seguimiento' => null,
    'incidencias_abiertas' => null,
    'faltas_registradas' => null,
    'alumnos_alerta' => null,
];

$topFaltas = [];
$topIncidencias = [];
$alertasRows = [];
$detalleRows = [];
$semaforoRows = [];
$semaforoTotals = [
    'alto' => 0,
    'medio' => 0,
    'bajo' => 0,
];
$semaforoWindowLabel = ($fechaDesde !== '' || $fechaHasta !== '')
    ? 'Rango aplicado: ' . $fechaSeleccionadaLabel
    : 'Ventana base: ultimas 4 semanas';
$warningMessage = null;

if (!$operationsEnabled) {
    $warningMessage = 'No se puede generar el seguimiento de Orientacion: faltan tablas requeridas (' . implode(', ', $missingTables) . ').';
} else {
    $periodFilterSql = $periodoFilterId > 0 ? (' AND ia.periodo_id = ' . $periodoFilterId) : '';

    $dateFilterSql = '';
    if ($fechaDesde !== '') {
        $safeFechaDesde = $link->real_escape_string($fechaDesde);
        $dateFilterSql .= " AND DATE(ia.fecha_hora) >= '{$safeFechaDesde}'";
    }
    if ($fechaHasta !== '') {
        $safeFechaHasta = $link->real_escape_string($fechaHasta);
        $dateFilterSql .= " AND DATE(ia.fecha_hora) <= '{$safeFechaHasta}'";
    }

    $contextSelect = ',
                    "" AS grupo_label,
                    "" AS carrera_nombre,
                    "SIN_DATOS" AS estatus_inscripcion';
    $contextJoins = '';
    $contextGroupBy = '';
    $contextFilters = '';

    if ($hasEnrollmentContext) {
        $contextSelect = ',
                    CONCAT(COALESCE(g.semestre, ""), COALESCE(g.grupo, "")) AS grupo_label,
                    COALESCE(c.nombre, "Sin carrera") AS carrera_nombre,
                    COALESCE(iu.estatus, "SIN_INSCRIPCION") AS estatus_inscripcion';

        $contextJoins = '
                LEFT JOIN (
                    SELECT i1.alumno_id, i1.grupo_id, i1.estatus
                    FROM inscripciones i1
                    INNER JOIN (
                        SELECT alumno_id, MAX(id) AS ultimo_id
                        FROM inscripciones
                        GROUP BY alumno_id
                    ) i2 ON i2.ultimo_id = i1.id
                ) iu ON iu.alumno_id = ia.alumno_id
                LEFT JOIN grupos g ON g.id = iu.grupo_id
                LEFT JOIN carreras c ON c.id = g.carrera_id';

        $contextGroupBy = ',
                        g.semestre,
                        g.grupo,
                        c.nombre,
                        iu.estatus';

        if ($carreraFilterId > 0) {
            $contextFilters .= ' AND c.id = ' . $carreraFilterId;
        }

        if ($grupoFilterId > 0) {
            $contextFilters .= ' AND g.id = ' . $grupoFilterId;
        }

        if ($estatusInscripcion === 'SIN_INSCRIPCION') {
            $contextFilters .= ' AND iu.alumno_id IS NULL';
        } elseif ($estatusInscripcion !== '') {
            $safeEstatus = $link->real_escape_string($estatusInscripcion);
            $contextFilters .= " AND iu.estatus = '{$safeEstatus}'";
        }
    }

    $academicJoins = '';
    $academicFilters = '';
    $detailAcademicSelect = ',
                    "" AS materia_clave,
                    "Sin materia" AS materia_nombre,
                    "" AS docente_numero,
                    "Sin docente" AS docente_nombre';
    $faltasAcademicSelect = ',
                    "Sin materia" AS materias_resumen,
                    "Sin docente" AS docentes_resumen,
                    0 AS materias_distintas,
                    0 AS docentes_distintos,
                    "Sin materia" AS ultima_materia,
                    "Sin docente" AS ultimo_docente';
    $semaforoAcademicSelect = ',
                    "Sin materia" AS ultima_materia,
                    "Sin docente" AS ultimo_docente';

    if ($hasDocenteMateriaContext) {
        $academicJoins = '
                LEFT JOIN cargas_docentes cd ON cd.id = ia.carga_docente_id
                LEFT JOIN materias m ON m.id = cd.materia_id
                LEFT JOIN docentes drep ON drep.id = ia.docente_reporta_id
                LEFT JOIN personas prep ON prep.id = drep.persona_id';

        $detailAcademicSelect = ',
                    COALESCE(m.clave, "") AS materia_clave,
                    COALESCE(m.nombre, "Sin materia") AS materia_nombre,
                    COALESCE(drep.numero_empleado, "") AS docente_numero,
                    COALESCE(NULLIF(TRIM(CONCAT(COALESCE(prep.nombre, ""), " ", COALESCE(prep.apellido_paterno, ""), " ", COALESCE(prep.apellido_materno, ""))), ""), "Sin docente") AS docente_nombre';

        $faltasAcademicSelect = ',
                    COALESCE(NULLIF(SUBSTRING_INDEX(GROUP_CONCAT(DISTINCT NULLIF(TRIM(CONCAT(COALESCE(m.clave, ""), " ", COALESCE(m.nombre, ""))), "") ORDER BY m.nombre ASC SEPARATOR " | "), " | ", 2), ""), "Sin materia") AS materias_resumen,
                    COALESCE(NULLIF(SUBSTRING_INDEX(GROUP_CONCAT(DISTINCT NULLIF(TRIM(CONCAT(COALESCE(drep.numero_empleado, ""), " ", COALESCE(prep.nombre, ""), " ", COALESCE(prep.apellido_paterno, ""), " ", COALESCE(prep.apellido_materno, ""))), "") ORDER BY prep.apellido_paterno ASC, prep.nombre ASC SEPARATOR " | "), " | ", 2), ""), "Sin docente") AS docentes_resumen,
                    COUNT(DISTINCT m.id) AS materias_distintas,
                    COUNT(DISTINCT ia.docente_reporta_id) AS docentes_distintos,
                    COALESCE(NULLIF(SUBSTRING_INDEX(GROUP_CONCAT(NULLIF(TRIM(CONCAT(COALESCE(m.clave, ""), " ", COALESCE(m.nombre, ""))), "") ORDER BY ia.fecha_hora DESC, ia.id DESC SEPARATOR "||"), "||", 1), ""), "Sin materia") AS ultima_materia,
                    COALESCE(NULLIF(SUBSTRING_INDEX(GROUP_CONCAT(NULLIF(TRIM(CONCAT(COALESCE(drep.numero_empleado, ""), " ", COALESCE(prep.nombre, ""), " ", COALESCE(prep.apellido_paterno, ""), " ", COALESCE(prep.apellido_materno, ""))), "") ORDER BY ia.fecha_hora DESC, ia.id DESC SEPARATOR "||"), "||", 1), ""), "Sin docente") AS ultimo_docente';

        $semaforoAcademicSelect = ',
                COALESCE(NULLIF(SUBSTRING_INDEX(GROUP_CONCAT(NULLIF(TRIM(CONCAT(COALESCE(m.clave, ""), " ", COALESCE(m.nombre, ""))), "") ORDER BY ia.fecha_hora DESC, ia.id DESC SEPARATOR "||"), "||", 1), ""), "Sin materia") AS ultima_materia,
                COALESCE(NULLIF(SUBSTRING_INDEX(GROUP_CONCAT(NULLIF(TRIM(CONCAT(COALESCE(drep.numero_empleado, ""), " ", COALESCE(prep.nombre, ""), " ", COALESCE(prep.apellido_paterno, ""), " ", COALESCE(prep.apellido_materno, ""))), "") ORDER BY ia.fecha_hora DESC, ia.id DESC SEPARATOR "||"), "||", 1), ""), "Sin docente") AS ultimo_docente';

        if ($materiaFilterId > 0) {
            $academicFilters .= ' AND m.id = ' . $materiaFilterId;
        }

        if ($docenteFilterId > 0) {
            $academicFilters .= ' AND ia.docente_reporta_id = ' . $docenteFilterId;
        }
    }

    $sesionFilterSql = $sesionFilter > 0 ? (' AND ia.acciones_tomadas = "PASE_LISTA:S' . $sesionFilter . '"') : '';
    $alumnoFilterSql = $alumnoFilterId > 0 ? (' AND ia.alumno_id = ' . $alumnoFilterId) : '';
    $tipoFilterSql = '';
    if ($tipoCodigo !== '') {
        $safeTipoCodigo = $link->real_escape_string($tipoCodigo);
        $tipoFilterSql = " AND ti.codigo = '{$safeTipoCodigo}'";
    }

    $baseStudentsWhere = ' WHERE ia.alumno_id IS NOT NULL'
        . $periodFilterSql
        . $dateFilterSql
        . $contextFilters
        . $academicFilters
        . $sesionFilterSql
        . $alumnoFilterSql;

    $semaforoDateFilterSql = $dateFilterSql !== ''
        ? $dateFilterSql
        : ' AND DATE(ia.fecha_hora) >= DATE_SUB(CURDATE(), INTERVAL 28 DAY)';

    $baseSemaforoWhere = ' WHERE ia.alumno_id IS NOT NULL'
        . $periodFilterSql
        . $semaforoDateFilterSql
        . $contextFilters
        . $academicFilters
        . $sesionFilterSql
        . $alumnoFilterSql;

    $stats['casos_seguimiento'] = $fetchScalarInt(
        $link,
        'SELECT COUNT(*)
         FROM incidencias_aula ia
         INNER JOIN tipos_incidencia ti ON ti.id = ia.tipo_incidencia_id'
         . $contextJoins
         . $academicJoins
         . $baseStudentsWhere
         . ' AND ti.codigo NOT IN ("ASISTENCIA", "RETARDO", "PERMISO")
           AND ti.requiere_seguimiento = 1
           AND ia.estatus IN ("ABIERTA", "EN_SEGUIMIENTO")'
    );

    $stats['incidencias_abiertas'] = $fetchScalarInt(
        $link,
        'SELECT COUNT(*)
         FROM incidencias_aula ia
         INNER JOIN tipos_incidencia ti ON ti.id = ia.tipo_incidencia_id'
         . $contextJoins
                 . $academicJoins
         . $baseStudentsWhere
         . ' AND ti.codigo NOT IN ("ASISTENCIA", "RETARDO", "PERMISO")
           AND ia.estatus IN ("ABIERTA", "EN_SEGUIMIENTO")'
    );

    $stats['faltas_registradas'] = $fetchScalarInt(
        $link,
        'SELECT COUNT(*)
         FROM incidencias_aula ia
         INNER JOIN tipos_incidencia ti ON ti.id = ia.tipo_incidencia_id'
         . $contextJoins
         . $academicJoins
         . $baseStudentsWhere
         . ' AND ti.codigo = "ASISTENCIA"'
    );

    $stats['alumnos_alerta'] = $fetchScalarInt(
        $link,
        'SELECT COUNT(*)
         FROM (
            SELECT
                ia.alumno_id,
                SUM(CASE WHEN ti.codigo = "ASISTENCIA" THEN 1 ELSE 0 END) AS total_faltas,
                SUM(CASE WHEN ti.codigo NOT IN ("ASISTENCIA", "RETARDO", "PERMISO") THEN 1 ELSE 0 END) AS total_incidencias
            FROM incidencias_aula ia
            INNER JOIN tipos_incidencia ti ON ti.id = ia.tipo_incidencia_id'
            . $contextJoins
            . $academicJoins
            . $baseStudentsWhere
            . ' GROUP BY ia.alumno_id
            HAVING total_faltas >= ' . $umbralFaltas . ' OR total_incidencias >= ' . $umbralIncidencias . '
         ) AS alertas'
    );

    if ($showFaltasTable) {
        $topFaltas = $fetchRows(
            $link,
            'SELECT
                ia.alumno_id,
                a.no_control,
                p.nombre,
                p.apellido_paterno,
                p.apellido_materno,
                COUNT(*) AS total_faltas,
                MAX(ia.fecha_hora) AS ultima_falta' . $contextSelect . $faltasAcademicSelect . '
            FROM incidencias_aula ia
            INNER JOIN tipos_incidencia ti ON ti.id = ia.tipo_incidencia_id
            INNER JOIN alumnos a ON a.id = ia.alumno_id
            INNER JOIN personas p ON p.id = a.persona_id' . $contextJoins
            . $academicJoins
            . $baseStudentsWhere
            . ' AND ti.codigo = "ASISTENCIA"
            GROUP BY
                ia.alumno_id,
                a.no_control,
                p.nombre,
                p.apellido_paterno,
                p.apellido_materno' . $contextGroupBy . '
            ORDER BY total_faltas DESC, ultima_falta DESC, p.apellido_paterno ASC, p.nombre ASC
            LIMIT ' . $limite
        );
    }

    if ($showIncidenciasTable) {
        $topIncidencias = $fetchRows(
            $link,
            'SELECT
                ia.alumno_id,
                a.no_control,
                p.nombre,
                p.apellido_paterno,
                p.apellido_materno,
                COUNT(*) AS total_incidencias,
                SUM(CASE WHEN ia.estatus IN ("ABIERTA", "EN_SEGUIMIENTO") THEN 1 ELSE 0 END) AS total_abiertas,
                COUNT(DISTINCT ti.codigo) AS tipos_distintos,
                MAX(ia.fecha_hora) AS ultima_incidencia' . $contextSelect . '
            FROM incidencias_aula ia
            INNER JOIN tipos_incidencia ti ON ti.id = ia.tipo_incidencia_id
            INNER JOIN alumnos a ON a.id = ia.alumno_id
            INNER JOIN personas p ON p.id = a.persona_id' . $contextJoins
            . $academicJoins
            . $baseStudentsWhere
            . ' AND ti.codigo NOT IN ("ASISTENCIA", "RETARDO", "PERMISO")
            GROUP BY
                ia.alumno_id,
                a.no_control,
                p.nombre,
                p.apellido_paterno,
                p.apellido_materno' . $contextGroupBy . '
            ORDER BY total_incidencias DESC, total_abiertas DESC, ultima_incidencia DESC, p.apellido_paterno ASC
            LIMIT ' . $limite
        );
    }

    if ($showAlertasTable) {
        $alertasRows = $fetchRows(
            $link,
            'SELECT
                ia.alumno_id,
                a.no_control,
                p.nombre,
                p.apellido_paterno,
                p.apellido_materno,
                SUM(CASE WHEN ti.codigo = "ASISTENCIA" THEN 1 ELSE 0 END) AS total_faltas,
                SUM(CASE WHEN ti.codigo NOT IN ("ASISTENCIA", "RETARDO", "PERMISO") THEN 1 ELSE 0 END) AS total_incidencias,
                SUM(CASE WHEN ti.codigo NOT IN ("ASISTENCIA", "RETARDO", "PERMISO") AND ia.estatus IN ("ABIERTA", "EN_SEGUIMIENTO") THEN 1 ELSE 0 END) AS total_abiertas,
                MAX(ia.fecha_hora) AS ultimo_evento' . $contextSelect . '
            FROM incidencias_aula ia
            INNER JOIN tipos_incidencia ti ON ti.id = ia.tipo_incidencia_id
            INNER JOIN alumnos a ON a.id = ia.alumno_id
            INNER JOIN personas p ON p.id = a.persona_id' . $contextJoins
            . $academicJoins
            . $baseStudentsWhere
            . ' GROUP BY
                ia.alumno_id,
                a.no_control,
                p.nombre,
                p.apellido_paterno,
                p.apellido_materno' . $contextGroupBy . '
            HAVING total_faltas >= ' . $umbralFaltas . ' OR total_incidencias >= ' . $umbralIncidencias . '
            ORDER BY total_abiertas DESC, total_incidencias DESC, total_faltas DESC, ultimo_evento DESC
            LIMIT ' . $limite
        );
    }

    if ($showSemaforoSection) {
        $semaforoBaseRows = $fetchRows(
            $link,
            'SELECT
                ia.alumno_id,
                a.no_control,
                p.nombre,
                p.apellido_paterno,
                p.apellido_materno,
                SUM(CASE WHEN ti.codigo = "ASISTENCIA" THEN 1 ELSE 0 END) AS total_faltas,
                COUNT(DISTINCT CASE
                    WHEN ti.codigo = "ASISTENCIA" THEN CONCAT(DATE(ia.fecha_hora), "#", COALESCE(NULLIF(ia.acciones_tomadas, ""), "SIN_SESION"))
                    ELSE NULL
                END) AS sesiones_faltadas,
                COUNT(DISTINCT CASE
                    WHEN ti.codigo = "ASISTENCIA" THEN YEARWEEK(ia.fecha_hora, 3)
                    ELSE NULL
                END) AS semanas_con_falta,
                SUM(CASE WHEN ti.codigo = "RETARDO" THEN 1 ELSE 0 END) AS total_retardos,
                SUM(CASE WHEN ti.codigo NOT IN ("ASISTENCIA", "RETARDO", "PERMISO") AND ia.estatus IN ("ABIERTA", "EN_SEGUIMIENTO") THEN 1 ELSE 0 END) AS incidencias_abiertas,
                MAX(ia.fecha_hora) AS ultimo_evento' . $contextSelect . $semaforoAcademicSelect . '
            FROM incidencias_aula ia
            INNER JOIN tipos_incidencia ti ON ti.id = ia.tipo_incidencia_id
            INNER JOIN alumnos a ON a.id = ia.alumno_id
            INNER JOIN personas p ON p.id = a.persona_id' . $contextJoins
            . $academicJoins
            . $baseSemaforoWhere
            . ' GROUP BY
                ia.alumno_id,
                a.no_control,
                p.nombre,
                p.apellido_paterno,
                p.apellido_materno' . $contextGroupBy . '
            HAVING total_faltas > 0 OR total_retardos > 0 OR incidencias_abiertas > 0'
        );

        foreach ($semaforoBaseRows as $row) {
            $totalFaltasSemaforo = (int)($row['total_faltas'] ?? 0);
            $sesionesFaltadas = (int)($row['sesiones_faltadas'] ?? 0);
            $semanasConFalta = (int)($row['semanas_con_falta'] ?? 0);
            $totalRetardosSemaforo = (int)($row['total_retardos'] ?? 0);
            $incidenciasAbiertasSemaforo = (int)($row['incidencias_abiertas'] ?? 0);

            $riskScore = 0;
            $riskScore += $totalFaltasSemaforo >= 6 ? 3 : ($totalFaltasSemaforo >= 3 ? 2 : ($totalFaltasSemaforo >= 1 ? 1 : 0));
            $riskScore += $sesionesFaltadas >= 6 ? 2 : ($sesionesFaltadas >= 3 ? 1 : 0);
            $riskScore += $semanasConFalta >= 3 ? 2 : ($semanasConFalta >= 2 ? 1 : 0);
            $riskScore += $totalRetardosSemaforo >= 3 ? 1 : 0;
            $riskScore += $incidenciasAbiertasSemaforo >= 2 ? 2 : ($incidenciasAbiertasSemaforo >= 1 ? 1 : 0);

            $riskLevel = 'BAJO';
            $riskClass = 'success';
            $recommendation = 'Monitoreo regular en tutoria y seguimiento quincenal.';

            if ($riskScore >= 6) {
                $riskLevel = 'ALTO';
                $riskClass = 'danger';
                $recommendation = 'Intervencion inmediata: cita con familia, orientacion y plan de regularizacion semanal.';
                $semaforoTotals['alto']++;
            } elseif ($riskScore >= 3) {
                $riskLevel = 'MEDIO';
                $riskClass = 'warning';
                $recommendation = 'Cita preventiva en orientacion y seguimiento semanal por docente tutor.';
                $semaforoTotals['medio']++;
            } else {
                $semaforoTotals['bajo']++;
            }

            $row['risk_score'] = $riskScore;
            $row['risk_level'] = $riskLevel;
            $row['risk_class'] = $riskClass;
            $row['recommendation'] = $recommendation;
            $semaforoRows[] = $row;
        }

        usort(
            $semaforoRows,
            static function (array $left, array $right): int {
                $leftScore = (int)($left['risk_score'] ?? 0);
                $rightScore = (int)($right['risk_score'] ?? 0);
                if ($leftScore !== $rightScore) {
                    return $rightScore <=> $leftScore;
                }

                $leftSemanas = (int)($left['semanas_con_falta'] ?? 0);
                $rightSemanas = (int)($right['semanas_con_falta'] ?? 0);
                if ($leftSemanas !== $rightSemanas) {
                    return $rightSemanas <=> $leftSemanas;
                }

                $leftFaltas = (int)($left['total_faltas'] ?? 0);
                $rightFaltas = (int)($right['total_faltas'] ?? 0);
                if ($leftFaltas !== $rightFaltas) {
                    return $rightFaltas <=> $leftFaltas;
                }

                return strcmp((string)($left['no_control'] ?? ''), (string)($right['no_control'] ?? ''));
            }
        );

        $semaforoRows = array_slice($semaforoRows, 0, $limite);
    }

    if ($showDetalleTable) {
        $detalleRows = $fetchRows(
            $link,
            'SELECT
                ia.id,
                ia.fecha_hora,
                ia.estatus,
                ia.descripcion,
                ia.acciones_tomadas,
                ti.codigo AS tipo_codigo,
                ti.nombre AS tipo_nombre,
                a.no_control,
                p.nombre,
                p.apellido_paterno,
                p.apellido_materno' . $contextSelect . $detailAcademicSelect . ',
                CASE
                    WHEN ia.acciones_tomadas = "PASE_LISTA:S1" THEN "Sesion 1"
                    WHEN ia.acciones_tomadas = "PASE_LISTA:S2" THEN "Sesion 2"
                    WHEN ia.acciones_tomadas = "PASE_LISTA:S3" THEN "Sesion 3"
                    WHEN ia.acciones_tomadas = "PASE_LISTA:S4" THEN "Sesion 4"
                    ELSE "N/A"
                END AS sesion_label,
                TIME_FORMAT(ia.fecha_hora, "%H:%i") AS hora_evento
            FROM incidencias_aula ia
            INNER JOIN tipos_incidencia ti ON ti.id = ia.tipo_incidencia_id
            INNER JOIN alumnos a ON a.id = ia.alumno_id
            INNER JOIN personas p ON p.id = a.persona_id' . $contextJoins
            . $academicJoins
            . $baseStudentsWhere
            . $tipoFilterSql
            . ' ORDER BY ia.fecha_hora DESC, ia.id DESC
            LIMIT ' . $limite
        );
    }
}

$commonFilterParams = [
    'periodo_id' => $periodoFilterId,
    'fecha_desde' => $fechaDesde,
    'fecha_hasta' => $fechaHasta,
    'alumno_id' => $alumnoFilterId > 0 ? $alumnoFilterId : null,
    'carrera_id' => $hasEnrollmentContext ? $carreraFilterId : null,
    'grupo_id' => $hasEnrollmentContext ? $grupoFilterId : null,
    'estatus_inscripcion' => $hasEnrollmentContext ? $estatusInscripcion : null,
    'materia_id' => $hasDocenteMateriaContext ? $materiaFilterId : null,
    'docente_id' => $hasDocenteMateriaContext ? $docenteFilterId : null,
    'tipo_codigo' => $tipoCodigo,
    'sesion' => $sesionFilter > 0 ? $sesionFilter : null,
    'limite' => $limite,
    'umbral_faltas' => $umbralFaltas,
    'umbral_incidencias' => $umbralIncidencias,
];

$submenuUrls = [
    'resumen' => $buildOrientationUrl(array_merge($commonFilterParams, ['vista' => 'resumen'])),
    'faltas' => $buildOrientationUrl(array_merge($commonFilterParams, ['vista' => 'faltas'])),
    'incidencias' => $buildOrientationUrl(array_merge($commonFilterParams, ['vista' => 'incidencias'])),
    'alertas' => $buildOrientationUrl(array_merge($commonFilterParams, ['vista' => 'alertas'])),
    'detalle' => $buildOrientationUrl(array_merge($commonFilterParams, ['vista' => 'detalle'])),
    'semaforo' => $buildOrientationUrl(array_merge($commonFilterParams, ['vista' => 'semaforo'])),
];

$filtrosActivos = [
    'Periodo: ' . $periodoSeleccionadoLabel,
    'Alumno: ' . $alumnoSeleccionadoLabel,
    'Fechas: ' . $fechaSeleccionadaLabel,
    'Sesion: ' . $sesionSeleccionadaLabel,
    'Tipo: ' . $tipoSeleccionadoLabel,
    'Limite: Top ' . $limite,
    'Umbral faltas: >= ' . $umbralFaltas,
    'Umbral incidencias: >= ' . $umbralIncidencias,
];

if ($hasEnrollmentContext) {
    $filtrosActivos[] = 'Carrera: ' . $carreraSeleccionadaLabel;
    $filtrosActivos[] = 'Grupo: ' . $grupoSeleccionadoLabel;
    $filtrosActivos[] = 'Estatus inscripcion: ' . $estatusSeleccionadoLabel;
}

if ($hasDocenteMateriaContext) {
    $filtrosActivos[] = 'Materia: ' . $materiaSeleccionadaLabel;
    $filtrosActivos[] = 'Docente: ' . $docenteSeleccionadoLabel;
}

ob_start();
?>
<?php if ($warningMessage !== null): ?>
    <div class="alert alert-warning reveal" role="alert">
        <?php echo htmlspecialchars($warningMessage); ?>
    </div>
<?php endif; ?>

<?php if (is_array($selectedAlumno)): ?>
    <?php
    $selectedAlumnoNombre = $buildPersonName($selectedAlumno);
    $selectedAlumnoNoControl = trim((string)($selectedAlumno['no_control'] ?? ''));
    $clearAlumnoUrl = $buildOrientationUrl(array_merge($commonFilterParams, ['alumno_id' => null]));
    ?>
    <div class="alert alert-info reveal d-flex flex-wrap justify-content-between align-items-center gap-2" role="alert">
        <span>Vista enfocada en alumno: <strong><?php echo htmlspecialchars(trim($selectedAlumnoNoControl . ' - ' . $selectedAlumnoNombre)); ?></strong></span>
        <a class="btn btn-sm btn-outline-brand" href="<?php echo htmlspecialchars($clearAlumnoUrl); ?>">Quitar filtro de alumno</a>
    </div>
<?php endif; ?>

<div class="card card-institucional reveal mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>Submenu de orientacion</span>
        <small class="text-muted">Accesos directos por vista</small>
    </div>
    <div class="card-body d-flex flex-wrap gap-2">
        <a class="btn <?php echo $vista === 'resumen' ? 'btn-brand' : 'btn-outline-brand'; ?>" href="<?php echo htmlspecialchars($submenuUrls['resumen']); ?>">Resumen general</a>
        <a class="btn <?php echo $vista === 'faltas' ? 'btn-brand' : 'btn-outline-brand'; ?>" href="<?php echo htmlspecialchars($submenuUrls['faltas']); ?>">Top faltas</a>
        <a class="btn <?php echo $vista === 'incidencias' ? 'btn-brand' : 'btn-outline-brand'; ?>" href="<?php echo htmlspecialchars($submenuUrls['incidencias']); ?>">Top incidencias</a>
        <a class="btn <?php echo $vista === 'alertas' ? 'btn-brand' : 'btn-outline-brand'; ?>" href="<?php echo htmlspecialchars($submenuUrls['alertas']); ?>">Alertas</a>
        <a class="btn <?php echo $vista === 'detalle' ? 'btn-brand' : 'btn-outline-brand'; ?>" href="<?php echo htmlspecialchars($submenuUrls['detalle']); ?>">Detalle por sesion</a>
        <a class="btn <?php echo $vista === 'semaforo' ? 'btn-brand' : 'btn-outline-brand'; ?>" href="<?php echo htmlspecialchars($submenuUrls['semaforo']); ?>">Semaforo</a>
    </div>
</div>

<div class="card card-institucional reveal mb-3">
    <div class="card-header">Filtros de seguimiento</div>
    <div class="card-body">
        <form class="row g-2 align-items-end" method="GET">
            <input type="hidden" name="vista" value="<?php echo htmlspecialchars($vista); ?>">

            <div class="col-12 col-lg-4">
                <label class="form-label">Periodo escolar</label>
                <select class="form-select" name="periodo_id">
                    <option value="0">Todos los periodos</option>
                    <?php foreach ($periodos as $periodo): ?>
                        <?php $periodoId = (int)($periodo['id'] ?? 0); ?>
                        <option value="<?php echo $periodoId; ?>" <?php echo ($periodoId === $periodoFilterId) ? 'selected' : ''; ?>>
                            <?php
                            $periodoEstado = strtoupper((string)($periodo['estado'] ?? ''));
                            $periodoLabel = trim((string)($periodo['clave'] ?? '') . ' - ' . (string)($periodo['nombre'] ?? 'Periodo'));
                            echo htmlspecialchars($periodoLabel . ' (' . $periodoEstado . ')');
                            ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-lg-2">
                <label class="form-label">Fecha desde</label>
                <input class="form-control" type="date" name="fecha_desde" value="<?php echo htmlspecialchars($fechaDesde); ?>">
            </div>

            <div class="col-6 col-lg-2">
                <label class="form-label">Fecha hasta</label>
                <input class="form-control" type="date" name="fecha_hasta" value="<?php echo htmlspecialchars($fechaHasta); ?>">
            </div>

            <?php if ($hasEnrollmentContext): ?>
                <div class="col-12 col-md-6 col-lg-3">
                    <label class="form-label">Carrera</label>
                    <select class="form-select" name="carrera_id">
                        <option value="0">Todas las carreras</option>
                        <?php foreach ($carreras as $carrera): ?>
                            <?php $carreraId = (int)($carrera['id'] ?? 0); ?>
                            <option value="<?php echo $carreraId; ?>" <?php echo ($carreraId === $carreraFilterId) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars(trim((string)($carrera['clave'] ?? '') . ' - ' . (string)($carrera['nombre'] ?? 'Carrera'))); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12 col-md-6 col-lg-3">
                    <label class="form-label">Grupo</label>
                    <select class="form-select" name="grupo_id">
                        <option value="0">Todos los grupos</option>
                        <?php foreach ($grupos as $grupo): ?>
                            <?php $grupoId = (int)($grupo['id'] ?? 0); ?>
                            <option value="<?php echo $grupoId; ?>" <?php echo ($grupoId === $grupoFilterId) ? 'selected' : ''; ?>>
                                <?php
                                $labelGrupo = trim(
                                    (string)($grupo['semestre'] ?? '')
                                    . (string)($grupo['grupo'] ?? '')
                                    . ' '
                                    . (string)($grupo['turno'] ?? '')
                                    . ' | '
                                    . (string)($grupo['carrera_nombre'] ?? '')
                                );
                                echo htmlspecialchars($labelGrupo);
                                ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <?php if ($hasDocenteMateriaContext): ?>
                <div class="col-12 col-md-6 col-lg-3">
                    <label class="form-label">Materia</label>
                    <select class="form-select" name="materia_id">
                        <option value="0">Todas las materias</option>
                        <?php foreach ($materias as $materia): ?>
                            <?php $materiaId = (int)($materia['id'] ?? 0); ?>
                            <option value="<?php echo $materiaId; ?>" <?php echo ($materiaId === $materiaFilterId) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars(trim((string)($materia['clave'] ?? '') . ' - ' . (string)($materia['nombre'] ?? 'Materia'))); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12 col-md-6 col-lg-3">
                    <label class="form-label">Docente que reporta</label>
                    <select class="form-select" name="docente_id">
                        <option value="0">Todos los docentes</option>
                        <?php foreach ($docentes as $docente): ?>
                            <?php
                            $docenteId = (int)($docente['id'] ?? 0);
                            $docenteNombre = trim(implode(' ', array_filter([
                                (string)($docente['nombre'] ?? ''),
                                (string)($docente['apellido_paterno'] ?? ''),
                                (string)($docente['apellido_materno'] ?? ''),
                            ])));
                            $docenteOption = trim((string)($docente['numero_empleado'] ?? '') . ' - ' . ($docenteNombre !== '' ? $docenteNombre : 'Docente'));
                            ?>
                            <option value="<?php echo $docenteId; ?>" <?php echo ($docenteId === $docenteFilterId) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($docenteOption); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="col-6 col-md-4 col-lg-2">
                <label class="form-label">Tipo</label>
                <select class="form-select" name="tipo_codigo">
                    <?php foreach ($tipoOptions as $tipoOptionCode => $tipoOptionLabel): ?>
                        <option value="<?php echo htmlspecialchars($tipoOptionCode); ?>" <?php echo ($tipoOptionCode === $tipoCodigo) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($tipoOptionLabel); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-md-4 col-lg-2">
                <label class="form-label">Sesion</label>
                <select class="form-select" name="sesion">
                    <option value="0" <?php echo $sesionFilter === 0 ? 'selected' : ''; ?>>Todas</option>
                    <option value="1" <?php echo $sesionFilter === 1 ? 'selected' : ''; ?>>Sesion 1</option>
                    <option value="2" <?php echo $sesionFilter === 2 ? 'selected' : ''; ?>>Sesion 2</option>
                    <option value="3" <?php echo $sesionFilter === 3 ? 'selected' : ''; ?>>Sesion 3</option>
                    <option value="4" <?php echo $sesionFilter === 4 ? 'selected' : ''; ?>>Sesion 4</option>
                </select>
            </div>

            <div class="col-12 col-sm-6 col-lg-2">
                <label class="form-label">Limite</label>
                <select class="form-select" name="limite">
                    <?php foreach ($limitesPermitidos as $limitOption): ?>
                        <option value="<?php echo $limitOption; ?>" <?php echo ($limitOption === $limite) ? 'selected' : ''; ?>>
                            Top <?php echo $limitOption; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if ($hasEnrollmentContext): ?>
                <div class="col-12 col-md-6 col-lg-3">
                    <label class="form-label">Estatus inscripcion</label>
                    <select class="form-select" name="estatus_inscripcion">
                        <?php foreach ($estatusOptions as $estatusCodigo => $estatusLabel): ?>
                            <option value="<?php echo htmlspecialchars($estatusCodigo); ?>" <?php echo ($estatusCodigo === $estatusInscripcion) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($estatusLabel); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label">Umbral faltas</label>
                <input class="form-control" type="number" min="1" max="20" name="umbral_faltas" value="<?php echo $umbralFaltas; ?>">
            </div>

            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label">Umbral incidencias</label>
                <input class="form-control" type="number" min="1" max="20" name="umbral_incidencias" value="<?php echo $umbralIncidencias; ?>">
            </div>

            <div class="col-12 col-md-6 col-lg-3 d-grid">
                <button class="btn btn-brand" type="submit">Aplicar filtros</button>
            </div>

            <div class="col-12 col-md-6 col-lg-3 d-grid">
                <a class="btn btn-outline-brand" href="<?php echo htmlspecialchars($buildOrientationUrl(['vista' => $vista])); ?>">Limpiar filtros</a>
            </div>
        </form>

        <?php if (!$hasEnrollmentContext): ?>
            <p class="text-muted small mb-0 mt-2">El contexto de inscripciones/grupos/carreras no esta disponible. Solo se aplican filtros globales.</p>
        <?php endif; ?>

        <?php if (!$hasDocenteMateriaContext): ?>
            <p class="text-muted small mb-0 mt-2">No se detecto contexto de cargas/materias/docentes. Los filtros de materia y docente no estaran disponibles.</p>
        <?php endif; ?>

        <p class="text-muted small mb-0 mt-2"><?php echo htmlspecialchars(implode(' | ', $filtrosActivos)); ?></p>
    </div>
</div>

<div class="card card-institucional reveal mb-3">
    <div class="card-header"><?php echo htmlspecialchars((string)$currentViewMeta['title']); ?></div>
    <div class="card-body">
        <p class="text-muted mb-0"><?php echo htmlspecialchars((string)$currentViewMeta['description']); ?></p>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Casos en seguimiento</p>
            <p class="metric-value"><?php echo $formatMetric($stats['casos_seguimiento']); ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Incidencias abiertas</p>
            <p class="metric-value"><?php echo $formatMetric($stats['incidencias_abiertas']); ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Faltas registradas</p>
            <p class="metric-value"><?php echo $formatMetric($stats['faltas_registradas']); ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Alumnos en alerta</p>
            <p class="metric-value"><?php echo $formatMetric($stats['alumnos_alerta']); ?></p>
        </div>
    </div>
</div>

<?php if ($showSemaforoSection): ?>
    <div class="card card-institucional reveal mb-3">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Semaforo de riesgo estudiantil</span>
            <small class="text-muted"><?php echo htmlspecialchars($semaforoWindowLabel); ?></small>
        </div>
        <div class="card-body p-0">
            <div class="row g-2 px-3 pt-3 pb-2">
                <div class="col-12 col-md-4">
                    <div class="metric-card py-2">
                        <p class="metric-label">Riesgo alto</p>
                        <p class="metric-value text-danger mb-0"><?php echo number_format((int)$semaforoTotals['alto']); ?></p>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="metric-card py-2">
                        <p class="metric-label">Riesgo medio</p>
                        <p class="metric-value text-warning mb-0"><?php echo number_format((int)$semaforoTotals['medio']); ?></p>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="metric-card py-2">
                        <p class="metric-label">Riesgo bajo</p>
                        <p class="metric-value text-success mb-0"><?php echo number_format((int)$semaforoTotals['bajo']); ?></p>
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-institucional mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>No. control</th>
                            <th>Alumno</th>
                            <th>Grupo / carrera</th>
                            <th>Riesgo</th>
                            <th>Puntaje</th>
                            <th>Faltas</th>
                            <th>Sesiones con falta</th>
                            <th>Semanas con falta</th>
                            <th>Ultima clase / docente</th>
                            <th>Accion recomendada</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($semaforoRows === []): ?>
                            <tr>
                                <td colspan="10" class="text-center text-muted py-3">No hay datos suficientes para calcular semaforo con los filtros actuales.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($semaforoRows as $row): ?>
                                <?php
                                $alumnoIdRow = (int)($row['alumno_id'] ?? 0);
                                [$grupoCarrera, $estatusInscripcionRow] = $buildGroupCareerLabel($row);
                                $riskLevel = (string)($row['risk_level'] ?? 'BAJO');
                                $riskClass = (string)($row['risk_class'] ?? 'success');
                                $riskScore = (int)($row['risk_score'] ?? 0);
                                $ultimaMateria = trim((string)($row['ultima_materia'] ?? 'Sin materia'));
                                $ultimoDocente = trim((string)($row['ultimo_docente'] ?? 'Sin docente'));
                                $traceUrl = $buildOrientationUrl(array_merge($commonFilterParams, [
                                    'vista' => 'detalle',
                                    'alumno_id' => $alumnoIdRow > 0 ? $alumnoIdRow : null,
                                    'tipo_codigo' => '',
                                    'limite' => 50,
                                ]));
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars((string)($row['no_control'] ?? '')); ?></td>
                                    <td><?php echo htmlspecialchars($buildPersonName($row)); ?></td>
                                    <td>
                                        <div><?php echo htmlspecialchars($grupoCarrera); ?></div>
                                        <small class="text-muted">Inscripcion: <?php echo htmlspecialchars($estatusInscripcionRow); ?></small>
                                    </td>
                                    <td><span class="status-pill <?php echo htmlspecialchars($riskClass); ?>"><?php echo htmlspecialchars($riskLevel); ?></span></td>
                                    <td><?php echo $riskScore; ?></td>
                                    <td><?php echo (int)($row['total_faltas'] ?? 0); ?></td>
                                    <td><?php echo (int)($row['sesiones_faltadas'] ?? 0); ?></td>
                                    <td><?php echo (int)($row['semanas_con_falta'] ?? 0); ?></td>
                                    <td>
                                        <div><?php echo htmlspecialchars($ultimaMateria !== '' ? $ultimaMateria : 'Sin materia'); ?></div>
                                        <small class="text-muted"><?php echo htmlspecialchars($ultimoDocente !== '' ? $ultimoDocente : 'Sin docente'); ?></small>
                                    </td>
                                    <td>
                                        <div><?php echo htmlspecialchars((string)($row['recommendation'] ?? 'Monitoreo regular.')); ?></div>
                                        <a class="btn btn-sm btn-outline-brand mt-2" href="<?php echo htmlspecialchars($traceUrl); ?>">Ver trazabilidad</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <?php if ($showFaltasTable): ?>
        <div class="<?php echo $vista === 'resumen' ? 'col-12 col-xl-6' : 'col-12'; ?> reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Alumnos con mas faltas</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-institucional mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th>No. control</th>
                                    <th>Alumno</th>
                                    <th>Grupo / carrera</th>
                                    <th>Materia / docente</th>
                                    <th>Faltas</th>
                                    <th>Ultima falta</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($topFaltas === []): ?>
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-3">Sin faltas registradas para el filtro actual.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($topFaltas as $row): ?>
                                        <?php
                                        $totalFaltas = (int)($row['total_faltas'] ?? 0);
                                        $pillClass = $totalFaltas >= max(8, $umbralFaltas + 3) ? 'danger' : ($totalFaltas >= max(4, $umbralFaltas) ? 'warning' : 'success');
                                        [$grupoCarrera, $estatusInscripcionRow] = $buildGroupCareerLabel($row);
                                        $materiasResumen = trim((string)($row['materias_resumen'] ?? 'Sin materia'));
                                        $docentesResumen = trim((string)($row['docentes_resumen'] ?? 'Sin docente'));
                                        $materiasDistintas = (int)($row['materias_distintas'] ?? 0);
                                        $docentesDistintos = (int)($row['docentes_distintos'] ?? 0);
                                        $ultimaMateria = trim((string)($row['ultima_materia'] ?? $materiasResumen));
                                        $ultimoDocente = trim((string)($row['ultimo_docente'] ?? $docentesResumen));
                                        $detalleAlumnoUrl = $buildOrientationUrl(array_merge($commonFilterParams, [
                                            'vista' => 'detalle',
                                            'alumno_id' => (int)($row['alumno_id'] ?? 0),
                                            'tipo_codigo' => 'ASISTENCIA',
                                            'limite' => 50,
                                        ]));
                                        ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars((string)($row['no_control'] ?? '')); ?></td>
                                            <td><?php echo htmlspecialchars($buildPersonName($row)); ?></td>
                                            <td>
                                                <div><?php echo htmlspecialchars($grupoCarrera); ?></div>
                                                <small class="text-muted">Inscripcion: <?php echo htmlspecialchars($estatusInscripcionRow); ?></small>
                                            </td>
                                            <td>
                                                <div><strong>Ultima clase:</strong> <?php echo htmlspecialchars($ultimaMateria !== '' ? $ultimaMateria : 'Sin materia'); ?></div>
                                                <div class="text-muted small"><strong>Reporto:</strong> <?php echo htmlspecialchars($ultimoDocente !== '' ? $ultimoDocente : 'Sin docente'); ?></div>
                                                <div><strong>Materia:</strong> <?php echo htmlspecialchars($materiasResumen !== '' ? $materiasResumen : 'Sin materia'); ?></div>
                                                <div class="text-muted small"><strong>Docente:</strong> <?php echo htmlspecialchars($docentesResumen !== '' ? $docentesResumen : 'Sin docente'); ?></div>
                                                <?php if ($materiasDistintas > 2 || $docentesDistintos > 2): ?>
                                                    <small class="text-muted">Contexto ampliado: <?php echo $materiasDistintas; ?> materias, <?php echo $docentesDistintos; ?> docentes.</small>
                                                <?php endif; ?>
                                                <div class="mt-2">
                                                    <a class="btn btn-sm btn-outline-brand" href="<?php echo htmlspecialchars($detalleAlumnoUrl); ?>">Ver bitacora del alumno</a>
                                                </div>
                                            </td>
                                            <td><span class="status-pill <?php echo $pillClass; ?>"><?php echo $totalFaltas; ?></span></td>
                                            <td><?php echo htmlspecialchars((string)($row['ultima_falta'] ?? '')); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($showIncidenciasTable): ?>
        <div class="<?php echo $vista === 'resumen' ? 'col-12 col-xl-6' : 'col-12'; ?> reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Alumnos con mas incidencias</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-institucional mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th>No. control</th>
                                    <th>Alumno</th>
                                    <th>Grupo / carrera</th>
                                    <th>Total</th>
                                    <th>Abiertas</th>
                                    <th>Prioridad</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($topIncidencias === []): ?>
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-3">Sin incidencias academicas registradas para el filtro actual.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($topIncidencias as $row): ?>
                                        <?php
                                        $totalIncidencias = (int)($row['total_incidencias'] ?? 0);
                                        $totalAbiertas = (int)($row['total_abiertas'] ?? 0);
                                        $priorityLabel = 'BAJA';
                                        $priorityClass = 'success';
                                        if ($totalAbiertas >= 2 || $totalIncidencias >= ($umbralIncidencias + 2)) {
                                            $priorityLabel = 'ALTA';
                                            $priorityClass = 'danger';
                                        } elseif ($totalAbiertas >= 1 || $totalIncidencias >= ($umbralIncidencias + 1)) {
                                            $priorityLabel = 'MEDIA';
                                            $priorityClass = 'warning';
                                        }

                                        [$grupoCarrera, $estatusInscripcionRow] = $buildGroupCareerLabel($row);
                                        ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars((string)($row['no_control'] ?? '')); ?></td>
                                            <td><?php echo htmlspecialchars($buildPersonName($row)); ?></td>
                                            <td>
                                                <div><?php echo htmlspecialchars($grupoCarrera); ?></div>
                                                <small class="text-muted">Inscripcion: <?php echo htmlspecialchars($estatusInscripcionRow); ?></small>
                                            </td>
                                            <td><?php echo $totalIncidencias; ?></td>
                                            <td><?php echo $totalAbiertas; ?></td>
                                            <td><span class="status-pill <?php echo $priorityClass; ?>"><?php echo $priorityLabel; ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php if ($showAlertasTable): ?>
    <div class="card card-institucional reveal mb-3">
        <div class="card-header">Alumnos en alerta (segun filtros)</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-institucional mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>No. control</th>
                            <th>Alumno</th>
                            <th>Grupo / carrera</th>
                            <th>Faltas</th>
                            <th>Incidencias</th>
                            <th>Abiertas</th>
                            <th>Prioridad</th>
                            <th>Ultimo evento</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($alertasRows === []): ?>
                            <tr>
                                <td colspan="8" class="text-center text-muted py-3">No hay alumnos que superen los umbrales de alerta con el filtro actual.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($alertasRows as $row): ?>
                                <?php
                                $totalFaltas = (int)($row['total_faltas'] ?? 0);
                                $totalIncidencias = (int)($row['total_incidencias'] ?? 0);
                                $totalAbiertas = (int)($row['total_abiertas'] ?? 0);

                                $priorityLabel = 'BAJA';
                                $priorityClass = 'success';
                                if ($totalAbiertas >= 2 || $totalIncidencias >= ($umbralIncidencias + 2) || $totalFaltas >= ($umbralFaltas + 4)) {
                                    $priorityLabel = 'ALTA';
                                    $priorityClass = 'danger';
                                } elseif ($totalAbiertas >= 1 || $totalIncidencias >= ($umbralIncidencias + 1) || $totalFaltas >= ($umbralFaltas + 2)) {
                                    $priorityLabel = 'MEDIA';
                                    $priorityClass = 'warning';
                                }

                                [$grupoCarrera, $estatusInscripcionRow] = $buildGroupCareerLabel($row);
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars((string)($row['no_control'] ?? '')); ?></td>
                                    <td><?php echo htmlspecialchars($buildPersonName($row)); ?></td>
                                    <td>
                                        <div><?php echo htmlspecialchars($grupoCarrera); ?></div>
                                        <small class="text-muted">Inscripcion: <?php echo htmlspecialchars($estatusInscripcionRow); ?></small>
                                    </td>
                                    <td><?php echo $totalFaltas; ?></td>
                                    <td><?php echo $totalIncidencias; ?></td>
                                    <td><?php echo $totalAbiertas; ?></td>
                                    <td><span class="status-pill <?php echo $priorityClass; ?>"><?php echo $priorityLabel; ?></span></td>
                                    <td><?php echo htmlspecialchars((string)($row['ultimo_evento'] ?? '')); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ($showDetalleTable): ?>
    <div class="card card-institucional reveal mb-3">
        <div class="card-header">Bitacora de registros por materia, docente y sesion</div>
        <div class="card-body p-0">
            <p class="text-muted small px-3 pt-3 mb-2">Cuando el tipo es <strong>ASISTENCIA</strong> y la sesion es S1-S4, el registro representa una falta en esa clase/hora.</p>
            <div class="table-responsive">
                <table class="table table-institucional mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Fecha / hora</th>
                            <th>Sesion</th>
                            <th>Tipo</th>
                            <th>Alumno</th>
                            <th>Materia</th>
                            <th>Docente que reporta</th>
                            <th>Grupo / carrera</th>
                            <th>Estatus</th>
                            <th>Detalle</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($detalleRows === []): ?>
                            <tr>
                                <td colspan="9" class="text-center text-muted py-3">No hay registros en la bitacora para el filtro actual.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($detalleRows as $row): ?>
                                <?php
                                [$grupoCarrera, $estatusInscripcionRow] = $buildGroupCareerLabel($row);
                                $materiaLabel = trim((string)($row['materia_clave'] ?? '') . ' ' . (string)($row['materia_nombre'] ?? 'Sin materia'));
                                $docenteLabel = trim((string)($row['docente_numero'] ?? '') . ' ' . (string)($row['docente_nombre'] ?? 'Sin docente'));
                                $tipoLabel = trim((string)($row['tipo_codigo'] ?? '') . ' - ' . (string)($row['tipo_nombre'] ?? 'Tipo'));
                                $estatusIncidencia = strtoupper(trim((string)($row['estatus'] ?? '')));
                                $estatusClass = $estatusIncidencia === 'ABIERTA'
                                    ? 'danger'
                                    : ($estatusIncidencia === 'EN_SEGUIMIENTO' ? 'warning' : 'success');
                                ?>
                                <tr>
                                    <td>
                                        <div><?php echo htmlspecialchars((string)($row['fecha_hora'] ?? '')); ?></div>
                                        <small class="text-muted">Hora: <?php echo htmlspecialchars((string)($row['hora_evento'] ?? '--:--')); ?></small>
                                    </td>
                                    <td><?php echo htmlspecialchars((string)($row['sesion_label'] ?? 'N/A')); ?></td>
                                    <td><?php echo htmlspecialchars($tipoLabel); ?></td>
                                    <td>
                                        <div><?php echo htmlspecialchars($buildPersonName($row)); ?></div>
                                        <small class="text-muted">No. control: <?php echo htmlspecialchars((string)($row['no_control'] ?? '')); ?></small>
                                    </td>
                                    <td><?php echo htmlspecialchars($materiaLabel !== '' ? $materiaLabel : 'Sin materia'); ?></td>
                                    <td><?php echo htmlspecialchars($docenteLabel !== '' ? $docenteLabel : 'Sin docente'); ?></td>
                                    <td>
                                        <div><?php echo htmlspecialchars($grupoCarrera); ?></div>
                                        <small class="text-muted">Inscripcion: <?php echo htmlspecialchars($estatusInscripcionRow); ?></small>
                                    </td>
                                    <td><span class="status-pill <?php echo $estatusClass; ?>"><?php echo htmlspecialchars($estatusIncidencia !== '' ? $estatusIncidencia : 'SIN_ESTATUS'); ?></span></td>
                                    <td>
                                        <div><?php echo htmlspecialchars((string)($row['descripcion'] ?? '')); ?></div>
                                        <small class="text-muted">Accion: <?php echo htmlspecialchars((string)($row['acciones_tomadas'] ?? '')); ?></small>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="card card-institucional reveal">
    <div class="card-header">Criterio sugerido de seguimiento</div>
    <div class="card-body">
        <p class="mb-2">Prioriza intervencion cuando se detecte alguna de estas condiciones:</p>
        <ul class="mb-0 text-muted">
            <li><?php echo $umbralFaltas; ?> o mas faltas acumuladas en el periodo.</li>
            <li><?php echo $umbralIncidencias; ?> o mas incidencias academicas o disciplinarias.</li>
            <li>Incidencias abiertas con tipo que requiere seguimiento.</li>
        </ul>
    </div>
</div>
<?php
$contentHtml = (string)ob_get_clean();

render_app_layout([
    'pageTitle' => 'Modulo Orientacion',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'orientacion',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio'],
        ['label' => 'Orientacion'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
