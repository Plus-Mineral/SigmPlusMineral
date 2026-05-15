<?php
require_once(__DIR__ . '/../cfg/config.php');
header('Content-Type: application/json');

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    http_response_code(400);
    echo json_encode(['error' => 'ID inválido']);
    exit;
}

$stmt = $conn->prepare("SELECT * FROM manutencao_ordens_servico WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
$os = $res->fetch_assoc();

if (!$os) {
    http_response_code(404);
    echo json_encode(['error' => 'OS não encontrada']);
    exit;
}

echo json_encode($os);
