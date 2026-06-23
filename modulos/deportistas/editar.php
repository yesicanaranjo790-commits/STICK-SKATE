<?php
session_name('CLUBDEPORTIVOSESSID');
session_start();
include '../../config/conexion.php';

$id = $_GET['documento'] ?? '';
if (!isset($_SESSION['username']) || ($_SESSION['rol'] ?? '') !== 'admin') {
    echo "Acceso denegado.";
    exit;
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
$ensureColumn('usuario', 'documento_deportista', "ALTER TABLE usuario ADD COLUMN documento_deportista VARCHAR(20) DEFAULT NULL");
$rolType = $conn->query("SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuario' AND COLUMN_NAME = 'rol'");
if ($rolType) {
    $rt = $rolType->fetch_assoc();
    $colType = (string)($rt['COLUMN_TYPE'] ?? '');
    if ($colType !== '' && stripos($colType, "'alumno'") === false) {
        $conn->query("ALTER TABLE usuario MODIFY rol ENUM('admin','docente','alumno') NOT NULL");
    }
}

$stmtData = $conn->prepare("SELECT * FROM deportista WHERE documento = ? LIMIT 1");
$stmtData->bind_param("s", $id);
$stmtData->execute();
$resData = $stmtData->get_result();
$data = $resData ? $resData->fetch_assoc() : null;
if (!$data) {
    echo "Deportista no encontrado.";
    exit;
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $newDoc = (string)($_POST['documento'] ?? $id);
    $correo = trim((string)($_POST['correo'] ?? ''));
    if ($correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $correo = '';
    }
    $prevCorreo = (string)($data['correo'] ?? '');

    $stmt = $conn->prepare("UPDATE deportista SET 
    documento=?,nombres=?, apellidos=?, fecha_nacimiento=?, eps=?, tipo_sangre=?, acudiente=?, contacto=?, correo=?, nivel=?
    WHERE documento=?");

    $stmt->bind_param("sssssssssss",
        $newDoc,
        $_POST['nombres'],
        $_POST['apellidos'],
        $_POST['fecha_nacimiento'],
        $_POST['eps'],
        $_POST['tipo_sangre'],
        $_POST['acudiente'],
        $_POST['contacto'],
        $correo,
        $_POST['nivel'],
        $id
    );

    $stmt->execute();

    if ($correo !== '') {
        if ($prevCorreo !== '' && $prevCorreo !== $correo) {
            $deact = $conn->prepare("UPDATE usuario SET estado = 0 WHERE username = ? AND rol = 'alumno' AND documento_deportista = ?");
            if ($deact) {
                $deact->bind_param("ss", $prevCorreo, $id);
                $deact->execute();
            }
        }

        $idUser = null;
        $qU = $conn->prepare("SELECT id_usuario FROM usuario WHERE username = ? LIMIT 1");
        if ($qU) {
            $qU->bind_param("s", $correo);
            $qU->execute();
            $rU = $qU->get_result();
            $rowU = $rU ? $rU->fetch_assoc() : null;
            $idUser = isset($rowU['id_usuario']) ? (int)$rowU['id_usuario'] : null;
        }

        if ($idUser) {
            $upU = $conn->prepare("UPDATE usuario SET password = ?, rol = 'alumno', documento_docente = NULL, documento_deportista = ?, estado = 1 WHERE id_usuario = ?");
            if ($upU) {
                $upU->bind_param("ssi", $newDoc, $newDoc, $idUser);
                $upU->execute();
            }
        } else {
            $inU = $conn->prepare("INSERT INTO usuario (username, password, rol, documento_docente, documento_deportista, estado) VALUES (?, ?, 'alumno', NULL, ?, 1)");
            if ($inU) {
                $inU->bind_param("sss", $correo, $newDoc, $newDoc);
                $inU->execute();
            }
        }
    }

    header("Location: listar.php");
    exit;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Deportista</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../../public/assets/css/estilos.css">
</head>
<body class="modulo">
<div class="container py-3">
    <div class="card p-3 mb-3">
        <h3 class="mb-0">Editar Deportista</h3>
    </div>

    <div class="card p-3">
        <form method="POST" class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Nombres</label>
                <input name="nombres" class="form-control" value="<?= htmlspecialchars((string)$data['nombres']) ?>" required>
            </div>
            <div class="col-md-4">
                <label class="form-label">Apellidos</label>
                <input name="apellidos" class="form-control" value="<?= htmlspecialchars((string)$data['apellidos']) ?>" required>
            </div>
            <div class="col-md-4">
                <label class="form-label">Documento</label>
                <input name="documento" class="form-control" value="<?= htmlspecialchars((string)$data['documento']) ?>" required>
            </div>

            <div class="col-md-4">
                <label class="form-label">Fecha de nacimiento</label>
                <input type="date" name="fecha_nacimiento" class="form-control" value="<?= htmlspecialchars((string)$data['fecha_nacimiento']) ?>" required>
            </div>
            <div class="col-md-4">
                <label class="form-label">EPS</label>
                <input name="eps" class="form-control" value="<?= htmlspecialchars((string)($data['eps'] ?? '')) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Tipo de sangre</label>
                <input name="tipo_sangre" class="form-control" value="<?= htmlspecialchars((string)($data['tipo_sangre'] ?? '')) ?>">
            </div>

            <div class="col-md-4">
                <label class="form-label">Acudiente</label>
                <input name="acudiente" class="form-control" value="<?= htmlspecialchars((string)($data['acudiente'] ?? '')) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Contacto</label>
                <input name="contacto" class="form-control" value="<?= htmlspecialchars((string)($data['contacto'] ?? '')) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Correo (cuenta alumno)</label>
                <input type="email" name="correo" class="form-control" value="<?= htmlspecialchars((string)($data['correo'] ?? '')) ?>" placeholder="correo@dominio.com">
                <div class="form-text">Usuario = correo, contraseña = documento.</div>
            </div>
            <div class="col-md-4">
                <label class="form-label">Nivel</label>
                <select name="nivel" class="form-select" required>
                    <option value="Principiante" <?= ($data['nivel'] ?? '') === "Principiante" ? "selected" : "" ?>>Principiante</option>
                    <option value="Intermedio" <?= ($data['nivel'] ?? '') === "Intermedio" ? "selected" : "" ?>>Intermedio</option>
                    <option value="Avanzado" <?= ($data['nivel'] ?? '') === "Avanzado" ? "selected" : "" ?>>Avanzado</option>
                </select>
            </div>

            <div class="col-12 d-flex gap-2">
                <button type="submit" class="btn btn-danger">Actualizar</button>
                <a href="listar.php" class="btn btn-outline-light">Cancelar</a>
            </div>
        </form>
    </div>
</div>
</body>
</html>
