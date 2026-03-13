<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/AppLayout.php';
require_once __DIR__ . '/../../app/Core/Periodo.php';
require_once __DIR__ . '/../../app/Core/SisemssImport.php';

auth_require_login('/dev');
auth_require_module_access('administracion', '/dev');

$currentUser = auth_current_user() ?? [
    'name' => 'Usuario',
    'role' => 'ROL',
    'is_superrole' => false,
];

$menu = auth_menu_for_user('/dev', $currentUser);
$homeUrl = auth_home_path_for_user($currentUser);
$redirectPath = '/dev/modulos/administracion/sisemss.php';
$uploadsDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads';
$uploadsDirReal = realpath($uploadsDir) ?: $uploadsDir;

$okMessage = isset($_GET['ok']) ? trim((string)$_GET['ok']) : null;
$errMessage = isset($_GET['err']) ? trim((string)$_GET['err']) : null;

auth_start_session();
$importWarnings = $_SESSION['dev_sisemss_import_warnings'] ?? [];
if (!is_array($importWarnings)) {
    $importWarnings = [];
}
unset($_SESSION['dev_sisemss_import_warnings']);

$requiredStructures = [
    'sisemss_calificaciones',
    'sisemss_grupos_equivalencia',
    'vw_sisemss_calificaciones_resueltas',
    'grupos',
    'carreras',
    'periodos_escolares',
    'materias',
    'cargas_docentes',
    'docentes',
    'personas',
];

$missingStructures = [];
foreach ($requiredStructures as $name) {
    $escapedName = $link->real_escape_string($name);
    $result = $link->query("SHOW TABLES LIKE '{$escapedName}'");
    if (!$result || (int)$result->num_rows === 0) {
        $missingStructures[] = $name;
    }
}

$operationsEnabled = ($missingStructures === []);
if (!$operationsEnabled && $errMessage === null) {
    $errMessage = 'Faltan estructuras para SISEMSS en la base actual: ' . implode(', ', $missingStructures) . '. Ejecuta dev/database/005_sisemss_staging.sql';
}

$syncRequiredTables = ['alumnos', 'inscripciones'];
$syncMissingTables = [];
foreach ($syncRequiredTables as $name) {
    $escapedName = $link->real_escape_string($name);
    $result = $link->query("SHOW TABLES LIKE '{$escapedName}'");
    if (!$result || (int)$result->num_rows === 0) {
        $syncMissingTables[] = $name;
    }
}
$syncEnabled = ($syncMissingTables === []);

