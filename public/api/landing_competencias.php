<?php
require_once __DIR__ . '/../../config/conexion.php';
header('Content-Type: application/json; charset=utf-8');

$res = $conn->query("SELECT id_landing_comp, titulo, mes, fecha, lugar, imagen FROM landing_competencias WHERE estado = 1 ORDER BY orden ASC, fecha ASC, id_landing_comp DESC");
if (!$res) {
    echo json_encode([
        'ok' => false,
        'items' => [],
    ]);
    exit;
}

$items = [];
while ($row = $res->fetch_assoc()) {
    $items[] = [
        'id' => (int)($row['id_landing_comp'] ?? 0),
        'titulo' => (string)($row['titulo'] ?? ''),
        'mes' => (string)($row['mes'] ?? ''),
        'fecha' => (string)($row['fecha'] ?? ''),
        'lugar' => (string)($row['lugar'] ?? ''),
        'imagen' => (string)($row['imagen'] ?? ''),
    ];
}

echo json_encode([
    'ok' => true,
    'items' => $items,
]);
