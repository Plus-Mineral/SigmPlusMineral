<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $os_id = intval($_POST['os_id']);
    
    // 1. Dados Básicos
    $tag = $_POST['tag_equipamento'];
    $data_inicio = $_POST['data_inicio'];
    $tipo = $_POST['tipo_manutencao'];
    $area = $_POST['area_manutencao'];
    $servico = $_POST['servico_executar'];
    $maquinas = $_POST['maquinas_pesadas'];
    $tempo = $_POST['tempo_estimado'];
    $obs = $_POST['observacoes_os'];

    // Inicia Transação para garantir que ou salva tudo ou nada
    $conn->begin_transaction();

    try {
        // 2. Atualiza a tabela principal
        $stmt = $conn->prepare("UPDATE manutencao_ordens_servico SET 
            tag_equipamento = ?, 
            data_inicio = ?, 
            tipo_manutencao = ?, 
            area_manutencao = ?, 
            descricao_servico = ?, 
            maquinas_pesadas = ?, 
            tempo_estimado = ?, 
            observacoes = ? 
            WHERE id = ?");
        
        $stmt->bind_param("ssssssssi", $tag, $data_inicio, $tipo, $area, $servico, $maquinas, $tempo, $obs, $os_id);
        $stmt->execute();

        // 3. Atualiza a Equipe (Remove os antigos e insere os novos)
        $conn->query("DELETE FROM manutencao_os_equipe WHERE os_id = $os_id");
        if (isset($_POST['equipe_ids']) && is_array($_POST['equipe_ids'])) {
            $stmt_equipe = $conn->prepare("INSERT INTO manutencao_os_equipe (os_id, usuario_id) VALUES (?, ?)");
            foreach ($_POST['equipe_ids'] as $user_id) {
                $stmt_equipe->bind_param("ii", $os_id, $user_id);
                $stmt_equipe->execute();
            }
        }

        // 4. Atualiza Materiais (Remove os antigos e insere os novos)
        $conn->query("DELETE FROM manutencao_os_materiais WHERE os_id = $os_id");
        if (isset($_POST['produto_id']) && is_array($_POST['produto_id'])) {
            $stmt_mat = $conn->prepare("INSERT INTO manutencao_os_materiais (os_id, produto_id, quantidade) VALUES (?, ?, ?)");
            foreach ($_POST['produto_id'] as $index => $prod_id) {
                $qtd = $_POST['qtd'][$index];
                $stmt_mat->bind_param("iid", $os_id, $prod_id, $qtd);
                $stmt_mat->execute();
            }
        }

        // Se chegou aqui, confirma as alterações
        $conn->commit();
        
        // Redireciona com sucesso
        header("Location: index.php?msg=OS_atualizada");
        exit();

    } catch (Exception $e) {
        // Se houver erro, cancela tudo que foi feito acima
        $conn->rollback();
        die("Erro ao atualizar OS: " . $e->getMessage());
    }
} else {
    header("Location: index.php");
    exit();
}