$initGlobalLockCount = 0;
$initGlobalLock = false;
if ($syncEnabled) {
    $initLockResult = $link->query(
        'SELECT COUNT(*) AS total
         FROM inscripciones
         WHERE comentario LIKE "Inicializado desde SISEMSS%"'
    );
    if ($initLockResult) {
        $initLockRow = $initLockResult->fetch_assoc();
        if (is_array($initLockRow)) {
            $initGlobalLockCount = (int)($initLockRow['total'] ?? 0);
            $initGlobalLock = ($initGlobalLockCount > 0);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $operationsEnabled) {
    $action = trim((string)($_POST['action'] ?? ''));

    if ($action === 'importar_sisemss_local') {
        $forcePeriodo = trim((string)($_POST['periodo_forzado_local'] ?? ''));
        $truncateBeforeImport = isset($_POST['limpiar_staging_local']) && (string)$_POST['limpiar_staging_local'] === '1';
        $localFileName = trim((string)($_POST['archivo_local'] ?? ''));

        if ($localFileName === '') {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Selecciona un archivo en dev/uploads para importar'));
            exit;
        }

        $safeFileName = basename($localFileName);
        $targetPath = realpath($uploadsDirReal . DIRECTORY_SEPARATOR . $safeFileName);
        $uploadsRoot = realpath($uploadsDirReal);

        if ($targetPath === false || $uploadsRoot === false || !str_starts_with($targetPath, $uploadsRoot . DIRECTORY_SEPARATOR)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Archivo local invalido para importacion'));
            exit;
        }

        try {
            $result = sisemss_import_calificaciones_from_upload(
                $link,
                [
                    'tmp_name' => $targetPath,
                    'name' => $safeFileName,
                    'error' => UPLOAD_ERR_OK,
                ],
                (int)($currentUser['id'] ?? 0),
                $truncateBeforeImport,
                $forcePeriodo === '' ? null : $forcePeriodo,
                true
            );
        } catch (Throwable $e) {
            error_log('[SISEMSS] Importacion local fallo: ' . $e->getMessage());
            header('Location: ' . $redirectPath . '?err=' . urlencode('La importacion local fallo por un error inesperado. Revisa el log del servidor.'));
            exit;
        }

        if (!empty($result['warnings']) && is_array($result['warnings'])) {
            $_SESSION['dev_sisemss_import_warnings'] = $result['warnings'];
        }

        if (!($result['ok'] ?? false)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode((string)($result['message'] ?? 'No se pudo importar el archivo local')));
            exit;
        }

        header('Location: ' . $redirectPath . '?ok=' . urlencode((string)$result['message']));
        exit;
    }

    if ($action === 'importar_sisemss') {
        $forcePeriodo = trim((string)($_POST['periodo_forzado'] ?? ''));
        $truncateBeforeImport = isset($_POST['limpiar_staging']) && (string)$_POST['limpiar_staging'] === '1';

        try {
            $result = sisemss_import_calificaciones_from_upload(
                $link,
                $_FILES['archivo_sisemss'] ?? [],
                (int)($currentUser['id'] ?? 0),
                $truncateBeforeImport,
                $forcePeriodo === '' ? null : $forcePeriodo
            );
        } catch (Throwable $e) {
            error_log('[SISEMSS] Importacion desde upload fallo: ' . $e->getMessage());
            header('Location: ' . $redirectPath . '?err=' . urlencode('La importacion fallo por un error inesperado. Revisa el log del servidor.'));
            exit;
        }

        if (!empty($result['warnings']) && is_array($result['warnings'])) {
            $_SESSION['dev_sisemss_import_warnings'] = $result['warnings'];
        }

        if (!($result['ok'] ?? false)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode((string)($result['message'] ?? 'No se pudo importar el archivo')));
            exit;
        }

        header('Location: ' . $redirectPath . '?ok=' . urlencode((string)$result['message']));
        exit;
    }

    if ($action === 'inicializar_alumnos_inscripciones') {
        if (!$syncEnabled) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se puede inicializar alumnos: faltan tablas requeridas (' . implode(', ', $syncMissingTables) . ')'));
            exit;
        }

        $periodoInicializacion = trim((string)($_POST['periodo_inicializacion'] ?? ''));
        $actualizarPersonasExistentes = isset($_POST['actualizar_personas_existentes'])
            && (string)$_POST['actualizar_personas_existentes'] === '1';
        $permitirReinicializacion = isset($_POST['permitir_reinicializacion'])
            && (string)$_POST['permitir_reinicializacion'] === '1';

        if ($initGlobalLock && !$permitirReinicializacion) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('La inicializacion masiva ya fue ejecutada previamente. Se detectaron ' . $initGlobalLockCount . ' inscripciones marcadas desde SISEMSS. Activa la opcion de permitir reinicializacion si deseas ejecutar nuevamente.'));
            exit;
        }

        $fuenteSql =
            'SELECT
                TRIM(v.no_control) AS no_control,
                v.grupo_id_local,
                MAX(NULLIF(TRIM(sc.curp), "")) AS curp,
                MAX(NULLIF(TRIM(sc.nombre), "")) AS nombre,
                MAX(NULLIF(TRIM(sc.apellido_paterno), "")) AS apellido_paterno,
                MAX(NULLIF(TRIM(sc.apellido_materno), "")) AS apellido_materno,
                MIN(pe.fecha_inicio) AS fecha_inicio_periodo
             FROM vw_sisemss_calificaciones_resueltas v
             INNER JOIN sisemss_calificaciones sc ON sc.id = v.sisemss_id
             INNER JOIN grupos g ON g.id = v.grupo_id_local
             INNER JOIN periodos_escolares pe ON pe.id = g.periodo_id
             WHERE v.tiene_equivalencia_grupo = 1
               AND v.grupo_id_local IS NOT NULL
               AND TRIM(COALESCE(v.no_control, "")) <> ""';

        if ($periodoInicializacion !== '') {
            $fuenteSql .= ' AND v.periodo = ?';
        }

        $fuenteSql .= ' GROUP BY TRIM(v.no_control), v.grupo_id_local ORDER BY no_control ASC';

        $stmtFuente = $link->prepare($fuenteSql);
        if (!$stmtFuente) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar lectura de alumnos desde staging'));
            exit;
        }

        if ($periodoInicializacion !== '') {
            $stmtFuente->bind_param('s', $periodoInicializacion);
        }

        if (!$stmtFuente->execute()) {
            $stmtFuente->close();
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo leer el staging para inicializar alumnos'));
            exit;
        }

        $fuenteResult = $stmtFuente->get_result();
        $fuenteRows = [];
        if ($fuenteResult) {
            while ($row = $fuenteResult->fetch_assoc()) {
                if (is_array($row)) {
                    $fuenteRows[] = $row;
                }
            }
        }
        $stmtFuente->close();

        if ($fuenteRows === []) {
            $scopeLabel = ($periodoInicializacion !== '')
                ? (' para el periodo ' . $periodoInicializacion)
                : '';
            header('Location: ' . $redirectPath . '?err=' . urlencode('No hay alumnos con no_control y grupo equivalente activo' . $scopeLabel));
            exit;
        }

        $alumnosCreados = 0;
        $alumnosExistentes = 0;
        $personasActualizadas = 0;
        $inscripcionesCreadas = 0;
        $inscripcionesActualizadas = 0;
        $inscripcionesSinCambio = 0;

        $stmtBuscarAlumno = null;
        $stmtCrearPersona = null;
        $stmtActualizarPersona = null;
        $stmtCrearAlumno = null;
        $stmtGuardarInscripcion = null;

        try {
            $link->begin_transaction();

            $stmtBuscarAlumno = $link->prepare(
                'SELECT
                    a.id AS alumno_id,
                    a.persona_id,
                    p.curp,
                    p.nombre,
                    p.apellido_paterno,
                    p.apellido_materno
                 FROM alumnos a
                 INNER JOIN personas p ON p.id = a.persona_id
                 WHERE a.no_control = ?
                 LIMIT 1'
            );
            if (!$stmtBuscarAlumno) {
                throw new RuntimeException('No se pudo preparar busqueda de alumno por no_control');
            }

            $stmtCrearPersona = $link->prepare(
                'INSERT INTO personas (curp, nombre, apellido_paterno, apellido_materno, nombre_completo_capturado)
                 VALUES (?, ?, ?, ?, ?)'
            );
            if (!$stmtCrearPersona) {
                throw new RuntimeException('No se pudo preparar alta de persona para alumno');
            }

            $stmtActualizarPersona = $link->prepare(
                'UPDATE personas
                 SET curp = ?, nombre = ?, apellido_paterno = ?, apellido_materno = ?, nombre_completo_capturado = ?
                 WHERE id = ?'
            );
            if (!$stmtActualizarPersona) {
                throw new RuntimeException('No se pudo preparar actualizacion de datos de persona');
            }

            $stmtCrearAlumno = $link->prepare(
                'INSERT INTO alumnos (persona_id, no_control, fecha_ingreso, estatus_actual, activo)
                 VALUES (?, ?, ?, "ACTIVO", 1)'
            );
            if (!$stmtCrearAlumno) {
                throw new RuntimeException('No se pudo preparar alta de alumno');
            }

            $stmtGuardarInscripcion = $link->prepare(
                'INSERT INTO inscripciones (alumno_id, grupo_id, fecha_inscripcion, estatus, comentario)
                 VALUES (?, ?, ?, "INSCRITO", ?)
                 ON DUPLICATE KEY UPDATE
                    estatus = VALUES(estatus),
                    comentario = VALUES(comentario),
                    updated_at = CURRENT_TIMESTAMP'
            );
            if (!$stmtGuardarInscripcion) {
                throw new RuntimeException('No se pudo preparar guardado de inscripcion');
            }

            foreach ($fuenteRows as $fuente) {
                $noControl = trim((string)($fuente['no_control'] ?? ''));
                $grupoIdLocal = (int)($fuente['grupo_id_local'] ?? 0);
                if ($noControl === '' || $grupoIdLocal <= 0) {
                    continue;
                }

                $curp = strtoupper(trim((string)($fuente['curp'] ?? '')));
                $nombre = trim((string)($fuente['nombre'] ?? ''));
                $apellidoPaterno = trim((string)($fuente['apellido_paterno'] ?? ''));
                $apellidoMaterno = trim((string)($fuente['apellido_materno'] ?? ''));
                if ($nombre === '') {
                    $nombre = 'ALUMNO';
                }

                $fechaIngreso = trim((string)($fuente['fecha_inicio_periodo'] ?? ''));
                if ($fechaIngreso === '') {
                    $fechaIngreso = date('Y-m-d');
                }

                $stmtBuscarAlumno->bind_param('s', $noControl);
                if (!$stmtBuscarAlumno->execute()) {
                    throw new RuntimeException('No se pudo consultar alumno existente por no_control ' . $noControl);
                }
                $alumnoResult = $stmtBuscarAlumno->get_result();
                $alumnoRow = $alumnoResult ? $alumnoResult->fetch_assoc() : null;

                $alumnoId = 0;
                if (is_array($alumnoRow)) {
                    $alumnoId = (int)($alumnoRow['alumno_id'] ?? 0);
                    $personaId = (int)($alumnoRow['persona_id'] ?? 0);
                    $alumnosExistentes++;

                    if ($actualizarPersonasExistentes && $personaId > 0) {
                        $curpActual = strtoupper(trim((string)($alumnoRow['curp'] ?? '')));
                        $nombreActual = trim((string)($alumnoRow['nombre'] ?? ''));
                        $apPatActual = trim((string)($alumnoRow['apellido_paterno'] ?? ''));
                        $apMatActual = trim((string)($alumnoRow['apellido_materno'] ?? ''));

                        $nuevoCurp = ($curpActual !== '') ? $curpActual : (($curp !== '') ? $curp : null);
                        $nuevoNombre = ($nombre !== '') ? $nombre : (($nombreActual !== '') ? $nombreActual : 'ALUMNO');
                        $nuevoApPat = ($apellidoPaterno !== '') ? $apellidoPaterno : (($apPatActual !== '') ? $apPatActual : null);
                        $nuevoApMat = ($apellidoMaterno !== '') ? $apellidoMaterno : (($apMatActual !== '') ? $apMatActual : null);

                        $nombreCompleto = trim(implode(' ', array_filter([
                            $nuevoNombre,
                            $nuevoApPat,
                            $nuevoApMat,
                        ])));
                        if ($nombreCompleto === '') {
                            $nombreCompleto = $nuevoNombre;
                        }

                        $curpActualComparable = ($curpActual === '') ? null : $curpActual;
                        $nuevoCurpComparable = ($nuevoCurp === null) ? null : (string)$nuevoCurp;

                        $debeActualizarPersona =
                            $nuevoCurpComparable !== $curpActualComparable
                            || $nuevoNombre !== $nombreActual
                            || (($nuevoApPat ?? '') !== $apPatActual)
                            || (($nuevoApMat ?? '') !== $apMatActual);

                        if ($debeActualizarPersona) {
                            $stmtActualizarPersona->bind_param(
                                'sssssi',
                                $nuevoCurp,
                                $nuevoNombre,
                                $nuevoApPat,
                                $nuevoApMat,
                                $nombreCompleto,
                                $personaId
                            );

                            if (!$stmtActualizarPersona->execute()) {
                                if ((int)$stmtActualizarPersona->errno === 1062 && $nuevoCurp !== null) {
                                    $nuevoCurp = null;
                                    $stmtActualizarPersona->bind_param(
                                        'sssssi',
                                        $nuevoCurp,
                                        $nuevoNombre,
                                        $nuevoApPat,
                                        $nuevoApMat,
                                        $nombreCompleto,
                                        $personaId
                                    );
                                    if (!$stmtActualizarPersona->execute()) {
                                        throw new RuntimeException('No se pudo actualizar persona de alumno existente para no_control ' . $noControl);
                                    }
                                } else {
                                    throw new RuntimeException('No se pudo actualizar persona de alumno existente para no_control ' . $noControl);
                                }
                            }

                            $personasActualizadas++;
                        }
                    }
                } else {
                    $curpPersona = ($curp !== '') ? $curp : null;
                    $apellidoPaternoPersona = ($apellidoPaterno !== '') ? $apellidoPaterno : null;
                    $apellidoMaternoPersona = ($apellidoMaterno !== '') ? $apellidoMaterno : null;
                    $nombreCompletoPersona = trim(implode(' ', array_filter([
                        $nombre,
                        $apellidoPaternoPersona,
                        $apellidoMaternoPersona,
                    ])));
                    if ($nombreCompletoPersona === '') {
                        $nombreCompletoPersona = $nombre;
                    }

                    $stmtCrearPersona->bind_param(
                        'sssss',
                        $curpPersona,
                        $nombre,
                        $apellidoPaternoPersona,
                        $apellidoMaternoPersona,
                        $nombreCompletoPersona
                    );

                    if (!$stmtCrearPersona->execute()) {
                        if ((int)$stmtCrearPersona->errno === 1062 && $curpPersona !== null) {
                            $curpPersona = null;
                            $stmtCrearPersona->bind_param(
                                'sssss',
                                $curpPersona,
                                $nombre,
                                $apellidoPaternoPersona,
                                $apellidoMaternoPersona,
                                $nombreCompletoPersona
                            );
                            if (!$stmtCrearPersona->execute()) {
                                throw new RuntimeException('No se pudo crear persona para no_control ' . $noControl);
                            }
                        } else {
                            throw new RuntimeException('No se pudo crear persona para no_control ' . $noControl);
                        }
                    }

                    $personaIdCreada = (int)$link->insert_id;
                    if ($personaIdCreada <= 0) {
                        throw new RuntimeException('No se obtuvo persona_id para no_control ' . $noControl);
                    }

                    $stmtCrearAlumno->bind_param('iss', $personaIdCreada, $noControl, $fechaIngreso);
                    if (!$stmtCrearAlumno->execute()) {
                        if ((int)$stmtCrearAlumno->errno === 1062) {
                            $stmtBuscarAlumno->bind_param('s', $noControl);
                            if (!$stmtBuscarAlumno->execute()) {
                                throw new RuntimeException('No se pudo recuperar alumno duplicado para no_control ' . $noControl);
                            }
                            $duplicadoResult = $stmtBuscarAlumno->get_result();
                            $duplicadoRow = $duplicadoResult ? $duplicadoResult->fetch_assoc() : null;
                            if (!is_array($duplicadoRow)) {
                                throw new RuntimeException('No se pudo recuperar alumno ya existente para no_control ' . $noControl);
                            }
                            $alumnoId = (int)($duplicadoRow['alumno_id'] ?? 0);
                            $alumnosExistentes++;
                        } else {
                            throw new RuntimeException('No se pudo crear alumno para no_control ' . $noControl);
                        }
                    } else {
                        $alumnoId = (int)$link->insert_id;
                        $alumnosCreados++;
                    }
                }

                if ($alumnoId <= 0) {
                    throw new RuntimeException('No se pudo resolver alumno_id para no_control ' . $noControl);
                }

                $comentario = ($periodoInicializacion !== '')
                    ? ('Inicializado desde SISEMSS (' . $periodoInicializacion . ')')
                    : 'Inicializado desde SISEMSS';

                $stmtGuardarInscripcion->bind_param('iiss', $alumnoId, $grupoIdLocal, $fechaIngreso, $comentario);
                if (!$stmtGuardarInscripcion->execute()) {
                    throw new RuntimeException('No se pudo guardar inscripcion para no_control ' . $noControl);
                }

                $inscripcionAfectada = (int)$stmtGuardarInscripcion->affected_rows;
                if ($inscripcionAfectada === 1) {
                    $inscripcionesCreadas++;
                } elseif ($inscripcionAfectada === 2) {
                    $inscripcionesActualizadas++;
                } else {
                    $inscripcionesSinCambio++;
                }
            }

            $link->commit();
        } catch (Throwable $e) {
            try {
                $link->rollback();
            } catch (Throwable $ignored) {
            }

            if ($stmtBuscarAlumno instanceof mysqli_stmt) {
                $stmtBuscarAlumno->close();
            }
            if ($stmtCrearPersona instanceof mysqli_stmt) {
                $stmtCrearPersona->close();
            }
            if ($stmtActualizarPersona instanceof mysqli_stmt) {
                $stmtActualizarPersona->close();
            }
            if ($stmtCrearAlumno instanceof mysqli_stmt) {
                $stmtCrearAlumno->close();
            }
            if ($stmtGuardarInscripcion instanceof mysqli_stmt) {
                $stmtGuardarInscripcion->close();
            }

            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo inicializar alumnos/inscripciones: ' . $e->getMessage()));
            exit;
        }

        if ($stmtBuscarAlumno instanceof mysqli_stmt) {
            $stmtBuscarAlumno->close();
        }
        if ($stmtCrearPersona instanceof mysqli_stmt) {
            $stmtCrearPersona->close();
        }
        if ($stmtActualizarPersona instanceof mysqli_stmt) {
            $stmtActualizarPersona->close();
        }
        if ($stmtCrearAlumno instanceof mysqli_stmt) {
            $stmtCrearAlumno->close();
        }
        if ($stmtGuardarInscripcion instanceof mysqli_stmt) {
            $stmtGuardarInscripcion->close();
        }

        $scope = ($periodoInicializacion !== '') ? ('Periodo ' . $periodoInicializacion . '. ') : '';
        $message = $scope
            . 'Inicializacion completada. '
            . 'Alumnos creados: ' . $alumnosCreados
            . ', alumnos existentes: ' . $alumnosExistentes
            . ', personas actualizadas: ' . $personasActualizadas
            . ', inscripciones creadas: ' . $inscripcionesCreadas
            . ', inscripciones actualizadas: ' . $inscripcionesActualizadas
            . ', inscripciones sin cambio: ' . $inscripcionesSinCambio
            . '.';

        header('Location: ' . $redirectPath . '?ok=' . urlencode($message));
        exit;
    }

    if ($action === 'guardar_equivalencia_grupo') {
        $carreraSisemss = trim((string)($_POST['carrera_sisemss'] ?? ''));
        $semestreSisemss = trim((string)($_POST['semestre_sisemss'] ?? ''));
        $grupoSisemss = trim((string)($_POST['grupo_sisemss'] ?? ''));
        $grupoIdLocal = (int)($_POST['grupo_id_local'] ?? 0);
        $observaciones = trim((string)($_POST['observaciones'] ?? ''));
        $observacionesValue = $observaciones === '' ? null : $observaciones;

        if ($carreraSisemss === '' || $semestreSisemss === '' || $grupoSisemss === '' || $grupoIdLocal <= 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Completa carrera, semestre, grupo SISEMSS y grupo local'));
            exit;
        }

        $stmt = $link->prepare(
            'INSERT INTO sisemss_grupos_equivalencia
                (carrera_sisemss, semestre_sisemss, grupo_sisemss, grupo_id_local, activo, observaciones)
             VALUES (?, ?, ?, ?, 1, ?)
             ON DUPLICATE KEY UPDATE
                grupo_id_local = VALUES(grupo_id_local),
                activo = 1,
                observaciones = VALUES(observaciones)'
        );

        if (!$stmt) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar el guardado de equivalencia'));
            exit;
        }

        $stmt->bind_param(
            'sssis',
            $carreraSisemss,
            $semestreSisemss,
            $grupoSisemss,
            $grupoIdLocal,
            $observacionesValue
        );

        if (!$stmt->execute()) {
            $stmt->close();
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo guardar la equivalencia'));
            exit;
        }

        $stmt->close();
        header('Location: ' . $redirectPath . '?ok=' . urlencode('Equivalencia guardada correctamente'));
        exit;
    }

    if ($action === 'cambiar_estado_equivalencia') {
        $equivalenciaId = (int)($_POST['equivalencia_id'] ?? 0);
        $nuevoEstado = (int)($_POST['nuevo_estado'] ?? 0);
        $nuevoEstado = ($nuevoEstado === 1) ? 1 : 0;

        if ($equivalenciaId <= 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Equivalencia invalida'));
            exit;
        }

        $stmt = $link->prepare('UPDATE sisemss_grupos_equivalencia SET activo = ? WHERE id = ?');
        if (!$stmt) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar la actualizacion'));
            exit;
        }

        $stmt->bind_param('ii', $nuevoEstado, $equivalenciaId);
        if (!$stmt->execute()) {
            $stmt->close();
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo actualizar estado de equivalencia'));
            exit;
        }

        $stmt->close();
        $msg = ($nuevoEstado === 1)
            ? 'Equivalencia activada correctamente'
            : 'Equivalencia desactivada correctamente';
        header('Location: ' . $redirectPath . '?ok=' . urlencode($msg));
        exit;
    }

    header('Location: ' . $redirectPath . '?err=' . urlencode('Accion no reconocida'));
    exit;
}

