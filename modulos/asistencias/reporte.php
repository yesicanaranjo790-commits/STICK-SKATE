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
$documento_docente = $_GET['documento_docente'] ?? '';
$estado = $_GET['estado'] ?? '';

$docentes = $conn->query("SELECT documento, nombres, apellidos FROM docente WHERE estado = 1 ORDER BY nombres, apellidos");

$where = "WHERE a.fecha BETWEEN ? AND ?";
$types = "ss";
$params = [$fecha_inicio, $fecha_fin];

if ($documento_docente !== '') {
    $where .= " AND a.documento_docente = ?";
    $types .= "s";
    $params[] = $documento_docente;
}

if ($estado !== '') {
    $where .= " AND a.estado = ?";
    $types .= "s";
    $params[] = $estado;
}

$sqlResumen = "
    SELECT 
        a.documento_docente,
        CONCAT(COALESCE(d.nombres,''), ' ', COALESCE(d.apellidos,'')) AS docente,
        COUNT(*) AS total,
        SUM(CASE WHEN a.estado = 'Asistió' THEN 1 ELSE 0 END) AS asistio,
        SUM(CASE WHEN a.estado = 'Faltó' THEN 1 ELSE 0 END) AS falto
    FROM asistencia a
    INNER JOIN docente d ON d.documento = a.documento_docente AND d.estado = 1
    $where
    GROUP BY a.documento_docente, d.nombres, d.apellidos
    ORDER BY docente
";

$stmtResumen = $conn->prepare($sqlResumen);
$stmtResumen->bind_param($types, ...$params);
$stmtResumen->execute();
$resumen = $stmtResumen->get_result();
$resumenRows = [];
$totalesDashboard = [
    'registros' => 0,
    'asistio' => 0,
    'falto' => 0,
];

if ($resumen) {
    while ($r = $resumen->fetch_assoc()) {
        $total = (int)($r['total'] ?? 0);
        $asistio = (int)($r['asistio'] ?? 0);
        $falto = (int)($r['falto'] ?? 0);
        $porcentaje = $total > 0 ? round(($asistio * 100) / $total, 1) : 0.0;

        $nivel = 'medio';
        if ($porcentaje >= 80) $nivel = 'alto';
        if ($porcentaje < 50) $nivel = 'bajo';

        $r['total'] = $total;
        $r['asistio'] = $asistio;
        $r['falto'] = $falto;
        $r['porcentaje'] = $porcentaje;
        $r['nivel'] = $nivel;
        $resumenRows[] = $r;

        $totalesDashboard['registros'] += $total;
        $totalesDashboard['asistio'] += $asistio;
        $totalesDashboard['falto'] += $falto;
    }
}

$sqlDetalle = "
    SELECT 
        a.fecha,
        a.estado,
        a.documento_deportista,
        dep.nombres AS dep_nombres,
        dep.apellidos AS dep_apellidos,
        dep.nivel AS dep_nivel,
        a.documento_docente,
        d.nombres AS doc_nombres,
        d.apellidos AS doc_apellidos
    FROM asistencia a
    LEFT JOIN deportista dep ON dep.documento = a.documento_deportista
    INNER JOIN docente d ON d.documento = a.documento_docente AND d.estado = 1
    $where
    ORDER BY a.fecha DESC, d.nombres, dep.nombres
";

$stmtDetalle = $conn->prepare($sqlDetalle);
$stmtDetalle->bind_param($types, ...$params);
$stmtDetalle->execute();
$detalles = $stmtDetalle->get_result();
$detalleRows = [];
$detallesPorDocente = [];

if ($detalles) {
    while ($a = $detalles->fetch_assoc()) {
        $detalleRows[] = $a;
        $docKey = (string)($a['documento_docente'] ?? '');
        if (!isset($detallesPorDocente[$docKey])) {
            $detallesPorDocente[$docKey] = [
                'docente' => trim(($a['doc_nombres'] ?? '') . ' ' . ($a['doc_apellidos'] ?? '')) ?: 'Sin docente',
                'rows' => [],
                'categorias' => [],
            ];
        }
        $detallesPorDocente[$docKey]['rows'][] = $a;
        $nivel = trim((string)($a['dep_nivel'] ?? ''));
        if ($nivel === '') $nivel = 'Sin categoría';
        if (!isset($detallesPorDocente[$docKey]['categorias'][$nivel])) {
            $detallesPorDocente[$docKey]['categorias'][$nivel] = [];
        }
        $detallesPorDocente[$docKey]['categorias'][$nivel][] = $a;
    }
}

$porcentajeGeneral = $totalesDashboard['registros'] > 0
    ? round(($totalesDashboard['asistio'] * 100) / $totalesDashboard['registros'], 1)
    : 0.0;
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../../public/assets/css/estilos.css">
    <title>Reporte de Asistencia</title>
