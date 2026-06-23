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
$documento_deportista = $_GET['documento_deportista'] ?? '';
$buscar = trim($_GET['buscar'] ?? '');
$view = $_GET['view'] ?? 'tabla';
$currentId = trim((string)($_GET['id'] ?? ''));

$deportistasRows = [];
$deportistas = $conn->query("SELECT documento, nombres, apellidos FROM deportista WHERE estado = 1 ORDER BY nombres, apellidos");
if ($deportistas) {
    while ($d = $deportistas->fetch_assoc()) $deportistasRows[] = $d;
}
$deportista_label = '';
if ($documento_deportista !== '') {
    foreach ($deportistasRows as $d) {
        if ((string)($d['documento'] ?? '') === (string)$documento_deportista) {
            $deportista_label = trim(($d['nombres'] ?? '') . ' ' . ($d['apellidos'] ?? '')) . ' [' . ($d['documento'] ?? '') . ']';
            break;
        }
    }
}

$where = "WHERE p.fecha_pago BETWEEN ? AND ?";
$types = "ss";
$params = [$fecha_inicio, $fecha_fin];

if ($documento_deportista !== '') {
    $where .= " AND p.documento_deportista = ?";
    $types .= "s";
    $params[] = $documento_deportista;
}

if ($buscar !== '') {
    $where .= " AND (dep.nombres LIKE ? OR dep.apellidos LIKE ? OR CONCAT(dep.nombres, ' ', dep.apellidos) LIKE ?)";
    $types .= "sss";
    $like = "%" . $buscar . "%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$sql = "
    SELECT 
        p.id_pago,
        p.fecha_pago,
        p.concepto,
        p.valor,
        p.metodo,
        p.observacion,
        dep.documento AS dep_documento,
        dep.nombres AS dep_nombres,
        dep.apellidos AS dep_apellidos
    FROM pagos p
    LEFT JOIN deportista dep ON dep.documento = p.documento_deportista
    $where
    ORDER BY p.fecha_pago DESC, p.id_pago DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$pagos = $stmt->get_result();

$rows = [];
$total = 0;
if ($pagos) {
    while ($p = $pagos->fetch_assoc()) {
        $rows[] = $p;
        $total += (float)($p['valor'] ?? 0);
    }
}

class DoublyNode {
    public array $value;
    public ?DoublyNode $prev = null;
    public ?DoublyNode $next = null;

    public function __construct(array $value) {
        $this->value = $value;
    }
}

class DoublyCircularList {
    public ?DoublyNode $head = null;
    public array $byKey = [];

    public function append(string $key, array $value): void {
        $node = new DoublyNode($value);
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

    public function get(string $key): ?DoublyNode {
        return $this->byKey[$key] ?? null;
    }
}

$list = null;
$currentNode = null;
if ($view === 'circular' && count($rows) > 0) {
    $list = new DoublyCircularList();
    foreach ($rows as $r) {
        $key = (string)($r['id_pago'] ?? '');
        if ($key !== '') $list->append($key, $r);
    }
    if ($currentId === '' && $list->head) {
        $currentId = (string)($list->head->value['id_pago'] ?? '');
    }
    $currentNode = $currentId !== '' ? $list->get($currentId) : null;
    if ($currentNode === null && $list->head) $currentNode = $list->head;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../../public/assets/css/estilos.css">
    <title>Consultar Pagos</title>
</head>
<body class="modulo">
<div class="container py-3">
    <div class="card p-3 mb-3">
        <h3 class="mb-0">Consultar Pagos</h3>
    </div>

    <div class="card p-3 mb-3">
        <form method="GET" class="row g-3 align-items-end">
            <input type="hidden" name="view" value="<?= htmlspecialchars((string)$view) ?>">
            <input type="hidden" name="id" value="<?= htmlspecialchars((string)$currentId) ?>">
            <div class="col-md-3">
                <label class="form-label">Desde</label>
                <input type="date" name="fecha_inicio" value="<?= htmlspecialchars($fecha_inicio) ?>" class="form-control" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Hasta</label>
                <input type="date" name="fecha_fin" value="<?= htmlspecialchars($fecha_fin) ?>" class="form-control" required>
            </div>
            <div class="col-md-6">
                <label class="form-label">Deportista (por nombre)</label>
                <input type="text" name="buscar" value="<?= htmlspecialchars($buscar) ?>" class="form-control" placeholder="Escribe el nombre del deportista...">
            </div>
            <div class="col-md-6">
                <label class="form-label">Deportista (seleccionar)</label>
                <input id="dep_busqueda_filtro" type="text" class="form-control" value="<?= htmlspecialchars($deportista_label) ?>" placeholder="Todos" autocomplete="off">
                <datalist id="depsList">
                    <?php foreach ($deportistasRows as $d): ?>
                        <option value="<?= htmlspecialchars(trim(($d['nombres'] ?? '') . ' ' . ($d['apellidos'] ?? '')) . ' [' . ($d['documento'] ?? '') . ']') ?>"></option>
                    <?php endforeach; ?>
                </datalist>
                <input type="hidden" name="documento_deportista" id="documento_deportista_filtro" value="<?= htmlspecialchars((string)$documento_deportista) ?>">
            </div>
            <div class="col-12">
                <button class="btn btn-danger">Filtrar</button>
            </div>
        </form>
    </div>

    <div class="card p-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div class="btn-group" role="group" aria-label="Selector de vista">
                <?php
                    $base = [
                        'fecha_inicio' => $fecha_inicio,
                        'fecha_fin' => $fecha_fin,
                        'buscar' => $buscar,
                        'documento_deportista' => $documento_deportista
                    ];
                    $qTabla = http_build_query($base + ['view' => 'tabla']);
                    $qCircular = http_build_query($base + ['view' => 'circular', 'id' => $currentId]);
                ?>
                <a class="btn <?= $view === 'tabla' ? 'btn-danger' : 'btn-outline-light' ?>" href="?<?= htmlspecialchars($qTabla) ?>">Tabla</a>
                <a class="btn <?= $view === 'circular' ? 'btn-danger' : 'btn-outline-light' ?>" href="?<?= htmlspecialchars($qCircular) ?>">Lista circular</a>
            </div>
            <div class="text-muted">Total: $ <?= number_format((float)$total, 2, ',', '.') ?></div>
        </div>

        <?php if ($view === 'circular'): ?>
            <?php if (!$currentNode): ?>
                <div class="text-center">No hay pagos en el rango seleccionado.</div>
            <?php else: ?>
                <?php
                    $prevId = (string)($currentNode->prev?->value['id_pago'] ?? '');
                    $nextId = (string)($currentNode->next?->value['id_pago'] ?? '');
                    $p = $currentNode->value;
                    $nombre = trim(($p['dep_nombres'] ?? '') . ' ' . ($p['dep_apellidos'] ?? '')) ?: ($p['dep_documento'] ?? '');
                    $qPrev = http_build_query($base + ['view' => 'circular', 'id' => $prevId]);
                    $qNext = http_build_query($base + ['view' => 'circular', 'id' => $nextId]);
                ?>
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                    <div class="text-muted">Estructura: lista doblemente enlazada circular</div>
                    <div class="d-flex gap-2">
                        <a class="btn btn-outline-light btn-sm" href="?<?= htmlspecialchars($qPrev) ?>">Anterior</a>
                        <a class="btn btn-outline-light btn-sm" href="?<?= htmlspecialchars($qNext) ?>">Siguiente</a>
                        <a class="btn btn-danger btn-sm" href="factura.php?id=<?= (int)($p['id_pago'] ?? 0) ?>" target="_blank">Ver factura</a>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="text-muted">Pago</div>
                        <div class="fw-semibold">#<?= (int)($p['id_pago'] ?? 0) ?></div>
                        <div class="text-muted mt-2">Fecha</div>
                        <div class="fw-semibold"><?= htmlspecialchars((string)($p['fecha_pago'] ?? '')) ?></div>
                        <div class="text-muted mt-2">Deportista</div>
                        <div class="fw-semibold"><?= htmlspecialchars($nombre) ?></div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted">Concepto</div>
                        <div class="fw-semibold"><?= htmlspecialchars((string)($p['concepto'] ?? '')) ?></div>
                        <div class="text-muted mt-2">Valor</div>
                        <div class="fw-semibold">$ <?= number_format((float)($p['valor'] ?? 0), 2, ',', '.') ?></div>
                        <div class="text-muted mt-2">Método</div>
                        <div class="fw-semibold"><?= htmlspecialchars((string)($p['metodo'] ?? '')) ?></div>
                        <div class="text-muted mt-2">Observación</div>
                        <div class="fw-semibold"><?= htmlspecialchars((string)($p['observacion'] ?? '')) ?></div>
                    </div>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped align-middle">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Fecha</th>
                            <th>Deportista</th>
                            <th>Concepto</th>
                            <th>Valor</th>
                            <th>Método</th>
                            <th>Factura</th>
                            <th>Observación</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (count($rows) > 0): ?>
                        <?php foreach ($rows as $p): ?>
                            <tr>
                                <td><?= (int)($p['id_pago'] ?? 0) ?></td>
                                <td><?= htmlspecialchars((string)($p['fecha_pago'] ?? '')) ?></td>
                                <td><?= htmlspecialchars(trim(($p['dep_nombres'] ?? '') . ' ' . ($p['dep_apellidos'] ?? '')) ?: ($p['dep_documento'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string)($p['concepto'] ?? '')) ?></td>
                                <td>$ <?= number_format((float)($p['valor'] ?? 0), 2, ',', '.') ?></td>
                                <td><?= htmlspecialchars((string)($p['metodo'] ?? '')) ?></td>
                                <td>
                                    <a class="btn btn-outline-light btn-sm" href="factura.php?id=<?= (int)($p['id_pago'] ?? 0) ?>" target="_blank">Ver</a>
                                </td>
                                <td><?= htmlspecialchars((string)($p['observacion'] ?? '')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="8" class="text-center">No hay pagos en el rango seleccionado.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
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

    const input = document.getElementById('dep_busqueda_filtro');
    const hidden = document.getElementById('documento_deportista_filtro');
    const datalist = document.getElementById('depsList');

    const extract = (value) => {
        const match = (value || '').match(/\[([^\]]+)\]\s*$/);
        return match ? match[1] : '';
    };
    const sync = () => { hidden.value = extract(input?.value); };

    mountAutocomplete({
        input,
        datalist,
        onPick: (label) => {
            if (!input) return;
            input.value = label;
            sync();
        }
    });

    input?.addEventListener('input', sync);
})();
</script>
</body>
</html>
