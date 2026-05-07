<?php
require_once('../auth.php');
checkPageAccess($acesso_dp);
require_once(__DIR__ . '/../cfg/config.php');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $vaga = $_POST['vaga'];
    $relatorio = $_POST['relatorio_html']; // Recebido via fetch após IA processar
    $match_score = $_POST['match_score'];
    $nome_candidato = $_POST['nome_candidato'];

    // Upload do Arquivo
    $diretorio = "uploads/curriculos/";
    $arquivo_nome = time() . "_" . $_FILES['curriculo']['name'];
    move_uploaded_file($_FILES['curriculo']['tmp_name'], $diretorio . $arquivo_nome);

    $stmt = $conn->prepare("INSERT INTO rh_analises_curriculos (candidato_nome, vaga_pretendida, match_score, relatorio_html, arquivo_path) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("ssiss", $nome_candidato, $vaga, $match_score, $relatorio, $arquivo_nome);
    
    if ($stmt->execute()) {
        echo json_encode(['status' => 'sucesso', 'id' => $conn->insert_id]);
    } else {
        echo json_encode(['status' => 'erro', 'message' => $conn->error]);
    }
    exit;
}
