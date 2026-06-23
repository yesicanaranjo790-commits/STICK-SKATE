<?php
include '../../config/conexion.php';

$hasFecha = false;
$col = $conn->query("SHOW COLUMNS FROM horarios LIKE 'fecha'");
if ($col && $col->num_rows > 0) {
    $hasFecha = true;
} else {
    $conn->query("ALTER TABLE horarios ADD COLUMN fecha DATE DEFAULT NULL");
    $col2 = $conn->query("SHOW COLUMNS FROM horarios LIKE 'fecha'");
    if ($col2 && $col2->num_rows > 0) {
        $hasFecha = true;
    }
}

$hasColor = false;
$colColor = $conn->query("SHOW COLUMNS FROM horarios LIKE 'color'");
if ($colColor && $colColor->num_rows > 0) {
    $hasColor = true;
} else {
    $conn->query("ALTER TABLE horarios ADD COLUMN color VARCHAR(20) DEFAULT NULL");
    $colColor2 = $conn->query("SHOW COLUMNS FROM horarios LIKE 'color'");
    if ($colColor2 && $colColor2->num_rows > 0) {
        $hasColor = true;
    }
}

$conn->query("
    DELETE h FROM horarios h
    LEFT JOIN docente d ON d.documento = h.documento_docente
    WHERE h.documento_docente IS NOT NULL
      AND (d.documento IS NULL OR d.estado <> 1)
");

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
        'date' => $d->format('Y-m-d'),
        'label' => $d->format('d/m'),
    ];
}
$spanishDay = ['Monday'=>'Lunes','Tuesday'=>'Martes','Wednesday'=>'Miércoles','Thursday'=>'Jueves','Friday'=>'Viernes','Saturday'=>'Sábado','Sunday'=>'Domingo'];
foreach ($days as &$d) {
    $d['name_es'] = $spanishDay[$d['name']] ?? $d['name'];
}
unset($d);

