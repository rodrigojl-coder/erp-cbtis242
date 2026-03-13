<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/DocentePortal.php';
require_once __DIR__ . '/_reportes_docente_shared.php';

auth_require_login('/dev');

$currentUser = auth_current_user() ?? [
    'name' => 'Usuario',
    'role' => 'ROL',
    'is_superrole' => false,
];

$canAdminAccess = auth_can_access_module('administracion', $currentUser);
$isDocenteAccess = ((string)($currentUser['role'] ?? '') === 'DOCENTE')
    && auth_can_access_module('docentes', $currentUser);

$docenteLockedId = 0;
if (!$canAdminAccess) {
    if (!$isDocenteAccess) {
        header('Location: /dev/index.php?denied=1');
        exit;
    }

    $docenteContext = docente_fetch_context($link, $currentUser);
    if (!is_array($docenteContext)) {
        http_response_code(403);
        echo 'Tu usuario no esta vinculado a un docente activo para generar este reporte.';
        exit;
    }

    $docenteLockedId = (int)($docenteContext['docente_id'] ?? 0);
    if ($docenteLockedId <= 0) {
        http_response_code(403);
        echo 'No se encontro un identificador de docente valido para tu cuenta.';
        exit;
    }
}

$fpdfPath = __DIR__ . '/../../../aspirantes/fpdf/fpdf.php';
if (!is_file($fpdfPath)) {
    http_response_code(500);
    echo 'No se encontro la libreria FPDF en el servidor.';
    exit;
}

require_once $fpdfPath;

$qrLibPath = __DIR__ . '/../../../orientacion/phpqrcode/qrlib.php';
if (!is_file($qrLibPath)) {
    http_response_code(500);
    echo 'No se encontro la libreria para generar codigos QR en el servidor.';
    exit;
}
require_once $qrLibPath;

$filters = reportes_docente_parse_filters($_GET);
if ($docenteLockedId > 0) {
    $filters['docente_id'] = $docenteLockedId;
}

if ($filters['periodo'] === '') {
    http_response_code(400);
    echo 'Selecciona un periodo para exportar el reporte.';
    exit;
}

$requiredStructures = [
    'vw_sisemss_calificaciones_resueltas',
    'docentes',
    'personas',
    'carreras',
    'grupos',
    'periodos_escolares',
    'membretadas',
];
$missingStructures = reportes_docente_required_structures_missing($link, $requiredStructures);
if ($missingStructures !== []) {
    http_response_code(500);
    echo 'No se puede exportar PDF. Faltan estructuras: ' . implode(', ', $missingStructures);
    exit;
}

$rows = reportes_docente_fetch_eficiencia($link, $filters);
$options = reportes_docente_fetch_options($link);

if (!function_exists('reporte_ee_pdf_text')) {
    function reporte_ee_pdf_text(string $value): string
    {
        return utf8_decode($value);
    }
}

if (!function_exists('reporte_ee_pdf_base_url')) {
    function reporte_ee_pdf_base_url(): string
    {
        $scheme = 'http';
        $https = strtolower((string)($_SERVER['HTTPS'] ?? ''));
        if ($https !== '' && $https !== 'off' && $https !== '0') {
            $scheme = 'https';
        } elseif (!empty($_SERVER['REQUEST_SCHEME'])) {
            $scheme = (string)$_SERVER['REQUEST_SCHEME'];
        }

        $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
        if ($host === '') {
            return 'https://cbtis242.edu.mx';
        }

        return $scheme . '://' . $host;
    }
}

if (!function_exists('reporte_ee_pdf_fetch_vigente_horizontal')) {
    function reporte_ee_pdf_fetch_vigente_horizontal(mysqli $db): ?string
    {
        $result = $db->query(
            'SELECT archivo
             FROM membretadas
             WHERE orientacion = "HORIZONTAL"
               AND activa = 1
               AND es_vigente = 1
             ORDER BY updated_at DESC, id DESC
             LIMIT 1'
        );

        if (!$result) {
            return null;
        }

        $row = $result->fetch_assoc();
        if (!is_array($row)) {
            return null;
        }

        $fileName = basename(trim((string)($row['archivo'] ?? '')));
        if ($fileName === '' || $fileName === '.' || $fileName === '..') {
            return null;
        }

        $path = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'membretadas' . DIRECTORY_SEPARATOR . $fileName;
        if (!is_file($path)) {
            return null;
        }

        $extension = strtolower((string)pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
            return null;
        }

        return $path;
    }
}

