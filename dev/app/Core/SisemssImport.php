<?php
declare(strict_types=1);

if (!function_exists('sisemss_import_calificaciones_from_upload')) {
    function sisemss_import_calificaciones_from_upload(
        mysqli $db,
        array $uploadedFile,
        int $importedByUserId = 0,
        bool $truncateBeforeImport = false,
        ?string $forcedPeriodo = null,
        bool $allowNonUploadedTmp = false
    ): array {
        $forcedPeriodo = trim((string)$forcedPeriodo);
        $forcedPeriodo = $forcedPeriodo === '' ? null : $forcedPeriodo;

        $tmpName = (string)($uploadedFile['tmp_name'] ?? '');
        $originalName = (string)($uploadedFile['name'] ?? '');
        $uploadError = (int)($uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($uploadError !== UPLOAD_ERR_OK) {
            return [
                'ok' => false,
                'message' => sisemss_upload_error_message($uploadError),
            ];
        }

        $isUploadedTmp = ($tmpName !== '' && is_uploaded_file($tmpName));
        $isTrustedLocal = ($allowNonUploadedTmp && $tmpName !== '' && is_file($tmpName));

        if (!$isUploadedTmp && !$isTrustedLocal) {
            return [
                'ok' => false,
                'message' => 'No se recibio archivo valido para importar.',
            ];
        }

        $extension = strtolower((string)pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($extension, ['csv', 'txt', 'xlsx', 'xls'], true)) {
            return [
                'ok' => false,
                'message' => 'Formato no soportado. Usa CSV, TXT, XLSX o XLS.',
            ];
        }

        try {
            if (in_array($extension, ['xlsx', 'xls'], true)) {
                $rows = sisemss_read_excel_rows($tmpName);
            } else {
                $rows = sisemss_read_csv_rows($tmpName);
            }
        } catch (Throwable $e) {
            if ($extension === 'xlsx') {
                try {
                    $rows = sisemss_read_xlsx_rows($tmpName);
                } catch (Throwable $ignored) {
                    return [
                        'ok' => false,
                        'message' => 'No se pudo leer el archivo: ' . $e->getMessage(),
                    ];
                }
            } else {
                return [
                    'ok' => false,
                    'message' => 'No se pudo leer el archivo: ' . $e->getMessage(),
                ];
            }
        }

        if ($rows === []) {
            return [
                'ok' => false,
                'message' => 'El archivo no contiene filas para importar.',
            ];
        }

        $headerIndex = sisemss_find_header_row_index($rows);
        if ($headerIndex < 0) {
            return [
                'ok' => false,
                'message' => 'No se detecto fila de encabezados en el archivo.',
            ];
        }

        $headerRow = $rows[$headerIndex];
        $normalizedHeadersByIndex = [];
        foreach ($headerRow as $index => $title) {
            $normalizedHeadersByIndex[(int)$index] = sisemss_normalize_header((string)$title);
        }

        $availableHeaders = array_values(array_filter(array_unique(array_values($normalizedHeadersByIndex))));

        $aliases = sisemss_header_aliases();
        $requiredGroups = ['carrera', 'semestre', 'grupo', 'asignatura'];
        if ($forcedPeriodo === null) {
            $requiredGroups[] = 'periodo';
        }

        foreach ($requiredGroups as $group) {
            $groupAliases = $aliases[$group] ?? [];
            if (!sisemss_has_any_header($availableHeaders, $groupAliases)) {
                return [
                    'ok' => false,
                    'message' => 'No se encontro columna compatible para ' . $group . '. Encabezados detectados: ' . implode(', ', $availableHeaders),
                ];
            }
        }

        try {
            $lote = 'SIS-' . date('YmdHis') . '-' . substr(bin2hex(random_bytes(4)), 0, 8);
        } catch (Throwable $e) {
            $lote = 'SIS-' . date('YmdHis') . '-' . substr(str_replace('.', '', uniqid('', true)), -8);
        }
        $warnings = [];
        $processed = 0;
        $saved = 0;
        $skipped = 0;

        $sql = 'INSERT INTO sisemss_calificaciones (
                    periodo,
                    carrera_sisemss,
                    semestre_sisemss,
                    grupo_sisemss,
                    no_control,
                    curp,
                    nombre,
                    apellido_paterno,
                    apellido_materno,
                    nombre_asignatura,
                    parcial1,
                    parcial2,
                    parcial3,
                    calificacion_final,
                    docente_sisemss,
                    rfc_docente_sisemss,
                    lote,
                    raw_json,
                    imported_by_usuario_id,
                    imported_at
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW()
                )
                ON DUPLICATE KEY UPDATE
                    curp = VALUES(curp),
                    nombre = VALUES(nombre),
                    apellido_paterno = VALUES(apellido_paterno),
                    apellido_materno = VALUES(apellido_materno),
                    parcial1 = VALUES(parcial1),
                    parcial2 = VALUES(parcial2),
                    parcial3 = VALUES(parcial3),
                    calificacion_final = VALUES(calificacion_final),
                    docente_sisemss = VALUES(docente_sisemss),
                    rfc_docente_sisemss = VALUES(rfc_docente_sisemss),
                    lote = VALUES(lote),
                    raw_json = VALUES(raw_json),
                    imported_by_usuario_id = VALUES(imported_by_usuario_id),
                    imported_at = NOW()';

        try {
            $stmt = $db->prepare($sql);
        } catch (Throwable $e) {
            if (sisemss_is_connection_lost_exception($e)) {
                $reconnected = sisemss_try_reconnect_from_global_config();
                if ($reconnected !== null) {
                    $db = $reconnected;
                    try {
                        $stmt = $db->prepare($sql);
                    } catch (Throwable $retryError) {
                        return [
                            'ok' => false,
                            'message' => 'No se pudo preparar insercion de staging tras reconectar: ' . $retryError->getMessage(),
                        ];
                    }
                } else {
                    return [
                        'ok' => false,
                        'message' => 'Se perdio la conexion con MySQL y no fue posible reconectar para continuar la importacion.',
                    ];
                }
            } else {
                return [
                    'ok' => false,
                    'message' => 'No se pudo preparar insercion de staging: ' . $e->getMessage(),
                ];
            }
        }

        if (!$stmt) {
            return [
                'ok' => false,
                'message' => 'No se pudo preparar insercion de staging: ' . $db->error,
            ];
        }

        try {
            $db->begin_transaction();

            if ($truncateBeforeImport) {
                if (!$db->query('TRUNCATE TABLE sisemss_calificaciones')) {
                    throw new RuntimeException('No se pudo limpiar staging antes de importar.');
                }
            }

            $importedBy = ($importedByUserId > 0) ? (string)$importedByUserId : null;

            $periodo = null;
            $carrera = null;
            $semestre = null;
            $grupo = null;
            $noControl = null;
            $curp = null;
            $nombre = null;
            $apellidoPaterno = null;
            $apellidoMaterno = null;
            $asignatura = null;
            $parcial1 = null;
            $parcial2 = null;
            $parcial3 = null;
            $final = null;
            $docente = null;
            $rfcDocente = null;
            $rawJson = null;

            for ($i = $headerIndex + 1; $i < count($rows); $i++) {
                $rawRow = $rows[$i];
                if (sisemss_is_empty_row($rawRow)) {
                    continue;
                }

                $processed++;
                $assoc = sisemss_assoc_by_headers($rawRow, $normalizedHeadersByIndex);

                $periodoValue = $forcedPeriodo ?? sisemss_pick_value($assoc, $aliases['periodo']);
                $carreraValue = sisemss_pick_value($assoc, $aliases['carrera']);
                $semestreValue = sisemss_pick_value($assoc, $aliases['semestre']);
                $grupoValue = sisemss_pick_value($assoc, $aliases['grupo']);
                $asignaturaValue = sisemss_pick_value($assoc, $aliases['asignatura']);

                $nombreValue = sisemss_pick_value($assoc, $aliases['nombre']);
                $apellidoPaternoValue = sisemss_pick_value($assoc, $aliases['apellido_paterno']);
                $apellidoMaternoValue = sisemss_pick_value($assoc, $aliases['apellido_materno']);
                $nombreCompleto = sisemss_pick_value($assoc, $aliases['nombre_completo']);
                if ($nombreValue === '' && $nombreCompleto !== '') {
                    $nombreValue = $nombreCompleto;
                }

                if ($periodoValue === '' || $carreraValue === '' || $semestreValue === '' || $grupoValue === '' || $asignaturaValue === '' || $nombreValue === '') {
                    $skipped++;
                    if (count($warnings) < 20) {
                        $warnings[] = 'Fila ' . ($i + 1) . ': faltan datos obligatorios (periodo/carrera/semestre/grupo/asignatura/nombre).';
                    }
                    continue;
                }

                $noControlValue = sisemss_pick_value($assoc, $aliases['no_control']);
                $curpValue = strtoupper(sisemss_pick_value($assoc, $aliases['curp']));
                if ($curpValue !== '' && preg_match('/^[A-Z0-9]{18}$/', $curpValue) !== 1) {
                    $curpValue = '';
                }

                $docenteValue = sisemss_pick_value($assoc, $aliases['docente']);
                $rfcDocenteValue = strtoupper(sisemss_pick_value($assoc, $aliases['rfc_docente']));

                $p1Value = sisemss_parse_grade(sisemss_pick_value($assoc, $aliases['parcial1']));
                $p2Value = sisemss_parse_grade(sisemss_pick_value($assoc, $aliases['parcial2']));
                $p3Value = sisemss_parse_grade(sisemss_pick_value($assoc, $aliases['parcial3']));
                $finalValue = sisemss_parse_grade(sisemss_pick_value($assoc, $aliases['final']));

                $periodo = $periodoValue;
                $carrera = $carreraValue;
                $semestre = $semestreValue;
                $grupo = $grupoValue;
                $noControl = ($noControlValue === '') ? null : $noControlValue;
                $curp = ($curpValue === '') ? null : $curpValue;
                $nombre = $nombreValue;
                $apellidoPaterno = ($apellidoPaternoValue === '') ? null : $apellidoPaternoValue;
                $apellidoMaterno = ($apellidoMaternoValue === '') ? null : $apellidoMaternoValue;
                $asignatura = $asignaturaValue;
                $parcial1 = ($p1Value === null) ? null : (string)$p1Value;
                $parcial2 = ($p2Value === null) ? null : (string)$p2Value;
                $parcial3 = ($p3Value === null) ? null : (string)$p3Value;
                $final = ($finalValue === null) ? null : (string)$finalValue;
                $docente = ($docenteValue === '') ? null : $docenteValue;
                $rfcDocente = ($rfcDocenteValue === '') ? null : $rfcDocenteValue;
                $rawJson = json_encode($assoc, JSON_UNESCAPED_UNICODE);
                if ($rawJson === false) {
                    $rawJson = null;
                }

                $stmt->bind_param(
                    'sssssssssssssssssss',
                    $periodo,
                    $carrera,
                    $semestre,
                    $grupo,
                    $noControl,
                    $curp,
                    $nombre,
                    $apellidoPaterno,
                    $apellidoMaterno,
                    $asignatura,
                    $parcial1,
                    $parcial2,
                    $parcial3,
                    $final,
                    $docente,
                    $rfcDocente,
                    $lote,
                    $rawJson,
                    $importedBy
                );

                try {
                    $stmt->execute();
                } catch (Throwable $e) {
                    if (sisemss_is_connection_lost_exception($e)) {
                        throw new RuntimeException(
                            'Se perdio la conexion con MySQL durante la importacion. Intenta de nuevo y revisa wait_timeout/max_allowed_packet.',
                            0,
                            $e
                        );
                    }

                    $skipped++;
                    if (count($warnings) < 20) {
                        $warnings[] = 'Fila ' . ($i + 1) . ': error al guardar (' . $e->getMessage() . ').';
                    }
                    continue;
                }

                $saved++;
            }

            $db->commit();
        } catch (Throwable $e) {
            try {
                $db->rollback();
            } catch (Throwable $rollbackError) {
                // Si la conexion ya no esta disponible, rollback puede fallar y solo se reporta el error principal.
            }

            try {
                $stmt->close();
            } catch (Throwable $closeError) {
                // Evita fatal al cerrar un statement sobre conexion caida.
            }

            return [
                'ok' => false,
                'message' => 'La importacion fallo y se revirtio: ' . $e->getMessage(),
            ];
        }

        $stmt->close();

        $message = 'Importacion completada. Lote: ' . $lote
            . ' | Procesadas: ' . $processed
            . ' | Guardadas: ' . $saved
            . ' | Omitidas: ' . $skipped
            . ' | Advertencias: ' . count($warnings);

        return [
            'ok' => true,
            'message' => $message,
            'warnings' => $warnings,
            'summary' => [
                'lote' => $lote,
                'processed' => $processed,
                'saved' => $saved,
                'skipped' => $skipped,
                'warnings' => count($warnings),
            ],
        ];
    }
}

