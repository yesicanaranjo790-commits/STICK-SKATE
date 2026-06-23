<?php
session_name('CLUBDEPORTIVOSESSID');
session_start();
include '../../config/conexion.php';

if (!isset($_SESSION['username']) || ($_SESSION['rol'] ?? '') !== 'admin') {
    echo "Acceso denegado.";
    exit;
}

$fecha_inicio = $_GET['fecha_inicio'] ?? date('Y-m-01');
$fecha_fin = $_GET['fecha_fin'] ?? date('Y-m-d');

$sqlMes = "
    SELECT 
        DATE_FORMAT(fecha_pago, '%Y-%m') AS periodo,
        COUNT(*) AS cantidad,
        SUM(valor) AS total
    FROM pagos
    WHERE fecha_pago BETWEEN ? AND ?
    GROUP BY DATE_FORMAT(fecha_pago, '%Y-%m')
    ORDER BY periodo DESC
";

$stmtMes = $conn->prepare($sqlMes);
$stmtMes->bind_param("ss", $fecha_inicio, $fecha_fin);
$stmtMes->execute();
$porMes = $stmtMes->get_result();
$mesRows = [];
if ($porMes) {
    while ($row = $porMes->fetch_assoc()) {
        $mesRows[] = $row;
    }
}

$sqlDep = "
    SELECT 
        p.documento_deportista,
        CONCAT(COALESCE(d.nombres,''), ' ', COALESCE(d.apellidos,'')) AS deportista,
        COUNT(*) AS cantidad,
        SUM(p.valor) AS total
    FROM pagos p
    LEFT JOIN deportista d ON d.documento = p.documento_deportista
    WHERE p.fecha_pago BETWEEN ? AND ?
    GROUP BY p.documento_deportista, d.nombres, d.apellidos
    ORDER BY total DESC
";

$stmtDep = $conn->prepare($sqlDep);
$stmtDep->bind_param("ss", $fecha_inicio, $fecha_fin);
$stmtDep->execute();
$porDeportista = $stmtDep->get_result();
$depRows = [];
if ($porDeportista) {
    while ($row = $porDeportista->fetch_assoc()) {
        $depRows[] = $row;
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../../public/assets/css/estilos.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <title>Reporte de Cartera</title>
</head>
<body class="modulo">
<div class="container py-3">
    <div class="card p-3 mb-3">
        <h3 class="mb-0">Reporte de Cartera</h3>
    </div>

    <div class="card p-3 mb-3">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label">Desde</label>
                <input type="date" name="fecha_inicio" value="<?= htmlspecialchars($fecha_inicio) ?>" class="form-control" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Hasta</label>
                <input type="date" name="fecha_fin" value="<?= htmlspecialchars($fecha_fin) ?>" class="form-control" required>
            </div>
            <div class="col-12">
                <button class="btn btn-danger">Generar</button>
            </div>
        </form>
    </div>

    <div class="card p-3 mb-3">
        <h5 class="mb-3">Gráfica (Total por Mes)</h5>
        <div class="chart-box">
            <canvas id="carteraChart"></canvas>
        </div>
    </div>

    <div class="card p-3 mb-3">
        <h5 class="mb-3">Totales por Mes</h5>
        <div class="table-responsive">
            <table class="table table-striped align-middle">
                <thead>
                    <tr>
                        <th>Periodo</th>
                        <th>Cantidad</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (count($mesRows) > 0): ?>
                    <?php foreach ($mesRows as $m): ?>
                        <tr>
                            <td><?= htmlspecialchars($m['periodo']) ?></td>
                            <td><?= (int)$m['cantidad'] ?></td>
                            <td>$ <?= number_format((float)$m['total'], 2, ',', '.') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="3" class="text-center">No hay pagos en el rango seleccionado.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card p-3">
        <h5 class="mb-3">Totales por Deportista</h5>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Deportista</th>
                        <th>Cantidad</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (count($depRows) > 0): ?>
                    <?php foreach ($depRows as $d): ?>
                        <tr>
                            <td><?= htmlspecialchars(trim($d['deportista']) !== '' ? $d['deportista'] : $d['documento_deportista']) ?></td>
                            <td><?= (int)$d['cantidad'] ?></td>
                            <td>$ <?= number_format((float)$d['total'], 2, ',', '.') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="3" class="text-center">No hay pagos en el rango seleccionado.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
const labels = <?= json_encode(array_reverse(array_map(fn($r) => $r['periodo'], $mesRows))) ?>;
const totals = <?= json_encode(array_reverse(array_map(fn($r) => (float)$r['total'], $mesRows))) ?>;

const ctx = document.getElementById('carteraChart');
if (ctx) {
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels,
            datasets: [{
                label: 'Total ($)',
                data: totals,
                backgroundColor: 'rgba(214, 31, 42, 0.30)',
                borderColor: 'rgba(214, 31, 42, 1)',
                borderWidth: 1,
                borderRadius: 8,
                maxBarThickness: 42
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { labels: { color: '#0f172a' } },
                tooltip: {
                    callbacks: {
                        label: (ctx) => {
                            const v = Number(ctx.raw || 0);
                            return ' $ ' + v.toLocaleString('es-CO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                        }
                    }
                }
            },
            scales: {
                x: { ticks: { color: '#0f172a' }, grid: { color: 'rgba(2,6,23,0.08)' } },
                y: { ticks: { color: '#0f172a' }, grid: { color: 'rgba(2,6,23,0.08)' } }
            }
        }
    });
}
</script>
</body>
</html>
