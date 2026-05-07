<?php

require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $os_id = intval($_POST['os_id']);
    $novo_status = $_POST['novo_status'];

    $status_permitidos = ['Aberta', 'Em Execução', 'Aguardando Peça', 'Finalizada', 'Cancelada'];
    
    if (!in_array($novo_status, $status_permitidos)) {
        die("Erro: Status '$novo_status' não reconhecido.");
    }

    $conn->begin_transaction();
    try {
        // 1. Atualiza a OS usando Prepared Statement
        $stmt = $conn->prepare("UPDATE manutencao_ordens_servico SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $novo_status, $os_id);
        
        if (!$stmt->execute()) {
            throw new Exception($stmt->error);
        }

        // 2. Sincroniza a Solicitação (SS)
        if ($novo_status == 'Finalizada') {
            // Busca o ID da solicitação vinculada
            $res = $conn->query("SELECT solicitacao_id FROM manutencao_ordens_servico WHERE id = $os_id");
            $row = $res->fetch_assoc();
            
            if ($row && $row['solicitacao_id']) {
                $ss_id = $row['solicitacao_id'];
                $stmt_ss = $conn->prepare("UPDATE manutencao_solicitacoes SET status = 'Finalizada' WHERE id = ?");
                $stmt_ss->bind_param("i", $ss_id);
                $stmt_ss->execute();
            }
        }

        $conn->commit();
        header("Location: gerenciar_os.php?sucesso=1"); 
        exit();

    } catch (Exception $e) {
        $conn->rollback();
        // Isso vai te mostrar exatamente se o erro é no banco (tamanho da coluna)
        die("Erro crítico ao salvar no banco: " . $e->getMessage());
    }
}
