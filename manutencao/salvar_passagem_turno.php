<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Método não permitido']);
    exit;
}

// CSRF validation
if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Token CSRF inválido']);
    exit;
}

$os_id = intval($_POST['os_id'] ?? 0);
$tecnico_saida = sanitizeInput($_POST['tecnico_saida'] ?? '');
$observacoes = sanitizeInput($_POST['observacoes'] ?? '');

if (!$os_id || empty($tecnico_saida) || empty($observacoes)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Campos obrigatórios não preenchidos.']);
    exit;
}

try {
    // Validar se a OS existe
    $stmt_check = $conn->prepare("SELECT id FROM manutencao_ordens_servico WHERE id = ? LIMIT 1");
    $stmt_check->bind_param("i", $os_id);
    $stmt_check->execute();
    if (!$stmt_check->get_result()->num_rows) {
        throw new Exception("Ordem de Serviço não encontrada.");
    }

    $stmt = $conn->prepare("INSERT INTO manutencao_os_passagem_turno (os_id, tecnico_saida, observacoes, data_hora_criacao) VALUES (?, ?, ?, NOW())");
    $stmt->bind_param("iss", $os_id, $tecnico_saida, $observacoes);
    $stmt->execute();
    registrarLog($conn, 'PASSAGEM_TURNO', 'manutencao_os_passagem_turno', "Passagem de turno registrada para OS #{$os_id} por {$tecnico_saida}");

    echo json_encode(['status' => 'success', 'message' => 'Passagem de turno registrada com sucesso']);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
