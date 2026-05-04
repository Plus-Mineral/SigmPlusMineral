<?php
require_once('../auth.php');
require_once(__DIR__ . '/../../config.php');

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['oc_vinculo'])) {
    
    // Recebendo dados do formulário
    $oc_id           = (int)$_POST['oc_vinculo'];
    $chave_nfe       = $conn->real_escape_string($_POST['chave_nfe']);
    $valor_real      = (float)$_POST['valor_real'];
    $forma_pagamento = $conn->real_escape_string($_POST['forma_pagamento']);
    $data_vencimento = $_POST['data_vencimento'];
    
    // Dados extras que podem vir do XML (escondidos no form ou capturados novamente)
    // Para simplificar, usaremos o que foi extraído na sessão ou campos hidden
    $num_nfe = substr($chave_nfe, 25, 9); // Exemplo de extração simples da chave

    // Iniciar transação para garantir consistência
    $conn->begin_transaction();

    try {
        // 1. Inserir a Nota Fiscal na tabela facilities_nfe
        $sql_nfe = "INSERT INTO facilities_nfe (oc_id, chave_nfe, numero_nfe, valor_total_nfe, data_emissao) 
                    VALUES (?, ?, ?, ?, NOW())";
        $stmt_nfe = $conn->prepare($sql_nfe);
        $stmt_nfe->bind_param("issd", $oc_id, $chave_nfe, $num_nfe, $valor_real);
        $stmt_nfe->execute();
        $nfe_id = $conn->insert_id;

        // 2. Criar o registro no Financeiro (Contas a Pagar)
        $sql_fin = "INSERT INTO facilities_financeiro (nfe_id, forma_pagamento, vencimento, status_pagamento) 
                    VALUES (?, ?, ?, 'Aguardando')";
        $stmt_fin = $conn->prepare($sql_fin);
        $stmt_fin->bind_param("iss", $nfe_id, $forma_pagamento, $data_vencimento);
        $stmt_fin->execute();

        // 3. Atualizar o Status da OC baseado no faturamento acumulado
        // Buscamos quanto já foi faturado dessa OC no total
        $res_soma = $conn->query("SELECT SUM(valor_total_nfe) as total FROM facilities_nfe WHERE oc_id = $oc_id");
        $total_faturado = $res_soma->fetch_assoc()['total'];

        // Buscamos o valor original aprovado na OC
        $res_oc = $conn->query("SELECT valor_estimado FROM facilities_oc WHERE id = $oc_id");
        $valor_oc_original = $res_oc->fetch_assoc()['valor_estimado'];

        // Lógica de Status: Se faturou quase tudo (95%+), finaliza. Caso contrário, fica 'Parcial'.
        $novo_status = ($total_faturado >= ($valor_oc_original * 0.95)) ? 'Finalizado' : 'Parcial';
        
        $conn->query("UPDATE facilities_oc SET status_oc = '$novo_status' WHERE id = $oc_id");

        // Tudo ok, confirma no banco
        $conn->commit();
        
        header("Location: facilities.php?sucesso=1");
        exit();

    } catch (Exception $e) {
        $conn->rollback();
        die("Erro ao processar faturamento: " . $e->getMessage());
    }
} else {
    header("Location: facilities.php");
    exit();
}