if (!function_exists('reporte_ee_pdf_group_by_docente')) {
    function reporte_ee_pdf_group_by_docente(array $rows): array
    {
        $grouped = [];

        foreach ($rows as $row) {
            $docenteId = (int)($row['docente_id_local'] ?? 0);
            $docenteNombre = trim((string)($row['docente_nombre'] ?? ''));
            if ($docenteNombre === '') {
                $docenteNombre = 'Docente #' . $docenteId;
            }

            $key = $docenteId . '|' . $docenteNombre;
            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'docente_id' => $docenteId,
                    'docente_nombre' => $docenteNombre,
                    'rows' => [],
                ];
            }

            $grouped[$key]['rows'][] = $row;
        }

        return array_values($grouped);
    }
}

$membretePath = reporte_ee_pdf_fetch_vigente_horizontal($link);
if ($membretePath === null) {
    http_response_code(500);
    echo 'No se encontro una membretada horizontal vigente disponible (JPG/PNG) para generar el reporte.';
    exit;
}

$docenteMap = [];
foreach ($options['docentes'] as $docenteOption) {
    $docenteId = (int)($docenteOption['id'] ?? 0);
    if ($docenteId <= 0) {
        continue;
    }

    $docenteMap[$docenteId] = [
        'nombre' => trim((string)($docenteOption['nombre_completo'] ?? '')),
        'numero_empleado' => trim((string)($docenteOption['numero_empleado'] ?? '')),
    ];
}

$docenteGroups = reporte_ee_pdf_group_by_docente($rows);
if ($docenteGroups === [] && (int)$filters['docente_id'] > 0) {
    $selectedDocenteId = (int)$filters['docente_id'];
    $selectedDocenteLabel = $docenteMap[$selectedDocenteId]['nombre'] ?? ('Docente #' . $selectedDocenteId);
    if ($selectedDocenteLabel === '') {
        $selectedDocenteLabel = 'Docente #' . $selectedDocenteId;
    }

    $docenteGroups[] = [
        'docente_id' => $selectedDocenteId,
        'docente_nombre' => $selectedDocenteLabel,
        'rows' => [],
    ];
}

class ReporteEEPdf extends FPDF
{
    public string $membretePath = '';

    public function Header(): void
    {
        if ($this->membretePath !== '' && is_file($this->membretePath)) {
            $this->Image($this->membretePath, 0, 0, 297, 210);
        }
    }

    public function Footer(): void
    {
        $this->SetY(-8);
        $this->SetFont('Arial', 'I', 8);
        $this->Cell(0, 6, reporte_ee_pdf_text('ERP CBTIS 242 | Pagina ' . $this->PageNo()), 0, 0, 'R');
    }

    public function tableHeader(): void
    {
        $this->SetFont('Arial', 'B', 8);
        $this->SetFillColor(106, 0, 48);
        $this->SetTextColor(255, 255, 255);

        $this->Cell(28, 7, reporte_ee_pdf_text('GRUPO'), 1, 0, 'C', true);
        $this->Cell(120, 7, reporte_ee_pdf_text('ASIGNATURA'), 1, 0, 'C', true);
        $this->Cell(18, 7, reporte_ee_pdf_text('ALUMNOS'), 1, 0, 'C', true);
        $this->Cell(18, 7, reporte_ee_pdf_text('APROB.'), 1, 0, 'C', true);
        $this->Cell(20, 7, reporte_ee_pdf_text('REPROB.'), 1, 0, 'C', true);
        $this->Cell(22, 7, reporte_ee_pdf_text('% REPROB.'), 1, 0, 'C', true);
        $this->Cell(22, 7, reporte_ee_pdf_text('PROMEDIO'), 1, 1, 'C', true);

        $this->SetTextColor(0, 0, 0);
        $this->SetFont('Arial', '', 8);
    }

