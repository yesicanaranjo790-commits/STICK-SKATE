<?php
session_name('CLUBDEPORTIVOSESSID');
session_start();
include '../../config/conexion.php';

if (!isset($_SESSION['username']) || ($_SESSION['rol'] ?? '') !== 'admin') {
    echo "Acceso denegado.";
    exit;
}

$crearTabla = "CREATE TABLE IF NOT EXISTS inscripciones (
    id_inscripcion INT AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(40) NOT NULL UNIQUE,
    nombre_nino VARCHAR(160) NOT NULL,
    nombre_padre VARCHAR(160) DEFAULT NULL,
    telefono VARCHAR(30) DEFAULT NULL,
    fecha_pago DATE NOT NULL,
    valor DECIMAL(10,2) NOT NULL,
    metodo ENUM('Efectivo','Transferencia','Otro') NOT NULL DEFAULT 'Efectivo',
    observacion VARCHAR(255) DEFAULT NULL,
    estado ENUM('pendiente_datos','completada','cancelada') NOT NULL DEFAULT 'pendiente_datos',
    documento_deportista VARCHAR(20) DEFAULT NULL,
    id_pago INT DEFAULT NULL,
    id_usuario INT DEFAULT NULL,
    completed_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
)";
$conn->query($crearTabla);

$id = trim((string)($_GET['id'] ?? ''));
if ($id === '' || !ctype_digit($id)) {
    echo "Factura no valida.";
    exit;
}

$stmt = $conn->prepare("SELECT id_inscripcion, codigo, nombre_nino, nombre_padre, telefono, fecha_pago, valor, metodo, observacion, estado, documento_deportista FROM inscripciones WHERE id_inscripcion = ? LIMIT 1");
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
    <title>Inscripcion #<?= (int)$factura['id_inscripcion'] ?></title>
</head>
<body>
<div class="container py-3">
    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
        <h3 class="mb-0">Comprobante de inscripcion</h3>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-light" type="button" onclick="volverAtras()">Atras</button>
            <button class="btn btn-danger" onclick="window.print()">Imprimir</button>
        </div>
    </div>

    <div class="card p-3">
        <div class="row g-3 align-items-center">
            <div class="col-md-6">
                <div class="fs-4 fw-bold">Club Deportivo</div>
                <div class="text-muted mt-1">Pago inicial de inscripcion</div>
            </div>
            <div class="col-md-6 text-md-end">
                <div class="fs-5 fw-semibold">Codigo de inscripcion</div>
                <div class="mt-2">
                    <span class="badge bg-danger fs-6"><?= htmlspecialchars((string)$factura['codigo']) ?></span>
                </div>
                <div class="text-muted mt-2">Entrega este codigo al padre para completar los datos en la pagina principal.</div>
            </div>
        </div>

        <hr class="my-3">

        <div class="row g-3">
            <div class="col-md-6">
                <div class="text-muted">Nino</div>
                <div class="fw-semibold"><?= htmlspecialchars((string)$factura['nombre_nino']) ?></div>
                <div class="text-muted mt-2">Padre o acudiente</div>
                <div class="fw-semibold"><?= htmlspecialchars((string)($factura['nombre_padre'] ?? '')) ?: 'No registrado' ?></div>
                <div class="text-muted mt-2">Telefono</div>
                <div class="fw-semibold"><?= htmlspecialchars((string)($factura['telefono'] ?? '')) ?: 'No registrado' ?></div>
            </div>
            <div class="col-md-6 text-md-end">
                <div class="text-muted">Fecha</div>
                <div class="fw-semibold"><?= htmlspecialchars((string)$factura['fecha_pago']) ?></div>
                <div class="text-muted mt-2">Metodo</div>
                <div class="fw-semibold"><?= htmlspecialchars((string)$factura['metodo']) ?></div>
                <div class="text-muted mt-2">Estado</div>
                <div class="fw-semibold text-capitalize"><?= htmlspecialchars((string)$factura['estado']) ?></div>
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
                        <td>Inscripcion inicial</td>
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
                <div class="text-muted">Observacion</div>
                <div><?= htmlspecialchars((string)$factura['observacion']) ?></div>
            </div>
        <?php endif; ?>

        <?php if (trim((string)($factura['documento_deportista'] ?? '')) !== ''): ?>
            <div class="alert alert-success mt-3 mb-0">
                Esta inscripcion ya fue completada con el documento <?= htmlspecialchars((string)$factura['documento_deportista']) ?>.
            </div>
        <?php else: ?>
            <div class="alert alert-warning mt-3 mb-0">
                El padre debe ingresar este codigo en la pagina principal para completar la informacion del estudiante.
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
    window.location.href = 'inscripciones.php';
}
</script>
</body>
</html>
