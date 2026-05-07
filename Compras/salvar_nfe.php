<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['oc_vinculo'])) {
    header("Location: facilities.php");
    exit();
}

if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
    header("Location: facilities.php?erro=" . urlencode('Requisição inválida. Atualize a página e tente novamente.'));
    exit();
}

// Recebendo dados do formulário
$oc_id = filter_var($_POST['oc_vinculo'], FILTER_VALIDATE_INT);
$chave_nfe = sanitizeInput($_POST['chave_nfe'] ?? '');
$valor_real = parseBrazilianDecimal($_POST['valor_real'] ?? '0');
$forma_pagamento = sanitizeInput($_POST['forma_pagamento'] ?? '');
$data_vencimento = validateDate($_POST['data_vencimento'] ?? '');

if ($oc_id === false || $oc_id <= 0 || $chave_nfe === '' || $forma_pagamento === '' || $data_vencimento === '') {
    header("Location: facilities.php?erro=" . urlencode('Dados inválidos ou incompletos.'));
    exit();
}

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
        $stmt_soma = $conn->prepare("SELECT SUM(valor_total_nfe) AS total FROM facilities_nfe WHERE oc_id = ?");
        $stmt_soma->bind_param('i', $oc_id);
        $stmt_soma->execute();
        $total_faturado = $stmt_soma->get_result()->fetch_assoc()['total'] ?? 0;

        $stmt_oc = $conn->prepare("SELECT valor_estimado FROM facilities_oc WHERE id = ?");
        $stmt_oc->bind_param('i', $oc_id);
        $stmt_oc->execute();
        $valor_oc_original = $stmt_oc->get_result()->fetch_assoc()['valor_estimado'] ?? 0;

        $novo_status = ($valor_oc_original > 0 && $total_faturado >= ($valor_oc_original * 0.95)) ? 'Finalizado' : 'Parcial';

        $stmt_status = $conn->prepare("UPDATE facilities_oc SET status_oc = ? WHERE id = ?");
        $stmt_status->bind_param('si', $novo_status, $oc_id);
        $stmt_status->execute();

        // Tudo ok, confirma no banco
        $conn->commit();
        
        header("Location: facilities.php?sucesso=1");
        exit();

    } catch (Exception $e) {
        $conn->rollback();
        header("Location: facilities.php?erro=" . urlencode('Erro ao processar faturamento.'));
        exit();
    }
