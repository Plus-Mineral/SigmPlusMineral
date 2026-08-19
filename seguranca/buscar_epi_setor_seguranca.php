<?php
require_once(__DIR__ . '/../cfg/config.php');
header('Content-Type: application/json; charset=utf-8');

$check = $conn->query("SHOW COLUMNS FROM `almoxarifado_movimentacao` LIKE 'data_validade_epi'");
if (!$check || $check->num_rows === 0) {
    $conn->query("ALTER TABLE almoxarifado_movimentacao ADD COLUMN data_validade_epi DATE DEFAULT NULL");
}

$sql = "SELECT m.id, m.usuario_matricula, p.nome AS produto_nome, m.tamanho, m.codigo_ca,
               m.data_validade_epi, m.data_previsao_devolucao, m.data_movimento,
               COALESCE(m.data_validade_epi, m.data_previsao_devolucao) AS validade_atual,
               COALESCE(u.nome_completo, 'N/I') AS colaborador_nome
        FROM almoxarifado_movimentacao m
        JOIN almoxarifado_produtos p ON m.produto_id = p.id
        LEFT JOIN usuarios u ON u.matricula COLLATE utf8mb4_general_ci = m.usuario_matricula
        WHERE p.local_setor = 'Segurança do Trabalho'
          AND m.tipo = 'Saida'
          AND m.data_devolucao IS NULL
        ORDER BY u.nome_completo ASC, p.nome ASC, m.tamanho ASC, m.codigo_ca ASC";

$result = $conn->query($sql);
$out = [];
while ($row = $result->fetch_assoc()) {
    $out[] = $row;
}

echo json_encode($out);
