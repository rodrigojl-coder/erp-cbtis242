<?php
declare(strict_types=1);

require_once __DIR__ . '/Auth.php';

if (!function_exists('alumno_fetch_context')) {
    function alumno_fetch_context(mysqli $db, ?array $user = null): ?array
    {
        $user = $user ?? auth_current_user();
        if (!is_array($user)) {
            return null;
        }

        $whereSql = '';
        $bindType = '';
        $bindValue = null;

        if (!empty($user['alumno_id']) && is_numeric($user['alumno_id'])) {
            $whereSql = 'a.id = ?';
            $bindType = 'i';
            $bindValue = (int)$user['alumno_id'];
        } elseif (!empty($user['persona_id']) && is_numeric($user['persona_id'])) {
            $whereSql = 'a.persona_id = ?';
            $bindType = 'i';
            $bindValue = (int)$user['persona_id'];
        } elseif (!empty($user['curp'])) {
            $whereSql = 'UPPER(p.curp) = ?';
            $bindType = 's';
            $bindValue = strtoupper((string)$user['curp']);
        } elseif (!empty($user['username'])) {
            $whereSql = 'UPPER(p.curp) = ?';
            $bindType = 's';
            $bindValue = strtoupper((string)$user['username']);
        } else {
            return null;
        }

        $sql = 'SELECT
                    a.id AS alumno_id,
                    a.persona_id,
                    a.no_control,
                    a.estatus_actual,
                    a.activo AS alumno_activo,
                    p.curp,
                    p.nombre,
                    p.apellido_paterno,
                    p.apellido_materno,
                    p.correo,
                    p.telefono,
                    p.telefono_secundario,
                    p.domicilio_id AS persona_domicilio_id,
                    d.codigo_postal AS domicilio_codigo_postal,
                    d.estado AS domicilio_estado,
                    d.municipio AS domicilio_municipio,
                    d.localidad AS domicilio_localidad,
                    d.colonia AS domicilio_colonia,
                    d.calle AS domicilio_calle,
                    d.numero_exterior AS domicilio_numero_exterior,
                    d.numero_interior AS domicilio_numero_interior,
                    d.referencias AS domicilio_referencias,
                    d.domicilio_libre AS domicilio_libre,
                    i.id AS inscripcion_id,
                    i.estatus AS inscripcion_estatus,
                    i.fecha_inscripcion,
                    g.id AS grupo_id,
                    g.semestre,
                    g.grupo,
                    g.turno,
                    pe.id AS periodo_id,
                    pe.clave AS periodo_clave,
                    pe.nombre AS periodo_nombre,
                    c.nombre AS carrera_nombre,
                    e.nombre AS especialidad_nombre
                FROM alumnos a
                INNER JOIN personas p ON p.id = a.persona_id
                LEFT JOIN domicilios d ON d.id = p.domicilio_id
                LEFT JOIN inscripciones i ON i.id = (
                    SELECT i2.id
                    FROM inscripciones i2
                    WHERE i2.alumno_id = a.id
                    ORDER BY i2.id DESC
                    LIMIT 1
                )
                LEFT JOIN grupos g ON g.id = i.grupo_id
                LEFT JOIN periodos_escolares pe ON pe.id = g.periodo_id
                LEFT JOIN carreras c ON c.id = g.carrera_id
                LEFT JOIN especialidades e ON e.id = g.especialidad_id
                WHERE ' . $whereSql . '
                LIMIT 1';

        $stmt = $db->prepare($sql);
        if (!$stmt) {
            return null;
        }

        if ($bindType === 'i') {
            $numericValue = (int)$bindValue;
            $stmt->bind_param('i', $numericValue);
        } else {
            $stringValue = (string)$bindValue;
            $stmt->bind_param('s', $stringValue);
        }

        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result ? $result->fetch_assoc() : null;
        $stmt->close();

        return is_array($row) ? $row : null;
    }
}