$stats = [
    'filas_excel' => 0,
    'equivalencias_activas' => 0,
    'filas_con_grupo_local' => 0,
    'filas_con_docente_local' => 0,
];
$carrerasSisemss = [];
$semestresSisemss = [];
$gruposSisemss = [];
$periodosSisemss = [];
$gruposLocales = [];
$carrerasLocales = [];
$equivalencias = [];
$previewRows = [];
$localUploadFiles = [];
$initStats = [
    'alumnos_distintos' => 0,
    'relaciones_grupo' => 0,
];

$periodoParamPresent = array_key_exists('periodo', $_GET);
$periodoVigenteClave = periodo_clave_vigente($link);
$filterPeriodo = trim((string)($_GET['periodo'] ?? ''));
$filterCarreraLocalId = (int)($_GET['carrera_local_id'] ?? 0);
$filterSemestreLocal = (int)($_GET['semestre_local'] ?? 0);
$filterGrupoLocalId = (int)($_GET['grupo_local_id'] ?? 0);
$filterParcial = strtoupper(trim((string)($_GET['parcial'] ?? 'FINAL')));
$validParciales = ['PARCIAL1', 'PARCIAL2', 'PARCIAL3', 'FINAL'];
if (!in_array($filterParcial, $validParciales, true)) {
    $filterParcial = 'FINAL';
}

