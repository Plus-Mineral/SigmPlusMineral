<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: gerenciar_os.php");
    exit;
}

if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
    http_response_code(400);
    exit('Token inválido');
}

$ss_id = (int)($_POST['ss_id'] ?? 0);
$motivo = sanitizeInput($_POST['motivo'] ?? '');

if ($ss_id <= 0 || empty($motivo)) {
    header("Location: gerenciar_os.php?erro=dados_invalidos");
    exit;
}

$stmt = $conn->prepare("UPDATE manutencao_solicitacoes SET status = 'Cancelada', motivo_cancelamento = ? WHERE id = ? AND status = 'Pendente'");
$stmt->bind_param("si", $motivo, $ss_id);

if ($stmt->execute() && $stmt->affected_rows > 0) {
    registrarLog($conn, 'CANCELAR_SS', 'manutencao_solicitacoes', "SS #{$ss_id} cancelada. Motivo: {$motivo}");
    header("Location: gerenciar_os.php?sucesso=ss_cancelada");
} else {
    header("Location: gerenciar_os.php?erro=falha_cancelar");
}
exit;
