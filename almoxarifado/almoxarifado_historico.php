<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

// --- LÓGICA DE EXCLUSÃO ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_excluir'])) {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        exit('Token inválido');
    }

    $id_mov = (int)$_POST['id_movimentacao'];

    // EXCLUSÃO PURA: Removemos apenas o registro da movimentação.
    // O estoque permanece inalterado, pois a correção deve ser via Devolução.
    $stmt = $conn->prepare("DELETE FROM almoxarifado_movimentacao WHERE id = ?");
    $stmt->bind_param("i", $id_mov);

    if ($stmt->execute()) {
        header("Location: almoxarifado_historico.php?sucesso=excluido");
    } else {
        header("Location: almoxarifado_historico.php?erro=falha_exclusao");
    }
    exit;
}

// --- LÓGICA DE EDIÇÃO ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_editar'])) {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) { http_response_code(400); exit('Requisição inválida.'); }
    $id_mov = (int)($_POST['id_movimentacao'] ?? 0); $nova_qtd = (int)($_POST['quantidade'] ?? 0); $nova_obs = sanitizeInput($_POST['observacao'] ?? '');
    $stmt_antigo = $conn->prepare("SELECT m.*, (SELECT id FROM almoxarifado_estoque WHERE produto_id = m.produto_id AND tamanho = m.tamanho AND codigo_ca = m.codigo_ca LIMIT 1) as estoque_id FROM almoxarifado_movimentacao m WHERE m.id = ?");
    $stmt_antigo->bind_param('i', $id_mov); $stmt_antigo->execute(); $dados_antigos = $stmt_antigo->get_result()->fetch_assoc();
    if ($dados_antigos) {
        $qtd_antiga = (int)$dados_antigos['quantidade']; $tipo = $dados_antigos['tipo']; $estoque_id = (int)$dados_antigos['estoque_id']; $diferenca = $nova_qtd - $qtd_antiga;
        $stmt_up = $conn->prepare("UPDATE almoxarifado_movimentacao SET quantidade = ?, observacao = ? WHERE id = ?"); $stmt_up->bind_param('isi', $nova_qtd, $nova_obs, $id_mov);
        if ($stmt_up->execute()) {
            $stmt_stock = $conn->prepare($tipo === 'Saida' ? "UPDATE almoxarifado_estoque SET quantidade = quantidade - ? WHERE id = ?" : "UPDATE almoxarifado_estoque SET quantidade = quantidade + ? WHERE id = ?");
            $stmt_stock->bind_param('ii', $diferenca, $estoque_id); $stmt_stock->execute(); $sucesso_edit = true;
        }
    }
}

// --- FILTROS E BUSCA ---
function parseFiltroData($valor, $padrao) {
    if (empty($valor)) {
        return $padrao;
    }

    try {
        return validateDate($valor);
    } catch (Exception $e) {
        return $padrao;
    }
}

$data_inicio  = parseFiltroData($_GET['data_inicio'] ?? '', date('Y-m-01'));
$data_fim     = parseFiltroData($_GET['data_fim'] ?? '', date('Y-m-d'));
$matricula    = sanitizeInput($_GET['matricula'] ?? '');
$material     = sanitizeInput($_GET['material'] ?? '');
$colaborador  = sanitizeInput($_GET['colaborador'] ?? '');
$tipo_filtro  = sanitizeInput($_GET['tipo'] ?? '');
$setor_filtro = sanitizeInput($_GET['setor'] ?? '');
$status_filtro = sanitizeInput($_GET['status_conta'] ?? '');

$allowedTipos = ['Entrada', 'Saida', 'Devolucao'];
$allowedSetores = ['Almoxarifado', 'Segurança do Trabalho', 'Ferramentas'];
$allowedStatus = ['Ativo', 'Inativo'];

$whereClauses = ["DATE(m.data_movimento) BETWEEN ? AND ?"];
$params = 'ss';
$values = [$data_inicio, $data_fim];

if ($matricula !== '') {
    $whereClauses[] = 'm.usuario_matricula LIKE ?';
    $params .= 's';
    $values[] = "%$matricula%";
}

if ($material !== '') {
    $whereClauses[] = 'p.nome LIKE ?';
    $params .= 's';
    $values[] = "%$material%";
}