$view = $_GET['view'] ?? 'calendario';
$f_grupo = trim((string)($_GET['grupo'] ?? ''));
$f_docente = trim((string)($_GET['docente'] ?? ''));

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $inicio = $_POST['hora_inicio'];
    $fin = $_POST['hora_fin'];
    $grupo = $_POST['grupo'];
    $docente = $_POST['documento_docente'];
    $color = trim((string)($_POST['color'] ?? ''));
    if ($color === '' || !in_array($color, $palette, true)) {
        $color = $grupoColor[$grupo] ?? '#dc3545';
    }

    if (minutesFromTime($inicio) >= minutesFromTime($fin)) {
        $mensaje = "La hora de inicio debe ser menor que la hora fin.";
    } else {
        if ($hasFecha) {
            $fecha = $_POST['fecha'] ?? '';
            $dias = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];
            $dia = '';
            if ($fecha !== '') {
                $n = (int)date('N', strtotime($fecha));
                $dia = $dias[$n] ?? '';
            }

            if ($fecha === '' || $dia === '') {
                $mensaje = "Selecciona una fecha válida.";
            } else {
                if ($hasColor) {
                    $stmt = $conn->prepare("INSERT INTO horarios (fecha, dia, hora_inicio, hora_fin, grupo, documento_docente, color) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("sssssss", $fecha, $dia, $inicio, $fin, $grupo, $docente, $color);
                } else {
                    $stmt = $conn->prepare("INSERT INTO horarios (fecha, dia, hora_inicio, hora_fin, grupo, documento_docente) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("ssssss", $fecha, $dia, $inicio, $fin, $grupo, $docente);
                }
                $stmt->execute();
                $mensaje = "Horario asignado correctamente";
            }
        } else {
            $dia = $_POST['dia'] ?? '';
            if ($dia === '') {
                $mensaje = "Selecciona un día válido.";
            } else {
                if ($hasColor) {
                    $stmt = $conn->prepare("INSERT INTO horarios (dia, hora_inicio, hora_fin, grupo, documento_docente, color) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("ssssss", $dia, $inicio, $fin, $grupo, $docente, $color);
                } else {
                    $stmt = $conn->prepare("INSERT INTO horarios (dia, hora_inicio, hora_fin, grupo, documento_docente) VALUES (?, ?, ?, ?, ?)");
                    $stmt->bind_param("sssss", $dia, $inicio, $fin, $grupo, $docente);
                }
                $stmt->execute();
                $mensaje = "Horario asignado correctamente";
            }
        }
    }
}

$docentes = $conn->query("SELECT documento, nombres, apellidos FROM docente WHERE estado = 1 ORDER BY nombres, apellidos");
$orderBy = "ORDER BY FIELD(h.dia, 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'), h.hora_inicio";
if ($hasFecha) {
    $orderBy = "ORDER BY (h.fecha IS NULL) ASC, h.fecha ASC, FIELD(h.dia, 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'), h.hora_inicio";
}

$where = "WHERE d.estado = 1";
$types = "";
$params = [];
if ($hasFecha) {
    $where .= " AND (h.fecha BETWEEN ? AND ?)";
    $types .= "ss";
    $params[] = $weekStart;
    $params[] = $weekEnd;
}
if ($f_grupo !== '') {
    $where .= " AND h.grupo = ?";
    $types .= "s";
    $params[] = $f_grupo;
}
if ($f_docente !== '') {
    $where .= " AND h.documento_docente = ?";
    $types .= "s";
    $params[] = $f_docente;
}

$sqlHorarios = "SELECT h.*, d.nombres, d.apellidos FROM horarios h INNER JOIN docente d ON h.documento_docente = d.documento $where $orderBy";
$rows = [];
$stmtHor = $conn->prepare($sqlHorarios);
if ($stmtHor) {
    if ($types !== '') {
        $stmtHor->bind_param($types, ...$params);
    }
    $stmtHor->execute();
    $res = $stmtHor->get_result();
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
        .btn-danger-soft { background: var(--accent); border: none; color: #fff; padding:10px 14px; border-radius: 12px; font-weight: 800; }
        .filters { display:flex; gap:10px; flex-wrap:wrap; }
        .filters .form-select, .filters .form-control { min-width: 180px; }
        .cal-wrap { margin-top: 14px; }
        .cal-grid { display:grid; grid-template-columns: 72px repeat(7, 1fr); grid-template-rows: 44px repeat(<?= $slots ?>, 24px); border:1px solid var(--border); border-radius: 16px; overflow:hidden; background: rgba(255,255,255,0.92); position: relative; }
        .cal-grid::before { content:""; position:absolute; inset:44px 0 0 72px; background: linear-gradient(to right, rgba(2,6,23,0.08) 1px, transparent 1px); background-size: calc((100%)/7) 100%; pointer-events:none; }
        .cal-grid::after { content:""; position:absolute; inset:44px 0 0 0; background: linear-gradient(to bottom, rgba(2,6,23,0.08) 1px, transparent 1px); background-size: 100% 24px; pointer-events:none; }
        .cal-corner { grid-row: 1; grid-column: 1; background: rgba(2,6,23,0.03); border-bottom: 1px solid rgba(2,6,23,0.10); }
        .cal-head { background: rgba(2,6,23,0.03); border-bottom: 1px solid rgba(2,6,23,0.10); display:flex; flex-direction:column; justify-content:center; align-items:center; font-weight:900; font-size: 12px; color: var(--navy); }
        .cal-head span { font-weight: 800; color: var(--muted); font-size: 11px; margin-top: 2px; }
        .cal-time { grid-column: 1; display:flex; align-items:flex-start; justify-content:center; padding-top: 4px; font-size: 11px; color: rgba(15,23,42,0.55); }
        .cal-event { border-radius: 12px; padding: 8px 10px; margin: 3px 6px; color: var(--text); text-decoration:none; background: rgba(255,255,255,0.92); border: 1px solid rgba(2,6,23,0.10); box-shadow: var(--shadow-soft); display:flex; flex-direction:column; gap:4px; overflow:hidden; }
        .cal-event::before { content:""; position:absolute; }
        .cal-event { position: relative; }
        .cal-event .t { font-weight: 800; font-size: 12px; letter-spacing: 0.2px; }
        .cal-event .m { font-size: 11px; color: rgba(15,23,42,0.72); }
        .cal-event .s { font-size: 11px; color: rgba(15,23,42,0.60); }
        .cal-event[data-c] { background: color-mix(in srgb, var(--c) 14%, rgba(255,255,255,0.92)); }
        .cal-event { border-left: 4px solid var(--c); }

        .dot { width: 10px; height: 10px; border-radius: 999px; display:inline-block; margin-right: 8px; vertical-align: middle; }
        .modal-backdrop-custom { position: fixed; inset: 0; background: rgba(0,0,0,0.60); display:none; align-items:center; justify-content:center; padding: 18px; z-index: 9999; }
        .modal-card { width: min(760px, 100%); border-radius: 18px; background: rgba(255,255,255,0.98); border: 1px solid rgba(2,6,23,0.10); box-shadow: var(--shadow); }
        .modal-header { padding: 16px 18px; border-bottom: 1px solid rgba(2,6,23,0.10); display:flex; align-items:center; justify-content:space-between; }
        .modal-title { font-weight: 800; letter-spacing: 0.2px; }
        .modal-body { padding: 18px; }
        .modal-actions { padding: 14px 18px; border-top: 1px solid rgba(2,6,23,0.10); display:flex; justify-content:flex-end; gap:10px; }
        .btn-ghost { background: rgba(2,6,23,0.03); border: 1px solid rgba(2,6,23,0.10); color: var(--text); padding: 10px 14px; border-radius: 12px; font-weight: 800; }
        .palette { display:flex; gap:10px; flex-wrap:wrap; margin-top: 6px; }
        .swatch { width: 26px; height: 26px; border-radius: 999px; border: 2px solid rgba(2,6,23,0.12); cursor:pointer; box-shadow: 0 8px 16px rgba(2,6,23,0.16); }
        .swatch.selected { outline: 3px solid rgba(214,31,42,0.18); border-color: rgba(214,31,42,0.45); }
        .modal-close { background: transparent; border: none; color: rgba(15,23,42,0.70); font-size: 18px; }
    </style>
</head>
<body class="modulo">

<div class="container py-3">
    <div class="card p-3 mb-3">
        <div class="h-toolbar">
            <div class="h-title">
                <h3 class="mb-0">Horarios</h3>
                <div class="sub">Calendario semanal de clases</div>
            </div>
            <div class="seg">
                <a class="<?= $view === 'calendario' ? 'active' : '' ?>" href="?view=calendario&week=<?= urlencode($weekStart) ?>&grupo=<?= urlencode($f_grupo) ?>&docente=<?= urlencode($f_docente) ?>">Calendario</a>
                <a class="<?= $view === 'lista' ? 'active' : '' ?>" href="?view=lista&week=<?= urlencode($weekStart) ?>&grupo=<?= urlencode($f_grupo) ?>&docente=<?= urlencode($f_docente) ?>">Lista</a>
            </div>
            <div class="d-flex gap-2 align-items-center">
                <a class="btn-primary-soft" href="?view=<?= urlencode($view) ?>&week=<?= urlencode($weekStartDt->modify('-7 days')->format('Y-m-d')) ?>&grupo=<?= urlencode($f_grupo) ?>&docente=<?= urlencode($f_docente) ?>">←</a>
                <a class="btn-primary-soft" href="?view=<?= urlencode($view) ?>&week=<?= urlencode((new DateTimeImmutable('monday this week'))->format('Y-m-d')) ?>&grupo=<?= urlencode($f_grupo) ?>&docente=<?= urlencode($f_docente) ?>">Hoy</a>
                <a class="btn-primary-soft" href="?view=<?= urlencode($view) ?>&week=<?= urlencode($weekStartDt->modify('+7 days')->format('Y-m-d')) ?>&grupo=<?= urlencode($f_grupo) ?>&docente=<?= urlencode($f_docente) ?>">→</a>
                <button type="button" class="btn-danger-soft" onclick="openHorarioModal()">Nuevo horario</button>
            </div>
        </div>
    </div>
    
    <?php if(isset($mensaje)) echo "<div class='alert alert-success'>$mensaje</div>"; ?>

    <div class="card p-3 mb-3">
        <div class="filters">
            <form method="GET" class="filters">
                <input type="hidden" name="view" value="<?= htmlspecialchars($view) ?>">
                <label class="form-label mb-0 visually-hidden">Semana</label>
                <input type="date" name="week" value="<?= htmlspecialchars($weekStart) ?>" class="form-control minw-170">
                <select name="grupo" class="form-select">
                    <option value="">Todos los niveles</option>
                    <option value="Principiante" <?= $f_grupo === 'Principiante' ? 'selected' : '' ?>>Principiante</option>
                    <option value="Intermedio" <?= $f_grupo === 'Intermedio' ? 'selected' : '' ?>>Intermedio</option>
                    <option value="Avanzado" <?= $f_grupo === 'Avanzado' ? 'selected' : '' ?>>Avanzado</option>
                </select>
                <select name="docente" class="form-select">
                    <option value="">Todos los docentes</option>
                    <?php
                        $docentesRows = [];
                        if ($docentes) { while($d = $docentes->fetch_assoc()) $docentesRows[] = $d; }
                        foreach ($docentesRows as $d):
                            $val = (string)($d['documento'] ?? '');
                            $name = trim(($d['nombres'] ?? '') . ' ' . ($d['apellidos'] ?? ''));
                    ?>
                        <option value="<?= htmlspecialchars($val) ?>" <?= $f_docente === $val ? 'selected' : '' ?>><?= htmlspecialchars($name) ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-danger" type="submit">Filtrar</button>
            </form>
        </div>
    </div>

    <?php if ($view === 'lista'): ?>
        <div class="card p-3">
            <h5 class="mb-3">Horarios asignados</h5>
            <div class="table-responsive">
            <table class="table table-striped align-middle">
                <thead>
                    <tr>
                        <?php if ($hasFecha): ?><th>Fecha</th><?php endif; ?>
                        <th>Día</th>
                        <th>Hora</th>
                        <th>Grupo</th>
                        <th>Docente</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $h): ?>
                    <tr>
                        <?php if ($hasFecha): ?><td><?= htmlspecialchars((string)($h['fecha'] ?? '')) ?></td><?php endif; ?>
                        <td><?= htmlspecialchars((string)($h['dia'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($h['hora_inicio'] ?? '')) ?> - <?= htmlspecialchars((string)($h['hora_fin'] ?? '')) ?></td>
                        <?php
                            $g = (string)($h['grupo'] ?? '');
                            $c = (string)($h['color'] ?? '');
                            if ($c === '') $c = $grupoColor[$g] ?? '#dc3545';
                        ?>
                        <td><span class="dot" style="background:<?= htmlspecialchars($c) ?>"></span><?= htmlspecialchars($g) ?></td>
                        <td><?= htmlspecialchars(trim(($h['nombres'] ?? '') . ' ' . ($h['apellidos'] ?? ''))) ?></td>
                    </tr>
                    <?php endforeach; ?>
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
                            $doc = trim(($h['nombres'] ?? '') . ' ' . ($h['apellidos'] ?? ''));
                            $hora = trim(($h['hora_inicio'] ?? '') . ' - ' . ($h['hora_fin'] ?? ''));
                        ?>
                        <div class="cal-event" style="grid-column: <?= $idx + 1 ?>; grid-row: <?= $startSlot + 2 ?> / <?= $endSlot + 2 ?>; --c: <?= htmlspecialchars($c) ?>;">
                            <div class="t"><?= htmlspecialchars($g) ?></div>
                            <div class="m"><?= htmlspecialchars($doc) ?></div>
                            <div class="s"><?= htmlspecialchars($hora) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<div id="modalHorario" class="modal-backdrop-custom" onclick="closeHorarioModal(event)">
    <div class="modal-card" onclick="event.stopPropagation()">
        <div class="modal-header">
            <div class="modal-title">Nuevo horario</div>
            <button class="modal-close" type="button" onclick="closeHorarioModal()">✕</button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Fecha</label>
                        <input type="date" name="fecha" class="form-control" value="<?= htmlspecialchars($weekStart) ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Hora inicio</label>
                        <input type="time" name="hora_inicio" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Hora fin</label>
                        <input type="time" name="hora_fin" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Grupo/Nivel</label>
                        <select name="grupo" class="form-select" required>
                            <option>Principiante</option>
                            <option>Intermedio</option>
                            <option>Avanzado</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Docente</label>
                        <select name="documento_docente" class="form-select" required>
                            <?php foreach ($docentesRows as $d): ?>
                                <option value="<?= htmlspecialchars((string)($d['documento'] ?? '')) ?>"><?= htmlspecialchars(trim(($d['nombres'] ?? '') . ' ' . ($d['apellidos'] ?? ''))) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Color</label>
                        <input type="hidden" name="color" id="colorInput" value="<?= htmlspecialchars($palette[0]) ?>">
                        <div class="palette" id="palette">
                            <?php foreach ($palette as $i => $p): ?>
                                <div class="swatch <?= $i === 0 ? 'selected' : '' ?>" data-color="<?= htmlspecialchars($p) ?>" style="background: <?= htmlspecialchars($p) ?>;" onclick="selectColor('<?= htmlspecialchars($p) ?>', this)"></div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn-ghost" onclick="closeHorarioModal()">Cancelar</button>
                <button type="submit" class="btn-danger-soft">Guardar horario</button>
            </div>
        </form>
    </div>
</div>

<script>
function openHorarioModal() {
    const modal = document.getElementById('modalHorario');
    if (modal) modal.style.display = 'flex';
}
function closeHorarioModal(e) {
    const modal = document.getElementById('modalHorario');
    if (!modal) return;
    if (e && e.target && e.target !== modal) return;
    modal.style.display = 'none';
}
function selectColor(color, el) {
    const input = document.getElementById('colorInput');
    if (input) input.value = color;
    const palette = document.getElementById('palette');
    if (palette) {
        palette.querySelectorAll('.swatch').forEach(s => s.classList.remove('selected'));
    }
    if (el) el.classList.add('selected');
}
</script>

</body>
</html>
