<?php
declare(strict_types=1);

require_once __DIR__ . '/Auth.php';

if (!function_exists('docente_build_person_name')) {
    function docente_build_person_name(array $row): string
    {
        return trim(implode(' ', array_filter([
            (string)($row['nombre'] ?? ''),
            (string)($row['apellido_paterno'] ?? ''),
            (string)($row['apellido_materno'] ?? ''),
        ])));
    }
}

if (!function_exists('docente_fetch_context')) {
    function docente_fetch_context(mysqli $db, ?array $user = null): ?array
    {
        $user = $user ?? auth_current_user();
        if (!is_array($user)) {
            return null;
        }

        $sql = 'SELECT
                    d.id AS docente_id,
                    d.persona_id,
                    d.numero_empleado,
                    d.activo,
                    p.curp,
                    p.nombre,
                    p.apellido_paterno,
                    p.apellido_materno,
                    p.correo,
                    p.telefono
                FROM docentes d
                INNER JOIN personas p ON p.id = d.persona_id
                WHERE %s
                LIMIT 1';

        $stmt = null;

        if (!empty($user['persona_id']) && is_numeric($user['persona_id'])) {
            $stmt = $db->prepare(sprintf($sql, 'd.persona_id = ? AND d.activo = 1'));
            if (!$stmt) {
                return null;
            }
            $personaId = (int)$user['persona_id'];
            $stmt->bind_param('i', $personaId);
        } elseif (!empty($user['id']) && is_numeric($user['id'])) {
            $sqlByUser = 'SELECT
                            d.id AS docente_id,
                            d.persona_id,
                            d.numero_empleado,
                            d.activo,
                            p.curp,
                            p.nombre,
                            p.apellido_paterno,
                            p.apellido_materno,
                            p.correo,
                            p.telefono
                          FROM docentes d
                          INNER JOIN personas p ON p.id = d.persona_id
                          INNER JOIN usuarios u ON u.persona_id = d.persona_id
                          WHERE u.id = ? AND d.activo = 1
                          LIMIT 1';
            $stmt = $db->prepare($sqlByUser);
            if (!$stmt) {
                return null;
            }
            $userId = (int)$user['id'];
            $stmt->bind_param('i', $userId);
        } elseif (!empty($user['curp'])) {
            $stmt = $db->prepare(sprintf($sql, 'UPPER(p.curp) = ? AND d.activo = 1'));
            if (!$stmt) {
                return null;
            }
            $curp = strtoupper((string)$user['curp']);
            $stmt->bind_param('s', $curp);
        } else {
            return null;
        }

        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result ? $result->fetch_assoc() : null;
        $stmt->close();

        return is_array($row) ? $row : null;
    }
}

if (!function_exists('docente_fetch_cargas')) {
    function docente_fetch_cargas(mysqli $db, int $docenteId): array
    {
        $sql = 'SELECT
                    cd.id AS carga_docente_id,
                    cd.periodo_id,
                    cd.grupo_id,
                    cd.materia_id,
                    m.clave AS materia_clave,
                    m.nombre AS materia_nombre,
                    g.semestre,
                    g.grupo,
                    g.turno,
                    c.clave AS carrera_clave,
                    c.nombre AS carrera_nombre,
                    pe.clave AS periodo_clave,
                    pe.nombre AS periodo_nombre,
                    (
                        SELECT COUNT(*)
                        FROM inscripciones i
                        WHERE i.grupo_id = cd.grupo_id
                          AND i.estatus IN ("INSCRITO", "REINSCRITO")
                    ) AS total_alumnos
                FROM cargas_docentes cd
                INNER JOIN materias m ON m.id = cd.materia_id
                INNER JOIN grupos g ON g.id = cd.grupo_id
                LEFT JOIN carreras c ON c.id = g.carrera_id
                LEFT JOIN periodos_escolares pe ON pe.id = cd.periodo_id
                WHERE cd.docente_id = ?
                  AND cd.estatus = "ACTIVA"
                ORDER BY pe.fecha_inicio DESC, g.semestre ASC, g.grupo ASC, m.nombre ASC';

        $stmt = $db->prepare($sql);
        if (!$stmt) {
            return [];
        }

        $stmt->bind_param('i', $docenteId);
        $stmt->execute();
        $result = $stmt->get_result();

        $rows = [];
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }
        }

        $stmt->close();
        return $rows;
    }
}