if ($colaborador !== '') {
    $whereClauses[] = 'u.nome_completo LIKE ?';
    $params .= 's';
    $values[] = "%$colaborador%";
}

if (in_array($tipo_filtro, $allowedTipos, true)) {
    $whereClauses[] = 'm.tipo = ?';
    $params .= 's';
    $values[] = $tipo_filtro;
}

if (in_array($setor_filtro, $allowedSetores, true)) {
    $whereClauses[] = 'p.local_setor = ?';
    $params .= 's';
    $values[] = $setor_filtro;
}

if (in_array($status_filtro, $allowedStatus, true)) {
    $whereClauses[] = 'u.status_conta = ?';
    $params .= 's';
    $values[] = $status_filtro;
}

$where = 'WHERE ' . implode(' AND ', $whereClauses);

$sql = "SELECT m.*, 
               p.nome as produto_nome, 
               p.local_setor, 
               u.status_conta, 
               u.nome_completo as colaborador_nome 
        FROM almoxarifado_movimentacao m 
        JOIN almoxarifado_produtos p ON m.produto_id = p.id 
        LEFT JOIN usuarios u ON (m.usuario_matricula COLLATE utf8mb4_unicode_ci = u.matricula COLLATE utf8mb4_unicode_ci) 
        $where 
        ORDER BY m.data_movimento DESC";

$stmt = $conn->prepare($sql);
if ($params !== '') {
    $stmt->bind_param($params, ...$values);
}
$stmt->execute();
$res = $stmt->get_result();

// Base da query com o JOIN para trazer o nome do colaborador
$where = "WHERE DATE(m.data_movimento) BETWEEN '$data_inicio' AND '$data_fim'";

if (!empty($matricula)) {
    $where .= " AND m.usuario_matricula LIKE '%$matricula%'";
}

if (!empty($material)) {
    // Escapa a string para evitar erro de SQL com aspas simples (ex: Luva d'água)
    $material_esc = $conn->real_escape_string($material);
    $where .= " AND p.nome LIKE '%$material_esc%'";
}

if (!empty($colaborador)) {
    $colab_esc = $conn->real_escape_string($colaborador);
    $where .= " AND u.nome_completo LIKE '%$colab_esc%'";
}

if (!empty($tipo_filtro)) {
    $where .= " AND m.tipo = '$tipo_filtro'";
}

// NOVO: Filtro por Setor
if (!empty($setor_filtro)) {
    $setor_esc = $conn->real_escape_string($setor_filtro);
    $where .= " AND p.local_setor = '$setor_esc'";
}

// Filtro por Status (Certifique-se que 'u' está no JOIN da query abaixo)
if ($status_filtro !== '') { // Verifica se não está vazio (considerando que '0' pode ser um valor)
    $status_esc = $conn->real_escape_string($status_filtro);
    $where .= " AND u.status_conta = '$status_esc'";
}

// Query corrigindo o conflito de COLLATION
$sql = "SELECT m.*, 
               p.nome as produto_nome, 
               p.local_setor,
               u.status_conta,
               u.nome_completo as colaborador_nome 
        FROM almoxarifado_movimentacao m
        JOIN almoxarifado_produtos p ON m.produto_id = p.id
        LEFT JOIN usuarios u ON (m.usuario_matricula COLLATE utf8mb4_unicode_ci = u.matricula COLLATE utf8mb4_unicode_ci)
        $where
        ORDER BY m.data_movimento DESC";

