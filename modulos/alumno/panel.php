<?php
session_name('CLUBDEPORTIVOSESSID');
session_start();
include '../../config/conexion.php';

if (!isset($_SESSION['username']) || ($_SESSION['rol'] ?? '') !== 'alumno') {
    echo "Acceso denegado.";
    exit;
}

$documento = (string)($_SESSION['documento_deportista'] ?? '');
if ($documento === '') {
    echo "Acceso denegado.";
    exit;
}

$tab = (string)($_GET['tab'] ?? 'inicio');
if (!in_array($tab, ['inicio', 'documentos'], true)) {
    $tab = 'inicio';
}

$ensureColumn = function (string $table, string $column, string $ddl) use ($conn): void {
    $q = $conn->prepare("SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    if (!$q) return;
    $q->bind_param("ss", $table, $column);
    $q->execute();
    $res = $q->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    if ((int)($row['c'] ?? 0) === 0) {
        $conn->query($ddl);
    }
};

$ensureColumn('deportista', 'correo', "ALTER TABLE deportista ADD COLUMN correo VARCHAR(120) DEFAULT NULL");
$ensureColumn('deportista', 'foto_documento', "ALTER TABLE deportista ADD COLUMN foto_documento VARCHAR(255) DEFAULT NULL");
$ensureColumn('deportista', 'foto_nino', "ALTER TABLE deportista ADD COLUMN foto_nino VARCHAR(255) DEFAULT NULL");

$mensaje = '';
$mensajeTipo = 'success';

$fetchDep = function () use ($conn, $documento) {
    $stmt = $conn->prepare("SELECT documento, nombres, apellidos, nivel, correo, foto_documento, foto_nino, estado FROM deportista WHERE documento = ? LIMIT 1");
    if (!$stmt) return null;
    $stmt->bind_param("s", $documento);
    $stmt->execute();
    $res = $stmt->get_result();
    return $res ? $res->fetch_assoc() : null;
};

$dep = $fetchDep();
if (!$dep || (int)($dep['estado'] ?? 0) !== 1) {
    echo "Acceso denegado.";
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload') {
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    $saveUpload = function (string $field, string $prefix) use ($allowed, $documento): array {
        if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) return [null, null];
        $f = $_FILES[$field];
        if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return [null, null];
        $tmp = (string)($f['tmp_name'] ?? '');
        if ($tmp === '') return [null, null];

        $mime = '';
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        if ($fi) {
            $mime = (string)finfo_file($fi, $tmp);
            finfo_close($fi);
        }
        if (!isset($allowed[$mime])) return [null, "Formato no permitido. Usa JPG, PNG o WEBP."];

        $size = (int)($f['size'] ?? 0);
        if ($size > 5 * 1024 * 1024) return [null, "El archivo es muy grande. Máximo 5MB."];

        $ext = $allowed[$mime];
        $rand = bin2hex(random_bytes(8));
        $filename = $prefix . "_" . date('Ymd_His') . "_" . $rand . "." . $ext;

        $diskDir = realpath(__DIR__ . "/../../public");
        if ($diskDir === false) return [null, "No se pudo guardar el archivo."];
        $diskDir = $diskDir . DIRECTORY_SEPARATOR . "uploads" . DIRECTORY_SEPARATOR . "deportistas" . DIRECTORY_SEPARATOR . $documento;
        if (!is_dir($diskDir)) {
            @mkdir($diskDir, 0775, true);
        }
        if (!is_dir($diskDir)) return [null, "No se pudo crear la carpeta de subida."];

        $diskPath = $diskDir . DIRECTORY_SEPARATOR . $filename;
        if (!move_uploaded_file($tmp, $diskPath)) return [null, "No se pudo guardar el archivo."];

        $rel = "uploads/deportistas/" . $documento . "/" . $filename;
        return [$rel, null];
    };

    [$fotoNinoRel, $errN] = $saveUpload('foto_nino', 'nino');
    [$fotoDocRel, $errD] = $saveUpload('foto_documento', 'documento');

    if ($errN || $errD) {
        $mensajeTipo = 'danger';
        $mensaje = $errN ?: $errD;
    } else {
        if ($fotoNinoRel || $fotoDocRel) {
            $sets = [];
            $types = '';
            $params = [];
            if ($fotoNinoRel) { $sets[] = "foto_nino = ?"; $types .= "s"; $params[] = $fotoNinoRel; }
            if ($fotoDocRel) { $sets[] = "foto_documento = ?"; $types .= "s"; $params[] = $fotoDocRel; }
            $types .= "s";
            $params[] = $documento;

            $sql = "UPDATE deportista SET " . implode(", ", $sets) . " WHERE documento = ? LIMIT 1";
            $stmtUp = $conn->prepare($sql);
            if ($stmtUp) {
                $stmtUp->bind_param($types, ...$params);
                $stmtUp->execute();
                $mensajeTipo = 'success';
                $mensaje = "Archivos actualizados correctamente.";
                $dep = $fetchDep();
                $tab = 'documentos';
            } else {
                $mensajeTipo = 'danger';
                $mensaje = "No se pudo actualizar la información.";
            }
        } else {
            $mensajeTipo = 'danger';
            $mensaje = "Selecciona al menos un archivo.";
        }
    }
}

