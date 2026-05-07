<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

// Define o cabeçalho como JSON para evitar problemas de interpretação no JS
header('Content-Type: application/json');

$cargo = $_GET['cargo'] ?? '';

if (empty($cargo)) {
    echo json_encode(['sucesso' => false, 'erro' => 'Cargo não informado']);
    exit;
}

$sql = "SELECT * FROM rh_cargos_competencias WHERE nome_cargo = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $cargo);
$stmt->execute();
$result = $stmt->get_result();
$dados = $result->fetch_assoc();

if ($dados) {
    // Decodifica o JSON do banco para um array PHP
    $requisitos_estruturados = json_decode($dados['requisitos_json'], true);

    // Monta a resposta unificando os dados básicos com os requisitos detalhados
    $resposta = [
        'sucesso' => true,
        'dados' => [
            'id'           => $dados['id'],
            'nome_cargo'   => $dados['nome_cargo'],
            'requisitos'   => $requisitos_estruturados // Aqui vai o objeto completo (escolaridade, CNH, NRs, cursos)
        ]
    ];

    echo json_encode($resposta, JSON_UNESCAPED_UNICODE);
} else {
    echo json_encode(['sucesso' => false, 'erro' => 'Cargo não encontrado na matriz']);
}
?>
