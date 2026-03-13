<?php
declare(strict_types=1);

require_once __DIR__ . '/../_core/api_response.php';
require_once __DIR__ . '/../../conexion.php';

api_set_headers();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_error('Metodo no permitido', 405, 'METHOD_NOT_ALLOWED');
    exit;
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function valueOrNull(?string $value): ?string
{
    if ($value === null) {
        return null;
    }

    $value = trim($value);
    return $value === '' ? null : $value;
}

function normalizeText(?string $value): ?string
{
    $value = valueOrNull($value);
    return $value === null ? null : mb_strtoupper($value, 'UTF-8');
}

function normalizeSexo(?string $sexo): ?string
{
    $raw = mb_strtolower(trim((string)$sexo), 'UTF-8');

    if ($raw === '') {
        return null;
    }

    if ($raw === 'masculino') {
        return 'MASCULINO';
    }

    if ($raw === 'femenino') {
        return 'FEMENINO';
    }

    return 'NO_ESPECIFICA';
}

function normalizeBeca(?string $beca): int
{
    $raw = mb_strtolower(trim((string)$beca), 'UTF-8');
    return $raw === 'si' ? 1 : 0;
}

function normalizeTipoSecundaria(?string $tipo): ?string
{
    $raw = trim((string)$tipo);
    if ($raw === '') {
        return null;
    }

    return mb_strtoupper($raw, 'UTF-8');
}

function normalizeTipoEscuelaProcedencia(?string $tipoSecundaria): string
{
    $raw = mb_strtolower(trim((string)$tipoSecundaria), 'UTF-8');

    if ($raw === 'general') {
        return 'GENERAL';
    }

    if ($raw === 'tecnica' || $raw === 'técnica') {
        return 'TECNICA';
    }

    if ($raw === 'telesecundaria') {
        return 'TELESECUNDARIA';
    }

    if ($raw === 'privada') {
        return 'PRIVADA';
    }

    return 'OTRA';
}

