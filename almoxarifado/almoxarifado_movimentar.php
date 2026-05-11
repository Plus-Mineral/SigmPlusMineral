<?php
// Configurações para depuração (Remova ou comente em produção)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        $redirect = $_POST['redirect_url'] ?? 'almoxarifado_dashboard.php';
        header('Location: ' . $redirect . '?erro=' . urlencode('Requisição inválida. Atualize a página e tente novamente.'));
        exit;
    }

    $produto_id = intval($_POST['produto_id'] ?? 0);
    $estoque_id = intval($_POST['estoque_id'] ?? 0);
    $tamanho    = sanitizeInput($_POST['tamanho'] ?? '');
    $qtd        = intval($_POST['quantidade'] ?? 0);
    $tipo_raw   = sanitizeInput($_POST['tipo'] ?? '');
    $observacao = sanitizeInput($_POST['observacao'] ?? '');
    $matricula  = sanitizeInput($_POST['matricula'] ?? '');
    
    // Captura o setor
    $setor_item = sanitizeInput($_POST['setor_item'] ?? 'Almoxarifado');
    
    // CORREÇÃO DA SINTAXE: Usando in_array para verificar múltiplos setores
    $setores_com_assinatura = ['Segurança do Trabalho', 'Ferramentas'];
    $allowed_tipos = ['Entrada', 'Saida', 'Devolucao'];
    $allowed_destinos = ['estoque', 'manutencao', 'descarte', 'substituicao'];
    if (!in_array($tipo_raw, $allowed_tipos, true)) {
        throw new Exception('Tipo de movimentação inválido.');
    }
    $tipo = $tipo_raw;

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
    
    $conn->begin_transaction();

    try {
        if ($produto_id <= 0 || empty($tamanho)) {
            throw new Exception("Dados inválidos: Produto ou Tamanho não identificado.");
        }

        // 1. LÓGICA DE SAÍDA
        if ($tipo == 'Saida') {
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

            $sql_mov = "INSERT INTO almoxarifado_movimentacao (id, produto_id, usuario_matricula, tipo, tamanho, codigo_ca, quantidade, responsavel_id, data_movimento, status_assinatura, observacao) VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql_mov);
            $user_id = $_SESSION['usuario_id'];
            $stmt->bind_param("issssiisss", $produto_id, $matricula, $tipo, $tamanho, $codigo_ca, $qtd, $user_id, $data_final, $status_inicial, $observacao);
            if (!$stmt->execute()) {
                throw new Exception('Falha ao gravar movimentação de saída: ' . $stmt->error);
            }
        } 
        
        // 2. LÓGICA DE ENTRADA
        elseif ($tipo == 'Entrada') {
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

        // 3. LÓGICA DE DEVOLUÇÃO
        elseif ($tipo === 'Devolucao') {
            $destino = sanitizeInput($_POST['destino'] ?? 'estoque');
            $destino = in_array($destino, $allowed_destinos, true) ? $destino : 'estoque';
            $id_origem = intval($_POST['id_origem'] ?? 0);
            $tamanho_formatado = trim($tamanho);

            if ($destino == 'estoque') {
                if ($estoque_id > 0) {
                    $upd = $conn->prepare("UPDATE almoxarifado_estoque SET quantidade = quantidade + ? WHERE id = ?");
                    $upd->bind_param("ii", $qtd, $estoque_id);
                } else {
                    $upd = $conn->prepare("UPDATE almoxarifado_estoque SET quantidade = quantidade + ? WHERE produto_id = ? AND TRIM(tamanho) = ? AND codigo_ca = ?");
                    $upd->bind_param("iiss", $qtd, $produto_id, $tamanho_formatado, $codigo_ca);
                }
                $upd->execute();

                if ($upd->affected_rows == 0) {
                    $ins = $conn->prepare("INSERT INTO almoxarifado_estoque (produto_id, tamanho, codigo_ca, quantidade) VALUES (?, ?, ?, ?)");
                    $ins->bind_param("issi", $produto_id, $tamanho_formatado, $codigo_ca, $qtd);
                    $ins->execute();
                }
            } 
            elseif ($destino == 'substituicao') {
                if ($estoque_id > 0) {
                    $upd_sub = $conn->prepare("UPDATE almoxarifado_estoque SET quantidade = quantidade - ? WHERE id = ? AND quantidade >= ?");
                    $upd_sub->bind_param("iii", $qtd, $estoque_id, $qtd);
                } else {
                    $upd_sub = $conn->prepare("UPDATE almoxarifado_estoque SET quantidade = quantidade - ? WHERE produto_id = ? AND TRIM(tamanho) = ? AND codigo_ca = ? AND quantidade >= ?");
                    $upd_sub->bind_param("iissi", $qtd, $produto_id, $tamanho_formatado, $codigo_ca, $qtd);
                }
                $upd_sub->execute();

                if ($upd_sub->affected_rows == 0) {
                    throw new Exception("Não há estoque disponível para realizar a substituição.");
                }

                $obs_sub = "Substituição/Troca | " . $observacao;
                $stmt_nova = $conn->prepare("INSERT INTO almoxarifado_movimentacao (id, produto_id, usuario_matricula, tipo, tamanho, codigo_ca, quantidade, responsavel_id, data_movimento, status_assinatura, observacao) VALUES (NULL, ?, ?, 'Saida', ?, ?, ?, ?, ?, ?, ?)");
                $user_id = $_SESSION['usuario_id'];
                $stmt_nova->bind_param("issssiisss", $produto_id, $matricula, $tamanho_formatado, $codigo_ca, $qtd, $user_id, $data_final, $status_inicial, $obs_sub);
                if (!$stmt_nova->execute()) {
                    throw new Exception('Falha ao gravar movimentação de substituição: ' . $stmt_nova->error);
                }
            }

            $obs_final = "Devolvido (" . ucfirst($destino) . ") | " . $observacao;
            
            if ($id_origem > 0) {
                $stmt_dev = $conn->prepare("UPDATE almoxarifado_movimentacao SET data_devolucao = ?, observacao = ? WHERE id = ?");
                $stmt_dev->bind_param("ssi", $data_final, $obs_final, $id_origem);
            } else {
                $stmt_dev = $conn->prepare("UPDATE almoxarifado_movimentacao SET data_devolucao = ?, observacao = ? WHERE usuario_matricula = ? AND produto_id = ? AND TRIM(tamanho) = ? AND tipo = 'Saida' AND (data_devolucao IS NULL OR data_devolucao <= '0001-01-01') ORDER BY data_movimento DESC LIMIT 1");
                $stmt_dev->bind_param("ssisss", $data_final, $obs_final, $matricula, $produto_id, $tamanho_formatado, $codigo_ca);
            }
            $stmt_dev->execute();
        }

        $conn->commit();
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