$nivel = (string)($dep['nivel'] ?? '');
$fullName = trim((string)($dep['nombres'] ?? '') . " " . (string)($dep['apellidos'] ?? ''));
if ($fullName === '') $fullName = "Deportista";

$diaToN = function (string $dia): ?int {
    $s = mb_strtolower(trim($dia), 'UTF-8');
    $s = str_replace(['á','é','í','ó','ú','ü'], ['a','e','i','o','u','u'], $s);
    $map = [
        'lunes' => 1,
        'martes' => 2,
        'miercoles' => 3,
        'miércoles' => 3,
        'jueves' => 4,
        'viernes' => 5,
        'sabado' => 6,
        'sábado' => 6,
        'domingo' => 7,
    ];
    return $map[$s] ?? null;
};

$horarios = [];
$stmtH = $conn->prepare("SELECT dia, hora_inicio, hora_fin, grupo FROM horarios WHERE grupo = ? ORDER BY FIELD(dia,'Lunes','Martes','Miércoles','Miercoles','Jueves','Viernes','Sábado','Sabado','Domingo'), hora_inicio ASC");
if ($stmtH && $nivel !== '') {
    $stmtH->bind_param("s", $nivel);
    $stmtH->execute();
    $resH = $stmtH->get_result();
    if ($resH) { while ($r = $resH->fetch_assoc()) $horarios[] = $r; }
}

$upcoming = [];
$now = new DateTimeImmutable();
$today = new DateTimeImmutable('today');
$todayN = (int)$today->format('N');
foreach ($horarios as $h) {
    $dn = $diaToN((string)($h['dia'] ?? ''));
    if (!$dn) continue;
    $delta = ($dn - $todayN + 7) % 7;
    $startTime = (string)($h['hora_inicio'] ?? '00:00:00');
    if ($delta === 0) {
        $eventStart = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $today->format('Y-m-d') . ' ' . $startTime);
        if ($eventStart && $eventStart <= $now) {
            $delta = 7;
        }
    }
    $date = $today->modify('+' . $delta . ' days');
    $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $date->format('Y-m-d') . ' ' . $startTime);
    if (!$dt) continue;
    $upcoming[] = [
        'dt' => $dt,
        'dia' => (string)($h['dia'] ?? ''),
        'hora_inicio' => (string)($h['hora_inicio'] ?? ''),
        'hora_fin' => (string)($h['hora_fin'] ?? ''),
        'grupo' => (string)($h['grupo'] ?? ''),
    ];
}
usort($upcoming, fn($a, $b) => $a['dt'] <=> $b['dt']);
$upcoming = array_slice($upcoming, 0, 6);

$mesPagos = 0;
$stmtP = $conn->prepare("SELECT COUNT(*) AS c FROM pagos WHERE documento_deportista = ? AND YEAR(fecha_pago) = YEAR(CURDATE()) AND MONTH(fecha_pago) = MONTH(CURDATE())");
if ($stmtP) {
    $stmtP->bind_param("s", $documento);
    $stmtP->execute();
    $resP = $stmtP->get_result();
    $rowP = $resP ? $resP->fetch_assoc() : null;
    $mesPagos = (int)($rowP['c'] ?? 0);
}
$pagoPendiente = $mesPagos === 0;

$lastPays = [];
$stmtLP = $conn->prepare("SELECT fecha_pago, concepto, valor, metodo FROM pagos WHERE documento_deportista = ? ORDER BY fecha_pago DESC, id_pago DESC LIMIT 5");
if ($stmtLP) {
    $stmtLP->bind_param("s", $documento);
    $stmtLP->execute();
    $resLP = $stmtLP->get_result();
    if ($resLP) { while ($r = $resLP->fetch_assoc()) $lastPays[] = $r; }
}

$asisTotal = 0;
$asisOk = 0;
$stmtA = $conn->prepare("SELECT COUNT(*) AS total, SUM(estado = 'Asistió') AS ok FROM asistencia WHERE documento_deportista = ? AND fecha >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)");
if ($stmtA) {
    $stmtA->bind_param("s", $documento);
    $stmtA->execute();
    $resA = $stmtA->get_result();
    $rowA = $resA ? $resA->fetch_assoc() : null;
    $asisTotal = (int)($rowA['total'] ?? 0);
    $asisOk = (int)($rowA['ok'] ?? 0);
}
$asisPct = $asisTotal > 0 ? (int)round(($asisOk / $asisTotal) * 100) : 0;