if ($operationsEnabled) {
    if (is_dir($uploadsDirReal)) {
        $pattern = $uploadsDirReal . DIRECTORY_SEPARATOR . '*.{xls,xlsx,csv,txt,XLS,XLSX,CSV,TXT}';
        $matches = glob($pattern, GLOB_BRACE);
        if (is_array($matches)) {
            foreach ($matches as $match) {
                if (is_file($match)) {
                    $localUploadFiles[] = basename($match);
                }
            }
        }
        natcasesort($localUploadFiles);
        $localUploadFiles = array_values($localUploadFiles);
    }

    $statsResult = $link->query(
        'SELECT
            (SELECT COUNT(*) FROM sisemss_calificaciones) AS filas_excel,
            (SELECT COUNT(*) FROM sisemss_grupos_equivalencia WHERE activo = 1) AS equivalencias_activas,
            (SELECT COUNT(*) FROM vw_sisemss_calificaciones_resueltas WHERE tiene_equivalencia_grupo = 1) AS filas_con_grupo_local,
            (SELECT COUNT(*) FROM vw_sisemss_calificaciones_resueltas WHERE tiene_docente_local = 1) AS filas_con_docente_local'
    );
    if ($statsResult) {
        $row = $statsResult->fetch_assoc();
        if (is_array($row)) {
            $stats = [
                'filas_excel' => (int)($row['filas_excel'] ?? 0),
                'equivalencias_activas' => (int)($row['equivalencias_activas'] ?? 0),
                'filas_con_grupo_local' => (int)($row['filas_con_grupo_local'] ?? 0),
                'filas_con_docente_local' => (int)($row['filas_con_docente_local'] ?? 0),
            ];
        }
    }

    $initStatsResult = $link->query(
        'SELECT
            COUNT(*) AS relaciones_grupo,
            COUNT(DISTINCT q.no_control) AS alumnos_distintos
         FROM (
            SELECT
                TRIM(v.no_control) AS no_control,
                v.grupo_id_local
            FROM vw_sisemss_calificaciones_resueltas v
            WHERE v.tiene_equivalencia_grupo = 1
              AND v.grupo_id_local IS NOT NULL
              AND TRIM(COALESCE(v.no_control, "")) <> ""
            GROUP BY TRIM(v.no_control), v.grupo_id_local
         ) q'
    );
    if ($initStatsResult) {
        $row = $initStatsResult->fetch_assoc();
        if (is_array($row)) {
            $initStats = [
                'alumnos_distintos' => (int)($row['alumnos_distintos'] ?? 0),
                'relaciones_grupo' => (int)($row['relaciones_grupo'] ?? 0),
            ];
        }
    }

    $carrerasSisemssResult = $link->query('SELECT DISTINCT carrera_sisemss FROM sisemss_calificaciones ORDER BY carrera_sisemss ASC');
    if ($carrerasSisemssResult) {
        while ($row = $carrerasSisemssResult->fetch_assoc()) {
            $value = trim((string)($row['carrera_sisemss'] ?? ''));
            if ($value !== '') {
                $carrerasSisemss[] = $value;
            }
        }
    }

    $semestresSisemssResult = $link->query('SELECT DISTINCT semestre_sisemss FROM sisemss_calificaciones ORDER BY semestre_sisemss+0 ASC, semestre_sisemss ASC');
    if ($semestresSisemssResult) {
        while ($row = $semestresSisemssResult->fetch_assoc()) {
            $value = trim((string)($row['semestre_sisemss'] ?? ''));
            if ($value !== '') {
                $semestresSisemss[] = $value;
            }
        }
    }

    $gruposSisemssResult = $link->query('SELECT DISTINCT grupo_sisemss FROM sisemss_calificaciones ORDER BY grupo_sisemss ASC');
    if ($gruposSisemssResult) {
        while ($row = $gruposSisemssResult->fetch_assoc()) {
            $value = trim((string)($row['grupo_sisemss'] ?? ''));
            if ($value !== '') {
                $gruposSisemss[] = $value;
            }
        }
    }

    $periodosSisemssResult = $link->query('SELECT DISTINCT periodo FROM sisemss_calificaciones ORDER BY periodo DESC');
    if ($periodosSisemssResult) {
        while ($row = $periodosSisemssResult->fetch_assoc()) {
            $value = trim((string)($row['periodo'] ?? ''));
            if ($value !== '') {
                $periodosSisemss[] = $value;
            }
        }
    }

    $periodoSisemssVigente = periodo_match_option_from_list($periodosSisemss, $periodoVigenteClave);
    if (!$periodoParamPresent) {
        $filterPeriodo = $periodoSisemssVigente;
    }
    if ($filterPeriodo !== '' && !in_array($filterPeriodo, $periodosSisemss, true)) {
        $filterPeriodo = '';
    }

    $carrerasLocalesResult = $link->query('SELECT id, clave, nombre FROM carreras ORDER BY nombre ASC LIMIT 500');
    if ($carrerasLocalesResult) {
        while ($row = $carrerasLocalesResult->fetch_assoc()) {
            if (is_array($row)) {
                $carrerasLocales[] = $row;
            }
        }
    }

    $gruposLocalesResult = $link->query(
        'SELECT
            g.id,
            g.semestre,
            g.grupo,
            g.turno,
            c.clave AS carrera_clave,
            c.nombre AS carrera_nombre,
            pe.clave AS periodo_clave
         FROM grupos g
         INNER JOIN carreras c ON c.id = g.carrera_id
         INNER JOIN periodos_escolares pe ON pe.id = g.periodo_id
         ORDER BY pe.fecha_inicio DESC, c.nombre ASC, g.semestre ASC, g.grupo ASC
         LIMIT 1200'
    );
    if ($gruposLocalesResult) {
        while ($row = $gruposLocalesResult->fetch_assoc()) {
            if (is_array($row)) {
                $gruposLocales[] = $row;
            }
        }
    }

    $equivalenciasResult = $link->query(
        'SELECT
            ge.id,
            ge.carrera_sisemss,
            ge.semestre_sisemss,
            ge.grupo_sisemss,
            ge.activo,
            ge.observaciones,
            g.id AS grupo_id_local,
            g.semestre AS semestre_local,
            g.grupo AS letra_local,
            g.turno AS turno_local,
            c.clave AS carrera_clave_local,
            c.nombre AS carrera_nombre_local,
            pe.clave AS periodo_clave_local
         FROM sisemss_grupos_equivalencia ge
         LEFT JOIN grupos g ON g.id = ge.grupo_id_local
         LEFT JOIN carreras c ON c.id = g.carrera_id
         LEFT JOIN periodos_escolares pe ON pe.id = g.periodo_id
         ORDER BY ge.carrera_sisemss ASC, ge.semestre_sisemss ASC, ge.grupo_sisemss ASC
         LIMIT 1000'
    );
    if ($equivalenciasResult) {
        while ($row = $equivalenciasResult->fetch_assoc()) {
            if (is_array($row)) {
                $equivalencias[] = $row;
            }
        }
    }

    $where = [];
    if ($filterPeriodo !== '') {
        $where[] = "v.periodo = '" . $link->real_escape_string($filterPeriodo) . "'";
    }
    if ($filterCarreraLocalId > 0) {
        $where[] = 'v.carrera_id_local = ' . $filterCarreraLocalId;
    }
    if ($filterSemestreLocal > 0) {
        $where[] = 'v.semestre_local = ' . $filterSemestreLocal;
    }
    if ($filterGrupoLocalId > 0) {
        $where[] = 'v.grupo_id_local = ' . $filterGrupoLocalId;
    }

    $previewSql =
        'SELECT
            v.periodo,
            v.carrera_sisemss,
            v.semestre_sisemss,
            v.grupo_sisemss,
            v.alumno_nombre,
            v.no_control,
            v.asignatura_sisemss,
            v.parcial1,
            v.parcial2,
            v.parcial3,
            v.calificacion_final,
            v.grupo_local,
            v.turno_local,
            v.carrera_nombre_local,
            v.docente_nombre_local,
            v.tiene_equivalencia_grupo,
            v.tiene_docente_local
         FROM vw_sisemss_calificaciones_resueltas v';

    if ($where !== []) {
        $previewSql .= ' WHERE ' . implode(' AND ', $where);
    }

    $previewSql .= ' ORDER BY v.carrera_nombre_local ASC, v.semestre_local ASC, v.grupo_local ASC, v.alumno_nombre ASC, v.asignatura_sisemss ASC LIMIT 300';

    $previewResult = $link->query($previewSql);
    if ($previewResult) {
        while ($row = $previewResult->fetch_assoc()) {
            if (is_array($row)) {
                $previewRows[] = $row;
            }
        }
    }
}

