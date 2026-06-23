<?php
session_name('CLUBDEPORTIVOSESSID');
session_start();
include '../../config/conexion.php';

if (!isset($_SESSION['username']) || ($_SESSION['rol'] ?? '') !== 'admin') {
    echo "Acceso denegado.";
    exit;
}

$mensaje = "";
$tipo = "success";

$sqlComp = "CREATE TABLE IF NOT EXISTS competencias (
    id_competencia INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(150) NOT NULL,
    lugar VARCHAR(150) DEFAULT NULL,
    fecha DATE DEFAULT NULL,
    costo_sugerido DECIMAL(10,2) DEFAULT NULL,
    estado TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
)";

$sqlCompPagos = "CREATE TABLE IF NOT EXISTS competencia_pagos (
    id_comp_pago INT AUTO_INCREMENT PRIMARY KEY,
    id_competencia INT NOT NULL,
    documento_deportista VARCHAR(20) NOT NULL,
    fecha_pago DATE NOT NULL,
    valor DECIMAL(10,2) NOT NULL,
    metodo ENUM('Efectivo','Transferencia','Otro') NOT NULL DEFAULT 'Efectivo',
    observacion VARCHAR(255) DEFAULT NULL,
    id_usuario INT DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_competencia (id_competencia),
    INDEX idx_deportista (documento_deportista),
    FOREIGN KEY (id_competencia) REFERENCES competencias(id_competencia) ON DELETE CASCADE,
    FOREIGN KEY (documento_deportista) REFERENCES deportista(documento) ON DELETE CASCADE,
    FOREIGN KEY (id_usuario) REFERENCES usuario(id_usuario) ON DELETE SET NULL
)";