if (!function_exists('sisemss_is_connection_lost_exception')) {
    function sisemss_is_connection_lost_exception(Throwable $e): bool
    {
        $code = (int)$e->getCode();
        if (in_array($code, [2006, 2013, 2055], true)) {
            return true;
        }

        $message = strtolower($e->getMessage());
        return str_contains($message, 'server has gone away')
            || str_contains($message, 'lost connection to mysql server')
            || str_contains($message, 'gone away');
    }
}

if (!function_exists('sisemss_try_reconnect_from_global_config')) {
    function sisemss_try_reconnect_from_global_config(): ?mysqli
    {
        global $servername, $username_db, $password_db, $dbname;

        $host = trim((string)($servername ?? ''));
        $user = trim((string)($username_db ?? ''));
        $database = trim((string)($dbname ?? ''));
        $password = (string)($password_db ?? '');

        if ($host === '' || $user === '' || $database === '') {
            return null;
        }

        try {
            $reconnected = new mysqli($host, $user, $password, $database);
        } catch (Throwable $e) {
            return null;
        }

        if ($reconnected->connect_error) {
            return null;
        }

        if (!$reconnected->set_charset('utf8mb4')) {
            $reconnected->close();
            return null;
        }

        return $reconnected;
    }
}

if (!function_exists('sisemss_upload_error_message')) {
    function sisemss_upload_error_message(int $errorCode): string
    {
        return match ($errorCode) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'El archivo excede el tamano permitido.',
            UPLOAD_ERR_PARTIAL => 'La carga del archivo quedo incompleta.',
            UPLOAD_ERR_NO_FILE => 'No seleccionaste archivo para importar.',
            UPLOAD_ERR_NO_TMP_DIR => 'No hay carpeta temporal para cargas en el servidor.',
            UPLOAD_ERR_CANT_WRITE => 'No se pudo escribir el archivo temporal.',
            UPLOAD_ERR_EXTENSION => 'Una extension del servidor bloqueo la carga del archivo.',
            default => 'Error desconocido al cargar archivo.',
        };
    }
}

