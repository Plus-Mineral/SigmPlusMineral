<?php
// Define o cabeçalho para JSON logo no início para evitar erros de leitura no JS
header('Content-Type: application/json');

require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $os_id = intval($_POST['os_id']);
    $novo_status = $_POST['novo_status'];
    $checklist_json = $_POST['checklist_json'] ?? null; // Nova lógica: captura o checklist

    // Lista agora batendo exatamente com o seu novo ENUM do banco
    $status_permitidos = ['Aberta', 'Em Execução', 'Aguardando Peça', 'Finalizada', 'Cancelada'];
    
    if (!in_array($novo_status, $status_permitidos)) {
        echo json_encode(['status' => 'error', 'message' => "Status '$novo_status' não reconhecido."]);
        exit;
    }

    $conn->begin_transaction();
    try {
        // 1. Atualiza a OS (Agora incluindo o checklist_execucao se enviado)
        if ($checklist_json) {
            $stmt = $conn->prepare("UPDATE manutencao_ordens_servico SET status = ?, checklist_execucao = ? WHERE id = ?");
            $stmt->bind_param("ssi", $novo_status, $checklist_json, $os_id);
        } else {
            $stmt = $conn->prepare("UPDATE manutencao_ordens_servico SET status = ? WHERE id = ?");
            $stmt->bind_param("si", $novo_status, $os_id);
        }
        
        if (!$stmt->execute()) {
            throw new Exception($stmt->error);
        }

        // 2. Sincroniza a Solicitação (SS)
        if ($novo_status == 'Finalizada') {
            $res = $conn->query("SELECT solicitacao_id FROM manutencao_ordens_servico WHERE id = $os_id");
            $row = $res->fetch_assoc();
            
            if ($row && $row['solicitacao_id']) {
                $ss_id = $row['solicitacao_id'];
                // Atualiza para 'Finalizada' conforme seu novo ENUM
                $stmt_ss = $conn->prepare("UPDATE manutencao_solicitacoes SET status = 'Finalizada' WHERE id = ?");
                $stmt_ss->bind_param("i", $ss_id);
                $stmt_ss->execute();
            }
        }

        $conn->commit();
        registrarLog($conn, 'ALTERAR_STATUS_OS', 'manutencao_ordens_servico', "OS #{$os_id} alterada para status: {$novo_status}");
        echo json_encode(['status' => 'success']);
        exit;

    } catch (Exception $e) {
        $conn->rollback();
        // RETORNO DE ERRO EM JSON
        echo json_encode(['status' => 'error', 'message' => "Erro crítico: " . $e->getMessage()]);
        exit;
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'Método não permitido']);
}
