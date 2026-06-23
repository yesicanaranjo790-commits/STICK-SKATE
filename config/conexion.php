<?php
$conn = new mysqli("localhost", "root", "", "escuela_arzarios", 3308);

if ($conn->connect_error) {
    die("Error de conexión");
}
?>
