<?php
declare(strict_types=1);

require_once __DIR__ . '/../_core/mobile_api.php';
require_once __DIR__ . '/../../../conexion.php';
require_once __DIR__ . '/../../../app/Core/DocentePortal.php';

mobile_bootstrap();
mobile_require_method('POST');

$auth = mobile_require_mobile_role(['docente']);
$user = is_array($auth['user'] ?? null) ? $auth['user'] : [];
$docenteContext = docente_fetch_context($link, $user);

if (!is_array($docenteContext)) {
    api_error('No se encontro un contexto valido de docente.', 404, 'DOCENTE_CONTEXT_NOT_FOUND');
    exit;
}

$payload = mobile_read_json_body();
$cargaDocenteId = (int)($payload['carga_docente_id'] ?? 0);
$sesionRaw = (int)($payload['sesion'] ?? 1);
$sesion = ($sesionRaw >= 1 && $sesionRaw <= 4) ? $sesionRaw : 1;

$fecha = mobile_normalize_date((string)($payload['fecha'] ?? ''));
if ($fecha === null) {
    $fecha = date('Y-m-d');
}

if ($cargaDocenteId <= 0) {
    api_error('Selecciona una carga valida antes de guardar asistencia.', 422, 'INVALID_CARGA');
    exit;
}

$rawStatuses = is_array($payload['statuses'] ?? null) ? $payload['statuses'] : [];
$rawNotes = is_array($payload['notes'] ?? null) ? $payload['notes'] : [];

$statuses = [];
foreach ($rawStatuses as $alumnoIdRaw => $statusRaw) {
    $alumnoId = (int)$alumnoIdRaw;
    if ($alumnoId <= 0) {
        continue;
    }

    $status = strtoupper(trim((string)$statusRaw));
    if (!in_array($status, ['PRESENTE', 'FALTA', 'RETARDO', 'PERMISO'], true)) {
        $status = 'PRESENTE';
    }

    $statuses[$alumnoId] = $status;
}

$notes = [];
foreach ($rawNotes as $alumnoIdRaw => $noteRaw) {
    $alumnoId = (int)$alumnoIdRaw;
    if ($alumnoId <= 0) {
        continue;
    }

    $note = trim((string)$noteRaw);
    if ($note === '') {
        continue;
    }

    if (strlen($note) > 600) {
        $note = substr($note, 0, 600);
    }

    $notes[$alumnoId] = $note;
}

$result = docente_save_attendance(
    $link,
    $docenteContext,
    $cargaDocenteId,
    $fecha,
    $sesion,
    $statuses,
    $notes
);

if (!((bool)($result['ok'] ?? false))) {
    api_error((string)($result['message'] ?? 'No fue posible guardar el pase de lista.'), 422, 'ATTENDANCE_SAVE_ERROR');
    exit;
}

api_success([
    'result' => $result,
], (string)($result['message'] ?? 'Pase de lista guardado.'));
