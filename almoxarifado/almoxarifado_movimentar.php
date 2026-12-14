<?php
// Configurações para depuração (Remova ou comente em produção)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
// Helper de segurança (mapeamentos e utilitários de EPI)
require_once(__DIR__ . '/../cfg/seguranca_config.php');



function ensureColumnExists($conn, $table, $column, $definition) {
    $tableEsc = $conn->real_escape_string($table);
    $columnEsc = $conn->real_escape_string($column);
    $check = $conn->query("SHOW COLUMNS FROM `{$tableEsc}` LIKE '{$columnEsc}'");
    if ($check && $check->num_rows === 0) {
        $conn->query("ALTER TABLE `{$tableEsc}` ADD COLUMN {$definition}");
    }
}

ensureColumnExists($conn, 'almoxarifado_movimentacao', 'origem_estoque', '`origem_estoque` VARCHAR(20) NOT NULL DEFAULT \'real\'');
ensureColumnExists($conn, 'almoxarifado_movimentacao', 'data_validade_epi', '`data_validade_epi` DATE DEFAULT NULL');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        $redirect = $_POST['redirect_url'] ?? 'almoxarifado_dashboard.php';
        header('Location: ' . $redirect . '?erro=' . urlencode('Requisição inválida. Atualize a página e tente novamente.'));
        exit;
    }

    $produto_id = intval($_POST['produto_id'] ?? 0);
    $estoque_id = intval($_POST['estoque_id'] ?? 0);
    $tamanho    = trim(sanitizeInput($_POST['tamanho'] ?? ''));
    $qtd        = intval($_POST['quantidade'] ?? 0);
    $tipo_raw   = sanitizeInput($_POST['tipo'] ?? '');
    $observacao = sanitizeInput($_POST['observacao'] ?? '');
    $matricula  = sanitizeInput($_POST['matricula'] ?? '');
    $modo_devolucao = !empty($_POST['devolver']) || $tipo_raw === 'Devolucao';
    
    // Captura o setor
    $setor_item = sanitizeInput($_POST['setor_item'] ?? 'Almoxarifado');
    $origem_estoque = sanitizeInput($_POST['origem_estoque'] ?? '');
    if ($origem_estoque === '') {
        $origem_estoque = 'real';
    }
    
    // CORREÇÃO DA SINTAXE: Usando in_array para verificar múltiplos setores
    $setores_com_assinatura = ['Segurança do Trabalho', 'Ferramentas'];
    $allowed_tipos = ['Entrada', 'Saida'];
    if (!$modo_devolucao && !in_array($tipo_raw, $allowed_tipos, true)) {
        throw new Exception('Tipo de movimentação inválido.');
    }
    $tipo = $modo_devolucao ? 'Saida' : $tipo_raw;

    $status_inicial = in_array($setor_item, $setores_com_assinatura, true) ? 'pendente' : 'assinado';

    // Padronização do CA
    $codigo_ca = !empty($_POST['codigo_ca']) && $_POST['codigo_ca'] !== 'N/A' ? sanitizeInput($_POST['codigo_ca']) : 'N/A';

    $data_manual_raw = $_POST['data_movimento'] ?? $_POST['data_devolucao'] ?? '';
    if (empty($data_manual_raw)) {
        $data_manual = date('Y-m-d');
    } else {
        try {
            $data_manual = validateDate($data_manual_raw);
        } catch (Exception $e) {
            $data_manual = date('Y-m-d');
        }
    }
    $data_final  = $data_manual . ' ' . date('H:i:s');
    $descricao_log = '';
    $dados_log = [];
    
    $conn->begin_transaction();

    try {
        if ($produto_id <= 0 || empty($tamanho)) {
            throw new Exception("Dados inválidos: Produto ou Tamanho não identificado.");
        }

        if ($modo_devolucao) {
            $id_origem = intval($_POST['id_origem'] ?? 0);
            $destino = sanitizeInput($_POST['destino'] ?? 'estoque');
            $dados_destino = '';
            $stmt_mov_origem = $conn->prepare("
                SELECT m.quantidade, m.usuario_matricula, m.data_movimento,
                       p.nome AS produto_nome, p.local_setor
                FROM almoxarifado_movimentacao m
                JOIN almoxarifado_produtos p ON p.id = m.produto_id
                WHERE m.id = ?
                LIMIT 1
            ");
            $stmt_mov_origem->bind_param('i', $id_origem);
            $stmt_mov_origem->execute();
            $mov_origem = $stmt_mov_origem->get_result()->fetch_assoc();
            $stmt_mov_origem->close();

            if ($mov_origem) {
                $dados_destino = 'Produto: ' . $mov_origem['produto_nome']
                    . '; quantidade: ' . (int)$mov_origem['quantidade']
                    . '; setor: ' . ($mov_origem['local_setor'] ?: 'Almoxarifado')
                    . '; matrícula: ' . $mov_origem['usuario_matricula']
                    . '; data original: ' . date('d/m/Y', strtotime($mov_origem['data_movimento']))
                    . '; devolução: ' . date('d/m/Y', strtotime($data_final));
            }
            $descricao_log = 'Registrou devolução' . ($dados_destino !== '' ? ' - ' . $dados_destino : '');
            $tamanho_formatado = trim($tamanho);
            $obs_final = 'Devolvido (' . ucfirst($destino) . ') | ' . $observacao;

            $deve_ajustar_estoque_real = true;
            if ($id_origem > 0) {
                $stmt_origem = $conn->prepare("SELECT COALESCE(origem_estoque, 'real') as origem_estoque FROM almoxarifado_movimentacao WHERE id = ? LIMIT 1");
                $stmt_origem->bind_param('i', $id_origem);
                $stmt_origem->execute();
                $origem_mov = $stmt_origem->get_result()->fetch_assoc();
                if ($origem_mov && ($origem_mov['origem_estoque'] ?? 'real') === 'virtual') {
                    $deve_ajustar_estoque_real = false;
                }
            } elseif ($origem_estoque === 'virtual') {
                $deve_ajustar_estoque_real = false;
            }

            if ($destino === 'estoque' && $deve_ajustar_estoque_real) {
                if ($estoque_id > 0) {
                    $upd = $conn->prepare("UPDATE almoxarifado_estoque SET quantidade = quantidade + ? WHERE id = ?");
                    $upd->bind_param("ii", $qtd, $estoque_id);
                } else {
                    $upd = $conn->prepare("UPDATE almoxarifado_estoque SET quantidade = quantidade + ? WHERE produto_id = ? AND tamanho = ? AND codigo_ca = ?");
                    $upd->bind_param("iiss", $qtd, $produto_id, $tamanho_formatado, $codigo_ca);
                }
                $upd->execute();

                if ($upd->affected_rows == 0) {
                    $ins = $conn->prepare("INSERT INTO almoxarifado_estoque (produto_id, tamanho, codigo_ca, quantidade) VALUES (?, ?, ?, ?)");
                    $ins->bind_param("issi", $produto_id, $tamanho_formatado, $codigo_ca, $qtd);
                    $ins->execute();
                }
            }

            if ($id_origem > 0) {
                $stmt_dev = $conn->prepare("UPDATE almoxarifado_movimentacao SET data_devolucao = ?, observacao = ? WHERE id = ?");
                $stmt_dev->bind_param("ssi", $data_final, $obs_final, $id_origem);
            } else {
                $stmt_dev = $conn->prepare("UPDATE almoxarifado_movimentacao SET data_devolucao = ?, observacao = ? WHERE usuario_matricula = ? AND produto_id = ? AND tamanho = ? AND tipo = 'Saida' AND data_devolucao IS NULL ORDER BY data_movimento DESC LIMIT 1");
                $stmt_dev->bind_param("sisss", $data_final, $obs_final, $matricula, $produto_id, $tamanho_formatado);
            }
            $stmt_dev->execute();
        }

        // 1. LÓGICA DE SAÍDA
        elseif ($tipo == 'Saida') {
            $deve_ajustar_estoque_real = $origem_estoque !== 'virtual';
            if ($deve_ajustar_estoque_real) {
                if ($estoque_id > 0) {
                    $upd = $conn->prepare("UPDATE almoxarifado_estoque SET quantidade = quantidade - ? WHERE id = ? AND quantidade >= ?");
                    $upd->bind_param("iii", $qtd, $estoque_id, $qtd);
                } else {
                    $upd = $conn->prepare("UPDATE almoxarifado_estoque SET quantidade = quantidade - ? WHERE produto_id = ? AND tamanho = ? AND codigo_ca = ? AND quantidade >= ?");
                    $upd->bind_param("iissi", $qtd, $produto_id, $tamanho, $codigo_ca, $qtd);
                }
                $upd->execute();
                
                if ($upd->affected_rows == 0) {
                    throw new Exception("Estoque insuficiente para o tamanho $tamanho e CA $codigo_ca.");
                }
            }

            $validade_epi = null;
            $stmt_prod = $conn->prepare("SELECT nome, local_setor, validade_dias FROM almoxarifado_produtos WHERE id = ? LIMIT 1");
            $stmt_prod->bind_param('i', $produto_id);
            $stmt_prod->execute();
            $prod_data = $stmt_prod->get_result()->fetch_assoc();
            $produto_nome = trim((string)($prod_data['nome'] ?? 'Produto #' . $produto_id));
            $setor_produto = trim((string)($prod_data['local_setor'] ?? 'Almoxarifado'));
            $destinatario_nome = '';
            $stmt_destinatario = $conn->prepare("SELECT nome_completo FROM usuarios WHERE matricula = ? LIMIT 1");
            $stmt_destinatario->bind_param('s', $matricula);
            $stmt_destinatario->execute();
            $destinatario = $stmt_destinatario->get_result()->fetch_assoc();
            $stmt_destinatario->close();
            if ($destinatario) {
                $destinatario_nome = trim((string)$destinatario['nome_completo']);
            }
            $destinatario_texto = $destinatario_nome !== ''
                ? $destinatario_nome . ' (matrícula ' . $matricula . ')'
                : 'matrícula ' . $matricula;
            $descricao_log = 'Entregou ' . $produto_nome
                . ' (quantidade ' . $qtd . ') para ' . $destinatario_texto
                . ' | setor: ' . $setor_produto
                . ' | data: ' . date('d/m/Y', strtotime($data_final));

            // Auto-devolução: pula produtos com "uniforme" no nome
            $eh_uniforme = $prod_data && stripos($prod_data['nome'] ?? '', 'uniforme') !== false;
            if (!$eh_uniforme) {
                $stmt_old = $conn->prepare("SELECT id, quantidade FROM almoxarifado_movimentacao WHERE usuario_matricula = ? AND produto_id = ? AND tipo = 'Saida' AND data_devolucao IS NULL");
                $stmt_old->bind_param("si", $matricula, $produto_id);
                $stmt_old->execute();
                $res_old = $stmt_old->get_result();
                while ($old = $res_old->fetch_assoc()) {
                    $obs_devolucao = "Devolução automática | " . $observacao;
                    $stmt_dev = $conn->prepare("UPDATE almoxarifado_movimentacao SET data_devolucao = ?, observacao = ? WHERE id = ?");
                    $stmt_dev->bind_param("ssi", $data_final, $obs_devolucao, $old['id']);
                    $stmt_dev->execute();
                }
            }
            if ($prod_data && $prod_data['local_setor'] === 'Segurança do Trabalho' && !empty($prod_data['validade_dias']) && $prod_data['validade_dias'] > 0) {
                $validade_epi = date('Y-m-d', strtotime("+{$prod_data['validade_dias']} months", strtotime($data_manual)));
            }

            $sql_mov = "INSERT INTO almoxarifado_movimentacao (id, produto_id, usuario_matricula, tipo, tamanho, codigo_ca, quantidade, responsavel_id, data_movimento, status_assinatura, observacao, origem_estoque, data_validade_epi) VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql_mov);
            $user_id = $_SESSION['usuario_id'];
            $stmt->bind_param("issssiisssss", $produto_id, $matricula, $tipo, $tamanho, $codigo_ca, $qtd, $user_id, $data_final, $status_inicial, $observacao, $origem_estoque, $validade_epi);
            if (!$stmt->execute()) {
                throw new Exception('Falha ao gravar movimentação de saída: ' . $stmt->error);
            }
        } 
        
        // 2. LÓGICA DE ENTRADA
        elseif ($tipo == 'Entrada') {
            $stmt_produto = $conn->prepare("SELECT nome, local_setor FROM almoxarifado_produtos WHERE id = ? LIMIT 1");
            $stmt_produto->bind_param('i', $produto_id);
            $stmt_produto->execute();
            $produto_entrada = $stmt_produto->get_result()->fetch_assoc();
            $stmt_produto->close();
            $produto_nome = trim((string)($produto_entrada['nome'] ?? 'Produto #' . $produto_id));
            $setor_produto = trim((string)($produto_entrada['local_setor'] ?? 'Almoxarifado'));
            $descricao_log = 'Registrou entrada de ' . $produto_nome
                . ' (quantidade ' . $qtd . ')'
                . ' | setor: ' . $setor_produto
                . ' | data: ' . date('d/m/Y', strtotime($data_final));

            // Atualiza a variação de estoque exata quando o estoque_id estiver disponível
            if ($estoque_id > 0) {
                $stmt_exists = $conn->prepare("SELECT id FROM almoxarifado_estoque WHERE id = ? LIMIT 1");
                $stmt_exists->bind_param('i', $estoque_id);
                $stmt_exists->execute();
                $res_exists = $stmt_exists->get_result();
            } else {
                $stmt_exists = $conn->prepare("SELECT id FROM almoxarifado_estoque WHERE produto_id = ? AND tamanho = ? AND codigo_ca = ? LIMIT 1");
                $stmt_exists->bind_param('iss', $produto_id, $tamanho, $codigo_ca);
                $stmt_exists->execute();
                $res_exists = $stmt_exists->get_result();
            }

            if ($res_exists && $res_exists->num_rows > 0) {
                $existing = $res_exists->fetch_assoc();
                $upd = $conn->prepare("UPDATE almoxarifado_estoque SET quantidade = quantidade + ? WHERE id = ?");
                $upd->bind_param("ii", $qtd, $existing['id']);
                if (!$upd->execute()) {
                    throw new Exception('Falha ao atualizar estoque: ' . $upd->error);
                }
            } else {
                $sql_estoque = "INSERT INTO almoxarifado_estoque (produto_id, tamanho, codigo_ca, quantidade) VALUES (?, ?, ?, ?)";
                $upd = $conn->prepare($sql_estoque);
                $upd->bind_param("issi", $produto_id, $tamanho, $codigo_ca, $qtd);
                if (!$upd->execute()) {
                    throw new Exception('Falha ao inserir estoque: ' . $upd->error);
                }
            }

            $sql_hist = "INSERT INTO almoxarifado_movimentacao 
                         (id, produto_id, usuario_matricula, tipo, tamanho, codigo_ca, quantidade, responsavel_id, data_movimento, observacao, status_assinatura) 
                         VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'assinado')";
            
            $stmt = $conn->prepare($sql_hist);
            $user_id = $_SESSION['usuario_id'];
            $stmt->bind_param("issssiiss", $produto_id, $matricula, $tipo, $tamanho, $codigo_ca, $qtd, $user_id, $data_final, $observacao);
            if (!$stmt->execute()) {
                throw new Exception('Falha ao gravar movimentação de entrada: ' . $stmt->error);
            }
        }

        $conn->commit();
        if ($descricao_log !== '') {
            registrarLog(
                $conn,
                $descricao_log,
                'almoxarifado_movimentacao',
                'Produto/quantidade/setor registrados na movimentação'
            );
        }
        $url_retorno = $_POST['redirect_url'] ?? "almoxarifado_dashboard.php?sucesso=true";
        header("Location: " . $url_retorno);
        exit;

    } catch (Exception $e) {
        if (isset($conn)) $conn->rollback();
        // Em caso de erro, redireciona com a mensagem da exceção
        header("Location: almoxarifado_dashboard.php?erro=" . urlencode($e->getMessage()));
        exit;
    }
}