$formatGrade = static function ($value): string {
    if ($value === null || $value === '') {
        return 'NA';
    }

    return number_format((float)$value, 2, '.', '');
};

ob_start();
?>
<?php if ($okMessage !== null && $okMessage !== ''): ?>
    <div class="alert alert-success reveal" role="alert">
        <?php echo htmlspecialchars($okMessage); ?>
    </div>
<?php endif; ?>

<?php if ($errMessage !== null && $errMessage !== ''): ?>
    <div class="alert alert-warning reveal" role="alert">
        <?php echo htmlspecialchars($errMessage); ?>
    </div>
<?php endif; ?>

<?php if ($importWarnings !== []): ?>
    <div class="alert alert-secondary reveal" role="alert">
        <strong>Advertencias de la ultima importacion:</strong>
        <ul class="mb-0 mt-2">
            <?php foreach ($importWarnings as $warning): ?>
                <li><?php echo htmlspecialchars((string)$warning); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Filas importadas SISEMSS</p>
            <p class="metric-value"><?php echo $stats['filas_excel']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Equivalencias activas</p>
            <p class="metric-value"><?php echo $stats['equivalencias_activas']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Filas con grupo local</p>
            <p class="metric-value"><?php echo $stats['filas_con_grupo_local']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Filas con docente local</p>
            <p class="metric-value"><?php echo $stats['filas_con_docente_local']; ?></p>
        </div>
    </div>