function querySingleValue(mysqli $db, string $sql, string $types = '', ...$params)
{
    $stmt = $db->prepare($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_row();
    $stmt->close();

    return $row ? $row[0] : null;
}

function getPeriodoId(mysqli $db, ?string $periodoClave): ?int
{
    if ($periodoClave !== null) {
        $id = querySingleValue(
            $db,
            'SELECT id FROM periodos_escolares WHERE clave = ? LIMIT 1',
            's',
            $periodoClave
        );

        return $id === null ? null : (int)$id;
    }

    $id = querySingleValue(
        $db,
        "SELECT id FROM periodos_escolares WHERE estado = 'ACTIVO' ORDER BY fecha_inicio DESC LIMIT 1"
    );

    return $id === null ? null : (int)$id;
}

function createFolio(mysqli $db): string
{
    for ($i = 0; $i < 10; $i++) {
        $candidate = 'ASP-' . date('YmdHis') . '-' . str_pad((string)random_int(0, 999), 3, '0', STR_PAD_LEFT);
        $exists = querySingleValue(
            $db,
            'SELECT id FROM aspirantes WHERE folio = ? LIMIT 1',
            's',
            $candidate
        );

        if ($exists === null) {
            return $candidate;
        }
    }

    throw new RuntimeException('No se pudo generar folio unico para aspirante');
}

function createDomicilio(mysqli $db, ?string $domicilioLibre, ?string $estado, ?string $municipio): int
{
    $stmt = $db->prepare(
        'INSERT INTO domicilios (domicilio_libre, estado, municipio) VALUES (?, ?, ?)'
    );
    $stmt->bind_param('sss', $domicilioLibre, $estado, $municipio);
    $stmt->execute();
    $id = (int)$stmt->insert_id;
    $stmt->close();

    return $id;
}

function getPersonaIdByCurp(mysqli $db, string $curp): ?int
{
    $id = querySingleValue(
        $db,
        'SELECT id FROM personas WHERE curp = ? LIMIT 1',
        's',
        $curp
    );

    return $id === null ? null : (int)$id;
}

function getPersonaIdByCorreo(mysqli $db, string $correo): ?int
{
    $id = querySingleValue(
        $db,
        'SELECT id FROM personas WHERE correo = ? LIMIT 1',
        's',
        $correo
    );

    return $id === null ? null : (int)$id;
}

function upsertPersonaAlumno(
    mysqli $db,
    string $curp,
    string $nombreCapturado,
    ?string $fechaNacimiento,
    ?string $sexo,
    ?string $telefono,
    ?string $correo,
    int $domicilioId
): int {
    $personaId = getPersonaIdByCurp($db, $curp);

    // Se conserva nombre completo en dos columnas para no perder captura original.
    $nombre = $nombreCapturado;

    if ($personaId !== null) {
        if ($correo !== null) {
            $correoOwner = getPersonaIdByCorreo($db, $correo);
            if ($correoOwner !== null && $correoOwner !== $personaId) {
                throw new RuntimeException('El correo del aspirante ya esta en uso por otra persona');
            }
        }

        $stmt = $db->prepare(
            'UPDATE personas
             SET nombre = ?,
                 nombre_completo_capturado = ?,
                 fecha_nacimiento = ?,
                 sexo = ?,
                 telefono = ?,
                 correo = ?,
                 domicilio_id = ?
             WHERE id = ?'
        );
        $stmt->bind_param(
            'ssssssii',
            $nombre,
            $nombreCapturado,
            $fechaNacimiento,
            $sexo,
            $telefono,
            $correo,
            $domicilioId,
            $personaId
        );
        $stmt->execute();
        $stmt->close();

        return $personaId;
    }

    if ($correo !== null) {
        $correoOwner = getPersonaIdByCorreo($db, $correo);
        if ($correoOwner !== null) {
            throw new RuntimeException('El correo del aspirante ya esta en uso por otra persona');
        }
    }

    $apellidoPaterno = null;
    $apellidoMaterno = null;

    $stmt = $db->prepare(
        'INSERT INTO personas (
            curp,
            nombre,
            apellido_paterno,
            apellido_materno,
            nombre_completo_capturado,
            correo,
            telefono,
            domicilio_id,
            fecha_nacimiento,
            sexo
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );

    $stmt->bind_param(
        'sssssssiss',
        $curp,
        $nombre,
        $apellidoPaterno,
        $apellidoMaterno,
        $nombreCapturado,
        $correo,
        $telefono,
        $domicilioId,
        $fechaNacimiento,
        $sexo
    );
    $stmt->execute();
    $id = (int)$stmt->insert_id;
    $stmt->close();

    return $id;
}

function upsertTutorPersona(
    mysqli $db,
    ?string $tutorNombre,
    ?string $tutorTelefono,
    ?string $tutorTelefono2,
    ?string $tutorCorreo,
    ?int $tutorDomicilioId
): ?int {
    if ($tutorNombre === null && $tutorTelefono === null && $tutorCorreo === null) {
        return null;
    }

    $personaId = null;

    if ($tutorCorreo !== null) {
        $personaId = getPersonaIdByCorreo($db, $tutorCorreo);
    }

    if ($personaId === null) {
        $stmt = $db->prepare(
            'SELECT id FROM personas
             WHERE nombre_completo_capturado = ?
               AND (telefono <=> ?)
             LIMIT 1'
        );
        $stmt->bind_param('ss', $tutorNombre, $tutorTelefono);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();

        if ($row) {
            $personaId = (int)$row['id'];
        }
    }

    if ($personaId !== null) {
        $stmt = $db->prepare(
            'UPDATE personas
             SET nombre = ?,
                 nombre_completo_capturado = ?,
                 correo = ?,
                 telefono = ?,
                 telefono_secundario = ?,
                 domicilio_id = ?
             WHERE id = ?'
        );
        $stmt->bind_param(
            'sssssii',
            $tutorNombre,
            $tutorNombre,
            $tutorCorreo,
            $tutorTelefono,
            $tutorTelefono2,
            $tutorDomicilioId,
            $personaId
        );
        $stmt->execute();
        $stmt->close();

        return $personaId;
    }

    $apellidoPaterno = null;
    $apellidoMaterno = null;
    $curp = null;

    $stmt = $db->prepare(
        'INSERT INTO personas (
            curp,
            nombre,
            apellido_paterno,
            apellido_materno,
            nombre_completo_capturado,
            correo,
            telefono,
            telefono_secundario,
            domicilio_id
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param(
        'ssssssssi',
        $curp,
        $tutorNombre,
        $apellidoPaterno,
        $apellidoMaterno,
        $tutorNombre,
        $tutorCorreo,
        $tutorTelefono,
        $tutorTelefono2,
        $tutorDomicilioId
    );
    $stmt->execute();
    $id = (int)$stmt->insert_id;
    $stmt->close();

    return $id;
}

function getOrCreateTutor(mysqli $db, int $personaId): int
{
    $id = querySingleValue(
        $db,
        'SELECT id FROM tutores WHERE persona_id = ? LIMIT 1',
        'i',
        $personaId
    );

    if ($id !== null) {
        return (int)$id;
    }

    $tipoTutor = 'TUTOR_LEGAL';
    $activo = 1;
    $observaciones = null;

    $stmt = $db->prepare(
        'INSERT INTO tutores (persona_id, tipo_tutor, activo, observaciones)
         VALUES (?, ?, ?, ?)'
    );
    $stmt->bind_param('isis', $personaId, $tipoTutor, $activo, $observaciones);
    $stmt->execute();
    $id = (int)$stmt->insert_id;
    $stmt->close();

    return $id;
}

function getOrCreateEscuelaProcedencia(
    mysqli $db,
    ?string $nombre,
    ?string $cct,
    ?string $tipoSecundaria,
    ?string $estado,
    ?string $municipio
): ?int {
    if ($nombre === null && $cct === null) {
        return null;
    }

    $tipoEscuela = normalizeTipoEscuelaProcedencia($tipoSecundaria);

    if ($cct !== null) {
        $existing = querySingleValue(
            $db,
            'SELECT id FROM escuelas_procedencia WHERE cct = ? LIMIT 1',
            's',
            $cct
        );

        if ($existing !== null) {
            $id = (int)$existing;
            $stmt = $db->prepare(
                'UPDATE escuelas_procedencia
                 SET nombre = COALESCE(?, nombre),
                     tipo = ?,
                     estado = ?,
                     municipio = ?
                 WHERE id = ?'
            );
            $stmt->bind_param('ssssi', $nombre, $tipoEscuela, $estado, $municipio, $id);
            $stmt->execute();
            $stmt->close();

            return $id;
        }
    }

    if ($nombre !== null) {
        $stmt = $db->prepare(
            'SELECT id FROM escuelas_procedencia
             WHERE nombre = ?
               AND (municipio <=> ?)
               AND (estado <=> ?)
             LIMIT 1'
        );
        $stmt->bind_param('sss', $nombre, $municipio, $estado);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();

        if ($row) {
            return (int)$row['id'];
        }
    }

    $activa = 1;

    $stmt = $db->prepare(
        'INSERT INTO escuelas_procedencia (cct, nombre, tipo, estado, municipio, activa)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('sssssi', $cct, $nombre, $tipoEscuela, $estado, $municipio, $activa);
    $stmt->execute();
    $id = (int)$stmt->insert_id;
    $stmt->close();

    return $id;
}

function resolveCarreraId(mysqli $db, string $carreraNombre): ?int
{
    $stmt = $db->prepare(
        'SELECT id FROM carreras
         WHERE UPPER(nombre) = UPPER(?)
            OR UPPER(clave) = UPPER(?)
         LIMIT 1'
    );
    $stmt->bind_param('ss', $carreraNombre, $carreraNombre);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();

    return $row ? (int)$row['id'] : null;
}

$transactionStarted = false;

try {
    $periodoClave = valueOrNull($_POST['periodo_clave'] ?? null);
    $nombre = normalizeText($_POST['nombre'] ?? null);
    $curp = normalizeText($_POST['curp'] ?? null);
    $fechaNacimiento = valueOrNull($_POST['fecha_nacimiento'] ?? null);
    $sexo = normalizeSexo($_POST['sexo'] ?? null);
    $telefono = valueOrNull($_POST['telefono'] ?? null);
    $correo = valueOrNull($_POST['correo'] ?? null);

    $domicilio = normalizeText($_POST['domicilio'] ?? null);
    $estado = normalizeText($_POST['estado'] ?? null);
    $municipio = normalizeText($_POST['municipio'] ?? null);

    $opcion1 = normalizeText($_POST['opcion1'] ?? null);
    $opcion2 = normalizeText($_POST['opcion2'] ?? null);
    $opcion3 = normalizeText($_POST['opcion3'] ?? null);

    $tutorNombre = normalizeText($_POST['tutor_nombre'] ?? null);
    $tutorTelefono = valueOrNull($_POST['tutor_telefono'] ?? null);
    $tutorTelefono2 = valueOrNull($_POST['tutor_tel2'] ?? null);
    $tutorCorreo = valueOrNull($_POST['tutor_correo'] ?? null);
    $tutorDomicilio = normalizeText($_POST['tutor_domicilio'] ?? null);
    $tutorMunicipio = normalizeText($_POST['tutor_municipio'] ?? null);
    $tutorEstado = normalizeText($_POST['tutor_estado'] ?? null);

    $escuelaNombre = normalizeText($_POST['escuela_nombre'] ?? null);
    $cct = normalizeText($_POST['cct'] ?? null);
    $escuelaMunicipio = normalizeText($_POST['escuela_municipio'] ?? null);
    $escuelaEstado = normalizeText($_POST['escuela_estado'] ?? null);
    $tipoSecundaria = normalizeTipoSecundaria($_POST['tipo_secundaria'] ?? null);
    $beca = normalizeBeca($_POST['beca'] ?? null);
    $promedioRaw = valueOrNull($_POST['promedio_general'] ?? null);

    if ($nombre === null) {
        throw new RuntimeException('El nombre del aspirante es obligatorio');
    }

    if ($curp === null || strlen($curp) !== 18) {
        throw new RuntimeException('La CURP del aspirante es obligatoria y debe tener 18 caracteres');
    }

    if ($fechaNacimiento === null) {
        throw new RuntimeException('La fecha de nacimiento es obligatoria');
    }

    if ($sexo === null) {
        throw new RuntimeException('El sexo es obligatorio');
    }

    if ($opcion1 === null) {
        throw new RuntimeException('La opcion 1 de carrera es obligatoria');
    }

    $promedio = null;
    if ($promedioRaw !== null) {
        $promedio = (float)$promedioRaw;
        if ($promedio < 0 || $promedio > 10) {
            throw new RuntimeException('El promedio general debe estar entre 0 y 10');
        }
    }

    $periodoId = getPeriodoId($link, $periodoClave);
    if ($periodoId === null) {
        throw new RuntimeException('No se encontro periodo escolar activo. Crea un periodo o envia periodo_clave');
    }

    $link->begin_transaction();
    $transactionStarted = true;

    $domicilioId = createDomicilio($link, $domicilio, $estado, $municipio);

    $personaId = upsertPersonaAlumno(
        $link,
        $curp,
        $nombre,
        $fechaNacimiento,
        $sexo,
        $telefono,
        $correo,
        $domicilioId
    );

    $escuelaId = getOrCreateEscuelaProcedencia(
        $link,
        $escuelaNombre,
        $cct,
        $tipoSecundaria,
        $escuelaEstado,
        $escuelaMunicipio
    );

    $folio = createFolio($link);
    $estatus = 'REGISTRADO';
    $anioEgreso = null;
    $observaciones = null;
    $convertidoAlumnoId = null;
    $fechaConversion = null;

    $stmtAspirante = $link->prepare(
        'INSERT INTO aspirantes (
            persona_id,
            periodo_id,
            folio,
            estatus,
            escuela_procedencia_id,
            escuela_procedencia_nombre,
            escuela_procedencia_cct,
            escuela_procedencia_municipio,
            escuela_procedencia_estado,
            tipo_secundaria,
            promedio_secundaria,
            anio_egreso,
            beca,
            observaciones,
            convertido_alumno_id,
            fecha_conversion
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );

    $stmtAspirante->bind_param(
        'iississsssdiiiss',
        $personaId,
        $periodoId,
        $folio,
        $estatus,
        $escuelaId,
        $escuelaNombre,
        $cct,
        $escuelaMunicipio,
        $escuelaEstado,
        $tipoSecundaria,
        $promedio,
        $anioEgreso,
        $beca,
        $observaciones,
        $convertidoAlumnoId,
        $fechaConversion
    );
    $stmtAspirante->execute();
    $aspiranteId = (int)$stmtAspirante->insert_id;
    $stmtAspirante->close();

    $opciones = [
        1 => $opcion1,
        2 => $opcion2,
        3 => $opcion3,
    ];

    foreach ($opciones as $orden => $opcionNombre) {
        if ($opcionNombre === null) {
            continue;
        }

        if ($orden < 1 || $orden > 3) {
            throw new RuntimeException('Orden de opcion invalido');
        }

        $carreraId = resolveCarreraId($link, $opcionNombre);
        $especialidadId = null;
        $asignada = 0;

        $stmtOpcion = $link->prepare(
            'INSERT INTO aspirantes_opciones_carrera (
                aspirante_id,
                orden_opcion,
                carrera_id,
                carrera_nombre_capturada,
                especialidad_id,
                asignada
            ) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmtOpcion->bind_param(
            'iiisii',
            $aspiranteId,
            $orden,
            $carreraId,
            $opcionNombre,
            $especialidadId,
            $asignada
        );
        $stmtOpcion->execute();
        $stmtOpcion->close();
    }

    $motivoHistorial = 'Registro inicial de aspirante';
    $registradoPor = null;

    $stmtHist = $link->prepare(
        'INSERT INTO aspirantes_estatus_historial (
            aspirante_id,
            estatus,
            motivo,
            registrado_por_usuario_id
        ) VALUES (?, ?, ?, ?)'
    );
    $stmtHist->bind_param('issi', $aspiranteId, $estatus, $motivoHistorial, $registradoPor);
    $stmtHist->execute();
    $stmtHist->close();

    $tutorDomicilioId = null;
    if ($tutorDomicilio !== null || $tutorMunicipio !== null || $tutorEstado !== null) {
        $tutorDomicilioId = createDomicilio($link, $tutorDomicilio, $tutorEstado, $tutorMunicipio);
    }

    $tutorPersonaId = upsertTutorPersona(
        $link,
        $tutorNombre,
        $tutorTelefono,
        $tutorTelefono2,
        $tutorCorreo,
        $tutorDomicilioId
    );

    if ($tutorPersonaId !== null) {
        $tutorId = getOrCreateTutor($link, $tutorPersonaId);

        $parentesco = 'TUTOR_LEGAL';
        $esContactoPrincipal = 1;
        $viveConAspirante = 0;
        $comentarioTutor = null;

        $stmtAspiranteTutor = $link->prepare(
            'INSERT INTO aspirantes_tutores (
                aspirante_id,
                tutor_id,
                parentesco,
                es_contacto_principal,
                vive_con_aspirante,
                comentario
            ) VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                parentesco = VALUES(parentesco),
                es_contacto_principal = VALUES(es_contacto_principal),
                vive_con_aspirante = VALUES(vive_con_aspirante),
                comentario = VALUES(comentario)'
        );
        $stmtAspiranteTutor->bind_param(
            'iisiis',
            $aspiranteId,
            $tutorId,
            $parentesco,
            $esContactoPrincipal,
            $viveConAspirante,
            $comentarioTutor
        );
        $stmtAspiranteTutor->execute();
        $stmtAspiranteTutor->close();
    }

    $link->commit();

    api_success([
        'aspirante_id' => $aspiranteId,
        'folio' => $folio,
        'persona_id' => $personaId,
        'periodo_id' => $periodoId,
    ], 'Aspirante registrado correctamente');
} catch (Throwable $e) {
    if ($transactionStarted) {
        try {
            $link->rollback();
        } catch (Throwable $ignored) {
            // No-op
        }
    }

    api_error($e->getMessage(), 422, 'ASPIRANTE_CREATE_ERROR');
}
