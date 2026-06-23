<?php
session_name('CLUBDEPORTIVOSESSID');
session_start();
include '../../config/conexion.php';

if (!isset($_SESSION['username']) || ($_SESSION['rol'] ?? '') !== 'admin') {
    echo "Acceso denegado.";
    exit;
}

$id = $_GET['id'] ?? '';
if ($id === '' || !ctype_digit($id)) {
    echo "Factura no válida.";
    exit;
}

$stmt = $conn->prepare("
    SELECT 
        p.id_pago,
        p.fecha_pago,
        p.concepto,
        p.valor,
        p.metodo,
        p.observacion,
        dep.documento AS dep_documento,
        dep.nombres AS dep_nombres,
        dep.apellidos AS dep_apellidos,
        dep.nivel AS dep_nivel
    FROM pagos p
    LEFT JOIN deportista dep ON dep.documento = p.documento_deportista
    WHERE p.id_pago = ?
    LIMIT 1
");
$stmt->bind_param("i", $id);
$stmt->execute();
$factura = $stmt->get_result()->fetch_assoc();

if (!$factura) {
    echo "Factura no encontrada.";
    exit;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../../public/assets/css/estilos.css">
    <title>Factura #<?= (int)$factura['id_pago'] ?></title>
</head>
<body>
<div class="container py-3">
    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
        <h3 class="mb-0">Comprobante de pago</h3>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-light" type="button" onclick="volverAtras()">Atrás</button>
            <button class="btn btn-danger" onclick="window.print()">Imprimir</button>
        </div>
    </div>

    <div class="card p-3">
        <div class="row g-3 align-items-center">
            <div class="col-md-6">
                <div class="fs-4 fw-bold">Club Deportivo</div>
            </div>
            <div class="col-md-6 text-md-end">
                <div class="fs-5 fw-semibold">Club Deportivo</div>
                <div class="text-muted">Comprobante de pago</div>
                <div class="mt-2">
                    <span class="badge bg-danger">N° <?= (int)$factura['id_pago'] ?></span>
                </div>
            </div>
        </div>

        <hr class="my-3">

        <div class="row g-3">
            <div class="col-md-6">
                <div class="text-muted">Deportista</div>
                <div class="fw-semibold">
                    <?= htmlspecialchars(trim(($factura['dep_nombres'] ?? '') . ' ' . ($factura['dep_apellidos'] ?? '')) ?: ($factura['dep_documento'] ?? '')) ?>
                </div>
                <div class="text-muted">
                    Documento: <?= htmlspecialchars($factura['dep_documento'] ?? '') ?>
                </div>
                <div class="text-muted">
                    Categoría: <?= htmlspecialchars($factura['dep_nivel'] ?? '') ?>
                </div>
            </div>
            <div class="col-md-6 text-md-end">
                <div class="text-muted">Fecha</div>
                <div class="fw-semibold"><?= htmlspecialchars($factura['fecha_pago']) ?></div>
                <div class="text-muted mt-2">Método</div>
                <div class="fw-semibold"><?= htmlspecialchars($factura['metodo']) ?></div>
            </div>
        </div>

        <div class="table-responsive mt-3">
            <table class="table table-striped align-middle">
                <thead>
                    <tr>
                        <th>Concepto</th>
                        <th class="text-end">Valor</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><?= htmlspecialchars($factura['concepto']) ?></td>
                        <td class="text-end">$ <?= number_format((float)$factura['valor'], 2, ',', '.') ?></td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr>
                        <th class="text-end">Total</th>
                        <th class="text-end">$ <?= number_format((float)$factura['valor'], 2, ',', '.') ?></th>
                    </tr>
                </tfoot>
            </table>
        </div>

        <?php if (trim((string)($factura['observacion'] ?? '')) !== ''): ?>
            <div class="mt-2">
                <div class="text-muted">Observación</div>
                <div><?= htmlspecialchars($factura['observacion']) ?></div>
            </div>
        <?php endif; ?>
    </div>
</div>
<script>
function volverAtras() {
    if (window.history.length > 1) {
        window.history.back();
        return;
    }
    if (window.opener) {
        window.close();
        return;
    }
    window.location.href = 'listar.php';
}
</script>
</body>
</html>
