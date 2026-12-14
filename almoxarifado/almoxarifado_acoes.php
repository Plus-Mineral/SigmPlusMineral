<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

// --- NOVA LÓGICA: ALTERAR STATUS DE UMA VARIAÇÃO ESPECÍFICA ---
if (isset($_GET['acao']) && $_GET['acao'] == 'status_variacao') {
    $id_variacao = (int)$_GET['id'];
    $novo_status = $_GET['status']; // 'ativo' ou 'descontinuado'

    if ($id_variacao > 0) {
        $sql = "UPDATE almoxarifado_estoque SET status_variacao = ? WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("si", $novo_status, $id_variacao);
        
        if ($stmt->execute()) {
            header("Location: almoxarifado_dashboard.php?sucesso=status_updated");
        } else {
            header("Location: almoxarifado_dashboard.php?erro=sql");
        }
    }
    exit;
}

// --- SUA LÓGICA EXISTENTE DE CADASTRO E EDIÇÃO ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao']) && ($_POST['acao'] == 'editar_produto' || $_POST['acao'] == 'cadastrar_produto')) {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        header("Location: almoxarifado_dashboard.php?erro=csrf");
        exit;
    }

    // 1. Captura e Sanitização
    $id           = isset($_POST['produto_id']) ? (int)$_POST['produto_id'] : 0;
    $nome         = sanitizeInput($_POST['nome'] ?? '');
    $codigo       = !empty($_POST['codigo_produto']) ? sanitizeInput($_POST['codigo_produto']) : null;
    $minimo       = filter_var($_POST['estoque_minimo'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
    $patrimonio   = !empty($_POST['codigo_patrimonio']) ? sanitizeInput($_POST['codigo_patrimonio']) : 'N/A';
    $validade_dias = isset($_POST['validade_dias']) && $_POST['validade_dias'] !== '' ? (int)$_POST['validade_dias'] : null;
    
    // Checkbox de limpeza (Nova Lógica)
    $limpar_existentes = isset($_POST['limpar_grade']) && $_POST['limpar_grade'] == '1';

    // 2. Tratamento da Grade (Tamanhos e CAs)
    $tamanhos_input = !empty($_POST['tamanhos']) ? $_POST['tamanhos'] : 'ÚNICO';
    $cas_input      = !empty($_POST['codigo_ca']) ? $_POST['codigo_ca'] : 'N/A';

    // Limpeza rigorosa e conversão para MAIÚSCULAS
    $tamanhos_novos = array_unique(array_filter(array_map(function($v) { 
        return mb_strtoupper(trim($v), 'UTF-8'); 
    }, explode(',', $tamanhos_input))));

    $cas_novos = array_unique(array_filter(array_map(function($v) { 
        return mb_strtoupper(trim($v), 'UTF-8'); 
    }, explode(',', $cas_input))));

    if (empty($tamanhos_novos)) $tamanhos_novos = ['ÚNICO'];
    if (empty($cas_novos)) $cas_novos = ['N/A'];

    $conn->begin_transaction();

    try {
        if ($id > 0) {
            // MODO EDIÇÃO
            $sql = "UPDATE almoxarifado_produtos SET nome=?, codigo_produto=?, estoque_minimo=?, codigo_patrimonio=?, validade_dias=? WHERE id=?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ssisii", $nome, $codigo, $minimo, $patrimonio, $validade_dias, $id);
            $stmt->execute();
            $produto_id = $id;

            // NOVA LÓGICA: Se o usuário marcou para limpar, deletamos a grade atual antes de reinserir
            if ($limpar_existentes) {
                $sql_del = "DELETE FROM almoxarifado_estoque WHERE produto_id = ?";
                $stmt_del = $conn->prepare($sql_del);
                $stmt_del->bind_param("i", $produto_id);
                $stmt_del->execute();
            }
        } else {
            // MODO CADASTRO
            $status = 'ativo';
            $setor  = $_POST['local_setor'] ?? 'Almoxarifado';
            $sql = "INSERT INTO almoxarifado_produtos (nome, codigo_produto, estoque_minimo, status_produto, codigo_patrimonio, local_setor, validade_dias) VALUES (?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ssisssi", $nome, $codigo, $minimo, $status, $patrimonio, $setor, $validade_dias);
            $stmt->execute();
            $produto_id = $conn->insert_id;
        }

        // 3. GERAÇÃO/ATUALIZAÇÃO DA MATRIZ
        // O INSERT IGNORE garante que, se NÃO limparmos, apenas os novos sejam adicionados
        $sql_ins = "INSERT IGNORE INTO almoxarifado_estoque (produto_id, tamanho, codigo_ca, quantidade) VALUES (?, ?, ?, 0)";
        $stmt_ins = $conn->prepare($sql_ins);

        foreach ($tamanhos_novos as $t) {
            foreach ($cas_novos as $c) {
                if ($t !== '' && $c !== '') {
                    $stmt_ins->bind_param("iss", $produto_id, $t, $c);
                    $stmt_ins->execute();
                }
            }
        }

        $conn->commit();
        registrarLog(
            $conn,
            ($id > 0 ? 'Editou o item ' : 'Cadastrou o item ') . $nome . ' no setor ' . ($_POST['local_setor'] ?? 'Almoxarifado'),
            'almoxarifado_produtos',
            'Produto #' . $produto_id . '; setor ' . ($_POST['local_setor'] ?? 'Almoxarifado')
        );
        $msg = ($id > 0) ? "edit" : "add";
        header("Location: almoxarifado_dashboard.php?sucesso=$msg");

    } catch (Exception $e) {
        $conn->rollback();
        error_log("Erro no Almoxarifado: " . $e->getMessage());
        header("Location: almoxarifado_dashboard.php?erro=sql&msg=" . urlencode($e->getMessage()));
    }
    exit;
}
