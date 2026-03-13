<?php
declare(strict_types=1);

require_once __DIR__ . '/../_core/mobile_api.php';
require_once __DIR__ . '/../../../conexion.php';

mobile_bootstrap();
mobile_require_method('POST');

$auth = mobile_require_mobile_role(['orientacion']);
$user = is_array($auth['user'] ?? null) ? $auth['user'] : [];

$payload = mobile_read_json_body();
$alumnoId = (int)($payload['alumno_id'] ?? 0);
$tipoIncidenciaId = (int)($payload['tipo_incidencia_id'] ?? 0);
$descripcion = trim((string)($payload['descripcion'] ?? ''));
$accionesTomadas = trim((string)($payload['acciones_tomadas'] ?? ''));

if ($alumnoId <= 0) {
    api_error('Selecciona un alumno valido para registrar la incidencia.', 422, 'INVALID_ALUMNO');
    exit;
}

if ($tipoIncidenciaId <= 0) {
    api_error('Selecciona un tipo de incidencia valido.', 422, 'INVALID_TIPO_INCIDENCIA');
    exit;
}

if ($descripcion === '') {
    api_error('Captura la descripcion de la incidencia.', 422, 'EMPTY_DESCRIPCION');
    exit;
}

if (strlen($descripcion) > 2000) {
    $descripcion = substr($descripcion, 0, 2000);
}

if (strlen($accionesTomadas) > 2000) {
    $accionesTomadas = substr($accionesTomadas, 0, 2000);
}

$stmtAlumno = $link->prepare('SELECT id FROM alumnos WHERE id = ? AND activo = 1 LIMIT 1');
if (!$stmtAlumno) {
    api_error('No se pudo validar el alumno seleccionado.', 500, 'ALUMNO_VALIDATE_ERROR');
    exit;
}

$stmtAlumno->bind_param('i', $alumnoId);
$stmtAlumno->execute();
$resultAlumno = $stmtAlumno->get_result();
$alumnoRow = $resultAlumno ? $resultAlumno->fetch_assoc() : null;
$stmtAlumno->close();

if (!is_array($alumnoRow)) {
    api_error('El alumno seleccionado no esta activo.', 422, 'ALUMNO_INACTIVO');
    exit;
}

$stmtTipo = $link->prepare(
    'SELECT id, codigo
     FROM tipos_incidencia
     WHERE id = ?
       AND activa = 1
     LIMIT 1'
);
if (!$stmtTipo) {
    api_error('No se pudo validar el tipo de incidencia.', 500, 'TIPO_VALIDATE_ERROR');
    exit;
}

$stmtTipo->bind_param('i', $tipoIncidenciaId);
$stmtTipo->execute();
$resultTipo = $stmtTipo->get_result();
$tipoRow = $resultTipo ? $resultTipo->fetch_assoc() : null;
$stmtTipo->close();

if (!is_array($tipoRow)) {
    api_error('Tipo de incidencia invalido o inactivo.', 422, 'TIPO_INCIDENCIA_INVALIDO');
    exit;
}

$tipoCodigo = strtoupper(trim((string)($tipoRow['codigo'] ?? '')));
if (in_array($tipoCodigo, ['ASISTENCIA', 'RETARDO', 'PERMISO'], true)) {
    api_error('El tipo seleccionado no corresponde a sanciones de orientacion.', 422, 'TIPO_INCIDENCIA_NO_PERMITIDO');
    exit;
}

$periodoId = mobile_resolve_periodo_vigente_id($link);
if ($periodoId === null || $periodoId <= 0) {
    api_error('No fue posible determinar el periodo escolar vigente.', 422, 'PERIODO_NOT_FOUND');
    exit;
}

$fecha = mobile_normalize_date((string)($payload['fecha'] ?? ''));
if ($fecha === null) {
    $fecha = date('Y-m-d');
}

$fechaHora = $fecha . ' ' . date('H:i:s');
$registradoPorUsuarioId = isset($user['id']) && is_numeric($user['id']) ? (int)$user['id'] : 0;

if ($registradoPorUsuarioId > 0) {
    $stmtInsert = $link->prepare(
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
        ) VALUES (?, ?, NULL, ?, NULL, ?, ?, ?, "ABIERTA", ?, NULL)'
    );

    if (!$stmtInsert) {
        api_error('No se pudo preparar el registro de la incidencia.', 500, 'INCIDENCIA_INSERT_ERROR');
        exit;
    }

    $stmtInsert->bind_param(
        'iiisssi',
        $tipoIncidenciaId,
        $periodoId,
        $alumnoId,
        $fechaHora,
        $descripcion,
        $accionesTomadas,
        $registradoPorUsuarioId
    );
} else {
    $stmtInsert = $link->prepare(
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
        ) VALUES (?, ?, NULL, ?, NULL, ?, ?, ?, "ABIERTA", NULL, NULL)'
    );

    if (!$stmtInsert) {
        api_error('No se pudo preparar el registro de la incidencia.', 500, 'INCIDENCIA_INSERT_ERROR');
        exit;
    }

    $stmtInsert->bind_param(
        'iiisss',
        $tipoIncidenciaId,
        $periodoId,
        $alumnoId,
        $fechaHora,
        $descripcion,
        $accionesTomadas
    );
}

if (!$stmtInsert->execute()) {
    $stmtInsert->close();
    api_error('No se pudo registrar la incidencia de orientacion.', 500, 'INCIDENCIA_SAVE_ERROR');
    exit;
}

$incidenciaId = (int)$link->insert_id;
$stmtInsert->close();

api_success([
    'incidencia_id' => $incidenciaId,
    'alumno_id' => $alumnoId,
    'tipo_incidencia_id' => $tipoIncidenciaId,
    'fecha_hora' => $fechaHora,
], 'Incidencia registrada correctamente.');