if (!function_exists('docente_fetch_carga_detail')) {
    function docente_fetch_carga_detail(mysqli $db, int $cargaDocenteId, int $docenteId): ?array
    {
        $sql = 'SELECT
                    cd.id AS carga_docente_id,
                    cd.docente_id,
                    cd.periodo_id,
                    cd.grupo_id,
                    cd.materia_id,
                    m.clave AS materia_clave,
                    m.nombre AS materia_nombre,
                    g.semestre,
                    g.grupo,
                    g.turno,
                    c.clave AS carrera_clave,
                    c.nombre AS carrera_nombre,
                    pe.clave AS periodo_clave,
                    pe.nombre AS periodo_nombre
                FROM cargas_docentes cd
                INNER JOIN materias m ON m.id = cd.materia_id
                INNER JOIN grupos g ON g.id = cd.grupo_id
                LEFT JOIN carreras c ON c.id = g.carrera_id
                LEFT JOIN periodos_escolares pe ON pe.id = cd.periodo_id
                WHERE cd.id = ?
                  AND cd.docente_id = ?
                  AND cd.estatus = "ACTIVA"
                LIMIT 1';

        $stmt = $db->prepare($sql);
        if (!$stmt) {
            return null;
        }

        $stmt->bind_param('ii', $cargaDocenteId, $docenteId);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result ? $result->fetch_assoc() : null;
        $stmt->close();

        return is_array($row) ? $row : null;
    }
}

if (!function_exists('docente_fetch_alumnos_carga')) {
    function docente_fetch_alumnos_carga(mysqli $db, int $cargaDocenteId): array
    {
        $sql = 'SELECT
                    a.id AS alumno_id,
                    a.no_control,
                    p.curp,
                    p.nombre,
                    p.apellido_paterno,
                    p.apellido_materno,
                    i.estatus AS inscripcion_estatus
                FROM inscripciones i
                INNER JOIN alumnos a ON a.id = i.alumno_id
                INNER JOIN personas p ON p.id = a.persona_id
                WHERE i.grupo_id = (
                    SELECT cd.grupo_id
                    FROM cargas_docentes cd
                    WHERE cd.id = ?
                    LIMIT 1
                )
                  AND i.estatus IN ("INSCRITO", "REINSCRITO")
                ORDER BY p.apellido_paterno ASC, p.apellido_materno ASC, p.nombre ASC';

        $stmt = $db->prepare($sql);
        if (!$stmt) {
            return [];
        }

        $stmt->bind_param('i', $cargaDocenteId);
        $stmt->execute();
        $result = $stmt->get_result();

        $rows = [];
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }
        }

        $stmt->close();
        return $rows;
    }
}

if (!function_exists('docente_attendance_session_token')) {
    function docente_attendance_session_token(int $sesion): string
    {
        return 'PASE_LISTA:S' . max(1, min(4, $sesion));
    }
}

if (!function_exists('docente_attendance_session_time')) {
    function docente_attendance_session_time(int $sesion): string
    {
        return match (max(1, min(4, $sesion))) {
            1 => '07:00:00',
            2 => '08:00:00',
            3 => '09:00:00',
            default => '10:00:00',
        };
    }
}

if (!function_exists('docente_attendance_default_note')) {
    function docente_attendance_default_note(string $status, int $sesion): string
    {
        return match ($status) {
            'FALTA' => 'Falta registrada en sesion ' . $sesion,
            'RETARDO' => 'Retardo registrado en sesion ' . $sesion,
            'PERMISO' => 'Permiso registrado en sesion ' . $sesion,
            default => 'Registro de asistencia',
        };
    }
}

if (!function_exists('docente_ensure_attendance_types')) {
    function docente_ensure_attendance_types(mysqli $db): void
    {
        $sql = 'INSERT INTO tipos_incidencia (codigo, nombre, gravedad, requiere_seguimiento, activa)
                VALUES
                    ("ASISTENCIA", "Falta de asistencia", "MEDIA", 1, 1),
                    ("RETARDO", "Retardo en clase", "BAJA", 0, 1),
                    ("PERMISO", "Permiso de ausencia", "BAJA", 0, 1)
                ON DUPLICATE KEY UPDATE
                    nombre = VALUES(nombre),
                    gravedad = VALUES(gravedad),
                    requiere_seguimiento = VALUES(requiere_seguimiento),
                    activa = VALUES(activa)';

        $db->query($sql);
    }
}

