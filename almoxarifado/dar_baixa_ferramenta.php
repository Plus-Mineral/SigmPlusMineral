<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

if (isset($_GET['id'])) {
    $id_movimentacao = $_GET['id'];
    $data_hoje = date('Y-m-d');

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
    $stmt_info->bind_param('i', $id_movimentacao);
    $stmt_info->execute();
    $info_baixa = $stmt_info->get_result()->fetch_assoc() ?: [];
    $stmt_info->close();

    // Atualiza a data de devolução no banco
    $stmt = $conn->prepare("UPDATE almoxarifado_movimentacao SET data_devolucao = ? WHERE id = ?");
    $stmt->bind_param("si", $data_hoje, $id_movimentacao);

    if ($stmt->execute()) {
        registrarLog(
            $conn,
            'Registrou baixa de ' . ($info_baixa['produto_nome'] ?? 'produto')
                . ' | quantidade: ' . (int)($info_baixa['quantidade'] ?? 0)
                . ' | setor: ' . ($info_baixa['local_setor'] ?? 'Almoxarifado')
                . ' | pessoa: ' . ($info_baixa['destinatario_nome'] ?? ($info_baixa['usuario_matricula'] ?? 'não identificado'))
                . ' | data: ' . date('d/m/Y', strtotime($data_hoje)),
            'almoxarifado_movimentacao',
            'Movimentação #' . $id_movimentacao . ' dada como devolvida'
        );
        header("Location: " . $_SERVER['HTTP_REFERER'] . "&status=devolvido");
    } else {
        echo "Erro ao registrar devolução.";
    }
}
