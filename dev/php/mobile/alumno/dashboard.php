<?php
declare(strict_types=1);

require_once __DIR__ . '/../_core/mobile_api.php';
require_once __DIR__ . '/../../../conexion.php';
require_once __DIR__ . '/../../../app/Core/AlumnoPortal.php';

mobile_bootstrap();
mobile_require_method('GET');

$auth = mobile_require_mobile_role(['alumno']);
$user = is_array($auth['user'] ?? null) ? $auth['user'] : [];

$alumnoContext = alumno_fetch_context($link, $user);
if (!is_array($alumnoContext)) {
    api_error('No se encontro un contexto valido de alumno.', 404, 'ALUMNO_CONTEXT_NOT_FOUND');
    exit;
}

if ((int)($alumnoContext['alumno_activo'] ?? 0) !== 1) {
    api_error('El alumno autenticado esta inactivo.', 403, 'ALUMNO_INACTIVO');
    exit;
}

$alumnoId = (int)($alumnoContext['alumno_id'] ?? 0);
if ($alumnoId <= 0) {
    api_error('No se encontro expediente de alumno.', 404, 'ALUMNO_NOT_FOUND');
    exit;
}

$calificacionesLimiteRaw = (int)($_GET['calificaciones_limite'] ?? 40);
$calificacionesLimite = max(1, min(200, $calificacionesLimiteRaw));

$incidenciasLimiteRaw = (int)($_GET['incidencias_limite'] ?? 25);
$incidenciasLimite = max(1, min(200, $incidenciasLimiteRaw));

$summary = alumno_fetch_summary($link, $alumnoId);
$calificaciones = alumno_fetch_calificaciones($link, $alumnoId, $calificacionesLimite);
$incidencias = alumno_fetch_incidencias($link, $alumnoId, $incidenciasLimite, false);
$inasistencias = alumno_fetch_incidencias($link, $alumnoId, $incidenciasLimite, true);
$permisos = alumno_fetch_permisos($link, $alumnoId, $incidenciasLimite);
$vinculacionPermitida = alumno_semestre_vinculacion_permitido($alumnoContext);

$vinculacionLinks = [
    'servicio_social' => '/serviciosocial/index.php',
    'practicas_profesionales' => '/practicasprofesionales/index.php',
];

api_success([
    'user' => mobile_build_user_payload($user, 'alumno'),
    'context' => $alumnoContext,
    'flags' => [
        'vinculacion_permitida' => $vinculacionPermitida,
    ],
    'links' => $vinculacionLinks,
    'summary' => $summary,
    'calificaciones' => $calificaciones,
    'incidencias' => $incidencias,
    'inasistencias' => $inasistencias,
    'permisos' => $permisos,
], 'Panel alumno cargado.');
