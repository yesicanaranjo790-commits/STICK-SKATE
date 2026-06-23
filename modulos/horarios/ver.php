<?php
session_name('CLUBDEPORTIVOSESSID');
session_start();
include '../../config/conexion.php';

$docente_doc = $_SESSION['documento_docente'];

if (!$docente_doc) {
    echo "Error: No se identificó el documento del docente.";
    exit;
}

$hasFecha = false;
$col = $conn->query("SHOW COLUMNS FROM horarios LIKE 'fecha'");
if ($col && $col->num_rows > 0) {
    $hasFecha = true;
}

$hasColor = false;
$colColor = $conn->query("SHOW COLUMNS FROM horarios LIKE 'color'");
if ($colColor && $colColor->num_rows > 0) {
    $hasColor = true;
}

$palette = ['#dc3545','#0d6efd','#22c55e','#f59e0b','#a855f7','#14b8a6','#ec4899','#64748b'];
$grupoColor = ['Principiante' => '#0d6efd', 'Intermedio' => '#22c55e', 'Avanzado' => '#dc3545'];

function diaIndex(?string $dia): int {
    $map = ['Lunes'=>1,'Martes'=>2,'Miércoles'=>3,'Jueves'=>4,'Viernes'=>5,'Sábado'=>6,'Domingo'=>7];
    return $map[$dia ?? ''] ?? 0;
}

function minutesFromTime(?string $t): int {
    if (!$t) return 0;
    $parts = explode(':', $t);
    $h = (int)($parts[0] ?? 0);
    $m = (int)($parts[1] ?? 0);
    return ($h * 60) + $m;
}

$weekStart = $_GET['week'] ?? '';
if ($weekStart === '') {
    $today = new DateTimeImmutable('now');
    $weekStart = $today->modify('monday this week')->format('Y-m-d');
}
$weekStartDt = DateTimeImmutable::createFromFormat('Y-m-d', $weekStart) ?: new DateTimeImmutable('monday this week');
$weekStart = $weekStartDt->format('Y-m-d');
$weekEnd = $weekStartDt->modify('+6 days')->format('Y-m-d');
$days = [];
for ($i = 0; $i < 7; $i++) {
    $d = $weekStartDt->modify("+$i days");
    $days[] = [
        'idx' => $i + 1,
        'name' => $d->format('l'),
        'label' => $d->format('d/m'),
    ];
}
$spanishDay = ['Monday'=>'Lunes','Tuesday'=>'Martes','Wednesday'=>'Miércoles','Thursday'=>'Jueves','Friday'=>'Viernes','Saturday'=>'Sábado','Sunday'=>'Domingo'];
foreach ($days as &$d) {
    $d['name_es'] = $spanishDay[$d['name']] ?? $d['name'];
}
unset($d);

$view = $_GET['view'] ?? 'calendario';

$orderBy = "ORDER BY FIELD(h.dia, 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'), h.hora_inicio";
if ($hasFecha) {
    $orderBy = "ORDER BY (h.fecha IS NULL) ASC, h.fecha ASC, FIELD(h.dia, 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'), h.hora_inicio";
}

$rows = [];
$types = "s";
$params = [$docente_doc];
$where = "WHERE h.documento_docente = ?";
if ($hasFecha) {
    $where .= " AND (h.fecha BETWEEN ? AND ?)";
    $types .= "ss";
    $params[] = $weekStart;
    $params[] = $weekEnd;
}
$sql = "SELECT h.* FROM horarios h $where $orderBy";
$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) {
        while ($r = $res->fetch_assoc()) $rows[] = $r;
    }
}

