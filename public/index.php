<?php
session_name('CLUBDEPORTIVOSESSID');
session_start();

if (!isset($_SESSION['username'])) {
    header("Location: ../Login/login.html");
    exit;
}

$username = (string)($_SESSION['username'] ?? '');
$rol = (string)($_SESSION['rol'] ?? '');
$displayName = $username !== '' ? $username : ($rol === 'admin' ? 'Administrador' : ($rol === 'docente' ? 'Docente' : 'Alumno'));
$roleLabel = $rol === 'admin' ? 'Admin' : ($rol === 'docente' ? 'Docente' : 'Alumno');
$defaultModule = "../modulos/deportistas/listar.php";
if ($rol === 'docente') $defaultModule = "../modulos/horarios/ver.php";
if ($rol === 'alumno') $defaultModule = "../modulos/alumno/panel.php?tab=inicio";
$initials = '';
if ($displayName !== '') {
    $parts = preg_split('/\s+/', trim($displayName));
    $first = $parts[0] ?? '';
    $second = $parts[1] ?? '';
    $initials = strtoupper(substr($first, 0, 1) . substr($second, 0, 1));
    if ($initials === '') $initials = strtoupper(substr($displayName, 0, 2));
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Club Deportivo</title>

    <!-- Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Iconos -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">

    <!-- CSS -->
    <link rel="stylesheet" href="assets/css/estilos.css?v=20260430">
</head>
<body>

<!-- SIDEBAR -->
<div class="sidebar">

    <div class="logo">
        <div class="brand">
            <div class="brand-badge">CD</div>
            <div>
                <div class="brand-text">CLUB DEPORTIVO</div>
                <div class="brand-sub">Sistema Administrativo</div>
            </div>
        </div>
    </div>
      
    <?php if($_SESSION['rol'] == 'admin'): ?>
    <!-- ESTUDIANTES -->
    <a href="#" onclick="toggleMenu('estudiantes')">
        <i class="fa-solid fa-person-skating"></i> Deportistas
    </a>

    <div id="estudiantes" class="submenu">
        <a href="#" onclick="cargarModulo('../modulos/deportistas/crear.php')"> <i class="	fas fa-folder-plus"></i> Registrar</a>
        <a href="#" onclick="cargarModulo('../modulos/deportistas/listar.php')"><i class="fas fa-address-book"></i> Consultar</a>
        <a href="#" onclick="cargarModulo('../modulos/deportistas/listar.php?view=documentos')"><i class="fa-solid fa-id-card"></i> Documentos</a>
    </div>

    <!-- DOCENTES -->
    <a href="#" onclick="toggleMenu('docentes')">
       <i class="fa-solid fa-user-tie"></i></i> Docentes
    </a>

    <div id="docentes" class="submenu">
        <a href="#"  onclick="cargarModulo('../modulos/docentes/crear.php')"><i class="fa-solid fa-address-card"></i>Agregar</a>
        <a href="#" onclick="cargarModulo('../modulos/docentes/listar.php')"><i class="fas fa-address-book"></i>consultar</a>
        <a href="#" onclick="cargarModulo('../modulos/horarios/gestionar.php')"><i class="fa-regular fa-calendar-days"></i>Horarios</a>
    </div>

    <!-- Pagos -->
    <a href="#" onclick="toggleMenu('pagos')">
        <i class="fa-solid fa-money-check-dollar"></i>Pagos
    </a>

    <div id="pagos" class="submenu">
        <a href="#" onclick="cargarModulo('../modulos/pagos/registrar.php')"><i class="fa-solid fa-wallet"></i>Registrar Pago</a>
        <a href="#" onclick="cargarModulo('../modulos/pagos/inscripciones.php')"><i class="fa-solid fa-file-invoice-dollar"></i>Inscripciones</a>
        <a href="#" onclick="cargarModulo('../modulos/pagos/listar.php')"><i class="fas fa-list"></i>Consultar Pagos</a>
        <a href="#" onclick="cargarModulo('../modulos/pagos/competencias.php')"><i class="fa-solid fa-trophy"></i>Competencias</a>
    </div>

    <!-- Reportes -->
    <a href="#" onclick="toggleMenu('reportes')">
        <i class="	fas fa-chart-bar"></i> Reportes
    </a>

    <div id="reportes" class="submenu">
        <a href="#" onclick="cargarModulo('../modulos/asistencias/reporte.php')"><i class="fa-solid fa-clipboard-list"></i>Reportes de Asistencia</a>
         <a href="#" onclick="cargarModulo('../modulos/pagos/reporte.php')"><i class="fa-solid fa-chart-line"></i>Reportes de Cartera</a>
    </div>

    <a href="#" onclick="toggleMenu('landing')">
        <i class="fa-solid fa-globe"></i> Landing
    </a>
    <div id="landing" class="submenu">
        <a href="#" onclick="cargarModulo('../modulos/landing/competencias.php')"><i class="fa-solid fa-trophy"></i> Competencias</a>
    </div>
    <?php endif; ?>

    <?php if($_SESSION['rol'] == 'docente'): ?>
    <!-- PANEL DOCENTE -->
    <a href="#" onclick="cargarModulo('../modulos/horarios/ver.php')">
        <i class="fa-regular fa-calendar-days"></i> Mis Horarios
    </a>
    <a href="#" onclick="cargarModulo('../modulos/asistencias/registrar.php')">
        <i class="fa-solid fa-calendar-check"></i> Tomar Asistencia
    </a>
    <a href="#" onclick="cargarModulo('../modulos/deportistas/listar.php')">
        <i class="fa-solid fa-person-skating"></i> Ver Deportistas
    </a>
    <?php endif; ?>

    <?php if($_SESSION['rol'] == 'alumno'): ?>
    <a href="#" onclick="toggleMenu('alumnoMenu')">
        <i class="fa-solid fa-user"></i> Alumno
    </a>
    <div id="alumnoMenu" class="submenu">
        <a href="#" onclick="cargarModulo('../modulos/alumno/panel.php?tab=inicio')"><i class="fa-solid fa-gauge"></i> Resumen</a>
        <a href="#" onclick="cargarModulo('../modulos/alumno/panel.php?tab=documentos')"><i class="fa-solid fa-id-card"></i> Documentos</a>
    </div>
    <?php endif; ?>

    <div class="sidebar-footer">
        <div class="profile">
            <div class="avatar"><?= htmlspecialchars($initials) ?></div>
            <div>
                <div class="name"><?= htmlspecialchars($displayName) ?></div>
            </div>
        </div>

        <div class="logout">
            <a href="#" onclick="cerrarSesion()">
                <i class="fas fa-sign-out-alt"></i> Cerrar sesión
            </a>
        </div>
    </div>
 

</div>

<!-- CONTENIDO -->
<div class="main">

    
    <div class="topbar d-flex justify-content-between align-items-center">

    <div class="d-flex align-items-center gap-3">
        <i class="fas fa-bars toggle-btn" onclick="toggleSidebar()"></i>
        <div>
            <div class="topbar-title">CLUB DEPORTIVO / Panel</div>
            <div class="text-muted topbar-subtitle"><?= htmlspecialchars($roleLabel) ?></div>
        </div>
    </div>

    <div class="d-flex align-items-center gap-3">
        <div class="text-muted topbar-user"><?= htmlspecialchars($displayName) ?></div>
        <div class="topbar-avatar">
            <?= htmlspecialchars($initials) ?>
        </div>
    </div>

</div>

    <!-- CONTENIDO DINÁMICO -->
    <div class="main-pad">
        <div class="frame-shell">
            <iframe id="frame" class="frame-iframe"></iframe>
        </div>
    </div>

</div>

<!-- JS -->
<script src="assets/js/app.js"></script>

<script>
// Cargar módulo en iframe
function cargarModulo(url) {
    document.getElementById("frame").src = url;
}

// Confirmar cerrar sesión
function cerrarSesion() {
    if (confirm("¿Deseas cerrar sesión?")) {
        window.location.href = "../Login/logout.php";
    }
}

// Cargar algo por defecto
window.onload = function() {
    cargarModulo('<?= htmlspecialchars($defaultModule) ?>');
}
</script>

</body>
</html>
