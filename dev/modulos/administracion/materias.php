<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/AppLayout.php';
require_once __DIR__ . '/../../app/Core/Periodo.php';

auth_require_login('/dev');
auth_require_module_access('administracion', '/dev');

$currentUser = auth_current_user() ?? [
    'name' => 'Usuario',
    'role' => 'ROL',
    'is_superrole' => false,
];

$menu = auth_menu_for_user('/dev', $currentUser);
$homeUrl = auth_home_path_for_user($currentUser);
$redirectPath = '/dev/modulos/administracion/materias.php';

$okMessage = isset($_GET['ok']) ? trim((string)$_GET['ok']) : null;
$errMessage = isset($_GET['err']) ? trim((string)$_GET['err']) : null;

$equivLimitOptions = [5, 10, 25, 50, 100, 200];
$equivLimitRaw = (int)($_GET['eq_limit'] ?? 5);
$equivLimit = in_array($equivLimitRaw, $equivLimitOptions, true) ? $equivLimitRaw : 5;
$equivSearch = trim((string)($_GET['eq_q'] ?? ''));
$equivEstadoRaw = strtoupper(trim((string)($_GET['eq_estado'] ?? 'TODAS')));
$equivEstado = in_array($equivEstadoRaw, ['TODAS', 'ACTIVAS', 'INACTIVAS'], true) ? $equivEstadoRaw : 'TODAS';

$cargaLimitOptions = [5, 10, 25, 50, 100, 200];
$cargaLimitRaw = (int)($_GET['cg_limit'] ?? 5);
$cargaLimit = in_array($cargaLimitRaw, $cargaLimitOptions, true) ? $cargaLimitRaw : 5;
$cargaSearch = trim((string)($_GET['cg_q'] ?? ''));
$cargaEstadoRaw = strtoupper(trim((string)($_GET['cg_estado'] ?? 'ACTIVA')));
$cargaEstado = in_array($cargaEstadoRaw, ['TODAS', 'ACTIVA', 'CANCELADA'], true) ? $cargaEstadoRaw : 'ACTIVA';
$periodoVigenteId = periodo_id_vigente($link);
$cargaPeriodoIdFilter = (int)($_GET['cg_periodo_id'] ?? $periodoVigenteId);
$cargaDocenteIdFilter = (int)($_GET['cg_docente_id'] ?? 0);
$cargaGrupoIdFilter = (int)($_GET['cg_grupo_id'] ?? 0);

$requiredTables = [
    'sisemss_calificaciones',
    'sisemss_materias_equivalencia',
    'materias',
    'docentes',
    'personas',
    'grupos',
    'carreras',
    'periodos_escolares',
    'cargas_docentes',
];

$missingTables = [];
foreach ($requiredTables as $tableName) {
    $escapedTable = $link->real_escape_string($tableName);
    $checkResult = $link->query("SHOW TABLES LIKE '{$escapedTable}'");
    if (!$checkResult || (int)$checkResult->num_rows === 0) {
        $missingTables[] = $tableName;
    }
}