if (!function_exists('alumno_fetch_summary')) {
    function alumno_fetch_summary(mysqli $db, int $alumnoId): array
    {
        $sql = 'SELECT
                    (SELECT COUNT(*) FROM calificaciones c WHERE c.alumno_id = ?) AS total_calificaciones,
                    (SELECT ROUND(AVG(c.calificacion), 2) FROM calificaciones c WHERE c.alumno_id = ?) AS promedio_general,
                    (SELECT COUNT(*)
                     FROM incidencias_aula ia
                     INNER JOIN tipos_incidencia ti ON ti.id = ia.tipo_incidencia_id
                     WHERE ia.alumno_id = ? AND ti.codigo = "ASISTENCIA") AS total_inasistencias,
                    (SELECT COUNT(*)
                     FROM incidencias_aula ia
                     INNER JOIN tipos_incidencia ti ON ti.id = ia.tipo_incidencia_id
                     WHERE ia.alumno_id = ? AND ti.codigo = "PERMISO") AS total_permisos,
                    (SELECT COUNT(*)
                     FROM incidencias_aula ia
                     WHERE ia.alumno_id = ? AND ia.estatus <> "CERRADA") AS incidencias_abiertas';

        $stmt = $db->prepare($sql);
        if (!$stmt) {
            return [
                'total_calificaciones' => 0,
                'promedio_general' => null,
                'total_inasistencias' => 0,
                'total_permisos' => 0,
                'incidencias_abiertas' => 0,
            ];
        }

        $stmt->bind_param('iiiii', $alumnoId, $alumnoId, $alumnoId, $alumnoId, $alumnoId);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result ? $result->fetch_assoc() : null;
        $stmt->close();

        return [
            'total_calificaciones' => (int)($row['total_calificaciones'] ?? 0),
            'promedio_general' => isset($row['promedio_general']) ? (float)$row['promedio_general'] : null,
            'total_inasistencias' => (int)($row['total_inasistencias'] ?? 0),
            'total_permisos' => (int)($row['total_permisos'] ?? 0),
            'incidencias_abiertas' => (int)($row['incidencias_abiertas'] ?? 0),
        ];
    }
}