    public function rowMulti(array $data): void
    {
        $widths = [28, 120, 18, 18, 20, 22, 22];
        $aligns = ['C', 'L', 'C', 'C', 'C', 'C', 'C'];

        $maxLines = 1;
        for ($i = 0; $i < count($data); $i++) {
            $maxLines = max($maxLines, $this->nbLines($widths[$i], (string)$data[$i]));
        }

        $height = 5 * $maxLines;
        $this->checkPageBreak($height);

        for ($i = 0; $i < count($data); $i++) {
            $x = $this->GetX();
            $y = $this->GetY();
            $this->Rect($x, $y, $widths[$i], $height);
            $this->MultiCell($widths[$i], 5, reporte_ee_pdf_text((string)$data[$i]), 0, $aligns[$i]);
            $this->SetXY($x + $widths[$i], $y);
        }

        $this->Ln($height);
    }

    public function checkPageBreak(float $height): void
    {
        if ($this->GetY() + $height <= $this->PageBreakTrigger) {
            return;
        }

        $this->AddPage($this->CurOrientation);
        $this->tableHeader();
    }

    public function nbLines(float $width, string $text): int
    {
        $cw = &$this->CurrentFont['cw'];
        if ($width == 0) {
            $width = $this->w - $this->rMargin - $this->x;
        }

        $wmax = ($width - 2 * $this->cMargin) * 1000 / $this->FontSize;
        $s = str_replace("\r", '', $text);
        $nb = strlen($s);
        if ($nb > 0 && $s[$nb - 1] === "\n") {
            $nb--;
        }

        $sep = -1;
        $i = 0;
        $j = 0;
        $l = 0;
        $nl = 1;

        while ($i < $nb) {
            $c = $s[$i];
            if ($c === "\n") {
                $i++;
                $sep = -1;
                $j = $i;
                $l = 0;
                $nl++;
                continue;
            }

            if ($c === ' ') {
                $sep = $i;
            }

            $l += $cw[$c] ?? 0;
            if ($l > $wmax) {
                if ($sep === -1) {
                    if ($i === $j) {
                        $i++;
                    }
                } else {
                    $i = $sep + 1;
                }
                $sep = -1;
                $j = $i;
                $l = 0;
                $nl++;
            } else {
                $i++;
            }
        }

        return $nl;
    }
}

$pdf = new ReporteEEPdf('L', 'mm', 'A4');
$pdf->SetMargins(10, 10, 10);
$pdf->SetAutoPageBreak(true, 10);
$pdf->membretePath = $membretePath;

$baseUrl = rtrim(reporte_ee_pdf_base_url(), '/');
$validatorBaseUrl = $baseUrl . '/dev/modulos/administracion/validar_qr_ee.php';
$tokenSecret = 'clave_interna_segura_242';
$periodo = (string)$filters['periodo'];
$parcial = (string)$filters['parcial'];
$parcialLabel = reportes_docente_parcial_label($parcial);
$fechaLabel = date('d/m/Y H:i');

$qrDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'temp_qr';
if (!is_dir($qrDir)) {
    if (!mkdir($qrDir, 0775, true) && !is_dir($qrDir)) {
        http_response_code(500);
        echo 'No se pudo preparar el directorio temporal para codigos QR.';
        exit;
    }
}

