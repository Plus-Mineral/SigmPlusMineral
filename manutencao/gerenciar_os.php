<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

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

$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['default' => 1, 'min_range' => 1]]);
$perPage = 20;
$totalOs = $conn->query("SELECT COUNT(*) AS total FROM manutencao_ordens_servico")->fetch_assoc()['total'] ?? 0;
$totalPages = max(1, (int) ceil($totalOs / $perPage));
$offset = ($page - 1) * $perPage;

$sql_monitor = "SELECT os.*, s.prioridade, s.numero_controle 
                FROM manutencao_ordens_servico os
                JOIN manutencao_solicitacoes s ON os.solicitacao_id = s.id
                ORDER BY os.data_inicio DESC
                LIMIT $offset, $perPage";
$res_monitor = $conn->query($sql_monitor);
$monitor_rows = $res_monitor ? $res_monitor->fetch_all(MYSQLI_ASSOC) : [];
$equipe_por_os = [];
$fotos_por_os = [];
if (!empty($monitor_rows)) {
    $os_ids = array_column($monitor_rows, 'id');
    $os_ids = array_map('intval', $os_ids);
    $os_ids_list = implode(',', $os_ids);
    $res_eq_all = $conn->query("SELECT e.os_id, u.nome_completo FROM manutencao_os_equipe e JOIN usuarios u ON e.usuario_id = u.id WHERE e.os_id IN ($os_ids_list)");
    if ($res_eq_all) {
        while ($e = $res_eq_all->fetch_assoc()) {
            $equipe_por_os[$e['os_id']][] = $e['nome_completo'];
        }
    }
    $res_fotos_all = $conn->query("SELECT os_id, caminho_foto FROM manutencao_os_fotos WHERE os_id IN ($os_ids_list)");
    if ($res_fotos_all) {
        while ($f = $res_fotos_all->fetch_assoc()) {
            $fotos_por_os[$f['os_id']][] = $f['caminho_foto'];
        }
    }
}

