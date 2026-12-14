<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: almoxarifado_historico.php");
    exit;
}

if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
    http_response_code(400);
    exit('Token inválido');
}

// --- FUNÇÃO PARA MANTER OS FILTROS NA URL ---
$queryFilters = [];
foreach ($_POST as $key => $value) {
    if (str_starts_with($key, 'filtro_') && $value !== '') {
        $realKey = str_replace('filtro_', '', $key);
        $queryFilters[$realKey] = $value;
    }
}
$filtrosUrl = !empty($queryFilters) ? '&' . http_build_query($queryFilters) : '';

$id_mov = (int)($_POST['id_movimentacao'] ?? 0);

if ($id_mov <= 0) {
    header("Location: almoxarifado_historico.php?erro=id_invalido" . $filtrosUrl);
    exit;
}

// Apenas exclui o registro da movimentação.
// O saldo em estoque NÃO é alterado — a correção deve ser feita via Devolução ou Entrada.
$stmt_info = $conn->prepare("
    SELECT m.quantidade, m.usuario_matricula, m.data_movimento,
           p.nome AS produto_nome, p.local_setor,
           u.nome_completo AS destinatario_nome
    FROM almoxarifado_movimentacao m
    JOIN almoxarifado_produtos p ON p.id = m.produto_id
    LEFT JOIN usuarios u ON u.matricula COLLATE utf8mb4_unicode_ci = m.usuario_matricula COLLATE utf8mb4_unicode_ci
    WHERE m.id = ?
    LIMIT 1
");
$stmt_info->bind_param("i", $id_mov);
$stmt_info->execute();
$info_exclusao = $stmt_info->get_result()->fetch_assoc() ?: [];
$stmt_info->close();

$stmt = $conn->prepare("DELETE FROM almoxarifado_movimentacao WHERE id = ?");
$stmt->bind_param("i", $id_mov);

if ($stmt->execute() && $stmt->affected_rows > 0) {
    $produto_log = $info_exclusao['produto_nome'] ?? ('produto #' . $id_mov);
    $setor_log = $info_exclusao['local_setor'] ?? 'Almoxarifado';
    $quantidade_log = (int)($info_exclusao['quantidade'] ?? 0);
    $destinatario_log = $info_exclusao['destinatario_nome'] ?? ($info_exclusao['usuario_matricula'] ?? 'não identificado');
    $data_log = isset($info_exclusao['data_movimento'])
        ? date('d/m/Y', strtotime($info_exclusao['data_movimento']))
        : date('d/m/Y');
    registrarLog(
        $conn,
        'Excluiu movimentação de ' . $produto_log
            . ' | quantidade: ' . $quantidade_log
            . ' | setor: ' . $setor_log
            . ' | pessoa: ' . $destinatario_log
            . ' | data: ' . $data_log,
        'almoxarifado_movimentacao',
        'Movimentação #' . $id_mov . ' excluída do histórico'
    );
    header("Location: almoxarifado_historico.php?sucesso=excluido");
} else {
        header("Location: almoxarifado_historico.php?erro=falha_exclusao" . $filtrosUrl);
}
exit;