if (!function_exists('sisemss_header_aliases')) {
    function sisemss_header_aliases(): array
    {
        return [
            'periodo' => ['periodo', 'periodo_escolar', 'ciclo', 'ciclo_escolar', 'periodo_sisemss'],
            'carrera' => ['carrera', 'carrera_sisemss', 'especialidad', 'especialidad_sisemss'],
            'semestre' => ['semestre', 'semestre_sisemss', 'grado'],
            'grupo' => ['grupo', 'grupo_sisemss', 'grupo_externo', 'grupoo'],
            'no_control' => ['no_control', 'nocontrol', 'numero_control', 'num_control', 'matricula', 'matricula_alumno'],
            'curp' => ['curp', 'curp_alumno'],
            'nombre' => ['nombre', 'nombres', 'nombre_alumno', 'alumno_nombre'],
            'apellido_paterno' => ['apellido_paterno', 'ap_paterno', 'paterno', 'primer_apellido'],
            'apellido_materno' => ['apellido_materno', 'ap_materno', 'materno', 'segundo_apellido'],
            'nombre_completo' => ['alumno', 'nombre_completo', 'nombre_del_alumno', 'estudiante'],
            'asignatura' => ['nombre_asignatura', 'asignatura', 'materia', 'unidad_aprendizaje', 'asignatura_sisemss'],
            'parcial1' => ['parcial1', 'parcial_1', 'p1', 'primer_parcial', 'periodo_1'],
            'parcial2' => ['parcial2', 'parcial_2', 'p2', 'segundo_parcial', 'periodo_2'],
            'parcial3' => ['parcial3', 'parcial_3', 'p3', 'tercer_parcial', 'periodo_3'],
            'final' => ['calificacion', 'calificacion_final', 'final', 'promedio', 'promedio_final'],
            'docente' => ['docente', 'nombre_docente', 'profesor', 'maestro'],
            'rfc_docente' => ['rfc_docente', 'rfc', 'rfc_profesor'],
        ];
    }
}

