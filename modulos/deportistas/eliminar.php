<?php
session_name('CLUBDEPORTIVOSESSID');
session_start();
include '../../config/conexion.php';

if (!isset($_SESSION['username']) || ($_SESSION['rol'] ?? '') !== 'admin') {
    echo "Acceso denegado.";
    exit;
}

$id = $_GET['documento'] ?? '';
if ($id === '') {
    header("Location: listar.php");
    exit;
}

try {
    $conn->begin_transaction();

    $stmtAs = $conn->prepare("DELETE FROM asistencia WHERE documento_deportista = ?");
    $stmtAs->bind_param("s", $id);
    $stmtAs->execute();

    $stmtPag = $conn->prepare("DELETE FROM pagos WHERE documento_deportista = ?");
    $stmtPag->bind_param("s", $id);
    $stmtPag->execute();

    $stmtComp = $conn->prepare("DELETE FROM competencia_pagos WHERE documento_deportista = ?");
    $stmtComp->bind_param("s", $id);
    $stmtComp->execute();

    $stmtDep = $conn->prepare("DELETE FROM deportista WHERE documento = ?");
    $stmtDep->bind_param("s", $id);
    $stmtDep->execute();

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
}

header("Location: listar.php");