</div>

<?php if ($operationsEnabled): ?>
    <div class="row g-3 mb-3">
        <div class="col-12 col-xl-7 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Importar archivo SISEMSS</div>
                <div class="card-body">
                    <form class="row g-2" method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="importar_sisemss">
                        <div class="col-12">
                            <label class="form-label">Archivo (CSV, TXT, XLSX o XLS)</label>
                            <input class="form-control" type="file" name="archivo_sisemss" accept=".csv,.txt,.xlsx,.xls" required>
                        </div>
                        <div class="col-12 col-md-7">
                            <label class="form-label">Periodo forzado (opcional)</label>
                            <input class="form-control" type="text" name="periodo_forzado" maxlength="50" placeholder="Ejemplo: 2025-2026-A">
                            <small class="text-muted">Si se captura, sobrescribe la columna periodo del archivo.</small>
                        </div>
                        <div class="col-12 col-md-5 d-flex align-items-end">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="limpiar_staging" id="limpiar_staging" value="1">
                                <label class="form-check-label" for="limpiar_staging">
                                    Limpiar staging antes de importar
                                </label>
                            </div>
                        </div>
                        <div class="col-12">
                            <button class="btn btn-brand w-100" type="submit">Importar archivo</button>
                        </div>
                    </form>

                    <hr>

                    <form class="row g-2" method="POST">
                        <input type="hidden" name="action" value="importar_sisemss_local">
                        <div class="col-12">
                            <label class="form-label">Importar desde `dev/uploads`</label>
                            <select class="form-select" name="archivo_local" <?php echo ($localUploadFiles === []) ? 'disabled' : 'required'; ?>>
                                <option value="">Selecciona archivo local</option>
                                <?php foreach ($localUploadFiles as $fileName): ?>
                                    <option value="<?php echo htmlspecialchars($fileName); ?>"><?php echo htmlspecialchars($fileName); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($localUploadFiles === []): ?>
                                <small class="text-muted">No hay archivos CSV/TXT/XLS/XLSX en `dev/uploads`.</small>
                            <?php endif; ?>
                        </div>
                        <div class="col-12 col-md-7">
                            <label class="form-label">Periodo forzado (opcional)</label>
                            <input class="form-control" type="text" name="periodo_forzado_local" maxlength="50" placeholder="Ejemplo: 2025-2026-A">
                        </div>
                        <div class="col-12 col-md-5 d-flex align-items-end">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="limpiar_staging_local" id="limpiar_staging_local" value="1">
                                <label class="form-check-label" for="limpiar_staging_local">
                                    Limpiar staging antes de importar
                                </label>
                            </div>
                        </div>
                        <div class="col-12">
                            <button class="btn btn-outline-brand w-100" type="submit" <?php echo ($localUploadFiles === []) ? 'disabled' : ''; ?>>
                                Importar archivo local
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-5 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Columnas recomendadas del archivo</div>
                <div class="card-body">
                    <p class="mb-2">El importador detecta alias, pero se recomienda incluir al menos:</p>
                    <ul class="mb-2">
                        <li>periodo</li>
                        <li>carrera, semestre, grupo</li>
                        <li>nombre_asignatura</li>
                        <li>nombre del alumno</li>
                        <li>parcial1, parcial2, parcial3, calificacion_final</li>
                    </ul>
                    <p class="mb-0 text-muted">Si tu archivo trae nombres de columna distintos, el importador intenta mapearlos automaticamente.</p>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-xl-7 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Empatar grupo SISEMSS con grupo local</div>
                <div class="card-body">
                    <form class="row g-2" method="POST">
                        <input type="hidden" name="action" value="guardar_equivalencia_grupo">
                        <div class="col-12 col-md-5">
                            <label class="form-label">Carrera SISEMSS</label>
                            <select class="form-select" name="carrera_sisemss" required>
                                <option value="">Selecciona carrera</option>
                                <?php foreach ($carrerasSisemss as $value): ?>
                                    <option value="<?php echo htmlspecialchars($value); ?>"><?php echo htmlspecialchars($value); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label">Semestre SISEMSS</label>
                            <select class="form-select" name="semestre_sisemss" required>
                                <option value="">Sem</option>
                                <?php foreach ($semestresSisemss as $value): ?>
                                    <option value="<?php echo htmlspecialchars($value); ?>"><?php echo htmlspecialchars($value); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label">Grupo SISEMSS</label>
                            <select class="form-select" name="grupo_sisemss" required>
                                <option value="">Grupo</option>
                                <?php foreach ($gruposSisemss as $value): ?>
                                    <option value="<?php echo htmlspecialchars($value); ?>"><?php echo htmlspecialchars($value); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-3">
                            <label class="form-label">Grupo local</label>
                            <select class="form-select" name="grupo_id_local" required>
                                <option value="">Selecciona grupo local</option>
                                <?php foreach ($gruposLocales as $grupo): ?>
                                    <?php
                                        $label =
                                            (string)$grupo['semestre'] . (string)$grupo['grupo']
                                            . ' | ' . (string)$grupo['carrera_clave']
                                            . ' - ' . (string)$grupo['carrera_nombre']
                                            . ' | ' . (string)$grupo['periodo_clave'];
                                    ?>
                                    <option value="<?php echo (int)$grupo['id']; ?>"><?php echo htmlspecialchars($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Observaciones (opcional)</label>
                            <input class="form-control" type="text" name="observaciones" maxlength="255" placeholder="Ejemplo: Equivalencia validada por control escolar">
                        </div>
                        <div class="col-12">
                            <button class="btn btn-brand w-100" type="submit">Guardar equivalencia</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-5 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Filtros de analisis real</div>
                <div class="card-body">
                    <form class="row g-2" method="GET">
                        <div class="col-12 col-md-6">
                            <label class="form-label">Periodo SISEMSS</label>
                            <select class="form-select" name="periodo">
                                <option value="">Todos</option>
                                <?php foreach ($periodosSisemss as $periodo): ?>
                                    <option value="<?php echo htmlspecialchars($periodo); ?>" <?php echo ($filterPeriodo === $periodo) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($periodo); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">Carrera local</label>
                            <select class="form-select" name="carrera_local_id">
                                <option value="0">Todas</option>
                                <?php foreach ($carrerasLocales as $carrera): ?>
                                    <option value="<?php echo (int)$carrera['id']; ?>" <?php echo ($filterCarreraLocalId === (int)$carrera['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars((string)$carrera['clave'] . ' - ' . (string)$carrera['nombre']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Semestre local</label>
                            <select class="form-select" name="semestre_local">
                                <option value="0">Todos</option>
                                <?php for ($s = 1; $s <= 6; $s++): ?>
                                    <option value="<?php echo $s; ?>" <?php echo ($filterSemestreLocal === $s) ? 'selected' : ''; ?>><?php echo $s; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Parcial</label>
                            <select class="form-select" name="parcial">
                                <option value="PARCIAL1" <?php echo ($filterParcial === 'PARCIAL1') ? 'selected' : ''; ?>>Parcial 1</option>
                                <option value="PARCIAL2" <?php echo ($filterParcial === 'PARCIAL2') ? 'selected' : ''; ?>>Parcial 2</option>
                                <option value="PARCIAL3" <?php echo ($filterParcial === 'PARCIAL3') ? 'selected' : ''; ?>>Parcial 3</option>
                                <option value="FINAL" <?php echo ($filterParcial === 'FINAL') ? 'selected' : ''; ?>>Final</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Grupo local</label>
                            <select class="form-select" name="grupo_local_id">
                                <option value="0">Todos</option>
                                <?php foreach ($gruposLocales as $grupo): ?>
                                    <?php
                                        $label =
                                            (string)$grupo['semestre'] . (string)$grupo['grupo']
                                            . ' | ' . (string)$grupo['carrera_clave']
                                            . ' | ' . (string)$grupo['periodo_clave'];
                                    ?>
                                    <option value="<?php echo (int)$grupo['id']; ?>" <?php echo ($filterGrupoLocalId === (int)$grupo['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($label); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 d-flex gap-2">
                            <button class="btn btn-brand w-100" type="submit">Aplicar filtros</button>
                            <a class="btn btn-outline-brand" href="<?php echo htmlspecialchars($redirectPath); ?>">Limpiar</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 reveal">
            <div class="card card-institucional">
                <div class="card-header">Inicializar alumnos e inscripciones desde staging SISEMSS</div>
                <div class="card-body">
                    <?php if (!$syncEnabled): ?>
                        <div class="alert alert-warning mb-0" role="alert">
                            No se puede ejecutar la inicializacion porque faltan tablas requeridas: <?php echo htmlspecialchars(implode(', ', $syncMissingTables)); ?>.
                        </div>
                    <?php else: ?>
                        <p class="mb-2">
                            Esta accion crea alumnos faltantes (personas + alumnos) y genera inscripciones por cada grupo equivalente detectado.
                            Es idempotente: si ya existe el alumno/no_control o la inscripcion alumno-grupo, no duplica.
                        </p>

                        <?php if ($initGlobalLock): ?>
                            <div class="alert alert-warning" role="alert">
                                Candado activo de seguridad: ya existen <?php echo $initGlobalLockCount; ?> inscripciones marcadas como inicializadas desde SISEMSS.
                                Por defecto se bloquea una nueva corrida masiva.
                            </div>
                        <?php endif; ?>

                        <p class="mb-3 text-muted">
                            Alumnos distintos detectados: <strong><?php echo $initStats['alumnos_distintos']; ?></strong>
                            | Relaciones alumno-grupo candidatas: <strong><?php echo $initStats['relaciones_grupo']; ?></strong>
                        </p>

                        <form class="row g-2" method="POST" onsubmit="return confirm('Se inicializaran alumnos e inscripciones desde staging SISEMSS. Deseas continuar?');">
                            <input type="hidden" name="action" value="inicializar_alumnos_inscripciones">
                            <div class="col-12 col-md-6">
                                <label class="form-label">Periodo SISEMSS (opcional)</label>
                                <select class="form-select" name="periodo_inicializacion">
                                    <option value="">Todos los periodos</option>
                                    <?php foreach ($periodosSisemss as $periodo): ?>
                                        <option value="<?php echo htmlspecialchars($periodo); ?>" <?php echo ($periodoSisemssVigente === $periodo) ? 'selected' : ''; ?>><?php echo htmlspecialchars($periodo); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted">Recomendado: ejecutar por periodo para mayor control de inicializacion.</small>
                            </div>
                            <div class="col-12 col-md-6 d-flex align-items-end">
                                <div class="d-flex flex-column gap-2 mb-2">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="actualizar_personas_existentes" id="actualizar_personas_existentes" value="1">
                                        <label class="form-check-label" for="actualizar_personas_existentes">
                                            Actualizar datos de persona en alumnos existentes (nombre/curp desde staging)
                                        </label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="permitir_reinicializacion" id="permitir_reinicializacion" value="1">
                                        <label class="form-check-label" for="permitir_reinicializacion">
                                            Permitir reinicializacion aunque ya exista una corrida previa
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12">
                                <button
                                    class="btn btn-outline-brand w-100"
                                    type="submit"
                                    <?php echo ($initStats['relaciones_grupo'] <= 0) ? 'disabled' : ''; ?>
                                >
                                    Inicializar alumnos e inscripciones
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="card card-institucional mb-3 reveal">
        <div class="card-header">Equivalencias registradas</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-institucional mb-0">
                    <thead>
                        <tr>
                            <th>SISEMSS</th>
                            <th>Grupo local</th>
                            <th>Estado</th>
                            <th>Observaciones</th>
                            <th>Accion</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($equivalencias === []): ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted py-3">Sin equivalencias registradas</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($equivalencias as $row): ?>
                                <?php
                                    $estadoActivo = ((int)($row['activo'] ?? 0) === 1);
                                    $sisemssLabel = (string)$row['carrera_sisemss']
                                        . ' | ' . (string)$row['semestre_sisemss']
                                        . ' | ' . (string)$row['grupo_sisemss'];
                                    $localLabel = ((string)($row['grupo_id_local'] ?? '') === '')
                                        ? 'Sin grupo local'
                                        : ((string)$row['semestre_local']
                                            . (string)$row['letra_local']
                                            . ' | ' . (string)$row['carrera_clave_local']
                                            . ' - ' . (string)$row['carrera_nombre_local']
                                            . ' | ' . (string)$row['periodo_clave_local']);
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($sisemssLabel); ?></td>
                                    <td><?php echo htmlspecialchars($localLabel); ?></td>
                                    <td>
                                        <span class="status-pill <?php echo $estadoActivo ? 'success' : 'danger'; ?>">
                                            <?php echo $estadoActivo ? 'ACTIVA' : 'INACTIVA'; ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars((string)($row['observaciones'] ?? '')); ?></td>
                                    <td>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="action" value="cambiar_estado_equivalencia">
                                            <input type="hidden" name="equivalencia_id" value="<?php echo (int)$row['id']; ?>">
                                            <input type="hidden" name="nuevo_estado" value="<?php echo $estadoActivo ? '0' : '1'; ?>">
                                            <button class="btn btn-sm <?php echo $estadoActivo ? 'btn-outline-danger' : 'btn-outline-success'; ?>" type="submit">
                                                <?php echo $estadoActivo ? 'Desactivar' : 'Activar'; ?>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card card-institucional reveal">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Vista real de calificaciones (maximo 300 filas)</span>
            <small class="text-muted">Parcial activo: <?php echo htmlspecialchars($filterParcial); ?></small>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-institucional mb-0">
                    <thead>
                        <tr>
                            <th>Alumno</th>
                            <th>No. control</th>
                            <th>Asignatura</th>
                            <th>P1</th>
                            <th>P2</th>
                            <th>P3</th>
                            <th>Final</th>
                            <th>Valor parcial</th>
                            <th>Docente local</th>
                            <th>Grupo local</th>
                            <th>Carrera local</th>
                            <th>Origen SISEMSS</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($previewRows === []): ?>
                            <tr>
                                <td colspan="12" class="text-center text-muted py-3">Sin registros para los filtros seleccionados</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($previewRows as $row): ?>
                                <?php
                                    $valorParcial = match ($filterParcial) {
                                        'PARCIAL1' => $formatGrade($row['parcial1'] ?? null),
                                        'PARCIAL2' => $formatGrade($row['parcial2'] ?? null),
                                        'PARCIAL3' => $formatGrade($row['parcial3'] ?? null),
                                        default => $formatGrade($row['calificacion_final'] ?? null),
                                    };

                                    $docenteLocal = trim((string)($row['docente_nombre_local'] ?? ''));
                                    $docenteLabel = ($docenteLocal !== '') ? $docenteLocal : 'Sin docente local';

                                    $grupoLocal = trim((string)($row['grupo_local'] ?? ''));
                                    $grupoLocalLabel = ($grupoLocal !== '')
                                        ? ($grupoLocal . ' | ' . (string)($row['turno_local'] ?? ''))
                                        : 'Sin grupo local';

                                    $origen = (string)$row['carrera_sisemss']
                                        . ' | ' . (string)$row['semestre_sisemss']
                                        . ' | ' . (string)$row['grupo_sisemss'];
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars((string)($row['alumno_nombre'] ?? '')); ?></td>
                                    <td><?php echo htmlspecialchars((string)($row['no_control'] ?? '')); ?></td>
                                    <td><?php echo htmlspecialchars((string)($row['asignatura_sisemss'] ?? '')); ?></td>
                                    <td><?php echo htmlspecialchars($formatGrade($row['parcial1'] ?? null)); ?></td>
                                    <td><?php echo htmlspecialchars($formatGrade($row['parcial2'] ?? null)); ?></td>
                                    <td><?php echo htmlspecialchars($formatGrade($row['parcial3'] ?? null)); ?></td>
                                    <td><?php echo htmlspecialchars($formatGrade($row['calificacion_final'] ?? null)); ?></td>
                                    <td><strong><?php echo htmlspecialchars($valorParcial); ?></strong></td>
                                    <td><?php echo htmlspecialchars($docenteLabel); ?></td>
                                    <td><?php echo htmlspecialchars($grupoLocalLabel); ?></td>
                                    <td><?php echo htmlspecialchars((string)($row['carrera_nombre_local'] ?? 'Sin carrera local')); ?></td>
                                    <td><?php echo htmlspecialchars($origen); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="card card-institucional reveal">
        <div class="card-header">Integracion SISEMSS</div>
        <div class="card-body">
            <p class="text-muted mb-0">No se pudo habilitar el modulo porque faltan tablas o vistas requeridas.</p>
        </div>
    </div>
<?php endif; ?>
<?php
$contentHtml = (string)ob_get_clean();

render_app_layout([
    'pageTitle' => 'Integracion SISEMSS',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'administracion',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio'],
        ['label' => 'Administracion', 'url' => '/dev/modulos/administracion/index.php'],
        ['label' => 'Integracion SISEMSS'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
