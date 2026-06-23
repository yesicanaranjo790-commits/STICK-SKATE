<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/conexion.php';

$crearTabla = "CREATE TABLE IF NOT EXISTS inscripciones (
    id_inscripcion INT AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(40) NOT NULL UNIQUE,
    nombre_nino VARCHAR(160) NOT NULL,
    nombre_padre VARCHAR(160) DEFAULT NULL,
    telefono VARCHAR(30) DEFAULT NULL,
    fecha_pago DATE NOT NULL,
    valor DECIMAL(10,2) NOT NULL,
    metodo ENUM('Efectivo','Transferencia','Otro') NOT NULL DEFAULT 'Efectivo',
    observacion VARCHAR(255) DEFAULT NULL,
    estado ENUM('pendiente_datos','completada','cancelada') NOT NULL DEFAULT 'pendiente_datos',
    documento_deportista VARCHAR(20) DEFAULT NULL,
    id_pago INT DEFAULT NULL,
    id_usuario INT DEFAULT NULL,
    completed_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_inscripcion_documento (documento_deportista),
    INDEX idx_inscripcion_estado (estado)
)";
$conn->query($crearTabla);

$ensureColumn = function (string $table, string $column, string $ddl) use ($conn): void {
    $q = $conn->prepare("SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    if (!$q) {
        return;
    }
    $q->bind_param("ss", $table, $column);
    $q->execute();
    $res = $q->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    if ((int)($row['c'] ?? 0) === 0) {
        $conn->query($ddl);
    }
};

$ensureColumn('deportista', 'correo', "ALTER TABLE deportista ADD COLUMN correo VARCHAR(120) DEFAULT NULL");
$ensureColumn('deportista', 'tipo_documento', "ALTER TABLE deportista ADD COLUMN tipo_documento VARCHAR(30) DEFAULT NULL");
$ensureColumn('deportista', 'genero', "ALTER TABLE deportista ADD COLUMN genero VARCHAR(30) DEFAULT NULL");
$ensureColumn('deportista', 'ciudad_nacimiento', "ALTER TABLE deportista ADD COLUMN ciudad_nacimiento VARCHAR(120) DEFAULT NULL");
$ensureColumn('deportista', 'acepta_politicas', "ALTER TABLE deportista ADD COLUMN acepta_politicas TINYINT(1) NOT NULL DEFAULT 0");
$ensureColumn('deportista', 'nombre_acudiente', "ALTER TABLE deportista ADD COLUMN nombre_acudiente VARCHAR(120) DEFAULT NULL");
$ensureColumn('deportista', 'apellido_acudiente', "ALTER TABLE deportista ADD COLUMN apellido_acudiente VARCHAR(120) DEFAULT NULL");
$ensureColumn('deportista', 'tipo_documento_acudiente', "ALTER TABLE deportista ADD COLUMN tipo_documento_acudiente VARCHAR(30) DEFAULT NULL");
$ensureColumn('deportista', 'numero_documento_acudiente', "ALTER TABLE deportista ADD COLUMN numero_documento_acudiente VARCHAR(30) DEFAULT NULL");
$ensureColumn('deportista', 'correo_acudiente', "ALTER TABLE deportista ADD COLUMN correo_acudiente VARCHAR(120) DEFAULT NULL");
$ensureColumn('deportista', 'telefono_acudiente', "ALTER TABLE deportista ADD COLUMN telefono_acudiente VARCHAR(30) DEFAULT NULL");
$ensureColumn('deportista', 'direccion_residencia', "ALTER TABLE deportista ADD COLUMN direccion_residencia VARCHAR(180) DEFAULT NULL");
$ensureColumn('deportista', 'barrio', "ALTER TABLE deportista ADD COLUMN barrio VARCHAR(120) DEFAULT NULL");
$ensureColumn('deportista', 'parentesco_acudiente', "ALTER TABLE deportista ADD COLUMN parentesco_acudiente VARCHAR(80) DEFAULT NULL");
$ensureColumn('deportista', 'ciudad_residencia', "ALTER TABLE deportista ADD COLUMN ciudad_residencia VARCHAR(120) DEFAULT NULL");
$ensureColumn('deportista', 'foto_documento', "ALTER TABLE deportista ADD COLUMN foto_documento VARCHAR(255) DEFAULT NULL");
$ensureColumn('deportista', 'foto_nino', "ALTER TABLE deportista ADD COLUMN foto_nino VARCHAR(255) DEFAULT NULL");
$ensureColumn('deportista', 'foto_documento_reverso', "ALTER TABLE deportista ADD COLUMN foto_documento_reverso VARCHAR(255) DEFAULT NULL");
$ensureColumn('deportista', 'foto_registro_civil', "ALTER TABLE deportista ADD COLUMN foto_registro_civil VARCHAR(255) DEFAULT NULL");
$ensureColumn('usuario', 'documento_deportista', "ALTER TABLE usuario ADD COLUMN documento_deportista VARCHAR(20) DEFAULT NULL");