foreach ($docenteGroups as $group) {
    $docenteId = (int)($group['docente_id'] ?? 0);
    $docenteNombre = trim((string)($group['docente_nombre'] ?? ''));
    if ($docenteNombre === '') {
        $docenteNombre = 'Docente #' . $docenteId;
    }

    $numeroEmpleado = trim((string)($docenteMap[$docenteId]['numero_empleado'] ?? ''));
    if ($numeroEmpleado === '') {
        $numeroEmpleado = 'DOC' . str_pad((string)$docenteId, 8, '0', STR_PAD_LEFT);
    }

    $docRows = $group['rows'] ?? [];
    if (!is_array($docRows)) {
        $docRows = [];
    }

    $pdf->AddPage();
    $pdf->SetY(24);
    $pdf->SetFont('Arial', 'B', 14);
    $pdf->Cell(0, 8, reporte_ee_pdf_text('ANALISIS DE EFICIENCIA Y EFICACIA'), 0, 1, 'C');

    $pdf->SetFont('Arial', 'B', 11);
    $pdf->Cell(0, 6, reporte_ee_pdf_text('Docente: ' . $docenteNombre), 0, 1, 'L');

    $pdf->SetFont('Arial', '', 10);
    $pdf->Cell(0, 6, reporte_ee_pdf_text('Periodo: ' . $periodo), 0, 1, 'L');
    $pdf->Cell(0, 6, reporte_ee_pdf_text('Parcial: ' . $parcialLabel . '   Fecha: ' . $fechaLabel), 0, 1, 'L');
    $pdf->Ln(3);

    $pdf->tableHeader();

    if ($docRows === []) {
        $pdf->SetFont('Arial', '', 9);
        $pdf->Cell(248, 7, reporte_ee_pdf_text('Sin registros disponibles para este docente con los filtros seleccionados.'), 1, 1, 'C');
    } else {
        foreach ($docRows as $row) {
            $total = (int)($row['total_registros'] ?? 0);
            $aprob = (int)($row['aprobados'] ?? 0);
            $reprob = (int)($row['reprobados'] ?? 0);
            $porcReprob = $total > 0 ? round(($reprob / $total) * 100, 2) : 0.0;

            $grupoLocal = trim((string)($row['grupo_local'] ?? ''));
            $grupoLabel = $grupoLocal;
            if ($grupoLabel === '') {
                $grupoLabel = 'SIN_GRUPO';
            }

            $pdf->rowMulti([
                $grupoLabel,
                (string)($row['materia_nombre'] ?? 'Sin materia'),
                (string)$total,
                (string)$aprob,
                (string)$reprob,
                number_format($porcReprob, 2) . '%',
                ($row['promedio'] === null) ? 'NA' : number_format((float)$row['promedio'], 2),
            ]);
        }
    }

    $pdf->Ln(5);
    $pdf->SetFont('Arial', 'I', 8);
    $pdf->Cell(0, 5, reporte_ee_pdf_text('* Documento generado automaticamente por el sistema del CBTis 242 (Docente: ' . $docenteNombre . ')'), 0, 1, 'L');
    $pdf->Cell(0, 5, reporte_ee_pdf_text('* Respaldo y trazabilidad garantizados por registro interno'), 0, 1, 'L');

    $token = hash('sha256', $docenteId . $numeroEmpleado . $periodo . $parcial . $tokenSecret);
    $qrUrl = $validatorBaseUrl . '?' . http_build_query([
        'docente' => $docenteId,
        'sis' => $numeroEmpleado,
        'periodo' => $periodo,
        'parcial' => $parcial,
        'token' => $token,
    ]);

    $qrFile = $qrDir . DIRECTORY_SEPARATOR . 'qr_ee_' . md5($qrUrl) . '.png';
    QRcode::png($qrUrl, $qrFile, QR_ECLEVEL_L, 4);

    if (is_file($qrFile)) {
        $pageWidth = $pdf->GetPageWidth();
        $pageHeight = $pdf->GetPageHeight();
        $pdf->Image($qrFile, $pageWidth - 40, $pageHeight - 40, 28, 28);
        @unlink($qrFile);
    } else {
        http_response_code(500);
        echo 'No fue posible generar el codigo QR para la validacion del documento.';
        exit;
    }
}

if ($docenteGroups === []) {
    $pdf->AddPage();
    $pdf->SetY(30);
    $pdf->SetFont('Arial', 'B', 12);
    $pdf->Cell(0, 10, reporte_ee_pdf_text('ANALISIS DE EFICIENCIA Y EFICACIA'), 0, 1, 'C');
    $pdf->SetFont('Arial', '', 10);
    $pdf->Cell(0, 8, reporte_ee_pdf_text('No se encontraron docentes para los filtros seleccionados.'), 1, 1, 'C');
}

$periodoSlug = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)$filters['periodo']);
if (!is_string($periodoSlug) || $periodoSlug === '') {
    $periodoSlug = date('Ymd');
}

$filename = 'Reporte_EE_' . $periodoSlug . '_' . (string)$filters['parcial'] . '.pdf';
$pdf->Output('I', $filename);
exit;
