<?php
require_once('../auth.php'); // Garante que session_start() exista aqui
require_once(__DIR__ . '/../cfg/config.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validação básica de entrada
    $os_id = isset($_POST['os_id']) ? intval($_POST['os_id']) : 0;
    $acao = $_POST['acao'] ?? '';

    if ($os_id > 0 && $acao === 'salvar_plano') {
        $html = $_POST['html'];
        // Usando i s s (int, string, string)
        $sql = "INSERT INTO manutencao_os_planos_ia (os_id, html_plano) 
                VALUES (?, ?) 
                ON DUPLICATE KEY UPDATE html_plano = ?, data_geracao = NOW()";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("iss", $os_id, $html, $html);
        echo $stmt->execute() ? "Plano Salvo" : "Erro ao salvar: " . $stmt->error;
    } 

    if ($os_id > 0 && $acao === 'atualizar_checklist') {
        $fase_id = $_POST['fase_id'];
        $concluido = intval($_POST['concluido']); 
        $nome_fase = $_POST['nome_fase'];

        // i s s i i (int, string, string, int, int)
        $sql = "INSERT INTO manutencao_os_checklist_progresso (os_id, fase_id, nome_fase, concluido, data_conclusao) 
                VALUES (?, ?, ?, ?, NOW()) 
                ON DUPLICATE KEY UPDATE concluido = ?, data_conclusao = NOW()";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("issii", $os_id, $fase_id, $nome_fase, $concluido, $concluido);
        echo $stmt->execute() ? "Progresso Atualizado" : "Erro no checklist";
    }
    // Adicione no final do seu arquivo salvar_plano.php
    if ($os_id > 0 && $acao === 'deletar_plano') {
        // Remove o plano e o progresso do checklist (Cascade faria isso se configurado no SQL)
        $sql1 = "DELETE FROM manutencao_os_planos_ia WHERE os_id = ?";
        $sql2 = "DELETE FROM manutencao_os_checklist_progresso WHERE os_id = ?";
        
        $stmt1 = $conn->prepare($sql1);
        $stmt1->bind_param("i", $os_id);
        $stmt1->execute();
        
        $stmt2 = $conn->prepare($sql2);
        $stmt2->bind_param("i", $os_id);
        $stmt2->execute();
        
        echo "Limpeza concluída";
    }
}
?>