// Dados completos da OS para edição
$os_edit_data = null;
$os_edit_id = filter_input(INPUT_GET, 'edit_os', FILTER_VALIDATE_INT);
if ($os_edit_id) {
    $res_edit = $conn->query("SELECT os.*, s.numero_controle, s.descricao_defeito FROM manutencao_ordens_servico os LEFT JOIN manutencao_solicitacoes s ON os.solicitacao_id = s.id WHERE os.id = $os_edit_id");
    $os_edit_data = $res_edit ? $res_edit->fetch_assoc() : null;
    $res_edit_eq = $conn->query("SELECT usuario_id FROM manutencao_os_equipe WHERE os_id = $os_edit_id");
    $os_edit_equipe = [];
    if ($res_edit_eq) while ($eq = $res_edit_eq->fetch_assoc()) $os_edit_equipe[] = $eq['usuario_id'];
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
    <link rel="stylesheet" href="../css/style.css">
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
                <button class="btn-open-os" onclick="abrirPreviewOS('<?= $ss['id'] ?>', '<?= htmlspecialchars($ss['numero_controle']) ?>')">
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
            <div class="panel-header"><i class="bi bi-activity"></i> Ordens de Serviço Ativas</div>
            <div style="overflow-x:auto">
                <table>
                    <thead>
                        <tr>
                            <th style="padding-left:1.25rem">OS / Controle</th>
                            <th>Equipamento</th>
                            <th>Equipe</th>
                            <th>Início</th>
                            <th>Status</th>
                            <th style="text-align:right;padding-right:1.25rem">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($monitor_rows as $row):
                        $os_id = $row['id'];
                        $st    = $row['status'];
                        $nomes = [];
                        if (!empty($equipe_por_os[$os_id])) {
                            foreach ($equipe_por_os[$os_id] as $nome_completo) {
                                $nomes[] = explode(' ', $nome_completo)[0];
                            }
                        }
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
                        <td style="font-size:.8rem"><?= date('d/m H:i', strtotime($row['data_inicio'])) ?></td>
                        <td><span class="status-pill <?= $badge_cls ?>"><?= htmlspecialchars($st) ?></span></td>
                        <td style="text-align:right;padding-right:1.25rem">
                            <div style="display:flex;justify-content:flex-end;gap:.35rem" onclick="event.stopPropagation()">
                                <button class="action-btn" onclick="abrirTrocaStatus(<?= $os_id ?>)" title="Alterar status"><i class="bi bi-arrow-repeat"></i></button>
                                <button class="action-btn" onclick="abrirEditarOS(<?= $os_id ?>)" title="Editar OS"><i class="bi bi-pencil-square"></i></button>
                                <button class="action-btn" onclick="visualizarOS(<?= $os_id ?>)" title="Ver detalhes"><i class="bi bi-eye"></i></button>
                            </div>
                            <?php if (!empty($fotos_por_os[$os_id])): ?>
                            <div style="margin-top:.35rem;display:flex;gap:.25rem;justify-content:flex-end;">
                                <?php foreach (array_slice($fotos_por_os[$os_id], 0, 4) as $foto): ?>
                                <img src="<?= htmlspecialchars($foto) ?>" style="width:28px;height:28px;object-fit:cover;border-radius:3px;border:1px solid var(--border);">
                                <?php endforeach; ?>
                                <?php if (count($fotos_por_os[$os_id]) > 4): ?>
                                <span style="font-size:.6rem;color:var(--mist);display:flex;align-items:center;">+<?= count($fotos_por_os[$os_id]) - 4 ?></span>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($totalPages > 1): ?>
            <nav aria-label="Navegação de páginas" style="margin-top:1rem;display:flex;justify-content:center">
                <ul class="pagination" style="display:flex;gap:.25rem;flex-wrap:wrap;">
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="action-btn" href="?page=<?= max(1, $page - 1) ?>">Anterior</a>
                    </li>
                    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                        <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                            <a class="action-btn" href="?page=<?= $p ?>"><?= $p ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                        <a class="action-btn" href="?page=<?= min($totalPages, $page + 1) ?>">Próxima</a>
                    </li>
                </ul>
            </nav>
            <?php endif; ?>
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

<!-- ===== MODAL: PREVIEW SS (antes de abrir OS) ===== -->
<div class="modal-overlay" id="modalPreviewOS">
    <div class="modal-box" style="max-width:700px;">
        <div class="modal-head">
            <span class="modal-title" id="previewTitulo">Visualizar Solicitação</span>
            <button class="modal-close" onclick="fecharPreviewOS()"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="modal-body">
            <div id="previewContent">
                <div style="text-align:center;padding:2rem;color:var(--mist);">
                    <i class="bi bi-hourglass-split" style="font-size:2rem;display:block;margin-bottom:.5rem;opacity:.4;"></i>
                    Carregando...
                </div>
            </div>
            <div id="previewActions" style="display:none;">
                <div class="form-section-title">Decisão</div>
                <div class="submit-row">
                    <button type="button" class="btn-submit" onclick="confirmarAbrirOS()"><i class="bi bi-folder-plus"></i> Confirmar e Abrir OS</button>
                    <button type="button" class="btn-cancel" onclick="abrirModalCancelarSS()" style="color:var(--danger);border-color:rgba(217,79,79,0.3);">Cancelar Solicitação</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ===== MODAL: CANCELAR SS ===== -->
<div class="modal-overlay" id="modalCancelarSS">
    <div class="modal-box" style="max-width:450px;">
        <div class="modal-head" style="background:rgba(217,79,79,0.1);border-bottom-color:rgba(217,79,79,0.2);">
            <span class="modal-title" style="color:#F4A0A0;"><i class="bi bi-x-circle"></i> Cancelar Solicitação</span>
            <button class="modal-close" onclick="fecharModalCancelarSS()"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="modal-body">
            <form id="formCancelarSS" action="cancelar_ss.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                <input type="hidden" name="ss_id" id="cancel_ss_id">
                <div class="field" style="margin-bottom:1rem;">
                    <label>Motivo do Cancelamento</label>
                    <div class="input-wrap" style="align-items:flex-start">
                        <span class="input-icon" style="padding-top:.6rem"><i class="bi bi-chat-left-text"></i></span>
                        <textarea name="motivo" required style="min-height:100px;" placeholder="Ex: Já existe uma OS aberta para este equipamento (OS #123). Motivo: duplicidade de solicitação."></textarea>
                    </div>
                </div>
                <div class="submit-row">
                    <button type="submit" class="btn-danger" style="flex:1;padding:.75rem;font-family:'Barlow Condensed',sans-serif;font-size:.95rem;font-weight:700;letter-spacing:.12em;text-transform:uppercase;background:rgba(217,79,79,0.1);border:1px solid rgba(217,79,79,0.3);color:#F4A0A0;border-radius:4px;cursor:pointer;">
                        <i class="bi bi-x-circle"></i> Confirmar Cancelamento
                    </button>
                    <button type="button" class="btn-cancel" onclick="fecharModalCancelarSS()">Voltar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ===== MODAL: EDITAR OS COMPLETO ===== -->
<div class="modal-overlay" id="modalEditarOS">
    <div class="modal-box" style="max-width:900px;">
        <div class="modal-head">
            <span class="modal-title" id="editarTituloOS">Editar OS</span>
            <button class="modal-close" onclick="fecharEditarOS()"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="modal-body">
            <form action="atualizar_os_completa.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                <input type="hidden" name="os_id" id="edit_os_id">

                <div class="form-section-title">Identificação</div>
                <div class="form-grid-3" style="margin-bottom:1rem">
                    <div class="field">
                        <label>TAG Equipamento</label>
                        <div class="input-wrap"><span class="input-icon"><i class="bi bi-tools"></i></span>
                            <input type="text" name="tag_equipamento" id="edit_tag" required>
                        </div>
                    </div>
                    <div class="field">
                        <label>Data/Hora Início</label>
                        <div class="input-wrap"><span class="input-icon"><i class="bi bi-calendar-event"></i></span>
                            <input type="datetime-local" name="data_inicio" id="edit_data_inicio" required>
                        </div>
                    </div>
                    <div class="field">
                        <label>Previsão Término</label>
                        <div class="input-wrap"><span class="input-icon"><i class="bi bi-clock"></i></span>
                            <input type="datetime-local" name="data_previsao_termino" id="edit_data_previsao">
                        </div>
                    </div>
                </div>

                <div class="form-section-title">Detalhes Técnicos</div>
                <div class="form-grid-3" style="margin-bottom:1rem">
                    <div class="field">
                        <label>Status</label>
                        <div class="input-wrap"><span class="input-icon"><i class="bi bi-arrow-repeat"></i></span>
                            <select name="status" id="edit_status">
                                <option>Aberta</option>
                                <option>Em Execução</option>
                                <option>Aguardando Peça</option>
                                <option>Finalizada</option>
                                <option>Cancelada</option>
                            </select>
                        </div>
                    </div>
                    <div class="field">
                        <label>Prioridade Real</label>
                        <div class="input-wrap"><span class="input-icon"><i class="bi bi-flag"></i></span>
                            <select name="prioridade_real" id="edit_prioridade">
                                <option>Baixa</option><option>Média</option><option>Alta</option><option>Urgente</option>
                            </select>
                        </div>
                    </div>
                    <div class="field">
                        <label>Turno</label>
                        <div class="input-wrap"><span class="input-icon"><i class="bi bi-person-badge"></i></span>
                            <select name="turno" id="edit_turno"><option>A</option><option>B</option><option>C</option><option>D</option></select>
                        </div>
                    </div>
                </div>

                <div class="form-grid-3" style="margin-bottom:1rem">
                    <div class="field">
                        <label>Tipo Manutenção</label>
                        <div class="input-wrap"><span class="input-icon"><i class="bi bi-gear"></i></span>
                            <select name="tipo_manutencao" id="edit_tipo">
                                <option>Corretiva</option><option>Preventiva</option><option>Preditiva</option>
                            </select>
                        </div>
                    </div>
                    <div class="field">
                        <label>Área</label>
                        <div class="input-wrap"><span class="input-icon"><i class="bi bi-diagram-3"></i></span>
                            <select name="area_manutencao" id="edit_area">
                                <option>Mecânica</option><option>Elétrica</option><option>Processo</option>
                            </select>
                        </div>
                    </div>
                    <div class="field">
                        <label>Equip. Apoio</label>
                        <div class="input-wrap"><span class="input-icon"><i class="bi bi-truck"></i></span>
                            <input type="text" name="maquinas_pesadas" id="edit_maquinas" placeholder="Ex: Munck, PTA…">
                        </div>
                    </div>
                </div>

                <div class="form-section-title">Descrição e Observações</div>
                <div class="form-grid-2" style="margin-bottom:1rem">
                    <div class="field">
                        <label>Descrição do Serviço</label>
                        <div class="input-wrap" style="align-items:flex-start">
                            <span class="input-icon" style="padding-top:.6rem"><i class="bi bi-chat-left-text"></i></span>
                            <textarea name="descricao_servico" id="edit_descricao" style="min-height:80px;"></textarea>
                        </div>
                    </div>
                    <div class="field">
                        <label>Observações</label>
                        <div class="input-wrap" style="align-items:flex-start">
                            <span class="input-icon" style="padding-top:.6rem"><i class="bi bi-file-text"></i></span>
                            <textarea name="observacoes_os" id="edit_observacoes" style="min-height:80px;"></textarea>
                        </div>
                    </div>
                </div>

                <div class="submit-row">
                    <button type="submit" class="btn-submit"><i class="bi bi-check-lg"></i> Salvar Alterações</button>
                    <button type="button" class="btn-cancel" onclick="fecharEditarOS()">Cancelar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ===== MODAL: FOTOS DA OS ===== -->
<div class="modal-overlay" id="modalFotosOS">
    <div class="modal-box" style="max-width:700px;">
        <div class="modal-head">
            <span class="modal-title">Fotos da OS</span>
            <button class="modal-close" onclick="fecharModalFotos()"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="modal-body">
            <div id="fotosContainer" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(120px,1fr));gap:.75rem;"></div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
