<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/DocentePortal.php';
require_once __DIR__ . '/../../app/Core/AppLayout.php';

auth_require_login('/dev');
auth_require_module_access('docentes', '/dev');

$currentUser = auth_current_user() ?? [
    'name' => 'Usuario',
    'role' => 'ROL',
    'is_superrole' => false,
];

$menu = auth_menu_for_user('/dev', $currentUser);
$homeUrl = auth_home_path_for_user($currentUser);
$canViewAdminReports = auth_can_access_module('administracion', $currentUser);
$canViewEeAnalysis = $canViewAdminReports;

$today = date('Y-m-d');
$selectedCargaId = (int)($_GET['carga_id'] ?? 0);
$selectedFechaRaw = trim((string)($_GET['fecha'] ?? $today));
$selectedSesionRaw = (int)($_GET['sesion'] ?? 1);

$selectedFecha = preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedFechaRaw) === 1
    ? $selectedFechaRaw
    : $today;
$selectedSesion = max(1, min(4, $selectedSesionRaw));

$okMessage = isset($_GET['ok']) ? trim((string)$_GET['ok']) : null;
$errorMessage = isset($_GET['err']) ? trim((string)$_GET['err']) : null;

$docente = docente_fetch_context($link, $currentUser);
if ((string)($currentUser['role'] ?? '') === 'DOCENTE' && is_array($docente)) {
    $canViewEeAnalysis = true;
}

$cargas = [];
$selectedCarga = null;
$alumnos = [];
$attendanceRows = [];
$tiposManual = [];
$recentIncidencias = [];
$resumenLista = [
    'faltas' => 0,
    'retardos' => 0,
    'permisos' => 0,
];

$normalizeDate = static function (string $value, string $fallback): string {
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : $fallback;
};

$normalizeSesion = static function (int $value): int {
    return max(1, min(4, $value));
};

$normalizeDateTime = static function (string $value): ?string {
    $value = trim($value);
    if ($value === '') {
        return null;
    }

    if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value) === 1) {
        return str_replace('T', ' ', $value) . ':00';
    }

    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value) === 1) {
        return $value;
    }

    return null;
};

if (is_array($docente)) {
    $docenteId = (int)($docente['docente_id'] ?? 0);
    $cargas = docente_fetch_cargas($link, $docenteId);
    docente_ensure_attendance_types($link);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = trim((string)($_POST['action'] ?? ''));
        $postCargaId = (int)($_POST['carga_id'] ?? 0);
        $postFecha = $normalizeDate(trim((string)($_POST['fecha'] ?? $today)), $today);
        $postSesion = $normalizeSesion((int)($_POST['sesion'] ?? 1));

        $redirectParams = [
            'carga_id' => $postCargaId,
            'fecha' => $postFecha,
            'sesion' => $postSesion,
        ];
        $redirectPath = '/dev/modulos/docentes/index.php?' . http_build_query($redirectParams);

        if ($action === 'guardar_lista') {
            $statuses = is_array($_POST['estatus'] ?? null) ? $_POST['estatus'] : [];
            $notes = is_array($_POST['nota'] ?? null) ? $_POST['nota'] : [];

            $result = docente_save_attendance(
                $link,
                $docente,
                $postCargaId,
                $postFecha,
                $postSesion,
                $statuses,
                $notes
            );

            $flashKey = !empty($result['ok']) ? 'ok' : 'err';
            $flashMsg = urlencode((string)($result['message'] ?? 'Operacion completada'));
            header('Location: ' . $redirectPath . '&' . $flashKey . '=' . $flashMsg);
            exit;
        }

        if ($action === 'registrar_incidencia') {
            $tipoIncidenciaId = (int)($_POST['tipo_incidencia_id'] ?? 0);
            $rawAlumnoId = trim((string)($_POST['alumno_id'] ?? ''));
            $alumnoId = ctype_digit($rawAlumnoId) ? (int)$rawAlumnoId : null;
            if ($alumnoId !== null && $alumnoId <= 0) {
                $alumnoId = null;
            }

            $fechaHora = $normalizeDateTime((string)($_POST['fecha_hora'] ?? '')) ?? date('Y-m-d H:i:s');
            $descripcion = trim((string)($_POST['descripcion'] ?? ''));
            $accionesTomadas = trim((string)($_POST['acciones_tomadas'] ?? ''));

            $result = docente_registrar_incidencia(
                $link,
                $docente,
                $postCargaId,
                $tipoIncidenciaId,
                $alumnoId,
                $fechaHora,
                $descripcion,
                $accionesTomadas
            );

            $flashKey = !empty($result['ok']) ? 'ok' : 'err';
            $flashMsg = urlencode((string)($result['message'] ?? 'Operacion completada'));
            header('Location: ' . $redirectPath . '&' . $flashKey . '=' . $flashMsg);
            exit;
        }
    }

    $cargaIds = [];
    foreach ($cargas as $cargaRow) {
        $id = (int)($cargaRow['carga_docente_id'] ?? 0);
        if ($id > 0) {
            $cargaIds[$id] = true;
        }
    }

    if ($selectedCargaId <= 0 || !isset($cargaIds[$selectedCargaId])) {
        if ($cargas !== []) {
            $selectedCargaId = (int)($cargas[0]['carga_docente_id'] ?? 0);
        }
    }

    if ($selectedCargaId > 0) {
        $selectedCarga = docente_fetch_carga_detail($link, $selectedCargaId, $docenteId);

        if (is_array($selectedCarga)) {
            $alumnos = docente_fetch_alumnos_carga($link, $selectedCargaId);
            $attendanceRows = docente_fetch_attendance_rows($link, $selectedCargaId, $selectedFecha, $selectedSesion);

            foreach ($attendanceRows as $attendanceRow) {
                $tipoCode = strtoupper((string)($attendanceRow['tipo_codigo'] ?? ''));
                if ($tipoCode === 'ASISTENCIA') {
                    $resumenLista['faltas']++;
                } elseif ($tipoCode === 'RETARDO') {
                    $resumenLista['retardos']++;
                } elseif ($tipoCode === 'PERMISO') {
                    $resumenLista['permisos']++;
                }
            }
        }
    }

    $tiposManual = docente_fetch_tipos_incidencia($link, false);
    $recentIncidencias = docente_fetch_recent_incidencias($link, $docenteId, 15);
}

