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

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $documento_deportista = trim($_POST['documento_deportista'] ?? '');
    $fecha_pago = trim($_POST['fecha_pago'] ?? '');
    $concepto = trim($_POST['concepto'] ?? '');
    $valor = trim($_POST['valor'] ?? '');
    $metodo = trim($_POST['metodo'] ?? 'Efectivo');
    $observacion = trim($_POST['observacion'] ?? '');
    $id_usuario = $_SESSION['id_usuario'] ?? null;

    if ($documento_deportista === '' || $fecha_pago === '' || $concepto === '' || $valor === '') {
        $mensaje = "Completa todos los campos obligatorios.";
        $tipo = "danger";
    } else {
        $stmt = $conn->prepare("INSERT INTO pagos (documento_deportista, fecha_pago, concepto, valor, metodo, observacion, id_usuario) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssssi", $documento_deportista, $fecha_pago, $concepto, $valor, $metodo, $observacion, $id_usuario);
        if ($stmt->execute()) {
            $id_pago = $conn->insert_id;
            header("Location: factura.php?id=" . urlencode((string)$id_pago));
            exit;
        } else {
            $mensaje = "No se pudo registrar el pago: " . $conn->error;
            $tipo = "danger";
        }
    }
}

$deportistas = $conn->query("SELECT documento, nombres, apellidos, nivel FROM deportista WHERE estado = 1 ORDER BY nombres, apellidos");
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../../public/assets/css/estilos.css">
    <title>Registrar Pago</title>
</head>
<body class="modulo">
<div class="container py-3">
    <div class="card p-3 mb-3">
        <h3 class="mb-0">Registrar Pago</h3>
    </div>

    <?php if ($mensaje !== ""): ?>
        <div class="alert alert-<?= $tipo ?>"><?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>

    <div class="card p-3">
        <form id="formPago" method="POST" class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Deportista</label>
                <input id="dep_busqueda" type="text" class="form-control" placeholder="Escribe el nombre..." autocomplete="off" required>
                <datalist id="depsList">
                    <?php if ($deportistas): ?>
                        <?php while ($d = $deportistas->fetch_assoc()): ?>
                            <option value="<?= htmlspecialchars(trim($d['nombres'] . ' ' . $d['apellidos']) . ' (' . ($d['nivel'] ?? '') . ') [' . $d['documento'] . ']') ?>"></option>
                        <?php endwhile; ?>
                    <?php endif; ?>
                </datalist>
                <input type="hidden" name="documento_deportista" id="documento_deportista">
            </div>

            <div class="col-md-6">
                <label class="form-label">Fecha de pago</label>
                <input type="date" name="fecha_pago" value="<?= date('Y-m-d') ?>" class="form-control" required>
            </div>

            <div class="col-md-6">
                <label class="form-label">Concepto</label>
                <select name="concepto" class="form-select" required>
                    <option value="Mensualidad">Mensualidad</option>
                    <option value="Inscripción">Inscripción</option>
                    <option value="Uniforme">Uniforme</option>
                    <option value="Otro">Otro</option>
                </select>
            </div>

            <div class="col-md-6">
                <label class="form-label">Valor</label>
                <input type="number" name="valor" min="0" step="0.01" class="form-control" required>
            </div>

            <div class="col-md-6">
                <label class="form-label">Método</label>
                <select name="metodo" class="form-select">
                    <option value="Efectivo">Efectivo</option>
                    <option value="Transferencia">Transferencia</option>
                    <option value="Otro">Otro</option>
                </select>
            </div>

            <div class="col-md-6">
                <label class="form-label">Observación</label>
                <input type="text" name="observacion" class="form-control" maxlength="255" placeholder="Opcional">
            </div>

            <div class="col-12">
                <button class="btn btn-danger">Guardar Pago</button>
            </div>
        </form>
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

    const form = document.getElementById('formPago');
    const input = document.getElementById('dep_busqueda');
    const hidden = document.getElementById('documento_deportista');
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
            input.value = label;
            sync();
        }
    });

    input?.addEventListener('input', sync);
    form?.addEventListener('submit', (e) => {
        sync();
        if (!hidden.value) {
            e.preventDefault();
            alert('Selecciona un deportista de la lista.');
            input?.focus();
        }
    });
})();
</script>
</body>
</html>
