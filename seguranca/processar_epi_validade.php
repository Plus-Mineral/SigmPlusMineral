<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
header('Content-Type: application/json; charset=utf-8');

$movimentacao_id = isset($_POST['movimentacao_id']) ? (int) $_POST['movimentacao_id'] : 0;
data_default_timezone_set('America/Sao_Paulo');
$data_validade_epi = trim($_POST['data_validade_epi'] ?? '');
if ($movimentacao_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Movimentação inválida.']);
    exit;
}

$check = $conn->query("SHOW COLUMNS FROM `almoxarifado_movimentacao` LIKE 'data_validade_epi'");
if (!$check || $check->num_rows === 0) {
    $conn->query("ALTER TABLE almoxarifado_movimentacao ADD COLUMN data_validade_epi DATE DEFAULT NULL");
}

if ($data_validade_epi === '') {
    $value = null;
} elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data_validade_epi)) {
    echo json_encode(['success' => false, 'message' => 'Formato de data inválido. Use YYYY-MM-DD.']);
    exit;
} else {
    $value = $data_validade_epi;
}

$stmt = $conn->prepare("UPDATE almoxarifado_movimentacao SET data_validade_epi = ? WHERE id = ? LIMIT 1");
$stmt->bind_param('si', $value, $movimentacao_id);
if (!$stmt->execute()) {
    echo json_encode(['success' => false, 'message' => 'Erro ao atualizar validade: ' . $conn->error]);
    exit;
}

$stmt = $conn->prepare("SELECT data_validade_epi FROM almoxarifado_movimentacao WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $movimentacao_id);
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();

echo json_encode(['success' => true, 'data_validade_epi' => $row['data_validade_epi']]);