$(document).ready(function() {
    $('#select_colaborador').select2({ dropdownParent: $('#modalOS'), width: '100%' });
});

/* ---- Variáveis de estado ---- */
var previewSSId = 0;
var previewSSNumero = '';

/* ---- Preview SS (antes de abrir OS) ---- */
function abrirPreviewOS(id, numero) {
    previewSSId = id;
    previewSSNumero = numero;
    document.getElementById('previewTitulo').innerText = 'Visualizar: ' + numero;
    document.getElementById('previewContent').innerHTML = '<div style="text-align:center;padding:2rem;color:var(--mist);"><i class="bi bi-hourglass-split" style="font-size:2rem;display:block;margin-bottom:.5rem;opacity:.4;"></i>Carregando...</div>';
    document.getElementById('previewActions').style.display = 'none';
    document.getElementById('modalPreviewOS').style.display = 'block';

    fetch('get_ss_preview.php?id=' + id)
        .then(function(r) {
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r.json();
        })
        .then(function(data) {
            if (data.error) { document.getElementById('previewContent').innerHTML = '<div style="padding:2rem;color:#F4A0A0;">' + escHtml(data.error) + '</div>'; return; }
            renderPreviewSS(data);
        })
        .catch(function(err) {
            console.error('Preview SS error:', err);
            document.getElementById('previewContent').innerHTML = '<div style="padding:2rem;color:#F4A0A0;"><i class="bi bi-exclamation-triangle" style="font-size:1.5rem;display:block;margin-bottom:.5rem;"></i>Erro ao carregar: ' + escHtml(err.message) + '<br><small style="color:var(--mist);">Verifique o console e o log do servidor.</small></div>';
        });
}

