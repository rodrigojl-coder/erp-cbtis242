<?php
declare(strict_types=1);

require_once __DIR__ . '/../_core/mobile_api.php';
require_once __DIR__ . '/../../../conexion.php';
require_once __DIR__ . '/../../../app/Core/DocentePortal.php';

if (!function_exists('mobile_docente_status_from_tipo')) {
    function mobile_docente_status_from_tipo(?string $tipoCodigo): string
    {
        $tipoCodigo = strtoupper(trim((string)$tipoCodigo));

        return match ($tipoCodigo) {
            'ASISTENCIA' => 'FALTA',
            'RETARDO' => 'RETARDO',
            'PERMISO' => 'PERMISO',
            default => 'PRESENTE',
        };
    }
}

mobile_bootstrap();
mobile_require_method('GET');

$auth = mobile_require_mobile_role(['docente']);
$user = is_array($auth['user'] ?? null) ? $auth['user'] : [];

$docenteContext = docente_fetch_context($link, $user);
if (!is_array($docenteContext)) {
    api_error('No se encontro un contexto valido de docente.', 404, 'DOCENTE_CONTEXT_NOT_FOUND');
    exit;
}

$docenteId = (int)($docenteContext['docente_id'] ?? 0);
if ($docenteId <= 0) {
    api_error('No se encontro un docente valido para esta sesion.', 404, 'DOCENTE_NOT_FOUND');
    exit;
}

$cargas = docente_fetch_cargas($link, $docenteId);
$cargaDocenteId = (int)($_GET['carga_docente_id'] ?? 0);

if ($cargaDocenteId <= 0 && $cargas !== []) {
    $cargaDocenteId = (int)($cargas[0]['carga_docente_id'] ?? 0);
}

$selectedCarga = null;
if ($cargaDocenteId > 0) {
    $selectedCarga = docente_fetch_carga_detail($link, $cargaDocenteId, $docenteId);
    if (!is_array($selectedCarga)) {
        api_error('La carga solicitada no pertenece al docente autenticado.', 403, 'CARGA_FORBIDDEN');
        exit;
    }
}

$fecha = mobile_normalize_date((string)($_GET['fecha'] ?? ''));
if ($fecha === null) {
    $fecha = date('Y-m-d');
}

$sesionRaw = (int)($_GET['sesion'] ?? 1);
$sesion = ($sesionRaw >= 1 && $sesionRaw <= 4) ? $sesionRaw : 1;

$alumnos = [];
$statuses = [];

if ($cargaDocenteId > 0) {
    $alumnos = docente_fetch_alumnos_carga($link, $cargaDocenteId);
    $attendanceRows = docente_fetch_attendance_rows($link, $cargaDocenteId, $fecha, $sesion);

    foreach ($alumnos as $index => $alumno) {
        if (!is_array($alumno)) {
            continue;
        }

        $alumnoId = (int)($alumno['alumno_id'] ?? 0);
        if ($alumnoId <= 0) {
            continue;
        }

        $attendanceRow = $attendanceRows[$alumnoId] ?? null;
        $status = 'PRESENTE';
        $notaActual = '';

        if (is_array($attendanceRow)) {
            $status = mobile_docente_status_from_tipo((string)($attendanceRow['tipo_codigo'] ?? ''));
            $notaActual = trim((string)($attendanceRow['descripcion'] ?? ''));
        }

        $statuses[(string)$alumnoId] = $status;
        $alumnos[$index]['status_actual'] = $status;
        $alumnos[$index]['nota_actual'] = $notaActual;
    }
}

$tiposIncidencia = docente_fetch_tipos_incidencia($link, false);
$recientes = docente_fetch_recent_incidencias($link, $docenteId, 20);

api_success([
    'user' => mobile_build_user_payload($user, 'docente'),
    'context' => $docenteContext,
    'cargas' => $cargas,
    'selected_carga' => $selectedCarga,
    'selected_carga_docente_id' => $cargaDocenteId,
    'selected_fecha' => $fecha,
    'selected_sesion' => $sesion,
    'alumnos' => $alumnos,
    'statuses' => $statuses,
    'tipos_incidencia' => $tiposIncidencia,
    'incidencias_recientes' => $recientes,
], 'Panel docente cargado.');