$rolType = $conn->query("SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuario' AND COLUMN_NAME = 'rol'");
if ($rolType) {
    $rt = $rolType->fetch_assoc();
    $colType = (string)($rt['COLUMN_TYPE'] ?? '');
    if ($colType !== '' && stripos($colType, "'alumno'") === false) {
        $conn->query("ALTER TABLE usuario MODIFY rol ENUM('admin','docente','alumno') NOT NULL");
    }
}

$send = function (array $payload): void {
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
};

$normalizeCode = function (string $code): string {
    return strtoupper(trim($code));
};

$safeName = function (string $text): string {
    return preg_replace('/[^a-zA-Z0-9_-]+/', '_', $text);
};

$saveUpload = function (string $field, string $prefix, string $documento) use ($safeName): array {
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
        return [null, null];
    }
    $f = $_FILES[$field];
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return [null, 'No se pudo subir el archivo ' . $field . '.'];
    }

    $tmp = (string)($f['tmp_name'] ?? '');
    if ($tmp === '') {
        return [null, 'No se pudo leer el archivo ' . $field . '.'];
    }

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    $mime = '';
    $fi = finfo_open(FILEINFO_MIME_TYPE);
    if ($fi) {
        $mime = (string)finfo_file($fi, $tmp);
        finfo_close($fi);
    }
    if (!isset($allowed[$mime])) {
        return [null, 'Solo se permiten imagenes JPG, PNG o WEBP.'];
    }

    $size = (int)($f['size'] ?? 0);
    if ($size > 5 * 1024 * 1024) {
        return [null, 'Cada imagen debe pesar maximo 5MB.'];
    }

    $publicDir = realpath(__DIR__ . '/../');
    if ($publicDir === false) {
        return [null, 'No se encontro la carpeta publica.'];
    }

    $folder = $publicDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'deportistas' . DIRECTORY_SEPARATOR . $safeName($documento);
    if (!is_dir($folder)) {
        @mkdir($folder, 0775, true);
    }
    if (!is_dir($folder)) {
        return [null, 'No se pudo crear la carpeta del deportista.'];
    }

    $ext = $allowed[$mime];
    $filename = $prefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    $target = $folder . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($tmp, $target)) {
        return [null, 'No se pudo guardar el archivo ' . $field . '.'];
    }

    return ['uploads/deportistas/' . $safeName($documento) . '/' . $filename, null];
};

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $codigo = $normalizeCode((string)($_GET['codigo'] ?? ''));
    if ($codigo === '') {
        $send(['ok' => false, 'message' => 'Escribe el codigo de inscripcion.']);
    }

    $stmt = $conn->prepare("SELECT codigo, nombre_nino, nombre_padre, telefono, fecha_pago, valor, metodo, estado, documento_deportista FROM inscripciones WHERE codigo = ? LIMIT 1");
    if (!$stmt) {
        $send(['ok' => false, 'message' => 'No se pudo consultar la inscripcion.']);
    }
    $stmt->bind_param("s", $codigo);
    $stmt->execute();
    $item = $stmt->get_result()->fetch_assoc();

    if (!$item) {
        $send(['ok' => false, 'message' => 'Codigo no encontrado.']);
    }

    if ((string)($item['estado'] ?? '') === 'completada') {
        $send([
            'ok' => true,
            'status' => 'completed',
            'message' => 'Este codigo ya fue usado.',
            'item' => [
                'codigo' => (string)$item['codigo'],
                'nombre_nino' => (string)($item['nombre_nino'] ?? ''),
                'documento_deportista' => (string)($item['documento_deportista'] ?? ''),
            ]
        ]);
    }

    $send([
        'ok' => true,
        'status' => 'pending',
        'item' => [
            'codigo' => (string)$item['codigo'],
            'nombre_nino' => (string)($item['nombre_nino'] ?? ''),
            'nombre_padre' => (string)($item['nombre_padre'] ?? ''),
            'telefono' => (string)($item['telefono'] ?? ''),
            'fecha_pago' => (string)($item['fecha_pago'] ?? ''),
            'valor' => (string)$item['valor'],
            'metodo' => (string)($item['metodo'] ?? ''),
        ]
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $send(['ok' => false, 'message' => 'Metodo no permitido.']);
}

$codigo = $normalizeCode((string)($_POST['codigo'] ?? ''));
$tipoDocumento = trim((string)($_POST['tipo_documento'] ?? ''));
$documento = trim((string)($_POST['documento'] ?? ''));
$nombres = trim((string)($_POST['nombres'] ?? ''));
$apellidos = trim((string)($_POST['apellidos'] ?? ''));
$fechaNacimiento = trim((string)($_POST['fecha_nacimiento'] ?? ''));
$eps = trim((string)($_POST['eps'] ?? ''));
$genero = trim((string)($_POST['genero'] ?? ''));
$ciudadNacimiento = trim((string)($_POST['ciudad_nacimiento'] ?? ''));
$tipoSangre = trim((string)($_POST['tipo_sangre'] ?? ''));
$nombreAcudiente = trim((string)($_POST['nombre_acudiente'] ?? ''));
$apellidoAcudiente = trim((string)($_POST['apellido_acudiente'] ?? ''));
$tipoDocumentoAcudiente = trim((string)($_POST['tipo_documento_acudiente'] ?? ''));
$numeroDocumentoAcudiente = trim((string)($_POST['numero_documento_acudiente'] ?? ''));
$correoAcceso = trim((string)($_POST['correo_acudiente'] ?? $_POST['correo'] ?? ''));
$telefonoAcudiente = trim((string)($_POST['telefono_acudiente'] ?? $_POST['contacto'] ?? ''));
$direccionResidencia = trim((string)($_POST['direccion_residencia'] ?? ''));
$barrio = trim((string)($_POST['barrio'] ?? ''));
$parentescoAcudiente = trim((string)($_POST['parentesco_acudiente'] ?? ''));
$ciudadResidencia = trim((string)($_POST['ciudad_residencia'] ?? ''));
$nivel = trim((string)($_POST['nivel'] ?? 'Principiante'));
$aceptaPoliticas = isset($_POST['acepta_politicas']) ? 1 : 0;

$permitidos = ['Principiante', 'Intermedio', 'Avanzado'];
if (!in_array($nivel, $permitidos, true)) {
    $nivel = 'Principiante';
}

if (
    $codigo === '' || $tipoDocumento === '' || $documento === '' || $nombres === '' || $apellidos === '' ||
    $fechaNacimiento === '' || $eps === '' || $genero === '' || $ciudadNacimiento === '' || $tipoSangre === '' ||
    $nombreAcudiente === '' || $apellidoAcudiente === '' || $tipoDocumentoAcudiente === '' || $numeroDocumentoAcudiente === '' ||
    $correoAcceso === '' || $telefonoAcudiente === '' || $direccionResidencia === '' || $barrio === '' ||
    $parentescoAcudiente === '' || $ciudadResidencia === ''
) {
    $send(['ok' => false, 'message' => 'Completa todos los campos obligatorios.']);
}

if ($aceptaPoliticas !== 1) {
    $send(['ok' => false, 'message' => 'Debes aceptar las politicas de privacidad.']);
}

if (!filter_var($correoAcceso, FILTER_VALIDATE_EMAIL)) {
    $send(['ok' => false, 'message' => 'Escribe un correo electronico valido.']);
}

$isRegistroCivil = strcasecmp($tipoDocumento, 'Registro Civil') === 0;
if (!$isRegistroCivil) {
    if (empty($_FILES['foto_documento_frente']['name'] ?? '') || empty($_FILES['foto_documento_reverso']['name'] ?? '')) {
        $send(['ok' => false, 'message' => 'Sube el documento del estudiante por frente y reverso.']);
    }
} elseif (empty($_FILES['foto_registro_civil']['name'] ?? '')) {
    $send(['ok' => false, 'message' => 'Si el estudiante tiene Registro Civil, sube la imagen del registro.']);
}

if (empty($_FILES['foto_nino']['name'] ?? '')) {
    $send(['ok' => false, 'message' => 'Sube una foto del rostro del estudiante.']);
}

[$fotoNino, $errNino] = $saveUpload('foto_nino', 'nino', $documento);
[$fotoFrente, $errFrente] = $saveUpload('foto_documento_frente', 'documento_frente', $documento);
[$fotoReverso, $errReverso] = $saveUpload('foto_documento_reverso', 'documento_reverso', $documento);
[$fotoRegistroCivil, $errRegistro] = $saveUpload('foto_registro_civil', 'registro_civil', $documento);

$uploadError = $errNino ?: $errFrente ?: $errReverso ?: $errRegistro;
if ($uploadError) {
    $send(['ok' => false, 'message' => $uploadError]);
}

$acudienteCompleto = trim($nombreAcudiente . ' ' . $apellidoAcudiente);

try {
    $conn->begin_transaction();

    $stmtIns = $conn->prepare("SELECT * FROM inscripciones WHERE codigo = ? LIMIT 1");
    if (!$stmtIns) {
        throw new Exception('No se pudo consultar la inscripcion.');
    }
    $stmtIns->bind_param("s", $codigo);
    $stmtIns->execute();
    $ins = $stmtIns->get_result()->fetch_assoc();

    if (!$ins) {
        throw new Exception('Codigo no encontrado.');
    }
    if ((string)($ins['estado'] ?? '') === 'completada') {
        throw new Exception('Este codigo ya fue usado.');
    }
    if ((string)($ins['estado'] ?? '') === 'cancelada') {
        throw new Exception('Esta inscripcion no esta disponible.');
    }

    $checkDep = $conn->prepare("SELECT estado FROM deportista WHERE documento = ? LIMIT 1");
    if (!$checkDep) {
        throw new Exception('No se pudo validar el documento del estudiante.');
    }
    $checkDep->bind_param("s", $documento);
    $checkDep->execute();
    $depRow = $checkDep->get_result()->fetch_assoc();

    if ($depRow && (int)($depRow['estado'] ?? 0) === 1) {
        throw new Exception('El documento del estudiante ya esta registrado.');
    }

    if ($depRow) {
        $upDep = $conn->prepare("UPDATE deportista SET tipo_documento = ?, nombres = ?, apellidos = ?, fecha_nacimiento = ?, eps = ?, genero = ?, ciudad_nacimiento = ?, tipo_sangre = ?, acudiente = ?, contacto = ?, correo = ?, nivel = ?, acepta_politicas = ?, nombre_acudiente = ?, apellido_acudiente = ?, tipo_documento_acudiente = ?, numero_documento_acudiente = ?, correo_acudiente = ?, telefono_acudiente = ?, direccion_residencia = ?, barrio = ?, parentesco_acudiente = ?, ciudad_residencia = ?, foto_nino = ?, foto_documento = ?, foto_documento_reverso = ?, foto_registro_civil = ?, estado = 1 WHERE documento = ?");
        if (!$upDep) {
            throw new Exception('No se pudo actualizar el deportista.');
        }
        $upDep->bind_param(
            "ssssssssssssisssssssssssssss",
            $tipoDocumento,
            $nombres,
            $apellidos,
            $fechaNacimiento,
            $eps,
            $genero,
            $ciudadNacimiento,
            $tipoSangre,
            $acudienteCompleto,
            $telefonoAcudiente,
            $correoAcceso,
            $nivel,
            $aceptaPoliticas,
            $nombreAcudiente,
            $apellidoAcudiente,
            $tipoDocumentoAcudiente,
            $numeroDocumentoAcudiente,
            $correoAcceso,
            $telefonoAcudiente,
            $direccionResidencia,
            $barrio,
            $parentescoAcudiente,
            $ciudadResidencia,
            $fotoNino,
            $fotoFrente,
            $fotoReverso,
            $fotoRegistroCivil,
            $documento
        );
        if (!$upDep->execute()) {
            throw new Exception('No se pudo actualizar el deportista.');
        }
    } else {
        $inDep = $conn->prepare("INSERT INTO deportista (documento, tipo_documento, nombres, apellidos, fecha_nacimiento, eps, genero, ciudad_nacimiento, tipo_sangre, acudiente, contacto, correo, nivel, acepta_politicas, nombre_acudiente, apellido_acudiente, tipo_documento_acudiente, numero_documento_acudiente, correo_acudiente, telefono_acudiente, direccion_residencia, barrio, parentesco_acudiente, ciudad_residencia, foto_nino, foto_documento, foto_documento_reverso, foto_registro_civil) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if (!$inDep) {
            throw new Exception('No se pudo crear el deportista.');
        }
        $inDep->bind_param(
            "sssssssssssssissssssssssssss",
            $documento,
            $tipoDocumento,
            $nombres,
            $apellidos,
            $fechaNacimiento,
            $eps,
            $genero,
            $ciudadNacimiento,
            $tipoSangre,
            $acudienteCompleto,
            $telefonoAcudiente,
            $correoAcceso,
            $nivel,
            $aceptaPoliticas,
            $nombreAcudiente,
            $apellidoAcudiente,
            $tipoDocumentoAcudiente,
            $numeroDocumentoAcudiente,
            $correoAcceso,
            $telefonoAcudiente,
            $direccionResidencia,
            $barrio,
            $parentescoAcudiente,
            $ciudadResidencia,
            $fotoNino,
            $fotoFrente,
            $fotoReverso,
            $fotoRegistroCivil
        );
        if (!$inDep->execute()) {
            throw new Exception('No se pudo crear el deportista.');
        }
    }

    $idUser = null;
    $qU = $conn->prepare("SELECT id_usuario FROM usuario WHERE username = ? LIMIT 1");
    if ($qU) {
        $qU->bind_param("s", $correoAcceso);
        $qU->execute();
        $rowU = $qU->get_result()->fetch_assoc();
        $idUser = isset($rowU['id_usuario']) ? (int)$rowU['id_usuario'] : null;
    }

    if ($idUser) {
        $upU = $conn->prepare("UPDATE usuario SET password = ?, rol = 'alumno', documento_docente = NULL, documento_deportista = ?, estado = 1 WHERE id_usuario = ?");
        if (!$upU) {
            throw new Exception('No se pudo actualizar la cuenta del alumno.');
        }
        $upU->bind_param("ssi", $documento, $documento, $idUser);
        if (!$upU->execute()) {
            throw new Exception('No se pudo actualizar la cuenta del alumno.');
        }
    } else {
        $inU = $conn->prepare("INSERT INTO usuario (username, password, rol, documento_docente, documento_deportista, estado) VALUES (?, ?, 'alumno', NULL, ?, 1)");
        if (!$inU) {
            throw new Exception('No se pudo crear la cuenta del alumno.');
        }
        $inU->bind_param("sss", $correoAcceso, $documento, $documento);
        if (!$inU->execute()) {
            throw new Exception('No se pudo crear la cuenta del alumno.');
        }
        $idUser = (int)$conn->insert_id;
    }

    $idPago = !empty($ins['id_pago']) ? (int)$ins['id_pago'] : null;
    $valorPago = (float)($ins['valor'] ?? 0);
    if (!$idPago && $valorPago > 0) {
        $concepto = 'Inscripción';
        $fechaPago = (string)($ins['fecha_pago'] ?? date('Y-m-d'));
        $metodoPago = (string)($ins['metodo'] ?? 'Efectivo');
        $observacionPago = trim((string)($ins['observacion'] ?? ''));
        $idUsuarioPago = isset($ins['id_usuario']) ? (int)$ins['id_usuario'] : null;
        $stmtPago = $conn->prepare("INSERT INTO pagos (documento_deportista, fecha_pago, concepto, valor, metodo, observacion, id_usuario) VALUES (?, ?, ?, ?, ?, ?, ?)");
        if (!$stmtPago) {
            throw new Exception('No se pudo guardar el pago de inscripcion.');
        }
        $stmtPago->bind_param("ssssssi", $documento, $fechaPago, $concepto, $valorPago, $metodoPago, $observacionPago, $idUsuarioPago);
        if (!$stmtPago->execute()) {
            throw new Exception('No se pudo guardar el pago de inscripcion.');
        }
        $idPago = (int)$conn->insert_id;
    }

    $upIns = $conn->prepare("UPDATE inscripciones SET estado = 'completada', documento_deportista = ?, id_pago = ?, nombre_padre = ?, telefono = ?, completed_at = NOW() WHERE codigo = ?");
    if (!$upIns) {
        throw new Exception('No se pudo cerrar la inscripcion.');
    }
    $upIns->bind_param("sisss", $documento, $idPago, $acudienteCompleto, $telefonoAcudiente, $codigo);
    if (!$upIns->execute()) {
        throw new Exception('No se pudo cerrar la inscripcion.');
    }

    $conn->commit();
    $send([
        'ok' => true,
        'message' => 'Inscripcion completada correctamente.',
        'item' => [
            'codigo' => $codigo,
            'documento' => $documento,
            'correo' => $correoAcceso,
            'id_pago' => $idPago
        ]
    ]);
} catch (Throwable $e) {
    try {
        $conn->rollback();
    } catch (Throwable $rollbackError) {
    }
    $send(['ok' => false, 'message' => $e->getMessage()]);
}