$startMin = 6 * 60;
$endMin = 22 * 60;
$slots = (int)(($endMin - $startMin) / 30);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../../public/assets/css/estilos.css">
    <style>
        body { background: var(--bg); }
        .h-toolbar { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; }
        .h-title { display:flex; flex-direction:column; gap:4px; }
        .h-title .sub { color: var(--muted); font-size: 13px; }
        .seg { display:flex; gap:8px; align-items:center; }
        .seg a { padding:8px 12px; border-radius: 12px; text-decoration:none; border:1px solid var(--border); color: rgba(15,23,42,0.78); background: rgba(255,255,255,0.85); font-size: 13px; }
        .seg a.active { background: rgba(214,31,42,0.10); border-color: rgba(214,31,42,0.22); color: var(--navy); }
        .btn-primary-soft { background: rgba(255,255,255,0.90); border:1px solid var(--border); color: var(--text); padding:10px 14px; border-radius: 12px; text-decoration:none; font-weight: 800; }
        .cal-wrap { margin-top: 14px; }
        .cal-grid { display:grid; grid-template-columns: 72px repeat(7, 1fr); grid-template-rows: 44px repeat(<?= $slots ?>, 24px); border:1px solid var(--border); border-radius: 16px; overflow:hidden; background: rgba(255,255,255,0.92); position: relative; }
        .cal-grid::before { content:""; position:absolute; inset:44px 0 0 72px; background: linear-gradient(to right, rgba(2,6,23,0.08) 1px, transparent 1px); background-size: calc((100%)/7) 100%; pointer-events:none; }
        .cal-grid::after { content:""; position:absolute; inset:44px 0 0 0; background: linear-gradient(to bottom, rgba(2,6,23,0.08) 1px, transparent 1px); background-size: 100% 24px; pointer-events:none; }
        .cal-corner { grid-row: 1; grid-column: 1; background: rgba(2,6,23,0.03); border-bottom: 1px solid rgba(2,6,23,0.10); }
        .cal-head { background: rgba(2,6,23,0.03); border-bottom: 1px solid rgba(2,6,23,0.10); display:flex; flex-direction:column; justify-content:center; align-items:center; font-weight:900; font-size: 12px; color: var(--navy); }
        .cal-head span { font-weight: 800; color: var(--muted); font-size: 11px; margin-top: 2px; }
        .cal-time { grid-column: 1; display:flex; align-items:flex-start; justify-content:center; padding-top: 4px; font-size: 11px; color: rgba(15,23,42,0.55); }
        .cal-event { border-radius: 12px; padding: 8px 10px; margin: 3px 6px; color: var(--text); text-decoration:none; border: 1px solid rgba(2,6,23,0.10); box-shadow: var(--shadow-soft); display:flex; flex-direction:column; gap:4px; overflow:hidden; position: relative; background: rgba(255,255,255,0.92); border-left: 4px solid var(--c); }
        .cal-event .t { font-weight: 800; font-size: 12px; letter-spacing: 0.2px; }
        .cal-event .s { font-size: 11px; color: rgba(15,23,42,0.60); }
        .dot { width: 10px; height: 10px; border-radius: 999px; display:inline-block; margin-right: 8px; vertical-align: middle; }
    </style>
</head>
<body class="modulo">

