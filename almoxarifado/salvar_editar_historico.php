<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: almoxarifado_historico.php");
    exit;
}

if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
    http_response_code(400);
    exit('Token inválido');
}

// --- FUNÇÃO PARA MANTER OS FILTROS NA URL ---
function obterQueryStringFiltros() {
    $queryFilters = [];
    foreach ($_POST as $key => $value) {
        if (str_starts_with($key, 'filtro_') && $value !== '') {
            $realKey = str_replace('filtro_', '', $key);
            // Corrige se o javascript injetar 'setor' e o get ler 'setor' ou 'setor_filtro' conforme estruturado no arquivo original
            $queryFilters[$realKey] = $value;
        }
    }
    return !empty($queryFilters) ? '&' . http_build_query($queryFilters) : '';
}

$acao = $_POST['acao'] ?? '';
$filtrosUrl = obterQueryStringFiltros();

// ═══════════════════════════════════════════════════════
// EDIÇÃO: atualiza quantidade e observação
// Ajusta o estoque pela diferença
// ═══════════════════════════════════════════════════════
if ($acao === 'editar') {
    $id_mov   = (int)($_POST['id_movimentacao'] ?? 0);
    $nova_qtd        = (int)($_POST['quantidade'] ?? 0);
    $nova_obs        = sanitizeInput($_POST['observacao'] ?? '');
    $data_devolucao  = sanitizeInput($_POST['data_devolucao'] ?? '');

    if ($id_mov <= 0 || $nova_qtd <= 0) {
        header("Location: almoxarifado_historico.php?erro=dados_invalidos");
        exit;
    }

    $stmt = $conn->prepare("
        SELECT m.*,
               (SELECT e.id
                FROM almoxarifado_estoque e
                WHERE e.produto_id = m.produto_id
                  AND e.tamanho    = m.tamanho
                  AND e.codigo_ca  = m.codigo_ca
                LIMIT 1) AS estoque_id
        FROM almoxarifado_movimentacao m
        WHERE m.id = ?
    ");
    $stmt->bind_param('i', $id_mov);
    $stmt->execute();
    $dados = $stmt->get_result()->fetch_assoc();

    if (!$dados) {
        header("Location: almoxarifado_historico.php?erro=nao_encontrado");
        exit;
    }

    $qtd_antiga = (int)$dados['quantidade'];
    $tipo       = $dados['tipo'];
    $estoque_id = (int)$dados['estoque_id'];
    $diferenca  = $nova_qtd - $qtd_antiga;

    if ($data_devolucao !== '') {
        $stmt_up = $conn->prepare("UPDATE almoxarifado_movimentacao SET quantidade = ?, observacao = ?, data_devolucao = ? WHERE id = ?");
        $stmt_up->bind_param('issi', $nova_qtd, $nova_obs, $data_devolucao, $id_mov);
    } else {
        $stmt_up = $conn->prepare("UPDATE almoxarifado_movimentacao SET quantidade = ?, observacao = ?, data_devolucao = NULL WHERE id = ?");
        $stmt_up->bind_param('isi', $nova_qtd, $nova_obs, $id_mov);
    }
    $stmt_up->execute();
    registrarLog($conn, 'EDITAR_MOVIMENTACAO', 'almoxarifado_movimentacao', "Movimentação #{$id_mov}: qtd {$qtd_antiga}→{$nova_qtd}");

    // Ajusta estoque apenas se houver diferença real
    if ($estoque_id > 0 && $diferenca !== 0) {
        // Saída: aumentar qtd = retirar mais do estoque
        // Entrada/Devolução: aumentar qtd = adicionar mais ao estoque
        $sql_stock = $tipo === 'Saida'
            ? "UPDATE almoxarifado_estoque SET quantidade = quantidade - ? WHERE id = ?"
            : "UPDATE almoxarifado_estoque SET quantidade = quantidade + ? WHERE id = ?";
        $stmt_stock = $conn->prepare($sql_stock);
        $stmt_stock->bind_param('ii', $diferenca, $estoque_id);
        $stmt_stock->execute();
    }

    header("Location: almoxarifado_historico.php?sucesso=editado");
    exit;
}

// ═══════════════════════════════════════════════════════
// DEVOLUÇÃO: marca a saída selecionada como devolvida
// e, se o destino for estoque, devolve a quantidade.
// ═══════════════════════════════════════════════════════
if ($acao === 'devolver') {
    $id_origem   = (int)($_POST['id_origem'] ?? 0);
    $produto_id  = (int)($_POST['produto_id'] ?? 0);
    $matricula   = sanitizeInput($_POST['matricula'] ?? '');
    $quantidade  = (int)($_POST['quantidade'] ?? 0);
    $tamanho     = sanitizeInput($_POST['tamanho'] ?? '');
    $codigo_ca   = sanitizeInput($_POST['codigo_ca'] ?? '');
    $observacao  = sanitizeInput($_POST['observacao'] ?? '');
    $destino     = sanitizeInput($_POST['destino'] ?? 'estoque');

    $data_devolucao_raw = $_POST['data_devolucao'] ?? '';
    try {
        $data_devolucao = !empty($data_devolucao_raw) ? validateDate($data_devolucao_raw) : date('Y-m-d');
    } catch (Exception $e) {
        $data_devolucao = date('Y-m-d');
    }

    if ($id_origem <= 0 || $produto_id <= 0 || $quantidade <= 0) {
        header("Location: almoxarifado_historico.php?erro=dados_invalidos");
        exit;
    }

    $obs_final = 'Devolvido (' . ucfirst($destino) . ') | ' . $observacao;
    $stmt_up = $conn->prepare("UPDATE almoxarifado_movimentacao SET data_devolucao = ?, observacao = ? WHERE id = ?");
    $stmt_up->bind_param('ssi', $data_devolucao, $obs_final, $id_origem);
    $stmt_up->execute();

    if ($stmt_up->affected_rows === 0) {
        $stmt_fallback = $conn->prepare("UPDATE almoxarifado_movimentacao SET data_devolucao = ?, observacao = ? WHERE usuario_matricula = ? AND produto_id = ? AND tamanho = ? AND tipo = 'Saida' AND data_devolucao IS NULL ORDER BY data_movimento DESC LIMIT 1");
        $stmt_fallback->bind_param('sisss', $data_devolucao, $obs_final, $matricula, $produto_id, $tamanho);
        $stmt_fallback->execute();
    }

    if ($destino === 'estoque') {
        $stmt_estoque = $conn->prepare("SELECT id, quantidade FROM almoxarifado_estoque WHERE produto_id = ? AND tamanho = ? AND codigo_ca = ? LIMIT 1");
        $stmt_estoque->bind_param("iss", $produto_id, $tamanho, $codigo_ca);
        $stmt_estoque->execute();
        $estoque = $stmt_estoque->get_result()->fetch_assoc();
        if ($estoque) {
            $stmt_stock = $conn->prepare("UPDATE almoxarifado_estoque SET quantidade = quantidade + ? WHERE id = ?");
            $stmt_stock->bind_param("ii", $quantidade, $estoque['id']);
            $stmt_stock->execute();
        }
    }

    registrarLog($conn, 'DEVOLUCAO', 'almoxarifado_movimentacao', "Movimentação #{$id_origem} marcada como devolvida para produto #{$produto_id}, destino: {$destino}");

    header("Location: almoxarifado_historico.php?sucesso=devolvido" . $filtrosUrl);
    exit;
}

// Se chegou aqui, ação inválida
header("Location: almoxarifado_historico.php?erro=acao_invalida");
exit;
