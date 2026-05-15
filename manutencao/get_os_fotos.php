<?php
require_once(__DIR__ . '/../cfg/config.php');
header('Content-Type: application/json');

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    http_response_code(400);
    echo json_encode(['error' => 'ID inválido']);
    exit;
}

$stmt = $conn->prepare("SELECT caminho_foto FROM manutencao_os_fotos WHERE os_id = ? ORDER BY id ASC");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();

$fotos = [];
while ($f = $res->fetch_assoc()) {
    $fotos[] = ['caminho' => $f['caminho_foto']];
}

echo json_encode($fotos);