if (!function_exists('docente_resolve_attendance_tipo_ids')) {
    function docente_resolve_attendance_tipo_ids(mysqli $db): array
    {
        docente_ensure_attendance_types($db);

        $sql = 'SELECT id, codigo
                FROM tipos_incidencia
                WHERE codigo IN ("ASISTENCIA", "RETARDO", "PERMISO")
                  AND activa = 1';

        $result = $db->query($sql);
        if (!$result) {
            return [];
        }

        $ids = [];
        while ($row = $result->fetch_assoc()) {
            if (!is_array($row)) {
                continue;
            }
            $ids[(string)$row['codigo']] = (int)$row['id'];
        }

        return $ids;
    }
}

if (!function_exists('docente_fetch_attendance_rows')) {
    function docente_fetch_attendance_rows(mysqli $db, int $cargaDocenteId, string $fecha, int $sesion): array
    {
        $token = docente_attendance_session_token($sesion);

        $sql = 'SELECT
                    ia.id,
                    ia.alumno_id,
                    ia.descripcion,
                    ti.codigo AS tipo_codigo
                FROM incidencias_aula ia
                INNER JOIN tipos_incidencia ti ON ti.id = ia.tipo_incidencia_id
                WHERE ia.carga_docente_id = ?
                  AND DATE(ia.fecha_hora) = ?
                  AND ia.acciones_tomadas = ?
                  AND ti.codigo IN ("ASISTENCIA", "RETARDO", "PERMISO")
                ORDER BY ia.id DESC';

        $stmt = $db->prepare($sql);
        if (!$stmt) {
            return [];
        }

        $stmt->bind_param('iss', $cargaDocenteId, $fecha, $token);
        $stmt->execute();
        $result = $stmt->get_result();

        $rows = [];
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                if (!is_array($row)) {
                    continue;
                }

                $alumnoId = (int)($row['alumno_id'] ?? 0);
                if ($alumnoId <= 0 || isset($rows[$alumnoId])) {
                    continue;
                }

                $rows[$alumnoId] = $row;
            }
        }

        $stmt->close();
        return $rows;
    }
}