$operationsEnabled = ($missingTables === []);
if (!$operationsEnabled && $errMessage === null) {
    $errMessage = 'No se pudieron habilitar operaciones de materias. Faltan tablas: ' . implode(', ', $missingTables);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $operationsEnabled) {
    $action = trim((string)($_POST['action'] ?? ''));

    if ($action === 'crear_materia_desde_sisemss') {
        $asignaturaSisemss = trim((string)($_POST['asignatura_sisemss'] ?? ''));
        $claveMateria = strtoupper(trim((string)($_POST['clave_materia'] ?? '')));
        $nombreMateria = trim((string)($_POST['nombre_materia'] ?? ''));
        $descripcionMateria = trim((string)($_POST['descripcion_materia'] ?? ''));
        $descripcionMateriaValue = ($descripcionMateria === '') ? null : $descripcionMateria;
        $horasSemana = (int)($_POST['horas_semana'] ?? 0);

        if ($asignaturaSisemss === '' || $claveMateria === '' || $nombreMateria === '') {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Asignatura SISEMSS, clave y nombre de materia son obligatorios'));
            exit;
        }

        if ($horasSemana < 1 || $horasSemana > 20) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Horas por semana invalidas. Rango permitido: 1 a 20'));
            exit;
        }

        try {
            $link->begin_transaction();

            $stmtMateria = $link->prepare(
                'INSERT INTO materias (clave, nombre, descripcion, horas_semana, activa)
                 VALUES (?, ?, ?, ?, 1)
                 ON DUPLICATE KEY UPDATE
                    nombre = VALUES(nombre),
                    descripcion = VALUES(descripcion),
                    horas_semana = VALUES(horas_semana),
                    activa = 1,
                    id = LAST_INSERT_ID(id)'
            );
            if (!$stmtMateria) {
                throw new RuntimeException('No se pudo preparar alta de materia local.');
            }

            $stmtMateria->bind_param('sssi', $claveMateria, $nombreMateria, $descripcionMateriaValue, $horasSemana);
            if (!$stmtMateria->execute()) {
                $message = ((int)$link->errno === 1062)
                    ? 'Conflicto de clave al registrar la materia local.'
                    : 'No se pudo registrar la materia local.';
                $stmtMateria->close();
                throw new RuntimeException($message);
            }
            $stmtMateria->close();

            $materiaIdLocal = (int)$link->insert_id;
            if ($materiaIdLocal <= 0) {
                throw new RuntimeException('No se pudo determinar la materia local registrada.');
            }

            $stmtEquiv = $link->prepare(
                'INSERT INTO sisemss_materias_equivalencia (nombre_asignatura_sisemss, materia_id_local, activa)
                 VALUES (?, ?, 1)
                 ON DUPLICATE KEY UPDATE
                    materia_id_local = VALUES(materia_id_local),
                    activa = 1'
            );
            if (!$stmtEquiv) {
                throw new RuntimeException('No se pudo preparar equivalencia de materia SISEMSS.');
            }

            $stmtEquiv->bind_param('si', $asignaturaSisemss, $materiaIdLocal);
            if (!$stmtEquiv->execute()) {
                $stmtEquiv->close();
                throw new RuntimeException('No se pudo guardar equivalencia de materia SISEMSS.');
            }
            $stmtEquiv->close();

            $link->commit();
        } catch (Throwable $e) {
            try {
                $link->rollback();
            } catch (Throwable $ignored) {
            }
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo crear/mapear la materia: ' . $e->getMessage()));
            exit;
        }

        header('Location: ' . $redirectPath . '?ok=' . urlencode('Materia local creada y mapeada correctamente a SISEMSS'));
        exit;
    }

    if ($action === 'asignar_docente_materia') {
        $equivalenciaMateriaId = (int)($_POST['equivalencia_materia_id'] ?? 0);
        $docenteId = (int)($_POST['docente_id'] ?? 0);
        $periodoIdInput = (int)($_POST['periodo_id'] ?? 0);
        $grupoId = (int)($_POST['grupo_id'] ?? 0);
        $horasAsignadas = (int)($_POST['horas_asignadas'] ?? 0);
        $horasAsignadas = ($horasAsignadas > 0) ? $horasAsignadas : 0;

        if ($equivalenciaMateriaId <= 0 || $docenteId <= 0 || $periodoIdInput <= 0 || $grupoId <= 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Selecciona asignatura SISEMSS mapeada, docente, periodo y grupo'));
            exit;
        }

                $stmtEquiv = $link->prepare(
                        'SELECT sme.materia_id_local
                         FROM sisemss_materias_equivalencia sme
                         INNER JOIN materias m ON m.id = sme.materia_id_local
                         WHERE sme.id = ?
                             AND sme.activa = 1
                             AND m.activa = 1
                         LIMIT 1'
                );
        if (!$stmtEquiv) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo validar equivalencia de materia'));
            exit;
        }

        $stmtEquiv->bind_param('i', $equivalenciaMateriaId);
        $stmtEquiv->execute();
        $resultEquiv = $stmtEquiv->get_result();
        $equivRow = $resultEquiv ? $resultEquiv->fetch_assoc() : null;
        $stmtEquiv->close();

        if (!is_array($equivRow)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('La equivalencia de materia seleccionada no esta activa o su materia local esta inactiva'));
            exit;
        }

        $materiaId = (int)($equivRow['materia_id_local'] ?? 0);
        if ($materiaId <= 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('La equivalencia seleccionada no tiene materia local valida'));
            exit;
        }

        $stmtGrupo = $link->prepare('SELECT periodo_id FROM grupos WHERE id = ? LIMIT 1');
        if (!$stmtGrupo) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo validar el grupo seleccionado'));
            exit;
        }

        $stmtGrupo->bind_param('i', $grupoId);
        $stmtGrupo->execute();
        $resultGrupo = $stmtGrupo->get_result();
        $grupoRow = $resultGrupo ? $resultGrupo->fetch_assoc() : null;
        $stmtGrupo->close();

        if (!is_array($grupoRow)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Grupo local invalido para asignar docente'));
            exit;
        }

        $periodoId = (int)($grupoRow['periodo_id'] ?? 0);
        if ($periodoId <= 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('El grupo seleccionado no tiene periodo valido'));
            exit;
        }

        if ($periodoIdInput !== $periodoId) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('El grupo seleccionado no pertenece al periodo indicado'));
            exit;
        }

        try {
            $link->begin_transaction();

            $stmtCancelarActivas = $link->prepare(
                'UPDATE cargas_docentes
                 SET estatus = "CANCELADA"
                 WHERE grupo_id = ? AND materia_id = ? AND estatus = "ACTIVA"'
            );
            if (!$stmtCancelarActivas) {
                throw new RuntimeException('No se pudo preparar limpieza de cargas activas previas.');
            }
            $stmtCancelarActivas->bind_param('ii', $grupoId, $materiaId);
            $stmtCancelarActivas->execute();
            $stmtCancelarActivas->close();

            if ($horasAsignadas > 0) {
                $stmtReactivar = $link->prepare(
                    'UPDATE cargas_docentes
                     SET periodo_id = ?, horas_asignadas = ?, estatus = "ACTIVA"
                     WHERE docente_id = ? AND grupo_id = ? AND materia_id = ?
                     LIMIT 1'
                );
                if (!$stmtReactivar) {
                    throw new RuntimeException('No se pudo preparar reactivacion de carga docente.');
                }
                $stmtReactivar->bind_param('iiiii', $periodoId, $horasAsignadas, $docenteId, $grupoId, $materiaId);
            } else {
                $stmtReactivar = $link->prepare(
                    'UPDATE cargas_docentes
                     SET periodo_id = ?, horas_asignadas = NULL, estatus = "ACTIVA"
                     WHERE docente_id = ? AND grupo_id = ? AND materia_id = ?
                     LIMIT 1'
                );
                if (!$stmtReactivar) {
                    throw new RuntimeException('No se pudo preparar reactivacion de carga docente.');
                }
                $stmtReactivar->bind_param('iiii', $periodoId, $docenteId, $grupoId, $materiaId);
            }

            if (!$stmtReactivar->execute()) {
                $stmtReactivar->close();
                throw new RuntimeException('No se pudo reactivar la carga docente seleccionada.');
            }
            $reactivadas = (int)$stmtReactivar->affected_rows;
            $stmtReactivar->close();

            if ($reactivadas === 0) {
                if ($horasAsignadas > 0) {
                    $stmtInsertar = $link->prepare(
                        'INSERT INTO cargas_docentes (docente_id, periodo_id, grupo_id, materia_id, horas_asignadas, estatus)
                         VALUES (?, ?, ?, ?, ?, "ACTIVA")'
                    );
                    if (!$stmtInsertar) {
                        throw new RuntimeException('No se pudo preparar alta de carga docente.');
                    }
                    $stmtInsertar->bind_param('iiiii', $docenteId, $periodoId, $grupoId, $materiaId, $horasAsignadas);
                } else {
                    $stmtInsertar = $link->prepare(
                        'INSERT INTO cargas_docentes (docente_id, periodo_id, grupo_id, materia_id, horas_asignadas, estatus)
                         VALUES (?, ?, ?, ?, NULL, "ACTIVA")'
                    );
                    if (!$stmtInsertar) {
                        throw new RuntimeException('No se pudo preparar alta de carga docente.');
                    }
                    $stmtInsertar->bind_param('iiii', $docenteId, $periodoId, $grupoId, $materiaId);
                }

                if (!$stmtInsertar->execute()) {
                    $stmtInsertar->close();
                    throw new RuntimeException('No se pudo guardar la asignacion docente al grupo y materia.');
                }
                $stmtInsertar->close();
            }

            $link->commit();
        } catch (Throwable $e) {
            try {
                $link->rollback();
            } catch (Throwable $ignored) {
            }
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo asignar docente a materia: ' . $e->getMessage()));
            exit;
        }

        header('Location: ' . $redirectPath . '?ok=' . urlencode('Docente asignado correctamente a materia y grupo'));
        exit;
    }

    if ($action === 'cambiar_estado_equivalencia_materia') {
        $equivalenciaId = (int)($_POST['equivalencia_id'] ?? 0);
        $nuevoEstado = (int)($_POST['nuevo_estado'] ?? 0);
        $nuevoEstado = ($nuevoEstado === 1) ? 1 : 0;

        if ($equivalenciaId <= 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Equivalencia de materia invalida'));
            exit;
        }

        $stmtEstado = $link->prepare('UPDATE sisemss_materias_equivalencia SET activa = ? WHERE id = ?');
        if (!$stmtEstado) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar cambio de estado de equivalencia'));
            exit;
        }

        $stmtEstado->bind_param('ii', $nuevoEstado, $equivalenciaId);
        if (!$stmtEstado->execute()) {
            $stmtEstado->close();
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo actualizar estado de equivalencia de materia'));
            exit;
        }

        $stmtEstado->close();
        $msg = ($nuevoEstado === 1)
            ? 'Equivalencia de materia activada'
            : 'Equivalencia de materia desactivada';
        header('Location: ' . $redirectPath . '?ok=' . urlencode($msg));
        exit;
    }

    if ($action === 'editar_equivalencia_materia') {
        $equivalenciaId = (int)($_POST['equivalencia_id'] ?? 0);
        $asignaturaSisemssEdit = trim((string)($_POST['nombre_asignatura_sisemss_edit'] ?? ''));
        $materiaIdLocalEdit = (int)($_POST['materia_id_local_edit'] ?? 0);
        $activaEdit = (int)($_POST['activa_edit'] ?? 1);
        $activaEdit = ($activaEdit === 1) ? 1 : 0;

        if ($equivalenciaId <= 0 || $asignaturaSisemssEdit === '' || $materiaIdLocalEdit <= 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Datos incompletos para editar la equivalencia de materia'));
            exit;
        }

        $stmtMateriaLocal = $link->prepare('SELECT id FROM materias WHERE id = ? LIMIT 1');
        if (!$stmtMateriaLocal) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo validar la materia local de la equivalencia'));
            exit;
        }

        $stmtMateriaLocal->bind_param('i', $materiaIdLocalEdit);
        $stmtMateriaLocal->execute();
        $materiaLocalResult = $stmtMateriaLocal->get_result();
        $materiaLocalRow = $materiaLocalResult ? $materiaLocalResult->fetch_assoc() : null;
        $stmtMateriaLocal->close();

        if (!is_array($materiaLocalRow)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('La materia local seleccionada para equivalencia no existe'));
            exit;
        }

        $stmtEditar = $link->prepare(
            'UPDATE sisemss_materias_equivalencia
             SET nombre_asignatura_sisemss = ?,
                 materia_id_local = ?,
                 activa = ?
             WHERE id = ?'
        );
        if (!$stmtEditar) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar la edicion de equivalencia'));
            exit;
        }

        $stmtEditar->bind_param('siii', $asignaturaSisemssEdit, $materiaIdLocalEdit, $activaEdit, $equivalenciaId);
        if (!$stmtEditar->execute()) {
            $stmtEditar->close();
            $message = ((int)$link->errno === 1062)
                ? 'Ya existe una equivalencia con ese nombre de asignatura SISEMSS'
                : 'No se pudo editar la equivalencia de materia';
            header('Location: ' . $redirectPath . '?err=' . urlencode($message));
            exit;
        }

        $stmtEditar->close();
        header('Location: ' . $redirectPath . '?ok=' . urlencode('Equivalencia de materia actualizada correctamente'));
        exit;
    }

    if ($action === 'eliminar_equivalencia_materia') {
        $equivalenciaId = (int)($_POST['equivalencia_id'] ?? 0);
        if ($equivalenciaId <= 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Equivalencia de materia invalida para eliminar'));
            exit;
        }

        $stmtDeleteEq = $link->prepare('DELETE FROM sisemss_materias_equivalencia WHERE id = ? LIMIT 1');
        if (!$stmtDeleteEq) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar la eliminacion de equivalencia'));
            exit;
        }

        $stmtDeleteEq->bind_param('i', $equivalenciaId);
        if (!$stmtDeleteEq->execute()) {
            $stmtDeleteEq->close();
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo eliminar la equivalencia de materia'));
            exit;
        }

        $stmtDeleteEq->close();
        header('Location: ' . $redirectPath . '?ok=' . urlencode('Equivalencia de materia eliminada correctamente'));
        exit;
    }

    if ($action === 'editar_carga_docente') {
        $cargaDocenteId = (int)($_POST['carga_docente_id'] ?? 0);
        $docenteIdEdit = (int)($_POST['docente_id_edit'] ?? 0);
        $horasAsignadasEditRaw = trim((string)($_POST['horas_asignadas_edit'] ?? ''));
        $estatusEditRaw = strtoupper(trim((string)($_POST['estatus_edit'] ?? 'ACTIVA')));
        $estatusEdit = in_array($estatusEditRaw, ['ACTIVA', 'CANCELADA'], true) ? $estatusEditRaw : 'ACTIVA';

        if ($cargaDocenteId <= 0 || $docenteIdEdit <= 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Datos incompletos para editar la carga docente'));
            exit;
        }

        $horasAsignadasEdit = null;
        if ($horasAsignadasEditRaw !== '') {
            $horasValue = (int)$horasAsignadasEditRaw;
            if ($horasValue < 1 || $horasValue > 20) {
                header('Location: ' . $redirectPath . '?err=' . urlencode('Horas asignadas invalidas. Usa un valor entre 1 y 20'));
                exit;
            }
            $horasAsignadasEdit = $horasValue;
        }

        $stmtDocente = $link->prepare('SELECT id FROM docentes WHERE id = ? AND activo = 1 LIMIT 1');
        if (!$stmtDocente) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo validar el docente seleccionado'));
            exit;
        }

        $stmtDocente->bind_param('i', $docenteIdEdit);
        $stmtDocente->execute();
        $docenteResult = $stmtDocente->get_result();
        $docenteRow = $docenteResult ? $docenteResult->fetch_assoc() : null;
        $stmtDocente->close();

        if (!is_array($docenteRow)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('El docente seleccionado no existe o esta inactivo'));
            exit;
        }

        $stmtCargaBase = $link->prepare('SELECT grupo_id FROM cargas_docentes WHERE id = ? LIMIT 1');
        if (!$stmtCargaBase) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo validar la carga docente a editar'));
            exit;
        }

        $stmtCargaBase->bind_param('i', $cargaDocenteId);
        $stmtCargaBase->execute();
        $cargaBaseResult = $stmtCargaBase->get_result();
        $cargaBaseRow = $cargaBaseResult ? $cargaBaseResult->fetch_assoc() : null;
        $stmtCargaBase->close();

        if (!is_array($cargaBaseRow)) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('La carga docente a editar no existe'));
            exit;
        }

        $grupoIdCarga = (int)($cargaBaseRow['grupo_id'] ?? 0);
        $stmtPeriodoGrupo = $link->prepare('SELECT periodo_id FROM grupos WHERE id = ? LIMIT 1');
        if (!$stmtPeriodoGrupo) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo validar el periodo del grupo de la carga'));
            exit;
        }

        $stmtPeriodoGrupo->bind_param('i', $grupoIdCarga);
        $stmtPeriodoGrupo->execute();
        $periodoGrupoResult = $stmtPeriodoGrupo->get_result();
        $periodoGrupoRow = $periodoGrupoResult ? $periodoGrupoResult->fetch_assoc() : null;
        $stmtPeriodoGrupo->close();

        $periodoIdGrupo = is_array($periodoGrupoRow) ? (int)($periodoGrupoRow['periodo_id'] ?? 0) : 0;
        if ($periodoIdGrupo <= 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo resolver el periodo del grupo de la carga'));
            exit;
        }

        if ($horasAsignadasEdit !== null) {
            $stmtEditarCarga = $link->prepare(
                'UPDATE cargas_docentes
                 SET docente_id = ?, periodo_id = ?, horas_asignadas = ?, estatus = ?
                 WHERE id = ?'
            );
            if (!$stmtEditarCarga) {
                header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar la edicion de carga docente'));
                exit;
            }

            $stmtEditarCarga->bind_param('iiisi', $docenteIdEdit, $periodoIdGrupo, $horasAsignadasEdit, $estatusEdit, $cargaDocenteId);
        } else {
            $stmtEditarCarga = $link->prepare(
                'UPDATE cargas_docentes
                 SET docente_id = ?, periodo_id = ?, horas_asignadas = NULL, estatus = ?
                 WHERE id = ?'
            );
            if (!$stmtEditarCarga) {
                header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar la edicion de carga docente'));
                exit;
            }

            $stmtEditarCarga->bind_param('iisi', $docenteIdEdit, $periodoIdGrupo, $estatusEdit, $cargaDocenteId);
        }

        if (!$stmtEditarCarga->execute()) {
            $stmtEditarCarga->close();
            $message = ((int)$link->errno === 1062)
                ? 'Ya existe una carga docente con ese docente para el mismo grupo y materia'
                : 'No se pudo editar la carga docente';
            header('Location: ' . $redirectPath . '?err=' . urlencode($message));
            exit;
        }

        $stmtEditarCarga->close();
        header('Location: ' . $redirectPath . '?ok=' . urlencode('Carga docente actualizada correctamente'));
        exit;
    }

    if ($action === 'eliminar_carga_docente') {
        $cargaDocenteId = (int)($_POST['carga_docente_id'] ?? 0);
        if ($cargaDocenteId <= 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Carga docente invalida para eliminar'));
            exit;
        }

        $stmtEliminarCarga = $link->prepare('DELETE FROM cargas_docentes WHERE id = ? LIMIT 1');
        if (!$stmtEliminarCarga) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar la eliminacion de carga docente'));
            exit;
        }

        $stmtEliminarCarga->bind_param('i', $cargaDocenteId);
        if (!$stmtEliminarCarga->execute()) {
            $stmtEliminarCarga->close();
            $message = ((int)$link->errno === 1451)
                ? 'No se puede eliminar la carga porque tiene informacion relacionada'
                : 'No se pudo eliminar la carga docente';
            header('Location: ' . $redirectPath . '?err=' . urlencode($message));
            exit;
        }

        $stmtEliminarCarga->close();
        header('Location: ' . $redirectPath . '?ok=' . urlencode('Carga docente eliminada correctamente'));
        exit;
    }

    if ($action === 'desactivar_carga_docente') {
        $cargaDocenteId = (int)($_POST['carga_docente_id'] ?? 0);
        if ($cargaDocenteId <= 0) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('Carga docente invalida'));
            exit;
        }

        $stmtDesactivar = $link->prepare('UPDATE cargas_docentes SET estatus = "CANCELADA" WHERE id = ?');
        if (!$stmtDesactivar) {
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo preparar desactivacion de carga docente'));
            exit;
        }

        $stmtDesactivar->bind_param('i', $cargaDocenteId);
        if (!$stmtDesactivar->execute()) {
            $stmtDesactivar->close();
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo desactivar la carga docente'));
            exit;
        }

        $stmtDesactivar->close();
        header('Location: ' . $redirectPath . '?ok=' . urlencode('Carga docente desactivada correctamente'));
        exit;
    }

    if ($action === 'alinear_periodos_cargas_docentes') {
        try {
            $link->begin_transaction();

            $updateOk = $link->query(
                'UPDATE cargas_docentes cd
                 INNER JOIN grupos g ON g.id = cd.grupo_id
                 SET cd.periodo_id = g.periodo_id
                 WHERE cd.periodo_id <> g.periodo_id'
            );
            if (!$updateOk) {
                throw new RuntimeException('No se pudo ejecutar la alineacion de periodos en cargas docentes.');
            }

            $totalAlineadas = (int)$link->affected_rows;
            $link->commit();
        } catch (Throwable $e) {
            try {
                $link->rollback();
            } catch (Throwable $ignored) {
            }
            header('Location: ' . $redirectPath . '?err=' . urlencode('No se pudo alinear periodos de cargas: ' . $e->getMessage()));
            exit;
        }

        $mensaje = ($totalAlineadas > 0)
            ? ('Se alinearon ' . $totalAlineadas . ' cargas docentes con el periodo de su grupo')
            : 'No se detectaron cargas docentes con periodo desfasado';

        header('Location: ' . $redirectPath . '?ok=' . urlencode($mensaje));
        exit;
    }

    header('Location: ' . $redirectPath . '?err=' . urlencode('Accion no reconocida'));
    exit;
}