function renderPreviewSS(data) {
    var ss = data.ss;
    var html = '';

    // Informações básicas
    html += '<div class="form-section-title">Dados da Solicitação</div>';
    html += '<div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem;margin-bottom:1rem;">';
    html += '<div><div style="font-size:.6rem;color:var(--mist);text-transform:uppercase;letter-spacing:.1em;">Equipamento</div><div style="font-size:.9rem;color:var(--white);font-weight:600;">' + escHtml(ss.equipamento) + '</div></div>';
    html += '<div><div style="font-size:.6rem;color:var(--mist);text-transform:uppercase;letter-spacing:.1em;">Prioridade</div><div style="font-size:.9rem;"><span class="priority-pill p-' + ss.prioridade.toLowerCase() + '">' + escHtml(ss.prioridade) + '</span></div></div>';
    html += '<div><div style="font-size:.6rem;color:var(--mist);text-transform:uppercase;letter-spacing:.1em;">Solicitante</div><div style="font-size:.85rem;color:var(--cloud);">' + escHtml(ss.solicitante_nome || '—') + '</div></div>';
    html += '<div><div style="font-size:.6rem;color:var(--mist);text-transform:uppercase;letter-spacing:.1em;">Data</div><div style="font-size:.85rem;color:var(--cloud);">' + (ss.data_solicitacao ? new Date(ss.data_solicitacao).toLocaleString('pt-BR') : '—') + '</div></div>';
    html += '</div>';

    // Descrição
    html += '<div style="margin-bottom:1rem;"><div style="font-size:.6rem;color:var(--mist);text-transform:uppercase;letter-spacing:.1em;margin-bottom:.3rem;">Descrição do Defeito</div>';
    html += '<div style="background:var(--steel);border-radius:4px;padding:.8rem;font-size:.85rem;color:var(--cloud);line-height:1.5;">' + escHtml(ss.descricao_defeito || '—') + '</div></div>';

    // Observações
    if (ss.observacoes) {
        html += '<div style="margin-bottom:1rem;"><div style="font-size:.6rem;color:var(--mist);text-transform:uppercase;letter-spacing:.1em;margin-bottom:.3rem;">Observações</div>';
        html += '<div style="background:var(--steel);border-radius:4px;padding:.8rem;font-size:.82rem;color:var(--mist);line-height:1.5;">' + escHtml(ss.observacoes) + '</div></div>';
    }

    // Anexo
    if (data.anexo_path) {
        html += '<div style="margin-bottom:1rem;"><div style="font-size:.6rem;color:var(--mist);text-transform:uppercase;letter-spacing:.1em;margin-bottom:.3rem;">Anexo</div>';
        var ext = data.anexo_path.split('.').pop().toLowerCase();
        if (['jpg','jpeg','png','gif','webp'].indexOf(ext) !== -1) {
            html += '<img src="' + escHtml(data.anexo_path) + '" style="max-width:100%;max-height:200px;border-radius:4px;border:1px solid var(--border);">';
        } else {
            html += '<a href="' + escHtml(data.anexo_path) + '" target="_blank" class="btn-nav btn-nav-ghost" style="display:inline-flex;"><i class="bi bi-paperclip"></i> Abrir anexo</a>';
        }
        html += '</div>';
    }

    // OS existentes para o mesmo equipamento (alerta)
    if (data.os_existentes && data.os_existentes.length > 0) {
        html += '<div style="background:rgba(232,168,56,0.08);border:1px solid rgba(232,168,56,0.25);border-radius:4px;padding:.8rem;margin-bottom:1rem;">';
        html += '<div style="display:flex;align-items:flex-start;gap:.5rem;">';
        html += '<i class="bi bi-exclamation-triangle" style="color:#F0C874;font-size:1.1rem;"></i>';
        html += '<div><strong style="color:#F0C874;font-size:.82rem;">OS já existente(s) para este equipamento</strong>';
        html += '<div style="font-size:.78rem;color:var(--mist);margin-top:.3rem;line-height:1.6;">';
        data.os_existentes.forEach(function(os) {
            html += '<span style="display:block;">• <a href="visualizar_os.php?id=' + os.id + '" target="_blank" style="color:var(--ore);text-decoration:none;">OS #' + os.id + '</a> — ' + escHtml(os.status) + ' (' + new Date(os.data_inicio).toLocaleDateString('pt-BR') + ')</span>';
        });
        html += '</div></div></div></div>';
    }

    // Fotos de OS anteriores
    if (data.fotos && data.fotos.length > 0) {
        html += '<div style="margin-bottom:1rem;"><div style="font-size:.6rem;color:var(--mist);text-transform:uppercase;letter-spacing:.1em;margin-bottom:.3rem;">Fotos de OS Anteriores</div>';
        html += '<div style="display:flex;flex-wrap:wrap;gap:.4rem;">';
        data.fotos.forEach(function(f) {
            html += '<img src="' + escHtml(f.caminho_foto) + '" style="width:72px;height:72px;object-fit:cover;border-radius:4px;border:1px solid var(--border);cursor:pointer;" onclick="window.open(\'' + escHtml(f.caminho_foto) + '\',\'_blank\')">';
        });
        html += '</div></div>';
    }

    document.getElementById('previewContent').innerHTML = html;
    document.getElementById('previewActions').style.display = 'block';
}