if (!function_exists('sisemss_bootstrap_phpspreadsheet')) {
    function sisemss_bootstrap_phpspreadsheet(): void
    {
        if (class_exists('\\PhpOffice\\PhpSpreadsheet\\IOFactory')) {
            return;
        }

        $rootPath = dirname(__DIR__, 3);
        $candidates = [
            $rootPath . DIRECTORY_SEPARATOR . 'escolares' . DIRECTORY_SEPARATOR . 'php' . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php',
            $rootPath . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php',
        ];

        foreach ($candidates as $autoloadPath) {
            if (is_file($autoloadPath)) {
                require_once $autoloadPath;
                if (class_exists('\\PhpOffice\\PhpSpreadsheet\\IOFactory')) {
                    return;
                }
            }
        }

        throw new RuntimeException('No se encontro PhpSpreadsheet para leer archivos Excel.');
    }
}

if (!function_exists('sisemss_read_excel_rows')) {
    function sisemss_read_excel_rows(string $filePath): array
    {
        sisemss_bootstrap_phpspreadsheet();

        $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($filePath);
        $reader->setReadDataOnly(true);

        $spreadsheet = $reader->load($filePath);
        $sheet = $spreadsheet->getSheet(0);

        $highestRow = (int)$sheet->getHighestRow();
        $highestColumn = (string)$sheet->getHighestColumn();

        $rows = [];
        for ($row = 1; $row <= $highestRow; $row++) {
            $cells = $sheet->rangeToArray('A' . $row . ':' . $highestColumn . $row, '', true, false, false)[0] ?? [];
            $clean = [];
            foreach ($cells as $cell) {
                $text = (string)$cell;
                $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;
                $clean[] = trim($text);
            }
            $rows[] = $clean;
        }

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        return $rows;
    }
}

