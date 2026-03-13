<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/AlumnoPortal.php';

auth_require_login('/dev');

$tramite = strtoupper(trim((string)($_GET['tramite'] ?? '')));
$codigoDocumento = strtoupper(trim((string)($_GET['codigo'] ?? '')));

if ($tramite === 'SERVICIO_SOCIAL') {
    auth_require_module_access('mi_servicio_social', '/dev');
} elseif ($tramite === 'PRACTICAS_PROFESIONALES') {
    auth_require_module_access('mi_practicas', '/dev');
}

$currentUser = auth_current_user() ?? [];
$alumno = alumno_fetch_context($link, $currentUser);

$h = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};

$toUpper = static function (string $value): string {
    if (function_exists('mb_strtoupper')) {
        return mb_strtoupper($value, 'UTF-8');
    }

    return strtoupper($value);
};

$tableExists = static function (mysqli $db, string $tableName): bool {
    $escaped = $db->real_escape_string($tableName);
    $result = $db->query("SHOW TABLES LIKE '{$escaped}'");
    return $result && (int)$result->num_rows > 0;
};

$columnExists = static function (mysqli $db, string $tableName, string $columnName): bool {
    $escapedTable = str_replace('`', '``', $tableName);
    $escapedColumn = $db->real_escape_string($columnName);
    $result = $db->query("SHOW COLUMNS FROM `{$escapedTable}` LIKE '{$escapedColumn}'");
    return $result && (int)$result->num_rows > 0;
};

$errorMessage = '';
$warningMessage = '';
$successMessage = '';
$hasEncargadoFirmanteColumn = false;

$documento = null;
$expediente = null;
$regla = null;
$control = [
    'estatus' => 'PENDIENTE',
    'fecha_entrega' => '',
    'horas_reportadas' => '',
    'observaciones' => '',
];

if (!in_array($tramite, ['SERVICIO_SOCIAL', 'PRACTICAS_PROFESIONALES'], true)) {
    $errorMessage = 'Tramite no valido para generar documento.';
}

if ($errorMessage === '' && $codigoDocumento === '') {
    $errorMessage = 'Codigo de documento no valido.';
}

if ($errorMessage === '' && (!is_array($alumno) || (int)($alumno['alumno_id'] ?? 0) <= 0)) {
    $errorMessage = 'No se pudo identificar al alumno autenticado.';
}

if ($errorMessage === '' && is_array($alumno) && !alumno_semestre_vinculacion_permitido($alumno)) {
    $errorMessage = 'Solo alumnos de 5 y 6 semestre pueden generar documentos de vinculacion.';
}

$requiredTables = [
    'vinc_expedientes',
    'vinc_catalogo_documentos',
    'vinc_control_documental',
    'vinc_documentos_reglas',
    'vinc_dependencias',
    'vinc_encargados_dependencia',
    'periodos_escolares',
    $tramite === 'SERVICIO_SOCIAL' ? 'vinc_expediente_servicio_social' : 'vinc_expediente_practicas',
];

if ($errorMessage === '') {
    foreach ($requiredTables as $tableName) {
        if (!$tableExists($link, $tableName)) {
            $errorMessage = 'Faltan tablas requeridas para generar el documento.';
            break;
        }
    }
}

if ($errorMessage === '') {
    $hasEncargadoFirmanteColumn = $columnExists($link, 'vinc_encargados_dependencia', 'es_firmante');
}

if ($errorMessage === '') {
    $stmtDoc = $link->prepare(
        'SELECT id, codigo, nombre, requiere_periodo
         FROM vinc_catalogo_documentos
         WHERE codigo = ?
           AND tipo_tramite = ?
           AND activo = 1
         LIMIT 1'
    );

    if (!$stmtDoc) {
        $errorMessage = 'No se pudo validar el documento solicitado.';
    } else {
        $stmtDoc->bind_param('ss', $codigoDocumento, $tramite);
        $stmtDoc->execute();
        $docResult = $stmtDoc->get_result();
        $docRow = $docResult ? $docResult->fetch_assoc() : null;
        $stmtDoc->close();

        if (!is_array($docRow)) {
            $errorMessage = 'El documento solicitado no esta disponible para este tramite.';
        } else {
            $documento = $docRow;
        }
    }
}

if ($errorMessage === '' && is_array($alumno)) {
    $alumnoId = (int)($alumno['alumno_id'] ?? 0);
    $periodoVigenteId = (int)(alumno_resolve_periodo_id($link, $alumno) ?? 0);
    $encargadoJoinFilter = $hasEncargadoFirmanteColumn ? ' AND ved.es_firmante = 1' : '';
    $firmanteFallbackFilter = $hasEncargadoFirmanteColumn ? ' AND e2.es_firmante = 1' : '';

    if ($tramite === 'SERVICIO_SOCIAL') {
        $sqlExpediente = 'SELECT
                            ve.id,
                            ve.periodo_id,
                            ve.numero_lista,
                            ve.creditos_aprobados,
                            ve.modalidad,
                            ve.area,
                            pe.clave AS periodo_clave,
                            pe.nombre AS periodo_nombre,
                            vd.nombre AS dependencia_nombre,
                            vd.calle AS dependencia_calle,
                            vd.numero_exterior AS dependencia_numero,
                            vd.colonia AS dependencia_colonia,
                            vd.municipio AS dependencia_municipio,
                            vd.telefono AS dependencia_telefono,
                                     COALESCE(ved.profesion_siglas, vedf.profesion_siglas) AS encargado_profesion,
                                     COALESCE(ved.nombre, vedf.nombre) AS encargado_nombre_base,
                                     COALESCE(ved.cargo, vedf.cargo) AS encargado_cargo,
                                     CONCAT_WS(" ", COALESCE(ved.profesion_siglas, vedf.profesion_siglas), COALESCE(ved.nombre, vedf.nombre)) AS encargado_nombre,
                            ss.programa_nombre,
                            ss.subprograma_nombre,
                            ss.actividad_basica,
                            ss.area_dependencia,
                            ss.periodo_inicio,
                            ss.periodo_fin
                         FROM vinc_expedientes ve
                         INNER JOIN periodos_escolares pe ON pe.id = ve.periodo_id
                         INNER JOIN vinc_dependencias vd ON vd.id = ve.dependencia_id
                                 LEFT JOIN vinc_encargados_dependencia ved ON ved.id = ve.encargado_id
                                     AND ved.activo = 1' . $encargadoJoinFilter . '
                                 LEFT JOIN vinc_encargados_dependencia vedf ON vedf.id = (
                                     SELECT e2.id
                                     FROM vinc_encargados_dependencia e2
                                     WHERE e2.dependencia_id = ve.dependencia_id
                                        AND e2.activo = 1' . $firmanteFallbackFilter . '
                                     ORDER BY e2.es_principal DESC, e2.id ASC
                                     LIMIT 1
                                 )
                         LEFT JOIN vinc_expediente_servicio_social ss ON ss.expediente_id = ve.id
                         WHERE ve.alumno_id = ?
                           AND ve.tipo_tramite = "SERVICIO_SOCIAL"
                         ORDER BY (ve.periodo_id = ?) DESC, ve.created_at DESC
                         LIMIT 1';
    } else {
        $sqlExpediente = 'SELECT
                            ve.id,
                            ve.periodo_id,
                            ve.numero_lista,
                            ve.creditos_aprobados,
                            ve.modalidad,
                            ve.area,
                            pe.clave AS periodo_clave,
                            pe.nombre AS periodo_nombre,
                            vd.nombre AS dependencia_nombre,
                            vd.calle AS dependencia_calle,
                            vd.numero_exterior AS dependencia_numero,
                            vd.colonia AS dependencia_colonia,
                            vd.municipio AS dependencia_municipio,
                            vd.telefono AS dependencia_telefono,
                                     COALESCE(ved.profesion_siglas, vedf.profesion_siglas) AS encargado_profesion,
                                     COALESCE(ved.nombre, vedf.nombre) AS encargado_nombre_base,
                                     COALESCE(ved.cargo, vedf.cargo) AS encargado_cargo,
                                     CONCAT_WS(" ", COALESCE(ved.profesion_siglas, vedf.profesion_siglas), COALESCE(ved.nombre, vedf.nombre)) AS encargado_nombre,
                            pp.giro,
                            pp.area_practica,
                            pp.periodo_inicio AS practicas_periodo_inicio,
                            pp.periodo_fin AS practicas_periodo_fin
                         FROM vinc_expedientes ve
                         INNER JOIN periodos_escolares pe ON pe.id = ve.periodo_id
                         INNER JOIN vinc_dependencias vd ON vd.id = ve.dependencia_id
                                 LEFT JOIN vinc_encargados_dependencia ved ON ved.id = ve.encargado_id
                                     AND ved.activo = 1' . $encargadoJoinFilter . '
                                 LEFT JOIN vinc_encargados_dependencia vedf ON vedf.id = (
                                     SELECT e2.id
                                     FROM vinc_encargados_dependencia e2
                                     WHERE e2.dependencia_id = ve.dependencia_id
                                        AND e2.activo = 1' . $firmanteFallbackFilter . '
                                     ORDER BY e2.es_principal DESC, e2.id ASC
                                     LIMIT 1
                                 )
                         LEFT JOIN vinc_expediente_practicas pp ON pp.expediente_id = ve.id
                         WHERE ve.alumno_id = ?
                           AND ve.tipo_tramite = "PRACTICAS_PROFESIONALES"
                         ORDER BY (ve.periodo_id = ?) DESC, ve.created_at DESC
                         LIMIT 1';
    }

    $stmtExpediente = $link->prepare($sqlExpediente);
    if (!$stmtExpediente) {
        $errorMessage = 'No se pudo consultar el expediente del alumno.';
    } else {
        $stmtExpediente->bind_param('ii', $alumnoId, $periodoVigenteId);
        $stmtExpediente->execute();
        $expResult = $stmtExpediente->get_result();
        $expRow = $expResult ? $expResult->fetch_assoc() : null;
        $stmtExpediente->close();

        if (!is_array($expRow)) {
            $errorMessage = 'No existe un expediente activo para este tramite.';
        } else {
            $expediente = $expRow;
        }
    }
}

if ($errorMessage === '' && is_array($expediente) && is_array($documento)) {
    $requiredFields = [
        trim((string)($expediente['numero_lista'] ?? '')) !== '',
        trim((string)($expediente['modalidad'] ?? '')) !== '',
    ];

    if ($tramite === 'SERVICIO_SOCIAL') {
        $requiredFields[] = trim((string)($expediente['area'] ?? '')) !== '';
        $requiredFields[] = trim((string)($expediente['programa_nombre'] ?? '')) !== '';
        $requiredFields[] = trim((string)($expediente['subprograma_nombre'] ?? '')) !== '';
        $requiredFields[] = trim((string)($expediente['actividad_basica'] ?? '')) !== '';
        $requiredFields[] = trim((string)($expediente['area_dependencia'] ?? '')) !== '';
    } else {
        $requiredFields[] = trim((string)($expediente['giro'] ?? '')) !== '';
        $requiredFields[] = trim((string)($expediente['area_practica'] ?? '')) !== '';
    }

    foreach ($requiredFields as $isCompleteField) {
        if (!$isCompleteField) {
            $errorMessage = 'Completa tus datos iniciales del tramite antes de generar documentos.';
            break;
        }
    }
}

