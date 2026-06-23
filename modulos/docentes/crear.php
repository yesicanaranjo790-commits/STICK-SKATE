<?php
include '../../config/conexion.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $doc = $_POST['documento'];

    $check = $conn->prepare("SELECT estado FROM docente WHERE documento=?");
    $check->bind_param("s", $doc);
    $check->execute();
    $res = $check->get_result();

    if($res->num_rows > 0){
        $row = $res->fetch_assoc();

        if($row['estado'] == 0){
            // 🔄 REACTIVAR
            $update = $conn->prepare("UPDATE docente SET 
                nombres=?, apellidos=?, telefono=?, correo=?, estado=1
                WHERE documento=?");

            $update->bind_param("sssss",
                $_POST['nombres'],
                $_POST['apellidos'],
                $_POST['telefono'],
                $_POST['correo'],
                $doc
            );

            $update->execute();
            $mensaje = "Docente reactivado";
        } else {
            $mensaje = "El documento ya existe";
        }

    } else {

        $stmt = $conn->prepare("INSERT INTO docente 
        (documento, nombres, apellidos, telefono, correo)
        VALUES (?, ?, ?, ?, ?)");

        $stmt->bind_param("sssss",
            $doc,
            $_POST['nombres'],
            $_POST['apellidos'],
            $_POST['telefono'],
            $_POST['correo'],
        );

        if ($stmt->execute()) {
            // 🔥 CREAR USUARIO AUTOMÁTICAMENTE PARA EL DOCENTE
            $username = strtolower(explode(' ', $_POST['nombres'])[0]) . rand(10, 99); // Ejemplo: juan54
            $password = $doc; // La contraseña inicial es su documento
            $rol = 'docente';

            $stmt_user = $conn->prepare("INSERT INTO usuario (username, password, rol, documento_docente) VALUES (?, ?, ?, ?)");
            $stmt_user->bind_param("ssss", $username, $password, $rol, $doc);
            $stmt_user->execute();

            $mensaje = "Docente registrado. Usuario: $username | Contraseña: $password";
        } else {
            $mensaje = "Error al registrar docente";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrar Docente</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../../public/assets/css/estilos.css">
</head>
<body class="modulo">
<div class="container py-3">
    <div class="card p-3 mb-3">
        <h3 class="mb-0">Registrar Docente</h3>
    </div>

    <?php if(isset($mensaje)): ?>
        <div class="alert alert-success"><?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>

    <div class="card p-3">
        <form method="POST" class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Documento</label>
                <input name="documento" class="form-control" required>
            </div>
            <div class="col-md-4">
                <label class="form-label">Nombres</label>
                <input name="nombres" class="form-control" required>
            </div>
            <div class="col-md-4">
                <label class="form-label">Apellidos</label>
                <input name="apellidos" class="form-control" required>
            </div>
            <div class="col-md-6">
                <label class="form-label">Teléfono</label>
                <input name="telefono" class="form-control">
            </div>
            <div class="col-md-6">
                <label class="form-label">Correo</label>
                <input name="correo" class="form-control">
            </div>

            <div class="col-12">
                <button type="submit" class="btn btn-danger">Guardar</button>
            </div>
        </form>
    </div>
</div>
</body>
</html>