if (!function_exists('sisemss_pick_value')) {
    function sisemss_pick_value(array $assocRow, array $aliases): string
    {
        foreach ($aliases as $alias) {
            $value = trim((string)($assocRow[$alias] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }
}

if (!function_exists('sisemss_assoc_by_headers')) {
    function sisemss_assoc_by_headers(array $row, array $normalizedHeadersByIndex): array
    {
        $assoc = [];
        foreach ($row as $index => $value) {
            $header = (string)($normalizedHeadersByIndex[(int)$index] ?? '');
            if ($header === '') {
                continue;
            }

            if (!array_key_exists($header, $assoc)) {
                $assoc[$header] = trim((string)$value);
            }
        }

        return $assoc;
    }
}

if (!function_exists('sisemss_has_any_header')) {
    function sisemss_has_any_header(array $availableHeaders, array $aliases): bool
    {
        $availableMap = array_fill_keys($availableHeaders, true);
        foreach ($aliases as $alias) {
            if (isset($availableMap[$alias])) {
                return true;
            }
        }

        return false;
    }
}

if (!function_exists('sisemss_find_header_row_index')) {
    function sisemss_find_header_row_index(array $rows): int
    {
        foreach ($rows as $index => $row) {
            $nonEmpty = 0;
            foreach ($row as $cell) {
                if (trim((string)$cell) !== '') {
                    $nonEmpty++;
                }
            }

            if ($nonEmpty >= 4) {
                return (int)$index;
            }
        }

        return -1;
    }
}

if (!function_exists('sisemss_is_empty_row')) {
    function sisemss_is_empty_row(array $row): bool
    {
        foreach ($row as $value) {
            if (trim((string)$value) !== '') {
                return false;
            }
        }

        return true;
    }
}

if (!function_exists('sisemss_parse_grade')) {
    function sisemss_parse_grade(string $value): ?float
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $upper = strtoupper($value);
        if (in_array($upper, ['NA', 'N/A', 'NAC', 'NP', 'SD'], true)) {
            return null;
        }

        $normalized = str_replace(',', '.', $value);
        $normalized = preg_replace('/[^0-9.\-]/', '', $normalized);
        if ($normalized === null || $normalized === '' || !is_numeric($normalized)) {
            return null;
        }

        return (float)$normalized;
    }
}

if (!function_exists('sisemss_normalize_header')) {
    function sisemss_normalize_header(string $header): string
    {
        $value = trim($header);
        if ($value === '') {
            return '';
        }

        $value = strtr($value, [
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N',
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        ]);

        $value = strtolower($value);
        $value = preg_replace('/[^a-z0-9]+/', '_', $value);
        if ($value === null) {
            return '';
        }

        return trim($value, '_');
    }
}

if (!function_exists('sisemss_read_csv_rows')) {
    function sisemss_read_csv_rows(string $filePath): array
    {
        $delimiter = sisemss_detect_csv_delimiter($filePath);
        $handle = fopen($filePath, 'rb');
        if ($handle === false) {
            throw new RuntimeException('No se pudo abrir el archivo CSV para lectura.');
        }

        $rows = [];
        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            if (!is_array($row)) {
                continue;
            }

            $cleanRow = [];
            foreach ($row as $cell) {
                $text = (string)$cell;
                $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;
                $cleanRow[] = trim($text);
            }
            $rows[] = $cleanRow;
        }

        fclose($handle);
        return $rows;
    }
}

if (!function_exists('sisemss_detect_csv_delimiter')) {
    function sisemss_detect_csv_delimiter(string $filePath): string
    {
        $sample = file_get_contents($filePath, false, null, 0, 4096);
        if ($sample === false) {
            return ',';
        }

        $candidates = [',', ';', "\t", '|'];
        $best = ',';
        $bestCount = -1;

        foreach ($candidates as $candidate) {
            $count = substr_count($sample, $candidate);
            if ($count > $bestCount) {
                $bestCount = $count;
                $best = $candidate;
            }
        }

        return $best;
    }
}

if (!function_exists('sisemss_read_xlsx_rows')) {
    function sisemss_read_xlsx_rows(string $filePath): array
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('El servidor no tiene ZipArchive habilitado para leer XLSX.');
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException('No se pudo abrir el archivo XLSX.');
        }

        $sharedStrings = sisemss_read_xlsx_shared_strings($zip);
        $sheetPath = sisemss_read_xlsx_first_sheet_path($zip);
        if ($sheetPath === '') {
            $zip->close();
            throw new RuntimeException('No se encontro hoja de datos en el XLSX.');
        }

        $sheetXml = $zip->getFromName($sheetPath);
        $zip->close();

        if ($sheetXml === false || trim($sheetXml) === '') {
            throw new RuntimeException('No se pudo leer contenido de la hoja XLSX.');
        }

        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($sheetXml);
        if ($xml === false || !isset($xml->sheetData)) {
            throw new RuntimeException('El contenido XLSX no tiene estructura valida de filas.');
        }

        $rows = [];
        foreach ($xml->sheetData->row as $rowNode) {
            $row = [];
            foreach ($rowNode->c as $cellNode) {
                $ref = (string)$cellNode['r'];
                $columnIndex = sisemss_excel_column_index_from_reference($ref);
                $type = (string)$cellNode['t'];
                $value = '';

                if ($type === 'inlineStr') {
                    $value = trim((string)($cellNode->is->t ?? ''));
                } else {
                    $raw = trim((string)($cellNode->v ?? ''));
                    if ($type === 's') {
                        $sharedIndex = (int)$raw;
                        $value = (string)($sharedStrings[$sharedIndex] ?? '');
                    } else {
                        $value = $raw;
                    }
                }

                $row[$columnIndex] = $value;
            }

            if ($row === []) {
                $rows[] = [];
                continue;
            }

            ksort($row);
            $maxIndex = max(array_keys($row));
            $flat = array_fill(0, $maxIndex + 1, '');
            foreach ($row as $index => $cellValue) {
                $text = preg_replace('/^\xEF\xBB\xBF/', '', (string)$cellValue);
                $flat[$index] = trim((string)$text);
            }

            $rows[] = $flat;
        }

        return $rows;
    }
}