if (!function_exists('alumno_fetch_calificaciones')) {
    function alumno_fetch_calificaciones(mysqli $db, int $alumnoId, int $limit = 100): array
    {
        $limit = max(1, min($limit, 500));

        $sql = 'SELECT
                    c.id,
                    c.parcial,
                    c.calificacion,
                    c.fecha_captura,
                    m.clave AS materia_clave,
                    m.nombre AS materia_nombre,
                    g.semestre,
                    g.grupo,
                    g.turno,
                    pe.clave AS periodo_clave,
                    pe.nombre AS periodo_nombre
                FROM calificaciones c
                INNER JOIN cargas_docentes cd ON cd.id = c.carga_docente_id
                INNER JOIN materias m ON m.id = cd.materia_id
                INNER JOIN grupos g ON g.id = cd.grupo_id
                INNER JOIN periodos_escolares pe ON pe.id = cd.periodo_id
                WHERE c.alumno_id = ?
                ORDER BY c.fecha_captura DESC, c.id DESC
                LIMIT ?';

        $stmt = $db->prepare($sql);
        if (!$stmt) {
            return [];
        }

        $stmt->bind_param('ii', $alumnoId, $limit);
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

if (!function_exists('alumno_fetch_incidencias')) {
    function alumno_fetch_incidencias(mysqli $db, int $alumnoId, int $limit = 100, bool $onlyAsistencia = false): array
    {
        $limit = max(1, min($limit, 500));
        $extraCondition = $onlyAsistencia ? ' AND ti.codigo = "ASISTENCIA"' : '';

        $sql = 'SELECT
                    ia.id,
                    ia.fecha_hora,
                    ia.estatus,
                    ia.descripcion,
                    ia.acciones_tomadas,
                    ti.codigo AS tipo_codigo,
                    ti.nombre AS tipo_nombre,
                    ti.gravedad,
                    m.nombre AS materia_nombre,
                    g.semestre,
                    g.grupo,
                    pe.nombre AS periodo_nombre
                FROM incidencias_aula ia
                INNER JOIN tipos_incidencia ti ON ti.id = ia.tipo_incidencia_id
                LEFT JOIN cargas_docentes cd ON cd.id = ia.carga_docente_id
                LEFT JOIN materias m ON m.id = cd.materia_id
                LEFT JOIN grupos g ON g.id = cd.grupo_id
                LEFT JOIN periodos_escolares pe ON pe.id = ia.periodo_id
                WHERE ia.alumno_id = ?' . $extraCondition . '
                ORDER BY ia.fecha_hora DESC, ia.id DESC
                LIMIT ?';

        $stmt = $db->prepare($sql);
        if (!$stmt) {
            return [];
        }

        $stmt->bind_param('ii', $alumnoId, $limit);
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

if (!function_exists('alumno_fetch_permisos')) {
    function alumno_fetch_permisos(mysqli $db, int $alumnoId, int $limit = 100): array
    {
        $limit = max(1, min($limit, 500));

        $sql = 'SELECT
                    ia.id,
                    ia.fecha_hora,
                    ia.estatus,
                    ia.descripcion,
                    ia.acciones_tomadas,
                    ti.codigo AS tipo_codigo,
                    ti.nombre AS tipo_nombre,
                    m.nombre AS materia_nombre,
                    g.semestre,
                    g.grupo,
                    pe.nombre AS periodo_nombre
                FROM incidencias_aula ia
                INNER JOIN tipos_incidencia ti ON ti.id = ia.tipo_incidencia_id
                LEFT JOIN cargas_docentes cd ON cd.id = ia.carga_docente_id
                LEFT JOIN materias m ON m.id = cd.materia_id
                LEFT JOIN grupos g ON g.id = cd.grupo_id
                LEFT JOIN periodos_escolares pe ON pe.id = ia.periodo_id
                WHERE ia.alumno_id = ?
                  AND ti.codigo = "PERMISO"
                ORDER BY ia.fecha_hora DESC, ia.id DESC
                LIMIT ?';

        $stmt = $db->prepare($sql);
        if (!$stmt) {
            return [];
        }

        $stmt->bind_param('ii', $alumnoId, $limit);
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

if (!function_exists('alumno_resolve_periodo_id')) {
    function alumno_resolve_periodo_id(mysqli $db, array $alumnoContext): ?int
    {
        if (isset($alumnoContext['periodo_id']) && is_numeric($alumnoContext['periodo_id'])) {
            $periodoId = (int)$alumnoContext['periodo_id'];
            if ($periodoId > 0) {
                return $periodoId;
            }
        }

        $stmt = $db->prepare(
            'SELECT id
             FROM periodos_escolares
             WHERE CURDATE() BETWEEN fecha_inicio AND fecha_fin
             ORDER BY fecha_inicio DESC, id DESC
             LIMIT 1'
        );

        if ($stmt) {
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result ? $result->fetch_assoc() : null;
            $stmt->close();

            if (is_array($row)) {
                $periodoId = (int)($row['id'] ?? 0);
                if ($periodoId > 0) {
                    return $periodoId;
                }
            }
        }

        $result = $db->query('SELECT id FROM periodos_escolares ORDER BY fecha_fin DESC, id DESC LIMIT 1');
        $row = $result ? $result->fetch_assoc() : null;
        if (!is_array($row)) {
            return null;
        }

        $periodoId = (int)($row['id'] ?? 0);
        return $periodoId > 0 ? $periodoId : null;
    }
}

if (!function_exists('alumno_semestre_vinculacion_permitido')) {
    function alumno_semestre_vinculacion_permitido(array $alumnoContext): bool
    {
        $semestre = (int)($alumnoContext['semestre'] ?? 0);
        return $semestre === 5 || $semestre === 6;
    }
}

if (!function_exists('alumno_resolve_permiso_tipo_id')) {
    function alumno_resolve_permiso_tipo_id(mysqli $db): ?int
    {
        $sqlEnsure = 'INSERT INTO tipos_incidencia (codigo, nombre, gravedad, requiere_seguimiento, activa)
                      VALUES ("PERMISO", "Permiso de ausencia", "BAJA", 0, 1)
                      ON DUPLICATE KEY UPDATE
                          nombre = VALUES(nombre),
                          gravedad = VALUES(gravedad),
                          requiere_seguimiento = VALUES(requiere_seguimiento),
                          activa = 1';
        $db->query($sqlEnsure);

        $stmt = $db->prepare('SELECT id FROM tipos_incidencia WHERE codigo = "PERMISO" LIMIT 1');
        if (!$stmt) {
            return null;
        }

        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result ? $result->fetch_assoc() : null;
        $stmt->close();

        if (!is_array($row)) {
            return null;
        }

        $tipoId = (int)($row['id'] ?? 0);
        return $tipoId > 0 ? $tipoId : null;
    }
}

if (!function_exists('alumno_register_permiso_inasistencia')) {
    function alumno_register_permiso_inasistencia(mysqli $db, array $alumnoContext, array $payload): array
    {
        $alumnoId = (int)($alumnoContext['alumno_id'] ?? 0);
        if ($alumnoId <= 0) {
            return [
                'ok' => false,
                'message' => 'No se encontro un expediente valido para registrar el permiso.',
            ];
        }

        $fecha = trim((string)($payload['fecha'] ?? ''));
        $motivo = alumno_normalize_text((string)($payload['motivo'] ?? ''), 600);
        $detalle = alumno_normalize_text((string)($payload['detalle'] ?? ''), 1500);

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            return [
                'ok' => false,
                'message' => 'Captura una fecha valida para el permiso de inasistencia.',
            ];
        }

        $dateObj = DateTime::createFromFormat('Y-m-d', $fecha);
        if (!($dateObj instanceof DateTime) || $dateObj->format('Y-m-d') !== $fecha) {
            return [
                'ok' => false,
                'message' => 'La fecha del permiso no corresponde a un dia valido.',
            ];
        }

        if ($motivo === null) {
            return [
                'ok' => false,
                'message' => 'Captura el motivo del permiso de inasistencia.',
            ];
        }

        $periodoId = alumno_resolve_periodo_id($db, $alumnoContext);
        if ($periodoId === null || $periodoId <= 0) {
            return [
                'ok' => false,
                'message' => 'No fue posible determinar el periodo escolar para registrar el permiso.',
            ];
        }

        $tipoPermisoId = alumno_resolve_permiso_tipo_id($db);
        if ($tipoPermisoId === null || $tipoPermisoId <= 0) {
            return [
                'ok' => false,
                'message' => 'No fue posible resolver el tipo de incidencia PERMISO.',
            ];
        }

        $fechaHora = $fecha . ' 07:00:00';
        $descripcion = 'Solicitud de permiso de inasistencia: ' . $motivo;
        if ($detalle !== null) {
            $descripcion .= "\n\nDetalle del alumno: " . $detalle;
        }

        $acciones = 'Solicitud registrada por alumno desde portal.';
        $estatus = 'ABIERTA';

        $stmt = $db->prepare(
            'INSERT INTO incidencias_aula (
                tipo_incidencia_id,
                periodo_id,
                carga_docente_id,
                alumno_id,
                docente_reporta_id,
                fecha_hora,
                descripcion,
                acciones_tomadas,
                estatus,
                registrado_por_usuario_id,
                atendido_por_usuario_id
            ) VALUES (?, ?, NULL, ?, NULL, ?, ?, ?, ?, NULL, NULL)'
        );

        if (!$stmt) {
            return [
                'ok' => false,
                'message' => 'No se pudo preparar el registro del permiso de inasistencia.',
            ];
        }

        $stmt->bind_param(
            'iiissss',
            $tipoPermisoId,
            $periodoId,
            $alumnoId,
            $fechaHora,
            $descripcion,
            $acciones,
            $estatus
        );

        if (!$stmt->execute()) {
            $stmt->close();
            return [
                'ok' => false,
                'message' => 'No se pudo registrar el permiso de inasistencia.',
            ];
        }

        $stmt->close();

        return [
            'ok' => true,
            'message' => 'Tu permiso de inasistencia fue registrado y quedo en estatus ABIERTA.',
        ];
    }
}

if (!function_exists('alumno_normalize_text')) {
    function alumno_normalize_text(?string $value, int $maxLength = 255): ?string
    {
        $value = trim((string)$value);
        if ($value === '') {
            return null;
        }

        if ($maxLength > 0 && strlen($value) > $maxLength) {
            $value = substr($value, 0, $maxLength);
        }

        return $value;
    }
}

if (!function_exists('alumno_parse_bool_flag')) {
    function alumno_parse_bool_flag(mixed $value): int
    {
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }

        $normalized = strtolower(trim((string)$value));
        return in_array($normalized, ['1', 'true', 'on', 'si', 'yes'], true) ? 1 : 0;
    }
}

if (!function_exists('alumno_find_persona_by_email')) {
    function alumno_find_persona_by_email(mysqli $db, string $email): ?int
    {
        $email = trim($email);
        if ($email === '') {
            return null;
        }

        $stmt = $db->prepare('SELECT id FROM personas WHERE correo = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }

        $stmt->bind_param('s', $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result ? $result->fetch_assoc() : null;
        $stmt->close();

        return is_array($row) ? (int)($row['id'] ?? 0) : null;
    }
}

if (!function_exists('alumno_has_tutor_payload')) {
    function alumno_has_tutor_payload(array $tutorPayload): bool
    {
        $keys = [
            'nombre',
            'apellido_paterno',
            'apellido_materno',
            'correo',
            'telefono',
            'telefono_secundario',
            'comentario',
            'parentesco',
        ];

        foreach ($keys as $key) {
            if (alumno_normalize_text((string)($tutorPayload[$key] ?? '')) !== null) {
                return true;
            }
        }

        $domicilio = is_array($tutorPayload['domicilio'] ?? null) ? $tutorPayload['domicilio'] : [];
        $domicilioKeys = [
            'codigo_postal',
            'estado',
            'municipio',
            'localidad',
            'colonia',
            'calle',
            'numero_exterior',
            'numero_interior',
            'referencias',
            'domicilio_libre',
        ];

        foreach ($domicilioKeys as $key) {
            if (alumno_normalize_text((string)($domicilio[$key] ?? '')) !== null) {
                return true;
            }
        }

        if (alumno_parse_bool_flag($tutorPayload['autorizado_recoger'] ?? 0) === 1) {
            return true;
        }

        if (alumno_parse_bool_flag($tutorPayload['vive_con_alumno'] ?? 0) === 1) {
            return true;
        }

        return false;
    }
}

if (!function_exists('alumno_upsert_domicilio')) {
    function alumno_upsert_domicilio(mysqli $db, ?int $domicilioId, array $values): ?int
    {
        $data = [
            'codigo_postal' => alumno_normalize_text((string)($values['codigo_postal'] ?? ''), 10),
            'estado' => alumno_normalize_text((string)($values['estado'] ?? ''), 120),
            'municipio' => alumno_normalize_text((string)($values['municipio'] ?? ''), 120),
            'localidad' => alumno_normalize_text((string)($values['localidad'] ?? ''), 120),
            'colonia' => alumno_normalize_text((string)($values['colonia'] ?? ''), 120),
            'calle' => alumno_normalize_text((string)($values['calle'] ?? ''), 150),
            'numero_exterior' => alumno_normalize_text((string)($values['numero_exterior'] ?? ''), 20),
            'numero_interior' => alumno_normalize_text((string)($values['numero_interior'] ?? ''), 20),
            'referencias' => alumno_normalize_text((string)($values['referencias'] ?? ''), 255),
            'domicilio_libre' => alumno_normalize_text((string)($values['domicilio_libre'] ?? ''), 255),
        ];

        $hasData = false;
        foreach ($data as $value) {
            if ($value !== null) {
                $hasData = true;
                break;
            }
        }

        if (!$hasData) {
            return $domicilioId;
        }

        $currentId = ($domicilioId !== null && $domicilioId > 0) ? $domicilioId : null;

        if ($currentId !== null) {
            $stmt = $db->prepare(
                'UPDATE domicilios
                 SET codigo_postal = ?,
                     estado = ?,
                     municipio = ?,
                     localidad = ?,
                     colonia = ?,
                     calle = ?,
                     numero_exterior = ?,
                     numero_interior = ?,
                     referencias = ?,
                     domicilio_libre = ?
                 WHERE id = ?'
            );

            if (!$stmt) {
                throw new RuntimeException('No se pudo preparar actualizacion de domicilio.');
            }

            $stmt->bind_param(
                'ssssssssssi',
                $data['codigo_postal'],
                $data['estado'],
                $data['municipio'],
                $data['localidad'],
                $data['colonia'],
                $data['calle'],
                $data['numero_exterior'],
                $data['numero_interior'],
                $data['referencias'],
                $data['domicilio_libre'],
                $currentId
            );

            if (!$stmt->execute()) {
                $stmt->close();
                throw new RuntimeException('No se pudo actualizar domicilio.');
            }

            $stmt->close();
            return $currentId;
        }

        $stmt = $db->prepare(
            'INSERT INTO domicilios (
                codigo_postal,
                estado,
                municipio,
                localidad,
                colonia,
                calle,
                numero_exterior,
                numero_interior,
                referencias,
                domicilio_libre
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        if (!$stmt) {
            throw new RuntimeException('No se pudo preparar registro de domicilio.');
        }

        $stmt->bind_param(
            'ssssssssss',
            $data['codigo_postal'],
            $data['estado'],
            $data['municipio'],
            $data['localidad'],
            $data['colonia'],
            $data['calle'],
            $data['numero_exterior'],
            $data['numero_interior'],
            $data['referencias'],
            $data['domicilio_libre']
        );

        if (!$stmt->execute()) {
            $stmt->close();
            throw new RuntimeException('No se pudo registrar domicilio.');
        }

        $newId = (int)$stmt->insert_id;
        $stmt->close();

        return $newId > 0 ? $newId : null;
    }
}

if (!function_exists('alumno_fetch_tutor_contact')) {
    function alumno_fetch_tutor_contact(mysqli $db, int $alumnoId): ?array
    {
        $sql = 'SELECT
                    rel.id AS alumno_tutor_id,
                    rel.tutor_id,
                    rel.parentesco,
                    rel.es_contacto_principal,
                    rel.autorizado_recoger,
                    rel.vive_con_alumno,
                    rel.comentario,
                    t.tipo_tutor,
                    tp.id AS tutor_persona_id,
                    tp.nombre AS tutor_nombre,
                    tp.apellido_paterno AS tutor_apellido_paterno,
                    tp.apellido_materno AS tutor_apellido_materno,
                    tp.correo AS tutor_correo,
                    tp.telefono AS tutor_telefono,
                    tp.telefono_secundario AS tutor_telefono_secundario,
                    tp.domicilio_id AS tutor_domicilio_id,
                    td.codigo_postal AS tutor_domicilio_codigo_postal,
                    td.estado AS tutor_domicilio_estado,
                    td.municipio AS tutor_domicilio_municipio,
                    td.localidad AS tutor_domicilio_localidad,
                    td.colonia AS tutor_domicilio_colonia,
                    td.calle AS tutor_domicilio_calle,
                    td.numero_exterior AS tutor_domicilio_numero_exterior,
                    td.numero_interior AS tutor_domicilio_numero_interior,
                    td.referencias AS tutor_domicilio_referencias,
                    td.domicilio_libre AS tutor_domicilio_libre
                FROM alumnos_tutores rel
                INNER JOIN tutores t ON t.id = rel.tutor_id
                INNER JOIN personas tp ON tp.id = t.persona_id
                LEFT JOIN domicilios td ON td.id = tp.domicilio_id
                WHERE rel.alumno_id = ?
                  AND t.activo = 1
                  AND (rel.fecha_fin IS NULL OR rel.fecha_fin >= CURDATE())
                ORDER BY rel.es_contacto_principal DESC, rel.fecha_inicio DESC, rel.id DESC
                LIMIT 1';

        $stmt = $db->prepare($sql);
        if (!$stmt) {
            return null;
        }

        $stmt->bind_param('i', $alumnoId);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result ? $result->fetch_assoc() : null;
        $stmt->close();

        return is_array($row) ? $row : null;
    }
}

if (!function_exists('alumno_save_profile')) {
    function alumno_save_profile(mysqli $db, array $alumnoContext, array $payload): array
    {
        $alumnoId = (int)($alumnoContext['alumno_id'] ?? 0);
        $personaId = (int)($alumnoContext['persona_id'] ?? 0);

        if ($alumnoId <= 0 || $personaId <= 0) {
            return [
                'ok' => false,
                'message' => 'No se encontro un expediente valido para actualizar datos.',
            ];
        }

        $alumnoCorreo = alumno_normalize_text((string)($payload['alumno_correo'] ?? ''), 190);
        $alumnoTelefono = alumno_normalize_text((string)($payload['alumno_telefono'] ?? ''), 20);
        $alumnoTelefonoSec = alumno_normalize_text((string)($payload['alumno_telefono_secundario'] ?? ''), 20);
        $alumnoDomicilio = is_array($payload['alumno_domicilio'] ?? null) ? $payload['alumno_domicilio'] : [];

        $tutorPayload = is_array($payload['tutor'] ?? null) ? $payload['tutor'] : [];
        $tutorNombre = alumno_normalize_text((string)($tutorPayload['nombre'] ?? ''), 120);
        $tutorApellidoPaterno = alumno_normalize_text((string)($tutorPayload['apellido_paterno'] ?? ''), 120);
        $tutorApellidoMaterno = alumno_normalize_text((string)($tutorPayload['apellido_materno'] ?? ''), 120);
        $tutorCorreo = alumno_normalize_text((string)($tutorPayload['correo'] ?? ''), 190);
        $tutorTelefono = alumno_normalize_text((string)($tutorPayload['telefono'] ?? ''), 20);
        $tutorTelefonoSec = alumno_normalize_text((string)($tutorPayload['telefono_secundario'] ?? ''), 20);
        $tutorComentario = alumno_normalize_text((string)($tutorPayload['comentario'] ?? ''), 255);
        $tutorAutorizadoRecoger = alumno_parse_bool_flag($tutorPayload['autorizado_recoger'] ?? 0);
        $tutorViveConAlumno = alumno_parse_bool_flag($tutorPayload['vive_con_alumno'] ?? 0);
        $tutorDomicilio = is_array($tutorPayload['domicilio'] ?? null) ? $tutorPayload['domicilio'] : [];

        $parentesco = strtoupper((string)($tutorPayload['parentesco'] ?? 'TUTOR_LEGAL'));
        $parentescosValidos = [
            'PADRE',
            'MADRE',
            'ABUELO',
            'ABUELA',
            'HERMANO',
            'HERMANA',
            'TUTOR_LEGAL',
            'OTRO',
        ];
        if (!in_array($parentesco, $parentescosValidos, true)) {
            $parentesco = 'TUTOR_LEGAL';
        }

        if ($alumnoCorreo !== null && filter_var($alumnoCorreo, FILTER_VALIDATE_EMAIL) === false) {
            return [
                'ok' => false,
                'message' => 'El correo del alumno no es valido.',
            ];
        }

        if ($tutorCorreo !== null && filter_var($tutorCorreo, FILTER_VALIDATE_EMAIL) === false) {
            return [
                'ok' => false,
                'message' => 'El correo del tutor no es valido.',
            ];
        }

        $hasTutorPayload = alumno_has_tutor_payload([
            'nombre' => $tutorNombre,
            'apellido_paterno' => $tutorApellidoPaterno,
            'apellido_materno' => $tutorApellidoMaterno,
            'correo' => $tutorCorreo,
            'telefono' => $tutorTelefono,
            'telefono_secundario' => $tutorTelefonoSec,
            'comentario' => $tutorComentario,
            'parentesco' => $parentesco,
            'autorizado_recoger' => $tutorAutorizadoRecoger,
            'vive_con_alumno' => $tutorViveConAlumno,
            'domicilio' => $tutorDomicilio,
        ]);

        $db->begin_transaction();

        try {
            if ($alumnoCorreo !== null) {
                $ownerId = alumno_find_persona_by_email($db, $alumnoCorreo);
                if ($ownerId !== null && $ownerId !== $personaId) {
                    throw new RuntimeException('El correo del alumno ya esta en uso por otra persona.');
                }
            }

            $currentAlumnoDomicilioId = isset($alumnoContext['persona_domicilio_id']) && is_numeric($alumnoContext['persona_domicilio_id'])
                ? (int)$alumnoContext['persona_domicilio_id']
                : null;
            if ($currentAlumnoDomicilioId !== null && $currentAlumnoDomicilioId <= 0) {
                $currentAlumnoDomicilioId = null;
            }

            $newAlumnoDomicilioId = alumno_upsert_domicilio($db, $currentAlumnoDomicilioId, $alumnoDomicilio);

            $stmtUpdateAlumno = $db->prepare(
                'UPDATE personas
                 SET correo = ?,
                     telefono = ?,
                     telefono_secundario = ?,
                     domicilio_id = ?
                 WHERE id = ?'
            );
            if (!$stmtUpdateAlumno) {
                throw new RuntimeException('No se pudo preparar actualizacion de datos del alumno.');
            }

            $stmtUpdateAlumno->bind_param(
                'sssii',
                $alumnoCorreo,
                $alumnoTelefono,
                $alumnoTelefonoSec,
                $newAlumnoDomicilioId,
                $personaId
            );

            if (!$stmtUpdateAlumno->execute()) {
                $stmtUpdateAlumno->close();
                throw new RuntimeException('No se pudieron actualizar los datos del alumno.');
            }

            $stmtUpdateAlumno->close();

            if ($hasTutorPayload) {
                if ($tutorNombre === null) {
                    throw new RuntimeException('Captura al menos el nombre del tutor.');
                }

                $existingTutor = alumno_fetch_tutor_contact($db, $alumnoId);

                $alumnoTutorId = 0;
                $tutorId = 0;
                $tutorPersonaId = 0;
                $currentTutorDomicilioId = null;

                if (is_array($existingTutor)) {
                    $alumnoTutorId = (int)($existingTutor['alumno_tutor_id'] ?? 0);
                    $tutorId = (int)($existingTutor['tutor_id'] ?? 0);
                    $tutorPersonaId = (int)($existingTutor['tutor_persona_id'] ?? 0);
                    $currentTutorDomicilioId = isset($existingTutor['tutor_domicilio_id']) && is_numeric($existingTutor['tutor_domicilio_id'])
                        ? (int)$existingTutor['tutor_domicilio_id']
                        : null;
                } elseif ($tutorCorreo !== null) {
                    $owner = alumno_find_persona_by_email($db, $tutorCorreo);
                    if ($owner !== null) {
                        $tutorPersonaId = $owner;
                    }
                }

                if ($tutorPersonaId <= 0) {
                    $curp = null;
                    $stmtCreateTutorPersona = $db->prepare(
                        'INSERT INTO personas (
                            curp,
                            nombre,
                            apellido_paterno,
                            apellido_materno,
                            correo,
                            telefono,
                            telefono_secundario,
                            domicilio_id
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, NULL)'
                    );
                    if (!$stmtCreateTutorPersona) {
                        throw new RuntimeException('No se pudo preparar registro de persona tutor.');
                    }

                    $stmtCreateTutorPersona->bind_param(
                        'sssssss',
                        $curp,
                        $tutorNombre,
                        $tutorApellidoPaterno,
                        $tutorApellidoMaterno,
                        $tutorCorreo,
                        $tutorTelefono,
                        $tutorTelefonoSec
                    );

                    if (!$stmtCreateTutorPersona->execute()) {
                        $stmtCreateTutorPersona->close();
                        throw new RuntimeException('No se pudo registrar la persona del tutor.');
                    }

                    $tutorPersonaId = (int)$stmtCreateTutorPersona->insert_id;
                    $stmtCreateTutorPersona->close();
                } elseif ($tutorCorreo !== null) {
                    $ownerId = alumno_find_persona_by_email($db, $tutorCorreo);
                    if ($ownerId !== null && $ownerId !== $tutorPersonaId) {
                        throw new RuntimeException('El correo del tutor ya esta en uso por otra persona.');
                    }
                }

                if ($tutorPersonaId <= 0) {
                    throw new RuntimeException('No se pudo resolver la persona del tutor.');
                }

                if ($tutorId <= 0) {
                    $stmtFindTutor = $db->prepare('SELECT id FROM tutores WHERE persona_id = ? LIMIT 1');
                    if (!$stmtFindTutor) {
                        throw new RuntimeException('No se pudo validar tutor existente.');
                    }

                    $stmtFindTutor->bind_param('i', $tutorPersonaId);
                    $stmtFindTutor->execute();
                    $resultTutor = $stmtFindTutor->get_result();
                    $foundTutor = $resultTutor ? $resultTutor->fetch_assoc() : null;
                    $stmtFindTutor->close();

                    if (is_array($foundTutor)) {
                        $tutorId = (int)($foundTutor['id'] ?? 0);
                    }
                }

                $tipoTutor = match ($parentesco) {
                    'PADRE' => 'PADRE',
                    'MADRE' => 'MADRE',
                    'TUTOR_LEGAL' => 'TUTOR_LEGAL',
                    'OTRO' => 'OTRO',
                    default => 'FAMILIAR',
                };

                if ($tutorId <= 0) {
                    $activo = 1;
                    $observaciones = null;
                    $stmtCreateTutor = $db->prepare(
                        'INSERT INTO tutores (persona_id, tipo_tutor, activo, observaciones)
                         VALUES (?, ?, ?, ?)'
                    );
                    if (!$stmtCreateTutor) {
                        throw new RuntimeException('No se pudo preparar registro de tutor.');
                    }

                    $stmtCreateTutor->bind_param('isis', $tutorPersonaId, $tipoTutor, $activo, $observaciones);
                    if (!$stmtCreateTutor->execute()) {
                        $stmtCreateTutor->close();
                        throw new RuntimeException('No se pudo registrar tutor.');
                    }

                    $tutorId = (int)$stmtCreateTutor->insert_id;
                    $stmtCreateTutor->close();
                }

                if ($alumnoTutorId <= 0) {
                    $esContactoPrincipal = 1;
                    $stmtCreateRelacion = $db->prepare(
                        'INSERT INTO alumnos_tutores (
                            alumno_id,
                            tutor_id,
                            parentesco,
                            es_contacto_principal,
                            autorizado_recoger,
                            vive_con_alumno,
                            fecha_inicio,
                            comentario
                        ) VALUES (?, ?, ?, ?, ?, ?, CURDATE(), ?)'
                    );

                    if (!$stmtCreateRelacion) {
                        throw new RuntimeException('No se pudo preparar vinculacion alumno-tutor.');
                    }

                    $stmtCreateRelacion->bind_param(
                        'iisiiis',
                        $alumnoId,
                        $tutorId,
                        $parentesco,
                        $esContactoPrincipal,
                        $tutorAutorizadoRecoger,
                        $tutorViveConAlumno,
                        $tutorComentario
                    );

                    if (!$stmtCreateRelacion->execute()) {
                        $stmtCreateRelacion->close();
                        throw new RuntimeException('No se pudo vincular tutor con el alumno.');
                    }

                    $alumnoTutorId = (int)$stmtCreateRelacion->insert_id;
                    $stmtCreateRelacion->close();
                }

                $stmtUpdateTutor = $db->prepare('UPDATE tutores SET tipo_tutor = ?, activo = 1 WHERE id = ?');
                if (!$stmtUpdateTutor) {
                    throw new RuntimeException('No se pudo preparar actualizacion de tutor.');
                }

                $stmtUpdateTutor->bind_param('si', $tipoTutor, $tutorId);
                if (!$stmtUpdateTutor->execute()) {
                    $stmtUpdateTutor->close();
                    throw new RuntimeException('No se pudo actualizar tipo de tutor.');
                }
                $stmtUpdateTutor->close();

                $newTutorDomicilioId = alumno_upsert_domicilio($db, $currentTutorDomicilioId, $tutorDomicilio);

                $stmtUpdateTutorPersona = $db->prepare(
                    'UPDATE personas
                     SET nombre = ?,
                         apellido_paterno = ?,
                         apellido_materno = ?,
                         correo = ?,
                         telefono = ?,
                         telefono_secundario = ?,
                         domicilio_id = ?
                     WHERE id = ?'
                );
                if (!$stmtUpdateTutorPersona) {
                    throw new RuntimeException('No se pudo preparar actualizacion de persona tutor.');
                }

                $stmtUpdateTutorPersona->bind_param(
                    'ssssssii',
                    $tutorNombre,
                    $tutorApellidoPaterno,
                    $tutorApellidoMaterno,
                    $tutorCorreo,
                    $tutorTelefono,
                    $tutorTelefonoSec,
                    $newTutorDomicilioId,
                    $tutorPersonaId
                );

                if (!$stmtUpdateTutorPersona->execute()) {
                    $stmtUpdateTutorPersona->close();
                    throw new RuntimeException('No se pudo actualizar datos del tutor.');
                }

                $stmtUpdateTutorPersona->close();

                if ($alumnoTutorId > 0) {
                    $stmtUpdateRelacion = $db->prepare(
                        'UPDATE alumnos_tutores
                         SET parentesco = ?,
                             es_contacto_principal = 1,
                             autorizado_recoger = ?,
                             vive_con_alumno = ?,
                             comentario = ?
                         WHERE id = ?'
                    );

                    if (!$stmtUpdateRelacion) {
                        throw new RuntimeException('No se pudo preparar actualizacion de relacion alumno-tutor.');
                    }

                    $stmtUpdateRelacion->bind_param(
                        'siisi',
                        $parentesco,
                        $tutorAutorizadoRecoger,
                        $tutorViveConAlumno,
                        $tutorComentario,
                        $alumnoTutorId
                    );

                    if (!$stmtUpdateRelacion->execute()) {
                        $stmtUpdateRelacion->close();
                        throw new RuntimeException('No se pudo actualizar relacion alumno-tutor.');
                    }

                    $stmtUpdateRelacion->close();
                }
            }

            $db->commit();

            return [
                'ok' => true,
                'message' => 'Datos de contacto actualizados correctamente.',
            ];
        } catch (Throwable $e) {
            $db->rollback();

            return [
                'ok' => false,
                'message' => 'No se pudieron actualizar tus datos: ' . $e->getMessage(),
            ];
        }
    }
}