$statusFromCode = static function (string $code): string {
    return match (strtoupper($code)) {
        'ASISTENCIA' => 'FALTA',
        'RETARDO' => 'RETARDO',
        'PERMISO' => 'PERMISO',
        default => 'PRESENTE',
    };
};

$statusPillClass = static function (string $status): string {
    return match ($status) {
        'CERRADA', 'PRESENTE' => 'success',
        'RETARDO', 'EN_SEGUIMIENTO', 'PERMISO' => 'warning',
        default => 'danger',
    };
};

$renderPersonLabel = static function (array $row): string {
    $fullName = docente_build_person_name($row);
    if ($fullName === '') {
        return (string)($row['no_control'] ?? 'Alumno sin nombre');
    }

    $noControl = trim((string)($row['no_control'] ?? ''));
    return $noControl === '' ? $fullName : ($noControl . ' - ' . $fullName);
};

ob_start();
?>
<?php if ($okMessage !== null && $okMessage !== ''): ?>
    <div class="alert alert-success reveal" role="alert"><?php echo htmlspecialchars($okMessage); ?></div>
<?php endif; ?>

<?php if ($errorMessage !== null && $errorMessage !== ''): ?>
    <div class="alert alert-danger reveal" role="alert"><?php echo htmlspecialchars($errorMessage); ?></div>
<?php endif; ?>

<?php if (!is_array($docente)): ?>
    <div class="card card-institucional reveal mb-3">
        <div class="card-header">Modulo Docentes</div>
        <div class="card-body">
            <p class="mb-1">Tu usuario no esta vinculado a un expediente de docente activo.</p>
            <p class="text-muted mb-0">Solicita en Administracion vincular tu usuario a una persona registrada como docente.</p>
        </div>
    </div>