if (!function_exists('docente_save_attendance')) {
    function docente_save_attendance(
        mysqli $db,
        array $docenteContext,
        int $cargaDocenteId,
        string $fecha,
        int $sesion,
        array $statuses,
        array $notes = []
    ): array {
        $docenteId = (int)($docenteContext['docente_id'] ?? 0);
        if ($docenteId <= 0) {
            return [
                'ok' => false,
                'message' => 'No se encontro docente valido para guardar lista.',
            ];
        }

        $carga = docente_fetch_carga_detail($db, $cargaDocenteId, $docenteId);
        if (!is_array($carga)) {
            return [
                'ok' => false,
                'message' => 'La carga seleccionada no pertenece al docente.',
            ];
        }

        $tipoIds = docente_resolve_attendance_tipo_ids($db);
        if (!isset($tipoIds['ASISTENCIA'], $tipoIds['RETARDO'], $tipoIds['PERMISO'])) {
            return [
                'ok' => false,
                'message' => 'No fue posible resolver tipos de incidencia para pase de lista.',
            ];
        }

        $alumnos = docente_fetch_alumnos_carga($db, $cargaDocenteId);
        if ($alumnos === []) {
            return [
                'ok' => false,
                'message' => 'No hay alumnos inscritos en la carga seleccionada.',
            ];
        }

        $alumnoIds = [];
        foreach ($alumnos as $alumno) {
            $alumnoId = (int)($alumno['alumno_id'] ?? 0);
            if ($alumnoId > 0) {
                $alumnoIds[$alumnoId] = true;
            }
        }

        $existingRows = docente_fetch_attendance_rows($db, $cargaDocenteId, $fecha, $sesion);
        $token = docente_attendance_session_token($sesion);
        $fechaHora = $fecha . ' ' . docente_attendance_session_time($sesion);
        $periodoId = (int)($carga['periodo_id'] ?? 0);

        if ($periodoId <= 0) {
            return [
                'ok' => false,
                'message' => 'La carga no tiene periodo valido para registrar asistencia.',
            ];
        }

        $inserted = 0;
        $updated = 0;
        $deleted = 0;

        $db->begin_transaction();
        try {
            foreach ($alumnoIds as $alumnoId => $_unused) {
                $status = strtoupper(trim((string)($statuses[$alumnoId] ?? 'PRESENTE')));
                if (!in_array($status, ['PRESENTE', 'FALTA', 'RETARDO', 'PERMISO'], true)) {
                    $status = 'PRESENTE';
                }

                $existing = $existingRows[$alumnoId] ?? null;

                if ($status === 'PRESENTE') {
                    if (is_array($existing) && isset($existing['id'])) {
                        $incidenciaId = (int)$existing['id'];
                        $stmtDelete = $db->prepare('DELETE FROM incidencias_aula WHERE id = ?');
                        if (!$stmtDelete) {
                            throw new RuntimeException('No se pudo preparar eliminacion de asistencia previa.');
                        }
                        $stmtDelete->bind_param('i', $incidenciaId);
                        $stmtDelete->execute();
                        $stmtDelete->close();
                        $deleted++;
                    }
                    continue;
                }

                $tipoCodigo = match ($status) {
                    'FALTA' => 'ASISTENCIA',
                    'RETARDO' => 'RETARDO',
                    default => 'PERMISO',
                };

                $tipoId = (int)($tipoIds[$tipoCodigo] ?? 0);
                if ($tipoId <= 0) {
                    continue;
                }

                $nota = trim((string)($notes[$alumnoId] ?? ''));
                if ($nota === '') {
                    $nota = docente_attendance_default_note($status, $sesion);
                }

                if (is_array($existing) && isset($existing['id'])) {
                    $incidenciaId = (int)$existing['id'];
                    $stmtUpdate = $db->prepare(
                        'UPDATE incidencias_aula
                         SET tipo_incidencia_id = ?,
                             periodo_id = ?,
                             fecha_hora = ?,
                             descripcion = ?,
                             docente_reporta_id = ?,
                             estatus = "ABIERTA"
                         WHERE id = ?'
                    );
                    if (!$stmtUpdate) {
                        throw new RuntimeException('No se pudo preparar actualizacion de asistencia.');
                    }

                    $stmtUpdate->bind_param(
                        'iissii',
                        $tipoId,
                        $periodoId,
                        $fechaHora,
                        $nota,
                        $docenteId,
                        $incidenciaId
                    );
                    $stmtUpdate->execute();
                    $stmtUpdate->close();
                    $updated++;
                    continue;
                }

                $stmtInsert = $db->prepare(
                    'INSERT INTO incidencias_aula (
                        tipo_incidencia_id,
                        periodo_id,
                        carga_docente_id,
                        alumno_id,
                        docente_reporta_id,
                        fecha_hora,
                        descripcion,
                        acciones_tomadas,
                        estatus
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, "ABIERTA")'
                );
                if (!$stmtInsert) {
                    throw new RuntimeException('No se pudo preparar registro de asistencia.');
                }

                $stmtInsert->bind_param(
                    'iiiiisss',
                    $tipoId,
                    $periodoId,
                    $cargaDocenteId,
                    $alumnoId,
                    $docenteId,
                    $fechaHora,
                    $nota,
                    $token
                );
                $stmtInsert->execute();
                $stmtInsert->close();
                $inserted++;
            }

            $db->commit();
        } catch (Throwable $e) {
            $db->rollback();
            return [
                'ok' => false,
                'message' => 'No se pudo guardar el pase de lista: ' . $e->getMessage(),
            ];
        }

        return [
            'ok' => true,
            'message' => 'Pase de lista guardado. Excepciones registradas: ' . ($inserted + $updated) . ', removidas: ' . $deleted . '.',
            'inserted' => $inserted,
            'updated' => $updated,
            'deleted' => $deleted,
        ];
    }
}

