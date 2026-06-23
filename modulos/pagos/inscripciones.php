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

$generarCodigo = function (mysqli $conn): string {
    for ($i = 0; $i < 10; $i++) {
        $codigo = 'INS-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $q = $conn->prepare("SELECT id_inscripcion FROM inscripciones WHERE codigo = ? LIMIT 1");
        if (!$q) return $codigo;
        $q->bind_param("s", $codigo);
        $q->execute();
        $res = $q->get_result();
        if (!$res || $res->num_rows === 0) return $codigo;
    }
    return 'INS-' . date('YmdHis');
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombreNino = trim((string)($_POST['nombre_nino'] ?? ''));
    $nombrePadre = trim((string)($_POST['nombre_padre'] ?? ''));
    $telefono = trim((string)($_POST['telefono'] ?? ''));
    $fechaPago = trim((string)($_POST['fecha_pago'] ?? ''));
    $valor = trim((string)($_POST['valor'] ?? ''));
    $metodo = trim((string)($_POST['metodo'] ?? 'Efectivo'));
    $observacion = trim((string)($_POST['observacion'] ?? ''));
    $idUsuario = (int)($_SESSION['id_usuario'] ?? 0);

    if ($nombreNino === '' || $fechaPago === '' || $valor === '') {
        $mensaje = 'Completa los campos obligatorios.';
        $tipo = 'danger';
    } elseif (!is_numeric($valor) || (float)$valor < 0) {
        $mensaje = 'Escribe un valor valido.';
        $tipo = 'danger';
    } else {
        $codigo = $generarCodigo($conn);
        $stmt = $conn->prepare("INSERT INTO inscripciones (codigo, nombre_nino, nombre_padre, telefono, fecha_pago, valor, metodo, observacion, id_usuario) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param(
                "sssssdssi",
                $codigo,
                $nombreNino,
                $nombrePadre,
                $telefono,
                $fechaPago,
                $valor,
                $metodo,
                $observacion,
                $idUsuario
            );
            if ($stmt->execute()) {
                $idInscripcion = (int)$conn->insert_id;
                header("Location: factura_inscripcion.php?id=" . urlencode((string)$idInscripcion));
                exit;
            }
        }
        if ($mensaje === '') {
            $mensaje = 'No se pudo registrar la inscripcion: ' . $conn->error;
            $tipo = 'danger';
        }
    }
}

$recientes = [];
$qRec = $conn->query("SELECT id_inscripcion, codigo, nombre_nino, fecha_pago, valor, metodo, estado, documento_deportista FROM inscripciones ORDER BY id_inscripcion DESC LIMIT 12");
if ($qRec) {
    while ($row = $qRec->fetch_assoc()) $recientes[] = $row;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inscripciones</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../../public/assets/css/estilos.css">
</head>
<body class="modulo">
<div class="container py-3">
    <div class="card p-3 mb-3">
        <h3 class="mb-0">Inscripcion inicial</h3>
        <div class="text-muted mt-1">Registra el pago inicial, genera el codigo y entrega la factura para que el padre complete los datos desde la pagina principal.</div>
    </div>

    <?php if ($mensaje !== ''): ?>
        <div class="alert alert-<?= htmlspecialchars($tipo) ?>"><?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card p-3">
                <form method="POST" class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Nombre del nino</label>
                        <input type="text" name="nombre_nino" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Nombre del padre o acudiente</label>
                        <input type="text" name="nombre_padre" class="form-control" placeholder="Opcional">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Telefono</label>
                        <input type="text" name="telefono" class="form-control" placeholder="Opcional">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Fecha de pago</label>
                        <input type="date" name="fecha_pago" value="<?= date('Y-m-d') ?>" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Valor</label>
                        <input type="number" name="valor" min="0" step="0.01" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Metodo</label>
                        <select name="metodo" class="form-select">
                            <option value="Efectivo">Efectivo</option>
                            <option value="Transferencia">Transferencia</option>
                            <option value="Otro">Otro</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Observacion</label>
                        <input type="text" name="observacion" class="form-control" maxlength="255" placeholder="Opcional">
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-danger">Generar codigo y factura</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card p-3 h-100">
                <h5 class="mb-2">Como funciona</h5>
                <ul class="mb-0 text-muted" style="line-height:1.7;">
                    <li>Registras el nombre del nino y el pago inicial.</li>
                    <li>El sistema genera un codigo unico de inscripcion.</li>
                    <li>La factura sale con ese codigo.</li>
                    <li>El padre entra al landing, usa el codigo y completa los datos del estudiante.</li>
                </ul>
            </div>
        </div>
    </div>

    <div class="card p-3 mt-3">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h5 class="mb-0">Inscripciones recientes</h5>
        </div>
        <div class="table-responsive">
            <table class="table table-striped align-middle mb-0">
                <thead>
                    <tr>
                        <th>Codigo</th>
                        <th>Nino</th>
                        <th>Fecha</th>
                        <th>Valor</th>
                        <th>Estado</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$recientes): ?>
                    <tr><td colspan="6" class="text-muted">Aun no hay inscripciones registradas.</td></tr>
                <?php else: ?>
                    <?php foreach ($recientes as $r): ?>
                        <tr>
                            <td><span class="fw-semibold"><?= htmlspecialchars((string)$r['codigo']) ?></span></td>
                            <td><?= htmlspecialchars((string)$r['nombre_nino']) ?></td>
                            <td><?= htmlspecialchars((string)$r['fecha_pago']) ?></td>
                            <td>$ <?= number_format((float)$r['valor'], 2, ',', '.') ?></td>
                            <td>
                                <?php
                                $estado = (string)($r['estado'] ?? '');
                                $badge = $estado === 'completada' ? 'success' : ($estado === 'cancelada' ? 'secondary' : 'warning');
                                ?>
                                <span class="badge bg-<?= $badge ?>"><?= htmlspecialchars($estado) ?></span>
                            </td>
                            <td class="text-end">
                                <a class="btn btn-outline-light btn-sm" href="factura_inscripcion.php?id=<?= (int)$r['id_inscripcion'] ?>" target="_blank">Ver factura</a>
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
