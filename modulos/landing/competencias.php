<?php
session_name('CLUBDEPORTIVOSESSID');
session_start();
include '../../config/conexion.php';

if (!isset($_SESSION['username']) || ($_SESSION['rol'] ?? '') !== 'admin') {
    echo "Acceso denegado.";
    exit;
}

$ensureTable = function () use ($conn): void {
    $conn->query("CREATE TABLE IF NOT EXISTS landing_competencias (
        id_landing_comp INT AUTO_INCREMENT PRIMARY KEY,
        titulo VARCHAR(160) NOT NULL,
        mes VARCHAR(20) DEFAULT NULL,
        fecha DATE DEFAULT NULL,
        lugar VARCHAR(160) DEFAULT NULL,
        imagen VARCHAR(255) DEFAULT NULL,
        link VARCHAR(255) DEFAULT NULL,
        orden INT NOT NULL DEFAULT 0,
        estado TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
};

$ensureTable();

$mensaje = '';
$mensajeTipo = 'success';

$allowed = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
];

$saveUpload = function (string $field, int $id) use ($allowed): array {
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
    $rand = bin2hex(random_bytes(6));
    $filename = "comp_" . $id . "_" . date('Ymd_His') . "_" . $rand . "." . $ext;

    $diskDir = realpath(__DIR__ . "/../../public");
    if ($diskDir === false) return [null, "No se pudo guardar el archivo."];
    $diskDir = $diskDir . DIRECTORY_SEPARATOR . "uploads" . DIRECTORY_SEPARATOR . "landing" . DIRECTORY_SEPARATOR . "competencias";
    if (!is_dir($diskDir)) {
        @mkdir($diskDir, 0775, true);
    }
    if (!is_dir($diskDir)) return [null, "No se pudo crear la carpeta de subida."];

    $diskPath = $diskDir . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($tmp, $diskPath)) return [null, "No se pudo guardar el archivo."];

    $rel = "uploads/landing/competencias/" . $filename;
    return [$rel, null];
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'create') {
        $titulo = trim((string)($_POST['titulo'] ?? ''));
        $mes = trim((string)($_POST['mes'] ?? ''));
        $fecha = trim((string)($_POST['fecha'] ?? ''));
        $lugar = trim((string)($_POST['lugar'] ?? ''));
        $link = null;
        $orden = (int)($_POST['orden'] ?? 0);
        $estado = (int)($_POST['estado'] ?? 1) === 1 ? 1 : 0;

        if ($titulo === '') {
            $mensajeTipo = 'danger';
            $mensaje = "El título es obligatorio.";
        } else {
            if ($fecha === '') $fecha = null;
            if ($mes === '') $mes = null;
            if ($lugar === '') $lugar = null;
            $stmt = $conn->prepare("INSERT INTO landing_competencias (titulo, mes, fecha, lugar, orden, estado) VALUES (?, ?, ?, ?, ?, ?)");
            if ($stmt) {
                $stmt->bind_param("ssssii", $titulo, $mes, $fecha, $lugar, $orden, $estado);
                $stmt->execute();
                $id = (int)$conn->insert_id;

                [$imgRel, $err] = $saveUpload('imagen', $id);
                if ($err) {
                    $mensajeTipo = 'danger';
                    $mensaje = $err;
                } else {
                    if ($imgRel) {
                        $up = $conn->prepare("UPDATE landing_competencias SET imagen = ? WHERE id_landing_comp = ?");
                        if ($up) {
                            $up->bind_param("si", $imgRel, $id);
                            $up->execute();
                        }
                    }
                    $mensajeTipo = 'success';
                    $mensaje = "Competencia agregada.";
                }
            } else {
                $mensajeTipo = 'danger';
                $mensaje = "No se pudo guardar.";
            }
        }
    }

    if ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $titulo = trim((string)($_POST['titulo'] ?? ''));
        $mes = trim((string)($_POST['mes'] ?? ''));
        $fecha = trim((string)($_POST['fecha'] ?? ''));
        $lugar = trim((string)($_POST['lugar'] ?? ''));
        $link = null;
        $orden = (int)($_POST['orden'] ?? 0);
        $estado = (int)($_POST['estado'] ?? 1) === 1 ? 1 : 0;

        if ($id <= 0 || $titulo === '') {
            $mensajeTipo = 'danger';
            $mensaje = "Datos inválidos.";
        } else {
            if ($fecha === '') $fecha = null;
            if ($mes === '') $mes = null;
            if ($lugar === '') $lugar = null;
            $stmt = $conn->prepare("UPDATE landing_competencias SET titulo = ?, mes = ?, fecha = ?, lugar = ?, orden = ?, estado = ? WHERE id_landing_comp = ?");
            if ($stmt) {
                $stmt->bind_param("ssssiii", $titulo, $mes, $fecha, $lugar, $orden, $estado, $id);
                $stmt->execute();

                [$imgRel, $err] = $saveUpload('imagen', $id);
                if ($err) {
                    $mensajeTipo = 'danger';
                    $mensaje = $err;
                } else {
                    if ($imgRel) {
                        $up = $conn->prepare("UPDATE landing_competencias SET imagen = ? WHERE id_landing_comp = ?");
                        if ($up) {
                            $up->bind_param("si", $imgRel, $id);
                            $up->execute();
                        }
                    }
                    $mensajeTipo = 'success';
                    $mensaje = "Competencia actualizada.";
                }
            } else {
                $mensajeTipo = 'danger';
                $mensaje = "No se pudo actualizar.";
            }
        }
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $conn->prepare("DELETE FROM landing_competencias WHERE id_landing_comp = ?");
            if ($stmt) {
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $mensajeTipo = 'success';
                $mensaje = "Competencia eliminada.";
            } else {
                $mensajeTipo = 'danger';
                $mensaje = "No se pudo eliminar.";
            }
        } else {
            $mensajeTipo = 'danger';
            $mensaje = "Datos inválidos.";
        }
    }
}