$stats = [
    'asignaturas_sisemss' => 0,
    'equivalencias_activas' => 0,
    'cargas_activas' => 0,
    'grupos_con_carga' => 0,
];

$asignaturasSisemss = [];
$materiasLocales = [];
$equivalenciasMaterias = [];
$equivalenciasActivas = [];
$docentes = [];
$periodosLocales = [];
$grupos = [];
$cargasActivas = [];
$equivalenciasMostradas = 0;
$cargasMostradas = 0;
$totalDesfacesPeriodo = 0;
$desfacesPeriodo = [];

if ($operationsEnabled) {
    $statsResult = $link->query(
        'SELECT
            (SELECT COUNT(DISTINCT nombre_asignatura) FROM sisemss_calificaciones) AS asignaturas_sisemss,
            (SELECT COUNT(*) FROM sisemss_materias_equivalencia WHERE activa = 1) AS equivalencias_activas,
            (SELECT COUNT(*) FROM cargas_docentes WHERE estatus = "ACTIVA") AS cargas_activas,
            (SELECT COUNT(DISTINCT grupo_id) FROM cargas_docentes WHERE estatus = "ACTIVA") AS grupos_con_carga'
    );

    if ($statsResult) {
        $row = $statsResult->fetch_assoc();
        if (is_array($row)) {
            $stats = [
                'asignaturas_sisemss' => (int)($row['asignaturas_sisemss'] ?? 0),
                'equivalencias_activas' => (int)($row['equivalencias_activas'] ?? 0),
                'cargas_activas' => (int)($row['cargas_activas'] ?? 0),
                'grupos_con_carga' => (int)($row['grupos_con_carga'] ?? 0),
            ];
        }
    }

    $asignaturasResult = $link->query(
        'SELECT DISTINCT nombre_asignatura
         FROM sisemss_calificaciones
         WHERE TRIM(nombre_asignatura) <> ""
         ORDER BY nombre_asignatura ASC'
    );
    if ($asignaturasResult) {
        while ($row = $asignaturasResult->fetch_assoc()) {
            $value = trim((string)($row['nombre_asignatura'] ?? ''));
            if ($value !== '') {
                $asignaturasSisemss[] = $value;
            }
        }
    }

    $materiasLocalesResult = $link->query(
        'SELECT id, clave, nombre, activa
         FROM materias
         ORDER BY nombre ASC
         LIMIT 2000'
    );
    if ($materiasLocalesResult) {
        while ($row = $materiasLocalesResult->fetch_assoc()) {
            if (is_array($row)) {
                $materiasLocales[] = $row;
            }
        }
    }

    $equivalenciasActivasResult = $link->query(
        'SELECT
            sme.id,
            sme.nombre_asignatura_sisemss,
            sme.activa,
            m.id AS materia_id_local,
            m.clave AS materia_clave_local,
            m.nombre AS materia_nombre_local,
            m.horas_semana,
            m.activa AS materia_activa
         FROM sisemss_materias_equivalencia sme
         INNER JOIN materias m ON m.id = sme.materia_id_local
         WHERE sme.activa = 1 AND m.activa = 1
         ORDER BY sme.nombre_asignatura_sisemss ASC
         LIMIT 2000'
    );
    if ($equivalenciasActivasResult) {
        while ($row = $equivalenciasActivasResult->fetch_assoc()) {
            if (is_array($row)) {
                $equivalenciasActivas[] = $row;
            }
        }
    }

    $equivWhere = [];
    if ($equivEstado === 'ACTIVAS') {
        $equivWhere[] = 'sme.activa = 1';
    } elseif ($equivEstado === 'INACTIVAS') {
        $equivWhere[] = 'sme.activa = 0';
    }

    if ($equivSearch !== '') {
        $searchLike = '%' . $link->real_escape_string($equivSearch) . '%';
        $equivWhere[] = '(sme.nombre_asignatura_sisemss LIKE "' . $searchLike . '" OR m.clave LIKE "' . $searchLike . '" OR m.nombre LIKE "' . $searchLike . '")';
    }

    $equivWhereSql = ($equivWhere === []) ? '' : (' WHERE ' . implode(' AND ', $equivWhere));

    $equivalenciasResult = $link->query(
        'SELECT
            sme.id,
            sme.nombre_asignatura_sisemss,
            sme.activa,
            m.id AS materia_id_local,
            m.clave AS materia_clave_local,
            m.nombre AS materia_nombre_local,
            m.horas_semana,
            m.activa AS materia_activa,
            sme.created_at
         FROM sisemss_materias_equivalencia sme
         INNER JOIN materias m ON m.id = sme.materia_id_local'
         . $equivWhereSql . '
         ORDER BY sme.id DESC
         LIMIT ' . $equivLimit
    );
    if ($equivalenciasResult) {
        while ($row = $equivalenciasResult->fetch_assoc()) {
            if (is_array($row)) {
                $equivalenciasMaterias[] = $row;
            }
        }
    }
    $equivalenciasMostradas = count($equivalenciasMaterias);

    $docentesResult = $link->query(
        'SELECT
            d.id,
            d.numero_empleado,
            p.nombre,
            p.apellido_paterno,
            p.apellido_materno
         FROM docentes d
         INNER JOIN personas p ON p.id = d.persona_id
         WHERE d.activo = 1
         ORDER BY p.apellido_paterno ASC, p.apellido_materno ASC, p.nombre ASC
         LIMIT 1200'
    );
    if ($docentesResult) {
        while ($row = $docentesResult->fetch_assoc()) {
            if (is_array($row)) {
                $docentes[] = $row;
            }
        }
    }

    $periodosResult = $link->query(
        'SELECT id, clave, nombre, estado, fecha_inicio
         FROM periodos_escolares
         ORDER BY fecha_inicio DESC, id DESC
         LIMIT 300'
    );
    if ($periodosResult) {
        while ($row = $periodosResult->fetch_assoc()) {
            if (is_array($row)) {
                $periodosLocales[] = $row;
            }
        }
    }

    if ($cargaPeriodoIdFilter > 0) {
        $periodoFiltradoExiste = false;
        foreach ($periodosLocales as $periodoLocal) {
            if ((int)($periodoLocal['id'] ?? 0) === $cargaPeriodoIdFilter) {
                $periodoFiltradoExiste = true;
                break;
            }
        }

        if (!$periodoFiltradoExiste) {
            $cargaPeriodoIdFilter = 0;
        }
    }

    $gruposResult = $link->query(
        'SELECT
            g.id,
            g.periodo_id,
            g.semestre,
            g.grupo,
            g.turno,
            c.clave AS carrera_clave,
            c.nombre AS carrera_nombre,
            pe.clave AS periodo_clave,
            pe.nombre AS periodo_nombre
         FROM grupos g
         INNER JOIN carreras c ON c.id = g.carrera_id
         INNER JOIN periodos_escolares pe ON pe.id = g.periodo_id
         WHERE g.estatus = "ACTIVO"
         ORDER BY pe.fecha_inicio DESC, c.nombre ASC, g.semestre ASC, g.grupo ASC
         LIMIT 2000'
    );
    if ($gruposResult) {
        while ($row = $gruposResult->fetch_assoc()) {
            if (is_array($row)) {
                $grupos[] = $row;
            }
        }
    }

    if ($cargaGrupoIdFilter > 0) {
        $grupoFiltradoExiste = false;
        foreach ($grupos as $grupoFiltro) {
            if ((int)($grupoFiltro['id'] ?? 0) === $cargaGrupoIdFilter) {
                $grupoFiltradoExiste = true;
                break;
            }
        }

        if (!$grupoFiltradoExiste) {
            $cargaGrupoIdFilter = 0;
        }
    }

    $cargasWhere = [];
    if ($cargaEstado === 'ACTIVA') {
        $cargasWhere[] = 'cd.estatus = "ACTIVA"';
    } elseif ($cargaEstado === 'CANCELADA') {
        $cargasWhere[] = 'cd.estatus = "CANCELADA"';
    }

    if ($cargaPeriodoIdFilter > 0) {
        $cargasWhere[] = 'cd.periodo_id = ' . $cargaPeriodoIdFilter;
    }

    if ($cargaDocenteIdFilter > 0) {
        $cargasWhere[] = 'cd.docente_id = ' . $cargaDocenteIdFilter;
    }

    if ($cargaGrupoIdFilter > 0) {
        $cargasWhere[] = 'cd.grupo_id = ' . $cargaGrupoIdFilter;
    }

    if ($cargaSearch !== '') {
        $cargaLike = '%' . $link->real_escape_string($cargaSearch) . '%';
        $cargasWhere[] = '(
            p_doc.nombre LIKE "' . $cargaLike . '"
            OR p_doc.apellido_paterno LIKE "' . $cargaLike . '"
            OR p_doc.apellido_materno LIKE "' . $cargaLike . '"
            OR d.numero_empleado LIKE "' . $cargaLike . '"
            OR m.clave LIKE "' . $cargaLike . '"
            OR m.nombre LIKE "' . $cargaLike . '"
            OR c.clave LIKE "' . $cargaLike . '"
            OR c.nombre LIKE "' . $cargaLike . '"
            OR smx.nombre_asignatura_sisemss LIKE "' . $cargaLike . '"
        )';
    }

    $cargasWhereSql = ($cargasWhere === []) ? '' : (' WHERE ' . implode(' AND ', $cargasWhere));

    $cargasActivasResult = $link->query(
        'SELECT
            cd.id,
            cd.horas_asignadas,
            cd.created_at,
            cd.estatus,
            cd.periodo_id,
            d.id AS docente_id,
            d.numero_empleado,
            p_doc.nombre,
            p_doc.apellido_paterno,
            p_doc.apellido_materno,
            m.id AS materia_id,
            m.clave AS materia_clave,
            m.nombre AS materia_nombre,
            smx.nombre_asignatura_sisemss,
            g.id AS grupo_id,
            g.semestre,
            g.grupo,
            g.turno,
            c.clave AS carrera_clave,
            pe.clave AS periodo_clave
         FROM cargas_docentes cd
         INNER JOIN docentes d ON d.id = cd.docente_id
         INNER JOIN personas p_doc ON p_doc.id = d.persona_id
         INNER JOIN materias m ON m.id = cd.materia_id
         INNER JOIN grupos g ON g.id = cd.grupo_id
         INNER JOIN carreras c ON c.id = g.carrera_id
         INNER JOIN periodos_escolares pe ON pe.id = cd.periodo_id
         LEFT JOIN (
            SELECT materia_id_local, MIN(nombre_asignatura_sisemss) AS nombre_asignatura_sisemss
            FROM sisemss_materias_equivalencia
            WHERE activa = 1
            GROUP BY materia_id_local
         ) smx ON smx.materia_id_local = m.id'
         . $cargasWhereSql . '
         ORDER BY cd.id DESC
         LIMIT ' . $cargaLimit
    );
    if ($cargasActivasResult) {
        while ($row = $cargasActivasResult->fetch_assoc()) {
            if (is_array($row)) {
                $cargasActivas[] = $row;
            }
        }
    }
    $cargasMostradas = count($cargasActivas);

    $desfacesCountResult = $link->query(
        'SELECT COUNT(*) AS total
         FROM cargas_docentes cd
         INNER JOIN grupos g ON g.id = cd.grupo_id
         WHERE cd.periodo_id <> g.periodo_id'
    );
    if ($desfacesCountResult) {
        $desfacesCountRow = $desfacesCountResult->fetch_assoc();
        if (is_array($desfacesCountRow)) {
            $totalDesfacesPeriodo = (int)($desfacesCountRow['total'] ?? 0);
        }
    }

    if ($totalDesfacesPeriodo > 0) {
        $desfacesResult = $link->query(
            'SELECT
                cd.id,
                cd.estatus,
                cd.periodo_id AS periodo_carga_id,
                g.periodo_id AS periodo_grupo_id,
                pe_carga.clave AS periodo_carga_clave,
                pe_grupo.clave AS periodo_grupo_clave,
                d.numero_empleado,
                p_doc.nombre,
                p_doc.apellido_paterno,
                p_doc.apellido_materno,
                m.clave AS materia_clave,
                m.nombre AS materia_nombre,
                g.semestre,
                g.grupo,
                g.turno,
                c.clave AS carrera_clave
             FROM cargas_docentes cd
             INNER JOIN grupos g ON g.id = cd.grupo_id
             LEFT JOIN periodos_escolares pe_carga ON pe_carga.id = cd.periodo_id
             LEFT JOIN periodos_escolares pe_grupo ON pe_grupo.id = g.periodo_id
             LEFT JOIN docentes d ON d.id = cd.docente_id
             LEFT JOIN personas p_doc ON p_doc.id = d.persona_id
             LEFT JOIN materias m ON m.id = cd.materia_id
             LEFT JOIN carreras c ON c.id = g.carrera_id
             WHERE cd.periodo_id <> g.periodo_id
             ORDER BY cd.id DESC
             LIMIT 200'
        );
        if ($desfacesResult) {
            while ($row = $desfacesResult->fetch_assoc()) {
                if (is_array($row)) {
                    $desfacesPeriodo[] = $row;
                }
            }
        }
    }
}

