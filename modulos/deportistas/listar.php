<?php
session_name('CLUBDEPORTIVOSESSID');
session_start();
include '../../config/conexion.php';

if (!isset($_SESSION['username'])) {
    echo "Acceso denegado.";
    exit;
}

$isAdmin = ($_SESSION['rol'] ?? '') === 'admin';
$view = (string)($_GET['view'] ?? 'lista');
if (!in_array($view, ['lista', 'documentos'], true)) $view = 'lista';
if (!$isAdmin && $view !== 'lista') $view = 'lista';
$busqueda = $_GET['buscar'] ?? "";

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

if ($isAdmin) {
    $ensureColumn('deportista', 'correo', "ALTER TABLE deportista ADD COLUMN correo VARCHAR(120) DEFAULT NULL");
    $ensureColumn('deportista', 'foto_documento', "ALTER TABLE deportista ADD COLUMN foto_documento VARCHAR(255) DEFAULT NULL");
    $ensureColumn('deportista', 'foto_nino', "ALTER TABLE deportista ADD COLUMN foto_nino VARCHAR(255) DEFAULT NULL");
}

$mensaje = '';
$mensajeTipo = 'success';

$selectedDoc = $isAdmin ? (string)($_GET['documento'] ?? '') : '';
$selected = null;

if ($isAdmin && $view === 'documentos' && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload') {
    $docUp = (string)($_POST['documento'] ?? '');
    if ($docUp === '') {
        $mensajeTipo = 'danger';
        $mensaje = 'Selecciona un deportista.';
    } else {
        $allowed = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];

        $saveUpload = function (string $field, string $prefix) use ($allowed, $docUp): array {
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
            $diskDir = $diskDir . DIRECTORY_SEPARATOR . "uploads" . DIRECTORY_SEPARATOR . "deportistas" . DIRECTORY_SEPARATOR . $docUp;
            if (!is_dir($diskDir)) {
                @mkdir($diskDir, 0775, true);
            }
            if (!is_dir($diskDir)) return [null, "No se pudo crear la carpeta de subida."];

            $diskPath = $diskDir . DIRECTORY_SEPARATOR . $filename;
            if (!move_uploaded_file($tmp, $diskPath)) return [null, "No se pudo guardar el archivo."];

            $rel = "uploads/deportistas/" . $docUp . "/" . $filename;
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
                $params[] = $docUp;
                $sqlUp = "UPDATE deportista SET " . implode(", ", $sets) . " WHERE documento = ? LIMIT 1";
                $stmtUp = $conn->prepare($sqlUp);
                if ($stmtUp) {
                    $stmtUp->bind_param($types, ...$params);
                    $stmtUp->execute();
                    $mensajeTipo = 'success';
                    $mensaje = "Archivos actualizados correctamente.";
                } else {
                    $mensajeTipo = 'danger';
                    $mensaje = "No se pudo actualizar la información.";
                }
            } else {
                $mensajeTipo = 'danger';
                $mensaje = "Selecciona al menos un archivo.";
            }
        }

        $q = [
            'view' => 'documentos',
            'documento' => $docUp,
        ];
        if ($busqueda !== '') $q['buscar'] = $busqueda;
        header("Location: listar.php?" . http_build_query($q));
        exit;
    }
}

$sql = "SELECT * FROM deportista WHERE estado = 1";

if (!empty($busqueda)) {
    $sql .= " AND (documento LIKE ? OR nombres LIKE ? OR apellidos LIKE ? OR nivel LIKE ? )";
}

$sql .= " ORDER BY documento ASC";

if (!empty($busqueda)) {
    $stmt = $conn->prepare($sql);

    $like = "%$busqueda%";
    $stmt->bind_param("ssss", $like, $like, $like, $like);

    $stmt->execute();
    $result = $stmt->get_result();
} else {
    $result = $conn->query($sql);
}

