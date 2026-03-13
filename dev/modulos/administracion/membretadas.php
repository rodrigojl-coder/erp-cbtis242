<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/AppLayout.php';

auth_require_login('/dev');
auth_require_module_access('administracion', '/dev');

$currentUser = auth_current_user() ?? [
    'name' => 'Usuario',
    'role' => 'ROL',
    'is_superrole' => false,
];

$menu = auth_menu_for_user('/dev', $currentUser);
$homeUrl = auth_home_path_for_user($currentUser);
$redirectPath = '/dev/modulos/administracion/membretadas.php';
$sessionUserId = (int)($currentUser['id'] ?? 0);

$uploadsRoot = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads';
$letterheadsDir = $uploadsRoot . DIRECTORY_SEPARATOR . 'membretadas';
$publicLetterheadsPrefix = '/dev/uploads/membretadas/';

$okMessage = isset($_GET['ok']) ? trim((string)($_GET['ok'])) : null;
$errMessage = isset($_GET['err']) ? trim((string)($_GET['err'])) : null;

$schemaRequirements = [
    'membretadas' => [
        'id',
        'nombre',
        'anio',
        'orientacion',
        'archivo',
        'mime_type',
        'peso_bytes',
        'activa',
        'es_vigente',
        'creado_por_usuario_id',
        'created_at',
        'updated_at',
    ],
];

$schemaIssues = [];
foreach ($schemaRequirements as $table => $columns) {
    $tableEscaped = $link->real_escape_string($table);
    $tableResult = $link->query("SHOW TABLES LIKE '{$tableEscaped}'");
    if (!$tableResult || (int)$tableResult->num_rows === 0) {
        $schemaIssues[] = "Tabla faltante: {$table}";
        continue;
    }

    foreach ($columns as $column) {
        $columnEscaped = $link->real_escape_string($column);
        $columnResult = $link->query("SHOW COLUMNS FROM `{$table}` LIKE '{$columnEscaped}'");
        if (!$columnResult || (int)$columnResult->num_rows === 0) {
            $schemaIssues[] = "Columna faltante: {$table}.{$column}";
        }
    }
}

$operationsEnabled = ($schemaIssues === []);
if (!$operationsEnabled && $errMessage === null) {
    $errMessage = 'No se pudo habilitar el modulo de membretadas en la BD activa. Ejecuta dev/database/006_membretadas.sql. ' . implode(' | ', $schemaIssues);
}

$allowedOrientations = ['VERTICAL', 'HORIZONTAL'];
$allowedMimeToExt = [
    'image/png' => 'png',
    'image/jpeg' => 'jpg',
    'image/webp' => 'webp',
];
$maxUploadSizeBytes = 8 * 1024 * 1024;

$formatBytes = static function (int $bytes): string {
    if ($bytes < 1024) {
        return $bytes . ' B';
    }

    $units = ['KB', 'MB', 'GB'];
    $value = (float)$bytes;
    foreach ($units as $unit) {
        $value /= 1024;
        if ($value < 1024 || $unit === 'GB') {
            return number_format($value, 2) . ' ' . $unit;
        }
    }

    return number_format((float)$bytes, 2) . ' B';
};

$buildPublicImageUrl = static function (string $fileName) use ($publicLetterheadsPrefix): ?string {
    $baseName = basename(trim($fileName));
    if ($baseName === '' || $baseName === '.' || $baseName === '..') {
        return null;
    }

    return $publicLetterheadsPrefix . rawurlencode($baseName);
};

