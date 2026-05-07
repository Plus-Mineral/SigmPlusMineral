<?php
require_once(__DIR__ . '/../cfg/config.php');
header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    echo json_encode(['status' => 'error', 'message' => 'Dados inválidos']);
    exit;
}

$os_id = intval($data['os_id']);
$index = intval($data['tarefa_index']);
$desc  = $data['descricao'];
$tipo  = $data['tipo']; // 'inicio' ou 'fim'
$agora = date('Y-m-d H:i:s');

// Lógica de "UPSERT" (Insere se não existir, atualiza se existir)
if ($tipo === 'inicio') {
    $sql = "INSERT INTO manutencao_os_checklist_tempos (os_id, tarefa_index, descricao_tarefa, data_inicio) 
            VALUES (?, ?, ?, ?) 
            ON DUPLICATE KEY UPDATE data_inicio = VALUES(data_inicio)";
} else {
    $sql = "INSERT INTO manutencao_os_checklist_tempos (os_id, tarefa_index, descricao_tarefa, data_fim) 
            VALUES (?, ?, ?, ?) 
            ON DUPLICATE KEY UPDATE data_fim = VALUES(data_fim)";
}

$stmt = $conn->prepare($sql);
$stmt->bind_param("iiss", $os_id, $index, $desc, $agora);

if ($stmt->execute()) {
    echo json_encode(['status' => 'success']);
} else {
    echo json_encode(['status' => 'error', 'message' => $conn->error]);
}