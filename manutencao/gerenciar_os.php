<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

function parseTempoEstimado($tempo) {
    if (empty($tempo)) return 0;
    $tempo = strtolower(trim($tempo));
    $hours = 0;
    $minutes = 0;
    if (preg_match('/(\d+)\s*h/', $tempo, $m)) {
        $hours = (int)$m[1];
    }
    if (preg_match('/(\d+)\s*m/', $tempo, $m)) {
        $minutes = (int)$m[1];
    }
    if ($hours === 0 && preg_match('/^(\d+)\s*$/', $tempo, $m)) {
        $minutes = (int)$m[1];
    }
    return $hours * 60 + $minutes;
}

$id_logado = $_SESSION['usuario_id'] ?? null;
if (!$id_logado) die("Sessão expirada.");

$res_tecnico = $conn->query("SELECT nome_completo FROM usuarios WHERE id = $id_logado");
$nome_tecnico_logado = $res_tecnico->fetch_assoc()['nome_completo'] ?? 'Técnico';

$res_colaboradores = $conn->query("SELECT id, nome_completo FROM usuarios WHERE status_conta = 'Ativo' ORDER BY nome_completo ASC");
$colaboradores = [];
while ($colab = $res_colaboradores->fetch_assoc()) $colaboradores[] = $colab;

$sql_ss = "SELECT s.*, u.nome_completo as solicitante 
           FROM manutencao_solicitacoes s
           JOIN usuarios u ON (s.matricula_solicitante COLLATE utf8mb4_general_ci) = (u.matricula COLLATE utf8mb4_general_ci)
           WHERE s.status = 'Pendente' 
           ORDER BY s.data_solicitacao DESC";
$res_ss = $conn->query($sql_ss);

$counts = $conn->query("SELECT status, COUNT(*) as total FROM manutencao_ordens_servico GROUP BY status")->fetch_all(MYSQLI_ASSOC);
$status_map = array_column($counts, 'total', 'status');

$sql_monitor = "SELECT os.*, s.prioridade, s.numero_controle 
                FROM manutencao_ordens_servico os
                JOIN manutencao_solicitacoes s ON os.solicitacao_id = s.id
                ORDER BY os.data_inicio DESC";
$res_monitor = $conn->query($sql_monitor);