if ($errorMessage === '' && is_array($expediente) && is_array($documento)) {
    $expedienteId = (int)($expediente['id'] ?? 0);
    $documentoId = (int)($documento['id'] ?? 0);
    $periodoId = (int)($expediente['periodo_id'] ?? 0);

    $stmtControl = $link->prepare(
        'SELECT estatus, fecha_entrega, horas_reportadas, observaciones
         FROM vinc_control_documental
         WHERE expediente_id = ?
           AND documento_id = ?
         LIMIT 1'
    );

    if ($stmtControl) {
        $stmtControl->bind_param('ii', $expedienteId, $documentoId);
        $stmtControl->execute();
        $controlResult = $stmtControl->get_result();
        $controlRow = $controlResult ? $controlResult->fetch_assoc() : null;
        $stmtControl->close();

        if (is_array($controlRow)) {
            $control = $controlRow;
        }
    }

    $stmtRegla = $link->prepare(
        'SELECT fecha_documento, periodo_inicio, periodo_fin, membrete_id
         FROM vinc_documentos_reglas
         WHERE documento_id = ?
           AND periodo_id = ?
           AND activa = 1
         LIMIT 1'
    );

    if ($stmtRegla) {
        $stmtRegla->bind_param('ii', $documentoId, $periodoId);
        $stmtRegla->execute();
        $reglaResult = $stmtRegla->get_result();
        $reglaRow = $reglaResult ? $reglaResult->fetch_assoc() : null;
        $stmtRegla->close();

        if (is_array($reglaRow)) {
            $regla = $reglaRow;
        }
    }
}

$nombreAlumno = '';
if (is_array($alumno)) {
    $nombreAlumno = trim(implode(' ', array_filter([
        (string)($alumno['nombre'] ?? ''),
        (string)($alumno['apellido_paterno'] ?? ''),
        (string)($alumno['apellido_materno'] ?? ''),
    ])));
}

$nombreAlumnoMayus = $toUpper($nombreAlumno);

$especialidadNombre = trim((string)($alumno['especialidad_nombre'] ?? ''));
if ($especialidadNombre === '') {
    $especialidadNombre = trim((string)($alumno['carrera_nombre'] ?? ''));
}

$especialidadMayus = $toUpper($especialidadNombre);
$semestreAlumno = trim((string)($alumno['semestre'] ?? ''));
$noControlAlumno = trim((string)($alumno['no_control'] ?? ''));
$correoAlumno = trim((string)($alumno['correo'] ?? ''));
$telefonoAlumno = trim((string)($alumno['telefono'] ?? ''));
$numeroLista = trim((string)($expediente['numero_lista'] ?? ''));
$modalidad = trim((string)($expediente['modalidad'] ?? ''));

$domicilioAlumno = trim(implode(', ', array_filter([
    trim((string)($alumno['domicilio_calle'] ?? '') . ' ' . (string)($alumno['domicilio_numero_exterior'] ?? '')),
    trim((string)($alumno['domicilio_colonia'] ?? '')),
    trim((string)($alumno['domicilio_municipio'] ?? '')),
])));

$domicilioCalleAlumno = trim((string)($alumno['domicilio_calle'] ?? ''));
$domicilioNumeroAlumno = trim((string)($alumno['domicilio_numero_exterior'] ?? ''));
if ($domicilioNumeroAlumno === '') {
    $domicilioNumeroAlumno = 'S/N';
}

$domicilioColoniaAlumno = trim((string)($alumno['domicilio_colonia'] ?? ''));
$domicilioMunicipioAlumno = trim((string)($alumno['domicilio_municipio'] ?? ''));
$domicilioCodigoPostalAlumno = trim((string)($alumno['domicilio_codigo_postal'] ?? ''));

$domicilioCompromiso = $domicilioCalleAlumno;
if ($domicilioNumeroAlumno !== '') {
    $domicilioCompromiso = trim($domicilioCompromiso . ' # ' . $domicilioNumeroAlumno);
}

if ($domicilioCompromiso === '') {
    $domicilioCompromiso = 'N/D';
}

$dependenciaNombre = trim((string)($expediente['dependencia_nombre'] ?? ''));
$dependenciaGiro = trim((string)($expediente['giro'] ?? ''));
$dependenciaArea = trim((string)($expediente['area_practica'] ?? ''));
$dependenciaTelefono = trim((string)($expediente['dependencia_telefono'] ?? ''));
$dependenciaMunicipio = trim((string)($expediente['dependencia_municipio'] ?? ''));

$dependenciaDireccion = trim(implode(', ', array_filter([
    trim((string)($expediente['dependencia_calle'] ?? '') . ' ' . (string)($expediente['dependencia_numero'] ?? '')),
    trim((string)($expediente['dependencia_colonia'] ?? '')),
    $dependenciaMunicipio,
])));

$encargadoNombre = trim((string)($expediente['encargado_nombre'] ?? ''));
if ($encargadoNombre === '') {
    $encargadoNombre = trim(implode(' ', array_filter([
        (string)($expediente['encargado_profesion'] ?? ''),
        (string)($expediente['encargado_nombre_base'] ?? ''),
    ])));
}

$encargadoCargo = trim((string)($expediente['encargado_cargo'] ?? ''));
if ($encargadoCargo === '') {
    $encargadoCargo = 'RESPONSABLE DE LA DEPENDENCIA';
}

$encargadoNombreMayus = $toUpper($encargadoNombre);
$encargadoCargoMayus = $toUpper($encargadoCargo);

$tituloTramite = $tramite === 'SERVICIO_SOCIAL' ? 'Servicio Social' : 'Practicas Profesionales';
$backUrl = $tramite === 'SERVICIO_SOCIAL'
    ? '/dev/modulos/alumno/servicio_social.php'
    : '/dev/modulos/alumno/practicas.php';

$fechaHoy = date('Y-m-d');
$fechaDocumento = is_array($regla) && trim((string)($regla['fecha_documento'] ?? '')) !== ''
    ? trim((string)$regla['fecha_documento'])
    : $fechaHoy;

$estatusDocumento = strtoupper((string)($control['estatus'] ?? 'PENDIENTE'));

$plantelConfig = [];
if ($errorMessage === '' && $tableExists($link, 'vinc_plantel_config')) {
    $stmtConfig = $link->prepare(
        'SELECT
            clave_plantel,
            tipo_tramite,
            nombre,
            siglas,
            clave_cct,
            profesion_director,
            director_nombre,
            calle,
            numero_exterior,
            colonia,
            municipio,
            codigo_postal,
            telefono,
            correo,
            periodo_inicio,
            periodo_fin
         FROM vinc_plantel_config
         WHERE tipo_tramite IN (?, "GENERAL")
           AND activa = 1
         ORDER BY (tipo_tramite = ?) DESC, id DESC
         LIMIT 1'
    );

    if ($stmtConfig) {
        $stmtConfig->bind_param('ss', $tramite, $tramite);
        $stmtConfig->execute();
        $configResult = $stmtConfig->get_result();
        $configRow = $configResult ? $configResult->fetch_assoc() : null;
        $stmtConfig->close();

        if (is_array($configRow)) {
            $plantelConfig = $configRow;
        }
    }
}

$plantelNombre = trim((string)($plantelConfig['nombre'] ?? 'CENTRO DE BACHILLERATO TECNOLOGICO INDUSTRIAL Y DE SERVICIOS No. 242'));
$plantelSiglas = trim((string)($plantelConfig['siglas'] ?? 'CBTis No. 242'));
$plantelClaveCct = trim((string)($plantelConfig['clave_cct'] ?? '21DCT0242R'));
if ($plantelClaveCct === '') {
    $plantelClaveCct = '21DCT0242R';
}

$plantelMunicipio = trim((string)($plantelConfig['municipio'] ?? 'CUETZALAN, PUEBLA'));
$plantelDireccion = trim(implode(', ', array_filter([
    trim((string)($plantelConfig['calle'] ?? '') . ' ' . (string)($plantelConfig['numero_exterior'] ?? '')),
    trim((string)($plantelConfig['colonia'] ?? '')),
    $plantelMunicipio,
])));
$plantelTelefono = trim((string)($plantelConfig['telefono'] ?? ''));

$directorFirma = trim(implode(' ', array_filter([
    trim((string)($plantelConfig['profesion_director'] ?? '')),
    trim((string)($plantelConfig['director_nombre'] ?? '')),
])));
if ($directorFirma === '') {
    $directorFirma = 'DIRECCION DEL PLANTEL';
}
$directorFirmaMayus = $toUpper($directorFirma);
$directorCargo = 'DIRECTOR(A) DEL ' . ($plantelSiglas !== '' ? $plantelSiglas : 'PLANTEL');
$directorCargoMayus = $toUpper($directorCargo);

$responsableVinculacion = '';
$responsableVinculacionCargo = 'JEFATURA DEL DEPTO. DE VINCULACION CON EL S.P.';
if (
    $errorMessage === ''
    && $tableExists($link, 'usuarios')
    && $tableExists($link, 'usuarios_roles')
    && $tableExists($link, 'roles')
    && $tableExists($link, 'personas')
) {
    $stmtVinc = $link->prepare(
        'SELECT
            CONCAT_WS(" ", p.nombre, p.apellido_paterno, p.apellido_materno) AS nombre_completo
         FROM usuarios u
         INNER JOIN usuarios_roles ur ON ur.usuario_id = u.id
         INNER JOIN roles r ON r.id = ur.rol_id
         LEFT JOIN personas p ON p.id = u.persona_id
         WHERE u.activo = 1
           AND r.activo = 1
           AND r.codigo = "VINCULACION"
         ORDER BY u.id ASC
         LIMIT 1'
    );

    if ($stmtVinc) {
        $stmtVinc->execute();
        $vincResult = $stmtVinc->get_result();
        $vincRow = $vincResult ? $vincResult->fetch_assoc() : null;
        $stmtVinc->close();

        if (is_array($vincRow)) {
            $responsableVinculacion = trim((string)($vincRow['nombre_completo'] ?? ''));
        }
    }
}

if ($responsableVinculacion === '') {
    $responsableVinculacion = 'RESPONSABLE DE VINCULACION';
}

$responsableVinculacionMayus = $toUpper($responsableVinculacion);
$responsableVinculacionCargoMayus = $toUpper($responsableVinculacionCargo);