function confirmarAbrirOS() {
    fecharPreviewOS();
    document.getElementById('modalOS').style.display = 'block';
    document.getElementById('tituloOS').innerText = 'Gerar OS: ' + previewSSNumero;
    document.getElementById('id_ss_input').value = previewSSId;
    // Buscar dados da SS para preencher o equipamento
    fetch('get_ss_preview.php?id=' + previewSSId)
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.ss) {
                document.getElementById('tag_input').value = data.ss.equipamento || '';
            }
        })
        .catch(function(err) { console.error('Erro ao buscar dados da SS:', err); });
}

function fecharPreviewOS() {
    document.getElementById('modalPreviewOS').style.display = 'none';
}

/* ---- Cancelar SS ---- */
function abrirModalCancelarSS() {
    fecharPreviewOS();
    document.getElementById('cancel_ss_id').value = previewSSId;
    document.getElementById('modalCancelarSS').style.display = 'block';
}
function fecharModalCancelarSS() {
    document.getElementById('modalCancelarSS').style.display = 'none';
}

/* ---- Helper HTML escape ---- */
function escHtml(str) {
    if (!str) return '';
    return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

/* ---- Modais originais ---- */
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

/* ---- Editar OS (modal completo) ---- */
function abrirEditarOS(id) {
    document.getElementById('modalEditarOS').style.display = 'block';
    document.getElementById('edit_os_id').value = id;
    document.getElementById('editarTituloOS').innerText = 'Editar OS #' + id;

    fetch('get_os_data.php?id=' + id)
        .then(r => r.json())
        .then(d => {
            if (!d || d.error) { alert('Erro ao carregar dados: ' + (d?.error || 'desconhecido')); return; }
            document.getElementById('edit_tag').value            = d.tag_equipamento || '';
            document.getElementById('edit_data_inicio').value   = d.data_inicio ? d.data_inicio.replace(' ', 'T') : '';
            document.getElementById('edit_data_previsao').value = d.data_previsao_termino ? d.data_previsao_termino.replace(' ', 'T') : '';
            document.getElementById('edit_status').value        = d.status || '';
            document.getElementById('edit_prioridade').value    = d.prioridade_real || '';
            document.getElementById('edit_turno').value         = d.turno || '';
            document.getElementById('edit_tipo').value          = d.tipo_manutencao || '';
            document.getElementById('edit_area').value          = d.area_manutencao || '';
            document.getElementById('edit_maquinas').value      = d.maquinas_pesadas || '';
            document.getElementById('edit_descricao').value     = d.descricao_servico || '';
            document.getElementById('edit_observacoes').value   = d.observacoes_os || '';
        })
        .catch(() => alert('Erro de conexão ao carregar dados.'));
}
function fecharEditarOS() { document.getElementById('modalEditarOS').style.display = 'none'; }

/* ---- Fotos OS ---- */
function abrirFotosOS(id) {
    fetch('get_os_fotos.php?id=' + id)
        .then(r => r.json())
        .then(fotos => {
            const c = document.getElementById('fotosContainer');
            c.innerHTML = '';
            if (!fotos || fotos.length === 0) {
                c.innerHTML = '<div style="grid-column:1/-1;text-align:center;padding:2rem;color:var(--mist);font-size:.85rem;">Nenhuma foto registrada.</div>';
            } else {
                fotos.forEach(f => {
                    const d = document.createElement('div');
                    d.style.cssText = 'position:relative;border-radius:4px;overflow:hidden;border:1px solid var(--border);aspect-ratio:1;';
                    d.innerHTML = `<img src="${f.caminho}" style="width:100%;height:100%;object-fit:cover;cursor:pointer;" onclick="window.open('${f.caminho}','_blank')">`;
                    c.appendChild(d);
                });
            }
            document.getElementById('modalFotosOS').style.display = 'block';
        });
}
function fecharModalFotos() { document.getElementById('modalFotosOS').style.display = 'none'; }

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