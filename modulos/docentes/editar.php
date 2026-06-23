<?php
include '../../config/conexion.php';

$doc = $_GET['doc'];

$data = $conn->query("SELECT * FROM docente WHERE documento='$doc'")->fetch_assoc();

if($_POST){
    $stmt = $conn->prepare("UPDATE docente SET 
        nombres=?, apellidos=?, telefono=?, correo=?, especialidad=?
        WHERE documento=?");

    $stmt->bind_param("ssssss",
        $_POST['nombres'],
        $_POST['apellidos'],
        $_POST['telefono'],
        $_POST['correo'],
        $_POST['especialidad'],
        $doc
    );

    $stmt->execute();
    header("Location: listar.php");
}
?>

<form method="POST">
<input name="nombres" value="<?= $data['nombres'] ?>">
<input name="apellidos" value="<?= $data['apellidos'] ?>">
<input name="telefono" value="<?= $data['telefono'] ?>">
<input name="correo" value="<?= $data['correo'] ?>">
<input name="especialidad" value="<?= $data['especialidad'] ?>">
<button>Actualizar</button>
</form>