$fotoNinoSrc = ($dep['foto_nino'] ?? '') ? '../../public/' . $dep['foto_nino'] : '';
$fotoDocSrc = ($dep['foto_documento'] ?? '') ? '../../public/' . $dep['foto_documento'] : '';
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi Panel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../../public/assets/css/estilos.css">
</head>
<body class="modulo">
<div class="container py-3">
    <div class="card p-3 mb-3">
        <div class="d-flex align-items-start justify-content-between gap-3 flex-wrap">
            <div>
                <h3 class="mb-1">Mi Panel</h3>
                <div class="text-muted">Deportista: <?= htmlspecialchars($fullName) ?> · Nivel: <?= htmlspecialchars($nivel !== '' ? $nivel : 'N/A') ?></div>
            </div>
            <div class="text-muted">Cuenta: <?= htmlspecialchars((string)($_SESSION['username'] ?? '')) ?></div>
        </div>
        <div class="mt-3 d-flex gap-2 flex-wrap">
            <a class="btn <?= $tab === 'inicio' ? 'btn-danger' : 'btn-outline-light' ?>" href="?tab=inicio">Resumen</a>
            <a class="btn <?= $tab === 'documentos' ? 'btn-danger' : 'btn-outline-light' ?>" href="?tab=documentos">Documentos</a>
        </div>
    </div>

    <?php if ($mensaje !== ''): ?>
        <div class="alert alert-<?= htmlspecialchars($mensajeTipo) ?>"><?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>

    <?php if ($tab === 'inicio'): ?>
    <div class="row g-3">
        <div class="col-lg-4">
            <div class="card p-3 h-100">
                <h5 class="mb-2">Próximos entrenamientos</h5>
                <?php if (count($upcoming) === 0): ?>
                    <div class="text-muted">No hay horarios cargados para tu nivel.</div>
                <?php else: ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($upcoming as $e): ?>
                            <div class="list-group-item px-0">
                                <div class="fw-bold"><?= htmlspecialchars($e['dt']->format('D d/m')) ?> · <?= htmlspecialchars((string)$e['hora_inicio']) ?> - <?= htmlspecialchars((string)$e['hora_fin']) ?></div>
                                <div class="text-muted">Grupo: <?= htmlspecialchars((string)$e['grupo']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card p-3 h-100">
                <h5 class="mb-2">Pagos</h5>
                <div class="mb-2">
                    <?php if ($pagoPendiente): ?>
                        <span class="badge text-bg-danger">Pendiente este mes</span>
                    <?php else: ?>
                        <span class="badge text-bg-success">Al día este mes</span>
                    <?php endif; ?>
                </div>
                <div class="text-muted mb-2">Últimos pagos</div>
                <?php if (count($lastPays) === 0): ?>
                    <div class="text-muted">No hay pagos registrados.</div>
                <?php else: ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($lastPays as $p): ?>
                            <div class="list-group-item px-0 d-flex justify-content-between align-items-start gap-2">
                                <div>
                                    <div class="fw-bold"><?= htmlspecialchars((string)($p['concepto'] ?? '')) ?></div>
                                    <div class="text-muted"><?= htmlspecialchars((string)($p['fecha_pago'] ?? '')) ?> · <?= htmlspecialchars((string)($p['metodo'] ?? '')) ?></div>
                                </div>
                                <div class="fw-bold">$<?= number_format((float)($p['valor'] ?? 0), 0, ',', '.') ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card p-3 h-100">
                <h5 class="mb-2">Asistencia (últimos 30 días)</h5>
                <div class="d-flex align-items-center justify-content-between gap-3">
                    <div>
                        <div class="display-6 fw-bold mb-0"><?= (int)$asisPct ?>%</div>
                        <div class="text-muted"><?= (int)$asisOk ?> de <?= (int)$asisTotal ?> asistencias</div>
                    </div>
                    <div style="width: 120px;">
                        <div class="progress progress-compact">
                            <div class="progress-bar bg-danger" role="progressbar" style="width: <?= (int)$asisPct ?>%"></div>
                        </div>
                    </div>
                </div>
                <div class="text-muted mt-3">Este valor se calcula con los registros guardados por el docente.</div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($tab === 'documentos'): ?>
    <div class="card p-3 mt-3">
        <h5 class="mb-2">Documentos y foto</h5>
        <div class="text-muted mb-3">Sube una foto del niño y una foto del documento de identidad.</div>

        <form method="POST" enctype="multipart/form-data" class="row g-3" action="?tab=documentos">
            <input type="hidden" name="action" value="upload">
            <div class="col-md-6">
                <label class="form-label">Foto del niño</label>
                <input type="file" name="foto_nino" class="form-control" accept="image/*">
                <?php if ($fotoNinoSrc !== ''): ?>
                    <img src="<?= htmlspecialchars($fotoNinoSrc) ?>" alt="Foto del niño" class="img-fluid rounded mt-2" style="max-height: 220px;">
                <?php endif; ?>
            </div>
            <div class="col-md-6">
                <label class="form-label">Documento de identidad (foto)</label>
                <input type="file" name="foto_documento" class="form-control" accept="image/*">
                <?php if ($fotoDocSrc !== ''): ?>
                    <img src="<?= htmlspecialchars($fotoDocSrc) ?>" alt="Documento" class="img-fluid rounded mt-2" style="max-height: 220px;">
                <?php endif; ?>
            </div>
            <div class="col-12">
                <button type="submit" class="btn btn-danger">Guardar archivos</button>
            </div>
        </form>
    </div>
    <?php endif; ?>
</div>
</body>
</html>