if (!function_exists('docente_fetch_tipos_incidencia')) {
    function docente_fetch_tipos_incidencia(mysqli $db, bool $includeAttendance = false): array
    {
        docente_ensure_attendance_types($db);

        $extra = $includeAttendance
            ? ''
            : ' AND codigo NOT IN ("ASISTENCIA", "RETARDO", "PERMISO")';

        $result = $db->query(
            'SELECT id, codigo, nombre, gravedad, requiere_seguimiento
             FROM tipos_incidencia
             WHERE activa = 1' . $extra . '
             ORDER BY nombre ASC'
        );

        if (!$result) {
            return [];
        }

        $rows = [];
        while ($row = $result->fetch_assoc()) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }
}

if (!function_exists('docente_registrar_incidencia')) {
    function docente_registrar_incidencia(
        mysqli $db,
        array $docenteContext,
        int $cargaDocenteId,
        int $tipoIncidenciaId,
        ?int $alumnoId,
        string $fechaHora,
        string $descripcion,
        string $accionesTomadas = ''
    ): array {
        $docenteId = (int)($docenteContext['docente_id'] ?? 0);
        if ($docenteId <= 0) {
            return [
                'ok' => false,
                'message' => 'No se encontro docente valido para registrar incidencia.',
            ];
        }

        $carga = docente_fetch_carga_detail($db, $cargaDocenteId, $docenteId);
        if (!is_array($carga)) {
            return [
                'ok' => false,
                'message' => 'La carga seleccionada no pertenece al docente.',
            ];
        }

        $periodoId = (int)($carga['periodo_id'] ?? 0);
        if ($periodoId <= 0) {
            return [
                'ok' => false,
                'message' => 'La carga seleccionada no tiene periodo valido.',
            ];
        }

        $stmtTipo = $db->prepare('SELECT id FROM tipos_incidencia WHERE id = ? AND activa = 1 LIMIT 1');
        if (!$stmtTipo) {
            return [
                'ok' => false,
                'message' => 'No se pudo validar el tipo de incidencia.',
            ];
        }

        $stmtTipo->bind_param('i', $tipoIncidenciaId);
        $stmtTipo->execute();
        $tipoResult = $stmtTipo->get_result();
        $tipoRow = $tipoResult ? $tipoResult->fetch_assoc() : null;
        $stmtTipo->close();

        if (!is_array($tipoRow)) {
            return [
                'ok' => false,
                'message' => 'Tipo de incidencia invalido o inactivo.',
            ];
        }

        if ($alumnoId !== null && $alumnoId > 0) {
            $stmtAlumno = $db->prepare(
                'SELECT i.alumno_id
                 FROM inscripciones i
                 INNER JOIN cargas_docentes cd ON cd.grupo_id = i.grupo_id
                 WHERE cd.id = ?
                   AND i.alumno_id = ?
                   AND i.estatus IN ("INSCRITO", "REINSCRITO")
                 LIMIT 1'
            );
            if (!$stmtAlumno) {
                return [
                    'ok' => false,
                    'message' => 'No se pudo validar alumno en la carga seleccionada.',
                ];
            }

            $stmtAlumno->bind_param('ii', $cargaDocenteId, $alumnoId);
            $stmtAlumno->execute();
            $alumnoResult = $stmtAlumno->get_result();
            $alumnoRow = $alumnoResult ? $alumnoResult->fetch_assoc() : null;
            $stmtAlumno->close();

            if (!is_array($alumnoRow)) {
                return [
                    'ok' => false,
                    'message' => 'El alumno seleccionado no pertenece al grupo de esta carga.',
                ];
            }
        } else {
            $alumnoId = null;
        }

        $descripcion = trim($descripcion);
        if ($descripcion === '') {
            return [
                'ok' => false,
                'message' => 'Describe la incidencia antes de guardar.',
            ];
        }

        $accionesTomadas = trim($accionesTomadas);

        if ($alumnoId !== null && $alumnoId > 0) {
            $stmtInsert = $db->prepare(
                'INSERT INTO incidencias_aula (
                    tipo_incidencia_id,
                    periodo_id,
                    carga_docente_id,
                    alumno_id,
                    docente_reporta_id,
                    fecha_hora,
                    descripcion,
                    acciones_tomadas,
                    estatus
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, "ABIERTA")'
            );

            if (!$stmtInsert) {
                return [
                    'ok' => false,
                    'message' => 'No se pudo preparar el registro de incidencia.',
                ];
            }

            $stmtInsert->bind_param(
                'iiiiisss',
                $tipoIncidenciaId,
                $periodoId,
                $cargaDocenteId,
                $alumnoId,
                $docenteId,
                $fechaHora,
                $descripcion,
                $accionesTomadas
            );

            $ok = $stmtInsert->execute();
            $stmtInsert->close();
        } else {
            $stmtInsert = $db->prepare(
                'INSERT INTO incidencias_aula (
                    tipo_incidencia_id,
                    periodo_id,
                    carga_docente_id,
                    alumno_id,
                    docente_reporta_id,
                    fecha_hora,
                    descripcion,
                    acciones_tomadas,
                    estatus
                )
                VALUES (?, ?, ?, NULL, ?, ?, ?, ?, "ABIERTA")'
            );

            if (!$stmtInsert) {
                return [
                    'ok' => false,
                    'message' => 'No se pudo preparar el registro de incidencia.',
                ];
            }

            $stmtInsert->bind_param(
                'iiiisss',
                $tipoIncidenciaId,
                $periodoId,
                $cargaDocenteId,
                $docenteId,
                $fechaHora,
                $descripcion,
                $accionesTomadas
            );

            $ok = $stmtInsert->execute();
            $stmtInsert->close();
        }

        if (!$ok) {
            return [
                'ok' => false,
                'message' => 'No se pudo guardar la incidencia.',
            ];
        }

        return [
            'ok' => true,
            'message' => 'Incidencia registrada correctamente.',
        ];
    }
}