$res = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Histórico de Movimentações | SIGM</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    :root {
        --ore: #C8A96E; --ore-dk: #A07840; --ore-lt: rgba(200,169,110,0.1);
        --ink: #0D1117; --slate: #1A2233; --steel: #263248;
        --mist: #8899AA; --cloud: #CDD5E0; --white: #F0F4F8;
        --danger: #D94F4F; --success: #3DAB6A; --warning: #E8A838; --info: #4A90D9;
        --radius: 8px; --radius-lg: 12px;
    }
    body {
        font-family: 'Barlow', sans-serif;
        background: #111827; color: var(--cloud);
        min-height: 100vh; padding: 1.5rem; font-size: 14px;
    }
    body::before {
        content: ''; position: fixed; inset: 0;
        background-image:
            repeating-linear-gradient(0deg,transparent,transparent 39px,rgba(255,255,255,0.018) 39px,rgba(255,255,255,0.018) 40px),
            repeating-linear-gradient(90deg,transparent,transparent 39px,rgba(255,255,255,0.018) 39px,rgba(255,255,255,0.018) 40px);
        pointer-events: none; z-index: 0;
    }
    .wrap { position: relative; z-index: 1; max-width: 1300px; margin: 0 auto; }

    /* PAGE HEADER */
    .page-header {
        display: flex; align-items: center; justify-content: space-between;
        margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;
    }
    .page-title { font-family: 'Barlow Condensed',sans-serif; font-size: 1.5rem; font-weight: 700; color: var(--white); }
    .page-title span { color: var(--ore); }
    .page-sub { font-size: 0.72rem; color: var(--mist); margin-top: 2px; }

    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 8px 16px; border-radius: var(--radius);
        font-size: 0.75rem; font-weight: 600; letter-spacing: 0.06em;
        text-transform: uppercase; text-decoration: none; border: 1px solid;
        cursor: pointer; transition: all 0.15s; font-family: 'Barlow',sans-serif;
    }
    .btn-ghost { border-color: rgba(200,169,110,0.2); color: var(--mist); background: transparent; }
    .btn-ghost:hover { border-color: var(--ore); color: var(--ore); }
    .btn-success-outline { border-color: rgba(61,171,106,0.3); color: #6FD4A0; background: transparent; }
    .btn-success-outline:hover { background: rgba(61,171,106,0.1); }

    /* FILTER CARD */
    .filter-card {
        background: var(--slate);
        border: 1px solid rgba(200,169,110,0.1);
        border-radius: var(--radius-lg);
        padding: 1.1rem 1.25rem;
        margin-bottom: 1.25rem;
    }
    .filter-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(150px,1fr));
        gap: 10px;
        align-items: end;
    }
    .field { display: flex; flex-direction: column; gap: 4px; }
    .field label { font-size: 0.58rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--mist); }
    .field input, .field select {
        background: var(--steel); border: 1px solid rgba(200,169,110,0.15);
        border-radius: var(--radius); padding: 7px 10px;
        font-family: 'Barlow',sans-serif; font-size: 0.82rem;
        color: var(--white); outline: none; transition: border-color 0.15s; width: 100%;
    }
    .field input:focus, .field select:focus { border-color: var(--ore); }
    .field select option { background: var(--slate); }

    .btn-filter {
        padding: 7px 14px; background: var(--ore); border: none;
        border-radius: var(--radius); color: var(--ink);
        font-family: 'Barlow Condensed',sans-serif; font-size: 0.85rem; font-weight: 700;
        letter-spacing: 0.1em; text-transform: uppercase; cursor: pointer;
        transition: background 0.15s; display: inline-flex; align-items: center; gap: 5px; white-space: nowrap;
    }
    .btn-filter:hover { background: var(--ore-dk); }
    .btn-clear { padding: 7px 10px; background: transparent; border: 1px solid rgba(200,169,110,0.15); border-radius: var(--radius); color: var(--mist); font-size: 0.82rem; cursor: pointer; transition: all 0.15s; text-decoration: none; display: inline-flex; align-items: center; }
    .btn-clear:hover { border-color: var(--ore); color: var(--ore); }
    .filter-actions { display: flex; gap: 6px; align-items: center; }

    /* SUCCESS ALERT */
    .alert-success-bar {
        background: rgba(61,171,106,0.08);
        border: 1px solid rgba(61,171,106,0.25);
        border-radius: var(--radius);
        padding: 10px 14px; margin-bottom: 1rem;
        font-size: 0.8rem; color: #6FD4A0;
        display: flex; align-items: center; gap: 8px;
    }

    /* TABLE */
    .table-card {
        background: var(--slate);
        border: 1px solid rgba(200,169,110,0.1);
        border-radius: var(--radius-lg); overflow: hidden;
    }
    table { width: 100%; border-collapse: collapse; }
    thead th {
        padding: 11px 14px; font-size: 0.58rem; font-weight: 700;
        letter-spacing: 0.14em; text-transform: uppercase; color: var(--mist);
        background: rgba(200,169,110,0.04);
        border-bottom: 1px solid rgba(200,169,110,0.1); white-space: nowrap;
    }
    tbody tr { cursor: pointer; transition: background 0.15s; }
    tbody tr:hover td { background: rgba(200,169,110,0.04); }
    tbody td {
        padding: 10px 14px; border-bottom: 1px solid rgba(255,255,255,0.03);
        color: var(--cloud); vertical-align: middle; font-size: 0.8rem;
    }
    tbody tr:last-child td { border-bottom: none; }

    /* BADGE */
    .badge {
        display: inline-flex; align-items: center; gap: 4px;
        padding: 3px 9px; border-radius: 20px;
        font-size: 0.62rem; font-weight: 700; white-space: nowrap;
    }
    .badge.entrada  { background: rgba(61,171,106,0.15); color: #6FD4A0; border: 1px solid rgba(61,171,106,0.25); }
    .badge.saida    { background: rgba(74,144,217,0.15); color: #90C0F0; border: 1px solid rgba(74,144,217,0.25); }
    .badge.devolucao{ background: rgba(232,168,56,0.15); color: #F0C874; border: 1px solid rgba(232,168,56,0.25); }
    .badge.ativo    { background: rgba(61,171,106,0.1);  color: #6FD4A0; border: 1px solid rgba(61,171,106,0.2); font-size: 0.58rem; }
    .badge.inativo  { background: rgba(217,79,79,0.1);   color: #F4A0A0; border: 1px solid rgba(217,79,79,0.2);  font-size: 0.58rem; }
    .badge.neutro   { background: rgba(136,153,170,0.1); color: var(--mist); border: 1px solid rgba(136,153,170,0.2); font-size: 0.58rem; }

    /* EMPTY */
    .empty-state { padding: 3rem; text-align: center; color: var(--mist); }
    .empty-state i { font-size: 2.5rem; display: block; margin-bottom: 0.75rem; opacity: 0.25; }

    /* ── MODAL ── */
    .modal-overlay {
        position: fixed; inset: 0;
        background: rgba(0,0,0,0.75); backdrop-filter: blur(4px);
        z-index: 2000; display: none; align-items: center; justify-content: center;
        padding: 1rem;
    }
    .modal-overlay.active { display: flex; }
    .modal-box {
        background: var(--slate);
        border: 1px solid rgba(200,169,110,0.2);
        border-radius: var(--radius-lg);
        width: 100%; max-width: 520px;
        max-height: 90vh; overflow-y: auto;
    }
    .modal-box.warning-box { border-color: rgba(232,168,56,0.3); }
    .modal-head {
        display: flex; align-items: center; justify-content: space-between;
        padding: 1rem 1.25rem;
        border-bottom: 1px solid rgba(200,169,110,0.1);
        background: rgba(200,169,110,0.03);
        position: sticky; top: 0;
    }
    .modal-head.warn-head { background: rgba(232,168,56,0.06); border-bottom-color: rgba(232,168,56,0.15); }
    .modal-title { font-family: 'Barlow Condensed',sans-serif; font-size: 1rem; font-weight: 700; color: var(--white); display: flex; align-items: center; gap: 8px; }
    .modal-title.warn { color: #F0C874; }
    .modal-body { padding: 1.25rem; }
    .modal-footer-bar {
        display: flex; gap: 8px; padding: 1rem 1.25rem;
        border-top: 1px solid rgba(200,169,110,0.1);
        background: rgba(200,169,110,0.02);
    }
    .btn-close-modal { background: none; border: none; color: var(--mist); font-size: 1.1rem; cursor: pointer; transition: color 0.15s; }
    .btn-close-modal:hover { color: var(--white); }

    /* Modal fields */
    .mfield { display: flex; flex-direction: column; gap: 4px; margin-bottom: 1rem; }
    .mfield label { font-size: 0.6rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--mist); }
    .mfield input, .mfield select, .mfield textarea {
        background: var(--steel); border: 1px solid rgba(200,169,110,0.15); border-radius: var(--radius);
        padding: 8px 12px; font-family: 'Barlow',sans-serif; font-size: 0.85rem;
        color: var(--white); outline: none; transition: border-color 0.15s; width: 100%;
    }
    .mfield input:focus, .mfield select:focus, .mfield textarea:focus { border-color: var(--ore); }
    .mfield input[readonly] { color: var(--mist); cursor: not-allowed; }
    .mfield select option { background: var(--slate); }
    .mfield textarea { resize: vertical; min-height: 60px; line-height: 1.6; }
    .mgrid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }

    .info-strip {
        background: rgba(74,144,217,0.08); border: 1px solid rgba(74,144,217,0.2);
        border-radius: var(--radius); padding: 10px 14px; margin-bottom: 1rem;
        font-size: 0.78rem; line-height: 1.8; color: var(--cloud);
    }
    .info-strip strong { color: var(--white); }

    .devolver-strip {
        background: rgba(232,168,56,0.06); border-top: 1px solid rgba(232,168,56,0.15);
        padding: 1rem 1.25rem; margin: 0 -1.25rem -1.25rem; border-radius: 0 0 var(--radius-lg) var(--radius-lg);
        display: none;
    }

    .btn-warn { background: rgba(232,168,56,0.15); border: 1px solid rgba(232,168,56,0.3); color: #F0C874; border-radius: var(--radius); padding: 8px 16px; font-size: 0.78rem; font-weight: 600; letter-spacing: 0.06em; text-transform: uppercase; cursor: pointer; transition: all 0.15s; width: 100%; display: flex; align-items: center; justify-content: center; gap: 6px; font-family: 'Barlow',sans-serif; }
    .btn-warn:hover { background: rgba(232,168,56,0.25); }
    .btn-danger { background: rgba(217,79,79,0.1); border: 1px solid rgba(217,79,79,0.25); color: #F4A0A0; border-radius: var(--radius); padding: 8px 14px; font-size: 0.75rem; font-weight: 600; letter-spacing: 0.06em; text-transform: uppercase; cursor: pointer; transition: all 0.15s; display: flex; align-items: center; gap: 5px; font-family: 'Barlow',sans-serif; }
    .btn-danger:hover { background: rgba(217,79,79,0.2); }
    .btn-primary { background: var(--ore); border: 1px solid var(--ore); color: var(--ink); border-radius: var(--radius); padding: 8px 18px; font-size: 0.75rem; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; cursor: pointer; transition: all 0.15s; display: flex; align-items: center; gap: 5px; font-family: 'Barlow Condensed',sans-serif; }
    .btn-primary:hover { background: var(--ore-dk); }
    .btn-block { width: 100%; justify-content: center; padding: 10px; }

    @keyframes fadeUp { from{opacity:0;transform:translateY(8px);}to{opacity:1;transform:translateY(0);} }
    .table-card, .filter-card { animation: fadeUp 0.35s ease both; }
    </style>
</head>
<body>
<div class="wrap">

    <!-- PAGE HEADER -->
    <div class="page-header">
        <div>
            <div class="page-title"><i class="bi bi-clock-history" style="color:var(--ore);margin-right:8px;"></i>Histórico de <span>Movimentações</span></div>
            <div class="page-sub">Almoxarifado · Entradas, saídas e devoluções · Plus Mineral S.A.</div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <button onclick="exportarExcel()" class="btn btn-success-outline"><i class="bi bi-file-earmark-excel"></i> Exportar Excel</button>
            <a href="almoxarifado_dashboard.php" class="btn btn-ghost"><i class="bi bi-arrow-left"></i> Voltar</a>
        </div>
    </div>

    <?php if (!empty($sucesso_edit)): ?>
    <div class="alert-success-bar"><i class="bi bi-check-circle-fill"></i> Movimentação atualizada com sucesso.</div>
    <?php endif; ?>

    <!-- FILTROS -->
    <form method="GET">
        <div class="filter-card">
            <div class="filter-grid">
                <div class="field" style="grid-column:span 1;">
                    <label>Data Início</label>
                    <input type="date" name="data_inicio" value="<?= $data_inicio ?>">
                </div>
                <div class="field">
                    <label>Data Fim</label>
                    <input type="date" name="data_fim" value="<?= $data_fim ?>">
                </div>
                <div class="field" style="grid-column:span 2;">
                    <label>Colaborador</label>
                    <input type="text" name="colaborador" placeholder="Nome completo..." value="<?= htmlspecialchars($colaborador) ?>">
                </div>
                <div class="field">
                    <label>Matrícula</label>
                    <input type="text" name="matricula" placeholder="ID" value="<?= htmlspecialchars($matricula, ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="field">
                    <label>Status do Usuário</label>
                    <select name="status_conta">
                        <option value="">Todos</option>
                        <option value="Ativo" <?= $status_filtro=='Ativo'?'selected':'' ?>>Ativo</option>
                        <option value="Inativo" <?= $status_filtro=='Inativo'?'selected':'' ?>>Inativo</option>
                    </select>
                </div>
                <div class="field">
                    <label>Material / Produto</label>
                    <input type="text" name="material" placeholder="Nome do item..." value="<?= htmlspecialchars($material) ?>">
                </div>
                <div class="field">
                    <label>Setor</label>
                    <select name="setor">
                        <option value="">Todos</option>
                        <option value="Almoxarifado" <?= $setor_filtro=='Almoxarifado'?'selected':'' ?>>Almoxarifado</option>
                        <option value="Segurança do Trabalho" <?= $setor_filtro=='Segurança do Trabalho'?'selected':'' ?>>Seg. do Trabalho</option>
                        <option value="Ferramentas" <?= $setor_filtro=='Ferramentas'?'selected':'' ?>>Ferramentas</option>
                    </select>
                </div>
                <div class="field">
                    <label>Tipo</label>
                    <select name="tipo">
                        <option value="">Todas</option>
                        <option value="Entrada" <?= $tipo_filtro=='Entrada'?'selected':'' ?>>Entrada</option>
                        <option value="Saida" <?= $tipo_filtro=='Saida'?'selected':'' ?>>Saída</option>
                        <option value="Devolucao" <?= $tipo_filtro=='Devolucao'?'selected':'' ?>>Devolução</option>
                    </select>
                </div>
                <div class="field">
                    <label>&nbsp;</label>
                    <div class="filter-actions">
                        <button type="submit" class="btn-filter"><i class="bi bi-funnel"></i> Filtrar</button>
                        <a href="almoxarifado_historico.php" class="btn-clear" title="Limpar filtros"><i class="bi bi-arrow-counterclockwise"></i></a>
                    </div>
                </div>
            </div>
        </div>
    </form>

    <!-- TABLE -->
    <div class="table-card">
        <div style="overflow-x:auto;">
            <table id="tabela-historico">
                <thead>
                    <tr>
                        <th>Data / Hora</th>
                        <th>Tipo</th>
                        <th>Material</th>
                        <th>Tam / CA</th>
                        <th>Qtd</th>
                        <th>Matrícula</th>
                        <th>Colaborador</th>
                        <th>Status</th>
                        <th>Observação</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $count = 0;
                while($row = $res->fetch_assoc()):
                    $count++;
                    $tipo_lower = strtolower($row['tipo']);
                    $tipo_display = $row['tipo'] === 'Saida' ? 'Saída' : ($row['tipo'] === 'Devolucao' ? 'Devolução' : $row['tipo']);
                    $status = strtolower($row['status_conta'] ?? '');
                ?>
                <tr onclick='abrirModalEditar(<?= json_encode($row) ?>)'>
                    <td style="color:var(--white);font-weight:500;white-space:nowrap;">
                        <?= date('d/m/Y', strtotime($row['data_movimento'])) ?>
                        <span style="color:var(--mist);font-size:0.72rem;display:block;"><?= date('H:i', strtotime($row['data_movimento'])) ?></span>
                    </td>
                    <td><span class="badge <?= $tipo_lower ?>"><?= $tipo_display ?></span></td>
                    <td style="font-weight:600;color:var(--white);"><?= htmlspecialchars($row['produto_nome']) ?></td>
                    <td style="color:var(--mist);font-size:0.78rem;"><?= htmlspecialchars($row['tamanho']) ?> / <?= htmlspecialchars($row['codigo_ca']) ?></td>
                    <td style="font-family:'Barlow Condensed',sans-serif;font-size:1.1rem;font-weight:700;color:var(--white);"><?= $row['quantidade'] ?></td>
                    <td style="font-size:0.75rem;color:var(--mist);"><?= $row['usuario_matricula'] ?: '—' ?></td>
                    <td style="font-size:0.78rem;"><?= htmlspecialchars($row['colaborador_nome'] ?? 'Não identificado') ?></td>
                    <td>
                        <?php if($status === 'ativo'): ?>
                        <span class="badge ativo">Ativo</span>
                        <?php elseif($status === 'inativo'): ?>
                        <span class="badge inativo">Inativo</span>
                        <?php else: ?>
                        <span class="badge neutro">—</span>
                        <?php endif; ?>
                    </td>
                    <td style="color:var(--mist);font-size:0.75rem;max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= htmlspecialchars($row['observacao'] ?? '') ?></td>
                </tr>
                <?php endwhile; ?>
                <?php if($count === 0): ?>
                <tr><td colspan="9">
                    <div class="empty-state">
                        <i class="bi bi-inbox"></i>
                        Nenhuma movimentação encontrada para os filtros aplicados.
                    </div>
                </td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div style="text-align:center;padding:1.5rem 0 0.5rem;font-size:0.65rem;color:rgba(136,153,170,0.3);letter-spacing:0.1em;">
        &copy; 2026 SIGM v2.0 · Plus Mineral S.A.
    </div>
</div>

<!-- ── MODAL EDITAR ── -->
<div id="modalEditar" class="modal-overlay" onclick="if(event.target===this)fecharModal('modalEditar')">
    <div class="modal-box">
        <div class="modal-head">
            <div class="modal-title"><i class="bi bi-pencil-square" style="color:var(--ore);"></i> Detalhes da Movimentação</div>
            <button class="btn-close-modal" onclick="fecharModal('modalEditar')"><i class="bi bi-x-lg"></i></button>
        </div>
        <form method="POST">
            <input type="hidden" name="id_movimentacao" id="edit_id">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <div class="modal-body">
                <div class="mfield">
                    <label>Produto</label>
                    <input type="text" id="edit_prod_nome" readonly>
                </div>
                <div class="mgrid">
                    <div class="mfield">
                        <label>Quantidade</label>
                        <input type="number" name="quantidade" id="edit_qtd" required>
                    </div>
                    <div class="mfield">
                        <label>Matrícula</label>
                        <input type="text" id="edit_mat" readonly>
                    </div>
                </div>
                <div class="mfield">
                    <label>Observação</label>
                    <textarea name="observacao" id="edit_obs" rows="2"></textarea>
                </div>
                <!-- Botão devolução (aparece só em Saída) -->
                <div id="btn_container_devolucao" style="display:none;">
                    <button type="button" class="btn-warn" onclick="iniciarDevolucao()">
                        <i class="bi bi-arrow-return-left"></i> Devolver este Item
                    </button>
                </div>
            </div>
            <div class="modal-footer-bar">
                <button type="submit" name="acao_excluir" class="btn-danger"
                    onclick="return confirm('Excluir esta movimentação? O estoque será ajustado automaticamente.')">
                    <i class="bi bi-trash"></i> Excluir
                </button>
                <button type="submit" name="acao_editar" class="btn-primary" style="margin-left:auto;">
                    Salvar Alterações
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ── MODAL DEVOLUÇÃO ── -->
<div id="modalDevolucao" class="modal-overlay" onclick="if(event.target===this)fecharModal('modalDevolucao')">
    <div class="modal-box warning-box">
        <div class="modal-head warn-head">
            <div class="modal-title warn"><i class="bi bi-arrow-return-left"></i> Registrar Devolução</div>
            <button class="btn-close-modal" onclick="fecharModal('modalDevolucao')"><i class="bi bi-x-lg"></i></button>
        </div>
        <form action="almoxarifado_movimentar.php" method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="redirect_url" value="<?= htmlspecialchars($_SERVER['PHP_SELF'] . '?' . $_SERVER['QUERY_STRING'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="produto_id"  id="dev_prod_id">
            <input type="hidden" name="id_origem"   id="dev_id_origem">
            <input type="hidden" name="tipo" value="Devolucao">
            <input type="hidden" name="matricula"   id="dev_hidden_mat">
            <div class="modal-body">
                <div class="info-strip">
                    <strong>Item:</strong> <span id="dev_display_nome"></span><br>
                    <strong>Matrícula:</strong> <span id="dev_display_mat"></span><br>
                    <strong>Colaborador:</strong> <span id="dev_display_colaborador"></span>
                </div>
                <div class="mgrid">
                    <div class="mfield">
                        <label>Data do Retorno</label>
                        <input type="date" name="data_devolucao" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="mfield">
                        <label>Destino</label>
                        <select name="destino" required>
                            <option value="estoque">Estoque (Disponível)</option>
                            <option value="manutencao">Manutenção</option>
                            <option value="descarte">Descarte</option>
                        </select>
                    </div>
                </div>
                <div class="mgrid">
                    <div class="mfield">
                        <label>Tamanho / Modelo</label>
                        <input type="text" name="tamanho" id="dev_tamanho" readonly>
                    </div>
                    <div class="mfield">
                        <label>Quantidade</label>
                        <input type="number" name="quantidade" id="dev_qtd" min="1" required>
                    </div>
                </div>
                <div class="mfield">
                    <label>CA / Patrimônio</label>
                    <input type="text" name="codigo_ca" id="dev_ca" readonly>
                </div>
                <div class="mfield">
                    <label>Observação da Devolução</label>
                    <textarea name="observacao" rows="2" placeholder="Ex: Devolvido por fim de contrato"></textarea>
                </div>
            </div>
            <div class="modal-footer-bar">
                <button type="submit" class="btn-warn btn-block">
                    <i class="bi bi-arrow-repeat"></i> Finalizar Retorno
                </button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
<script>
// EXPORT
function exportarExcel() {
    const tabela = document.getElementById('tabela-historico').cloneNode(true);
    const wb = XLSX.utils.table_to_book(tabela, { sheet: "Histórico Almoxarifado" });
    XLSX.writeFile(wb, "historico_almoxarifado_" + new Date().toISOString().slice(0,10) + ".xlsx");
}

// MODALS
function abrirModal(id) { document.getElementById(id).classList.add('active'); document.body.style.overflow = 'hidden'; }
function fecharModal(id) { document.getElementById(id).classList.remove('active'); document.body.style.overflow = ''; }

let dadosAtuaisModal = null;

function abrirModalEditar(dados) {
    dadosAtuaisModal = dados;
    document.getElementById('edit_id').value = dados.id;
    document.getElementById('edit_prod_nome').value = dados.produto_nome;
    document.getElementById('edit_qtd').value = dados.quantidade;
    document.getElementById('edit_mat').value = dados.usuario_matricula;
    document.getElementById('edit_obs').value = dados.observacao || '';

    const btnDev = document.getElementById('btn_container_devolucao');
    btnDev.style.display = dados.tipo === 'Saida' ? 'block' : 'none';
    abrirModal('modalEditar');
}

function iniciarDevolucao() {
    fecharModal('modalEditar');
    document.getElementById('dev_id_origem').value   = dadosAtuaisModal.id;
    document.getElementById('dev_prod_id').value     = dadosAtuaisModal.produto_id;
    document.getElementById('dev_hidden_mat').value  = dadosAtuaisModal.usuario_matricula;
    document.getElementById('dev_display_nome').innerText        = dadosAtuaisModal.produto_nome;
    document.getElementById('dev_display_mat').innerText         = dadosAtuaisModal.usuario_matricula;
    document.getElementById('dev_display_colaborador').innerText = dadosAtuaisModal.colaborador_nome || 'Não informado';
    document.getElementById('dev_tamanho').value = dadosAtuaisModal.tamanho;
    document.getElementById('dev_ca').value      = dadosAtuaisModal.codigo_ca;
    document.getElementById('dev_qtd').value     = dadosAtuaisModal.quantidade;
    document.getElementById('dev_qtd').max       = dadosAtuaisModal.quantidade;
    abrirModal('modalDevolucao');
}

document.addEventListener('keydown', e => { if(e.key === 'Escape') { fecharModal('modalEditar'); fecharModal('modalDevolucao'); } });
</script>
</body>
</html>