</head>
<body class="modulo">
<div class="container py-3">
    <div class="card p-3 mb-3">
        <h3 class="mb-0">Reporte de Asistencia (Docentes)</h3>
    </div>

    <div class="card p-3 mb-3 no-print">
        <form id="filtrosForm" method="GET" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label">Desde</label>
                <input id="fecha_inicio" type="date" name="fecha_inicio" value="<?= htmlspecialchars($fecha_inicio) ?>" class="form-control" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Hasta</label>
                <input id="fecha_fin" type="date" name="fecha_fin" value="<?= htmlspecialchars($fecha_fin) ?>" class="form-control" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Docente</label>
                <select name="documento_docente" class="form-select">
                    <option value="">Todos</option>
                    <?php if ($docentes): ?>
                        <?php while ($d = $docentes->fetch_assoc()): ?>
                            <option value="<?= htmlspecialchars($d['documento']) ?>" <?= $documento_docente === $d['documento'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($d['nombres'] . ' ' . $d['apellidos']) ?>
                            </option>
                        <?php endwhile; ?>
                    <?php endif; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Estado</label>
                <select id="estado" name="estado" class="form-select">
                    <option value="" <?= $estado === '' ? 'selected' : '' ?>>Todos</option>
                    <option value="Asistió" <?= $estado === 'Asistió' ? 'selected' : '' ?>>Asistió</option>
                    <option value="Faltó" <?= $estado === 'Faltó' ? 'selected' : '' ?>>Faltó</option>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">Buscar (docente o deportista)</label>
                <input id="buscador" type="text" class="form-control" placeholder="Escribe un nombre...">
            </div>
            <div class="col-md-6 d-flex gap-2 flex-wrap justify-content-md-end">
                <button type="button" class="btn btn-outline-light" id="quickHoy">Hoy</button>
                <button type="button" class="btn btn-outline-light" id="quickSemana">Esta semana</button>
                <button type="button" class="btn btn-outline-light" id="quickMes">Este mes</button>
                <div class="btn-group" role="group" aria-label="Filtros rápidos de estado">
                    <button type="button" class="btn btn-outline-light" data-estado="">Todos</button>
                    <button type="button" class="btn btn-outline-success" data-estado="Asistió">Solo asistencias</button>
                    <button type="button" class="btn btn-outline-danger" data-estado="Faltó">Solo faltas</button>
                </div>
                <button class="btn btn-danger">Filtrar</button>
                <button type="button" class="btn btn-outline-light" onclick="window.print()">Exportar PDF</button>
            </div>
        </form>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div class="card p-3 h-100">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-muted">Total asistencias</div>
                        <div class="fs-3 fw-semibold"><span class="badge bg-success"><?= (int)$totalesDashboard['asistio'] ?></span></div>
                    </div>
                    <span class="badge bg-success bg-opacity-25 text-success">Asistió</span>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card p-3 h-100">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-muted">Total faltas</div>
                        <div class="fs-3 fw-semibold"><span class="badge bg-danger"><?= (int)$totalesDashboard['falto'] ?></span></div>
                    </div>
                    <span class="badge bg-danger bg-opacity-25 text-danger">Faltó</span>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card p-3 h-100">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-muted" data-bs-toggle="tooltip" title="Asistencias / Total registros">Porcentaje general</div>
                        <div class="fs-3 fw-semibold"><?= htmlspecialchars(number_format($porcentajeGeneral, 1)) ?>%</div>
                        <div class="text-muted">Registros: <?= (int)$totalesDashboard['registros'] ?></div>
                    </div>
                    <span class="badge <?= $porcentajeGeneral >= 80 ? 'bg-success' : ($porcentajeGeneral >= 50 ? 'bg-warning text-dark' : 'bg-danger') ?>">
                        <?= $porcentajeGeneral >= 80 ? 'Alto' : ($porcentajeGeneral >= 50 ? 'Medio' : 'Bajo') ?>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <div class="card p-3 mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h5 class="mb-0">Resumen por Docente (Expandable)</h5>
            <div class="text-muted">Toca un docente para ver su detalle organizado por categoría</div>
        </div>

        <div class="accordion" id="resumenAccordion">
            <?php if (count($resumenRows) > 0): ?>
                <?php
                    $ordenCategorias = ['Principiante', 'Intermedio', 'Avanzado', 'Sin categoría'];
                    $i = 0;
                    foreach ($resumenRows as $r):
                        $i++;
                        $docKey = (string)($r['documento_docente'] ?? '');
                        $docenteNombre = trim((string)($r['docente'] ?? '')) !== '' ? (string)$r['docente'] : 'Sin docente';
                        $pct = (float)($r['porcentaje'] ?? 0);
                        $nivel = (string)($r['nivel'] ?? 'medio');
                        $badgeNivel = $nivel === 'alto' ? 'bg-success' : ($nivel === 'medio' ? 'bg-warning text-dark' : 'bg-danger');
                        $progressBar = $nivel === 'alto' ? 'bg-success' : ($nivel === 'medio' ? 'bg-warning' : 'bg-danger');
                        $categorias = $detallesPorDocente[$docKey]['categorias'] ?? [];
                ?>
                <div class="accordion-item resumen-item" data-doc="<?= htmlspecialchars($docKey) ?>" data-doc-search="<?= htmlspecialchars(mb_strtolower($docenteNombre, 'UTF-8')) ?>">
                    <h2 class="accordion-header" id="resHeading<?= $i ?>">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#resCollapse<?= $i ?>" aria-expanded="false" aria-controls="resCollapse<?= $i ?>">
                            <div class="d-flex flex-wrap align-items-center gap-2 w-100">
                                <div class="fw-semibold"><?= htmlspecialchars($docenteNombre) ?></div>
                                <span class="badge bg-secondary">Total: <?= (int)$r['total'] ?></span>
                                <span class="badge bg-success">Asistió: <?= (int)$r['asistio'] ?></span>
                                <span class="badge bg-danger">Faltó: <?= (int)$r['falto'] ?></span>
                                <span class="badge bg-info text-dark"><?= htmlspecialchars(number_format($pct, 1)) ?>%</span>
                                <span class="badge <?= $badgeNivel ?>"><?= $nivel === 'alto' ? 'Alto' : ($nivel === 'medio' ? 'Medio' : 'Bajo') ?></span>
                                <span class="ms-auto d-none d-md-inline minw-180">
                                    <span class="progress progress-compact">
                                        <span class="progress-bar <?= $progressBar ?>" style="width: <?= max(0, min(100, $pct)) ?>%"></span>
                                    </span>
                                </span>
                            </div>
                        </button>
                    </h2>
                    <div id="resCollapse<?= $i ?>" class="accordion-collapse collapse" aria-labelledby="resHeading<?= $i ?>" data-bs-parent="#resumenAccordion">
                        <div class="accordion-body">
                            <?php
                                $keys = array_keys($categorias);
                                usort($keys, function($a, $b) use ($ordenCategorias) {
                                    $ia = array_search($a, $ordenCategorias, true);
                                    $ib = array_search($b, $ordenCategorias, true);
                                    $ia = $ia === false ? 999 : $ia;
                                    $ib = $ib === false ? 999 : $ib;
                                    if ($ia === $ib) return strcmp($a, $b);
                                    return $ia <=> $ib;
                                });
                            ?>

                            <?php if (count($keys) === 0): ?>
                                <div class="text-center">No hay registros para este docente.</div>
                            <?php else: ?>
                                <?php foreach ($keys as $cat): ?>
                                    <?php
                                        $rowsCat = $categorias[$cat] ?? [];
                                        $catCount = count($rowsCat);
                                        if ($catCount === 0) continue;
                                        $asCat = 0;
                                        $faCat = 0;
                                        foreach ($rowsCat as $rr) {
                                            if (($rr['estado'] ?? '') === 'Asistió') $asCat++;
                                            if (($rr['estado'] ?? '') === 'Faltó') $faCat++;
                                        }
                                    ?>
                                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                        <span class="badge bg-secondary"><?= htmlspecialchars($cat) ?></span>
                                        <span class="badge bg-secondary">Total: <?= (int)$catCount ?></span>
                                        <span class="badge bg-success">Asistió: <?= (int)$asCat ?></span>
                                        <span class="badge bg-danger">Faltó: <?= (int)$faCat ?></span>
                                    </div>

                                    <div class="table-responsive scroll-smooth table-scroll-320 mb-3">
                                        <table class="table table-hover align-middle table-sticky">
                                            <thead>
                                                <tr>
                                                    <th>Fecha</th>
                                                    <th>Deportista</th>
                                                    <th>Estado</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($rowsCat as $a): ?>
                                                    <?php
                                                        $dep = trim(($a['dep_nombres'] ?? '') . ' ' . ($a['dep_apellidos'] ?? '')) ?: ($a['documento_deportista'] ?? '');
                                                        $rowText = mb_strtolower($docenteNombre . ' ' . $dep . ' ' . ($a['estado'] ?? '') . ' ' . ($a['fecha'] ?? '') . ' ' . $cat, 'UTF-8');
                                                    ?>
                                                    <tr class="detalle-row" data-text="<?= htmlspecialchars($rowText) ?>">
                                                        <td><?= htmlspecialchars($a['fecha'] ?? '') ?></td>
                                                        <td><?= htmlspecialchars($dep) ?></td>
                                                        <td>
                                                            <?php if (($a['estado'] ?? '') === 'Asistió'): ?>
                                                                <span class="badge bg-success">Asistió</span>
                                                            <?php else: ?>
                                                                <span class="badge bg-danger">Faltó</span>
                                                            <?php endif; ?>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                                <tr class="detalle-empty d-none"><td colspan="3" class="text-center">Sin resultados para el filtro actual.</td></tr>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="text-center">No hay registros en el rango seleccionado.</div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card p-3 mb-3">
        <h5 class="mb-3">Gráficos</h5>
        <div class="row g-3">
            <div class="col-lg-8">
                <div class="chart-box">
                    <canvas id="barDocentes"></canvas>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="chart-box">
                    <canvas id="pieEstados"></canvas>
                </div>
            </div>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
(() => {
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => new bootstrap.Tooltip(el));

    const setRange = (from, to) => {
        const fi = document.getElementById('fecha_inicio');
        const ff = document.getElementById('fecha_fin');
        fi.value = from;
        ff.value = to;
        document.getElementById('filtrosForm').submit();
    };

    const pad2 = (n) => String(n).padStart(2, '0');
    const toISO = (d) => `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`;

    const hoy = new Date();
    document.getElementById('quickHoy')?.addEventListener('click', () => {
        const iso = toISO(hoy);
        setRange(iso, iso);
    });

    document.getElementById('quickSemana')?.addEventListener('click', () => {
        const d = new Date(hoy);
        const day = d.getDay();
        const diffToMon = (day + 6) % 7;
        const monday = new Date(d);
        monday.setDate(d.getDate() - diffToMon);
        const sunday = new Date(monday);
        sunday.setDate(monday.getDate() + 6);
        setRange(toISO(monday), toISO(sunday));
    });

    document.getElementById('quickMes')?.addEventListener('click', () => {
        const start = new Date(hoy.getFullYear(), hoy.getMonth(), 1);
        const end = new Date(hoy.getFullYear(), hoy.getMonth() + 1, 0);
        setRange(toISO(start), toISO(end));
    });

    document.querySelectorAll('[data-estado]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const estado = btn.getAttribute('data-estado') || '';
            const sel = document.getElementById('estado');
            sel.value = estado;
            document.getElementById('filtrosForm').submit();
        });
    });

    const buscador = document.getElementById('buscador');
    const filterUI = () => {
        const q = (buscador?.value || '').trim().toLowerCase();

        document.querySelectorAll('.resumen-item').forEach((item) => {
            const headerText = (item.getAttribute('data-doc-search') || '');
            const headerMatched = q !== '' && headerText.includes(q);

            const rows = item.querySelectorAll('tr.detalle-row');
            let visible = 0;
            rows.forEach((tr) => {
                const t = (tr.getAttribute('data-text') || '');
                const show = q === '' || headerMatched || t.includes(q);
                tr.classList.toggle('d-none', !show);
                if (show) visible++;
            });

            item.querySelectorAll('tr.detalle-empty').forEach((emptyRow) => {
                emptyRow.classList.toggle('d-none', visible > 0);
            });

            const showItem = q === '' || headerMatched || visible > 0;
            item.classList.toggle('d-none', !showItem);
        });
    };

    buscador?.addEventListener('input', filterUI);
    filterUI();

    const docentes = <?= json_encode(array_map(fn($r) => trim((string)($r['docente'] ?? '')) !== '' ? (string)$r['docente'] : 'Sin docente', $resumenRows), JSON_UNESCAPED_UNICODE) ?>;
    const dataAsistio = <?= json_encode(array_map(fn($r) => (int)($r['asistio'] ?? 0), $resumenRows)) ?>;
    const dataFalto = <?= json_encode(array_map(fn($r) => (int)($r['falto'] ?? 0), $resumenRows)) ?>;

    const ctxBar = document.getElementById('barDocentes');
    if (ctxBar) {
        new Chart(ctxBar, {
            type: 'bar',
            data: {
                labels: docentes,
                datasets: [
                    { label: 'Asistió', data: dataAsistio, backgroundColor: '#198754' },
                    { label: 'Faltó', data: dataFalto, backgroundColor: '#dc3545' }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
                plugins: { legend: { position: 'bottom' } }
            }
        });
    }

    const ctxPie = document.getElementById('pieEstados');
    if (ctxPie) {
        new Chart(ctxPie, {
            type: 'doughnut',
            data: {
                labels: ['Asistió', 'Faltó'],
                datasets: [{
                    data: [<?= (int)$totalesDashboard['asistio'] ?>, <?= (int)$totalesDashboard['falto'] ?>],
                    backgroundColor: ['#198754', '#dc3545']
                }]
            },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
        });
    }
})();
</script>
</body>
</html>
