<?php
session_name('CLUBDEPORTIVOSESSID');
session_start();
include '../../config/conexion.php';

$mensaje = "";
$rol = $_SESSION['rol'] ?? '';
$docente = $_SESSION['documento_docente'] ?? null;

if (!isset($_SESSION['username'])) {
    echo "Acceso denegado.";
    exit;
}

$niveles = ['Principiante', 'Intermedio', 'Avanzado'];
$nivel_seleccionado = trim($_GET['nivel'] ?? '');
if (!in_array($nivel_seleccionado, $niveles, true)) {
    $nivel_seleccionado = '';
}

$grupo_seleccionado = null;
$info_horario = null;
if ($rol === 'docente' && $docente) {
    $hasFecha = false;
    $col = $conn->query("SHOW COLUMNS FROM horarios LIKE 'fecha'");
    if ($col && $col->num_rows > 0) {
        $hasFecha = true;
    }

    $dias = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];
    $hoy = date('Y-m-d');
    $dia_hoy = $dias[(int)date('N')] ?? '';
    $hora_actual = date('H:i:s');

    if ($hasFecha) {
        $stmtHoy = $conn->prepare("
            SELECT fecha, dia, hora_inicio, hora_fin, grupo
            FROM horarios
            WHERE documento_docente = ?
              AND (
                    (fecha = ?)
                    OR (fecha IS NULL AND dia = ?)
                  )
            ORDER BY hora_inicio ASC
        ");
        $stmtHoy->bind_param("sss", $docente, $hoy, $dia_hoy);
    } else {
        $stmtHoy = $conn->prepare("
            SELECT NULL AS fecha, dia, hora_inicio, hora_fin, grupo
            FROM horarios
            WHERE documento_docente = ?
              AND dia = ?
            ORDER BY hora_inicio ASC
        ");
        $stmtHoy->bind_param("ss", $docente, $dia_hoy);
    }
    $stmtHoy->execute();
    $resHoy = $stmtHoy->get_result();

    $horariosHoy = [];
    while ($h = $resHoy->fetch_assoc()) {
        $horariosHoy[] = $h;
    }

    if (count($horariosHoy) > 0) {
        $seleccion = null;
        foreach ($horariosHoy as $h) {
            $start = $h['hora_inicio'] ?? '00:00:00';
            $end = $h['hora_fin'] ?? '00:00:00';
            $overnight = $start > $end;
            if (!$overnight) {
                if ($hora_actual >= $start && $hora_actual <= $end) {
                    $seleccion = $h;
                    break;
                }
            } else {
                if ($hora_actual >= $start || $hora_actual <= $end) {
                    $seleccion = $h;
                    break;
                }
            }
        }
        if (!$seleccion) {
            $seleccion = $horariosHoy[0];
        }

        $grupo_seleccionado = $seleccion['grupo'] ?? null;
        $fecha_info = $seleccion['fecha'] ?: $hoy;
        $dia_info = $seleccion['dia'] ?: $dia_hoy;
        $info_horario = $fecha_info . " · " . $dia_info . " · " . ($seleccion['hora_inicio'] ?? '') . " - " . ($seleccion['hora_fin'] ?? '');
    }
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['asistencia']) && is_array($_POST['asistencia'])) {
    $fecha = $_POST['fecha'] ?? date('Y-m-d');
    $asistencias = $_POST['asistencia'];
    $nivel_post = trim($_POST['nivel'] ?? '');

    if ($rol === 'docente') {
        if (!$docente) {
            $mensaje = "No se identificó el docente.";
        } elseif (!in_array($nivel_post, $niveles, true)) {
            $mensaje = "Selecciona una categoría válida.";
        } else {
            $permitidos = [];
            $stmtPerm = $conn->prepare("SELECT documento FROM deportista WHERE estado = 1 AND nivel = ?");
            $stmtPerm->bind_param("s", $nivel_post);
            $stmtPerm->execute();
            $resPerm = $stmtPerm->get_result();
            while ($p = $resPerm->fetch_assoc()) {
                $permitidos[$p['documento']] = true;
            }

            foreach ($asistencias as $doc_dep => $estado) {
                if (!isset($permitidos[$doc_dep])) {
                    continue;
                }
                $stmt = $conn->prepare("INSERT INTO asistencia (documento_deportista, fecha, estado, documento_docente) VALUES (?, ?, ?, ?)");
                $stmt->bind_param("ssss", $doc_dep, $fecha, $estado, $docente);
                $stmt->execute();
            }
            $mensaje = "Asistencias registradas correctamente";
        }
    } else {
        foreach ($asistencias as $doc_dep => $estado) {
            $stmt = $conn->prepare("INSERT INTO asistencia (documento_deportista, fecha, estado, documento_docente) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("ssss", $doc_dep, $fecha, $estado, $docente);
            $stmt->execute();
        }
        $mensaje = "Asistencias registradas correctamente";
    }
}

$deportistas = null;
if ($rol === 'docente') {
    if ($nivel_seleccionado === '' && $grupo_seleccionado && in_array($grupo_seleccionado, $niveles, true)) {
        $nivel_seleccionado = $grupo_seleccionado;
    }
    if ($nivel_seleccionado === '') {
        $nivel_seleccionado = 'Principiante';
    }
    $stmtDep = $conn->prepare("SELECT documento, nombres, apellidos, nivel FROM deportista WHERE estado = 1 AND nivel = ? ORDER BY nombres, apellidos");
    $stmtDep->bind_param("s", $nivel_seleccionado);
    $stmtDep->execute();
    $deportistas = $stmtDep->get_result();
} else {
    $deportistas = $conn->query("SELECT documento, nombres, apellidos, nivel FROM deportista WHERE estado = 1 ORDER BY nivel, nombres");
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../../public/assets/css/estilos.css">
</head>
<body class="modulo">

<div class="container py-3">
    <div class="card p-3 mb-3">
        <h3 class="mb-0">Registrar Asistencia</h3>
    </div>
    
    <?php if($mensaje) echo "<div class='alert alert-success'>".htmlspecialchars($mensaje)."</div>"; ?>
    <?php if(($rol ?? '') === 'docente' && !$mensaje): ?>
        <div class="alert <?= $grupo_seleccionado ? 'alert-dark' : 'alert-warning' ?>">
            Categoría seleccionada: <strong><?= htmlspecialchars((string)$nivel_seleccionado) ?></strong>
            <?php if ($grupo_seleccionado): ?>
                · Asignada por horario: <strong><?= htmlspecialchars($grupo_seleccionado) ?></strong>
                <?php if ($info_horario): ?> · <span class="text-muted"><?= htmlspecialchars($info_horario) ?></span><?php endif; ?>
            <?php else: ?>
                · No tienes horario asignado para hoy.
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <form method="POST">
        <div class="card p-3 mb-3">
            <div class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label">Fecha de Clase</label>
                    <input type="date" name="fecha" value="<?= date('Y-m-d') ?>" class="form-control" required>
                </div>
                <input type="hidden" name="nivel" value="<?= htmlspecialchars((string)$nivel_seleccionado) ?>">
                <div class="col-md-8 d-flex flex-wrap align-items-end justify-content-between gap-2">
                    <div class="text-muted">Marca la asistencia de cada deportista y guarda al final.</div>
                    <?php if (($rol ?? '') === 'docente'): ?>
                        <div class="btn-group" role="group" aria-label="Selector de categoría">
                            <input type="radio" class="btn-check" name="nivel_selector" id="nivel_principiante" value="Principiante" <?= $nivel_seleccionado === 'Principiante' ? 'checked' : '' ?>>
                            <label class="btn btn-outline-light btn-sm" for="nivel_principiante">Principiante</label>

                            <input type="radio" class="btn-check" name="nivel_selector" id="nivel_intermedio" value="Intermedio" <?= $nivel_seleccionado === 'Intermedio' ? 'checked' : '' ?>>
                            <label class="btn btn-outline-light btn-sm" for="nivel_intermedio">Intermedio</label>

                            <input type="radio" class="btn-check" name="nivel_selector" id="nivel_avanzado" value="Avanzado" <?= $nivel_seleccionado === 'Avanzado' ? 'checked' : '' ?>>
                            <label class="btn btn-outline-light btn-sm" for="nivel_avanzado">Avanzado</label>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="card p-3">
            <div class="table-responsive">
            <table class="table table-striped align-middle">
                <thead>
                    <tr>
                        <th>Deportista</th>
                        <th>Categoría</th>
                        <th>Estado</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($deportistas && $deportistas->num_rows > 0): ?>
                    <?php while($d = $deportistas->fetch_assoc()): ?>
                    <tr>
                        <td><?= $d['nombres'] ?> <?= $d['apellidos'] ?></td>
                        <td><span class="badge bg-secondary"><?= $d['nivel'] ?></span></td>
                        <td>
                            <div class="btn-group" role="group">
                                <input type="radio" class="btn-check" name="asistencia[<?= $d['documento'] ?>]" id="asistio_<?= $d['documento'] ?>" value="Asistió" checked>
                                <label class="btn btn-outline-success btn-sm" for="asistio_<?= $d['documento'] ?>">Asistió</label>

                                <input type="radio" class="btn-check" name="asistencia[<?= $d['documento'] ?>]" id="falto_<?= $d['documento'] ?>" value="Faltó">
                                <label class="btn btn-outline-danger btn-sm" for="falto_<?= $d['documento'] ?>">Faltó</label>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="3" class="text-center">No hay deportistas para la categoría seleccionada.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
            </div>
            <button type="submit" class="btn btn-danger w-100">Guardar Asistencias</button>
        </div>
    </form>
</div>

<script>
document.querySelectorAll('input[name="nivel_selector"]').forEach((input) => {
    input.addEventListener('change', () => {
        const url = new URL(window.location.href);
        url.searchParams.set('nivel', input.value);
        window.location.href = url.toString();
    });
});

document.querySelectorAll('input[type="radio"][name^="asistencia["]').forEach((input) => {
    input.addEventListener('change', () => {
        const tr = input.closest('tr');
        if (!tr) return;
        tr.classList.remove('table-success', 'table-danger');
        if (input.value === 'Asistió') tr.classList.add('table-success');
        if (input.value === 'Faltó') tr.classList.add('table-danger');
    });
});
</script>

</body>
</html>
