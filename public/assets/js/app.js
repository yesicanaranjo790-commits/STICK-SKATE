function toggleMenu(id) {
    let menu = document.getElementById(id);
    menu.style.display = (menu.style.display === "block") ? "none" : "block";
}

// Cargar módulos
function cargarModulo(url) {
    document.getElementById("frame").src = url;
}

// Sidebar colapsable
function toggleSidebar() {
    document.querySelector(".sidebar").classList.toggle("hidden");
    document.querySelector(".main").classList.toggle("full");
}

// Cerrar sesión
function cerrarSesion() {
    if (confirm("¿Deseas cerrar sesión?")) {
        window.location.href = "../logout.php";
    }
}

// Cargar por defecto
window.onload = function() {
    cargarModulo('../modulos/estudiantes/listar.php');
}