<div class="container py-3">
    <div class="card p-3 mb-3">
        <div class="h-toolbar">
            <div class="h-title">
                <h3 class="mb-0">Mi horario</h3>
                <div class="sub">Calendario semanal de clases</div>
            </div>
            <div class="seg">
                <a class="<?= $view === 'calendario' ? 'active' : '' ?>" href="?view=calendario&week=<?= urlencode($weekStart) ?>">Calendario</a>
                <a class="<?= $view === 'lista' ? 'active' : '' ?>" href="?view=lista&week=<?= urlencode($weekStart) ?>">Lista</a>
            </div>
            <div class="d-flex gap-2 align-items-center">
                <a class="btn-primary-soft" href="?view=<?= urlencode($view) ?>&week=<?= urlencode($weekStartDt->modify('-7 days')->format('Y-m-d')) ?>">←</a>
                <a class="btn-primary-soft" href="?view=<?= urlencode($view) ?>&week=<?= urlencode((new DateTimeImmutable('monday this week'))->format('Y-m-d')) ?>">Hoy</a>
                <a class="btn-primary-soft" href="?view=<?= urlencode($view) ?>&week=<?= urlencode($weekStartDt->modify('+7 days')->format('Y-m-d')) ?>">→</a>
            </div>
        </div>
    </div>
    
    <?php if ($view === 'lista'): ?>
        <div class="card p-3">
            <div class="table-responsive">
            <table class="table table-striped align-middle">
                <thead>
                    <tr>
                        <?php if ($hasFecha): ?><th>Fecha</th><?php endif; ?>
                        <th>Día</th>
                        <th>Hora</th>
                        <th>Grupo / Categoría</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($rows) > 0): ?>
                        <?php foreach ($rows as $h): ?>
                        <?php
                            $g = (string)($h['grupo'] ?? '');
                            $c = (string)($h['color'] ?? '');
                            if ($c === '') $c = $grupoColor[$g] ?? '#dc3545';
                        ?>
                        <tr>
                            <?php if ($hasFecha): ?><td><?= htmlspecialchars((string)($h['fecha'] ?? '')) ?></td><?php endif; ?>
                            <td><?= htmlspecialchars((string)($h['dia'] ?? '')) ?></td>
                            <td><?= htmlspecialchars((string)($h['hora_inicio'] ?? '')) ?> - <?= htmlspecialchars((string)($h['hora_fin'] ?? '')) ?></td>
                            <td><span class="dot" style="background:<?= htmlspecialchars($c) ?>"></span><?= htmlspecialchars($g) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="<?= $hasFecha ? 4 : 3 ?>" class="text-center">No tienes horarios asignados aún.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
            </div>
        </div>
    <?php else: ?>
        <div class="card p-3">
            <div class="cal-wrap">
                <div class="cal-grid">
                    <div class="cal-corner"></div>
                    <?php foreach ($days as $d): ?>
                        <div class="cal-head" style="grid-column: <?= (int)$d['idx'] + 1 ?>; grid-row: 1;">
                            <?= htmlspecialchars($d['name_es']) ?>
                            <span><?= htmlspecialchars($d['label']) ?></span>
                        </div>
                    <?php endforeach; ?>

                    <?php for ($s = 0; $s < $slots; $s++): ?>
                        <?php if ($s % 2 === 0): ?>
                            <?php
                                $h = (int)(($startMin + ($s * 30)) / 60);
                                $m = (int)(($startMin + ($s * 30)) % 60);
                                $label = str_pad((string)$h, 2, '0', STR_PAD_LEFT) . ':' . str_pad((string)$m, 2, '0', STR_PAD_LEFT);
                            ?>
                            <div class="cal-time" style="grid-row: <?= $s + 2 ?>;"><?= htmlspecialchars($label) ?></div>
                        <?php endif; ?>
                    <?php endfor; ?>

                    <?php foreach ($rows as $h): ?>
                        <?php
                            $dia = (string)($h['dia'] ?? '');
                            $idx = diaIndex($dia);
                            if ($idx < 1 || $idx > 7) continue;
                            $inicio = minutesFromTime((string)($h['hora_inicio'] ?? ''));
                            $fin = minutesFromTime((string)($h['hora_fin'] ?? ''));
                            $startSlot = (int)floor(($inicio - $startMin) / 30);
                            $endSlot = (int)ceil(($fin - $startMin) / 30);
                            if ($endSlot <= 0 || $startSlot >= $slots) continue;
                            $startSlot = max(0, $startSlot);
                            $endSlot = min($slots, $endSlot);
                            $g = (string)($h['grupo'] ?? '');
                            $c = (string)($h['color'] ?? '');
                            if ($c === '') $c = $grupoColor[$g] ?? '#dc3545';
                            $hora = trim(($h['hora_inicio'] ?? '') . ' - ' . ($h['hora_fin'] ?? ''));
                        ?>
                        <div class="cal-event" style="grid-column: <?= $idx + 1 ?>; grid-row: <?= $startSlot + 2 ?> / <?= $endSlot + 2 ?>; --c: <?= htmlspecialchars($c) ?>;">
                            <div class="t"><?= htmlspecialchars($g) ?></div>
                            <div class="s"><?= htmlspecialchars($hora) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