// preparar arrays de métricas por OS (tempo real, materiais, fotos, soma de salários)
$monitor_rows = $res_monitor ? $res_monitor->fetch_all(MYSQLI_ASSOC) : [];
$metrics_by_os = [];
if (!empty($monitor_rows)) {
    $os_ids = array_column($monitor_rows, 'id');
    $os_ids = array_map('intval', $os_ids);
    $os_ids_list = implode(',', $os_ids);

    $possiblePriceCols = ['preco','valor_unitario','valor_estimado','valor','preco_unitario','valor_unit','preco_medio'];
    $price_col = null;
    $colRes = $conn->query("SHOW COLUMNS FROM almoxarifado_produtos");
    if ($colRes) {
        while ($c = $colRes->fetch_assoc()) {
            if (in_array($c['Field'], $possiblePriceCols)) { $price_col = $c['Field']; break; }
        }
    }

    $material_select = '0 AS material_cost';
    $join_prod = '';
    if ($price_col) {
        $material_select = "SUM(m.quantidade * COALESCE(p.{$price_col},0)) AS material_cost";
        $join_prod = "LEFT JOIN almoxarifado_produtos p ON m.produto_id = p.id";
    }

    $sql_metrics = "SELECT os.id,
                           os.tempo_estimado,
                           COUNT(DISTINCT m.id) AS material_count,
                           COUNT(DISTINCT f.id) AS photo_count,
                           COUNT(DISTINCT e.usuario_id) AS team_member_count,
                           SUM(TIMESTAMPDIFF(MINUTE, t.data_inicio, t.data_fim)) AS real_minutes,
                           " . $material_select . "
                    FROM manutencao_ordens_servico os
                    LEFT JOIN manutencao_os_materiais m ON m.os_id = os.id
                    " . $join_prod . "
                    LEFT JOIN manutencao_os_fotos f ON f.os_id = os.id
                    LEFT JOIN manutencao_os_equipe e ON e.os_id = os.id
                    LEFT JOIN manutencao_os_checklist_tempos t ON t.os_id = os.id
                    WHERE os.id IN ($os_ids_list)
                    GROUP BY os.id";
    $res_metrics = $conn->query($sql_metrics);
    if ($res_metrics) {
        while ($m = $res_metrics->fetch_assoc()) {
            $metrics_by_os[(int)$m['id']] = $m;
        }
    }

    $res_salaries = $conn->query("SELECT e.os_id, SUM(COALESCE(u.salario,0)) AS sum_salario FROM manutencao_os_equipe e JOIN usuarios u ON e.usuario_id = u.id WHERE e.os_id IN ($os_ids_list) GROUP BY e.os_id");
    if ($res_salaries) {
        while ($r = $res_salaries->fetch_assoc()) {
            $oid = (int)$r['os_id'];
            if (!isset($metrics_by_os[$oid])) $metrics_by_os[$oid] = ['tempo_estimado'=>null,'material_count'=>0,'photo_count'=>0,'team_member_count'=>0,'real_minutes'=>0,'material_cost'=>0];
            $metrics_by_os[$oid]['sum_salario'] = (float)$r['sum_salario'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gerenciamento de OS | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
    
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        :root {
            --ore:         #C8A96E; --ore-dk:  #A07840; --ore-lt: rgba(200,169,110,0.12);
            --ink:         #0D1117; --slate:   #1A2233; --steel:  #263248; --steel-lt: #2e3d56;
            --mist:        #8899AA; --cloud:   #CDD5E0; --white:  #F0F4F8;
            --border:      rgba(200,169,110,0.15); --border-soft: rgba(255,255,255,0.05);
            --success-bg:  rgba(78,158,110,0.10);  --warn-bg: rgba(200,145,62,0.12);
            --danger-bg:   rgba(217,79,79,0.10);
        }
        html { scroll-behavior: smooth; }
        body { font-family:'Barlow',sans-serif; background:var(--ink); color:var(--cloud); min-height:100vh; }
        body::before {
            content:''; position:fixed; inset:0;
            background-image:
                repeating-linear-gradient(0deg,transparent,transparent 59px,rgba(255,255,255,0.018) 59px,rgba(255,255,255,0.018) 60px),
                repeating-linear-gradient(90deg,transparent,transparent 59px,rgba(255,255,255,0.018) 59px,rgba(255,255,255,0.018) 60px);
            pointer-events:none; z-index:0;
        }

        /* TOPBAR */
        .topbar { position:sticky;top:0;z-index:200;background:var(--slate);border-bottom:1px solid var(--border);padding:0 1.5rem;height:60px;display:flex;align-items:center;justify-content:space-between; }
        .topbar-brand { display:flex;align-items:center;gap:.75rem; }
        .topbar-brand .sigm { font-family:'Barlow Condensed',sans-serif;font-size:1.6rem;font-weight:700;color:var(--ore); }
        .topbar-brand .divider-v { width:1px;height:24px;background:var(--border); }
        .topbar-brand .module-name { font-family:'Barlow Condensed',sans-serif;font-size:.8rem;font-weight:600;letter-spacing:.18em;text-transform:uppercase;color:var(--mist); }
        .topbar-nav { display:flex;align-items:center;gap:.5rem; }
        .btn-nav { display:inline-flex;align-items:center;gap:.4rem;padding:.4rem .9rem;font-family:'Barlow Condensed',sans-serif;font-size:.82rem;font-weight:600;letter-spacing:.1em;text-transform:uppercase;text-decoration:none;border-radius:4px;border:1px solid transparent;transition:all .2s;cursor:pointer;background:transparent; }
        .btn-nav-ghost { color:var(--mist);border-color:var(--border-soft); }
        .btn-nav-ghost:hover { color:var(--white);border-color:var(--border);background:rgba(255,255,255,.04); }
        .btn-nav-ore { color:var(--ink);background:var(--ore);border-color:var(--ore); }
        .btn-nav-ore:hover { background:var(--ore-dk);color:var(--ink); }

        /* LAYOUT */
        .page-wrap { position:relative;z-index:1;display:grid;grid-template-columns:320px 1fr;height:calc(100vh - 60px); }
        .sidebar { background:var(--slate);border-right:1px solid var(--border);display:flex;flex-direction:column;overflow:hidden; }
        .sidebar-header { padding:1rem 1.25rem;border-bottom:1px solid var(--border-soft); }
        .sidebar-header-title { font-family:'Barlow Condensed',sans-serif;font-size:.78rem;font-weight:600;letter-spacing:.18em;text-transform:uppercase;color:var(--mist);display:flex;align-items:center;gap:.5rem; }
        .sidebar-list { overflow-y:auto;flex:1; }

        /* SS CARDS */
        .ss-card { border-bottom:1px solid var(--border-soft);padding:.9rem 1.1rem;cursor:pointer;transition:background .15s;border-left:3px solid transparent; }
        .ss-card:hover { background:rgba(255,255,255,.03); }
        .ss-card.urgente { border-left-color:#f09090;animation:urgentPulse 2s infinite; }
        .ss-card.alta    { border-left-color:var(--ore); }
        .ss-card.media   { border-left-color:#8eb0f0; }
        .ss-card.baixa   { border-left-color:#7ecf9a; }
        @keyframes urgentPulse { 0%,100%{opacity:1}50%{opacity:.85} }

        .ss-control { font-family:'Barlow Condensed',sans-serif;font-size:1rem;font-weight:700;color:var(--white);letter-spacing:.04em; }
        .ss-desc { font-size:.78rem;color:var(--mist);margin:.25rem 0 .5rem;line-height:1.4; }
        .ss-meta { display:flex;align-items:center;justify-content:space-between;gap:.5rem; }

        .priority-pill { font-family:'Barlow Condensed',sans-serif;font-size:.65rem;font-weight:700;letter-spacing:.1em;text-transform:uppercase;padding:.15rem .55rem;border-radius:20px; }
        .p-urgente { background:rgba(217,79,79,.15);border:1px solid rgba(217,79,79,.35);color:#f09090; }
        .p-alta    { background:var(--ore-lt);border:1px solid var(--border);color:var(--ore); }
        .p-media   { background:rgba(99,140,230,.1);border:1px solid rgba(99,140,230,.3);color:#8eb0f0; }
        .p-baixa   { background:rgba(78,158,110,.1);border:1px solid rgba(78,158,110,.3);color:#7ecf9a; }

        .ss-date { font-size:.7rem;color:var(--mist); }
        .btn-open-os { width:100%;margin-top:.6rem;padding:.4rem;font-family:'Barlow Condensed',sans-serif;font-size:.75rem;font-weight:700;letter-spacing:.1em;text-transform:uppercase;background:var(--ore-lt);border:1px solid var(--border);color:var(--ore);border-radius:3px;cursor:pointer;transition:all .2s; }
        .btn-open-os:hover { background:var(--ore);color:var(--ink); }

        /* MAIN */
        .main-panel { overflow-y:auto;padding:1.5rem;display:flex;flex-direction:column;gap:1.5rem; }

        /* PAGE HEADER */
        .page-header { padding-bottom:1.25rem;border-bottom:1px solid var(--border); }
        .page-header h1 { font-family:'Barlow Condensed',sans-serif;font-size:1.75rem;font-weight:700;color:var(--white);letter-spacing:-.01em;line-height:1; }
        .page-header p { font-size:.82rem;color:var(--mist);margin-top:.3rem; }
        .ore-rule { width:36px;height:2px;background:var(--ore);margin:.5rem 0; }

        /* STAT CARDS */
        .stats-grid { display:grid;grid-template-columns:repeat(4,1fr);gap:.75rem; }
        .stat-card { background:var(--slate);border:1px solid var(--border);border-radius:5px;padding:1rem 1.1rem;display:flex;align-items:center;justify-content:space-between; }
        .stat-label { font-size:.65rem;font-weight:600;letter-spacing:.15em;text-transform:uppercase;color:var(--mist);margin-bottom:.3rem; }
        .stat-val { font-family:'Barlow Condensed',sans-serif;font-size:1.8rem;font-weight:700;letter-spacing:-.01em;line-height:1; }
        .stat-icon { font-size:1.6rem;opacity:.15; }
        .s-blue .stat-val,.s-blue .stat-icon { color:#638ce6; }
        .s-warn .stat-val,.s-warn .stat-icon { color:var(--ore); }
        .s-danger .stat-val,.s-danger .stat-icon { color:#f09090; }
        .s-ok .stat-val,.s-ok .stat-icon { color:#7ecf9a; }

        /* PANEL TABLE */
        .panel { background:var(--slate);border:1px solid var(--border);border-radius:5px;overflow:hidden; }
        .panel-header { padding:.85rem 1.25rem;border-bottom:1px solid var(--border-soft);font-family:'Barlow Condensed',sans-serif;font-size:.78rem;font-weight:600;letter-spacing:.18em;text-transform:uppercase;color:var(--mist);display:flex;align-items:center;gap:.5rem; }

        table { width:100%;border-collapse:collapse;font-size:.86rem; }
        thead th { padding:.65rem 1rem;font-family:'Barlow Condensed',sans-serif;font-size:.68rem;font-weight:600;letter-spacing:.14em;text-transform:uppercase;color:var(--mist);background:var(--steel);border-bottom:1px solid var(--border);white-space:nowrap; }
        tbody tr { border-bottom:1px solid var(--border-soft);transition:background .15s;cursor:pointer; }
        tbody tr:hover { background:rgba(255,255,255,.03); }
        tbody td { padding:.7rem 1rem;color:var(--cloud);vertical-align:middle; }
        .os-num { font-family:'Barlow Condensed',sans-serif;font-size:1rem;font-weight:700;color:var(--ore); }

        .status-pill { font-family:'Barlow Condensed',sans-serif;font-size:.68rem;font-weight:700;letter-spacing:.1em;text-transform:uppercase;padding:.18rem .6rem;border-radius:20px; }
        .st-aberta   { background:rgba(99,140,230,.1);border:1px solid rgba(99,140,230,.3);color:#8eb0f0; }
        .st-execucao { background:var(--ore-lt);border:1px solid var(--border);color:var(--ore); }
        .st-peca     { background:rgba(217,79,79,.1);border:1px solid rgba(217,79,79,.3);color:#f09090; }
        .st-concluida{ background:rgba(78,158,110,.1);border:1px solid rgba(78,158,110,.3);color:#7ecf9a; }
        .st-cancelada{ background:rgba(136,153,170,.1);border:1px solid rgba(136,153,170,.3);color:var(--mist); }

        .action-btn { background:var(--steel);border:1px solid var(--border-soft);color:var(--mist);border-radius:3px;padding:.25rem .55rem;cursor:pointer;font-size:.85rem;transition:all .15s; }
        .action-btn:hover { background:var(--steel-lt);color:var(--white);border-color:var(--border); }

        /* AVISO COMPRA */
        .buy-alert { background:rgba(200,145,62,.08);border:1px solid rgba(200,145,62,.25);border-left:3px solid var(--ore);border-radius:4px;padding:.75rem 1rem;font-size:.82rem;color:var(--cloud);display:flex;align-items:center;justify-content:space-between;gap:1rem; }

        /* === MODAL OS === */
        .modal-overlay { display:none;position:fixed;inset:0;background:rgba(0,0,0,.7);z-index:1000;overflow-y:auto;padding:2rem 1rem; }
        .modal-box { background:var(--slate);border:1px solid var(--border);border-radius:6px;max-width:860px;margin:0 auto;overflow:hidden; }
        .modal-head { background:var(--steel);border-bottom:1px solid var(--border-soft);padding:1rem 1.25rem;display:flex;align-items:center;justify-content:space-between; }
        .modal-title { font-family:'Barlow Condensed',sans-serif;font-size:1rem;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:var(--white); }
        .modal-close { background:transparent;border:none;color:var(--mist);cursor:pointer;font-size:1.1rem;transition:color .15s; }
        .modal-close:hover { color:var(--white); }
        .modal-body { padding:1.5rem; }

        /* FORM INSIDE MODAL */
        .form-grid-2   { display:grid;grid-template-columns:1fr 1fr;gap:1rem; }
        .form-grid-3   { display:grid;grid-template-columns:1fr 1fr 1fr;gap:1rem; }
        .form-grid-4   { display:grid;grid-template-columns:repeat(4,1fr);gap:1rem; }
        .field { display:flex;flex-direction:column;gap:.35rem; }
        .field label { font-size:.68rem;font-weight:600;letter-spacing:.12em;text-transform:uppercase;color:var(--mist); }
        .input-wrap { display:flex;align-items:center;background:var(--steel);border:1px solid var(--border);border-radius:4px;overflow:hidden;transition:border-color .2s; }
        .input-wrap:focus-within { border-color:var(--ore); }
        .input-icon { padding:0 .7rem;color:var(--mist);font-size:.9rem;flex-shrink:0; }
        .input-wrap input,.input-wrap select,.input-wrap textarea {
            flex:1;background:transparent;border:none;outline:none;
            padding:.6rem .75rem .6rem 0;font-family:'Barlow',sans-serif;font-size:.88rem;color:var(--white);-webkit-appearance:none;
        }
        .input-wrap textarea { resize:vertical;min-height:70px;padding-top:.6rem;line-height:1.5; }
        .input-wrap input::placeholder,.input-wrap textarea::placeholder { color:rgba(136,153,170,.45); }
        .input-wrap select option { background:var(--slate); }
        .input-wrap input[readonly] { color:var(--mist); }

        .form-section-title { font-family:'Barlow Condensed',sans-serif;font-size:.72rem;font-weight:600;letter-spacing:.18em;text-transform:uppercase;color:var(--ore);margin-bottom:.75rem;padding-bottom:.4rem;border-bottom:1px solid var(--border-soft); }

        /* Equipe tags */
        .team-tag { background:var(--steel);border:1px solid var(--border-soft);border-radius:3px;padding:.2rem .65rem;font-size:.78rem;display:inline-flex;align-items:center;gap:.5rem;color:var(--cloud); }
        .team-tag-remove { cursor:pointer;color:#f09090;transition:opacity .15s;border:none;background:none;font-size:.75rem;padding:0; }
        .team-tag-remove:hover { opacity:.7; }

        /* Tarefas */
        .tarefa-row { display:grid;grid-template-columns:1fr 120px 40px;gap:.5rem;align-items:center;margin-bottom:.5rem; }

        /* Materiais */
        .material-search-wrap { position:relative; }
        .material-dropdown { position:absolute;top:100%;left:0;right:0;background:var(--slate);border:1px solid var(--border);border-radius:4px;z-index:100;max-height:200px;overflow-y:auto;display:none; }
        .material-item { padding:.6rem 1rem;font-size:.83rem;cursor:pointer;border-bottom:1px solid var(--border-soft);transition:background .12s; }
        .material-item:hover { background:rgba(255,255,255,.04); }
        .material-item-name { font-weight:600;color:var(--white); }
        .material-item-meta { font-size:.72rem;color:var(--mist);margin-top:.1rem; }
        .material-item-stock { float:right;font-family:'Barlow Condensed',sans-serif;font-size:.85rem;font-weight:700;color:var(--ore); }

        .mat-table { width:100%;border-collapse:collapse;margin-top:.75rem;font-size:.83rem; }
        .mat-table th { font-size:.65rem;font-weight:600;letter-spacing:.12em;text-transform:uppercase;color:var(--mist);background:var(--steel);padding:.5rem .75rem;border-bottom:1px solid var(--border-soft); }
        .mat-table td { padding:.5rem .75rem;border-bottom:1px solid var(--border-soft);color:var(--cloud);vertical-align:middle; }
        .mat-table input { background:var(--steel);border:1px solid var(--border);border-radius:3px;color:var(--white);padding:.3rem .5rem;width:70px;text-align:center;outline:none;font-family:'Barlow',sans-serif; }
        .mat-table input:focus { border-color:var(--ore); }

        /* Modal status */
        .status-modal-overlay { display:none;position:fixed;inset:0;background:rgba(0,0,0,.75);z-index:1100;display:none;align-items:center;justify-content:center; }
        .status-modal-box { background:var(--slate);border:1px solid var(--border);border-radius:6px;padding:1.5rem;width:100%;max-width:360px; }
        .status-modal-title { font-family:'Barlow Condensed',sans-serif;font-size:1rem;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:var(--white);margin-bottom:1.25rem; }

        /* SELECT2 override */
        .select2-container--default .select2-selection--single { background:var(--steel) !important;border:1px solid var(--border) !important;border-radius:4px !important;height:38px !important;display:flex;align-items:center; }
        .select2-container--default .select2-selection--single .select2-selection__rendered { color:var(--white) !important;line-height:1 !important;padding-left:.5rem !important; }
        .select2-container--default .select2-selection--single .select2-selection__arrow { top:50% !important;transform:translateY(-50%) !important; }
        .select2-dropdown { background:var(--slate) !important;border:1px solid var(--border) !important; }
        .select2-container--default .select2-results__option { color:var(--cloud) !important;font-size:.88rem; }
        .select2-container--default .select2-results__option--highlighted { background:var(--steel-lt) !important;color:var(--white) !important; }
        .select2-search--dropdown .select2-search__field { background:var(--steel) !important;border-color:var(--border) !important;color:var(--white) !important; }

        /* submit */
        .submit-row { display:flex;gap:.75rem;margin-top:1.25rem; }
        .btn-submit { flex:1;padding:.75rem;font-family:'Barlow Condensed',sans-serif;font-size:.95rem;font-weight:700;letter-spacing:.12em;text-transform:uppercase;background:var(--ore);color:var(--ink);border:none;border-radius:4px;cursor:pointer;transition:background .2s; }
        .btn-submit:hover { background:var(--ore-dk); }
        .btn-cancel { padding:.75rem 1.25rem;font-family:'Barlow Condensed',sans-serif;font-size:.85rem;font-weight:600;letter-spacing:.1em;text-transform:uppercase;background:transparent;color:var(--mist);border:1px solid var(--border-soft);border-radius:4px;cursor:pointer;transition:all .2s; }
        .btn-cancel:hover { background:rgba(255,255,255,.03);color:var(--white);border-color:var(--border); }

        @keyframes fadeUp { from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)} }

        @media(max-width:900px) {
            .page-wrap { grid-template-columns:1fr; }
            .sidebar { display:none; }
            .stats-grid { grid-template-columns:1fr 1fr; }
            .form-grid-3,.form-grid-4 { grid-template-columns:1fr 1fr; }
        }
        @media(max-width:560px) {
            .stats-grid { grid-template-columns:1fr; }
            .form-grid-2,.form-grid-3,.form-grid-4 { grid-template-columns:1fr; }
        }
    </style>
</head>
<body>

<!-- TOPBAR -->
<header class="topbar">
    <div class="topbar-brand">
        <span class="sigm">PLUS</span>
        <div class="divider-v"></div>
        <span class="module-name">Manutenção</span>
    </div>
    <nav class="topbar-nav">
        <a href="../dashboard.php" class="btn-nav btn-nav-ghost"><i class="bi bi-house-door"></i> <span>Início</span></a>
        <a href="executar_os.php" class="btn-nav btn-nav-ore"><i class="bi bi-play-circle"></i> Painel de Execução</a>
        <a href="relatorio_os.php" class="btn-nav btn-nav-ghost"><i class="bi bi-file-earmark-text"></i> Relatório OS</a>
    </nav>
</header>

<div class="page-wrap">

    <!-- SIDEBAR: SS PENDENTES -->
    <aside class="sidebar">
        <div class="sidebar-header">
            <div class="sidebar-header-title"><i class="bi bi-bell"></i> Solicitações Pendentes</div>
        </div>
        <div class="sidebar-list">
            <?php if (isset($_GET['aviso_compra'])): ?>
            <div class="buy-alert" style="margin:.75rem;font-size:.78rem">
                <span><i class="bi bi-exclamation-triangle" style="color:var(--ore);margin-right:.3rem"></i> OS #<?= htmlspecialchars($_GET['os_id']) ?> criada com falta de material.</span>
                <a href="../Compras/facilities.php" class="btn-nav btn-nav-ghost" style="font-size:.72rem;padding:.3rem .6rem">Compras</a>
            </div>
            <?php endif; ?>

            <?php while ($ss = $res_ss->fetch_assoc()):
                $prio_lower = strtolower($ss['prioridade']);
                $pill_class = match($prio_lower) { 'urgente' => 'p-urgente', 'alta' => 'p-alta', 'média','media' => 'p-media', default => 'p-baixa' };
            ?>
            <div class="ss-card <?= $prio_lower ?>">
                <div class="ss-meta">
                    <span class="priority-pill <?= $pill_class ?>"><?= htmlspecialchars($ss['prioridade']) ?></span>
                    <span class="ss-date"><?= date('d/m H:i', strtotime($ss['data_solicitacao'])) ?></span>
                </div>
                <div class="ss-control" style="margin-top:.4rem"><?= htmlspecialchars($ss['numero_controle']) ?></div>
                <div class="ss-desc"><?= mb_strimwidth(htmlspecialchars($ss['descricao_defeito']), 0, 90, '…') ?></div>
                <button class="btn-open-os" onclick="abrirModal('<?= htmlspecialchars($ss['numero_controle']) ?>', '<?= $ss['id'] ?>', '<?= addslashes($ss['equipamento']) ?>')">
                    <i class="bi bi-folder-plus" style="margin-right:.35rem"></i>Abrir Ordem de Serviço
                </button>
            </div>
            <?php endwhile; ?>
        </div>
    </aside>

    <!-- MAIN -->
    <div class="main-panel">

        <div class="page-header">
            <p style="font-size:.72rem;letter-spacing:.18em;text-transform:uppercase;color:var(--mist)">Plus Mineral · Manutenção</p>
            <div class="ore-rule"></div>
            <h1>Gerenciamento de OS</h1>
            <p>Monitoramento em tempo real · <?= date('d/m/Y') ?></p>
        </div>

        <!-- STATS -->
        <div class="stats-grid">
            <?php
            $stats = [
                ['Abertas',          'Aberta',           's-blue',   'bi-folder'],
                ['Em Execução',      'Em Execução',      's-warn',   'bi-play-circle'],
                ['Aguard. Peça',     'Aguardando Peça',  's-danger', 'bi-pause-circle'],
                ['Concluídas',       'Concluída',        's-ok',     'bi-check-all'],
            ];
            foreach ($stats as [$label, $key, $cls, $icon]): ?>
            <div class="stat-card <?= $cls ?>">
                <div>
                    <div class="stat-label"><?= $label ?></div>
                    <div class="stat-val"><?= $status_map[$key] ?? 0 ?></div>
                </div>
                <i class="bi <?= $icon ?> stat-icon"></i>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- TABLE -->
        <div class="panel">
            <div class="panel-header" style="display:flex;align-items:center;gap:.5rem"><i class="bi bi-activity"></i> Ordens de Serviço Ativas <a href="relatorio_os.php" class="btn-nav btn-nav-ghost" style="margin-left:auto">Relatório OS</a></div>
            <div style="overflow-x:auto">
                <table>
                    <thead>
                        <tr>
                            <th style="padding-left:1.25rem">OS / Controle</th>
                            <th>Equipamento</th>
                            <th>Equipe</th>
                            <th>Início</th>
                            <th>Status</th>
                            <th>Custo/h</th>
                            <th>Custo Mat.</th>
                            <th style="text-align:right;padding-right:1.25rem">Custo Est / Real</th>
                            <th style="text-align:right;padding-right:1.25rem">Custo Total</th>
                            <th style="text-align:right;padding-right:1.25rem">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($monitor_rows as $row):
                        $os_id = $row['id'];
                        $st    = $row['status'];
                        $sql_eq = "SELECT u.nome_completo FROM manutencao_os_equipe e JOIN usuarios u ON e.usuario_id=u.id WHERE e.os_id=$os_id";
                        $res_eq = $conn->query($sql_eq);
                        $nomes  = [];
                        if ($res_eq) while ($e = $res_eq->fetch_assoc()) $nomes[] = explode(' ', $e['nome_completo'])[0];
                        $equipe_str = $nomes ? implode(', ', $nomes) : '—';
                        $badge_cls = match($st) {
                            'Aberta'         => 'st-aberta',
                            'Em Execução'    => 'st-execucao',
                            'Aguardando Peça'=> 'st-peca',
                            'Concluída'      => 'st-concluida',
                            default          => 'st-cancelada'
                        };
                    ?>
                    <tr onclick="visualizarOS(<?= $os_id ?>)">
                        <td style="padding-left:1.25rem">
                            <span class="os-num">#<?= $os_id ?></span>
                            <div style="font-size:.72rem;color:var(--mist)"><?= htmlspecialchars($row['numero_controle']) ?></div>
                        </td>
                        <td>
                            <div style="font-weight:600;color:var(--white)"><?= htmlspecialchars($row['tag_equipamento']) ?></div>
                            <div style="font-size:.72rem;color:var(--mist)"><?= mb_strimwidth(htmlspecialchars($row['descricao_servico']), 0, 45, '…') ?></div>
                        </td>
                        <td style="font-size:.8rem;color:var(--mist)"><i class="bi bi-people-fill" style="margin-right:.3rem"></i><?= htmlspecialchars($equipe_str) ?></td>
                        <?php
                            // calcular custos usando métricas por OS
                            $m = $metrics_by_os[$os_id] ?? null;
                            $estimated_min = parseTempoEstimado($m['tempo_estimado'] ?? $row['tempo_estimado'] ?? '');
                            $real_min = (int)($m['real_minutes'] ?? 0);
                            $sum_salario = (float)($m['sum_salario'] ?? 0.0);
                            $hora_homem = $sum_salario ? $sum_salario / 220.0 : 0.0;
                            $custo_estimado = ($estimated_min / 60.0) * $hora_homem;
                            $custo_real = ($real_min / 60.0) * $hora_homem;
                            $material_cost = (float)($m['material_cost'] ?? 0.0);
                            $custo_total_estimado = $custo_estimado + $material_cost;
                            $custo_total_real = $custo_real + $material_cost;
                        ?>
                        <td style="font-size:.8rem"><?= date('d/m H:i', strtotime($row['data_inicio'])) ?></td>
                        <td><span class="status-pill <?= $badge_cls ?>"><?= htmlspecialchars($st) ?></span></td>
                        <td style="font-size:.85rem">R$ <?= number_format($hora_homem,2,',','.') ?></td>
                        <td style="font-size:.85rem">R$ <?= number_format($material_cost,2,',','.') ?></td>
                        <td style="text-align:right;padding-right:1.25rem">R$ <?= number_format($custo_estimado,2,',','.') ?> / R$ <?= number_format($custo_real,2,',','.') ?></td>
                        <td style="text-align:right;padding-right:1.25rem">R$ <?= number_format($custo_total_estimado,2,',','.') ?> / R$ <?= number_format($custo_total_real,2,',','.') ?></td>
                        <td style="text-align:right;padding-right:1.25rem">
                            <div style="display:flex;justify-content:flex-end;gap:.35rem" onclick="event.stopPropagation()">
                                <button class="action-btn" onclick="abrirTrocaStatus(<?= $os_id ?>)" title="Alterar status"><i class="bi bi-pencil-square"></i></button>
                                <a class="action-btn" href="visualizar_os.php?id=<?= $os_id ?>" title="Ver detalhes"><i class="bi bi-eye"></i></a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ===== MODAL: ABRIR OS ===== -->
<div class="modal-overlay" id="modalOS">
    <div class="modal-box">
        <div class="modal-head">
            <span class="modal-title" id="tituloOS">Gerar OS</span>
            <button class="modal-close" onclick="fecharModal()"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="modal-body">
            <form action="salvar_os.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                <input type="hidden" name="id_ss" id="id_ss_input">

                <!-- Técnico + Datas -->
                <div class="form-section-title">Identificação</div>
                <div class="form-grid-4" style="margin-bottom:1rem">
                    <div class="field" style="grid-column:span 2">
                        <label>Técnico Responsável</label>
                        <div class="input-wrap"><span class="input-icon"><i class="bi bi-person-badge"></i></span>
                            <input type="text" name="tecnico_abertura" value="<?= htmlspecialchars($nome_tecnico_logado) ?>" readonly>
                        </div>
                    </div>
                    <div class="field">
                        <label>Data/Hora Início</label>
                        <div class="input-wrap"><span class="input-icon"><i class="bi bi-calendar-event"></i></span>
                            <input type="datetime-local" name="data_inicio" id="data_inicio" value="<?= date('Y-m-d\TH:i') ?>" required>
                        </div>
                    </div>
                    <div class="field">
                        <label>Turno</label>
                        <div class="input-wrap"><span class="input-icon"><i class="bi bi-person-badge"></i></span>
                            <select name="turno"><option>A</option><option>B</option><option>C</option><option>D</option></select>
                        </div>
                    </div>
                </div>

                <div class="form-grid-3" style="margin-bottom:1rem">
                    <div class="field">
                        <label>Prioridade Real</label>
                        <div class="input-wrap"><span class="input-icon"><i class="bi bi-flag"></i></span>
                            <select name="prioridade_real">
                                <option>Baixa</option><option selected>Média</option><option>Alta</option><option>Urgente</option>
                            </select>
                        </div>
                    </div>
                    <div class="field">
                        <label>Previsão Término</label>
                        <div class="input-wrap"><span class="input-icon"><i class="bi bi-clock"></i></span>
                            <input type="datetime-local" name="data_previsao_termino" id="data_previsao_termino" required>
                        </div>
                    </div>
                    <div class="field">
                        <label>Duração Estimada</label>
                        <div class="input-wrap"><span class="input-icon"><i class="bi bi-hourglass-split"></i></span>
                            <input type="text" name="tempo_estimado" id="tempo_estimado" readonly placeholder="Calculando…">
                        </div>
                    </div>
                </div>

                <!-- Equipamento + Equipe -->
                <div class="form-section-title">Equipamento e Equipe</div>
                <div class="form-grid-2" style="margin-bottom:1rem">
                    <div class="field">
                        <label>TAG / Equipamento</label>
                        <div class="input-wrap"><span class="input-icon"><i class="bi bi-tools"></i></span>
                            <input type="text" name="tag_equipamento" id="tag_input" required placeholder="Ex: BP-01, Britador-A…">
                        </div>
                    </div>
                    <div class="field">
                        <label>Adicionar à Equipe</label>
                        <div style="display:flex;gap:.5rem;align-items:center">
                            <select id="select_colaborador" style="flex:1">
                                <option value="">Pesquisar colaborador…</option>
                                <?php foreach ($colaboradores as $c): ?>
                                <option value="<?= $c['id'] ?>" data-nome="<?= htmlspecialchars($c['nome_completo']) ?>">
                                    <?= htmlspecialchars($c['nome_completo']) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" class="action-btn" onclick="adicionarMembroEquipe()" style="height:38px;padding:0 .75rem"><i class="bi bi-plus-lg"></i></button>
                        </div>
                        <div id="lista_equipe_visual" style="display:flex;flex-wrap:wrap;gap:.4rem;margin-top:.5rem"></div>
                        <div id="equipe_inputs_hidden"></div>
                    </div>
                </div>

                <!-- Tipo + Área -->
                <div class="form-grid-2" style="margin-bottom:1rem">
                    <div class="field">
                        <label>Tipo de Manutenção</label>
                        <div class="input-wrap"><span class="input-icon"><i class="bi bi-gear"></i></span>
                            <select name="tipo_manutencao"><option>Corretiva</option><option>Preventiva</option><option>Preditiva</option></select>
                        </div>
                    </div>
                    <div class="field">
                        <label>Área</label>
                        <div class="input-wrap"><span class="input-icon"><i class="bi bi-diagram-3"></i></span>
                            <select name="area_manutencao"><option>Mecânica</option><option>Elétrica</option><option>Processo</option></select>
                        </div>
                    </div>
                </div>

                <!-- Tarefas -->
                <div class="form-section-title">Planejamento de Tarefas</div>
                <div id="container-tarefas" style="margin-bottom:1rem">
                    <div class="tarefa-row">
                        <div class="input-wrap"><span class="input-icon"><i class="bi bi-check2-square"></i></span>
                            <input type="text" name="tarefas_desc[]" placeholder="Descrição da tarefa…" required>
                        </div>
                        <div class="input-wrap"><span class="input-icon"><i class="bi bi-clock"></i></span>
                            <input type="number" name="tarefas_duracao[]" placeholder="Horas" required>
                        </div>
                        <button type="button" class="action-btn" onclick="adicionarLinhaTarefa()"><i class="bi bi-plus-lg"></i></button>
                    </div>
                </div>

                <!-- Equipamentos apoio + obs -->
                <div class="form-grid-2" style="margin-bottom:1rem">
                    <div class="field">
                        <label>Equipamentos de Apoio</label>
                        <div class="input-wrap"><span class="input-icon"><i class="bi bi-truck"></i></span>
                            <input type="text" name="maquinas_pesadas" placeholder="Ex: Munck, PTA, Guindaste…">
                        </div>
                    </div>
                    <div class="field">
                        <label>Observações Gerais</label>
                        <div class="input-wrap"><span class="input-icon"><i class="bi bi-chat-left-text"></i></span>
                            <input type="text" name="observacoes_os" placeholder="Observações…">
                        </div>
                    </div>
                </div>

                <!-- Materiais -->
                <div class="form-section-title">Requisição de Materiais / EPI / Ferramentas</div>
                <div class="material-search-wrap" style="margin-bottom:.5rem">
                    <div class="input-wrap">
                        <span class="input-icon"><i class="bi bi-search"></i></span>
                        <input type="text" id="inputBusca" onkeyup="buscarMaterial(this.value)" placeholder="Digite nome, código, CA ou patrimônio…">
                    </div>
                    <div class="material-dropdown" id="listaProdutos"></div>
                </div>
                <table class="mat-table" id="tabelaItens">
                    <thead><tr><th>Código</th><th>Descrição</th><th style="text-align:center">Qtd</th><th></th></tr></thead>
                    <tbody></tbody>
                </table>

                <div class="submit-row">
                    <button type="submit" class="btn-submit"><i class="bi bi-check-lg" style="margin-right:.4rem"></i>Gerar Ordem de Serviço</button>
                    <button type="button" class="btn-cancel" onclick="fecharModal()">Cancelar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ===== MODAL: TROCA STATUS ===== -->
<div class="modal-overlay" id="modalTrocaStatus">
    <div class="modal-box" style="max-width:380px;margin-top:8vh">
        <div class="modal-head">
            <span class="modal-title">Atualizar Status — OS #<span id="os_id_display_status"></span></span>
            <button class="modal-close" onclick="fecharModalStatus()"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="modal-body">
            <form action="atualizar_os.php" method="POST">
                <input type="hidden" name="os_id" id="os_id_input_status">
                <div class="field" style="margin-bottom:1.25rem">
                    <label>Novo Status</label>
                    <div class="input-wrap"><span class="input-icon"><i class="bi bi-arrow-repeat"></i></span>
                        <select name="novo_status">
                            <option>Aberta</option>
                            <option>Em Execução</option>
                            <option>Aguardando Peça</option>
                            <option>Finalizada</option>
                            <option>Cancelada</option>
                        </select>
                    </div>
                </div>
                <div class="submit-row">
                    <button type="submit" class="btn-submit">Salvar</button>
                    <button type="button" class="btn-cancel" onclick="fecharModalStatus()">Voltar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
$(document).ready(function() {
    $('#select_colaborador').select2({ dropdownParent: $('#modalOS'), width: '100%' });
});

/* ---- Modais ---- */
function abrirModal(numero, id, equipamento) {
    document.getElementById('modalOS').style.display = 'block';
    document.getElementById('tituloOS').innerText = 'Gerar OS: ' + numero;
    document.getElementById('id_ss_input').value = id;
    document.getElementById('tag_input').value = equipamento;
}
function fecharModal() { document.getElementById('modalOS').style.display = 'none'; }

function abrirTrocaStatus(id) {
    document.getElementById('modalTrocaStatus').style.display = 'block';
    document.getElementById('os_id_display_status').innerText = id;
    document.getElementById('os_id_input_status').value = id;
}
function fecharModalStatus() { document.getElementById('modalTrocaStatus').style.display = 'none'; }

function visualizarOS(id) { window.location.href = 'visualizar_os.php?id=' + id; }

/* ---- Equipe ---- */
function adicionarMembroEquipe() {
    const sel = $('#select_colaborador');
    const id  = sel.val(), nome = sel.find(':selected').data('nome');
    if (!id || document.getElementById('hidden_colab_' + id)) return;
    $('#lista_equipe_visual').append(`<span class="team-tag" id="tag_colab_${id}">${nome.split(' ')[0]} <button class="team-tag-remove" onclick="removerMembro('${id}')"><i class="bi bi-x"></i></button></span>`);
    $('#equipe_inputs_hidden').append(`<input type="hidden" name="equipe_ids[]" value="${id}" id="hidden_colab_${id}">`);
    sel.val(null).trigger('change');
}
function removerMembro(id) { $(`#tag_colab_${id}, #hidden_colab_${id}`).remove(); }

/* ---- Tarefas ---- */
function adicionarLinhaTarefa() {
    const c = document.getElementById('container-tarefas');
    const d = document.createElement('div');
    d.className = 'tarefa-row';
    d.innerHTML = `
        <div class="input-wrap"><span class="input-icon"><i class="bi bi-check2-square"></i></span><input type="text" name="tarefas_desc[]" placeholder="Descrição…" required></div>
        <div class="input-wrap"><span class="input-icon"><i class="bi bi-clock"></i></span><input type="number" name="tarefas_duracao[]" placeholder="Horas" required></div>
        <button type="button" class="action-btn" onclick="this.closest('.tarefa-row').remove()" style="color:#f09090"><i class="bi bi-trash"></i></button>`;
    c.appendChild(d);
}

/* ---- Duração calculada ---- */
document.addEventListener('DOMContentLoaded', () => {
    const ini = document.getElementById('data_inicio');
    const fim = document.getElementById('data_previsao_termino');
    const dur = document.getElementById('tempo_estimado');
    function calc() {
        if (!ini?.value || !fim?.value) return;
        const diff = new Date(fim.value) - new Date(ini.value);
        if (diff <= 0) { dur.value = 'Data inválida'; return; }
        const h = Math.floor(diff / 3600000), m = Math.round((diff % 3600000) / 60000);
        dur.value = (h > 0 ? h + 'h ' : '') + (m > 0 || h === 0 ? m + 'min' : '');
    }
    ini?.addEventListener('change', calc);
    fim?.addEventListener('change', calc);
});

/* ---- Materiais ---- */
function buscarMaterial(val) {
    const lista = document.getElementById('listaProdutos');
    if (val.length < 2) { lista.style.display = 'none'; return; }
    fetch('buscar_almoxarifado.php?q=' + encodeURIComponent(val))
        .then(r => r.json())
        .then(data => {
            lista.innerHTML = ''; lista.style.display = data.length ? 'block' : 'none';
            data.forEach(item => {
                const d = document.createElement('div');
                d.className = 'material-item';
                d.innerHTML = `<span class="material-item-stock">${item.estoque} un.</span><div class="material-item-name">${item.descricao}</div><div class="material-item-meta">Cód: ${item.codigo} | CA: ${item.codigo_ca || 'N/A'} | Tam: ${item.tamanho || 'N/A'}</div>`;
                d.onclick = () => adicionarItem(item);
                lista.appendChild(d);
            });
        });
}
function adicionarItem(item) {
    const tbody = document.querySelector('#tabelaItens tbody');
    const tr = tbody.insertRow();
    tr.innerHTML = `
        <td style="font-size:.8rem;color:var(--mist)">${item.codigo}<input type="hidden" name="produto_id[]" value="${item.id}"><input type="hidden" name="estoque_id[]" value="${item.estoque_id}"></td>
        <td style="font-size:.83rem">${item.descricao}${item.codigo_ca && item.codigo_ca !== 'N/A' ? `<br><span style="font-size:.7rem;color:var(--mist)">CA: ${item.codigo_ca}</span>` : ''}</td>
        <td><input type="number" name="qtd[]" value="1" min="1" max="${item.estoque}"></td>
        <td><button type="button" class="action-btn" onclick="this.closest('tr').remove()" style="color:#f09090"><i class="bi bi-trash"></i></button></td>`;
    document.getElementById('listaProdutos').style.display = 'none';
    document.getElementById('inputBusca').value = '';
}
</script>
</body>
</html>