if (!function_exists('docente_fetch_panorama')) {
    function docente_fetch_panorama(mysqli $db, int $cargaDocenteId): array
    {
        $panorama = [
            'mas_reportes' => [],
            'mas_faltas' => [],
            'bajo_aprovechamiento' => [],
        ];

        $sqlReportes = 'SELECT
                            ia.alumno_id,
                            a.no_control,
                            p.nombre,
                            p.apellido_paterno,
                            p.apellido_materno,
                            COUNT(*) AS total_reportes
                        FROM incidencias_aula ia
                        INNER JOIN tipos_incidencia ti ON ti.id = ia.tipo_incidencia_id
                        INNER JOIN alumnos a ON a.id = ia.alumno_id
                        INNER JOIN personas p ON p.id = a.persona_id
                        WHERE ia.carga_docente_id = ?
                          AND ti.codigo NOT IN ("ASISTENCIA", "RETARDO", "PERMISO")
                        GROUP BY ia.alumno_id, a.no_control, p.nombre, p.apellido_paterno, p.apellido_materno
                        ORDER BY total_reportes DESC, p.apellido_paterno ASC, p.nombre ASC
                        LIMIT 8';

        $stmtReportes = $db->prepare($sqlReportes);
        if ($stmtReportes) {
            $stmtReportes->bind_param('i', $cargaDocenteId);
            $stmtReportes->execute();
            $result = $stmtReportes->get_result();
            if ($result) {
                while ($row = $result->fetch_assoc()) {
                    if (is_array($row)) {
                        $panorama['mas_reportes'][] = $row;
                    }
                }
            }
            $stmtReportes->close();
        }

        $sqlFaltas = 'SELECT
                        ia.alumno_id,
                        a.no_control,
                        p.nombre,
                        p.apellido_paterno,
                        p.apellido_materno,
                        COUNT(*) AS total_faltas
                      FROM incidencias_aula ia
                      INNER JOIN tipos_incidencia ti ON ti.id = ia.tipo_incidencia_id
                      INNER JOIN alumnos a ON a.id = ia.alumno_id
                      INNER JOIN personas p ON p.id = a.persona_id
                      WHERE ia.carga_docente_id = ?
                        AND ti.codigo = "ASISTENCIA"
                      GROUP BY ia.alumno_id, a.no_control, p.nombre, p.apellido_paterno, p.apellido_materno
                      ORDER BY total_faltas DESC, p.apellido_paterno ASC, p.nombre ASC
                      LIMIT 8';

        $stmtFaltas = $db->prepare($sqlFaltas);
        if ($stmtFaltas) {
            $stmtFaltas->bind_param('i', $cargaDocenteId);
            $stmtFaltas->execute();
            $result = $stmtFaltas->get_result();
            if ($result) {
                while ($row = $result->fetch_assoc()) {
                    if (is_array($row)) {
                        $panorama['mas_faltas'][] = $row;
                    }
                }
            }
            $stmtFaltas->close();
        }

                $sqlAprovechamiento = 'SELECT
                                                                x.alumno_id,
                                                                x.no_control,
                                                                x.nombre,
                                                                x.apellido_paterno,
                                                                x.apellido_materno,
                                                                x.promedio_materia,
                                                                x.evaluaciones
                                                            FROM (
                                                                    SELECT
                                                                            a.id AS alumno_id,
                                                                            a.no_control,
                                                                            p.nombre,
                                                                            p.apellido_paterno,
                                                                            p.apellido_materno,
                                                                            ROUND(AVG(c.calificacion), 2) AS promedio_materia,
                                                                            COUNT(c.id) AS evaluaciones
                                                                    FROM inscripciones i
                                                                    INNER JOIN cargas_docentes cd ON cd.grupo_id = i.grupo_id
                                                                    INNER JOIN alumnos a ON a.id = i.alumno_id
                                                                    INNER JOIN personas p ON p.id = a.persona_id
                                                                    LEFT JOIN calificaciones c ON c.alumno_id = a.id AND c.carga_docente_id = cd.id
                                                                    WHERE cd.id = ?
                                                                        AND i.estatus IN ("INSCRITO", "REINSCRITO")
                                                                    GROUP BY a.id, a.no_control, p.nombre, p.apellido_paterno, p.apellido_materno
                                                            ) AS x
                                                            ORDER BY
                                                                CASE WHEN x.promedio_materia IS NULL THEN 0 ELSE 1 END ASC,
                                                                x.promedio_materia ASC,
                                                                x.evaluaciones ASC,
                                                                x.apellido_paterno ASC,
                                                                x.nombre ASC
                                                            LIMIT 12';

        $stmtAprovechamiento = $db->prepare($sqlAprovechamiento);
        if ($stmtAprovechamiento) {
            $stmtAprovechamiento->bind_param('i', $cargaDocenteId);
            $stmtAprovechamiento->execute();
            $result = $stmtAprovechamiento->get_result();
            if ($result) {
                while ($row = $result->fetch_assoc()) {
                    if (is_array($row)) {
                        $panorama['bajo_aprovechamiento'][] = $row;
                    }
                }
            }
            $stmtAprovechamiento->close();
        }

        return $panorama;
    }
}