if (!$conn->query($sqlComp) || !$conn->query($sqlCompPagos)) {
    echo "<div style='padding:16px;font-family:Arial,sans-serif;'>Error creando tablas de Competencias: " . htmlspecialchars($conn->error) . "</div>";
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'crear_competencia') {
        $nombre = trim($_POST['nombre'] ?? '');
        $lugar = trim($_POST['lugar'] ?? '');
        $fecha = trim($_POST['fecha'] ?? '');
        $costo = trim($_POST['costo_sugerido'] ?? '');

        if ($nombre === '') {
            $mensaje = "Escribe el nombre de la competencia.";
            $tipo = "danger";
        } else {
            $lugarDb = $lugar !== '' ? $lugar : null;
            $fechaDb = $fecha !== '' ? $fecha : null;
            $costoDb = $costo !== '' ? $costo : null;

            $stmt = $conn->prepare("INSERT INTO competencias (nombre, lugar, fecha, costo_sugerido) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("ssss", $nombre, $lugarDb, $fechaDb, $costoDb);
            if ($stmt->execute()) {
                $mensaje = "Competencia creada correctamente.";
                $tipo = "success";
            } else {
                $mensaje = "No se pudo crear la competencia: " . $conn->error;
                $tipo = "danger";
            }
        }
    }

    if ($accion === 'registrar_pago') {
        $id_competencia = trim($_POST['id_competencia'] ?? '');
        $documento_deportista = trim($_POST['documento_deportista'] ?? '');
        $fecha_pago = trim($_POST['fecha_pago'] ?? '');
        $valor = trim($_POST['valor'] ?? '');
        $metodo = trim($_POST['metodo'] ?? 'Efectivo');
        $observacion = trim($_POST['observacion'] ?? '');
        $id_usuario = $_SESSION['id_usuario'] ?? null;

        if ($id_competencia === '' || $documento_deportista === '' || $fecha_pago === '' || $valor === '') {
            $mensaje = "Completa todos los campos obligatorios del pago.";
            $tipo = "danger";
        } else {
            $stmt = $conn->prepare("INSERT INTO competencia_pagos (id_competencia, documento_deportista, fecha_pago, valor, metodo, observacion, id_usuario) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("isssssi", $id_competencia, $documento_deportista, $fecha_pago, $valor, $metodo, $observacion, $id_usuario);
            if ($stmt->execute()) {
                $id_comp_pago = $conn->insert_id;
                header("Location: factura_competencia.php?id=" . urlencode((string)$id_comp_pago));
                exit;
            } else {
                $mensaje = "No se pudo registrar el pago: " . $conn->error;
                $tipo = "danger";
            }
        }
    }
}

$competencias = $conn->query("SELECT id_competencia, nombre, lugar, fecha, costo_sugerido FROM competencias WHERE estado = 1 ORDER BY COALESCE(fecha, '1000-01-01') DESC, id_competencia DESC");
$competenciasRows = [];
if ($competencias) {
    while ($c = $competencias->fetch_assoc()) $competenciasRows[] = $c;
}

$deportistasRows = [];
$depRes = $conn->query("SELECT documento, nombres, apellidos, nivel FROM deportista WHERE estado = 1 ORDER BY nombres, apellidos");
if ($depRes) {
    while ($d = $depRes->fetch_assoc()) $deportistasRows[] = $d;
}

$f_fecha_inicio = $_GET['fecha_inicio'] ?? date('Y-m-01');
$f_fecha_fin = $_GET['fecha_fin'] ?? date('Y-m-d');
$f_competencia = $_GET['id_competencia'] ?? '';
$f_deportista = $_GET['documento_deportista'] ?? '';
$view_reg = $_GET['view_reg'] ?? 'tabla';
$reg_id = trim((string)($_GET['reg_id'] ?? ''));
$f_deportista_label = '';
if ($f_deportista !== '') {
    foreach ($deportistasRows as $d) {
        if ((string)($d['documento'] ?? '') === (string)$f_deportista) {
            $f_deportista_label = trim(($d['nombres'] ?? '') . ' ' . ($d['apellidos'] ?? '')) . ' (' . ($d['nivel'] ?? '') . ') [' . ($d['documento'] ?? '') . ']';
            break;
        }
    }
}

$where = "WHERE cp.fecha_pago BETWEEN ? AND ?";
$types = "ss";
$params = [$f_fecha_inicio, $f_fecha_fin];

if ($f_competencia !== '') {
    $where .= " AND cp.id_competencia = ?";
    $types .= "i";
    $params[] = (int)$f_competencia;
}
if ($f_deportista !== '') {
    $where .= " AND cp.documento_deportista = ?";
    $types .= "s";
    $params[] = $f_deportista;
}

$sql = "
    SELECT
        cp.id_comp_pago,
        cp.fecha_pago,
        cp.valor,
        cp.metodo,
        cp.observacion,
        c.id_competencia,
        c.nombre AS competencia,
        c.lugar AS comp_lugar,
        c.fecha AS comp_fecha,
        dep.documento AS dep_documento,
        dep.nombres AS dep_nombres,
        dep.apellidos AS dep_apellidos,
        dep.nivel AS dep_nivel
    FROM competencia_pagos cp
    INNER JOIN competencias c ON c.id_competencia = cp.id_competencia
    LEFT JOIN deportista dep ON dep.documento = cp.documento_deportista
    $where
    ORDER BY cp.fecha_pago DESC, cp.id_comp_pago DESC
";

$registros = null;
$total = 0;
$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $registros = $stmt->get_result();
}

$rowsReg = [];
$total = 0;
if ($registros) {
    while ($r = $registros->fetch_assoc()) {
        $rowsReg[] = $r;
        $total += (float)($r['valor'] ?? 0);
    }
}

class DoublyNodeReg {
    public array $value;
    public ?DoublyNodeReg $prev = null;
    public ?DoublyNodeReg $next = null;

    public function __construct(array $value) {
        $this->value = $value;
    }
}

class DoublyCircularListReg {
    public ?DoublyNodeReg $head = null;
    public array $byKey = [];

