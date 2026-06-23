<?php
// 🔥 EVITA ERRORES EN JSON
error_reporting(0);
ini_set('display_errors', 0);

session_name('CLUBDEPORTIVOSESSID');
session_start();
require_once '../config/conexion.php';

// 🔥 RESPUESTA JSON
header('Content-Type: application/json; charset=utf-8');

// 📥 LEER DATOS
$data = json_decode(file_get_contents("php://input"), true);

// 🔴 VALIDAR ENTRADA
if (!is_array($data) || empty($data['username']) || empty($data['password'])) {
    echo json_encode([
        "success" => false,
        "message" => "Datos no recibidos correctamente"
    ]);
    exit;
}

$username = trim($data['username']);
$password = trim($data['password']);

// 🔍 CONSULTA SEGURA
$stmt = $conn->prepare("SELECT * FROM usuario WHERE username = ? AND estado = 1");

if (!$stmt) {
    echo json_encode([
        "success" => false,
        "message" => "Error en la base de datos"
    ]);
    exit;
}

$stmt->bind_param("s", $username);
$stmt->execute();
$result = $stmt->get_result();

// 🔴 VALIDAR USUARIO
if ($result && $result->num_rows > 0) {

    $user = $result->fetch_assoc();

    if (($user['rol'] ?? '') === 'docente') {
        $doc = $user['documento_docente'] ?? null;
        if (!$doc) {
            $upd = $conn->prepare("UPDATE usuario SET estado = 0 WHERE id_usuario = ?");
            $upd->bind_param("i", $user['id_usuario']);
            $upd->execute();
            echo json_encode([
                "success" => false,
                "message" => "Usuario no encontrado"
            ]);
            exit;
        }

        $checkDoc = $conn->prepare("SELECT estado FROM docente WHERE documento = ? LIMIT 1");
        $checkDoc->bind_param("s", $doc);
        $checkDoc->execute();
        $docRes = $checkDoc->get_result();
        $docRow = $docRes ? $docRes->fetch_assoc() : null;
        if (!$docRow || (int)($docRow['estado'] ?? 0) !== 1) {
            $upd = $conn->prepare("UPDATE usuario SET estado = 0 WHERE id_usuario = ?");
            $upd->bind_param("i", $user['id_usuario']);
            $upd->execute();
            echo json_encode([
                "success" => false,
                "message" => "Usuario no encontrado"
            ]);
            exit;
        }
    }
    if (($user['rol'] ?? '') === 'alumno') {
        $dep = $user['documento_deportista'] ?? null;
        if (!$dep) {
            echo json_encode([
                "success" => false,
                "message" => "Usuario no encontrado"
            ]);
            exit;
        }

        $checkDep = $conn->prepare("SELECT estado FROM deportista WHERE documento = ? LIMIT 1");
        if ($checkDep) {
            $checkDep->bind_param("s", $dep);
            $checkDep->execute();
            $depRes = $checkDep->get_result();
            $depRow = $depRes ? $depRes->fetch_assoc() : null;
            if (!$depRow || (int)($depRow['estado'] ?? 0) !== 1) {
                $upd = $conn->prepare("UPDATE usuario SET estado = 0 WHERE id_usuario = ?");
                if ($upd) {
                    $upd->bind_param("i", $user['id_usuario']);
                    $upd->execute();
                }
                echo json_encode([
                    "success" => false,
                    "message" => "Usuario no encontrado"
                ]);
                exit;
            }
        }
    }

    // 🔐 VALIDAR CONTRASEÑA (simple por ahora)
    if ($password === $user['password']) {

        //  CREAR SESIÓN
        $_SESSION['id_usuario'] = $user['id_usuario'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['rol'] = $user['rol'];

        //  CLAVE PARA DOCENTES
        $_SESSION['documento_docente'] = $user['documento_docente'] ?? null;
        $_SESSION['documento_deportista'] = $user['documento_deportista'] ?? null;

        echo json_encode([
            "success" => true,
            "rol" => $user['rol']
        ]);

    } else {
        echo json_encode([
            "success" => false,
            "message" => "Contraseña incorrecta"
        ]);
    }

} else {
    echo json_encode([
        "success" => false,
        "message" => "Usuario no encontrado"
    ]);
}

exit;
?>