if (!function_exists('docente_fetch_recent_incidencias')) {
    function docente_fetch_recent_incidencias(mysqli $db, int $docenteId, int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));

        $sql = 'SELECT
                    ia.id,
                    ia.fecha_hora,
                    ia.estatus,
                    ia.descripcion,
                    ti.codigo AS tipo_codigo,
                    ti.nombre AS tipo_nombre,
                    a.no_control,
                    p.nombre,
                    p.apellido_paterno,
                    p.apellido_materno,
                    m.nombre AS materia_nombre,
                    g.semestre,
                    g.grupo
                FROM incidencias_aula ia
                INNER JOIN tipos_incidencia ti ON ti.id = ia.tipo_incidencia_id
                LEFT JOIN alumnos a ON a.id = ia.alumno_id
                LEFT JOIN personas p ON p.id = a.persona_id
                LEFT JOIN cargas_docentes cd ON cd.id = ia.carga_docente_id
                LEFT JOIN materias m ON m.id = cd.materia_id
                LEFT JOIN grupos g ON g.id = cd.grupo_id
                WHERE ia.docente_reporta_id = ?
                ORDER BY ia.fecha_hora DESC, ia.id DESC
                LIMIT ?';

        $stmt = $db->prepare($sql);
        if (!$stmt) {
            return [];
        }

        $stmt->bind_param('ii', $docenteId, $limit);
        $stmt->execute();
        $result = $stmt->get_result();

        $rows = [];
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }
        }

        $stmt->close();
        return $rows;
    }
}
