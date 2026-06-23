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
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_inscripcion_documento (documento_deportista),
    INDEX idx_inscripcion_estado (estado)
)";
$conn->query($crearTabla);

$mensaje = '';
$tipo = 'success';
$codigoGenerado = '';
$idInscripcion = 0;

$generarCodigo = function (mysqli $conn): string {
    for ($i = 0; $i < 10; $i++) {
        $codigo = 'INS-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $q = $conn->prepare("SELECT id_inscripcion FROM inscripciones WHERE codigo = ? LIMIT 1");
        if (!$q) {
            return $codigo;
        }
        $q->bind_param("s", $codigo);
        $q->execute();
        $res = $q->get_result();
        if (!$res || $res->num_rows === 0) {
            return $codigo;
        }
    }
    return 'INS-' . date('YmdHis');
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombreDeportista = trim((string)($_POST['nombre_nino'] ?? ''));
    $nombreAcudiente = trim((string)($_POST['nombre_padre'] ?? ''));
    $telefono = trim((string)($_POST['telefono'] ?? ''));
    $idUsuario = (int)($_SESSION['id_usuario'] ?? 0);

    if ($nombreDeportista === '' || $nombreAcudiente === '' || $telefono === '') {
        $mensaje = 'Completa nombre del deportista, acudiente y telefono.';
        $tipo = 'danger';
    } else {
        $codigoGenerado = $generarCodigo($conn);
        $fechaPago = date('Y-m-d');
        $valor = 0.00;
        $metodo = 'Otro';
        $observacion = 'Codigo generado por administracion para completar inscripcion despues del pago.';

        $stmt = $conn->prepare("INSERT INTO inscripciones (codigo, nombre_nino, nombre_padre, telefono, fecha_pago, valor, metodo, observacion, id_usuario) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param(
                "sssssdssi",
                $codigoGenerado,
                $nombreDeportista,
                $nombreAcudiente,
                $telefono,
                $fechaPago,
                $valor,
                $metodo,
                $observacion,
                $idUsuario
            );

            if ($stmt->execute()) {
                $idInscripcion = (int)$conn->insert_id;
                $mensaje = 'Codigo generado correctamente. Entrega este codigo a la familia para que complete los datos del deportista.';
            } else {
                $mensaje = 'No se pudo generar el codigo.';
                $tipo = 'danger';
            }
        } else {
            $mensaje = 'No se pudo preparar el registro de inscripcion.';
            $tipo = 'danger';
        }
    }
}

$recientes = [];
$qRec = $conn->query("SELECT id_inscripcion, codigo, nombre_nino, nombre_padre, telefono, estado, created_at FROM inscripciones ORDER BY id_inscripcion DESC LIMIT 12");
if ($qRec) {
    while ($row = $qRec->fetch_assoc()) {
        $recientes[] = $row;
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrar Deportista</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../../public/assets/css/estilos.css">
</head>
<body class="modulo">
<div class="container py-3">
    <div class="card p-3 mb-3">
        <h3 class="mb-0">Registrar Deportista</h3>
        <div class="text-muted mt-1">Registro rapido para personas que ya pagaron la inscripcion. Solo generas el codigo y se lo entregas para que completen los datos desde la pagina principal.</div>
    </div>

    <?php if($mensaje !== ''): ?>
        <div class="alert alert-<?= htmlspecialchars($tipo) ?>"><?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>

    <?php if ($codigoGenerado !== ''): ?>
        <div class="card p-3 mb-3">
            <div class="row g-3 align-items-center">
                <div class="col-lg-8">
                    <div class="small text-uppercase">Codigo listo para entregar</div>
                    <div class="fs-4 fw-bold mt-1"><?= htmlspecialchars($codigoGenerado) ?></div>
                    <div class="text-muted mt-2">Comparte este codigo con la familia para que complete el formulario en la landing del club.</div>
                </div>
                <div class="col-lg-4 text-lg-end">
                    <?php if ($idInscripcion > 0): ?>
                        <a class="btn btn-outline-light" href="../pagos/factura_inscripcion.php?id=<?= $idInscripcion ?>" target="_blank">Ver comprobante</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card p-3">
                <form method="POST" class="row g-3">
                    <div class="col-12">
                        <label class="form-label">Nombre del deportista</label>
                        <input type="text" name="nombre_nino" class="form-control" required value="<?= htmlspecialchars((string)($_POST['nombre_nino'] ?? '')) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Acudiente</label>
                        <input type="text" name="nombre_padre" class="form-control" required value="<?= htmlspecialchars((string)($_POST['nombre_padre'] ?? '')) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Numero de telefono</label>
                        <input type="text" name="telefono" class="form-control" required value="<?= htmlspecialchars((string)($_POST['telefono'] ?? '')) ?>">
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-danger">Generar codigo</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card p-3 h-100">
                <h5 class="mb-2">Como funciona</h5>
                <ul class="mb-0 text-muted" style="line-height:1.7;">
                    <li>El administrador registra solo los datos basicos.</li>
                    <li>El sistema genera un codigo unico automaticamente.</li>
                    <li>La familia recibe el codigo y entra a la pagina principal.</li>
                    <li>Con ese codigo completa documento, fotos y datos del estudiante.</li>
                </ul>
                <hr>
                <div class="small text-uppercase text-muted">Nota</div>
                <div class="text-muted">Este registro rapido deja la inscripcion en estado pendiente hasta que la familia termine el formulario.</div>
            </div>
        </div>
    </div>

    <div class="card p-3 mt-3">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h5 class="mb-0">Codigos recientes</h5>
            <a class="btn btn-outline-light btn-sm" href="../pagos/inscripciones.php">Ver modulo completo</a>
        </div>
        <div class="table-responsive">
            <table class="table table-striped align-middle mb-0">
                <thead>
                    <tr>
                        <th>Codigo</th>
                        <th>Deportista</th>
                        <th>Acudiente</th>
                        <th>Telefono</th>
                        <th>Estado</th>
                        <th class="text-end">Accion</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$recientes): ?>
                    <tr>
                        <td colspan="6" class="text-muted">Aun no hay codigos generados.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($recientes as $item): ?>
                        <?php
                        $estado = (string)($item['estado'] ?? '');
                        $badge = $estado === 'completada' ? 'success' : ($estado === 'cancelada' ? 'secondary' : 'warning');
                        ?>
                        <tr>
                            <td><span class="fw-semibold"><?= htmlspecialchars((string)$item['codigo']) ?></span></td>
                            <td><?= htmlspecialchars((string)$item['nombre_nino']) ?></td>
                            <td><?= htmlspecialchars((string)($item['nombre_padre'] ?? '')) ?></td>
                            <td><?= htmlspecialchars((string)($item['telefono'] ?? '')) ?></td>
                            <td><span class="badge bg-<?= $badge ?>"><?= htmlspecialchars($estado) ?></span></td>
                            <td class="text-end">
                                <a class="btn btn-outline-light btn-sm" href="../pagos/factura_inscripcion.php?id=<?= (int)$item['id_inscripcion'] ?>" target="_blank">Ver codigo</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</body>
</html>