$membreteUrl = '';
$membreteLabel = '';
if ($errorMessage === '' && $tableExists($link, 'membretadas')) {
    $archivoMembrete = '';
    $nombreMembrete = '';

    $reglaMembreteId = (int)($regla['membrete_id'] ?? 0);
    if ($reglaMembreteId > 0) {
        $stmtMembreteRegla = $link->prepare(
            'SELECT archivo, nombre
             FROM membretadas
             WHERE id = ?
               AND activa = 1
             LIMIT 1'
        );

        if ($stmtMembreteRegla) {
            $stmtMembreteRegla->bind_param('i', $reglaMembreteId);
            $stmtMembreteRegla->execute();
            $membreteResult = $stmtMembreteRegla->get_result();
            $membreteRow = $membreteResult ? $membreteResult->fetch_assoc() : null;
            $stmtMembreteRegla->close();

            if (is_array($membreteRow)) {
                $archivoMembrete = trim((string)($membreteRow['archivo'] ?? ''));
                $nombreMembrete = trim((string)($membreteRow['nombre'] ?? ''));
            }
        }
    }

    if ($archivoMembrete === '') {
        $resultVigente = $link->query(
            'SELECT archivo, nombre
             FROM membretadas
             WHERE activa = 1
               AND orientacion = "VERTICAL"
               AND es_vigente = 1
             ORDER BY updated_at DESC, id DESC
             LIMIT 1'
        );

        $rowVigente = $resultVigente ? $resultVigente->fetch_assoc() : null;
        if (is_array($rowVigente)) {
            $archivoMembrete = trim((string)($rowVigente['archivo'] ?? ''));
            $nombreMembrete = trim((string)($rowVigente['nombre'] ?? ''));
        }
    }

    if ($archivoMembrete !== '') {
        $safeFile = basename($archivoMembrete);
        $filePath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'membretadas' . DIRECTORY_SEPARATOR . $safeFile;
        $extension = strtolower((string)pathinfo($filePath, PATHINFO_EXTENSION));

        if (
            $safeFile !== ''
            && $safeFile !== '.'
            && $safeFile !== '..'
            && is_file($filePath)
            && in_array($extension, ['jpg', 'jpeg', 'png'], true)
        ) {
            $membreteUrl = '/dev/uploads/membretadas/' . rawurlencode($safeFile);
            $membreteLabel = $nombreMembrete;
        }
    }
}

$monthNames = [
    '01' => 'enero',
    '02' => 'febrero',
    '03' => 'marzo',
    '04' => 'abril',
    '05' => 'mayo',
    '06' => 'junio',
    '07' => 'julio',
    '08' => 'agosto',
    '09' => 'septiembre',
    '10' => 'octubre',
    '11' => 'noviembre',
    '12' => 'diciembre',
];

$formatDateLong = static function (string $value, bool $uppercase = false) use ($monthNames, $toUpper): string {
    $value = trim($value);
    if ($value === '') {
        return '';
    }

    $timestamp = strtotime($value);
    if ($timestamp === false) {
        return $uppercase ? $toUpper($value) : $value;
    }

    $day = (string)((int)date('d', $timestamp));
    $monthKey = date('m', $timestamp);
    $monthLabel = $monthNames[$monthKey] ?? $monthKey;
    $year = date('Y', $timestamp);

    $text = $day . ' de ' . $monthLabel . ' del ' . $year;
    return $uppercase ? $toUpper($text) : $text;
};

$formatDateYmd = static function (string $value): string {
    $value = trim($value);
    if ($value === '') {
        return '';
    }

    $timestamp = strtotime($value);
    if ($timestamp === false) {
        return $value;
    }

    return date('Y-m-d', $timestamp);
};

$periodoInicioRaw = '';
$periodoFinRaw = '';
if (is_array($expediente)) {
    if ($tramite === 'PRACTICAS_PROFESIONALES') {
        $periodoInicioRaw = trim((string)($expediente['practicas_periodo_inicio'] ?? ''));
        $periodoFinRaw = trim((string)($expediente['practicas_periodo_fin'] ?? ''));
    } else {
        $periodoInicioRaw = trim((string)($expediente['periodo_inicio'] ?? ''));
        $periodoFinRaw = trim((string)($expediente['periodo_fin'] ?? ''));
    }
}

if ($periodoInicioRaw === '' && is_array($regla)) {
    $periodoInicioRaw = trim((string)($regla['periodo_inicio'] ?? ''));
}
if ($periodoFinRaw === '' && is_array($regla)) {
    $periodoFinRaw = trim((string)($regla['periodo_fin'] ?? ''));
}
if ($periodoInicioRaw === '') {
    $periodoInicioRaw = trim((string)($plantelConfig['periodo_inicio'] ?? ''));
}
if ($periodoFinRaw === '') {
    $periodoFinRaw = trim((string)($plantelConfig['periodo_fin'] ?? ''));
}

$periodoInicioFormato = $formatDateLong($periodoInicioRaw, true);
$periodoFinFormato = $formatDateLong($periodoFinRaw, true);
$periodoInicioYmd = $formatDateYmd($periodoInicioRaw);
$periodoFinYmd = $formatDateYmd($periodoFinRaw);

$fechaDocumentoFormato = $formatDateLong($fechaDocumento, true);
$lugarFecha = ($plantelMunicipio !== '' ? $toUpper($plantelMunicipio) : 'CUETZALAN, PUEBLA') . ', A ' . $fechaDocumentoFormato . '.';

$isPracticas = $tramite === 'PRACTICAS_PROFESIONALES';
$monthlyReports = [
    'PP_INFORME_1' => '1ER. REPORTE MENSUAL DE PRACTICAS PROFESIONALES',
    'PP_INFORME_2' => '2DO. REPORTE MENSUAL DE PRACTICAS PROFESIONALES',
    'PP_INFORME_3' => '3ER. REPORTE MENSUAL DE PRACTICAS PROFESIONALES',
];
$isMonthlyReport = $isPracticas && isset($monthlyReports[$codigoDocumento]);

$reporteHoras = trim((string)($_REQUEST['horas_reportadas'] ?? (string)($control['horas_reportadas'] ?? '')));
$reporteActividades = [
    trim((string)($_REQUEST['actividad1'] ?? '')),
    trim((string)($_REQUEST['actividad2'] ?? '')),
    trim((string)($_REQUEST['actividad3'] ?? '')),
    trim((string)($_REQUEST['actividad4'] ?? '')),
];

$reportSubmission = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['actualizar_reporte']);
$reportComplete = true;

if ($errorMessage === '' && $isMonthlyReport) {
    $reportComplete = ctype_digit($reporteHoras) && (int)$reporteHoras > 0 && (int)$reporteHoras <= 999;

    foreach ($reporteActividades as $actividad) {
        if ($actividad === '') {
            $reportComplete = false;
            break;
        }
    }

    if ($reportSubmission && !$reportComplete) {
        $warningMessage = 'Para generar este reporte debes capturar horas reportadas y las 4 actividades.';
    }

    if ($reportSubmission && $reportComplete && is_array($expediente) && is_array($documento)) {
        $expedienteId = (int)($expediente['id'] ?? 0);
        $documentoId = (int)($documento['id'] ?? 0);
        $hoursValue = (int)$reporteHoras;

        if ($expedienteId > 0 && $documentoId > 0) {
            $stmtUpsertHoras = $link->prepare(
                'INSERT INTO vinc_control_documental (expediente_id, documento_id, estatus, horas_reportadas)
                 VALUES (?, ?, "PENDIENTE", ?)
                 ON DUPLICATE KEY UPDATE horas_reportadas = VALUES(horas_reportadas), updated_at = CURRENT_TIMESTAMP'
            );

            if ($stmtUpsertHoras) {
                $stmtUpsertHoras->bind_param('iii', $expedienteId, $documentoId, $hoursValue);
                $stmtUpsertHoras->execute();
                $stmtUpsertHoras->close();

                $control['horas_reportadas'] = (string)$hoursValue;
                $successMessage = 'Datos del reporte actualizados. Ya puedes imprimir el formato.';
            }
        }
    }
}

$printEnabled = $errorMessage === '' && (!$isMonthlyReport || $reportComplete);

$horasReferencia = trim((string)($control['horas_reportadas'] ?? ''));
if (!ctype_digit($horasReferencia) || (int)$horasReferencia <= 0) {
    if (ctype_digit($reporteHoras) && (int)$reporteHoras > 0) {
        $horasReferencia = $reporteHoras;
    } else {
        $horasReferencia = '240';
    }
}

$documentCode = (string)($documento['codigo'] ?? $codigoDocumento);

$sheetContentClasses = ['sheet-content'];
if ($isPracticas && in_array($documentCode, ['PP_SOLICITUD', 'PP_COMPROMISO', 'PP_PRESENTACION', 'PP_ACEPTACION'], true)) {
    $sheetContentClasses[] = 'sheet-content--header-safe';
}
if ($isMonthlyReport) {
    $sheetContentClasses[] = 'sheet-content--report';
}
$sheetContentClassAttr = implode(' ', $sheetContentClasses);

$pdfQueryParams = [
    'tramite' => $tramite,
    'codigo' => $documentCode,
    'formato' => 'pdf',
];
if ($isMonthlyReport && $reportComplete) {
    $pdfQueryParams['horas_reportadas'] = $reporteHoras;
    $pdfQueryParams['actividad1'] = $reporteActividades[0];
    $pdfQueryParams['actividad2'] = $reporteActividades[1];
    $pdfQueryParams['actividad3'] = $reporteActividades[2];
    $pdfQueryParams['actividad4'] = $reporteActividades[3];
}
$downloadPdfUrl = '/dev/modulos/alumno/documento_vinculacion.php?' . http_build_query($pdfQueryParams);