$storeUploadedFile = static function (array $filePayload) use ($allowedMimeToExt, $letterheadsDir, $maxUploadSizeBytes): array {
    $uploadError = (int)($filePayload['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($uploadError !== UPLOAD_ERR_OK) {
        $errorMap = [
            UPLOAD_ERR_INI_SIZE => 'El archivo excede el maximo permitido por PHP.',
            UPLOAD_ERR_FORM_SIZE => 'El archivo excede el limite del formulario.',
            UPLOAD_ERR_PARTIAL => 'La carga del archivo fue parcial.',
            UPLOAD_ERR_NO_FILE => 'Debes seleccionar una imagen de membretada.',
            UPLOAD_ERR_NO_TMP_DIR => 'No existe carpeta temporal para uploads.',
            UPLOAD_ERR_CANT_WRITE => 'No se pudo escribir el archivo en disco.',
            UPLOAD_ERR_EXTENSION => 'Una extension del servidor bloqueo el upload.',
        ];
        $message = $errorMap[$uploadError] ?? 'No se pudo procesar el upload de la imagen.';
        throw new RuntimeException($message);
    }

    $tmpName = (string)($filePayload['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        throw new RuntimeException('El upload no es valido o no llego al servidor.');
    }

    $fileSize = (int)($filePayload['size'] ?? 0);
    if ($fileSize <= 0) {
        throw new RuntimeException('La imagen esta vacia o no tiene tamano valido.');
    }

    if ($fileSize > $maxUploadSizeBytes) {
        throw new RuntimeException('La imagen supera el limite de 8 MB.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = strtolower((string)$finfo->file($tmpName));
    if (!isset($allowedMimeToExt[$mimeType])) {
        throw new RuntimeException('Formato de imagen no permitido. Usa PNG, JPG o WEBP.');
    }

    if (!is_dir($letterheadsDir)) {
        if (!mkdir($letterheadsDir, 0775, true) && !is_dir($letterheadsDir)) {
            throw new RuntimeException('No se pudo crear la carpeta de membretadas.');
        }
    }

    $extension = $allowedMimeToExt[$mimeType];
    $uniqueToken = bin2hex(random_bytes(8));
    $storedName = 'membrete_' . date('Ymd_His') . '_' . $uniqueToken . '.' . $extension;
    $targetPath = $letterheadsDir . DIRECTORY_SEPARATOR . $storedName;

    if (!move_uploaded_file($tmpName, $targetPath)) {
        throw new RuntimeException('No se pudo guardar la imagen en el servidor.');
    }

    return [
        'stored_name' => $storedName,
        'mime_type' => $mimeType,
        'size_bytes' => $fileSize,
    ];
};

$deleteStoredFile = static function (string $fileName) use ($letterheadsDir): void {
    $baseName = basename(trim($fileName));
    if ($baseName === '' || $baseName === '.' || $baseName === '..') {
        return;
    }

    $targetPath = $letterheadsDir . DIRECTORY_SEPARATOR . $baseName;
    if (is_file($targetPath)) {
        @unlink($targetPath);
    }
};

$redirectWith = static function (string $type, string $message) use ($redirectPath): void {
    $param = ($type === 'ok') ? 'ok' : 'err';
    header('Location: ' . $redirectPath . '?' . $param . '=' . urlencode($message));
    exit;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $operationsEnabled) {
    $action = trim((string)($_POST['action'] ?? ''));

    if ($sessionUserId <= 0) {
        $redirectWith('err', 'No se pudo identificar al usuario en sesion.');
    }

    if ($action === 'subir_membretada') {
        $nombre = trim((string)($_POST['nombre'] ?? ''));
        $anio = (int)($_POST['anio'] ?? 0);
        $orientacion = strtoupper(trim((string)($_POST['orientacion'] ?? '')));
        $activa = isset($_POST['activa']) ? 1 : 0;
        $setAsCurrent = isset($_POST['es_vigente']) ? 1 : 0;

        if ($nombre === '' || $anio <= 0 || !in_array($orientacion, $allowedOrientations, true)) {
            $redirectWith('err', 'Nombre, anio y orientacion son obligatorios.');
        }

        if (strlen($nombre) > 190) {
            $redirectWith('err', 'El nombre no debe exceder 190 caracteres.');
        }

        if ($anio < 2000 || $anio > 2100) {
            $redirectWith('err', 'Anio fuera de rango permitido (2000-2100).');
        }

        if ($setAsCurrent === 1) {
            $activa = 1;
        }

        $uploadedFile = null;

        try {
            $uploadedFile = $storeUploadedFile($_FILES['archivo_membretada'] ?? []);

            $link->begin_transaction();

            if ($setAsCurrent === 1) {
                $resetStmt = $link->prepare('UPDATE membretadas SET es_vigente = 0 WHERE orientacion = ?');
                if (!$resetStmt) {
                    throw new RuntimeException('No se pudo limpiar la membretada vigente actual.');
                }

                $resetStmt->bind_param('s', $orientacion);
                if (!$resetStmt->execute()) {
                    $resetStmt->close();
                    throw new RuntimeException('No se pudo actualizar vigente por orientacion.');
                }
                $resetStmt->close();
            }

            $insertStmt = $link->prepare(
                'INSERT INTO membretadas (
                    nombre,
                    anio,
                    orientacion,
                    archivo,
                    mime_type,
                    peso_bytes,
                    activa,
                    es_vigente,
                    creado_por_usuario_id
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );

            if (!$insertStmt) {
                throw new RuntimeException('No se pudo preparar la insercion de membretada.');
            }

            $storedName = (string)$uploadedFile['stored_name'];
            $mimeType = (string)$uploadedFile['mime_type'];
            $sizeBytes = (int)$uploadedFile['size_bytes'];

            $insertStmt->bind_param(
                'sisssiiii',
                $nombre,
                $anio,
                $orientacion,
                $storedName,
                $mimeType,
                $sizeBytes,
                $activa,
                $setAsCurrent,
                $sessionUserId
            );

            if (!$insertStmt->execute()) {
                $insertStmt->close();
                throw new RuntimeException('No se pudo registrar la membretada.');
            }
            $insertStmt->close();

            $link->commit();
            $redirectWith('ok', 'Membretada registrada correctamente.');
        } catch (Throwable $e) {
            $link->rollback();
            if (is_array($uploadedFile) && isset($uploadedFile['stored_name'])) {
                $deleteStoredFile((string)$uploadedFile['stored_name']);
            }
            $redirectWith('err', $e->getMessage());
        }
    }

    if ($action === 'actualizar_membretada') {
        $membretadaId = (int)($_POST['membretada_id'] ?? 0);
        $nombre = trim((string)($_POST['editar_nombre'] ?? ''));
        $anio = (int)($_POST['editar_anio'] ?? 0);
        $orientacion = strtoupper(trim((string)($_POST['editar_orientacion'] ?? '')));
        $activa = isset($_POST['editar_activa']) ? 1 : 0;
        $setAsCurrent = isset($_POST['editar_es_vigente']) ? 1 : 0;

        if ($membretadaId <= 0 || $nombre === '' || $anio <= 0 || !in_array($orientacion, $allowedOrientations, true)) {
            $redirectWith('err', 'Datos incompletos para actualizar membretada.');
        }

        if (strlen($nombre) > 190) {
            $redirectWith('err', 'El nombre no debe exceder 190 caracteres.');
        }

        if ($anio < 2000 || $anio > 2100) {
            $redirectWith('err', 'Anio fuera de rango permitido (2000-2100).');
        }

        if ($setAsCurrent === 1) {
            $activa = 1;
        }

        $hasReplacementFile = isset($_FILES['editar_archivo_membretada'])
            && (int)($_FILES['editar_archivo_membretada']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

        $uploadedFile = null;
        $oldStoredFile = null;

        try {
            if ($hasReplacementFile) {
                $uploadedFile = $storeUploadedFile($_FILES['editar_archivo_membretada']);
            }

            $link->begin_transaction();

            $selectStmt = $link->prepare('SELECT id, archivo, es_vigente FROM membretadas WHERE id = ? LIMIT 1 FOR UPDATE');
            if (!$selectStmt) {
                throw new RuntimeException('No se pudo preparar consulta de membretada.');
            }

            $selectStmt->bind_param('i', $membretadaId);
            $selectStmt->execute();
            $result = $selectStmt->get_result();
            $row = $result ? $result->fetch_assoc() : null;
            $selectStmt->close();

            if (!is_array($row)) {
                throw new RuntimeException('La membretada seleccionada no existe.');
            }

            $oldStoredFile = (string)($row['archivo'] ?? '');

            if ($setAsCurrent === 1) {
                $resetStmt = $link->prepare('UPDATE membretadas SET es_vigente = 0 WHERE orientacion = ? AND id <> ?');
                if (!$resetStmt) {
                    throw new RuntimeException('No se pudo actualizar vigente por orientacion.');
                }

                $resetStmt->bind_param('si', $orientacion, $membretadaId);
                if (!$resetStmt->execute()) {
                    $resetStmt->close();
                    throw new RuntimeException('No se pudo limpiar vigente anterior por orientacion.');
                }
                $resetStmt->close();
            }

            if (is_array($uploadedFile)) {
                $newStoredFile = (string)$uploadedFile['stored_name'];
                $newMimeType = (string)$uploadedFile['mime_type'];
                $newSizeBytes = (int)$uploadedFile['size_bytes'];

                $updateStmt = $link->prepare(
                    'UPDATE membretadas
                     SET nombre = ?,
                         anio = ?,
                         orientacion = ?,
                         activa = ?,
                         es_vigente = ?,
                         archivo = ?,
                         mime_type = ?,
                         peso_bytes = ?
                     WHERE id = ?'
                );

                if (!$updateStmt) {
                    throw new RuntimeException('No se pudo preparar actualizacion con archivo nuevo.');
                }

                $updateStmt->bind_param(
                    'sisiissii',
                    $nombre,
                    $anio,
                    $orientacion,
                    $activa,
                    $setAsCurrent,
                    $newStoredFile,
                    $newMimeType,
                    $newSizeBytes,
                    $membretadaId
                );

                if (!$updateStmt->execute()) {
                    $updateStmt->close();
                    throw new RuntimeException('No se pudo actualizar la membretada.');
                }
                $updateStmt->close();
            } else {
                $updateStmt = $link->prepare(
                    'UPDATE membretadas
                     SET nombre = ?,
                         anio = ?,
                         orientacion = ?,
                         activa = ?,
                         es_vigente = ?
                     WHERE id = ?'
                );

                if (!$updateStmt) {
                    throw new RuntimeException('No se pudo preparar actualizacion de membretada.');
                }

                $updateStmt->bind_param(
                    'sisiii',
                    $nombre,
                    $anio,
                    $orientacion,
                    $activa,
                    $setAsCurrent,
                    $membretadaId
                );

                if (!$updateStmt->execute()) {
                    $updateStmt->close();
                    throw new RuntimeException('No se pudo actualizar la membretada.');
                }
                $updateStmt->close();
            }

            $link->commit();

            if (is_array($uploadedFile) && $oldStoredFile !== '') {
                $deleteStoredFile($oldStoredFile);
            }

            $redirectWith('ok', 'Membretada actualizada correctamente.');
        } catch (Throwable $e) {
            $link->rollback();
            if (is_array($uploadedFile) && isset($uploadedFile['stored_name'])) {
                $deleteStoredFile((string)$uploadedFile['stored_name']);
            }
            $redirectWith('err', $e->getMessage());
        }
    }

    if ($action === 'marcar_vigente') {
        $membretadaId = (int)($_POST['membretada_id'] ?? 0);
        if ($membretadaId <= 0) {
            $redirectWith('err', 'Membretada invalida para marcar vigente.');
        }

        try {
            $link->begin_transaction();

            $selectStmt = $link->prepare('SELECT orientacion FROM membretadas WHERE id = ? LIMIT 1 FOR UPDATE');
            if (!$selectStmt) {
                throw new RuntimeException('No se pudo preparar consulta para marcar vigente.');
            }

            $selectStmt->bind_param('i', $membretadaId);
            $selectStmt->execute();
            $result = $selectStmt->get_result();
            $row = $result ? $result->fetch_assoc() : null;
            $selectStmt->close();

            if (!is_array($row)) {
                throw new RuntimeException('La membretada seleccionada no existe.');
            }

            $orientacion = strtoupper(trim((string)($row['orientacion'] ?? '')));
            if (!in_array($orientacion, $allowedOrientations, true)) {
                throw new RuntimeException('La membretada tiene orientacion no valida.');
            }

            $resetStmt = $link->prepare('UPDATE membretadas SET es_vigente = 0 WHERE orientacion = ?');
            if (!$resetStmt) {
                throw new RuntimeException('No se pudo limpiar vigente por orientacion.');
            }

            $resetStmt->bind_param('s', $orientacion);
            if (!$resetStmt->execute()) {
                $resetStmt->close();
                throw new RuntimeException('No se pudo limpiar la membretada vigente.');
            }
            $resetStmt->close();

            $setStmt = $link->prepare('UPDATE membretadas SET es_vigente = 1, activa = 1 WHERE id = ?');
            if (!$setStmt) {
                throw new RuntimeException('No se pudo preparar la actualizacion de vigente.');
            }

            $setStmt->bind_param('i', $membretadaId);
            if (!$setStmt->execute()) {
                $setStmt->close();
                throw new RuntimeException('No se pudo marcar la membretada como vigente.');
            }
            $setStmt->close();

            $link->commit();
            $redirectWith('ok', 'Membretada marcada como vigente.');
        } catch (Throwable $e) {
            $link->rollback();
            $redirectWith('err', $e->getMessage());
        }
    }

    if ($action === 'toggle_activa') {
        $membretadaId = (int)($_POST['membretada_id'] ?? 0);
        if ($membretadaId <= 0) {
            $redirectWith('err', 'Membretada invalida para cambiar estatus.');
        }

        try {
            $link->begin_transaction();

            $selectStmt = $link->prepare('SELECT activa, es_vigente FROM membretadas WHERE id = ? LIMIT 1 FOR UPDATE');
            if (!$selectStmt) {
                throw new RuntimeException('No se pudo preparar consulta de estatus.');
            }

            $selectStmt->bind_param('i', $membretadaId);
            $selectStmt->execute();
            $result = $selectStmt->get_result();
            $row = $result ? $result->fetch_assoc() : null;
            $selectStmt->close();

            if (!is_array($row)) {
                throw new RuntimeException('La membretada seleccionada no existe.');
            }

            $currentActive = ((int)($row['activa'] ?? 0) === 1);
            $isCurrent = ((int)($row['es_vigente'] ?? 0) === 1);

            if ($currentActive && $isCurrent) {
                throw new RuntimeException('No puedes desactivar la membretada vigente. Marca otra vigente primero.');
            }

            $nextActive = $currentActive ? 0 : 1;
            $updateStmt = $link->prepare('UPDATE membretadas SET activa = ? WHERE id = ?');
            if (!$updateStmt) {
                throw new RuntimeException('No se pudo preparar actualizacion de estatus.');
            }

            $updateStmt->bind_param('ii', $nextActive, $membretadaId);
            if (!$updateStmt->execute()) {
                $updateStmt->close();
                throw new RuntimeException('No se pudo actualizar estatus de membretada.');
            }
            $updateStmt->close();

            $link->commit();
            $redirectWith('ok', 'Estatus de membretada actualizado.');
        } catch (Throwable $e) {
            $link->rollback();
            $redirectWith('err', $e->getMessage());
        }
    }

    if ($action === 'eliminar_membretada') {
        $membretadaId = (int)($_POST['membretada_id'] ?? 0);
        if ($membretadaId <= 0) {
            $redirectWith('err', 'Membretada invalida para eliminar.');
        }

        try {
            $link->begin_transaction();

            $selectStmt = $link->prepare('SELECT archivo, es_vigente FROM membretadas WHERE id = ? LIMIT 1 FOR UPDATE');
            if (!$selectStmt) {
                throw new RuntimeException('No se pudo preparar consulta para eliminar membretada.');
            }

            $selectStmt->bind_param('i', $membretadaId);
            $selectStmt->execute();
            $result = $selectStmt->get_result();
            $row = $result ? $result->fetch_assoc() : null;
            $selectStmt->close();

            if (!is_array($row)) {
                throw new RuntimeException('La membretada seleccionada no existe.');
            }

            if ((int)($row['es_vigente'] ?? 0) === 1) {
                throw new RuntimeException('No puedes eliminar la membretada vigente. Marca otra vigente primero.');
            }

            $storedFile = (string)($row['archivo'] ?? '');

            $deleteStmt = $link->prepare('DELETE FROM membretadas WHERE id = ?');
            if (!$deleteStmt) {
                throw new RuntimeException('No se pudo preparar eliminacion de membretada.');
            }

            $deleteStmt->bind_param('i', $membretadaId);
            if (!$deleteStmt->execute()) {
                $deleteStmt->close();
                throw new RuntimeException('No se pudo eliminar la membretada.');
            }
            $deleteStmt->close();

            $link->commit();

            if ($storedFile !== '') {
                $deleteStoredFile($storedFile);
            }

            $redirectWith('ok', 'Membretada eliminada correctamente.');
        } catch (Throwable $e) {
            $link->rollback();
            $redirectWith('err', $e->getMessage());
        }
    }

    $redirectWith('err', 'Accion no valida para el modulo de membretadas.');
}

$filterOrientation = strtoupper(trim((string)($_GET['orientacion'] ?? '')));
if (!in_array($filterOrientation, array_merge([''], $allowedOrientations), true)) {
    $filterOrientation = '';
}

$filterStatus = strtoupper(trim((string)($_GET['estado'] ?? 'TODAS')));
$allowedStatuses = ['TODAS', 'ACTIVAS', 'INACTIVAS', 'VIGENTES'];
if (!in_array($filterStatus, $allowedStatuses, true)) {
    $filterStatus = 'TODAS';
}

$stats = [
    'total' => 0,
    'activas' => 0,
    'vigentes' => 0,
    'verticales' => 0,
    'horizontales' => 0,
];

$currentByOrientation = [
    'VERTICAL' => null,
    'HORIZONTAL' => null,
];

$records = [];

if ($operationsEnabled) {
    $statsResult = $link->query(
        'SELECT
            COUNT(*) AS total,
            SUM(activa = 1) AS activas,
            SUM(es_vigente = 1) AS vigentes,
            SUM(orientacion = "VERTICAL") AS verticales,
            SUM(orientacion = "HORIZONTAL") AS horizontales
         FROM membretadas'
    );

    if ($statsResult) {
        $statsRow = $statsResult->fetch_assoc();
        if (is_array($statsRow)) {
            $stats['total'] = (int)($statsRow['total'] ?? 0);
            $stats['activas'] = (int)($statsRow['activas'] ?? 0);
            $stats['vigentes'] = (int)($statsRow['vigentes'] ?? 0);
            $stats['verticales'] = (int)($statsRow['verticales'] ?? 0);
            $stats['horizontales'] = (int)($statsRow['horizontales'] ?? 0);
        }
    }

    $currentResult = $link->query(
        'SELECT id, nombre, anio, orientacion, archivo, mime_type, peso_bytes, updated_at
         FROM membretadas
         WHERE es_vigente = 1'
    );

    if ($currentResult) {
        while ($currentRow = $currentResult->fetch_assoc()) {
            if (!is_array($currentRow)) {
                continue;
            }

            $orientation = strtoupper(trim((string)($currentRow['orientacion'] ?? '')));
            if (array_key_exists($orientation, $currentByOrientation)) {
                $currentByOrientation[$orientation] = $currentRow;
            }
        }
    }

    $where = [];
    if ($filterOrientation !== '') {
        $orientationEscaped = $link->real_escape_string($filterOrientation);
        $where[] = "m.orientacion = '{$orientationEscaped}'";
    }

    if ($filterStatus === 'ACTIVAS') {
        $where[] = 'm.activa = 1';
    } elseif ($filterStatus === 'INACTIVAS') {
        $where[] = 'm.activa = 0';
    } elseif ($filterStatus === 'VIGENTES') {
        $where[] = 'm.es_vigente = 1';
    }

    $listSql =
        'SELECT
            m.id,
            m.nombre,
            m.anio,
            m.orientacion,
            m.archivo,
            m.mime_type,
            m.peso_bytes,
            m.activa,
            m.es_vigente,
            m.created_at,
            m.updated_at,
            u.username AS creado_por_username,
            CONCAT_WS(" ", p.nombre, p.apellido_paterno, p.apellido_materno) AS creado_por_nombre
         FROM membretadas m
         LEFT JOIN usuarios u ON u.id = m.creado_por_usuario_id
         LEFT JOIN personas p ON p.id = u.persona_id';

    if ($where !== []) {
        $listSql .= ' WHERE ' . implode(' AND ', $where);
    }

    $listSql .= ' ORDER BY m.orientacion ASC, m.es_vigente DESC, m.anio DESC, m.id DESC LIMIT 400';

    $listResult = $link->query($listSql);
    if ($listResult) {
        while ($row = $listResult->fetch_assoc()) {
            if (is_array($row)) {
                $records[] = $row;
            }
        }
    }
}

$currentYear = (int)date('Y');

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
    <div class="col-12 col-md-6 col-xl-2 reveal">
        <div class="metric-card">
            <p class="metric-label">Total</p>
            <p class="metric-value"><?php echo $stats['total']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-2 reveal">
        <div class="metric-card">
            <p class="metric-label">Activas</p>
            <p class="metric-value"><?php echo $stats['activas']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-2 reveal">
        <div class="metric-card">
            <p class="metric-label">Vigentes</p>
            <p class="metric-value"><?php echo $stats['vigentes']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Vertical</p>
            <p class="metric-value"><?php echo $stats['verticales']; ?></p>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3 reveal">
        <div class="metric-card">
            <p class="metric-label">Horizontal</p>
            <p class="metric-value"><?php echo $stats['horizontales']; ?></p>
        </div>
    </div>
</div>

<?php if ($operationsEnabled): ?>
    <div class="row g-3 mb-3">
        <div class="col-12 col-xl-6 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Subir nueva hoja membretada</div>
                <div class="card-body">
                    <form class="row g-2" method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="subir_membretada">

                        <div class="col-12">
                            <label class="form-label">Nombre de referencia</label>
                            <input class="form-control" type="text" name="nombre" maxlength="190" required>
                        </div>

                        <div class="col-12 col-md-4">
                            <label class="form-label">Anio</label>
                            <input class="form-control" type="number" name="anio" min="2000" max="2100" value="<?php echo $currentYear; ?>" required>
                        </div>

                        <div class="col-12 col-md-4">
                            <label class="form-label">Orientacion</label>
                            <select class="form-select" name="orientacion" required>
                                <option value="VERTICAL">VERTICAL</option>
                                <option value="HORIZONTAL">HORIZONTAL</option>
                            </select>
                        </div>

                        <div class="col-12 col-md-4 d-flex align-items-end">
                            <div class="form-check me-3">
                                <input class="form-check-input" type="checkbox" name="activa" id="nueva_activa" checked>
                                <label class="form-check-label" for="nueva_activa">Activa</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="es_vigente" id="nueva_vigente">
                                <label class="form-check-label" for="nueva_vigente">Marcar vigente</label>
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Imagen (PNG, JPG o WEBP, max 8 MB)</label>
                            <input class="form-control" type="file" name="archivo_membretada" accept=".png,.jpg,.jpeg,.webp" required>
                        </div>

                        <div class="col-12">
                            <button class="btn btn-brand w-100" type="submit">Guardar membretada</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-6 reveal">
            <div class="card card-institucional h-100">
                <div class="card-header">Membretadas vigentes por orientacion</div>
                <div class="card-body d-grid gap-3">
                    <?php foreach (['VERTICAL', 'HORIZONTAL'] as $orientation): ?>
                        <?php
                            $current = $currentByOrientation[$orientation];
                            $currentFileName = is_array($current) ? (string)($current['archivo'] ?? '') : '';
                            $currentPath = $letterheadsDir . DIRECTORY_SEPARATOR . basename($currentFileName);
                            $currentUrl = $buildPublicImageUrl($currentFileName);
                            $hasPreview = ($currentUrl !== null && is_file($currentPath));
                        ?>
                        <div class="border rounded p-3 bg-white">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <strong><?php echo htmlspecialchars($orientation); ?></strong>
                                <span class="status-pill <?php echo is_array($current) ? 'success' : 'warning'; ?>">
                                    <?php echo is_array($current) ? 'CONFIGURADA' : 'SIN_VIGENTE'; ?>
                                </span>
                            </div>

                            <?php if (!is_array($current)): ?>
                                <p class="text-muted mb-0">No hay hoja vigente para esta orientacion.</p>
                            <?php else: ?>
                                <p class="mb-1"><strong><?php echo htmlspecialchars((string)($current['nombre'] ?? '')); ?></strong></p>
                                <p class="small text-muted mb-2">
                                    Anio <?php echo (int)($current['anio'] ?? 0); ?>
                                    | Actualizada: <?php echo htmlspecialchars((string)($current['updated_at'] ?? '')); ?>
                                    | <?php echo htmlspecialchars((string)($current['mime_type'] ?? '')); ?>
                                    | <?php echo htmlspecialchars($formatBytes((int)($current['peso_bytes'] ?? 0))); ?>
                                </p>

                                <?php if ($hasPreview): ?>
                                    <img
                                        src="<?php echo htmlspecialchars((string)$currentUrl); ?>"
                                        alt="Vista previa vigente <?php echo htmlspecialchars($orientation); ?>"
                                        class="img-fluid border rounded"
                                        style="max-height: 180px; object-fit: contain; background: #f8f9fa;"
                                    >
                                <?php else: ?>
                                    <p class="text-muted mb-0">No se encontro la imagen en disco. Puedes reemplazarla desde la lista.</p>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="card card-institucional reveal mb-3">
        <div class="card-header">Filtros de consulta</div>
        <div class="card-body">
            <form class="row g-2" method="GET">
                <div class="col-12 col-md-5">
                    <label class="form-label">Orientacion</label>
                    <select class="form-select" name="orientacion">
                        <option value="" <?php echo $filterOrientation === '' ? 'selected' : ''; ?>>Todas</option>
                        <option value="VERTICAL" <?php echo $filterOrientation === 'VERTICAL' ? 'selected' : ''; ?>>VERTICAL</option>
                        <option value="HORIZONTAL" <?php echo $filterOrientation === 'HORIZONTAL' ? 'selected' : ''; ?>>HORIZONTAL</option>
                    </select>
                </div>
                <div class="col-12 col-md-5">
                    <label class="form-label">Estatus</label>
                    <select class="form-select" name="estado">
                        <option value="TODAS" <?php echo $filterStatus === 'TODAS' ? 'selected' : ''; ?>>Todas</option>
                        <option value="ACTIVAS" <?php echo $filterStatus === 'ACTIVAS' ? 'selected' : ''; ?>>Activas</option>
                        <option value="INACTIVAS" <?php echo $filterStatus === 'INACTIVAS' ? 'selected' : ''; ?>>Inactivas</option>
                        <option value="VIGENTES" <?php echo $filterStatus === 'VIGENTES' ? 'selected' : ''; ?>>Solo vigentes</option>
                    </select>
                </div>
                <div class="col-12 col-md-2 d-flex align-items-end gap-2">
                    <button class="btn btn-brand w-100" type="submit">Aplicar</button>
                    <a class="btn btn-outline-brand" href="<?php echo htmlspecialchars($redirectPath); ?>">Limpiar</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card card-institucional reveal">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Catalogo de membretadas</span>
            <small class="text-muted">Registros mostrados: <?php echo count($records); ?></small>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-institucional mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Vista previa</th>
                            <th>Documento</th>
                            <th>Orientacion</th>
                            <th>Estatus</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($records === []): ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted py-3">No hay membretadas para mostrar</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($records as $record): ?>
                                <?php
                                    $id = (int)($record['id'] ?? 0);
                                    $nombre = (string)($record['nombre'] ?? '');
                                    $anio = (int)($record['anio'] ?? 0);
                                    $orientacion = (string)($record['orientacion'] ?? '');
                                    $archivo = (string)($record['archivo'] ?? '');
                                    $mimeType = (string)($record['mime_type'] ?? '');
                                    $pesoBytes = (int)($record['peso_bytes'] ?? 0);
                                    $isActive = ((int)($record['activa'] ?? 0) === 1);
                                    $isCurrent = ((int)($record['es_vigente'] ?? 0) === 1);
                                    $createdAt = (string)($record['created_at'] ?? '');
                                    $updatedAt = (string)($record['updated_at'] ?? '');
                                    $createdByName = trim((string)($record['creado_por_nombre'] ?? ''));
                                    $createdByUser = trim((string)($record['creado_por_username'] ?? ''));

                                    $filePath = $letterheadsDir . DIRECTORY_SEPARATOR . basename($archivo);
                                    $previewUrl = $buildPublicImageUrl($archivo);
                                    $hasPreview = ($previewUrl !== null && is_file($filePath));
                                ?>
                                <tr>
                                    <td style="min-width: 180px;">
                                        <?php if ($hasPreview): ?>
                                            <img
                                                src="<?php echo htmlspecialchars((string)$previewUrl); ?>"
                                                alt="Vista previa membretada <?php echo htmlspecialchars($id . ' ' . $orientacion); ?>"
                                                class="img-fluid border rounded"
                                                style="max-height: 110px; object-fit: contain; background: #f8f9fa;"
                                            >
                                        <?php else: ?>
                                            <span class="text-muted small">Sin vista previa disponible</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="min-width: 260px;">
                                        <strong><?php echo htmlspecialchars($nombre); ?></strong>
                                        <small class="text-muted d-block">Anio: <?php echo $anio; ?></small>
                                        <small class="text-muted d-block">Archivo: <?php echo htmlspecialchars($archivo); ?></small>
                                        <small class="text-muted d-block"><?php echo htmlspecialchars($mimeType); ?> | <?php echo htmlspecialchars($formatBytes($pesoBytes)); ?></small>
                                        <small class="text-muted d-block">Creado: <?php echo htmlspecialchars($createdAt); ?></small>
                                        <small class="text-muted d-block">Actualizado: <?php echo htmlspecialchars($updatedAt); ?></small>
                                        <?php if ($createdByName !== '' || $createdByUser !== ''): ?>
                                            <small class="text-muted d-block">
                                                Capturo: <?php echo htmlspecialchars($createdByName !== '' ? $createdByName : $createdByUser); ?>
                                            </small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="status-pill info"><?php echo htmlspecialchars($orientacion); ?></span>
                                    </td>
                                    <td>
                                        <span class="status-pill <?php echo $isActive ? 'success' : 'danger'; ?> mb-1 d-inline-block">
                                            <?php echo $isActive ? 'ACTIVA' : 'INACTIVA'; ?>
                                        </span>
                                        <span class="status-pill <?php echo $isCurrent ? 'success' : 'warning'; ?> d-inline-block">
                                            <?php echo $isCurrent ? 'VIGENTE' : 'HISTORICA'; ?>
                                        </span>
                                    </td>
                                    <td style="min-width: 320px;">
                                        <div class="d-grid gap-2">
                                            <?php if (!$isCurrent): ?>
                                                <form method="POST" class="m-0">
                                                    <input type="hidden" name="action" value="marcar_vigente">
                                                    <input type="hidden" name="membretada_id" value="<?php echo $id; ?>">
                                                    <button class="btn btn-sm btn-brand w-100" type="submit">Marcar vigente</button>
                                                </form>
                                            <?php else: ?>
                                                <button class="btn btn-sm btn-brand w-100" type="button" disabled>Vigente actual</button>
                                            <?php endif; ?>

                                            <form method="POST" class="m-0">
                                                <input type="hidden" name="action" value="toggle_activa">
                                                <input type="hidden" name="membretada_id" value="<?php echo $id; ?>">
                                                <button class="btn btn-sm <?php echo $isActive ? 'btn-outline-warning' : 'btn-outline-success'; ?> w-100" type="submit">
                                                    <?php echo $isActive ? 'Desactivar' : 'Activar'; ?>
                                                </button>
                                            </form>

                                            <form method="POST" class="m-0" onsubmit="return confirm('Esta accion eliminara la membretada seleccionada. Deseas continuar?');">
                                                <input type="hidden" name="action" value="eliminar_membretada">
                                                <input type="hidden" name="membretada_id" value="<?php echo $id; ?>">
                                                <button class="btn btn-sm btn-outline-danger w-100" type="submit" <?php echo $isCurrent ? 'disabled' : ''; ?>>Eliminar</button>
                                            </form>

                                            <details>
                                                <summary class="small">Editar datos</summary>
                                                <form class="border rounded p-2 mt-2 bg-white" method="POST" enctype="multipart/form-data">
                                                    <input type="hidden" name="action" value="actualizar_membretada">
                                                    <input type="hidden" name="membretada_id" value="<?php echo $id; ?>">

                                                    <div class="mb-2">
                                                        <label class="form-label small mb-1">Nombre</label>
                                                        <input class="form-control form-control-sm" type="text" name="editar_nombre" maxlength="190" value="<?php echo htmlspecialchars($nombre); ?>" required>
                                                    </div>

                                                    <div class="row g-2 mb-2">
                                                        <div class="col-12 col-md-4">
                                                            <label class="form-label small mb-1">Anio</label>
                                                            <input class="form-control form-control-sm" type="number" name="editar_anio" min="2000" max="2100" value="<?php echo $anio; ?>" required>
                                                        </div>
                                                        <div class="col-12 col-md-8">
                                                            <label class="form-label small mb-1">Orientacion</label>
                                                            <select class="form-select form-select-sm" name="editar_orientacion" required>
                                                                <option value="VERTICAL" <?php echo $orientacion === 'VERTICAL' ? 'selected' : ''; ?>>VERTICAL</option>
                                                                <option value="HORIZONTAL" <?php echo $orientacion === 'HORIZONTAL' ? 'selected' : ''; ?>>HORIZONTAL</option>
                                                            </select>
                                                        </div>
                                                    </div>

                                                    <div class="mb-2">
                                                        <label class="form-label small mb-1">Reemplazar imagen (opcional)</label>
                                                        <input class="form-control form-control-sm" type="file" name="editar_archivo_membretada" accept=".png,.jpg,.jpeg,.webp">
                                                    </div>

                                                    <div class="form-check mb-1">
                                                        <input class="form-check-input" type="checkbox" name="editar_activa" id="editar_activa_<?php echo $id; ?>" <?php echo $isActive ? 'checked' : ''; ?>>
                                                        <label class="form-check-label small" for="editar_activa_<?php echo $id; ?>">Activa</label>
                                                    </div>

                                                    <div class="form-check mb-2">
                                                        <input class="form-check-input" type="checkbox" name="editar_es_vigente" id="editar_vigente_<?php echo $id; ?>" <?php echo $isCurrent ? 'checked' : ''; ?>>
                                                        <label class="form-check-label small" for="editar_vigente_<?php echo $id; ?>">Marcar vigente</label>
                                                    </div>

                                                    <button class="btn btn-sm btn-outline-brand w-100" type="submit">Guardar cambios</button>
                                                </form>
                                            </details>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card card-institucional mt-3 reveal">
        <div class="card-header">Navegacion de administracion</div>
        <div class="card-body">
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-outline-brand" href="/dev/modulos/administracion/index.php">Panel administracion</a>
                <a class="btn btn-outline-brand" href="/dev/modulos/administracion/usuarios.php">Usuarios y seguridad</a>
                <a class="btn btn-outline-brand" href="/dev/modulos/administracion/sisemss.php">Integracion SISEMSS</a>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="card card-institucional reveal">
        <div class="card-header">Modulo de membretadas</div>
        <div class="card-body">
            <p class="text-muted mb-0">
                No se pudieron habilitar operaciones de membretadas en la base actual.
            </p>
        </div>
    </div>
<?php endif; ?>
<?php
$contentHtml = (string)ob_get_clean();

render_app_layout([
    'pageTitle' => 'Membretadas institucionales',
    'basePath' => '/dev',
    'homeUrl' => $homeUrl,
    'logoutUrl' => '/logout.php',
    'activeMenu' => 'administracion',
    'menu' => $menu,
    'breadcrumbs' => [
        ['label' => 'Inicio', 'url' => '/dev/index.php'],
        ['label' => 'Administracion', 'url' => '/dev/modulos/administracion/index.php'],
        ['label' => 'Membretadas'],
    ],
    'currentUser' => $currentUser,
    'contentHtml' => $contentHtml,
]);