if ($isAdmin && $view === 'documentos' && $selectedDoc !== '') {
    $stmtSel = $conn->prepare("SELECT documento, nombres, apellidos, nivel, correo, foto_documento, foto_nino FROM deportista WHERE documento = ? AND estado = 1 LIMIT 1");
    if ($stmtSel) {
        $stmtSel->bind_param("s", $selectedDoc);
        $stmtSel->execute();
        $resSel = $stmtSel->get_result();
        $selected = $resSel ? $resSel->fetch_assoc() : null;
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Deportistas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../../public/assets/css/estilos.css">
</head>
<body class="modulo">
<div class="container py-3">
    <div class="card p-3 mb-3 d-flex flex-row justify-content-between align-items-center">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <h3 class="mb-0">Deportistas</h3>
            <?php if ($isAdmin): ?>
                <a class="btn <?= $view === 'lista' ? 'btn-danger' : 'btn-outline-light' ?>" href="listar.php<?= $busqueda !== '' ? '?'.http_build_query(['buscar'=>$busqueda]) : '' ?>">Lista</a>
                <a class="btn <?= $view === 'documentos' ? 'btn-danger' : 'btn-outline-light' ?>" href="listar.php?<?= htmlspecialchars(http_build_query(array_filter(['view'=>'documentos','buscar'=>$busqueda]))) ?>">Documentos</a>
            <?php endif; ?>
        </div>
        <?php if ($isAdmin): ?>
            <a class="btn btn-danger" href="crear.php"><i class="fas fa-plus me-2"></i>Nuevo</a>
        <?php endif; ?>
    </div>

    <?php if ($mensaje !== ''): ?>
        <div class="alert alert-<?= htmlspecialchars($mensajeTipo) ?>"><?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>

    <div class="card p-3 mb-3">
        <form method="GET" class="row g-3 align-items-end">
            <?php if ($view !== 'lista'): ?>
                <input type="hidden" name="view" value="<?= htmlspecialchars($view) ?>">
            <?php endif; ?>
            <div class="col-md-8">
                <label class="form-label">Buscar</label>
                <input type="text" name="buscar" class="form-control" placeholder="Documento, nombre o nivel" value="<?= htmlspecialchars((string)$busqueda) ?>">
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-danger w-100">Buscar</button>
                <a href="listar.php<?= $view !== 'lista' ? '?'.htmlspecialchars(http_build_query(['view'=>$view])) : '' ?>" class="btn btn-outline-light w-100">Limpiar</a>
            </div>
        </form>
    </div>

    <div class="card p-3">
        <?php if ($view === 'documentos' && $isAdmin): ?>
            <div class="row g-3">
                <div class="col-lg-4">
                    <div class="card p-3 h-100">
                        <h5 class="mb-2">Estudiantes</h5>
                        <div class="text-muted mb-2">Selecciona un deportista para ver y subir documentos.</div>
                        <div class="list-group list-group-flush">
                            <?php while($row = $result->fetch_assoc()) { ?>
                                <?php $docRow = (string)$row['documento']; ?>
                                <a class="list-group-item px-0 d-flex justify-content-between align-items-center <?= $selectedDoc === $docRow ? 'fw-bold' : '' ?>" href="listar.php?<?= htmlspecialchars(http_build_query(array_filter(['view'=>'documentos','documento'=>$docRow,'buscar'=>$busqueda]))) ?>">
                                    <span><?= htmlspecialchars(trim((string)$row['nombres'] . ' ' . (string)$row['apellidos'])) ?></span>
                                    <span class="text-muted"><?= htmlspecialchars($docRow) ?></span>
                                </a>
                            <?php } ?>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="card p-3 h-100">
                        <?php if (!$selected): ?>
                            <h5 class="mb-2">Documentos</h5>
                            <div class="text-muted">Selecciona un deportista del listado para administrar sus documentos.</div>
                        <?php else: ?>
                            <h5 class="mb-1">Documentos</h5>
                            <div class="text-muted mb-3">
                                <?= htmlspecialchars(trim((string)$selected['nombres'] . ' ' . (string)$selected['apellidos'])) ?> ·
                                <?= htmlspecialchars((string)$selected['documento']) ?> ·
                                <?= htmlspecialchars((string)($selected['nivel'] ?? '')) ?>
                            </div>

                            <form method="POST" enctype="multipart/form-data" class="row g-3" action="listar.php?<?= htmlspecialchars(http_build_query(array_filter(['view'=>'documentos','documento'=>$selectedDoc,'buscar'=>$busqueda]))) ?>">
                                <input type="hidden" name="action" value="upload">
                                <input type="hidden" name="documento" value="<?= htmlspecialchars((string)$selected['documento']) ?>">
                                <div class="col-md-6">
                                    <label class="form-label">Foto del niño</label>
                                    <input type="file" name="foto_nino" class="form-control" accept="image/*">
                                    <?php if (!empty($selected['foto_nino'])): ?>
                                        <img src="../../public/<?= htmlspecialchars((string)$selected['foto_nino']) ?>" alt="Foto del niño" class="img-fluid rounded mt-2" style="max-height: 220px;">
                                    <?php endif; ?>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Documento de identidad (foto)</label>
                                    <input type="file" name="foto_documento" class="form-control" accept="image/*">
                                    <?php if (!empty($selected['foto_documento'])): ?>
                                        <img src="../../public/<?= htmlspecialchars((string)$selected['foto_documento']) ?>" alt="Documento" class="img-fluid rounded mt-2" style="max-height: 220px;">
                                    <?php endif; ?>
                                </div>
                                <div class="col-12">
                                    <button type="submit" class="btn btn-danger">Guardar documentos</button>
                                </div>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-striped table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Documento</th>
                        <th>Nombre</th>
                        <th>Nivel</th>
                        <th>Contacto</th>
                        <th>Responsable</th>
                        <th>RH</th>
                        <th>EPS</th>
                        <?php if ($isAdmin): ?><th class="text-end">Acciones</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php while($row = $result->fetch_assoc()) { ?>
                    <tr>
                        <td><?= htmlspecialchars((string)$row['documento']) ?></td>
                        <td><?= htmlspecialchars(trim((string)$row['nombres'] . " " . (string)$row['apellidos'])) ?></td>
                        <td><?= htmlspecialchars((string)($row['nivel'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($row['contacto'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($row['acudiente'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($row['tipo_sangre'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($row['eps'] ?? '')) ?></td>
                        <?php if ($isAdmin): ?>
                            <td class="text-end">
                                <div class="d-inline-flex gap-2">
                                    <a class="btn btn-outline-light btn-sm" href="editar.php?documento=<?= urlencode((string)$row['documento']) ?>" title="Editar">
                                        <i class="fas fa-pen"></i>
                                    </a>
                                    <button class="btn btn-danger btn-sm" type="button" onclick="confirmarEliminar('<?= htmlspecialchars((string)$row['documento']) ?>')" title="Eliminar">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </td>
                        <?php endif; ?>
                    </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($isAdmin): ?>
<script>
function confirmarEliminar(documento){
    if (confirm("¿Estás seguro de eliminar este deportista?")) {
        window.location.href = "eliminar.php?documento=" + encodeURIComponent(documento);
    }
}
</script>
<?php endif; ?>
</body>
</html>
