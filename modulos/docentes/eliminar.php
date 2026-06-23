<?php
include '../../config/conexion.php';

$doc = $_GET['doc'] ?? '';

if ($doc === '') {
    header("Location: listar.php");
    exit;
}

try {
    $conn->begin_transaction();

    $stmtHor = $conn->prepare("DELETE FROM horarios WHERE documento_docente = ?");
    $stmtHor->bind_param("s", $doc);
    $stmtHor->execute();

    $stmtAs = $conn->prepare("DELETE FROM asistencia WHERE documento_docente = ?");
    $stmtAs->bind_param("s", $doc);
    $stmtAs->execute();

    $ids = [];
    $stmtIds = $conn->prepare("SELECT id_usuario FROM usuario WHERE documento_docente = ?");
    $stmtIds->bind_param("s", $doc);
    $stmtIds->execute();
    $resIds = $stmtIds->get_result();
    while ($u = $resIds->fetch_assoc()) {
        if (isset($u['id_usuario'])) {
            $ids[] = (int)$u['id_usuario'];
        }
    }

    if (count($ids) > 0) {
        foreach ($ids as $idUsuario) {
            $stmtPagos = $conn->prepare("UPDATE pagos SET id_usuario = NULL WHERE id_usuario = ?");
            $stmtPagos->bind_param("i", $idUsuario);
            $stmtPagos->execute();
        }
    }

    $stmtUsrDel = $conn->prepare("DELETE FROM usuario WHERE documento_docente = ?");
    $stmtUsrDel->bind_param("s", $doc);
    $stmtUsrDel->execute();

    $stmtDoc = $conn->prepare("UPDATE docente SET estado = 0 WHERE documento = ?");
    $stmtDoc->bind_param("s", $doc);
    $stmtDoc->execute();

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
}

header("Location: listar.php");