    public function append(string $key, array $value): void {
        $node = new DoublyNodeReg($value);
        $this->byKey[$key] = $node;
        if ($this->head === null) {
            $this->head = $node;
            $node->next = $node;
            $node->prev = $node;
            return;
        }
        $tail = $this->head->prev;
        $node->next = $this->head;
        $node->prev = $tail;
        $tail->next = $node;
        $this->head->prev = $node;
    }

    public function get(string $key): ?DoublyNodeReg {
        return $this->byKey[$key] ?? null;
    }
}

$listReg = null;
$currentNodeReg = null;
if ($view_reg === 'circular' && count($rowsReg) > 0) {
    $listReg = new DoublyCircularListReg();
    foreach ($rowsReg as $r) {
        $key = (string)($r['id_comp_pago'] ?? '');
        if ($key !== '') $listReg->append($key, $r);
    }
    if ($reg_id === '' && $listReg->head) {
        $reg_id = (string)($listReg->head->value['id_comp_pago'] ?? '');
    }
    $currentNodeReg = $reg_id !== '' ? $listReg->get($reg_id) : null;
    if ($currentNodeReg === null && $listReg->head) $currentNodeReg = $listReg->head;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../../public/assets/css/estilos.css">
    <title>Competencias</title>
</head>
<body class="modulo">
<div class="container py-3">
    <div class="card p-3 mb-3">
        <h3 class="mb-0">Competencias</h3>
    </div>

    <?php if ($mensaje !== ""): ?>
        <div class="alert alert-<?= $tipo ?>"><?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>

    <div class="row g-3 no-print">
        <div class="col-lg-5">
            <div class="card p-3 h-100">
                <h5 class="mb-3">Crear competencia</h5>
                <form method="POST" class="row g-3">
                    <input type="hidden" name="accion" value="crear_competencia">
                    <div class="col-12">
                        <label class="form-label">Nombre</label>
                        <input type="text" name="nombre" class="form-control" maxlength="150" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Lugar (opcional)</label>
                        <input type="text" name="lugar" class="form-control" maxlength="150">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Fecha (opcional)</label>
                        <input type="date" name="fecha" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Valor sugerido (opcional)</label>
                        <input type="number" name="costo_sugerido" min="0" step="0.01" class="form-control">
                    </div>
                    <div class="col-12">
                        <button class="btn btn-danger">Guardar competencia</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card p-3 h-100">
                <h5 class="mb-3">Registrar pago de competencia</h5>
                <form id="formPagoCompetencia" method="POST" class="row g-3">
                    <input type="hidden" name="accion" value="registrar_pago">
                    <div class="col-md-6">
                        <label class="form-label">Competencia</label>
                        <select id="selCompetencia" name="id_competencia" class="form-select" required>
                            <option value="">Selecciona</option>
                            <?php foreach ($competenciasRows as $c): ?>
                                <option value="<?= (int)$c['id_competencia'] ?>" data-costo="<?= htmlspecialchars((string)($c['costo_sugerido'] ?? '')) ?>">
                                    <?= htmlspecialchars($c['nombre']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Deportista</label>
                        <input id="dep_busqueda_pago" type="text" class="form-control" placeholder="Escribe el nombre..." autocomplete="off" required>
                        <datalist id="depsListCompetencia">
                            <?php foreach ($deportistasRows as $d): ?>
                                <option value="<?= htmlspecialchars(trim(($d['nombres'] ?? '') . ' ' . ($d['apellidos'] ?? '')) . ' (' . ($d['nivel'] ?? '') . ') [' . ($d['documento'] ?? '') . ']') ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                        <input type="hidden" name="documento_deportista" id="documento_deportista_pago">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Fecha de pago</label>
                        <input type="date" name="fecha_pago" value="<?= date('Y-m-d') ?>" class="form-control" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Valor</label>
                        <input id="inpValor" type="number" name="valor" min="0" step="0.01" class="form-control" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Método</label>
                        <select name="metodo" class="form-select">
                            <option value="Efectivo">Efectivo</option>
                            <option value="Transferencia">Transferencia</option>
                            <option value="Otro">Otro</option>
                        </select>
                    </div>

                    <div class="col-12">
                        <label class="form-label">Observación (opcional)</label>
                        <input type="text" name="observacion" class="form-control" maxlength="255" placeholder="Opcional">
                    </div>

                    <div class="col-12">
                        <button class="btn btn-danger">Guardar pago</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="card p-3 mt-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h5 class="mb-0">Registro de pagos</h5>
            <div class="text-muted">Filtra y revisa quién ya pagó</div>
        </div>

        <form method="GET" class="row g-3 align-items-end mb-3 no-print">
            <input type="hidden" name="view_reg" value="<?= htmlspecialchars((string)$view_reg) ?>">
            <input type="hidden" name="reg_id" value="<?= htmlspecialchars((string)$reg_id) ?>">
            <div class="col-md-3">
                <label class="form-label">Desde</label>
                <input type="date" name="fecha_inicio" value="<?= htmlspecialchars($f_fecha_inicio) ?>" class="form-control" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Hasta</label>
                <input type="date" name="fecha_fin" value="<?= htmlspecialchars($f_fecha_fin) ?>" class="form-control" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Competencia</label>
                <select name="id_competencia" class="form-select">
                    <option value="">Todas</option>
                    <?php foreach ($competenciasRows as $c): ?>
                        <option value="<?= (int)$c['id_competencia'] ?>" <?= (string)$f_competencia === (string)$c['id_competencia'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($c['nombre']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Deportista</label>
                <input id="dep_busqueda_filtro" type="text" class="form-control" value="<?= htmlspecialchars($f_deportista_label) ?>" placeholder="Todos" autocomplete="off">
                <input type="hidden" name="documento_deportista" id="documento_deportista_filtro" value="<?= htmlspecialchars((string)$f_deportista) ?>">
            </div>
            <div class="col-12">
                <button class="btn btn-danger">Filtrar</button>
                <button type="button" class="btn btn-outline-light ms-2" onclick="window.print()">Exportar PDF</button>
            </div>
        </form>

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
            <div class="btn-group" role="group" aria-label="Selector de vista">
                <?php
                    $baseReg = [
                        'fecha_inicio' => $f_fecha_inicio,
                        'fecha_fin' => $f_fecha_fin,
                        'id_competencia' => $f_competencia,
                        'documento_deportista' => $f_deportista
                    ];
                    $qTabla = http_build_query($baseReg + ['view_reg' => 'tabla']);
                    $qCircular = http_build_query($baseReg + ['view_reg' => 'circular', 'reg_id' => $reg_id]);
                ?>
                <a class="btn <?= $view_reg === 'tabla' ? 'btn-danger' : 'btn-outline-light' ?>" href="?<?= htmlspecialchars($qTabla) ?>">Tabla</a>
                <a class="btn <?= $view_reg === 'circular' ? 'btn-danger' : 'btn-outline-light' ?>" href="?<?= htmlspecialchars($qCircular) ?>">Lista circular</a>
            </div>
            <div class="text-muted">Total: $ <?= number_format((float)$total, 2, ',', '.') ?></div>
        </div>

        <?php if ($view_reg === 'circular'): ?>
            <?php if (!$currentNodeReg): ?>
                <div class="text-center">No hay pagos en el rango seleccionado.</div>
            <?php else: ?>
                <?php
                    $prevId = (string)($currentNodeReg->prev?->value['id_comp_pago'] ?? '');
                    $nextId = (string)($currentNodeReg->next?->value['id_comp_pago'] ?? '');
                    $r = $currentNodeReg->value;
                    $nombre = trim(($r['dep_nombres'] ?? '') . ' ' . ($r['dep_apellidos'] ?? '')) ?: ($r['dep_documento'] ?? '');
                    $qPrev = http_build_query($baseReg + ['view_reg' => 'circular', 'reg_id' => $prevId]);
                    $qNext = http_build_query($baseReg + ['view_reg' => 'circular', 'reg_id' => $nextId]);
                ?>
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3 no-print">
                    <div class="text-muted">Estructura: lista doblemente enlazada circular</div>
                    <div class="d-flex gap-2">
                        <a class="btn btn-outline-light btn-sm" href="?<?= htmlspecialchars($qPrev) ?>">Anterior</a>
                        <a class="btn btn-outline-light btn-sm" href="?<?= htmlspecialchars($qNext) ?>">Siguiente</a>
                        <a class="btn btn-danger btn-sm" href="factura_competencia.php?id=<?= (int)($r['id_comp_pago'] ?? 0) ?>" target="_blank">Ver factura</a>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="text-muted">Pago competencia</div>
                        <div class="fw-semibold">#<?= (int)($r['id_comp_pago'] ?? 0) ?></div>
                        <div class="text-muted mt-2">Fecha</div>
                        <div class="fw-semibold"><?= htmlspecialchars((string)($r['fecha_pago'] ?? '')) ?></div>
                        <div class="text-muted mt-2">Competencia</div>
                        <div class="fw-semibold"><?= htmlspecialchars((string)($r['competencia'] ?? '')) ?></div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted">Deportista</div>
                        <div class="fw-semibold"><?= htmlspecialchars($nombre) ?></div>
                        <div class="text-muted mt-2">Categoría</div>
                        <div class="fw-semibold"><?= htmlspecialchars((string)($r['dep_nivel'] ?? '')) ?></div>
                        <div class="text-muted mt-2">Valor</div>
                        <div class="fw-semibold">$ <?= number_format((float)($r['valor'] ?? 0), 2, ',', '.') ?></div>
                        <div class="text-muted mt-2">Método</div>
                        <div class="fw-semibold"><?= htmlspecialchars((string)($r['metodo'] ?? '')) ?></div>
                        <div class="text-muted mt-2">Observación</div>
                        <div class="fw-semibold"><?= htmlspecialchars((string)($r['observacion'] ?? '')) ?></div>
                    </div>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped align-middle">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Fecha pago</th>
                            <th>Competencia</th>
                            <th>Deportista</th>
                            <th>Categoría</th>
                            <th>Valor</th>
                            <th>Método</th>
                            <th class="no-print">Factura</th>
                            <th>Observación</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (count($rowsReg) > 0): ?>
                        <?php foreach ($rowsReg as $r): ?>
                            <tr>
                                <td><?= (int)($r['id_comp_pago'] ?? 0) ?></td>
                                <td><?= htmlspecialchars((string)($r['fecha_pago'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string)($r['competencia'] ?? '')) ?></td>
                                <td><?= htmlspecialchars(trim(($r['dep_nombres'] ?? '') . ' ' . ($r['dep_apellidos'] ?? '')) ?: ($r['dep_documento'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string)($r['dep_nivel'] ?? '')) ?></td>
                                <td>$ <?= number_format((float)($r['valor'] ?? 0), 2, ',', '.') ?></td>
                                <td><?= htmlspecialchars((string)($r['metodo'] ?? '')) ?></td>
                                <td class="no-print">
                                    <a class="btn btn-outline-light btn-sm" href="factura_competencia.php?id=<?= (int)($r['id_comp_pago'] ?? 0) ?>" target="_blank">Ver</a>
                                </td>
                                <td><?= htmlspecialchars((string)($r['observacion'] ?? '')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="9" class="text-center">No hay pagos en el rango seleccionado.</td></tr>
                    <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="5" class="text-end">Total</th>
                            <th colspan="4">$ <?= number_format((float)$total, 2, ',', '.') ?></th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
(() => {
    const sel = document.getElementById('selCompetencia');
    const inp = document.getElementById('inpValor');
    const sync = () => {
        const opt = sel?.selectedOptions?.[0];
        const costo = (opt?.getAttribute('data-costo') || '').trim();
        if (costo !== '' && inp && (inp.value || '').trim() === '') inp.value = costo;
    };
    sel?.addEventListener('change', sync);
    sync();
})();
</script>
<script>
(() => {
    const normalize = (s) => (s || '')
        .toString()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/\s+/g, ' ')
        .trim();

    class BSTNode {
        constructor(key, baseKey, idx) {
            this.key = key;
            this.baseKey = baseKey;
            this.idx = idx;
            this.left = null;
            this.right = null;
            this.parent = null;
        }
    }

    class BST {
        constructor() {
            this.root = null;
        }
        insert(baseKey, idx) {
            const key = `${baseKey}\u0000${idx}`;
            const node = new BSTNode(key, baseKey, idx);
            if (!this.root) {
                this.root = node;
                return;
            }
            let cur = this.root;
            while (true) {
                if (key < cur.key) {
                    if (!cur.left) {
                        cur.left = node;
                        node.parent = cur;
                        return;
                    }
                    cur = cur.left;
                } else {
                    if (!cur.right) {
                        cur.right = node;
                        node.parent = cur;
                        return;
                    }
                    cur = cur.right;
                }
            }
        }
        lowerBound(baseKey) {
            const key = `${baseKey}\u0000`;
            let cur = this.root;
            let best = null;
            while (cur) {
                if (cur.key >= key) {
                    best = cur;
                    cur = cur.left;
                } else {
                    cur = cur.right;
                }
            }
            return best;
        }
        successor(node) {
            if (!node) return null;
            if (node.right) {
                let x = node.right;
                while (x.left) x = x.left;
                return x;
            }
            let cur = node;
            while (cur.parent && cur === cur.parent.right) cur = cur.parent;
            return cur.parent || null;
        }
        prefixSearch(prefix, limit = 12) {
            const out = [];
            let n = this.lowerBound(prefix);
            while (n && out.length < limit) {
                if (!n.baseKey.startsWith(prefix)) break;
                out.push(n.idx);
                n = this.successor(n);
            }
            return out;
        }
    }

    const mountAutocomplete = ({ input, datalist, onPick }) => {
        if (!input || !datalist) return () => {};

        const options = Array.from(datalist.querySelectorAll('option'));
        const items = options.map((o) => (o.getAttribute('value') || '').toString()).filter(Boolean);
        const itemsNorm = items.map(normalize);
        const tree = new BST();
        for (let i = 0; i < itemsNorm.length; i++) {
            if (itemsNorm[i]) tree.insert(itemsNorm[i], i);
        }

        const menu = document.createElement('div');
        menu.className = 'ac-menu';
        menu.style.display = 'none';
        document.body.appendChild(menu);

        let active = -1;
        let currentIdx = [];

        const positionMenu = () => {
            const r = input.getBoundingClientRect();
            menu.style.left = `${Math.round(r.left)}px`;
            menu.style.top = `${Math.round(r.bottom + 6)}px`;
            menu.style.width = `${Math.round(r.width)}px`;
        };

        const close = () => {
            menu.style.display = 'none';
            menu.innerHTML = '';
            active = -1;
            currentIdx = [];
        };

        const render = (idxs) => {
            menu.innerHTML = '';
            if (idxs.length === 0) {
                const empty = document.createElement('div');
                empty.className = 'ac-empty';
                empty.textContent = 'Sin coincidencias';
                menu.appendChild(empty);
                return;
            }
            idxs.forEach((idx, k) => {
                const label = items[idx] || '';
                const el = document.createElement('div');
                el.className = 'ac-item' + (k === active ? ' is-active' : '');
                const match = label.match(/\[([^\]]+)\]\s*$/);
                const doc = match ? match[1] : '';
                const left = document.createElement('div');
                left.textContent = label;
                const right = document.createElement('div');
                right.className = 'ac-muted';
                right.textContent = doc ? `#${doc}` : '';
                el.appendChild(left);
                el.appendChild(right);
                el.addEventListener('mousedown', (e) => {
                    e.preventDefault();
                    onPick(label);
                    close();
                });
                menu.appendChild(el);
            });
        };

        const openFor = (q) => {
            const nq = normalize(q);
            const idxs = nq ? tree.prefixSearch(nq, 12) : [];
            currentIdx = idxs;
            active = idxs.length > 0 ? 0 : -1;
            positionMenu();
            render(idxs);
            menu.style.display = 'block';
        };

        const highlight = () => {
            const children = Array.from(menu.querySelectorAll('.ac-item'));
            children.forEach((c, i) => c.classList.toggle('is-active', i === active));
            if (active >= 0 && children[active]) children[active].scrollIntoView({ block: 'nearest' });
        };

        const onInput = () => {
            const v = (input.value || '').toString();
            if (normalize(v).length < 2) { close(); return; }
            openFor(v);
        };

        const onKeyDown = (e) => {
            if (menu.style.display !== 'block') return;
            if (e.key === 'Escape') { e.preventDefault(); close(); return; }
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                active = Math.min((currentIdx.length - 1), active + 1);
                highlight();
                return;
            }
            if (e.key === 'ArrowUp') {
                e.preventDefault();
                active = Math.max(0, active - 1);
                highlight();
                return;
            }
            if (e.key === 'Enter') {
                if (active >= 0 && currentIdx[active] !== undefined) {
                    e.preventDefault();
                    const label = items[currentIdx[active]] || '';
                    onPick(label);
                    close();
                }
            }
        };

        const onDocClick = (e) => {
            if (e.target === menu || menu.contains(e.target) || e.target === input) return;
            close();
        };

        input.addEventListener('input', onInput);
        input.addEventListener('focus', onInput);
        input.addEventListener('keydown', onKeyDown);
        window.addEventListener('scroll', () => { if (menu.style.display === 'block') positionMenu(); }, true);
        window.addEventListener('resize', () => { if (menu.style.display === 'block') positionMenu(); });
        document.addEventListener('mousedown', onDocClick);

        return () => {
            input.removeEventListener('input', onInput);
            input.removeEventListener('focus', onInput);
            input.removeEventListener('keydown', onKeyDown);
            document.removeEventListener('mousedown', onDocClick);
            menu.remove();
        };
    };

    const inputPago = document.getElementById('dep_busqueda_pago');
    const hiddenPago = document.getElementById('documento_deportista_pago');
    const formPago = document.getElementById('formPagoCompetencia');
    const inputFiltro = document.getElementById('dep_busqueda_filtro');
    const hiddenFiltro = document.getElementById('documento_deportista_filtro');
    const datalist = document.getElementById('depsListCompetencia');
    const extract = (value) => {
        const match = (value || '').match(/\[([^\]]+)\]\s*$/);
        return match ? match[1] : '';
    };
    const syncPago = () => { hiddenPago.value = extract(inputPago?.value); };
    const syncFiltro = () => { hiddenFiltro.value = extract(inputFiltro?.value); };

    mountAutocomplete({
        input: inputPago,
        datalist,
        onPick: (label) => {
            if (!inputPago) return;
            inputPago.value = label;
            syncPago();
        }
    });

    mountAutocomplete({
        input: inputFiltro,
        datalist,
        onPick: (label) => {
            if (!inputFiltro) return;
            inputFiltro.value = label;
            syncFiltro();
        }
    });

    inputPago?.addEventListener('input', syncPago);
    inputFiltro?.addEventListener('input', syncFiltro);
    formPago?.addEventListener('submit', (e) => {
        syncPago();
        if (!hiddenPago.value) {
            e.preventDefault();
            alert('Selecciona un deportista de la lista.');
            inputPago?.focus();
        }
    });
})();
</script>
</body>
</html>