$requestedFormat = strtolower(trim((string)($_GET['formato'] ?? 'html')));
if ($requestedFormat === 'pdf') {
    if ($errorMessage !== '') {
        http_response_code(400);
        header('Content-Type: text/plain; charset=UTF-8');
        echo $errorMessage;
        exit;
    }

    if (!$printEnabled) {
        http_response_code(400);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Completa los datos del reporte antes de descargar el PDF.';
        exit;
    }

    $fpdfPath = __DIR__ . '/../../../aspirantes/fpdf/fpdf.php';
    if (!is_file($fpdfPath)) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'No se encontro la libreria FPDF en el servidor.';
        exit;
    }

    require_once $fpdfPath;

    if (!class_exists('DocumentoVinculacionPdf', false)) {
        class DocumentoVinculacionPdf extends FPDF
        {
            private string $membretePath;

            public function __construct(string $membretePath = '')
            {
                $this->membretePath = $membretePath;
                parent::__construct('P', 'mm', 'Letter');
                $this->SetMargins(18, 40, 18);
                $this->SetAutoPageBreak(true, 20);
            }

            public function Header(): void
            {
                if ($this->membretePath !== '' && is_file($this->membretePath)) {
                    $this->Image($this->membretePath, 7, 7, 202, 265);
                }
                $this->SetY(40);
            }
        }
    }

    $pdfText = static function (string $text): string {
        if (function_exists('iconv')) {
            $converted = iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $text);
            if ($converted !== false) {
                return $converted;
            }
        }

        return utf8_decode($text);
    };

    $writeParagraph = static function (FPDF $pdf, callable $pdfTextFn, string $text): void {
        $pdf->MultiCell(0, 6, $pdfTextFn($text), 0, 'J');
        $pdf->Ln(1);
    };

    $writeField = static function (FPDF $pdf, callable $pdfTextFn, string $label, string $value): void {
        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(52, 6, $pdfTextFn($label), 0, 0, 'L');
        $pdf->SetFont('Arial', '', 11);
        $pdf->MultiCell(0, 6, $pdfTextFn($value !== '' ? $value : 'N/D'), 0, 'L');
    };

    $writeFieldRow = static function (FPDF $pdf, callable $pdfTextFn, array $items): void {
        $items = array_values(array_filter(
            $items,
            static fn ($item): bool => is_array($item) && trim((string)($item['label'] ?? '')) !== ''
        ));

        if ($items === []) {
            return;
        }

        $startX = $pdf->GetX();
        $startY = $pdf->GetY();
        $count = count($items);
        $gap = 4.0;
        $totalUsable = 180.0 - (($count - 1) * $gap);

        // Pre-compute column widths: use col_width if provided, distribute rest equally
        $fixedTotal = 0.0;
        $freeCount = 0;
        foreach ($items as $item) {
            if (isset($item['col_width']) && is_numeric($item['col_width'])) {
                $fixedTotal += (float)$item['col_width'];
            } else {
                $freeCount++;
            }
        }
        $freeWidth = $freeCount > 0 ? ($totalUsable - $fixedTotal) / $freeCount : 0.0;

        $currentX = $startX;
        $maxHeight = 5.5;

        foreach ($items as $item) {
            $label = trim((string)($item['label'] ?? ''));
            $value = trim((string)($item['value'] ?? ''));
            $fieldWidth = isset($item['col_width']) && is_numeric($item['col_width'])
                ? (float)$item['col_width']
                : $freeWidth;
            $labelWidth = isset($item['label_width']) && is_numeric($item['label_width'])
                ? (float)$item['label_width']
                : min(28.0, max(18.0, $fieldWidth * 0.34));
            $valueWidth = max(8.0, $fieldWidth - $labelWidth);

            $pdf->SetXY($currentX, $startY);
            $pdf->SetFont('Arial', 'B', 10);
            $pdf->Cell($labelWidth, 5.5, $pdfTextFn($label), 0, 0, 'L');
            $pdf->SetFont('Arial', '', 10);
            $pdf->MultiCell($valueWidth, 5.5, $pdfTextFn($value !== '' ? $value : 'N/D'), 0, 'L');

            $maxHeight = max($maxHeight, $pdf->GetY() - $startY);
            $currentX += $fieldWidth + $gap;
        }

        $pdf->SetXY($startX, $startY + $maxHeight);
    };

    $membretePathPdf = '';
    if ($membreteUrl !== '') {
        $membreteUrlPath = parse_url($membreteUrl, PHP_URL_PATH);
        if (is_string($membreteUrlPath)) {
            $safeMembrete = basename(rawurldecode($membreteUrlPath));
            if ($safeMembrete !== '') {
                $candidateMembrete = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'membretadas' . DIRECTORY_SEPARATOR . $safeMembrete;
                if (is_file($candidateMembrete)) {
                    $membretePathPdf = $candidateMembrete;
                }
            }
        }
    }

    $pdf = new DocumentoVinculacionPdf($membretePathPdf);
    $pdf->SetTitle($pdfText((string)($documento['nombre'] ?? 'Documento de vinculacion')));
    $pdf->SetAuthor($pdfText($plantelNombre));
    $pdf->AddPage();
    $pdf->SetFont('Arial', '', 11);

    if ($isPracticas && $documentCode === 'PP_SOLICITUD') {
        $pdf->SetFont('Arial', 'B', 13);
        $pdf->Cell(0, 1, $pdfText('SOLICITUD DE PRACTICAS PROFESIONALES'), 0, 1, 'C');
        $pdf->SetFont('Arial', '', 11);
        $pdf->Cell(0, 6, $pdfText('Num. de lista: ' . ($numeroLista !== '' ? $numeroLista : 'N/D')), 0, 1, 'R');
        $pdf->Ln(1);

        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(0, 6, $pdfText('1.- DATOS PERSONALES'), 0, 1, 'L');
        $writeField($pdf, $pdfText, 'Alumno:', $nombreAlumnoMayus);
        $writeField($pdf, $pdfText, 'Domicilio:', $toUpper($domicilioAlumno));
        $writeFieldRow($pdf, $pdfText, [
            [
                'label' => 'Telefono:',
                'value' => $telefonoAlumno !== '' ? $telefonoAlumno : 'NO REGISTRADO',
                'label_width' => 18,
            ],
            [
                'label' => 'E-mail:',
                'value' => $correoAlumno !== '' ? $correoAlumno : 'NO REGISTRADO',
                'label_width' => 16,
            ],
        ]);

        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(0, 7, $pdfText('2.- ESCOLARIDAD'), 0, 1, 'L');
        $writeField($pdf, $pdfText, 'Especialidad:', $especialidadMayus);
        $writeFieldRow($pdf, $pdfText, [
            ['label' => 'Semestre:', 'value' => $semestreAlumno, 'label_width' => 16, 'col_width' => 28],
            ['label' => 'Num. control:', 'value' => $noControlAlumno, 'label_width' => 28],
            ['label' => 'Modalidad:', 'value' => $toUpper($modalidad), 'label_width' => 22],
        ]);

        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(0, 7, $pdfText('3.- DATOS DE LA EMPRESA'), 0, 1, 'L');
        $writeField($pdf, $pdfText, 'Empresa:', $toUpper($dependenciaNombre));
        $writeField($pdf, $pdfText, 'Giro:', $toUpper($dependenciaGiro));
        $writeField($pdf, $pdfText, 'Direccion:', $toUpper($dependenciaDireccion));
        $writeFieldRow($pdf, $pdfText, [
            [
                'label' => 'Telefono:',
                'value' => $dependenciaTelefono !== '' ? $dependenciaTelefono : 'NO REGISTRADO',
                'label_width' => 18,
            ],
            ['label' => 'Ciudad:', 'value' => $toUpper($dependenciaMunicipio), 'label_width' => 16],
        ]);
        $writeField($pdf, $pdfText, 'Area de practicas:', $toUpper($dependenciaArea));
        $writeFieldRow($pdf, $pdfText, [
            ['label' => 'Periodo de inicio:', 'value' => $periodoInicioFormato !== '' ? $periodoInicioFormato : 'N/D', 'label_width' => 31],
            ['label' => 'Termino:', 'value' => $periodoFinFormato !== '' ? $periodoFinFormato : 'N/D', 'label_width' => 18],
        ]);

        $lineY = max($pdf->GetY() + 70, 214.0);
        $pdf->Line(22, $lineY, 95, $lineY);
        $pdf->Line(122, $lineY, 195, $lineY);
        $pdf->SetY($lineY + 2);
        $pdf->SetX(22);
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(73, 5, $pdfText($nombreAlumnoMayus), 0, 0, 'C');
        $pdf->Cell(27, 5, '', 0, 0);
        $pdf->Cell(73, 5, $pdfText($responsableVinculacionMayus), 0, 1, 'C');
        $pdf->SetX(22);
        $pdf->SetFont('Arial', '', 9);
        $pdf->Cell(73, 4, $pdfText('Nombre y firma del alumno'), 0, 0, 'C');
        $pdf->Cell(27, 4, '', 0, 0);
        $pdf->Cell(73, 4, $pdfText($responsableVinculacionCargoMayus), 0, 1, 'C');
    } elseif ($isPracticas && $documentCode === 'PP_COMPROMISO') {
        $pdf->SetFont('Arial', 'B', 13);
        $pdf->Cell(0, 8, $pdfText('CARTA COMPROMISO DE PRACTICAS PROFESIONALES'), 0, 1, 'C');
        $pdf->Ln(2);
        $pdf->SetFont('Arial', '', 11);
        $writeParagraph(
            $pdf,
            $pdfText,
            'Con la finalidad de dar cumplimiento a lo que establece la Ley Reglamentaria del Articulo 5 Constitucional, relativo a la prestacion del Practicas Profesionales de Estudiantes, el (la) que suscribe: ' .
            $nombreAlumnoMayus . ' con domicilio en ' . $toUpper($domicilioCompromiso) . ' en la colonia ' .
            ($domicilioColoniaAlumno !== '' ? $toUpper($domicilioColoniaAlumno) : 'N/D') . ' en el Municipio de ' .
            ($domicilioMunicipioAlumno !== '' ? $toUpper($domicilioMunicipioAlumno) : 'N/D') . ' con el Codigo Postal ' .
            ($domicilioCodigoPostalAlumno !== '' ? $domicilioCodigoPostalAlumno : 'N/D') . ' y que estudia en el ' .
            ($semestreAlumno !== '' ? $semestreAlumno : 'N/D') . ' semestre de la Especialidad de ' .
            ($especialidadMayus !== '' ? $especialidadMayus : 'N/D') . ' en el ' . $toUpper($plantelNombre) . ', con clave ' .
            $toUpper($plantelClaveCct) . ', y ubicado en ' . $toUpper($plantelDireccion) . ' telefono ' .
            ($plantelTelefono !== '' ? $plantelTelefono : 'NO REGISTRADO') . '. Solicito autorizacion para prestar mis Practicas Profesionales en:'
        );
        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(0, 7, $pdfText($toUpper($dependenciaNombre !== '' ? $dependenciaNombre : 'N/D')), 0, 1, 'C');
        $pdf->SetFont('Arial', '', 11);
        $writeParagraph(
            $pdf,
            $pdfText,
            'Cuya fecha de inicio sera el ' . ($periodoInicioFormato !== '' ? $periodoInicioFormato : 'N/D') . ' y terminara el ' .
            ($periodoFinFormato !== '' ? $periodoFinFormato : 'N/D') . ' comprometiendome a sujetarme a los lineamientos de Practicas Profesionales y a cumplirlo en la forma y tiempo indicadas, asi como a observar una conducta ejemplar durante la permanencia en el lugar de trabajo, a fin de acrecentar el prestigio del Plantel y de la Unidad de Educacion Media Superior Tecnologica Industrial y de Servicios. De no hacerlo asi, me doy de enterado(a) de que no me sera extendida la Constancia de Acreditacion del Practicas Profesionales.'
        );

        $lineY = max($pdf->GetY() + 62, 220.0);
        $pdf->Line(55, $lineY, 160, $lineY);
        $pdf->SetY($lineY + 2);
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(0, 5, $pdfText($nombreAlumnoMayus), 0, 1, 'C');
        $pdf->SetFont('Arial', '', 9);
        $pdf->Cell(0, 4, $pdfText('Nombre y firma del prestador'), 0, 1, 'C');
    } elseif ($isPracticas && $documentCode === 'PP_PRESENTACION') {
        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(0, 6, $pdfText('ASUNTO: CARTA DE PRESENTACION DE PRACTICAS PROFESIONALES'), 0, 1, 'R');
        $pdf->SetFont('Arial', '', 11);
        $pdf->Cell(0, 6, $pdfText($lugarFecha), 0, 1, 'R');
        $pdf->Ln(8);

        $pdf->SetFont('Arial', 'B', 11);
        $pdf->MultiCell(0, 6, $pdfText($encargadoNombreMayus . "\n" . $encargadoCargoMayus . "\nP R E S E N T E"), 0, 'L');
        $pdf->Ln(4);

        $pdf->SetFont('Arial', '', 11);
        $writeParagraph(
            $pdf,
            $pdfText,
            'A traves de este documento me permito presentar al alumno(a) ' . $nombreAlumnoMayus . ', con numero de control ' .
            $noControlAlumno . ', de la carrera de ' . $especialidadMayus . ', quien desea realizar practicas profesionales en el area de ' .
            $toUpper($dependenciaArea) . ' en la empresa que usted representa.'
        );
        $writeParagraph(
            $pdf,
            $pdfText,
            'El alumno cubrira 4 horas diarias, 5 dias a la semana, hasta completar 240 horas, del ' .
            ($periodoInicioFormato !== '' ? $periodoInicioFormato : 'N/D') . ' al ' . ($periodoFinFormato !== '' ? $periodoFinFormato : 'N/D') . '.'
        );
        $writeParagraph($pdf, $pdfText, 'Agradezco las facilidades que se le brinden al portador(a) de la presente y le envio un cordial saludo.');

        $lineY = max($pdf->GetY() + 28, 225.0);
        $pdf->Line(55, $lineY, 160, $lineY);
        $pdf->SetY($lineY + 2);
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(0, 5, $pdfText($directorFirmaMayus), 0, 1, 'C');
        $pdf->SetFont('Arial', '', 9);
        $pdf->Cell(0, 4, $pdfText($directorCargoMayus), 0, 1, 'C');
    } elseif ($isPracticas && $documentCode === 'PP_ACEPTACION') {
        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(0, 6, $pdfText('ASUNTO: CARTA DE ACEPTACION'), 0, 1, 'R');
        $pdf->SetFont('Arial', '', 11);
        $pdf->Cell(0, 6, $pdfText($lugarFecha), 0, 1, 'R');
        $pdf->Ln(8);

        $pdf->SetFont('Arial', 'B', 11);
        $pdf->MultiCell(0, 6, $pdfText($directorFirmaMayus . "\n" . $directorCargoMayus . "\nP R E S E N T E"), 0, 'L');
        $pdf->Ln(4);

        $pdf->SetFont('Arial', '', 11);
        $writeParagraph(
            $pdf,
            $pdfText,
            'De acuerdo al convenio establecido, informo a usted que el alumno(a) ' . $nombreAlumnoMayus . ', con numero de control ' .
            $noControlAlumno . ', de la especialidad ' . $especialidadMayus . ', ha sido aceptado(a) para realizar practicas profesionales en esta dependencia en el area de ' .
            $toUpper($dependenciaArea) . ', en el periodo del ' . ($periodoInicioFormato !== '' ? $periodoInicioFormato : 'N/D') . ' al ' .
            ($periodoFinFormato !== '' ? $periodoFinFormato : 'N/D') . ', con horario de 4 horas, 5 dias a la semana.'
        );
        $writeParagraph($pdf, $pdfText, 'Sin otro particular, quedo de usted.');

        $lineY = max($pdf->GetY() + 28, 225.0);
        $pdf->Line(55, $lineY, 160, $lineY);
        $pdf->SetY($lineY + 2);
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(0, 5, $pdfText($encargadoNombreMayus), 0, 1, 'C');
        $pdf->SetFont('Arial', '', 9);
        $pdf->Cell(0, 4, $pdfText($encargadoCargoMayus), 0, 1, 'C');
    } elseif ($isPracticas && $isMonthlyReport) {
        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(0, 7, $pdfText($monthlyReports[$documentCode] ?? 'REPORTE MENSUAL DE PRACTICAS PROFESIONALES'), 0, 1, 'L');
        $pdf->Ln(2);

        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(0, 5, $pdfText($lugarFecha), 0, 1, 'R');
        $pdf->Ln(3);

        $pdf->SetFont('Arial', '', 10);
        $writeLine = static function (string $label, string $value) use ($pdf, $pdfText): void {
            $pdf->Cell(0, 5.5, $pdfText($label . ' ' . $value), 0, 1, 'L');
        };
        $writeLine('Plantel:', $toUpper($plantelSiglas));
        $writeLine('Ubicacion:', $toUpper($plantelDireccion));
        $writeLine('Nombre del prestador:', $nombreAlumnoMayus);
        $writeLine('Numero de control:', $noControlAlumno);
        $writeLine('Semestre:', $semestreAlumno);
        $writeLine('Especialidad:', $especialidadMayus);
        $writeLine('Empresa:', $toUpper($dependenciaNombre));
        $writeLine('Direccion:', $toUpper($dependenciaDireccion));
        $writeLine('Area donde realiza sus Practicas Profesionales:', $toUpper($dependenciaArea));
        $writeLine('Periodo:', ($periodoInicioFormato !== '' ? $periodoInicioFormato : 'N/D') . '  Al  ' . ($periodoFinFormato !== '' ? $periodoFinFormato : 'N/D'));
        $pdf->Ln(3);

        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(0, 7, $pdfText('INFORME DE ACTIVIDADES'), 0, 1, 'C');
        $pdf->SetFont('Arial', '', 10);
        foreach ($reporteActividades as $index => $actividad) {
            $textoActividad = trim($actividad);
            if ($textoActividad === '') {
                $textoActividad = 'Sin captura';
            }
            $pdf->MultiCell(0, 5.5, $pdfText(($index + 1) . '.- ' . $textoActividad), 0, 'L');
            $pdf->Ln(1);
        }
        $pdf->SetFont('Arial', 'I', 9);
        $pdf->Cell(0, 5, $pdfText('(En caso de requerir mayor espacio, anexar las hojas necesarias)'), 0, 1, 'L');

        $lineY = max($pdf->GetY() + 28, 225.0);
        $pdf->Line(22, $lineY, 95, $lineY);
        $pdf->Line(122, $lineY, 195, $lineY);
        $pdf->SetY($lineY + 2);
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->SetX(22);
        $pdf->Cell(73, 5, $pdfText($nombreAlumnoMayus), 0, 0, 'C');
        $pdf->Cell(27, 5, '', 0, 0);
        $pdf->Cell(73, 5, $pdfText($encargadoNombreMayus), 0, 1, 'C');
        $pdf->SetX(22);
        $pdf->SetFont('Arial', '', 9);
        $pdf->Cell(73, 4, $pdfText('Nombre y Firma del Alumno'), 0, 0, 'C');
        $pdf->Cell(27, 4, '', 0, 0);
        $pdf->Cell(73, 4, $pdfText($encargadoCargoMayus), 0, 1, 'C');
    } elseif ($isPracticas && $documentCode === 'PP_INFORME_FINAL') {
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->Cell(0, 8, $pdfText('INFORME FINAL DE ACTIVIDADES DE PRACTICAS PROFESIONALES ' . date('Y')), 0, 1, 'C');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(0, 5, $pdfText($lugarFecha), 0, 1, 'C');
        $pdf->Ln(3);

        $writeField($pdf, $pdfText, 'Nombre del estudiante:', $nombreAlumnoMayus);
        $writeField($pdf, $pdfText, 'Numero de control:', $noControlAlumno);
        $writeField($pdf, $pdfText, 'Semestre:', $semestreAlumno);
        $writeField($pdf, $pdfText, 'Especialidad:', $especialidadMayus);
        $writeField($pdf, $pdfText, 'Dependencia:', $toUpper($dependenciaNombre));
        $writeField($pdf, $pdfText, 'Direccion:', $toUpper($dependenciaDireccion));
        $writeField($pdf, $pdfText, 'Area de practicas:', $toUpper($dependenciaArea));
        $writeField($pdf, $pdfText, 'Periodo de realizacion:', 'Inicio ' . ($periodoInicioFormato !== '' ? $periodoInicioFormato : 'N/D') . '  Termino ' . ($periodoFinFormato !== '' ? $periodoFinFormato : 'N/D'));
        $writeField($pdf, $pdfText, 'Nombre del asesor de practicas:', $encargadoNombreMayus);
        $pdf->Ln(3);

        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(0, 6, $pdfText('El informe debe tener'), 0, 1, 'L');
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(0, 5, $pdfText('a) Presentacion.'), 0, 1, 'L');
        $pdf->Cell(0, 5, $pdfText('b) Objetivo de las practicas profesionales.'), 0, 1, 'L');
        $pdf->Cell(0, 5, $pdfText('c) Actividades Desarrolladas.'), 0, 1, 'L');
        $pdf->Cell(0, 5, $pdfText('d) Metas Alcanzadas.'), 0, 1, 'L');
        $pdf->Cell(0, 5, $pdfText('e) Conclusiones.'), 0, 1, 'L');

        $lineY = max($pdf->GetY() + 28, 225.0);
        $pdf->Line(22, $lineY, 95, $lineY);
        $pdf->Line(122, $lineY, 195, $lineY);
        $pdf->SetY($lineY + 2);
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->SetX(22);
        $pdf->Cell(73, 5, $pdfText($nombreAlumnoMayus), 0, 0, 'C');
        $pdf->Cell(27, 5, '', 0, 0);
        $pdf->Cell(73, 5, $pdfText($encargadoNombreMayus), 0, 1, 'C');
        $pdf->SetX(22);
        $pdf->SetFont('Arial', '', 9);
        $pdf->Cell(73, 4, $pdfText('Alumno(a)'), 0, 0, 'C');
        $pdf->Cell(27, 4, '', 0, 0);
        $pdf->Cell(73, 4, $pdfText($encargadoCargoMayus), 0, 1, 'C');
        $pdf->Ln(4);
        $pdf->SetFont('Arial', '', 9);
        $pdf->Cell(0, 4, $pdfText('c.c.p. Oficina de servicio social y practicas profesionales.'), 0, 1, 'L');
        $pdf->Cell(0, 4, $pdfText('c.c.p. Prestador de practicas profesionales.'), 0, 1, 'L');
        $pdf->Cell(73, 4, $pdfText('Firma del alumno'), 0, 0, 'C');
        $pdf->Cell(27, 4, '', 0, 0);
        $pdf->Cell(73, 4, $pdfText($responsableVinculacionCargoMayus), 0, 1, 'C');
    } elseif ($isPracticas && $documentCode === 'PP_LIBERACION') {
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->Cell(0, 8, $pdfText('CONSTANCIA DE LIBERACION DE PRACTICAS PROFESIONALES'), 0, 1, 'C');
        $pdf->Ln(4);
        $pdf->SetFont('Arial', '', 11);
        $writeParagraph(
            $pdf,
            $pdfText,
            'Por medio de la presente se hace constar que el alumno(a) ' . $nombreAlumnoMayus . ', con numero de control ' .
            $noControlAlumno . ', realizo satisfactoriamente sus practicas profesionales en ' . $toUpper($dependenciaNombre) .
            ', en el periodo comprendido del ' . ($periodoInicioFormato !== '' ? $periodoInicioFormato : 'N/D') . ' al ' .
            ($periodoFinFormato !== '' ? $periodoFinFormato : 'N/D') . ', cumpliendo con ' . $horasReferencia . ' horas reportadas.'
        );
        $writeParagraph($pdf, $pdfText, 'Se extiende la presente para los fines legales y administrativos a que haya lugar.');

        $lineY = max($pdf->GetY() + 35, 225.0);
        $pdf->Line(55, $lineY, 160, $lineY);
        $pdf->SetY($lineY + 2);
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(0, 5, $pdfText($responsableVinculacionMayus), 0, 1, 'C');
        $pdf->SetFont('Arial', '', 9);
        $pdf->Cell(0, 4, $pdfText($responsableVinculacionCargoMayus), 0, 1, 'C');
    } else {
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->Cell(0, 8, $pdfText((string)($documento['nombre'] ?? 'Documento de vinculacion')), 0, 1, 'C');
        $pdf->Ln(4);
        $pdf->SetFont('Arial', '', 11);
        $writeParagraph($pdf, $pdfText, 'Documento generado automaticamente desde el portal del alumno.');
        $writeField($pdf, $pdfText, 'Alumno:', $nombreAlumnoMayus);
        $writeField($pdf, $pdfText, 'Tramite:', $tituloTramite);
        $writeField($pdf, $pdfText, 'Fecha:', $fechaDocumentoFormato);
    }

    $safeCode = preg_replace('/[^A-Z0-9_\-]/', '', $documentCode);
    $fileCode = $safeCode !== '' ? strtolower($safeCode) : 'documento';
    $filename = 'vinculacion_' . $fileCode . '_' . date('Ymd_His') . '.pdf';

    if (ob_get_length() > 0) {
        @ob_end_clean();
    }

    $pdf->Output('D', $filename);
    exit;
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Generar documento de vinculacion</title>
    <style>
        :root {
            --ink: #111827;
            --muted: #6b7280;
            --line: #d1d5db;
            --accent: #0f172a;
            --bg: #f3f4f6;
            --card: #ffffff;
            --error-bg: #fef2f2;
            --error-border: #fca5a5;
            --error-text: #991b1b;
            --warn-bg: #fffbeb;
            --warn-border: #fcd34d;
            --warn-text: #92400e;
            --ok-bg: #ecfdf3;
            --ok-border: #86efac;
            --ok-text: #166534;
            --sheet-safe-inset: 5mm;
            --sheet-content-top: 42mm;
            --sheet-content-side: 18mm;
            --sheet-content-bottom: 24mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: var(--bg);
            color: var(--ink);
            font-family: "Times New Roman", Georgia, serif;
        }

        .page {
            max-width: 980px;
            margin: 20px auto;
            padding: 0 14px 24px;
        }

        .toolbar {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 12px;
        }

        .btn {
            border: 1px solid #cbd5e1;
            background: #fff;
            color: #0f172a;
            padding: 10px 14px;
            text-decoration: none;
            font-size: 14px;
            line-height: 1;
            border-radius: 8px;
            cursor: pointer;
        }

        .btn.primary {
            border-color: #0f172a;
            background: #0f172a;
            color: #fff;
        }

        .btn[disabled] {
            opacity: 0.55;
            cursor: not-allowed;
        }

        .card {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 12px;
            padding: 14px;
            margin-bottom: 12px;
        }

        .card h2 {
            margin: 0 0 8px;
            font-size: 18px;
            font-family: "Segoe UI", Tahoma, sans-serif;
        }

        .card p {
            margin: 0;
            color: var(--muted);
            font-family: "Segoe UI", Tahoma, sans-serif;
            font-size: 14px;
        }

        .notice {
            border: 1px solid;
            border-radius: 8px;
            padding: 10px 12px;
            margin-bottom: 10px;
            font-size: 14px;
            font-family: "Segoe UI", Tahoma, sans-serif;
        }

        .notice.error {
            background: var(--error-bg);
            border-color: var(--error-border);
            color: var(--error-text);
        }

        .notice.warn {
            background: var(--warn-bg);
            border-color: var(--warn-border);
            color: var(--warn-text);
        }

        .notice.ok {
            background: var(--ok-bg);
            border-color: var(--ok-border);
            color: var(--ok-text);
        }

        .meta-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px 14px;
            margin-top: 10px;
            font-family: "Segoe UI", Tahoma, sans-serif;
            font-size: 13px;
        }

        .meta-field {
            border-bottom: 1px dashed #d1d5db;
            padding-bottom: 5px;
        }

        .meta-label {
            color: #64748b;
            display: block;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            font-size: 11px;
        }

        .meta-value {
            color: #0f172a;
            font-weight: 600;
            display: block;
            margin-top: 2px;
        }

        .sheet {
            width: 216mm;
            min-height: 279mm;
            margin: 0 auto;
            position: relative;
            background: #fff;
            border: 1px solid #cbd5e1;
            box-shadow: 0 6px 24px rgba(0, 0, 0, 0.08);
            overflow: hidden;
        }

        .sheet-letterhead {
            position: absolute;
            inset: var(--sheet-safe-inset);
            width: calc(100% - (var(--sheet-safe-inset) * 2));
            height: calc(100% - (var(--sheet-safe-inset) * 2));
            object-fit: contain;
            opacity: 0.95;
            pointer-events: none;
        }

        .sheet-content {
            position: relative;
            z-index: 1;
            padding: var(--sheet-content-top) var(--sheet-content-side) var(--sheet-content-bottom);
            font-size: 12pt;
            line-height: 1.5;
        }

        .sheet-content--header-safe {
            padding-top: 50mm;
        }

        .sheet-content--report {
            padding-top: 48mm;
            font-size: 11.5pt;
        }

        .doc-title {
            margin: 0 0 14px;
            text-align: center;
            font-size: 15pt;
            font-weight: 700;
            text-transform: uppercase;
        }

        .doc-subtitle {
            margin: 0 0 10px;
            text-align: right;
            font-size: 11pt;
            font-weight: 700;
        }

        .align-right {
            text-align: right;
        }

        .align-center {
            text-align: center;
        }

        .recipient {
            margin-top: 24px;
            margin-bottom: 18px;
            white-space: pre-line;
        }

        .section-heading {
            margin: 16px 0 6px;
            font-weight: 700;
            text-transform: uppercase;
            text-decoration: underline;
        }

        .field-line {
            margin: 2px 0;
        }

        .field-label {
            font-weight: 700;
            display: inline-block;
            min-width: 140px;
        }

        .field-grid {
            display: grid;
            gap: 2px 18px;
            margin: 2px 0;
        }

        .field-grid--2 {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .field-grid--3 {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }

        .field-grid--tight {
            gap: 2px 8px;
        }

        .field-item {
            margin: 0;
            min-width: 0;
            overflow-wrap: anywhere;
        }

        .field-item--nowrap {
            white-space: nowrap;
        }

        .field-item .field-label {
            min-width: 0;
            margin-right: 4px;
        }

        .signature-row {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 26px;
            margin-top: 90px;
            text-align: center;
        }

        .signature-row--compact {
            margin-top: 108px;
        }

        .signature-row.single {
            grid-template-columns: minmax(0, 1fr);
            max-width: 58%;
            margin-left: auto;
            margin-right: auto;
        }

        .signature-line {
            border-top: 1px solid #1f2937;
            padding-top: 4px;
            min-height: 58px;
        }

        .signature-name {
            font-weight: 700;
            text-transform: uppercase;
            display: block;
        }

        .signature-role {
            font-size: 10pt;
            display: block;
            margin-top: 3px;
            text-transform: uppercase;
        }

        .small-note {
            margin-top: 18px;
            font-size: 10pt;
        }

        .activity-list {
            margin-top: 8px;
            margin-bottom: 0;
            padding-left: 18px;
        }

        .activity-list li {
            margin-bottom: 4px;
        }

        .input-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px 14px;
            margin-top: 8px;
        }

        .input-block {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .input-block.full {
            grid-column: 1 / -1;
        }

        .input-block label {
            font-size: 12px;
            text-transform: uppercase;
            color: #475569;
            letter-spacing: 0.03em;
            font-family: "Segoe UI", Tahoma, sans-serif;
            font-weight: 600;
        }

        .input-block input {
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 9px 10px;
            font-size: 14px;
            font-family: "Segoe UI", Tahoma, sans-serif;
        }

        .divider {
            border-top: 1px dashed #cbd5e1;
            margin-top: 14px;
            padding-top: 12px;
        }

        @media (max-width: 1024px) {
            .sheet {
                width: 100%;
                min-height: auto;
            }

            .sheet-content {
                padding: 120px 16px 24px;
            }

            .meta-grid,
            .input-grid,
            .field-grid,
            .signature-row {
                grid-template-columns: 1fr;
            }

            .signature-row.single {
                max-width: 100%;
            }
        }

        @media print {
            @page {
                size: Letter portrait;
                margin: 8mm;
            }

            body {
                background: #fff;
            }

            .no-print {
                display: none !important;
            }

            .page {
                max-width: 100%;
                margin: 0;
                padding: 0;
            }

            .sheet {
                width: 100%;
                min-height: calc(279mm - 16mm);
                margin: 0;
                border: 0;
                box-shadow: none;
                page-break-after: always;
            }

            .sheet:last-of-type {
                page-break-after: auto;
            }

            .sheet-letterhead {
                inset: 3mm;
                width: calc(100% - 6mm);
                height: calc(100% - 6mm);
            }

            .sheet-content {
                padding: 40mm 16mm 20mm;
            }

            .sheet-content--header-safe {
                padding-top: 52mm;
            }

            .sheet-content--report {
                padding-top: 50mm;
                padding-left: 14mm;
                padding-right: 14mm;
            }
        }
    </style>
</head>
<body>
<div class="page">
    <div class="toolbar no-print">
        <a class="btn" href="<?php echo $h($backUrl); ?>">Regresar</a>
        <?php if ($printEnabled): ?>
            <a class="btn" href="<?php echo $h($downloadPdfUrl); ?>">Descargar PDF</a>
            <button class="btn primary" type="button" onclick="window.print()">Imprimir documento</button>
        <?php else: ?>
            <button class="btn" type="button" disabled>Descargar PDF</button>
            <button class="btn primary" type="button" disabled>Completa datos para imprimir</button>
        <?php endif; ?>
    </div>

    <?php if ($errorMessage !== ''): ?>
        <div class="notice error no-print"><?php echo $h($errorMessage); ?></div>
    <?php endif; ?>

    <?php if ($warningMessage !== ''): ?>
        <div class="notice warn no-print"><?php echo $h($warningMessage); ?></div>
    <?php endif; ?>

    <?php if ($successMessage !== ''): ?>
        <div class="notice ok no-print"><?php echo $h($successMessage); ?></div>
    <?php endif; ?>

    <?php if ($errorMessage === ''): ?>
        <div class="card no-print">
            <h2><?php echo $h((string)($documento['nombre'] ?? 'Documento')); ?> | <?php echo $h($tituloTramite); ?></h2>
            <p>Formato migrado con estilo del ERP para Practicas Profesionales, con firmantes dinamicos y membretada institucional.</p>
            <div class="meta-grid">
                <div class="meta-field">
                    <span class="meta-label">Alumno</span>
                    <span class="meta-value"><?php echo $h($nombreAlumno); ?></span>
                </div>
                <div class="meta-field">
                    <span class="meta-label">No. control</span>
                    <span class="meta-value"><?php echo $h($noControlAlumno); ?></span>
                </div>
                <div class="meta-field">
                    <span class="meta-label">Periodo</span>
                    <span class="meta-value"><?php echo $h(trim((string)($expediente['periodo_clave'] ?? '') . ' ' . (string)($expediente['periodo_nombre'] ?? ''))); ?></span>
                </div>
                <div class="meta-field">
                    <span class="meta-label">Estatus documental</span>
                    <span class="meta-value"><?php echo $h($estatusDocumento); ?></span>
                </div>
                <div class="meta-field">
                    <span class="meta-label">Dependencia</span>
                    <span class="meta-value"><?php echo $h($dependenciaNombre); ?></span>
                </div>
                <div class="meta-field">
                    <span class="meta-label">Encargado de firma</span>
                    <span class="meta-value"><?php echo $h($encargadoNombre); ?></span>
                </div>
                <div class="meta-field">
                    <span class="meta-label">Membretada</span>
                    <span class="meta-value"><?php echo $h($membreteLabel !== '' ? $membreteLabel : 'Sin membretada vigente'); ?></span>
                </div>
                <div class="meta-field">
                    <span class="meta-label">Fecha documento</span>
                    <span class="meta-value"><?php echo $h($fechaDocumento); ?></span>
                </div>
            </div>
        </div>

        <?php if ($isMonthlyReport): ?>
            <div class="card no-print">
                <h2>Captura de reporte mensual</h2>
                <p>Para estos formatos debes capturar horas y actividades antes de imprimir.</p>
                <form method="post" action="/dev/modulos/alumno/documento_vinculacion.php?tramite=<?php echo rawurlencode($tramite); ?>&codigo=<?php echo rawurlencode($codigoDocumento); ?>">
                    <input type="hidden" name="actualizar_reporte" value="1">
                    <div class="input-grid">
                        <div class="input-block">
                            <label for="horas_reportadas">Horas reportadas</label>
                            <input id="horas_reportadas" name="horas_reportadas" type="number" min="1" max="999" step="1" value="<?php echo $h($reporteHoras); ?>" required>
                        </div>
                        <div class="input-block">
                            <label for="actividad1">Actividad 1</label>
                            <input id="actividad1" name="actividad1" type="text" maxlength="180" value="<?php echo $h($reporteActividades[0]); ?>" required>
                        </div>
                        <div class="input-block">
                            <label for="actividad2">Actividad 2</label>
                            <input id="actividad2" name="actividad2" type="text" maxlength="180" value="<?php echo $h($reporteActividades[1]); ?>" required>
                        </div>
                        <div class="input-block">
                            <label for="actividad3">Actividad 3</label>
                            <input id="actividad3" name="actividad3" type="text" maxlength="180" value="<?php echo $h($reporteActividades[2]); ?>" required>
                        </div>
                        <div class="input-block full">
                            <label for="actividad4">Actividad 4</label>
                            <input id="actividad4" name="actividad4" type="text" maxlength="180" value="<?php echo $h($reporteActividades[3]); ?>" required>
                        </div>
                    </div>
                    <div class="divider">
                        <button class="btn primary" type="submit">Actualizar documento</button>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <article class="sheet">
            <?php if ($membreteUrl !== ''): ?>
                <img class="sheet-letterhead" src="<?php echo $h($membreteUrl); ?>" alt="Membretada institucional">
            <?php endif; ?>

            <div class="<?php echo $h($sheetContentClassAttr); ?>">
                <?php if ($isPracticas): ?>
                    <?php if ($documentCode === 'PP_SOLICITUD'): ?>
                        <h1 class="doc-title">Solicitud de Practicas Profesionales</h1>
                        <p class="field-line"><span class="field-label">Num. de lista:</span> <?php echo $h($numeroLista); ?></p>

                        <p class="section-heading">1.- Datos personales</p>
                        <p class="field-line"><span class="field-label">Nombre del alumno:</span> <?php echo $h($nombreAlumnoMayus); ?></p>
                        <p class="field-line"><span class="field-label">Domicilio particular:</span> <?php echo $h($toUpper($domicilioAlumno)); ?></p>
                        <div class="field-grid field-grid--2">
                            <p class="field-item"><span class="field-label">Telefono:</span> <?php echo $h($telefonoAlumno !== '' ? $telefonoAlumno : 'NO REGISTRADO'); ?></p>
                            <p class="field-item"><span class="field-label">E-mail:</span> <?php echo $h($correoAlumno !== '' ? $correoAlumno : 'NO REGISTRADO'); ?></p>
                        </div>

                        <p class="section-heading">2.- Escolaridad</p>
                        <p class="field-line"><span class="field-label">Especialidad o carrera:</span> <?php echo $h($especialidadMayus); ?></p>
                        <div class="field-grid field-grid--tight" style="grid-template-columns: max-content max-content 1fr;">
                            <p class="field-item field-item--nowrap"><span class="field-label">Semestre:</span> <?php echo $h($semestreAlumno); ?></p>
                            <p class="field-item field-item--nowrap"><span class="field-label">Num. de control:</span> <?php echo $h($noControlAlumno); ?></p>
                            <p class="field-item field-item--nowrap"><span class="field-label">Modalidad:</span> <?php echo $h($toUpper($modalidad)); ?></p>
                        </div>
                        <p class="field-line"><span class="field-label">Tiempo diario:</span> 4 HORAS DIARIAS, 5 DIAS A LA SEMANA</p>

                        <p class="section-heading">3.- Datos de la empresa</p>
                        <p class="field-line"><span class="field-label">Empresa:</span> <?php echo $h($toUpper($dependenciaNombre)); ?></p>
                        <p class="field-line"><span class="field-label">Giro:</span> <?php echo $h($toUpper($dependenciaGiro)); ?></p>
                        <p class="field-line"><span class="field-label">Direccion:</span> <?php echo $h($toUpper($dependenciaDireccion)); ?></p>
                        <div class="field-grid field-grid--2">
                            <p class="field-item"><span class="field-label">Telefono:</span> <?php echo $h($dependenciaTelefono !== '' ? $dependenciaTelefono : 'NO REGISTRADO'); ?></p>
                            <p class="field-item"><span class="field-label">Ciudad:</span> <?php echo $h($toUpper($dependenciaMunicipio)); ?></p>
                        </div>
                        <p class="field-line"><span class="field-label">Area de practicas:</span> <?php echo $h($toUpper($dependenciaArea)); ?></p>
                        <div class="field-grid field-grid--2">
                            <p class="field-item"><span class="field-label">Periodo de inicio:</span> <?php echo $h($periodoInicioFormato); ?></p>
                            <p class="field-item"><span class="field-label">Termino:</span> <?php echo $h($periodoFinFormato); ?></p>
                        </div>

                        <div class="signature-row signature-row--compact">
                            <div class="signature-line">
                                <span class="signature-name"><?php echo $h($nombreAlumnoMayus); ?></span>
                                <span class="signature-role">Nombre y firma del alumno</span>
                            </div>
                            <div class="signature-line">
                                <span class="signature-name"><?php echo $h($responsableVinculacionMayus); ?></span>
                                <span class="signature-role"><?php echo $h($responsableVinculacionCargoMayus); ?></span>
                            </div>
                        </div>
                    <?php elseif ($documentCode === 'PP_COMPROMISO'): ?>
                        <h1 class="doc-title">Carta Compromiso de Practicas Profesionales</h1>
                        <p>
                            Con la finalidad de dar cumplimiento a lo que establece la Ley Reglamentaria del Articulo 5 Constitucional,
                            relativo a la prestacion del Practicas Profesionales de Estudiantes, el (la) que suscribe:
                            <strong><?php echo $h($nombreAlumnoMayus); ?></strong> con domicilio en
                            <strong><?php echo $h($toUpper($domicilioCompromiso)); ?></strong> en la colonia
                            <strong><?php echo $h($domicilioColoniaAlumno !== '' ? $toUpper($domicilioColoniaAlumno) : 'N/D'); ?></strong>
                            en el Municipio de
                            <strong><?php echo $h($domicilioMunicipioAlumno !== '' ? $toUpper($domicilioMunicipioAlumno) : 'N/D'); ?></strong>
                            con el Codigo Postal
                            <strong><?php echo $h($domicilioCodigoPostalAlumno !== '' ? $domicilioCodigoPostalAlumno : 'N/D'); ?></strong>
                            y que estudia en el
                            <strong><?php echo $h($semestreAlumno !== '' ? $semestreAlumno : 'N/D'); ?></strong>
                            semestre de la Especialidad de
                            <strong><?php echo $h($especialidadMayus !== '' ? $especialidadMayus : 'N/D'); ?></strong>
                            en el
                            <strong><?php echo $h($toUpper($plantelNombre)); ?></strong>, con clave
                            <strong><?php echo $h($toUpper($plantelClaveCct)); ?></strong>, y ubicado en
                            <strong><?php echo $h($toUpper($plantelDireccion)); ?></strong> telefono
                            <strong><?php echo $h($plantelTelefono !== '' ? $plantelTelefono : 'NO REGISTRADO'); ?></strong>.
                            Solicito autorizacion para prestar mis Practicas Profesionales en:
                        </p>
                        <p class="align-center"><strong><?php echo $h($toUpper($dependenciaNombre !== '' ? $dependenciaNombre : 'N/D')); ?></strong></p>
                        <p>
                            Cuya fecha de inicio sera el <strong><?php echo $h($periodoInicioFormato); ?></strong> y terminara el
                            <strong><?php echo $h($periodoFinFormato); ?></strong> comprometiendome a sujetarme a los lineamientos de Practicas Profesionales
                            y a cumplirlo en la forma y tiempo indicadas, asi como a observar una conducta ejemplar durante la permanencia en el lugar de trabajo,
                            a fin de acrecentar el prestigio del Plantel y de la Unidad de Educacion Media Superior Tecnologica Industrial y de Servicios.
                            De no hacerlo asi, me doy de enterado(a) de que no me sera extendida la Constancia de Acreditacion del Practicas Profesionales.
                        </p>
                        <div class="signature-row single signature-row--compact">
                            <div class="signature-line">
                                <span class="signature-name"><?php echo $h($nombreAlumnoMayus); ?></span>
                                <span class="signature-role">Nombre y firma del prestador</span>
                            </div>
                        </div>
                    <?php elseif ($documentCode === 'PP_PRESENTACION'): ?>
                        <p class="doc-subtitle">ASUNTO: CARTA DE PRESENTACION DE PRACTICAS PROFESIONALES</p>
                        <p class="align-right"><strong><?php echo $h($lugarFecha); ?></strong></p>

                        <p class="recipient"><strong><?php echo $h($encargadoNombreMayus); ?></strong><br><?php echo $h($encargadoCargoMayus); ?><br><strong>P R E S E N T E</strong></p>

                        <p>
                            A traves de este conducto me permito presentar al alumno(a)
                            <strong><?php echo $h($nombreAlumnoMayus); ?></strong>, con numero de control
                            <strong><?php echo $h($noControlAlumno); ?></strong>, de la especialidad de
                            <strong><?php echo $h($especialidadMayus); ?></strong>, quien desea realizar sus practicas profesionales
                            en el area de <strong><?php echo $h($toUpper($dependenciaArea)); ?></strong> en la empresa que usted representa.
                        </p>
                        <p>
                            El (la) alumno(a) cubrira <strong>4 horas, 5 dias a la semana</strong>, hasta cubrir un total de
                            <strong><?php echo $h($horasReferencia); ?> horas</strong>, del
                            <strong><?php echo $h($periodoInicioFormato); ?></strong> al
                            <strong><?php echo $h($periodoFinFormato); ?></strong>.
                        </p>
                        <p>
                            Agradezco las facilidades que se le brinden para el desempeno de sus actividades y le manifiesto mi consideracion distinguida.
                        </p>

                        <div class="signature-row single">
                            <div class="signature-line">
                                <span class="signature-name"><?php echo $h($directorFirmaMayus); ?></span>
                                <span class="signature-role"><?php echo $h($directorCargoMayus); ?></span>
                            </div>
                        </div>

                        <p class="small-note">C.C.P. Oficina de Practicas Profesionales.</p>
                    <?php elseif ($documentCode === 'PP_ACEPTACION'): ?>
                        <p class="doc-subtitle">ASUNTO: CARTA DE ACEPTACION</p>
                        <p class="align-right"><strong><?php echo $h($lugarFecha); ?></strong></p>

                        <p class="recipient"><strong><?php echo $h($directorFirmaMayus); ?></strong><br><?php echo $h($directorCargoMayus); ?><br><strong>P R E S E N T E</strong></p>

                        <p>
                            De acuerdo al convenio establecido, informo a usted que el (la) alumno(a)
                            <strong><?php echo $h($nombreAlumnoMayus); ?></strong>, con numero de control
                            <strong><?php echo $h($noControlAlumno); ?></strong>, de la especialidad
                            <strong><?php echo $h($especialidadMayus); ?></strong>, ha sido aceptado(a) para realizar
                            practicas profesionales en esta dependencia, en el area de
                            <strong><?php echo $h($toUpper($dependenciaArea)); ?></strong>, en el periodo comprendido del
                            <strong><?php echo $h($periodoInicioFormato); ?></strong> al
                            <strong><?php echo $h($periodoFinFormato); ?></strong>, con horario de
                            <strong>4 horas, 5 dias a la semana</strong>.
                        </p>
                        <p>Sin otro particular, quedo de usted.</p>

                        <div class="signature-row single">
                            <div class="signature-line">
                                <span class="signature-name"><?php echo $h($encargadoNombreMayus); ?></span>
                                <span class="signature-role"><?php echo $h($encargadoCargoMayus); ?></span>
                            </div>
                        </div>

                        <p class="small-note">Original Plantel. C.C.P. Interesado.</p>
                    <?php elseif (isset($monthlyReports[$documentCode])): ?>
                        <h1 class="doc-title"><?php echo $h($monthlyReports[$documentCode]); ?></h1>
                        <p class="align-right"><strong><?php echo $h($lugarFecha); ?></strong></p>

                        <p class="field-line"><span class="field-label">Plantel:</span> <?php echo $h($toUpper($plantelSiglas)); ?></p>
                        <p class="field-line"><span class="field-label">Ubicacion:</span> <?php echo $h($toUpper($plantelDireccion)); ?></p>
                        <p class="field-line"><span class="field-label">Nombre del prestador:</span> <?php echo $h($nombreAlumnoMayus); ?></p>
                        <p class="field-line"><span class="field-label">Numero de control:</span> <?php echo $h($noControlAlumno); ?></p>
                        <p class="field-line"><span class="field-label">Semestre:</span> <?php echo $h($semestreAlumno); ?></p>
                        <p class="field-line"><span class="field-label">Especialidad:</span> <?php echo $h($especialidadMayus); ?></p>
                        <p class="field-line"><span class="field-label">Empresa:</span> <?php echo $h($toUpper($dependenciaNombre)); ?></p>
                        <p class="field-line"><span class="field-label">Direccion:</span> <?php echo $h($toUpper($dependenciaDireccion)); ?></p>
                        <p class="field-line"><span class="field-label">Area de practicas:</span> <?php echo $h($toUpper($dependenciaArea)); ?></p>
                        <p class="field-line"><span class="field-label">Periodo:</span> <?php echo $h($periodoInicioFormato); ?> AL <?php echo $h($periodoFinFormato); ?></p>
                        <p class="field-line"><span class="field-label">Horas reportadas:</span> <?php echo $h($reporteHoras !== '' ? $reporteHoras : '0'); ?></p>

                        <p class="section-heading">Informe de actividades</p>
                        <ol class="activity-list">
                            <li><?php echo $h($reporteActividades[0] !== '' ? $reporteActividades[0] : 'SIN CAPTURA'); ?></li>
                            <li><?php echo $h($reporteActividades[1] !== '' ? $reporteActividades[1] : 'SIN CAPTURA'); ?></li>
                            <li><?php echo $h($reporteActividades[2] !== '' ? $reporteActividades[2] : 'SIN CAPTURA'); ?></li>
                            <li><?php echo $h($reporteActividades[3] !== '' ? $reporteActividades[3] : 'SIN CAPTURA'); ?></li>
                        </ol>
                        <p class="small-note">(En caso de requerir mayor espacio, anexar las hojas necesarias).</p>

                        <div class="signature-row">
                            <div class="signature-line">
                                <span class="signature-name"><?php echo $h($nombreAlumnoMayus); ?></span>
                                <span class="signature-role">Nombre y firma del alumno</span>
                            </div>
                            <div class="signature-line">
                                <span class="signature-name"><?php echo $h($encargadoNombreMayus); ?></span>
                                <span class="signature-role"><?php echo $h($encargadoCargoMayus); ?></span>
                            </div>
                        </div>

                        <p class="small-note">Original para el plantel. C.C.P. para el interesado.</p>
                    <?php elseif ($documentCode === 'PP_INFORME_FINAL'): ?>
                        <h1 class="doc-title">Informe Final de Actividades de Practicas Profesionales <?php echo $h(date('Y')); ?></h1>
                        <p class="align-right"><strong><?php echo $h($lugarFecha); ?></strong></p>

                        <p class="field-line"><span class="field-label">Nombre del estudiante:</span> <?php echo $h($nombreAlumnoMayus); ?></p>
                        <p class="field-line"><span class="field-label">Numero de control:</span> <?php echo $h($noControlAlumno); ?></p>
                        <p class="field-line"><span class="field-label">Semestre:</span> <?php echo $h($semestreAlumno); ?></p>
                        <p class="field-line"><span class="field-label">Especialidad:</span> <?php echo $h($especialidadMayus); ?></p>
                        <p class="field-line"><span class="field-label">Dependencia:</span> <?php echo $h($toUpper($dependenciaNombre)); ?></p>
                        <p class="field-line"><span class="field-label">Direccion:</span> <?php echo $h($toUpper($dependenciaDireccion)); ?></p>
                        <p class="field-line"><span class="field-label">Area de practicas:</span> <?php echo $h($toUpper($dependenciaArea)); ?></p>
                        <p class="field-line"><span class="field-label">Periodo de realizacion:</span> Inicio <?php echo $h($periodoInicioFormato); ?> | Termino <?php echo $h($periodoFinFormato); ?></p>
                        <p class="field-line"><span class="field-label">Nombre del asesor:</span> <?php echo $h($encargadoNombreMayus); ?></p>

                        <p class="section-heading">El informe debe contener</p>
                        <ol class="activity-list">
                            <li>Presentacion.</li>
                            <li>Objetivo de las practicas profesionales.</li>
                            <li>Actividades desarrolladas.</li>
                            <li>Metas alcanzadas.</li>
                            <li>Conclusiones.</li>
                        </ol>

                        <div class="signature-row">
                            <div class="signature-line">
                                <span class="signature-name"><?php echo $h($nombreAlumnoMayus); ?></span>
                                <span class="signature-role">Alumno(a)</span>
                            </div>
                            <div class="signature-line">
                                <span class="signature-name"><?php echo $h($encargadoNombreMayus); ?></span>
                                <span class="signature-role"><?php echo $h($encargadoCargoMayus); ?></span>
                            </div>
                        </div>

                        <p class="small-note">C.C.P. Oficina de servicio social y practicas profesionales. C.C.P. Prestador de practicas profesionales.</p>
                    <?php elseif ($documentCode === 'PP_LIBERACION'): ?>
                        <p class="doc-subtitle">ASUNTO: CARTA DE LIBERACION DE PRACTICAS PROFESIONALES</p>
                        <p class="align-right"><strong><?php echo $h($lugarFecha); ?></strong></p>

                        <p class="recipient"><strong><?php echo $h($directorFirmaMayus); ?></strong><br><?php echo $h($directorCargoMayus); ?><br><strong>P R E S E N T E</strong></p>

                        <p>
                            Por este conducto informo a usted que el (la) alumno(a)
                            <strong><?php echo $h($nombreAlumnoMayus); ?></strong>, con numero de control
                            <strong><?php echo $h($noControlAlumno); ?></strong>, de la especialidad
                            <strong><?php echo $h($especialidadMayus); ?></strong>, realizo sus practicas profesionales en
                            <strong><?php echo $h($toUpper($dependenciaNombre)); ?></strong>, en el area
                            <strong><?php echo $h($toUpper($dependenciaArea)); ?></strong>, durante el periodo comprendido del
                            <strong><?php echo $h($periodoInicioFormato); ?></strong> al
                            <strong><?php echo $h($periodoFinFormato); ?></strong>, con una duracion de
                            <strong><?php echo $h($horasReferencia); ?> horas</strong>.
                        </p>
                        <p>Sin mas por el momento, aprovecho la ocasion para enviarle un cordial saludo.</p>

                        <div class="signature-row single">
                            <div class="signature-line">
                                <span class="signature-name"><?php echo $h($encargadoNombreMayus); ?></span>
                                <span class="signature-role"><?php echo $h($encargadoCargoMayus); ?></span>
                            </div>
                        </div>

                        <p class="small-note">C.C.P. Oficina de Servicio Social y practicas profesionales. C.C.P. Prestador del tramite.</p>
                    <?php else: ?>
                        <h1 class="doc-title">Formato no definido para Practicas</h1>
                        <p>No existe una plantilla activa para el codigo solicitado: <strong><?php echo $h($documentCode); ?></strong>.</p>
                    <?php endif; ?>
                <?php else: ?>
                    <h1 class="doc-title"><?php echo $h((string)($documento['nombre'] ?? 'Documento de vinculacion')); ?></h1>
                    <p class="align-right"><strong><?php echo $h($lugarFecha); ?></strong></p>
                    <p>
                        Por medio del presente se hace constar que el alumno
                        <strong><?php echo $h($nombreAlumnoMayus); ?></strong>, con numero de control
                        <strong><?php echo $h($noControlAlumno); ?></strong>, participa en el tramite de
                        <strong><?php echo $h($toUpper($tituloTramite)); ?></strong> en la dependencia
                        <strong><?php echo $h($toUpper($dependenciaNombre)); ?></strong> bajo la supervision de
                        <strong><?php echo $h($encargadoNombreMayus); ?></strong>.
                    </p>
                    <p>
                        Este formato corresponde al documento <strong><?php echo $h((string)($documento['nombre'] ?? '')); ?></strong>
                        y se emite para efectos de seguimiento institucional.
                    </p>
                <?php endif; ?>
            </div>
        </article>
    <?php endif; ?>
</div>
</body>
</html>
