<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

header('Content-Type: application/json; charset=utf-8');

$cargo = trim($_GET['cargo'] ?? '');

if ($cargo === '') {
    echo json_encode(['sucesso' => false, 'erro' => 'Cargo não informado'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (ctype_digit($cargo)) {
    $sql = 'SELECT * FROM rh_cargos_competencias WHERE id = ?';
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $cargo);
} else {
    $sql = 'SELECT * FROM rh_cargos_competencias WHERE nome_cargo = ?';
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('s', $cargo);
}

$stmt->execute();
$result = $stmt->get_result();
$dados = $result->fetch_assoc();

if ($dados) {
    $requisitos_estruturados = json_decode($dados['requisitos_json'], true);

    echo json_encode([
        'sucesso' => true,
        'dados' => [
            'id' => $dados['id'],
            'nome_cargo' => $dados['nome_cargo'],
            'requisitos' => $requisitos_estruturados
        ]
    ], JSON_UNESCAPED_UNICODE);
} else {
    echo json_encode(['sucesso' => false, 'erro' => 'Cargo não encontrado na matriz'], JSON_UNESCAPED_UNICODE);
}
?>
