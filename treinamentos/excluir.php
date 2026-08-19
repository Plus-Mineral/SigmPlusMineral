<?php
/**
 * SIGM — Módulo Matriz de Treinamentos
 * Excluir registro de treinamento (endpoint AJAX via POST)
 * Retorna JSON: { "ok": true } ou { "ok": false, "erro": "..." }
 * Segurança: CSRF + prepared statements + ACL
 */
require_once('../auth.php');
checkPageAccess($acesso_treinamentos);
require_once(__DIR__ . '/../cfg/config.php');

header('Content-Type: application/json; charset=utf-8');

// Aceita apenas POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'erro' => 'Método não permitido.']);
    exit;
}

// Valida CSRF
if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'erro' => 'Token CSRF inválido. Atualize a página.']);
    exit;
}

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'erro' => 'ID inválido.']);
    exit;
}

// Verifica existência antes de excluir
$stmt_chk = $conn->prepare("SELECT id FROM seguranca_treinamentos WHERE id = ?");
$stmt_chk->bind_param('i', $id);
$stmt_chk->execute();
$stmt_chk->store_result();

if ($stmt_chk->num_rows === 0) {
    $stmt_chk->close();
    http_response_code(404);
    echo json_encode(['ok' => false, 'erro' => 'Registro não encontrado.']);
    exit;
}
$stmt_chk->close();

// Exclui
$stmt_del = $conn->prepare("DELETE FROM seguranca_treinamentos WHERE id = ?");
$stmt_del->bind_param('i', $id);

if ($stmt_del->execute()) {
    $stmt_del->close();
    echo json_encode(['ok' => true]);
} else {
    $erro = $conn->error;
    $stmt_del->close();
    http_response_code(500);
    echo json_encode(['ok' => false, 'erro' => 'Erro ao excluir: ' . $erro]);
}