$items = [];
$res = $conn->query("SELECT * FROM landing_competencias ORDER BY orden ASC, fecha ASC, id_landing_comp DESC");
if ($res) { while ($r = $res->fetch_assoc()) $items[] = $r; }
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Competencias Landing</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../../public/assets/css/estilos.css">
</head>
<body class="modulo">
<div class="container py-3">
    <div class="card p-3 mb-3 d-flex flex-row justify-content-between align-items-center">
        <h3 class="mb-0">Próximas competencias 2026</h3>
        <a class="btn btn-outline-light" href="../../Login/login.html" target="_blank">Ver landing</a>
    </div>

    <?php if ($mensaje !== ''): ?>
        <div class="alert alert-<?= htmlspecialchars($mensajeTipo) ?>"><?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>

    <div class="card p-3 mb-3">
        <h5 class="mb-3">Agregar competencia</h5>
        <form method="POST" enctype="multipart/form-data" class="row g-3">
            <input type="hidden" name="action" value="create">
            <div class="col-md-5">
                <label class="form-label">Título</label>
                <input class="form-control" name="titulo" required>
            </div>
            <div class="col-md-2">
                <label class="form-label">Mes</label>
                <input class="form-control" name="mes" placeholder="Mayo">
            </div>
            <div class="col-md-2">
                <label class="form-label">Fecha</label>
                <input class="form-control" type="date" name="fecha">
            </div>
            <div class="col-md-3">
                <label class="form-label">Lugar</label>
                <input class="form-control" name="lugar" placeholder="Ciudad / Pista">
            </div>
            <input type="hidden" name="link" value="">
            <div class="col-md-3">
                <label class="form-label">Imagen (JPG/PNG/WEBP)</label>
                <input class="form-control" type="file" name="imagen" accept="image/*">
            </div>
            <div class="col-md-2">
                <label class="form-label">Orden</label>
                <input class="form-control" type="number" name="orden" value="0">
            </div>
            <div class="col-md-2">
                <label class="form-label">Activo</label>
                <select class="form-select" name="estado">
                    <option value="1" selected>Sí</option>
                    <option value="0">No</option>
                </select>
            </div>
            <div class="col-12">
                <button class="btn btn-danger" type="submit">Guardar</button>
            </div>
        </form>
    </div>

    <div class="card p-3">
        <h5 class="mb-3">Listado</h5>
        <div class="table-responsive">
            <table class="table table-striped align-middle mb-0">
                <thead>
                    <tr>
                        <th>Imagen</th>
                        <th>Título</th>
                        <th>Mes</th>
                        <th>Fecha</th>
                        <th>Lugar</th>
                        <th>Orden</th>
                        <th>Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (count($items) === 0): ?>
                    <tr><td colspan="8" class="text-muted">No hay registros.</td></tr>
                <?php endif; ?>
                <?php foreach ($items as $it): ?>
                    <?php
                        $id = (int)($it['id_landing_comp'] ?? 0);
                        $img = (string)($it['imagen'] ?? '');
                        $imgSrc = $img !== '' ? '../../public/' . $img : '';
                    ?>
                    <tr>
                        <td style="width:110px;">
                            <?php if ($imgSrc !== ''): ?>
                                <img src="<?= htmlspecialchars($imgSrc) ?>" alt="Imagen" style="width:96px; height:56px; object-fit:cover; border-radius:10px; border:1px solid rgba(2,6,23,0.10);">
                            <?php else: ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="fw-bold"><?= htmlspecialchars((string)($it['titulo'] ?? '')) ?></div>
                            
                        </td>
                        <td><?= htmlspecialchars((string)($it['mes'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($it['fecha'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($it['lugar'] ?? '')) ?></td>
                        <td><?= (int)($it['orden'] ?? 0) ?></td>
                        <td>
                            <?php if ((int)($it['estado'] ?? 0) === 1): ?>
                                <span class="badge text-bg-success">Activo</span>
                            <?php else: ?>
                                <span class="badge text-bg-secondary">Oculto</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <button type="button" class="btn btn-outline-light btn-sm" data-edit='<?= htmlspecialchars(json_encode($it, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>'>Editar</button>
                            <form method="POST" class="d-inline">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$id ?>">
                                <button class="btn btn-danger btn-sm" type="submit" onclick="return confirm('¿Eliminar esta competencia?')">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Editar competencia</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <form method="POST" enctype="multipart/form-data" class="modal-body row g-3">
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="id" id="e_id">
        <div class="col-md-6">
            <label class="form-label">Título</label>
            <input class="form-control" name="titulo" id="e_titulo" required>
        </div>
        <div class="col-md-2">
            <label class="form-label">Mes</label>
            <input class="form-control" name="mes" id="e_mes">
        </div>
        <div class="col-md-2">
            <label class="form-label">Fecha</label>
            <input class="form-control" type="date" name="fecha" id="e_fecha">
        </div>
        <div class="col-md-2">
            <label class="form-label">Orden</label>
            <input class="form-control" type="number" name="orden" id="e_orden">
        </div>
        <div class="col-md-6">
            <label class="form-label">Lugar</label>
            <input class="form-control" name="lugar" id="e_lugar">
        </div>
        <input type="hidden" name="link" value="">
        <div class="col-md-6">
            <label class="form-label">Imagen (opcional)</label>
            <input class="form-control" type="file" name="imagen" accept="image/*">
            <div class="form-text">Si subes una nueva, reemplaza la anterior.</div>
        </div>
        <div class="col-md-3">
            <label class="form-label">Activo</label>
            <select class="form-select" name="estado" id="e_estado">
                <option value="1">Sí</option>
                <option value="0">No</option>
            </select>
        </div>
        <div class="col-12 d-flex justify-content-end gap-2">
            <button type="button" class="btn btn-outline-light" data-bs-dismiss="modal">Cancelar</button>
            <button class="btn btn-danger" type="submit">Guardar cambios</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
const editModalEl = document.getElementById('editModal');
const editModal = editModalEl ? new bootstrap.Modal(editModalEl) : null;

document.querySelectorAll('[data-edit]').forEach(btn => {
    btn.addEventListener('click', () => {
        const raw = btn.getAttribute('data-edit') || '{}';
        let it = {};
        try { it = JSON.parse(raw); } catch (e) { it = {}; }
        document.getElementById('e_id').value = it.id_landing_comp || '';
        document.getElementById('e_titulo').value = it.titulo || '';
        document.getElementById('e_mes').value = it.mes || '';
        document.getElementById('e_fecha').value = it.fecha || '';
        document.getElementById('e_lugar').value = it.lugar || '';
        
        document.getElementById('e_orden').value = it.orden || 0;
        document.getElementById('e_estado').value = String(it.estado ?? 1);
        if (editModal) editModal.show();
    });
});
</script>
</body>
</html>
