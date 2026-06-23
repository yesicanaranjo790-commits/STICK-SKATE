<?php
include '../../config/conexion.php';

$conn->query("
    DELETE u
    FROM usuario u
    LEFT JOIN docente d ON d.documento = u.documento_docente
    WHERE u.rol = 'docente'
      AND (u.documento_docente IS NULL OR d.documento IS NULL OR d.estado = 0)
");

$buscar = $_GET['buscar'] ?? "";

$sql = "SELECT * FROM docente WHERE estado=1";

if($buscar){
    $sql .= " AND (documento LIKE ? OR nombres LIKE ? OR apellidos LIKE ?)";
    $stmt = $conn->prepare($sql);
    $like = "%$buscar%";
    $stmt->bind_param("sss", $like,$like,$like);
    $stmt->execute();
    $res = $stmt->get_result();
}else{
    $res = $conn->query($sql);
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Docentes</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../../public/assets/css/estilos.css">
</head>
<body class="modulo">
<div class="container py-3">
    <div class="card p-3 mb-3 d-flex flex-row justify-content-between align-items-center">
        <h3 class="mb-0">Docentes</h3>
        <a class="btn btn-danger" href="crear.php"><i class="fas fa-plus me-2"></i>Nuevo</a>
    </div>

    <div class="card p-3 mb-3">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-8">
                <label class="form-label">Buscar</label>
                <input name="buscar" class="form-control" placeholder="Documento o nombre" value="<?= htmlspecialchars((string)$buscar) ?>">
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-danger w-100">Buscar</button>
                <a href="listar.php" class="btn btn-outline-light w-100">Limpiar</a>
            </div>
        </form>
    </div>

    <div class="card p-3">
        <div class="table-responsive">
            <table class="table table-striped table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Documento</th>
                        <th>Nombre</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($row = $res->fetch_assoc()) { ?>
                    <tr>
                        <td><?= htmlspecialchars((string)$row['documento']) ?></td>
                        <td><?= htmlspecialchars(trim((string)$row['nombres'] . " " . (string)$row['apellidos'])) ?></td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-2">
                                <a class="btn btn-outline-light btn-sm" href="editar.php?doc=<?= urlencode((string)$row['documento']) ?>" title="Editar">
                                    <i class="fas fa-pen"></i>
                                </a>
                                <a class="btn btn-danger btn-sm" href="eliminar.php?doc=<?= urlencode((string)$row['documento']) ?>" onclick="return confirmarEliminacion()" title="Eliminar">
                                    <i class="fas fa-trash"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function confirmarEliminacion(){
    return confirm("¿Estás seguro de eliminar este docente?");
}
</script>
</body>
</html>
