<?php
declare(strict_types=1);

require_once __DIR__ . '/../_core/mobile_api.php';
require_once __DIR__ . '/../../../conexion.php';

mobile_bootstrap();
mobile_require_method('GET');

$auth = mobile_require_mobile_role(['orientacion']);
$user = is_array($auth['user'] ?? null) ? $auth['user'] : [];

$limiteRaw = (int)($_GET['limite'] ?? 25);
$limite = max(5, min(100, $limiteRaw));

$stats = [
    'incidencias_abiertas' => 0,
    'incidencias_total' => 0,
    'alumnos_con_incidencias' => 0,
];

$statsSql = 'SELECT
                SUM(CASE WHEN ia.estatus IN ("ABIERTA", "EN_SEGUIMIENTO") THEN 1 ELSE 0 END) AS incidencias_abiertas,
                COUNT(*) AS incidencias_total,
                COUNT(DISTINCT ia.alumno_id) AS alumnos_con_incidencias
             FROM incidencias_aula ia
             INNER JOIN tipos_incidencia ti ON ti.id = ia.tipo_incidencia_id
             WHERE ti.codigo NOT IN ("ASISTENCIA", "RETARDO", "PERMISO")';
$statsResult = $link->query($statsSql);
$statsRow = $statsResult ? $statsResult->fetch_assoc() : null;
if (is_array($statsRow)) {
    $stats['incidencias_abiertas'] = (int)($statsRow['incidencias_abiertas'] ?? 0);
    $stats['incidencias_total'] = (int)($statsRow['incidencias_total'] ?? 0);
    $stats['alumnos_con_incidencias'] = (int)($statsRow['alumnos_con_incidencias'] ?? 0);
}

$tiposIncidencia = [];
$tiposResult = $link->query(
    'SELECT id, codigo, nombre, gravedad, requiere_seguimiento
     FROM tipos_incidencia
     WHERE activa = 1
       AND codigo NOT IN ("ASISTENCIA", "RETARDO", "PERMISO")
     ORDER BY nombre ASC'
);
if ($tiposResult) {
    while ($row = $tiposResult->fetch_assoc()) {
        if (is_array($row)) {
            $tiposIncidencia[] = $row;
        }
    }
}

$alumnos = [];
$alumnosResult = $link->query(
    'SELECT
        a.id AS alumno_id,
        a.no_control,
        p.nombre,
        p.apellido_paterno,
        p.apellido_materno
     FROM alumnos a
     INNER JOIN personas p ON p.id = a.persona_id
     WHERE a.activo = 1
     ORDER BY p.apellido_paterno ASC, p.apellido_materno ASC, p.nombre ASC
     LIMIT 350'
);
if ($alumnosResult) {
    while ($row = $alumnosResult->fetch_assoc()) {
        if (is_array($row)) {
            $alumnos[] = $row;
        }
    }
}

$incidenciasRecientes = [];
$stmtIncidencias = $link->prepare(
    'SELECT
        ia.id,
        ia.fecha_hora,
        ia.estatus,
        ia.descripcion,
        ia.acciones_tomadas,
        ti.id AS tipo_incidencia_id,
        ti.codigo AS tipo_codigo,
        ti.nombre AS tipo_nombre,
        ti.gravedad,
        a.id AS alumno_id,
        a.no_control,
        p.nombre,
        p.apellido_paterno,
        p.apellido_materno,
        pe.clave AS periodo_clave,
        pe.nombre AS periodo_nombre
     FROM incidencias_aula ia
     INNER JOIN tipos_incidencia ti ON ti.id = ia.tipo_incidencia_id
     LEFT JOIN alumnos a ON a.id = ia.alumno_id
     LEFT JOIN personas p ON p.id = a.persona_id
     LEFT JOIN periodos_escolares pe ON pe.id = ia.periodo_id
     WHERE ti.codigo NOT IN ("ASISTENCIA", "RETARDO", "PERMISO")
     ORDER BY ia.fecha_hora DESC, ia.id DESC
     LIMIT ?'
);
if ($stmtIncidencias) {
    $stmtIncidencias->bind_param('i', $limite);
    $stmtIncidencias->execute();
    $resultIncidencias = $stmtIncidencias->get_result();

    if ($resultIncidencias) {
        while ($row = $resultIncidencias->fetch_assoc()) {
            if (is_array($row)) {
                $incidenciasRecientes[] = $row;
            }
        }
    }

    $stmtIncidencias->close();
}

api_success([
    'user' => mobile_build_user_payload($user, 'orientacion'),
    'stats' => $stats,
    'tipos_incidencia' => $tiposIncidencia,
    'alumnos' => $alumnos,
    'incidencias_recientes' => $incidenciasRecientes,
], 'Panel orientacion cargado.');
