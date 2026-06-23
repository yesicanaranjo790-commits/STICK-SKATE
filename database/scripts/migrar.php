<?php
require_once __DIR__ . '/../../config/conexion.php';

// Tabla Horarios
$sql1 = "CREATE TABLE IF NOT EXISTS horarios (
    id_horario INT AUTO_INCREMENT PRIMARY KEY,
    fecha DATE DEFAULT NULL,
    dia VARCHAR(20) NOT NULL,
    hora_inicio TIME NOT NULL,
    hora_fin TIME NOT NULL,
    grupo VARCHAR(50) NOT NULL,
    documento_docente VARCHAR(20),
    FOREIGN KEY (documento_docente) REFERENCES docente(documento) ON DELETE SET NULL
)";

// Tabla Asistencia
$sql2 = "CREATE TABLE IF NOT EXISTS asistencia (
    id_asistencia INT AUTO_INCREMENT PRIMARY KEY,
    documento_deportista VARCHAR(20) NOT NULL,
    fecha DATE NOT NULL,
    estado ENUM('Asistió', 'Faltó') NOT NULL,
    documento_docente VARCHAR(20),
    FOREIGN KEY (documento_deportista) REFERENCES deportista(documento) ON DELETE CASCADE,
    FOREIGN KEY (documento_docente) REFERENCES docente(documento) ON DELETE SET NULL
)";

$sql3 = "CREATE TABLE IF NOT EXISTS pagos (
    id_pago INT AUTO_INCREMENT PRIMARY KEY,
    documento_deportista VARCHAR(20) NOT NULL,
    fecha_pago DATE NOT NULL,
    concepto VARCHAR(100) NOT NULL,
    valor DECIMAL(10,2) NOT NULL,
    metodo ENUM('Efectivo','Transferencia','Otro') NOT NULL DEFAULT 'Efectivo',
    observacion VARCHAR(255) DEFAULT NULL,
    id_usuario INT DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (documento_deportista) REFERENCES deportista(documento) ON DELETE CASCADE,
    FOREIGN KEY (id_usuario) REFERENCES usuario(id_usuario) ON DELETE SET NULL
)";

$sql4 = "CREATE TABLE IF NOT EXISTS competencias (
    id_competencia INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(150) NOT NULL,
    lugar VARCHAR(150) DEFAULT NULL,
    fecha DATE DEFAULT NULL,
    costo_sugerido DECIMAL(10,2) DEFAULT NULL,
    estado TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
)";

$sql5 = "CREATE TABLE IF NOT EXISTS competencia_pagos (
    id_comp_pago INT AUTO_INCREMENT PRIMARY KEY,
    id_competencia INT NOT NULL,
    documento_deportista VARCHAR(20) NOT NULL,
    fecha_pago DATE NOT NULL,
    valor DECIMAL(10,2) NOT NULL,
    metodo ENUM('Efectivo','Transferencia','Otro') NOT NULL DEFAULT 'Efectivo',
    observacion VARCHAR(255) DEFAULT NULL,
    id_usuario INT DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_competencia (id_competencia),
    INDEX idx_deportista (documento_deportista),
    FOREIGN KEY (id_competencia) REFERENCES competencias(id_competencia) ON DELETE CASCADE,
    FOREIGN KEY (documento_deportista) REFERENCES deportista(documento) ON DELETE CASCADE,
    FOREIGN KEY (id_usuario) REFERENCES usuario(id_usuario) ON DELETE SET NULL
)";

$sql6 = "CREATE TABLE IF NOT EXISTS landing_competencias (
    id_landing_comp INT AUTO_INCREMENT PRIMARY KEY,
    titulo VARCHAR(160) NOT NULL,
    mes VARCHAR(20) DEFAULT NULL,
    fecha DATE DEFAULT NULL,
    lugar VARCHAR(160) DEFAULT NULL,
    imagen VARCHAR(255) DEFAULT NULL,
    link VARCHAR(255) DEFAULT NULL,
    orden INT NOT NULL DEFAULT 0,
    estado TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
)";

$sql7 = "CREATE TABLE IF NOT EXISTS inscripciones (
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
    INDEX idx_inscripcion_estado (estado),
    FOREIGN KEY (documento_deportista) REFERENCES deportista(documento) ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (id_pago) REFERENCES pagos(id_pago) ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (id_usuario) REFERENCES usuario(id_usuario) ON DELETE SET NULL ON UPDATE CASCADE
)";

if ($conn->query($sql1) && $conn->query($sql2) && $conn->query($sql3) && $conn->query($sql4) && $conn->query($sql5) && $conn->query($sql6) && $conn->query($sql7)) {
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

    $colFecha = $conn->query("SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='horarios' AND COLUMN_NAME='fecha'");
    if ($colFecha) {
        $row = $colFecha->fetch_assoc();
        if ((int)($row['c'] ?? 0) === 0) {
            $conn->query("ALTER TABLE horarios ADD COLUMN fecha DATE DEFAULT NULL");
        }
    }

    $ensureColumn('deportista', 'correo', "ALTER TABLE deportista ADD COLUMN correo VARCHAR(120) DEFAULT NULL");
    $ensureColumn('deportista', 'foto_documento', "ALTER TABLE deportista ADD COLUMN foto_documento VARCHAR(255) DEFAULT NULL");
    $ensureColumn('deportista', 'foto_nino', "ALTER TABLE deportista ADD COLUMN foto_nino VARCHAR(255) DEFAULT NULL");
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

    $fk = $conn->query("SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuario' AND COLUMN_NAME = 'documento_deportista' AND REFERENCED_TABLE_NAME IS NOT NULL");
    if ($fk) {
        $rowFk = $fk->fetch_assoc();
        if ((int)($rowFk['c'] ?? 0) === 0) {
            $conn->query("ALTER TABLE usuario ADD CONSTRAINT usuario_ibfk_deportista FOREIGN KEY (documento_deportista) REFERENCES deportista(documento) ON DELETE SET NULL ON UPDATE CASCADE");
        }
    }

    $conn->query("UPDATE asistencia SET estado = 'Faltó' WHERE estado = 'Excusa'");
    $conn->query("ALTER TABLE asistencia MODIFY estado ENUM('Asistió','Faltó') NOT NULL");
    $conn->query("UPDATE deportista SET nivel = 'Intermedio' WHERE nivel = 'Semiprofesional'");
    $conn->query("UPDATE deportista SET nivel = 'Avanzado' WHERE nivel = 'Profesional'");
    $conn->query("UPDATE horarios SET grupo = 'Intermedio' WHERE grupo = 'Semiprofesional'");
    $conn->query("UPDATE horarios SET grupo = 'Avanzado' WHERE grupo = 'Profesional'");
    echo "<h2>✅ ¡Tablas actualizadas con éxito!</h2>";
    echo "<p>Ya puedes usar las funciones de Horarios, Asistencia, Pagos y Competencias. También quedó listo el acceso de alumnos (correo + TI), carga de fotos, el módulo de competencias del landing y el flujo de inscripción con código.</p>";
    echo "<a href='../../public/index.php'>Volver al Sistema</a>";
} else {
    echo "Error: " . $conn->error;
}
?>