$buildPersonName = static function (array $row): string {
    return trim(implode(' ', array_filter([
        (string)($row['nombre'] ?? ''),
        (string)($row['apellido_paterno'] ?? ''),
        (string)($row['apellido_materno'] ?? ''),
    ])));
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

<div class="row g-3 mb-3">
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Asignaturas en SISEMSS</p>
            <p class="metric-value"><?php echo $stats['asignaturas_sisemss']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Materias mapeadas</p>
            <p class="metric-value"><?php echo $stats['equivalencias_activas']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Cargas docentes activas</p>
            <p class="metric-value"><?php echo $stats['cargas_activas']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Grupos con carga</p>
            <p class="metric-value"><?php echo $stats['grupos_con_carga']; ?></p>
        </div>
    </div>
</div>

<?php if ($operationsEnabled): ?>
    <div class="card card-institucional mb-3 reveal">
        <div class="card-header">Integridad de periodos en cargas docentes</div>
        <div class="card-body">
            <?php if ($totalDesfacesPeriodo === 0): ?>
                <p class="mb-0 text-success">No hay cargas docentes con periodo desfasado contra su grupo.</p>
            <?php else: ?>
                <p class="mb-2 text-warning">
                    Se detectaron <strong><?php echo $totalDesfacesPeriodo; ?></strong> cargas con periodo distinto al periodo del grupo.
                </p>
                <form method="POST" class="d-flex flex-wrap gap-2" onsubmit="return confirm('Se corregiran los periodos de cargas desfasadas para que coincidan con su grupo. Deseas continuar?');">
                    <input type="hidden" name="action" value="alinear_periodos_cargas_docentes">
                    <button class="btn btn-outline-warning" type="submit">Corregir desfaces ahora</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php if ($operationsEnabled && $totalDesfacesPeriodo > 0): ?>
    <div class="card card-institucional mb-3 reveal">
        <div class="card-header">Vista previa de cargas desfasadas (maximo 200)</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-institucional mb-0">
                    <thead>
                        <tr>
                            <th>Docente</th>
                            <th>Materia</th>
                            <th>Grupo</th>
                            <th>Periodo carga</th>
                            <th>Periodo grupo</th>
                            <th>Estatus</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($desfacesPeriodo as $desface): ?>
                            <?php
                                $docenteNombre = $buildPersonName($desface);
                                if ($docenteNombre === '') {
                                    $docenteNombre = 'Docente sin datos';
                                }
                                $numeroEmpleado = trim((string)($desface['numero_empleado'] ?? ''));
                                if ($numeroEmpleado !== '') {
                                    $docenteNombre .= ' | ' . $numeroEmpleado;
                                }

                                $materiaClave = trim((string)($desface['materia_clave'] ?? ''));
                                $materiaNombre = trim((string)($desface['materia_nombre'] ?? ''));
                                $materiaLabel = trim($materiaClave . ' - ' . $materiaNombre, ' -');
                                if ($materiaLabel === '') {
                                    $materiaLabel = 'Materia sin datos';
                                }

                                $grupoLabel = (string)($desface['semestre'] ?? '')
                                    . (string)($desface['grupo'] ?? '')
                                    . ' | '
                                    . (string)($desface['turno'] ?? '')
                                    . ' | '
                                    . (string)($desface['carrera_clave'] ?? '');

                                $periodoCarga = trim((string)($desface['periodo_carga_clave'] ?? ''));
                                if ($periodoCarga === '') {
                                    $periodoCarga = 'ID ' . (string)($desface['periodo_carga_id'] ?? 'NA');
                                }

                                $periodoGrupo = trim((string)($desface['periodo_grupo_clave'] ?? ''));
                                if ($periodoGrupo === '') {
                                    $periodoGrupo = 'ID ' . (string)($desface['periodo_grupo_id'] ?? 'NA');
                                }
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars($docenteNombre); ?></td>
                                <td><?php echo htmlspecialchars($materiaLabel); ?></td>
                                <td><?php echo htmlspecialchars($grupoLabel); ?></td>
                                <td><?php echo htmlspecialchars($periodoCarga); ?></td>
                                <td><?php echo htmlspecialchars($periodoGrupo); ?></td>
                                <td><?php echo htmlspecialchars((string)($desface['estatus'] ?? '')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ($operationsEnabled): ?>
    <div class="row g-3 mb-3">
        <div class="col-12 col-xl-5 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Crear materia local desde asignatura SISEMSS</div>
                <div class="card-body">
                    <form class="row g-2" method="POST">
                        <input type="hidden" name="action" value="crear_materia_desde_sisemss">
                        <div class="col-12">
                            <label class="form-label">Asignatura detectada en Excel SISEMSS</label>
                            <select class="form-select" name="asignatura_sisemss" id="asignatura_sisemss" <?php echo ($asignaturasSisemss === []) ? 'disabled' : 'required'; ?>>
                                <option value="">Selecciona asignatura</option>
                                <?php foreach ($asignaturasSisemss as $asignatura): ?>
                                    <option value="<?php echo htmlspecialchars($asignatura); ?>"><?php echo htmlspecialchars($asignatura); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($asignaturasSisemss === []): ?>
                                <small class="text-muted">Primero importa un archivo en Integracion SISEMSS para obtener asignaturas.</small>
                            <?php endif; ?>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Clave local</label>
                            <input class="form-control" type="text" name="clave_materia" maxlength="30" placeholder="MAT-RED1" required>
                        </div>
                        <div class="col-12 col-md-8">
                            <label class="form-label">Nombre local</label>
                            <input class="form-control" type="text" name="nombre_materia" id="nombre_materia" maxlength="150" placeholder="Nombre materia local" required>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Horas por semana</label>
                            <input class="form-control" type="number" name="horas_semana" min="1" max="20" value="5" required>
                        </div>
                        <div class="col-12 col-md-8">
                            <label class="form-label">Descripcion (opcional)</label>
                            <input class="form-control" type="text" name="descripcion_materia" maxlength="255" placeholder="Opcional">
                        </div>
                        <div class="col-12">
                            <button class="btn btn-brand w-100" type="submit" <?php echo ($asignaturasSisemss === []) ? 'disabled' : ''; ?>>
                                Crear y mapear materia
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-7 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Asignar docente a materia SISEMSS, periodo y grupo local</div>
                <div class="card-body">
                    <form class="row g-2" method="POST">
                        <input type="hidden" name="action" value="asignar_docente_materia">
                        <div class="col-12 col-md-6">
                            <label class="form-label">Materia (solo desde SISEMSS mapeado)</label>
                            <select class="form-select" name="equivalencia_materia_id" <?php echo ($equivalenciasActivas === []) ? 'disabled' : 'required'; ?>>
                                <option value="">Selecciona materia mapeada</option>
                                <?php foreach ($equivalenciasActivas as $equivalencia): ?>
                                    <?php
                                        $labelMateria = (string)$equivalencia['nombre_asignatura_sisemss']
                                            . ' -> '
                                            . (string)$equivalencia['materia_clave_local']
                                            . ' - '
                                            . (string)$equivalencia['materia_nombre_local'];
                                    ?>
                                    <option value="<?php echo (int)$equivalencia['id']; ?>"><?php echo htmlspecialchars($labelMateria); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label">Docente</label>
                            <select class="form-select" name="docente_id" <?php echo ($docentes === []) ? 'disabled' : 'required'; ?>>
                                <option value="">Selecciona docente</option>
                                <?php foreach ($docentes as $docente): ?>
                                    <?php
                                        $docenteNombre = $buildPersonName($docente);
                                        $docenteLabel = $docenteNombre . ' | ' . (string)$docente['numero_empleado'];
                                    ?>
                                    <option value="<?php echo (int)$docente['id']; ?>"><?php echo htmlspecialchars($docenteLabel); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Periodo escolar</label>
                            <select class="form-select" name="periodo_id" <?php echo ($periodosLocales === []) ? 'disabled' : 'required'; ?>>
                                <option value="">Selecciona periodo</option>
                                <?php foreach ($periodosLocales as $periodo): ?>
                                    <?php
                                        $periodoLabel = (string)$periodo['clave']
                                            . ' - '
                                            . (string)$periodo['nombre']
                                            . ' (' . (string)$periodo['estado'] . ')';
                                    ?>
                                    <option value="<?php echo (int)$periodo['id']; ?>" <?php echo $periodoVigenteId === (int)$periodo['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($periodoLabel); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-5">
                            <label class="form-label">Grupo local</label>
                            <select class="form-select" name="grupo_id" <?php echo ($grupos === []) ? 'disabled' : 'required'; ?>>
                                <option value="">Selecciona grupo</option>
                                <?php foreach ($grupos as $grupo): ?>
                                    <?php
                                        $grupoLabel = (string)$grupo['semestre']
                                            . (string)$grupo['grupo']
                                            . ' | '
                                            . (string)$grupo['carrera_clave']
                                            . ' - '
                                            . (string)$grupo['carrera_nombre']
                                            . ' | '
                                            . (string)$grupo['periodo_clave'];
                                    ?>
                                    <option value="<?php echo (int)$grupo['id']; ?>"><?php echo htmlspecialchars($grupoLabel); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <small class="text-muted">La administracion de grupos se realiza en el modulo Escolares.</small>
                        </div>
                        <div class="col-12 col-md-3">
                            <label class="form-label">Horas asignadas (opcional)</label>
                            <input class="form-control" type="number" name="horas_asignadas" min="1" max="20" placeholder="Ej. 5">
                        </div>
                        <div class="col-12 d-flex gap-2">
                            <button
                                class="btn btn-brand w-100"
                                type="submit"
                                <?php echo ($equivalenciasActivas === [] || $docentes === [] || $periodosLocales === [] || $grupos === []) ? 'disabled' : ''; ?>
                            >
                                Asignar docente
                            </button>
                            <a class="btn btn-outline-brand" href="/dev/modulos/escolares/index.php">Grupos</a>
                            <a class="btn btn-outline-brand" href="/dev/modulos/administracion/sisemss.php">SISEMSS</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="card card-institucional mb-3 reveal">
        <div class="card-header">Equivalencias de materias SISEMSS -> local</div>
        <div class="card-body">
            <form class="row g-2 align-items-end mb-2" method="GET">
                <input type="hidden" name="cg_q" value="<?php echo htmlspecialchars($cargaSearch); ?>">
                <input type="hidden" name="cg_estado" value="<?php echo htmlspecialchars($cargaEstado); ?>">
                <input type="hidden" name="cg_limit" value="<?php echo $cargaLimit; ?>">
                <input type="hidden" name="cg_periodo_id" value="<?php echo $cargaPeriodoIdFilter; ?>">
                <input type="hidden" name="cg_docente_id" value="<?php echo $cargaDocenteIdFilter; ?>">
                <input type="hidden" name="cg_grupo_id" value="<?php echo $cargaGrupoIdFilter; ?>">

                <div class="col-12 col-lg-5">
                    <label class="form-label">Buscar equivalencia</label>
                    <input class="form-control" type="text" name="eq_q" placeholder="Asignatura SISEMSS o materia local" value="<?php echo htmlspecialchars($equivSearch); ?>">
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <label class="form-label">Estado</label>
                    <select class="form-select" name="eq_estado">
                        <option value="TODAS" <?php echo $equivEstado === 'TODAS' ? 'selected' : ''; ?>>Todas</option>
                        <option value="ACTIVAS" <?php echo $equivEstado === 'ACTIVAS' ? 'selected' : ''; ?>>Activas</option>
                        <option value="INACTIVAS" <?php echo $equivEstado === 'INACTIVAS' ? 'selected' : ''; ?>>Inactivas</option>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <label class="form-label">Mostrar</label>
                    <select class="form-select" name="eq_limit">
                        <?php foreach ($equivLimitOptions as $opt): ?>
                            <option value="<?php echo $opt; ?>" <?php echo $opt === $equivLimit ? 'selected' : ''; ?>><?php echo $opt; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-md-6 col-lg-3 d-grid">
                    <button class="btn btn-brand" type="submit">Aplicar filtros</button>
                </div>
            </form>

            <p class="text-muted small mb-2">Mostrando <?php echo $equivalenciasMostradas; ?> equivalencias (ordenadas por mas reciente).</p>

            <div class="table-responsive">
                <table class="table table-institucional mb-0">
                    <thead>
                        <tr>
                            <th>Asignatura SISEMSS</th>
                            <th>Materia local</th>
                            <th>Horas</th>
                            <th>Estado</th>
                            <th>Gestion</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($equivalenciasMaterias === []): ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted py-3">Sin equivalencias de materias con el filtro actual</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($equivalenciasMaterias as $equivalencia): ?>
                                <?php
                                    $equivalenciaActiva = ((int)($equivalencia['activa'] ?? 0) === 1);
                                    $materiaActiva = ((int)($equivalencia['materia_activa'] ?? 0) === 1);
                                    $estadoLabel = $equivalenciaActiva ? 'ACTIVA' : 'INACTIVA';
                                    if (!$materiaActiva) {
                                        $estadoLabel .= ' (MATERIA LOCAL INACTIVA)';
                                    }
                                    $claseEstado = $equivalenciaActiva ? 'success' : 'danger';
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars((string)$equivalencia['nombre_asignatura_sisemss']); ?></td>
                                    <td>
                                        <?php
                                            echo htmlspecialchars(
                                                (string)$equivalencia['materia_clave_local']
                                                . ' - '
                                                . (string)$equivalencia['materia_nombre_local']
                                            );
                                        ?>
                                    </td>
                                    <td><?php echo (int)($equivalencia['horas_semana'] ?? 0); ?></td>
                                    <td>
                                        <span class="status-pill <?php echo $claseEstado; ?>">
                                            <?php echo htmlspecialchars($estadoLabel); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="d-flex flex-wrap gap-1 mb-1">
                                            <form method="POST" class="d-inline">
                                                <input type="hidden" name="action" value="cambiar_estado_equivalencia_materia">
                                                <input type="hidden" name="equivalencia_id" value="<?php echo (int)$equivalencia['id']; ?>">
                                                <input type="hidden" name="nuevo_estado" value="<?php echo $equivalenciaActiva ? '0' : '1'; ?>">
                                                <button class="btn btn-sm <?php echo $equivalenciaActiva ? 'btn-outline-danger' : 'btn-outline-success'; ?>" type="submit">
                                                    <?php echo $equivalenciaActiva ? 'Desactivar' : 'Activar'; ?>
                                                </button>
                                            </form>

                                            <form method="POST" class="d-inline" onsubmit="return confirm('Se eliminara la equivalencia seleccionada. Deseas continuar?');">
                                                <input type="hidden" name="action" value="eliminar_equivalencia_materia">
                                                <input type="hidden" name="equivalencia_id" value="<?php echo (int)$equivalencia['id']; ?>">
                                                <button class="btn btn-sm btn-outline-danger" type="submit">Eliminar</button>
                                            </form>
                                        </div>

                                        <details>
                                            <summary class="small text-muted" style="cursor:pointer;">Editar equivalencia</summary>
                                            <form method="POST" class="row g-1 mt-1">
                                                <input type="hidden" name="action" value="editar_equivalencia_materia">
                                                <input type="hidden" name="equivalencia_id" value="<?php echo (int)$equivalencia['id']; ?>">

                                                <div class="col-12">
                                                    <input class="form-control form-control-sm" type="text" name="nombre_asignatura_sisemss_edit" maxlength="190" value="<?php echo htmlspecialchars((string)$equivalencia['nombre_asignatura_sisemss']); ?>" required>
                                                </div>
                                                <div class="col-12">
                                                    <select class="form-select form-select-sm" name="materia_id_local_edit" required>
                                                        <?php foreach ($materiasLocales as $materiaLocal): ?>
                                                            <?php
                                                                $materiaLocalId = (int)($materiaLocal['id'] ?? 0);
                                                                $materiaLocalLabel = trim((string)($materiaLocal['clave'] ?? '') . ' - ' . (string)($materiaLocal['nombre'] ?? 'Materia'));
                                                            ?>
                                                            <option value="<?php echo $materiaLocalId; ?>" <?php echo $materiaLocalId === (int)$equivalencia['materia_id_local'] ? 'selected' : ''; ?>>
                                                                <?php echo htmlspecialchars($materiaLocalLabel); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                                <div class="col-8">
                                                    <select class="form-select form-select-sm" name="activa_edit">
                                                        <option value="1" <?php echo $equivalenciaActiva ? 'selected' : ''; ?>>Activa</option>
                                                        <option value="0" <?php echo !$equivalenciaActiva ? 'selected' : ''; ?>>Inactiva</option>
                                                    </select>
                                                </div>
                                                <div class="col-4 d-grid">
                                                    <button class="btn btn-sm btn-brand" type="submit">Guardar</button>
                                                </div>
                                            </form>
                                        </details>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card card-institucional mb-3 reveal">
        <div class="card-header">Cargas docentes por grupo y materia (gestionable)</div>
        <div class="card-body">
            <form class="row g-2 align-items-end mb-2" method="GET">
                <input type="hidden" name="eq_q" value="<?php echo htmlspecialchars($equivSearch); ?>">
                <input type="hidden" name="eq_estado" value="<?php echo htmlspecialchars($equivEstado); ?>">
                <input type="hidden" name="eq_limit" value="<?php echo $equivLimit; ?>">

                <div class="col-12 col-lg-4">
                    <label class="form-label">Buscar carga</label>
                    <input class="form-control" type="text" name="cg_q" placeholder="Docente, materia, carrera, origen SISEMSS" value="<?php echo htmlspecialchars($cargaSearch); ?>">
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <label class="form-label">Estado</label>
                    <select class="form-select" name="cg_estado">
                        <option value="ACTIVA" <?php echo $cargaEstado === 'ACTIVA' ? 'selected' : ''; ?>>Activa</option>
                        <option value="CANCELADA" <?php echo $cargaEstado === 'CANCELADA' ? 'selected' : ''; ?>>Cancelada</option>
                        <option value="TODAS" <?php echo $cargaEstado === 'TODAS' ? 'selected' : ''; ?>>Todas</option>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <label class="form-label">Periodo</label>
                    <select class="form-select" name="cg_periodo_id">
                        <option value="0">Todos</option>
                        <?php foreach ($periodosLocales as $periodo): ?>
                            <?php $periodoIdOpt = (int)($periodo['id'] ?? 0); ?>
                            <option value="<?php echo $periodoIdOpt; ?>" <?php echo $periodoIdOpt === $cargaPeriodoIdFilter ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars((string)$periodo['clave']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <label class="form-label">Docente</label>
                    <select class="form-select" name="cg_docente_id">
                        <option value="0">Todos</option>
                        <?php foreach ($docentes as $docente): ?>
                            <?php
                                $docenteIdOpt = (int)($docente['id'] ?? 0);
                                $docenteLabelOpt = $buildPersonName($docente) . ' | ' . (string)($docente['numero_empleado'] ?? '');
                            ?>
                            <option value="<?php echo $docenteIdOpt; ?>" <?php echo $docenteIdOpt === $cargaDocenteIdFilter ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($docenteLabelOpt); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <label class="form-label">Grupo</label>
                    <select class="form-select" name="cg_grupo_id">
                        <option value="0">Todos</option>
                        <?php foreach ($grupos as $grupo): ?>
                            <?php
                                $grupoIdOpt = (int)($grupo['id'] ?? 0);
                                $grupoLabelOpt = (string)($grupo['semestre'] ?? '')
                                    . (string)($grupo['grupo'] ?? '')
                                    . ' | '
                                    . (string)($grupo['carrera_clave'] ?? '')
                                    . ' | '
                                    . (string)($grupo['periodo_clave'] ?? '');
                            ?>
                            <option value="<?php echo $grupoIdOpt; ?>" <?php echo $grupoIdOpt === $cargaGrupoIdFilter ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($grupoLabelOpt); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <label class="form-label">Mostrar</label>
                    <select class="form-select" name="cg_limit">
                        <?php foreach ($cargaLimitOptions as $opt): ?>
                            <option value="<?php echo $opt; ?>" <?php echo $opt === $cargaLimit ? 'selected' : ''; ?>><?php echo $opt; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-lg-2 d-grid">
                    <button class="btn btn-brand" type="submit">Aplicar</button>
                </div>
            </form>

            <p class="text-muted small mb-2">Mostrando <?php echo $cargasMostradas; ?> cargas (ordenadas por mas reciente).</p>

            <div class="table-responsive">
                <table class="table table-institucional mb-0">
                    <thead>
                        <tr>
                            <th>Docente</th>
                            <th>Materia local</th>
                            <th>Origen SISEMSS</th>
                            <th>Grupo</th>
                            <th>Periodo</th>
                            <th>Horas</th>
                            <th>Estatus</th>
                            <th>Gestion</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($cargasActivas === []): ?>
                            <tr>
                                <td colspan="8" class="text-center text-muted py-3">Sin cargas docentes con el filtro actual</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($cargasActivas as $carga): ?>
                                <?php
                                    $docenteNombre = $buildPersonName($carga);
                                    $docenteLabel = $docenteNombre . ' | ' . (string)$carga['numero_empleado'];
                                    $materiaLabel = (string)$carga['materia_clave'] . ' - ' . (string)$carga['materia_nombre'];
                                    $grupoLabel = (string)$carga['semestre']
                                        . (string)$carga['grupo']
                                        . ' | '
                                        . (string)$carga['turno']
                                        . ' | '
                                        . (string)$carga['carrera_clave'];
                                    $origenSisemss = trim((string)($carga['nombre_asignatura_sisemss'] ?? ''));
                                    if ($origenSisemss === '') {
                                        $origenSisemss = 'Sin mapeo SISEMSS activo';
                                    }
                                    $estatusCarga = strtoupper(trim((string)($carga['estatus'] ?? 'ACTIVA')));
                                    $estatusClase = ($estatusCarga === 'ACTIVA') ? 'success' : 'warning';
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($docenteLabel); ?></td>
                                    <td><?php echo htmlspecialchars($materiaLabel); ?></td>
                                    <td><?php echo htmlspecialchars($origenSisemss); ?></td>
                                    <td><?php echo htmlspecialchars($grupoLabel); ?></td>
                                    <td><?php echo htmlspecialchars((string)$carga['periodo_clave']); ?></td>
                                    <td><?php echo htmlspecialchars((string)($carga['horas_asignadas'] ?? 'NA')); ?></td>
                                    <td><span class="status-pill <?php echo $estatusClase; ?>"><?php echo htmlspecialchars($estatusCarga); ?></span></td>
                                    <td>
                                        <div class="d-flex flex-wrap gap-1 mb-1">
                                            <form method="POST" class="d-inline" onsubmit="return confirm('Se eliminara esta carga docente. Deseas continuar?');">
                                                <input type="hidden" name="action" value="eliminar_carga_docente">
                                                <input type="hidden" name="carga_docente_id" value="<?php echo (int)$carga['id']; ?>">
                                                <button class="btn btn-sm btn-outline-danger" type="submit">Eliminar</button>
                                            </form>
                                            <form method="POST" class="d-inline" onsubmit="return confirm('Se desactivara esta carga docente. Deseas continuar?');">
                                                <input type="hidden" name="action" value="desactivar_carga_docente">
                                                <input type="hidden" name="carga_docente_id" value="<?php echo (int)$carga['id']; ?>">
                                                <button class="btn btn-sm btn-outline-warning" type="submit">Desactivar</button>
                                            </form>
                                        </div>

                                        <details>
                                            <summary class="small text-muted" style="cursor:pointer;">Editar carga</summary>
                                            <form method="POST" class="row g-1 mt-1">
                                                <input type="hidden" name="action" value="editar_carga_docente">
                                                <input type="hidden" name="carga_docente_id" value="<?php echo (int)$carga['id']; ?>">

                                                <div class="col-12">
                                                    <select class="form-select form-select-sm" name="docente_id_edit" required>
                                                        <?php foreach ($docentes as $docente): ?>
                                                            <?php
                                                                $docenteIdEdit = (int)($docente['id'] ?? 0);
                                                                $docenteLabelEdit = $buildPersonName($docente) . ' | ' . (string)($docente['numero_empleado'] ?? '');
                                                            ?>
                                                            <option value="<?php echo $docenteIdEdit; ?>" <?php echo $docenteIdEdit === (int)$carga['docente_id'] ? 'selected' : ''; ?>>
                                                                <?php echo htmlspecialchars($docenteLabelEdit); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                                <div class="col-5">
                                                    <input class="form-control form-control-sm" type="number" name="horas_asignadas_edit" min="1" max="20" placeholder="Horas" value="<?php echo htmlspecialchars((string)($carga['horas_asignadas'] ?? '')); ?>">
                                                </div>
                                                <div class="col-4">
                                                    <select class="form-select form-select-sm" name="estatus_edit">
                                                        <option value="ACTIVA" <?php echo $estatusCarga === 'ACTIVA' ? 'selected' : ''; ?>>Activa</option>
                                                        <option value="CANCELADA" <?php echo $estatusCarga === 'CANCELADA' ? 'selected' : ''; ?>>Cancelada</option>
                                                    </select>
                                                </div>
                                                <div class="col-3 d-grid">
                                                    <button class="btn btn-sm btn-brand" type="submit">Guardar</button>
                                                </div>
                                            </form>
                                        </details>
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
        <div class="card-header">Navegacion de administracion</div>
        <div class="card-body">
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-outline-brand" href="/dev/modulos/administracion/index.php">Panel administracion</a>
                <a class="btn btn-outline-brand" href="/dev/modulos/escolares/index.php">Carreras y grupos</a>
                <a class="btn btn-outline-brand" href="/dev/modulos/administracion/sisemss.php">Integracion SISEMSS</a>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var asignaturaSelect = document.getElementById('asignatura_sisemss');
        var nombreMateriaInput = document.getElementById('nombre_materia');

        if (!asignaturaSelect || !nombreMateriaInput) {
            return;
        }

        asignaturaSelect.addEventListener('change', function () {
            if (nombreMateriaInput.value.trim() === '') {
                nombreMateriaInput.value = asignaturaSelect.value;
            }
        });
    });
    </script>
<?php else: ?>
    <div class="card card-institucional reveal">
        <div class="card-header">Administracion de materias</div>
        <div class="card-body">
            <p class="text-muted mb-0">
                No se pudieron habilitar operaciones de materias porque faltan tablas requeridas en la base activa.
            </p>
        </div>
    </div>
<?php endif; ?>
<?php
$contentHtml = (string)ob_get_clean();

render_app_layout([
    'pageTitle' => 'Administracion de Materias',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'administracion',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio', 'url' => '/dev/index.php'],
        ['label' => 'Administracion', 'url' => '/dev/modulos/administracion/index.php'],
        ['label' => 'Materias'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
