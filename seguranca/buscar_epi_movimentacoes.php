<?php
require_once(__DIR__ . '/../cfg/config.php');

$mat = $_GET['matricula'] ?? '';
header('Content-Type: application/json; charset=utf-8');
if(!$mat) { echo json_encode([]); exit; }

// Ensure column for validade exists
$check = $conn->query("SHOW COLUMNS FROM `almoxarifado_movimentacao` LIKE 'data_validade_epi'");
if(!$check || $check->num_rows === 0) {
    $conn->query("ALTER TABLE almoxarifado_movimentacao ADD COLUMN data_validade_epi DATE DEFAULT NULL");
}

$sql = "SELECT m.id, p.nome, m.codigo_ca, m.data_previsao_devolucao, m.data_validade_epi
        FROM almoxarifado_movimentacao m
        JOIN almoxarifado_produtos p ON m.produto_id = p.id
        WHERE m.usuario_matricula = ?
        AND m.tipo = 'Saida'
        AND p.local_setor = 'Segurança do Trabalho'
        AND m.data_devolucao IS NULL
        ORDER BY m.data_movimento DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param('s', $mat);
$stmt->execute();
$res = $stmt->get_result();
$out = [];
while($row = $res->fetch_assoc()) {
    $out[] = $row;
}

echo json_encode($out);