<?php else: ?>
    <div class="card card-institucional reveal mb-3">
        <div class="card-body d-flex flex-wrap justify-content-between gap-2">
            <div>
                <h5 class="mb-1"><?php echo htmlspecialchars(docente_build_person_name($docente)); ?></h5>
                <p class="text-muted mb-0">
                    No. empleado: <strong><?php echo htmlspecialchars((string)($docente['numero_empleado'] ?? '')); ?></strong>
                </p>
            </div>
            <div class="text-muted small">
                <div>Pase de lista por excepcion:</div>
                <div>solo RETARDO, FALTA y PERMISO.</div>
                <div>Hasta 4 sesiones por grupo/dia.</div>
            </div>
        </div>
    </div>

    <?php if ($cargas === []): ?>
        <div class="alert alert-warning reveal" role="alert">
            No tienes cargas docentes activas. Solicita asignacion de grupo/materia para habilitar pase de lista e incidencias.
        </div>
    <?php else: ?>
        <div class="card card-institucional reveal mb-3">
            <div class="card-header">Seleccion de carga y sesion</div>
            <div class="card-body">
                <form class="row g-2 align-items-end" method="GET">
                    <div class="col-12 col-xl-6">
                        <label class="form-label">Grupo y materia asignada</label>
                        <select class="form-select" name="carga_id" required>
                            <?php foreach ($cargas as $cargaOption): ?>
                                <?php
                                $cargaOptionId = (int)($cargaOption['carga_docente_id'] ?? 0);
                                $cargaLabel = trim(
                                    (string)($cargaOption['semestre'] ?? '')
                                    . (string)($cargaOption['grupo'] ?? '')
                                    . ' | '
                                    . (string)($cargaOption['materia_nombre'] ?? '')
                                    . ' | '
                                    . (string)($cargaOption['periodo_clave'] ?? '')
                                );
                                ?>
                                <option value="<?php echo $cargaOptionId; ?>" <?php echo ($cargaOptionId === $selectedCargaId) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cargaLabel); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-6 col-xl-2">
                        <label class="form-label">Fecha</label>
                        <input class="form-control" type="date" name="fecha" value="<?php echo htmlspecialchars($selectedFecha); ?>" required>
                    </div>

                    <div class="col-6 col-xl-2">
                        <label class="form-label">Sesion</label>
                        <select class="form-select" name="sesion">
                            <?php for ($s = 1; $s <= 4; $s++): ?>
                                <option value="<?php echo $s; ?>" <?php echo ($s === $selectedSesion) ? 'selected' : ''; ?>><?php echo $s; ?>/4</option>
                            <?php endfor; ?>
                        </select>
                    </div>

                    <div class="col-12 col-xl-2 d-grid">
                        <button class="btn btn-brand" type="submit">Cargar lista</button>
                    </div>
                </form>
            </div>
        </div>

        <?php if (is_array($selectedCarga)): ?>
            <div class="row g-3 mb-3">
                <div class="col-12 col-md-4 reveal">
                    <div class="metric-card">
                        <p class="metric-label">Alumnos en grupo</p>
                        <p class="metric-value"><?php echo count($alumnos); ?></p>
                    </div>
                </div>
                <div class="col-12 col-md-4 reveal">
                    <div class="metric-card">
                        <p class="metric-label">Excepciones sesion actual</p>
                        <p class="metric-value"><?php echo count($attendanceRows); ?></p>
                    </div>
                </div>
                <div class="col-12 col-md-4 reveal">
                    <div class="metric-card">
                        <p class="metric-label">Faltas/Retardos/Permisos</p>
                        <p class="metric-value"><?php echo $resumenLista['faltas']; ?>/<?php echo $resumenLista['retardos']; ?>/<?php echo $resumenLista['permisos']; ?></p>
                    </div>
                </div>
            </div>

            <div class="card card-institucional reveal mb-3">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span>Pase de lista por excepcion</span>
                    <div class="d-flex align-items-center gap-2">
                        <a class="btn btn-outline-brand btn-sm" href="/dev/modulos/docentes/panorama.php?carga_id=<?php echo $selectedCargaId; ?>">Ver panorama</a>
                        <span class="status-pill warning">Sesion <?php echo $selectedSesion; ?>/4</span>
                    </div>
                </div>
                <div class="card-body">
                    <p class="text-muted mb-1">Se asume asistencia para todos; solo guarda retardo, falta o permiso.</p>
                    <p class="text-muted small mb-3">En celular, la nota se muestra solo cuando el estatus no es Presente.</p>

                    <form method="POST" class="attendance-form">
                        <input type="hidden" name="action" value="guardar_lista">
                        <input type="hidden" name="carga_id" value="<?php echo $selectedCargaId; ?>">
                        <input type="hidden" name="fecha" value="<?php echo htmlspecialchars($selectedFecha); ?>">
                        <input type="hidden" name="sesion" value="<?php echo $selectedSesion; ?>">

                        <div class="table-responsive">
                            <table class="table table-institucional align-middle attendance-table">
                                <thead>
                                    <tr>
                                        <th>Alumno</th>
                                        <th style="min-width: 180px;">Estatus</th>
                                        <th style="min-width: 260px;">Nota breve</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($alumnos === []): ?>
                                        <tr>
                                            <td colspan="3" class="text-center text-muted py-3">No hay alumnos inscritos en este grupo.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($alumnos as $alumno): ?>
                                            <?php
                                            $alumnoId = (int)($alumno['alumno_id'] ?? 0);
                                            $attendanceRow = $attendanceRows[$alumnoId] ?? null;
                                            $status = is_array($attendanceRow)
                                                ? $statusFromCode((string)($attendanceRow['tipo_codigo'] ?? ''))
                                                : 'PRESENTE';
                                            $nota = is_array($attendanceRow)
                                                ? (string)($attendanceRow['descripcion'] ?? '')
                                                : '';
                                            ?>
                                            <tr>
                                                <td data-label="Alumno">
                                                    <div class="fw-semibold"><?php echo htmlspecialchars(docente_build_person_name($alumno)); ?></div>
                                                    <div class="small text-muted"><?php echo htmlspecialchars((string)($alumno['no_control'] ?? '')); ?></div>
                                                </td>
                                                <td data-label="Estatus">
                                                    <select class="form-select form-select-sm attendance-status" name="estatus[<?php echo $alumnoId; ?>]" data-alumno-id="<?php echo $alumnoId; ?>">
                                                        <option value="PRESENTE" <?php echo ($status === 'PRESENTE') ? 'selected' : ''; ?>>Presente</option>
                                                        <option value="RETARDO" <?php echo ($status === 'RETARDO') ? 'selected' : ''; ?>>Retardo</option>
                                                        <option value="FALTA" <?php echo ($status === 'FALTA') ? 'selected' : ''; ?>>Falta</option>
                                                        <option value="PERMISO" <?php echo ($status === 'PERMISO') ? 'selected' : ''; ?>>Permiso</option>
                                                    </select>
                                                </td>
                                                <td data-label="Nota breve">
                                                    <div class="attendance-note-wrap" data-alumno-id="<?php echo $alumnoId; ?>">
                                                        <input
                                                            class="form-control form-control-sm attendance-note"
                                                            type="text"
                                                            name="nota[<?php echo $alumnoId; ?>]"
                                                            maxlength="255"
                                                            value="<?php echo htmlspecialchars($nota); ?>"
                                                            placeholder="Opcional: observacion breve"
                                                        >
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="d-flex flex-wrap gap-2 mt-3">
                            <button class="btn btn-brand" type="submit">Guardar pase de lista</button>
                            <span class="text-muted small align-self-center">Solo se guarda lo diferente de Presente.</span>
                        </div>
                    </form>

                    <script>
                    document.addEventListener('DOMContentLoaded', function () {
                        var attendanceForm = document.querySelector('.attendance-form');
                        if (!attendanceForm) {
                            return;
                        }

                        var syncNoteVisibility = function (selectElement) {
                            var alumnoId = selectElement.getAttribute('data-alumno-id');
                            if (!alumnoId) {
                                return;
                            }

                            var noteWrap = attendanceForm.querySelector('.attendance-note-wrap[data-alumno-id="' + alumnoId + '"]');
                            if (!noteWrap) {
                                return;
                            }

                            noteWrap.classList.toggle('is-hidden', selectElement.value === 'PRESENTE');
                        };

                        var selects = attendanceForm.querySelectorAll('.attendance-status');
                        selects.forEach(function (selectElement) {
                            syncNoteVisibility(selectElement);
                            selectElement.addEventListener('change', function () {
                                syncNoteVisibility(selectElement);
                            });
                        });
                    });
                    </script>
                </div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-12 reveal">
                    <div class="card card-institucional h-100">
                        <div class="card-header">Registrar incidencia en aula</div>
                        <div class="card-body">
                            <form method="POST" class="row g-2">
                                <input type="hidden" name="action" value="registrar_incidencia">
                                <input type="hidden" name="fecha" value="<?php echo htmlspecialchars($selectedFecha); ?>">
                                <input type="hidden" name="sesion" value="<?php echo $selectedSesion; ?>">

                                <div class="col-12">
                                    <label class="form-label">Carga</label>
                                    <select class="form-select" name="carga_id" required>
                                        <?php foreach ($cargas as $cargaOption): ?>
                                            <?php
                                            $cargaOptionId = (int)($cargaOption['carga_docente_id'] ?? 0);
                                            $cargaLabel = trim(
                                                (string)($cargaOption['semestre'] ?? '')
                                                . (string)($cargaOption['grupo'] ?? '')
                                                . ' | '
                                                . (string)($cargaOption['materia_nombre'] ?? '')
                                            );
                                            ?>
                                            <option value="<?php echo $cargaOptionId; ?>" <?php echo ($cargaOptionId === $selectedCargaId) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($cargaLabel); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-12">
                                    <label class="form-label">Alumno (opcional)</label>
                                    <select class="form-select" name="alumno_id">
                                        <option value="">Grupo completo / sin alumno</option>
                                        <?php foreach ($alumnos as $alumno): ?>
                                            <?php $alumnoId = (int)($alumno['alumno_id'] ?? 0); ?>
                                            <option value="<?php echo $alumnoId; ?>"><?php echo htmlspecialchars($renderPersonLabel($alumno)); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-12">
                                    <label class="form-label">Tipo</label>
                                    <select class="form-select" name="tipo_incidencia_id" required>
                                        <option value="">Selecciona tipo</option>
                                        <?php foreach ($tiposManual as $tipo): ?>
                                            <option value="<?php echo (int)($tipo['id'] ?? 0); ?>">
                                                <?php echo htmlspecialchars((string)($tipo['nombre'] ?? 'Tipo')); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-12">
                                    <label class="form-label">Fecha y hora</label>
                                    <input class="form-control" type="datetime-local" name="fecha_hora" value="<?php echo htmlspecialchars(date('Y-m-d\\TH:i')); ?>" required>
                                </div>

                                <div class="col-12">
                                    <label class="form-label">Descripcion</label>
                                    <textarea class="form-control" name="descripcion" rows="3" maxlength="1000" required></textarea>
                                </div>

                                <div class="col-12">
                                    <label class="form-label">Acciones tomadas (opcional)</label>
                                    <input class="form-control" type="text" name="acciones_tomadas" maxlength="255">
                                </div>

                                <div class="col-12 d-grid">
                                    <button class="btn btn-outline-brand" type="submit">Guardar incidencia</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card card-institucional reveal mb-3">
                <div class="card-header">Incidencias recientes capturadas por docente</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-institucional mb-0">
                            <thead>
                                <tr>
                                    <th>Fecha</th>
                                    <th>Grupo/Materia</th>
                                    <th>Alumno</th>
                                    <th>Tipo</th>
                                    <th>Estatus</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($recentIncidencias === []): ?>
                                    <tr><td colspan="5" class="text-center text-muted py-3">Sin incidencias registradas.</td></tr>
                <?php else: ?>
                                    <?php foreach ($recentIncidencias as $row): ?>
                                        <?php
                                        $grupoMateria = trim(
                                            (string)($row['semestre'] ?? '')
                                            . (string)($row['grupo'] ?? '')
                                            . ' | '
                                            . (string)($row['materia_nombre'] ?? 'Sin materia')
                                        );
                                        $estatus = strtoupper((string)($row['estatus'] ?? 'ABIERTA'));
                                        $alumnoLabel = $renderPersonLabel($row);
                                        ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars((string)($row['fecha_hora'] ?? '')); ?></td>
                                            <td><?php echo htmlspecialchars($grupoMateria); ?></td>
                                            <td><?php echo htmlspecialchars($alumnoLabel); ?></td>
                                            <td><?php echo htmlspecialchars((string)($row['tipo_nombre'] ?? '')); ?></td>
                                            <td><span class="status-pill <?php echo htmlspecialchars($statusPillClass($estatus)); ?>"><?php echo htmlspecialchars($estatus); ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
