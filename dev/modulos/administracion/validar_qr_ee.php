<?php
declare(strict_types=1);

require_once __DIR__ . '/../../conexion.php';

function qr_ee_h(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$docenteId = isset($_GET['docente']) ? (int)$_GET['docente'] : 0;
$sis = trim((string)($_GET['sis'] ?? ''));
$periodo = trim((string)($_GET['periodo'] ?? ''));
$parcial = strtoupper(trim((string)($_GET['parcial'] ?? '')));
$token = trim((string)($_GET['token'] ?? ''));

$secret = 'clave_interna_segura_242';
$valid = false;
$message = 'Datos incompletos para validar el documento.';

if ($docenteId > 0 && $sis !== '' && $periodo !== '' && $parcial !== '' && $token !== '') {
    $tokenEsperado = hash('sha256', $docenteId . $sis . $periodo . $parcial . $secret);
    if (hash_equals($tokenEsperado, $token)) {
        $valid = true;
        $message = 'Documento valido y emitido por el sistema ERP CBTis 242.';
    } else {
        $message = 'Token invalido. El documento no pudo ser verificado.';
    }
}

$docenteNombre = 'No encontrado';
$numeroEmpleado = $sis;

if ($valid) {
    $stmt = $link->prepare(
        'SELECT
            d.numero_empleado,
            CONCAT_WS(" ", p.nombre, p.apellido_paterno, p.apellido_materno) AS docente_nombre
         FROM docentes d
         LEFT JOIN personas p ON p.id = d.persona_id
         WHERE d.id = ?
         LIMIT 1'
    );

    if ($stmt instanceof mysqli_stmt) {
        $stmt->bind_param('i', $docenteId);
        if ($stmt->execute()) {
            $result = $stmt->get_result();
            $row = $result ? $result->fetch_assoc() : null;
            if (is_array($row)) {
                $docenteNombre = trim((string)($row['docente_nombre'] ?? ''));
                if ($docenteNombre === '') {
                    $docenteNombre = 'Docente #' . $docenteId;
                }

                $dbSis = trim((string)($row['numero_empleado'] ?? ''));
                if ($dbSis !== '') {
                    $numeroEmpleado = $dbSis;
                }
            }
        }
        $stmt->close();
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Validacion QR | ERP CBTis 242</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            min-height: 100vh;
            background: linear-gradient(135deg, #f5f7fa 0%, #dfe9f3 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
            padding: 16px;
        }

        .card-wrap {
            width: 100%;
            max-width: 760px;
        }

        .badge-state {
            font-size: 0.85rem;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }
    </style>
</head>
<body>
    <div class="card shadow-sm card-wrap">
        <div class="card-header d-flex justify-content-between align-items-center">
            <strong>Verificacion de Documento</strong>
            <?php if ($valid): ?>
                <span class="badge text-bg-success badge-state">Valido</span>
            <?php else: ?>
                <span class="badge text-bg-danger badge-state">Invalido</span>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <h5 class="card-title mb-3">ERP CBTis 242 - Analisis de Eficiencia y Eficacia</h5>
            <p class="mb-3"><?php echo qr_ee_h($message); ?></p>

            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-0">
                    <tbody>
                        <tr>
                            <th style="width: 28%;">ID Docente</th>
                            <td><?php echo qr_ee_h((string)$docenteId); ?></td>
                        </tr>
                        <tr>
                            <th>Docente</th>
                            <td><?php echo qr_ee_h($docenteNombre); ?></td>
                        </tr>
                        <tr>
                            <th>Numero Empleado</th>
                            <td><?php echo qr_ee_h($numeroEmpleado); ?></td>
                        </tr>
                        <tr>
                            <th>Periodo</th>
                            <td><?php echo qr_ee_h($periodo); ?></td>
                        </tr>
                        <tr>
                            <th>Parcial</th>
                            <td><?php echo qr_ee_h($parcial); ?></td>
                        </tr>
                        <tr>
                            <th>Codigo Token</th>
                            <td style="word-break: break-all"><?php echo qr_ee_h($token); ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <p class="text-muted small mt-3 mb-0">
                Esta validacion confirma que el codigo QR corresponde a un documento generado por el sistema y no ha sido alterado.
            </p>
        </div>
    </div>
</body>
</html>