if (!function_exists('sisemss_read_xlsx_shared_strings')) {
    function sisemss_read_xlsx_shared_strings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false || trim($xml) === '') {
            return [];
        }

        libxml_use_internal_errors(true);
        $shared = simplexml_load_string($xml);
        if ($shared === false) {
            return [];
        }

        $result = [];
        foreach ($shared->si as $item) {
            if (isset($item->t)) {
                $result[] = trim((string)$item->t);
                continue;
            }

            $text = '';
            if (isset($item->r)) {
                foreach ($item->r as $run) {
                    $text .= (string)($run->t ?? '');
                }
            }
            $result[] = trim($text);
        }

        return $result;
    }
}

if (!function_exists('sisemss_read_xlsx_first_sheet_path')) {
    function sisemss_read_xlsx_first_sheet_path(ZipArchive $zip): string
    {
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($workbookXml === false || $relsXml === false) {
            return '';
        }

        libxml_use_internal_errors(true);
        $workbook = simplexml_load_string($workbookXml);
        $rels = simplexml_load_string($relsXml);

        if ($workbook === false || $rels === false) {
            return '';
        }

        $workbook->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $workbook->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $rels->registerXPathNamespace('pr', 'http://schemas.openxmlformats.org/package/2006/relationships');

        $sheetNodes = $workbook->xpath('//m:sheets/m:sheet');
        if (!is_array($sheetNodes) || $sheetNodes === []) {
            return '';
        }

        $firstSheet = $sheetNodes[0];
        $attrs = $firstSheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $relationshipId = (string)($attrs['id'] ?? '');
        if ($relationshipId === '') {
            return '';
        }

        $relNodes = $rels->xpath('//pr:Relationship');
        if (!is_array($relNodes)) {
            return '';
        }

        foreach ($relNodes as $relNode) {
            $id = (string)($relNode['Id'] ?? '');
            if ($id !== $relationshipId) {
                continue;
            }

            $target = (string)($relNode['Target'] ?? '');
            if ($target === '') {
                return '';
            }

            if (str_starts_with($target, '/')) {
                return ltrim($target, '/');
            }

            return 'xl/' . ltrim($target, '/');
        }

        return '';
    }
}

if (!function_exists('sisemss_excel_column_index_from_reference')) {
    function sisemss_excel_column_index_from_reference(string $reference): int
    {
        if ($reference === '') {
            return 0;
        }

        if (!preg_match('/^[A-Z]+/i', $reference, $matches)) {
            return 0;
        }

        $letters = strtoupper((string)$matches[0]);
        $index = 0;
        $length = strlen($letters);
        for ($i = 0; $i < $length; $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - 64);
        }

        return max(0, $index - 1);
    }
}