<?php endif; ?>

<?php if ($canViewAdminReports || $canViewEeAnalysis): ?>
    <div class="row g-3 mb-3">
        <?php if ($canViewAdminReports): ?>
            <div class="col-12 col-lg-6 reveal">
                <div class="card card-institucional h-100">
                    <div class="card-header">Reprobacion por docente</div>
                    <div class="card-body d-flex flex-column gap-2">
                        <p class="text-muted mb-2">Consulta porcentajes de reprobacion por docente con filtros por periodo, grupo, carrera y parcial.</p>
                        <a class="btn btn-brand" href="/dev/modulos/administracion/reprobadosxdocente.php">Abrir reporte</a>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="<?php echo $canViewAdminReports ? 'col-12 col-lg-6' : 'col-12'; ?> reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Analisis de eficiencia y eficacia</div>
                <div class="card-body d-flex flex-column gap-2">
                    <p class="text-muted mb-2">Visualiza tus indicadores por grupo y asignatura, con exportacion en PDF.</p>
                    <a class="btn btn-brand" href="/dev/modulos/administracion/analisisee.php">Abrir analisis EE</a>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>
<?php
$contentHtml = (string)ob_get_clean();

render_app_layout([
    'pageTitle' => 'Panel Docente',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'docentes',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio'],
        ['label' => 'Panel docente'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
