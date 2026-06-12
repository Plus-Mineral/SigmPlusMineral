<?php
require_once('dashboard_logic.php');

$exibir_alerta_unificado = $exibir_alerta_unificado ?? false;
$m3_hora_efetivo = $m3_hora_efetivo ?? 0;
$df_valor = $df_valor ?? 0;
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SIGM | Painel Operacional</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    :root {
        --ore:       #C8A96E;
        --ore-dk:    #A07840;
        --ore-lt:    rgba(200,169,110,0.12);
        --ink:       #0D1117;
        --slate:     #1A2233;
        --steel:     #263248;
        --mist:      #8899AA;
        --cloud:     #CDD5E0;
        --white:     #F0F4F8;
        --sidebar-w: 268px;
        --danger:    #D94F4F;
        --success:   #3DAB6A;
        --warning:   #E8A838;
        --info:      #4A90D9;
        --radius:    8px;
        --radius-lg: 12px;
    }

    body {
        font-family: 'Barlow', sans-serif;
        background-color: #111827;
        color: var(--cloud);
        overflow-x: hidden;
        font-size: 14px;
    }

    /* ── GRID BACKGROUND ── */
    body::before {
        content: '';
        position: fixed; inset: 0;
        background-image:
            repeating-linear-gradient(0deg, transparent, transparent 39px, rgba(255,255,255,0.018) 39px, rgba(255,255,255,0.018) 40px),
            repeating-linear-gradient(90deg, transparent, transparent 39px, rgba(255,255,255,0.018) 39px, rgba(255,255,255,0.018) 40px);
        pointer-events: none; z-index: 0;
    }

    /* ── SIDEBAR ── */
    .sidebar {
        position: fixed; top: 0; left: 0;
        height: 100vh; width: var(--sidebar-w);
        background: var(--slate);
        border-right: 1px solid rgba(200,169,110,0.12);
        z-index: 1100;
        display: flex; flex-direction: column;
        transition: transform 0.3s cubic-bezier(0.4,0,0.2,1);
    }

    .sidebar-brand {
        padding: 1.5rem 1.25rem 1.25rem;
        border-bottom: 1px solid rgba(200,169,110,0.1);
        flex-shrink: 0;
    }

    .sidebar-brand .sigm {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 1.6rem; font-weight: 700;
        color: var(--ore); letter-spacing: 0.04em;
        line-height: 1;
    }

    .sidebar-brand .company {
        font-size: 0.68rem; color: var(--mist);
        letter-spacing: 0.12em; text-transform: uppercase;
        margin-top: 3px;
    }

    .sidebar-scroll {
        flex: 1; overflow-y: auto; overflow-x: hidden;
        padding: 0.75rem 0 1rem;
    }

    .sidebar-scroll::-webkit-scrollbar { width: 3px; }
    .sidebar-scroll::-webkit-scrollbar-thumb { background: rgba(200,169,110,0.15); border-radius: 10px; }

    .nav-section {
        font-size: 0.6rem; font-weight: 700;
        letter-spacing: 0.18em; text-transform: uppercase;
        color: var(--ore); padding: 1.25rem 1.25rem 0.4rem;
    }

    .nav-item {
        display: flex; align-items: center; gap: 10px;
        padding: 9px 1.25rem; margin: 1px 0.75rem;
        border-radius: var(--radius);
        color: rgba(205,213,224,0.65);
        text-decoration: none; font-size: 0.82rem; font-weight: 500;
        transition: background 0.15s, color 0.15s;
        cursor: pointer;
    }

    .nav-item i { font-size: 1rem; flex-shrink: 0; }

    .nav-item:hover {
        background: rgba(200,169,110,0.08);
        color: var(--white);
    }

    .nav-item.active {
        background: var(--ore);
        color: var(--ink);
    }

    .nav-item .badge-nav {
        margin-left: auto; font-size: 0.58rem;
        background: rgba(200,169,110,0.2); color: var(--ore);
        border: 1px solid rgba(200,169,110,0.25);
        padding: 2px 6px; border-radius: 20px;
    }

    .nav-item.active .badge-nav {
        background: rgba(13,17,23,0.25); color: var(--ink); border-color: transparent;
    }

    .sidebar-footer {
        border-top: 1px solid rgba(200,169,110,0.1);
        padding: 1rem 1.25rem; flex-shrink: 0;
    }

    .user-pill {
        display: flex; align-items: center; gap: 10px;
        padding: 8px 10px; border-radius: var(--radius);
        background: rgba(200,169,110,0.06);
        border: 1px solid rgba(200,169,110,0.12);
        text-decoration: none; margin-bottom: 8px;
        transition: background 0.15s;
    }

    .user-pill:hover { background: rgba(200,169,110,0.12); }

    .avatar {
        width: 32px; height: 32px; border-radius: 50%;
        background: var(--ore); color: var(--ink);
        display: flex; align-items: center; justify-content: center;
        font-family: 'Barlow Condensed', sans-serif;
        font-weight: 700; font-size: 0.8rem; flex-shrink: 0;
    }

    .user-name { font-size: 0.8rem; font-weight: 600; color: var(--white); }
    .user-role { font-size: 0.65rem; color: var(--mist); }

    .btn-logout {
        width: 100%; padding: 7px;
        background: rgba(217,79,79,0.1);
        border: 1px solid rgba(217,79,79,0.2);
        border-radius: var(--radius); color: #F4A0A0;
        font-size: 0.75rem; font-weight: 600;
        letter-spacing: 0.08em; text-transform: uppercase;
        cursor: pointer; transition: background 0.15s;
        text-decoration: none; display: block; text-align: center;
    }

    .btn-logout:hover { background: rgba(217,79,79,0.2); color: #F4A0A0; }

    /* ── RIGHT SIDEBAR ── */
    .sidebar-right {
        position: fixed; top: 0; right: 0;
        height: 100vh; width: var(--sidebar-w);
        background: var(--slate);
        border-left: 1px solid rgba(200,169,110,0.12);
        z-index: 1100;
        transform: translateX(100%);
        transition: transform 0.3s cubic-bezier(0.4,0,0.2,1);
        display: flex; flex-direction: column;
    }

    /* ── OVERLAYS ── */
    .overlay {
        position: fixed; inset: 0;
        background: rgba(0,0,0,0.65);
        z-index: 1050; display: none;
        backdrop-filter: blur(3px);
    }
    .overlay.active { display: block; }
    .sidebar.active, .sidebar-right.active { transform: translateX(0); }

    /* ── MOBILE HEADER ── */
    .topbar-mobile {
        display: none;
        background: var(--slate);
        border-bottom: 1px solid rgba(200,169,110,0.12);
        height: 56px; padding: 0 1rem;
        align-items: center; justify-content: space-between;
        position: sticky; top: 0; z-index: 1000;
    }

    .topbar-btn {
        background: none; border: none; color: var(--cloud);
        font-size: 1.4rem; cursor: pointer; padding: 4px;
        transition: color 0.15s;
    }
    .topbar-btn:hover { color: var(--ore); }

    /* ── MAIN CONTENT ── */
    #main {
        margin-left: var(--sidebar-w);
        position: relative; z-index: 1;
        min-height: 100vh; padding: 1.5rem;
    }

    /* ── PAGE HEADER ── */
    .page-header {
        display: flex; align-items: center; justify-content: space-between;
        margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;
    }

    .page-title {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 1.5rem; font-weight: 700;
        color: var(--white); letter-spacing: 0.03em;
    }

    .page-title span { color: var(--ore); }

    .page-sub { font-size: 0.75rem; color: var(--mist); margin-top: 2px; }

    .status-bar {
        display: flex; align-items: center; gap: 0;
        background: var(--slate);
        border: 1px solid rgba(200,169,110,0.15);
        border-radius: 40px; overflow: hidden;
    }

    .status-item {
        display: flex; align-items: center; gap: 6px;
        padding: 8px 16px; font-size: 0.78rem; font-weight: 600;
        color: var(--cloud); border-right: 1px solid rgba(200,169,110,0.12);
    }

    .status-item:last-child { border-right: none; }
    .status-item i { font-size: 0.9rem; }
    .status-item .val { color: var(--white); }

    /* ── CARDS ── */
    .card {
        background: var(--slate);
        border: 1px solid rgba(200,169,110,0.1);
        border-radius: var(--radius-lg);
        overflow: hidden;
    }

    .card-header {
        display: flex; align-items: center; justify-content: space-between;
        padding: 1rem 1.25rem;
        border-bottom: 1px solid rgba(200,169,110,0.1);
    }

    .card-title {
        font-size: 0.7rem; font-weight: 700;
        letter-spacing: 0.14em; text-transform: uppercase;
        color: var(--mist);
    }

    .card-body { padding: 1.25rem; }

    /* ── ALERT CARDS ── */
    .alert-box {
        border-radius: var(--radius-lg);
        padding: 1rem 1.25rem; margin-bottom: 1rem;
        border-left: 3px solid;
        display: flex; align-items: flex-start; gap: 12px;
    }

    .alert-box.danger {
        background: rgba(217,79,79,0.08);
        border-color: var(--danger);
    }

    .alert-box.warning {
        background: rgba(232,168,56,0.08);
        border-color: var(--warning);
    }

    .alert-box.info {
        background: rgba(74,144,217,0.08);
        border-color: var(--info);
    }

    .alert-icon {
        font-size: 1.3rem; flex-shrink: 0; margin-top: 2px;
    }

    .alert-box.danger .alert-icon { color: var(--danger); }
    .alert-box.warning .alert-icon { color: var(--warning); }
    .alert-box.info .alert-icon { color: var(--info); }

    .alert-title { font-weight: 600; font-size: 0.85rem; color: var(--white); margin-bottom: 3px; }
    .alert-desc  { font-size: 0.75rem; color: var(--mist); line-height: 1.5; }

    .btn-alert {
        margin-left: auto; flex-shrink: 0; align-self: center;
        padding: 6px 14px; border-radius: var(--radius);
        font-size: 0.72rem; font-weight: 700;
        letter-spacing: 0.08em; text-transform: uppercase;
        border: 1px solid; cursor: pointer;
        text-decoration: none; transition: background 0.15s;
        white-space: nowrap;
    }

    .btn-alert.danger { border-color: var(--danger); color: var(--danger); background: transparent; }
    .btn-alert.danger:hover { background: rgba(217,79,79,0.15); }
    .btn-alert.warning { border-color: var(--warning); color: var(--warning); background: transparent; }
    .btn-alert.warning:hover { background: rgba(232,168,56,0.15); }

    /* ── KPI ROW ── */
    .kpi-row {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(140px,1fr));
        gap: 1px;
        background: rgba(200,169,110,0.1);
        border: 1px solid rgba(200,169,110,0.1);
        border-radius: var(--radius-lg);
        overflow: hidden;
        margin-bottom: 1.25rem;
    }

    .kpi-cell {
        background: var(--slate);
        padding: 1rem 1.1rem;
        text-align: center;
    }

    .kpi-label {
        font-size: 0.58rem; font-weight: 700;
        letter-spacing: 0.15em; text-transform: uppercase;
        color: var(--mist); margin-bottom: 6px;
    }

    .kpi-value {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 1.65rem; font-weight: 700;
        color: var(--white); line-height: 1;
    }

    .kpi-value.success { color: var(--success); }
    .kpi-value.danger  { color: var(--danger); }
    .kpi-value.warning { color: var(--warning); }
    .kpi-value.info    { color: var(--info); }
    .kpi-value.ore     { color: var(--ore); }

    .kpi-sub {
        font-size: 0.62rem; color: var(--mist); margin-top: 4px;
    }

    .kpi-progress {
        height: 3px; border-radius: 2px;
        background: rgba(200,169,110,0.12);
        margin-top: 8px; overflow: hidden;
    }

    .kpi-progress-bar {
        height: 100%; border-radius: 2px;
        transition: width 0.6s ease;
    }

    /* ── PERIOD SELECTOR ── */
    .period-selector {
        display: flex; gap: 0;
        background: var(--steel);
        border: 1px solid rgba(200,169,110,0.15);
        border-radius: var(--radius);
        overflow: hidden;
    }

    .period-selector a {
        padding: 6px 14px; font-size: 0.72rem; font-weight: 600;
        color: var(--mist); text-decoration: none;
        text-transform: uppercase; letter-spacing: 0.08em;
        transition: background 0.15s, color 0.15s;
    }

    .period-selector a.active,
    .period-selector a:hover {
        background: var(--ore); color: var(--ink);
    }

    /* ── DATA TABLE ── */
    .data-table {
        width: 100%; border-collapse: collapse;
        font-size: 0.78rem;
    }

    .data-table thead th {
        padding: 10px 14px;
        font-size: 0.6rem; font-weight: 700;
        letter-spacing: 0.14em; text-transform: uppercase;
        color: var(--mist);
        border-bottom: 1px solid rgba(200,169,110,0.1);
        background: rgba(200,169,110,0.04);
        white-space: nowrap;
    }

    .data-table tbody td {
        padding: 10px 14px;
        border-bottom: 1px solid rgba(255,255,255,0.04);
        color: var(--cloud);
        vertical-align: middle;
    }

    .data-table tbody tr:hover td {
        background: rgba(200,169,110,0.04);
    }

    .data-table tbody tr:last-child td { border-bottom: none; }

    /* ── BADGE ── */
    .badge {
        display: inline-flex; align-items: center; gap: 4px;
        padding: 3px 8px; border-radius: 20px;
        font-size: 0.62rem; font-weight: 700;
        letter-spacing: 0.06em; text-transform: uppercase;
        white-space: nowrap;
    }

    .badge.success { background: rgba(61,171,106,0.15); color: #6FD4A0; border: 1px solid rgba(61,171,106,0.25); }
    .badge.danger  { background: rgba(217,79,79,0.15);  color: #F4A0A0; border: 1px solid rgba(217,79,79,0.25); }
    .badge.warning { background: rgba(232,168,56,0.15); color: #F0C874; border: 1px solid rgba(232,168,56,0.25); }
    .badge.info    { background: rgba(74,144,217,0.15); color: #90C0F0; border: 1px solid rgba(74,144,217,0.25); }
    .badge.ore     { background: rgba(200,169,110,0.15); color: var(--ore); border: 1px solid rgba(200,169,110,0.25); }
    .badge.neutral { background: rgba(136,153,170,0.12); color: var(--mist); border: 1px solid rgba(136,153,170,0.2); }

    /* ── GRID UTILITIES ── */
    .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 1.25rem; }
    .grid-3 { display: grid; grid-template-columns: repeat(3,1fr); gap: 1.25rem; }
    .grid-auto { display: grid; grid-template-columns: repeat(auto-fit,minmax(200px,1fr)); gap: 1.25rem; }

    .mb-1 { margin-bottom: 0.5rem; }
    .mb-2 { margin-bottom: 1rem; }
    .mb-3 { margin-bottom: 1.5rem; }
    .text-ore   { color: var(--ore); }
    .text-muted { color: var(--mist); }
    .text-white { color: var(--white); }
    .fw-bold    { font-weight: 600; }

    /* ── BICOS ESPINHA ── */
    #container-espinha {
        display: flex; gap: 6px; padding: 20px;
        background: var(--steel); border-radius: 10px;
        justify-content: center; width: fit-content; margin: 0 auto;
    }

    .bico-mapa {
        width: 14px; height: 14px;
        background: rgba(200,169,110,0.12);
        border: 1px solid rgba(200,169,110,0.2);
        border-radius: 2px;
    }

    .bico-mapa.obstruido {
        background: var(--danger) !important;
        border-color: #900 !important;
        box-shadow: 0 0 6px rgba(217,79,79,0.6);
    }

    /* ── MODAL ── */
    .modal-overlay {
        position: fixed; inset: 0;
        background: rgba(0,0,0,0.75); backdrop-filter: blur(4px);
        z-index: 2000; display: none;
        align-items: center; justify-content: center;
    }

    .modal-overlay.active { display: flex; }

    .modal-box {
        background: var(--slate);
        border: 1px solid rgba(200,169,110,0.2);
        border-radius: var(--radius-lg);
        width: 90%; max-width: 820px;
        overflow: hidden;
    }

    .modal-head {
        display: flex; align-items: center; justify-content: space-between;
        padding: 1rem 1.25rem;
        background: rgba(217,79,79,0.1);
        border-bottom: 1px solid rgba(217,79,79,0.2);
    }

    .modal-head h5 { font-size: 0.9rem; font-weight: 600; color: #F4A0A0; }

    .modal-body { padding: 1.5rem; overflow-x: auto; }

    .btn-close-modal {
        background: none; border: none; color: var(--mist);
        font-size: 1.2rem; cursor: pointer; line-height: 1;
        transition: color 0.15s;
    }
    .btn-close-modal:hover { color: var(--white); }

    /* ── INSIGHT STRIP ── */
    .insight-strip {
        display: flex; align-items: center; gap: 8px;
        padding: 8px 12px; border-radius: var(--radius);
        background: rgba(200,169,110,0.06);
        border: 1px solid rgba(200,169,110,0.12);
        font-size: 0.75rem; color: var(--mist);
        margin-top: 1rem;
    }

    .insight-strip i { color: var(--ore); flex-shrink: 0; }

    /* ── PRODUCTIVITY HERO ── */
    .hero-productivity {
        background: linear-gradient(135deg, var(--steel) 0%, rgba(200,169,110,0.08) 100%);
        border: 1px solid rgba(200,169,110,0.15);
        border-radius: var(--radius-lg);
        padding: 1.5rem;
        text-align: center;
        display: flex; flex-direction: column;
        align-items: center; justify-content: center;
    }

    .hero-label { font-size: 0.65rem; letter-spacing: 0.15em; text-transform: uppercase; color: var(--mist); }

    .hero-value {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 3.5rem; font-weight: 700;
        color: var(--ore); line-height: 1; margin: 0.5rem 0;
    }

    .hero-unit { font-size: 0.8rem; color: var(--mist); }

    .hero-divider {
        width: 100%; height: 1px;
        background: rgba(200,169,110,0.12);
        margin: 1rem 0;
    }

    .hero-stats { display: flex; justify-content: space-between; width: 100%; font-size: 0.78rem; }
    .hero-stats span { color: var(--mist); }
    .hero-stats strong { color: var(--white); }
    .hero-stats strong.good { color: var(--success); }
    .hero-stats strong.bad  { color: var(--danger); }

    /* ── ANIMATIONS ── */
    @keyframes fadeUp {
        from { opacity: 0; transform: translateY(12px); }
        to   { opacity: 1; transform: translateY(0); }
    }

    .card, .kpi-row, .alert-box, .hero-productivity {
        animation: fadeUp 0.4s ease both;
    }

    /* ── RESPONSIVE ── */
    @media (max-width: 992px) {
        .topbar-mobile { display: flex; }
        .sidebar { transform: translateX(-100%); }
        #main { margin-left: 0; }
        .grid-2, .grid-3 { grid-template-columns: 1fr; }
        .kpi-row { grid-template-columns: repeat(2,1fr); }
    }
    </style>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>

<!-- ── OVERLAYS ── -->
<div id="overlay-left" class="overlay" onclick="toggleLeft()"></div>
<div id="overlay-right" class="overlay" onclick="toggleRight()"></div>

<!-- ── MOBILE TOPBAR ── -->
<div class="topbar-mobile">
    <button class="topbar-btn" onclick="toggleLeft()"><i class="bi bi-list"></i></button>
    <span style="font-family:'Barlow Condensed',sans-serif;font-size:1.2rem;font-weight:700;color:var(--ore);">SIGM</span>
    <button class="topbar-btn" onclick="toggleRight()"><i class="bi bi-person-circle"></i></button>
</div>

<!-- ── LEFT SIDEBAR ── -->
<nav id="sidebar-left" class="sidebar">
    <div class="sidebar-brand">
        <div class="sigm">SIGM</div>
        <div class="company">Plus Mineral S.A.</div>
    </div>

    <div class="sidebar-scroll">
        <div class="nav-section">Principal</div>
        <a href="dashboard.php" class="nav-item active"><i class="bi bi-grid-1x2-fill"></i> Dashboard</a>

        <?php if (in_array($cargo_usuario, array_merge($acesso_operacional, $acesso_logistico, $acesso_gerencial, $acesso_supervisao))): ?>
        <div class="nav-section" style="margin-top:0.5rem;">Operacional</div>
        <a href="producao/producao.php" class="nav-item"><i class="bi bi-hammer"></i> Produção</a>
        <a href="rdo/listar_rdos.php" class="nav-item"><i class="bi bi-journal-text"></i> RDO Digital</a>
        <a href="manutencao/solicitar_servico.php" class="nav-item"><i class="bi bi-tools"></i> Solicitar Manutenção</a>
        <?php if (in_array($cargo_usuario, $acesso_qualidade)): ?>
        <a href="qualidade/dashboard_qualidade.php" class="nav-item"><i class="bi bi-shield-check"></i> Qualidade</a>
        <?php endif; ?>
        <?php endif; ?>

        <?php if (in_array($cargo_usuario, $acesso_supervisao)): ?>
        <a href="relatorios.php" class="nav-item"><i class="bi bi-bar-chart-line"></i> Relatórios BI</a>
        <?php endif; ?>

        <?php if (in_array($cargo_usuario, array_merge($acesso_tecnico, $acesso_mecanica, $acesso_eletrica))): ?>
        <div class="nav-section" style="margin-top:0.5rem;">Ordem de Serviço</div>
        <a href="manutencao/executar_os.php" class="nav-item"><i class="bi bi-gear-wide-connected"></i> Ordens</a>
        <?php endif; ?>

        <?php if (in_array($cargo_usuario, $acesso_tecnico)): ?>
        <div class="nav-section" style="margin-top:0.5rem;">Manutenção</div>
        <a href="manutencao/gerenciar_os.php" class="nav-item"><i class="bi bi-gear-wide-connected"></i> Gestão de Manutenção</a>
        <?php endif; ?>

        <?php if (in_array($cargo_usuario, $acesso_logistico)): ?>
        <div class="nav-section" style="margin-top:0.5rem;">Logística</div>
        <a href="frotas/frota.php" class="nav-item"><i class="bi bi-truck"></i> Controle de Frotas</a>
        <a href="frotas/lancar_abastecimento.php" class="nav-item"><i class="bi bi-fuel-pump-fill"></i> Abastecimento</a>
        <?php endif; ?>

        <?php if ($is_almoxarife || in_array($cargo_usuario, $acesso_almoxarife)): ?>
        <div class="nav-section" style="margin-top:0.5rem;">Suprimentos</div>
        <a href="almoxarifado/almoxarifado_dashboard.php" class="nav-item"><i class="bi bi-box-seam-fill"></i> Almoxarifado</a>
        <?php endif; ?>
        <?php if (in_array($cargo_usuario, $acesso_administrativo)): ?>
        <a href="Compras/facilities.php" class="nav-item"><i class="bi bi-building"></i> Facilities</a>
        <?php endif; ?>

        <?php if ($is_seguranca || in_array($cargo_usuario, $acesso_seguranca)): ?>
        <div class="nav-section" style="margin-top:0.5rem;">Segurança</div>
        <a href="seguranca/seguranca_dashboard.php" class="nav-item"><i class="bi bi-shield-shaded"></i> SSMA</a>
        <?php endif; ?>

        <?php if ($is_logistico || in_array($cargo_usuario, $acesso_logistico)): ?>
        <a href="seguranca/visualizar_credencial.php?matricula=<?= $mat ?>" target="_blank" class="nav-item">
            <i class="bi bi-person-badge"></i> Credencial Digital
            <span class="badge-nav">VIEW</span>
        </a>
        <?php endif; ?>

        <?php if (in_array($cargo_usuario, $acesso_dp)): ?>
        <div class="nav-section" style="margin-top:0.5rem;">Recursos Humanos</div>
        <a href="dp/gestao_dp.php" class="nav-item"><i class="bi bi-people-fill"></i> Gestão de Pessoal (DP)</a>
        <a href="dp/ponto.php" class="nav-item"><i class="bi bi-calendar3"></i> Ponto Eletrônico</a>
        <?php endif; ?>

        <?php if (in_array($cargo_usuario, $acesso_gerencial)): ?>
        <div class="nav-section" style="margin-top:0.5rem;">Gerência</div>
        <a href="admin/configuracoes_metas.php" class="nav-item"><i class="bi bi-sliders"></i> Metas do Sistema</a>
        <a href="../relatorios/relatorio_executivo.php" class="nav-item"><i class="bi bi-bar-chart-line"></i> Relatório Executivo</a>
        <a href="../relatorios/calendario.php" class="nav-item"><i class="bi bi-calendar3"></i> Calendário</a>
        <?php endif; ?>

        <?php if (in_array($cargo_usuario, $acesso_master)): ?>
        <div class="nav-section" style="margin-top:0.5rem;color:var(--danger);">Master</div>
        <a href="admin/admin_usuarios.php" class="nav-item" style="color:rgba(244,160,160,0.7)"><i class="bi bi-shield-lock-fill" style="color:var(--danger)"></i> Gerenciar Usuários</a>
        <a href="admin/logs_sistema.php" class="nav-item" style="color:rgba(244,160,160,0.7)"><i class="bi bi-terminal" style="color:var(--danger)"></i> Logs de Erros</a>
        <?php endif; ?>
    </div>

    <div class="sidebar-footer">
        <a href="../perfil/perfil.php" class="user-pill">
            <div class="avatar"><?= strtoupper(substr($nome_usuario ?? 'U', 0, 2)) ?></div>
            <div>
                <div class="user-name"><?= explode(' ', $nome_usuario ?? 'Usuário')[0] ?></div>
                <div class="user-role"><?= $cargo_usuario ?></div>
            </div>
        </a>
        <a href="logout.php" class="btn-logout"><i class="bi bi-box-arrow-left"></i> &nbsp;Sair do sistema</a>
    </div>
</nav>

<!-- ── RIGHT SIDEBAR (perfil mobile) ── -->
<div id="sidebar-right" class="sidebar-right">
    <div class="card-header" style="border-bottom:1px solid rgba(200,169,110,0.1);">
        <span class="card-title">Perfil & Acessos</span>
        <button class="btn-close-modal" onclick="toggleRight()"><i class="bi bi-x-lg"></i></button>
    </div>
    <div style="padding:1rem;">
        <a href="../perfil/perfil.php" class="user-pill" style="margin-bottom:1rem;">
            <div class="avatar"><?= strtoupper(substr($nome_usuario ?? 'U', 0, 2)) ?></div>
            <div>
                <div class="user-name"><?= explode(' ', $nome_usuario ?? 'Usuário')[0] ?></div>
                <div class="user-role"><?= $cargo_usuario ?></div>
            </div>
        </a>
        <a href="logout.php" class="btn-logout"><i class="bi bi-box-arrow-left"></i> &nbsp;Sair</a>
    </div>
</div>

<!-- ── MODAL ESPINHA DE PEIXE ── -->
<div id="modalEspinha" class="modal-overlay" onclick="if(event.target===this)closeEspinha()">
    <div class="modal-box">
        <div class="modal-head">
            <h5><i class="bi bi-geo-alt me-2"></i>Mapa de Obstrução — Espinha de Peixe</h5>
            <button class="btn-close-modal" onclick="closeEspinha()"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="modal-body">
            <div id="container-espinha" style="background:var(--steel);"></div>
            <div style="text-align:center;margin-top:1rem;font-size:0.72rem;color:var(--mist);">
                <span class="badge danger" style="margin-right:6px;">●</span> Bico com obstrução detectada
            </div>
        </div>
    </div>
</div>

<!-- ── MAIN ── -->
<main id="main">

    <!-- PAGE HEADER -->
    <div class="page-header">
        <div>
            <div class="page-title">Painel <span>Operacional</span></div>
            <div class="page-sub"><?= $nome_usuario ?> &nbsp;·&nbsp; <?= $cargo_usuario ?></div>
        </div>

        <div class="status-bar">
            <div class="status-item">
                <i class="bi bi-clock-fill text-ore" style="color:var(--ore)"></i>
                <span class="val" id="relogio_vivo">00:00:00</span>
            </div>
            <div class="status-item">
                <i class="bi bi-thermometer-half" style="color:var(--danger)"></i>
                <span class="val"><?= $temp_atual ?>°C</span>
            </div>
            <div class="status-item">
                <i class="bi bi-cloud-sun-fill" style="color:var(--warning)"></i>
                <span><?= $clima_desc ?></span>
            </div>
        </div>
    </div>

    <!-- ── ALERTS ── -->
    <?php if ($tem_obstrucao): ?>
    <div class="alert-box danger mb-2">
        <i class="bi bi-exclamation-octagon-fill alert-icon"></i>
        <div style="flex:1;">
            <div class="alert-title">Alerta: Obstrução na Espinha de Peixe</div>
            <div class="alert-desc">
                Falha na distribuição de água nos bicos de pato.
                <?php foreach ($mapa_bicos as $bico): ?>
                    <span class="badge danger" style="margin:2px;"><?= htmlspecialchars($bico) ?></span>
                <?php endforeach; ?>
                <span style="display:block;font-size:0.65rem;margin-top:4px;color:var(--mist)">
                    Última atualização: <?= $data_ultima_rdo ?>
                </span>
            </div>
        </div>
        <button class="btn-alert danger" onclick="openEspinha()">Ver Mapa</button>
    </div>
    <?php endif; ?>

    <?php if ($pendentes_count > 0): ?>
    <div class="alert-box warning mb-2">
        <i class="bi bi-pen-fill alert-icon"></i>
        <div style="flex:1;">
            <div class="alert-title">Assinaturas Pendentes</div>
            <div class="alert-desc">
                Você possui <strong><?= $pendentes_count ?></strong> entrega(s) de EPI aguardando conferência e assinatura digital.
            </div>
        </div>
        <a href="perfil.php" class="btn-alert warning">Assinar</a>
    </div>
    <?php endif; ?>

    <?php if (($is_admin || $is_master) && $exibir_alerta_unificado):
        $tem_vencido = false;
        foreach($alertas_gerais as $c) { if($c['dias'] < 0) { $tem_vencido = true; break; } }
        $box_type = $tem_vencido ? 'danger' : 'warning';
        $titulo_al = $tem_vencido ? 'Pendências Vencidas na Frota' : 'Vencimentos Próximos na Frota';
    ?>
    <div class="alert-box <?= $box_type ?> mb-2">
        <i class="bi bi-truck alert-icon"></i>
        <div style="flex:1;">
            <div class="alert-title"><?= $titulo_al ?></div>
            <div class="alert-desc">
                <?php foreach ($alertas_gerais as $item):
                    $iv = ($item['dias'] < 0);
                ?>
                <div style="margin-bottom:3px;">
                    <span class="badge <?= $iv ? 'danger' : 'warning' ?>"><?= $iv ? 'VENCIDO' : 'Em '.$item['dias'].'d' ?></span>
                    &nbsp;[<?= strtoupper($item['tipo']) ?>] <?= $item['modelo'] ?> — <?= $item['prefixo'] ?>
                    <span style="color:var(--mist);font-size:0.7rem;">(<?= date('d/m/Y', strtotime($item['data_venc'])) ?>)</span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <a href="frota.php" class="btn-alert <?= $box_type ?>">Ver Frota</a>
    </div>
    <?php endif; ?>

    <!-- ── PERIOD SELECTOR ── -->
    <div style="display:flex;justify-content:flex-end;margin-bottom:1rem;">
        <div class="period-selector">
            <a href="?periodo=7"  class="<?= $per_dias_sel == 7  ? 'active' : '' ?>">7 dias</a>
            <a href="?periodo=15" class="<?= $per_dias_sel == 15 ? 'active' : '' ?>">15 dias</a>
            <a href="?periodo=30" class="<?= $per_dias_sel == 30 ? 'active' : '' ?>">30 dias</a>
        </div>
    </div>

    <!-- ── KPI ROW (PERÍODO) ── -->
    <div class="kpi-row mb-3">
        <div class="kpi-cell">
            <div class="kpi-label">Horas Calendário</div>
            <div class="kpi-value"><?= number_format($per_min_cal / 60, 1, ',', '.') ?><small style="font-size:1rem;font-weight:400;color:var(--mist);">h</small></div>
        </div>
        <div class="kpi-cell">
            <div class="kpi-label">Disp. Física (DF)</div>
            <div class="kpi-value success"><?= number_format($per_df_pct, 1) ?>%</div>
            <div class="kpi-sub">Disponível: <?= number_format(($per_min_cal - $per_res['manut_para_df']) / 60, 1) ?>h</div>
            <div class="kpi-progress"><div class="kpi-progress-bar" style="width:<?= min(100,$per_df_pct) ?>%;background:var(--success);"></div></div>
        </div>
        <div class="kpi-cell">
            <div class="kpi-label">HM — Manutenção</div>
            <div class="kpi-value danger"><?= number_format($per_hm_pct, 1) ?>%</div>
            <div class="kpi-sub">M: <?= number_format($per_res['mecanica']/60, 1) ?>h &nbsp;·&nbsp; E: <?= number_format($per_res['eletrica']/60, 1) ?>h</div>
            <div class="kpi-progress"><div class="kpi-progress-bar" style="width:<?= min(100,$per_hm_pct) ?>%;background:var(--danger);"></div></div>
        </div>
        <div class="kpi-cell">
            <div class="kpi-label">Pi — Operação</div>
            <div class="kpi-value info"><?= number_format($per_p1_pct, 1) ?>%</div>
            <div class="kpi-sub"><?= number_format($per_res['p1'] / 60, 1) ?>h</div>
            <div class="kpi-progress"><div class="kpi-progress-bar" style="width:<?= min(100,$per_p1_pct) ?>%;background:var(--info);"></div></div>
        </div>
        <div class="kpi-cell">
            <div class="kpi-label">Pe — Itaminas</div>
            <div class="kpi-value warning"><?= number_format($per_p2_pct, 1) ?>%</div>
            <div class="kpi-sub"><?= number_format($per_res['p2'] / 60, 1) ?>h</div>
            <div class="kpi-progress"><div class="kpi-progress-bar" style="width:<?= min(100,$per_p2_pct) ?>%;background:var(--warning);"></div></div>
        </div>
        <div class="kpi-cell" style="background:rgba(200,169,110,0.05);">
            <div class="kpi-label">Utilização Efetiva</div>
            <div class="kpi-value ore"><?= number_format($per_ut_pct, 1, ',', '.') ?>%</div>
            <div class="kpi-sub">Meta: 80%</div>
            <div class="kpi-progress"><div class="kpi-progress-bar" style="width:<?= min(100,$per_ut_pct) ?>%;background:var(--ore);"></div></div>
        </div>
    </div>

    <!-- ── HM APROVEITADO ── -->
    <div class="card mb-3" style="animation-delay:0.05s;">
        <div class="card-header">
            <span class="card-title">HM Aproveitado em Janela Pe (Manutenção Preventiva Oportunista)</span>
        </div>
        <div class="card-body" style="display:flex;gap:2rem;justify-content:center;flex-wrap:wrap;">
            <?php foreach(['Mecânica'=>'mecanica_aprov','Elétrica'=>'eletrica_aprov','Processo'=>'processo_aprov'] as $lbl => $key): ?>
            <div style="text-align:center;">
                <div class="kpi-label"><?= $lbl ?></div>
                <div style="font-family:'Barlow Condensed',sans-serif;font-size:1.4rem;font-weight:700;color:var(--ore);">
                    <?= round($per_res[$key] / 60, 1) ?>h
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ── LAST RDO HEADER ── -->
    <div class="card mb-3" style="animation-delay:0.1s;">
        <div class="card-header">
            <span class="card-title">Indicadores — Último RDO &nbsp;
                <span style="color:var(--mist);font-weight:400;">#<?= $ult_id ?> · <?= date('d/m/Y', strtotime($ult_data)) ?></span>
            </span>
            <?php $ult_cor_meta = ($ult_ut_pct >= 80) ? 'success' : 'warning'; ?>
            <span class="badge <?= $ult_cor_meta ?>"><?= ($ult_ut_pct >= 80) ? 'Dentro da meta' : 'Abaixo da meta' ?></span>
        </div>
        <div class="card-body">
            <div class="kpi-row" style="border:none;border-radius:var(--radius);margin-bottom:1rem;">
                <div class="kpi-cell" style="border-radius:var(--radius) 0 0 var(--radius);">
                    <div class="kpi-label">Disp. Física (DF)</div>
                    <div class="kpi-value success"><?= number_format($ult_df_pct, 1) ?>%</div>
                    <div class="kpi-sub">Impacto só de HM</div>
                    <div class="kpi-progress"><div class="kpi-progress-bar" style="width:<?= $ult_df_pct ?>%;background:var(--success);"></div></div>
                </div>
                <div class="kpi-cell">
                    <div class="kpi-label">Utilização (UT)</div>
                    <div class="kpi-value <?= $ult_cor_meta ?>"><?= number_format($ult_ut_pct, 1) ?>%</div>
                    <div class="kpi-sub">Meta: 80%</div>
                    <div class="kpi-progress"><div class="kpi-progress-bar" style="width:<?= $ult_ut_pct ?>%;background:var(--<?= $ult_cor_meta ?>);"></div></div>
                </div>
                <div class="kpi-cell" style="border-radius:0 var(--radius) var(--radius) 0;">
                    <div class="kpi-label">Tempo Calendário</div>
                    <div class="kpi-value"><?= round($ult_min_cal / 60, 1) ?><small style="font-size:1rem;font-weight:400;color:var(--mist);">h</small></div>
                    <div class="kpi-sub"><?= ($ult_data == date('Y-m-d')) ? 'Turno em andamento' : 'Turno encerrado' ?></div>
                </div>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
                <div>
                    <div class="kpi-label" style="margin-bottom:6px;">Paradas Pi — Operação</div>
                    <div style="display:flex;align-items:center;gap:8px;">
                        <span style="font-family:'Barlow Condensed',sans-serif;font-size:1.4rem;font-weight:700;color:var(--info);"><?= round($ult_res['p1'] / 60, 1) ?>h</span>
                        <span class="badge info"><?= number_format($ult_p1_pct, 1) ?>%</span>
                    </div>
                    <div class="kpi-progress" style="margin-top:6px;"><div class="kpi-progress-bar" style="width:<?= $ult_p1_pct ?>%;background:var(--info);"></div></div>
                </div>
                <div>
                    <div class="kpi-label" style="margin-bottom:6px;">Paradas Pe — Itaminas</div>
                    <div style="display:flex;align-items:center;gap:8px;">
                        <span style="font-family:'Barlow Condensed',sans-serif;font-size:1.4rem;font-weight:700;color:var(--warning);"><?= round($ult_res['p2'] / 60, 1) ?>h</span>
                        <span class="badge warning"><?= number_format($ult_p2_pct, 1) ?>%</span>
                    </div>
                    <div class="kpi-progress" style="margin-top:6px;"><div class="kpi-progress-bar" style="width:<?= $ult_p2_pct ?>%;background:var(--warning);"></div></div>
                </div>
            </div>
        </div>
    </div>

    <!-- ── MANUTENÇÃO + APROVEITAMENTO ── -->
    <div class="grid-2 mb-3">
        <div class="card" style="animation-delay:0.15s;">
            <div class="card-header"><span class="card-title">Manutenção Realizada — Total RDO</span></div>
            <div class="card-body" style="display:flex;gap:0;justify-content:stretch;">
                <?php foreach(['Mecânica'=>'mecanica','Elétrica'=>'eletrica','Processo'=>'processo'] as $lbl=>$k): ?>
                <div style="flex:1;text-align:center;padding:0 0.5rem;border-right:1px solid rgba(200,169,110,0.08);">
                    <div class="kpi-label"><?= $lbl ?></div>
                    <div style="font-family:'Barlow Condensed',sans-serif;font-size:1.5rem;font-weight:700;color:var(--white);"><?= round($ult_res[$k] / 60, 1) ?>h</div>
                </div>
                <?php endforeach; ?>
                <div style="flex:0;width:1px;"></div>
            </div>
        </div>

        <div class="card" style="border-left:3px solid var(--warning);animation-delay:0.2s;">
            <div class="card-header"><span class="card-title" style="color:var(--warning);">Aproveitado em Janela Itaminas (Pe)</span></div>
            <div class="card-body" style="display:flex;gap:0;justify-content:stretch;">
                <?php
                $manuts = [
                    'MEC (P2)' => ['total'=>$ult_res['mecanica'],'aprov'=>$ult_res['mecanica_aprov']],
                    'ELE (P2)' => ['total'=>$ult_res['eletrica'],'aprov'=>$ult_res['eletrica_aprov']],
                    'PROC (P2)' => ['total'=>$ult_res['processo'],'aprov'=>$ult_res['processo_aprov']]
                ];
                foreach($manuts as $label => $dados):
                    $total_horas = $dados['total'] / 60;
                    $pct_aprov = ($total_horas > 0) ? ($dados['aprov'] / $total_horas) * 100 : 0;
                ?>
                <div style="flex:1;text-align:center;padding:0 0.5rem;border-right:1px solid rgba(200,169,110,0.08);">
                    <div class="kpi-label"><?= $label ?></div>
                    <div style="font-family:'Barlow Condensed',sans-serif;font-size:1.5rem;font-weight:700;color:var(--warning);"><?= round($dados['aprov'], 1) ?><small style="font-size:0.8rem;font-weight:400;"> min</small></div>
                    <div class="kpi-progress" style="margin-top:6px;"><div class="kpi-progress-bar" style="width:<?= min(100,$pct_aprov) ?>%;background:var(--warning);"></div></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- ── PARADAS TABLE ── -->
    <div class="card mb-3" style="animation-delay:0.25s;">
        <div class="card-header"><span class="card-title">Registro de Paradas — Último RDO</span></div>
        <div style="overflow-x:auto;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Área / Tipo</th>
                        <th>Início</th>
                        <th>Término</th>
                        <th>Duração</th>
                        <th>Motivo</th>
                        <th style="text-align:right;">Aprov. Pe</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    if ($query_paradas && $query_paradas->num_rows > 0):
                        $query_paradas->data_seek(0);
                        while($p = $query_paradas->fetch_assoc()):
                            $area_lower = mb_strtolower($p['area']);
                            if(strpos($area_lower,'itaminas') !== false)        $tipo_badge = 'warning';
                            elseif(strpos($area_lower,'mecanica') !== false || strpos($area_lower,'eletrica') !== false) $tipo_badge = 'danger';
                            else $tipo_badge = 'info';
                    ?>
                    <tr>
                        <td><span class="badge <?= $tipo_badge ?>"><?= htmlspecialchars($p['area']) ?></span></td>
                        <td><?= date('H:i', strtotime($p['hora_inicio'])) ?></td>
                        <td><?= (!empty($p['horario_retomada']) && $p['horario_retomada'] != '00:00:00') ? date('H:i', strtotime($p['horario_retomada'])) : date('H:i', strtotime($p['hora_termino'])) ?></td>
                        <td class="fw-bold"><?= round($p['real_min'] / 60, 1) ?>h</td>
                        <td class="text-muted"><?= htmlspecialchars($p['motivo']) ?></td>
                        <td style="text-align:right;">
                            <?php if(isset($p['aproveitado_p2']) && $p['aproveitado_p2'] == 'Sim'): ?>
                            <span class="badge success"><i class="bi bi-check-circle"></i> Sim</span>
                            <?php else: ?>
                            <span style="color:rgba(136,153,170,0.3);">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endwhile; else: ?>
                    <tr><td colspan="6" style="text-align:center;color:var(--mist);padding:2rem;">Nenhum registro encontrado.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ── METAS DE PRODUÇÃO ── -->
    <div class="grid-3 mb-3">
        <?php foreach($metas_cards as $meta): ?>
        <div class="card" style="animation-delay:0.3s;">
            <div class="card-body">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.5rem;">
                    <div class="kpi-label">Produção <?= $meta[0] ?></div>
                    <span class="badge <?= $meta[3] ?>"><?= round($meta[2]) ?>%</span>
                </div>
                <div style="font-family:'Barlow Condensed',sans-serif;font-size:1.8rem;font-weight:700;color:var(--white);">
                    <?= number_format($meta[1], 1, ',', '.') ?> <small style="font-size:1rem;font-weight:400;color:var(--mist);">m³</small>
                </div>
                <div class="kpi-sub">Meta: <?= number_format($meta[2], 0, ',', '.') ?> m³</div>
                <div class="kpi-progress" style="margin-top:8px;">
                    <div class="kpi-progress-bar" style="width:<?= min($meta[3], 100) ?>%;background:var(--ore);"></div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- ── MIX QUALIDADE + PRODUTIVIDADE ── -->
    <div class="grid-2 mb-3">
        <div class="card" style="animation-delay:0.35s;">
            <div class="card-header"><span class="card-title">Mix de Qualidade (Mês)</span></div>
            <div class="card-body">
                <div style="display:flex;gap:1.5rem;align-items:center;flex-wrap:wrap;">
                    <div style="display:flex;flex-direction:column;gap:10px;flex-shrink:0;">
                        <div>
                            <span class="badge success">+ 62%</span>
                            <div style="font-family:'Barlow Condensed',sans-serif;font-size:1.4rem;font-weight:700;color:var(--white);margin-top:2px;"><?= number_format($vol_high, 0, ',', '.') ?></div>
                        </div>
                        <div>
                            <span class="badge warning">60–62%</span>
                            <div style="font-family:'Barlow Condensed',sans-serif;font-size:1.4rem;font-weight:700;color:var(--white);margin-top:2px;"><?= number_format($vol_std, 0, ',', '.') ?></div>
                        </div>
                        <div>
                            <span class="badge danger">- 60%</span>
                            <div style="font-family:'Barlow Condensed',sans-serif;font-size:1.4rem;font-weight:700;color:var(--white);margin-top:2px;"><?= number_format($vol_low, 0, ',', '.') ?></div>
                        </div>
                    </div>
                    <div style="flex:1;min-width:160px;height:200px;position:relative;">
                        <canvas id="chartMix"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="hero-productivity" style="animation-delay:0.4s;">
            <div class="hero-label">Produtividade Efetiva Hoje</div>
            <div class="hero-value"><?= number_format($m3_hora_efetivo, 1, ',', '.') ?></div>
            <div class="hero-unit">m³/h Líquido</div>
            <div class="hero-divider"></div>
            <div class="hero-stats">
                <div><span>Disponibilidade: </span>
                    <strong class="<?= $df_valor < 85 ? 'bad' : 'good' ?>"><?= number_format($df_valor, 1) ?>%</strong>
                </div>
            </div>
        </div>
    </div>

    <!-- ── ÁREAS AFETADAS + RDO RECENTES ── -->
    <div class="grid-2 mb-3">
        <div class="card" style="animation-delay:0.45s;">
            <div class="card-header"><span class="card-title"><i class="bi bi-pie-chart-fill me-2" style="color:var(--ore);"></i>Áreas Afetadas (7 dias)</span></div>
            <div class="card-body">
                <div style="height:220px;position:relative;"><canvas id="chartAreas"></canvas></div>
                <div class="insight-strip">
                    <i class="bi bi-lightbulb-fill"></i>
                    <span id="insight-texto">Analisando tendências de falhas...</span>
                </div>
            </div>
        </div>

        <div class="card" style="animation-delay:0.5s;">
            <div class="card-header"><span class="card-title">RDOs Recentes</span></div>
            <div style="overflow-x:auto;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Turno</th>
                            <th>Líder</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php
                    $sql_rdo = "SELECT r.*, (SELECT GROUP_CONCAT(DISTINCT area) FROM rdo_paradas WHERE rdo_id = r.id) as areas_paradas FROM rdo_mineracao r ORDER BY r.id DESC LIMIT 5";
                    $rec = $conn->query($sql_rdo);
                    while($r = $rec->fetch_assoc()):
                        $alertas_rdo = [];
                        if (isset($r['nivel_agua_ok']) && $r['nivel_agua_ok'] == 0) $alertas_rdo[] = "Nível de Água";
                        if (isset($r['obstrucao_bicos']) && $r['obstrucao_bicos'] == 1) $alertas_rdo[] = "Bico Obstruído";
                        if (isset($r['queda_energia']) && $r['queda_energia'] == 1) $alertas_rdo[] = "Queda de Energia";
                        if (!empty($r['areas_paradas'])) {
                            foreach(explode(',', $r['areas_paradas']) as $area) {
                                if(!empty(trim($area))) $alertas_rdo[] = "Parada ".ucfirst(strtolower(trim($area)));
                            }
                        }
                        $alertas_rdo = array_unique($alertas_rdo);
                    ?>
                    <tr>
                        <td><strong><?= date('d/m/Y', strtotime($r['data_rdo'])) ?></strong></td>
                        <td><span class="badge neutral">T-<?= $r['turno'] ?></span></td>
                        <td><?= explode(' ', $r['lider_turno'])[0] ?></td>
                        <td>
                            <?php if (empty($alertas_rdo)): ?>
                            <span class="badge success"><i class="bi bi-check-circle"></i> Normal</span>
                            <?php else: ?>
                            <div style="display:flex;flex-wrap:wrap;gap:3px;">
                                <?php foreach(array_slice($alertas_rdo,0,2) as $al): ?>
                                <span class="badge danger"><?= $al ?></span>
                                <?php endforeach; ?>
                                <?php if(count($alertas_rdo)>2): ?>
                                <span class="badge neutral">+<?= count($alertas_rdo)-2 ?></span>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div style="text-align:center;padding:1.5rem 0 0.5rem;font-size:0.65rem;color:rgba(136,153,170,0.35);letter-spacing:0.1em;">
        &copy; 2026 SIGM v2.0 &nbsp;·&nbsp; Plus Mineral S.A.
    </div>
</main>

<script>
// ── RELÓGIO ──
function atualizarRelogio() {
    const d = new Date();
    const pad = n => String(n).padStart(2,'0');
    const el = document.getElementById('relogio_vivo');
    if(el) el.textContent = `${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;
}
setInterval(atualizarRelogio, 1000);
atualizarRelogio();

// ── SIDEBARS ──
function toggleLeft() {
    document.getElementById('sidebar-left').classList.toggle('active');
    document.getElementById('overlay-left').classList.toggle('active');
}
function toggleRight() {
    document.getElementById('sidebar-right').classList.toggle('active');
    document.getElementById('overlay-right').classList.toggle('active');
}
window.addEventListener('resize', () => {
    if(window.innerWidth > 992) {
        document.querySelectorAll('.overlay').forEach(e=>e.classList.remove('active'));
        document.getElementById('sidebar-right').classList.remove('active');
    }
});

// ── MODAL ESPINHA ──
function openEspinha() {
    gerarGradeVisualDashboard();
    document.getElementById('modalEspinha').classList.add('active');
    document.body.style.overflow = 'hidden';
}
function closeEspinha() {
    document.getElementById('modalEspinha').classList.remove('active');
    document.body.style.overflow = '';
}

function gerarGradeVisualDashboard() {
    const grid = document.getElementById('container-espinha');
    if(!grid) return;
    grid.innerHTML = '';

    const mapaBruto = "<?= $rdo_status['mapa_obstrucao'] ?? '' ?>";
    const bicosObstruidos = mapaBruto ? mapaBruto.split('|').map(s=>s.trim()) : [];

    const criarColuna = (i, lado) => {
        const wrapper = document.createElement('div');
        const col = document.createElement('div');
        col.style.cssText = 'display:flex;flex-direction:column;gap:4px;';
        for(let j=1;j<=11;j++){
            const bico = document.createElement('div');
            const id = `C${i}${lado}-B${j}`;
            bico.className = bicosObstruidos.includes(id) ? 'bico-mapa obstruido' : 'bico-mapa';
            bico.title = id;
            col.appendChild(bico);
        }
        const lbl = document.createElement('div');
        lbl.style.cssText = 'font-size:0.55rem;text-align:center;color:var(--mist);margin-top:4px;letter-spacing:0.05em;';
        lbl.innerText = `C${String(i).padStart(2,'0')}${lado}`;
        wrapper.appendChild(col);
        wrapper.appendChild(lbl);
        return wrapper;
    };

    for(let i=1;i<=11;i++) grid.appendChild(criarColuna(i,'L'));

    const div = document.createElement('div');
    div.style.cssText = 'width:4px;height:186px;background:var(--ore);margin:0 8px;border-radius:4px;';
    grid.appendChild(div);

    for(let i=11;i>=1;i--) grid.appendChild(criarColuna(i,'R'));
}

// ── CHARTS ──
document.addEventListener('DOMContentLoaded', () => {
    const chartDefaults = {
        color: 'rgba(205,213,224,0.65)',
        plugins: { legend: { labels: { color:'rgba(205,213,224,0.65)', boxWidth:12, padding:16, font:{size:11} } } }
    };

    const ctxMix = document.getElementById('chartMix');
    if(ctxMix) {
        new Chart(ctxMix, {
            type: 'doughnut',
            data: {
                labels: ['High (+62%)', 'Std (60–62%)', 'Low (-60%)'],
                datasets: [{
                    data: [<?= (float)$vol_high ?>, <?= (float)$vol_std ?>, <?= (float)$vol_low ?>],
                    backgroundColor: ['#3DAB6A','#E8A838','#D94F4F'],
                    borderWidth: 0
                }]
            },
            options: {
                maintainAspectRatio: false,
                cutout: '72%',
                plugins: { legend: { position:'bottom', labels: chartDefaults.plugins.legend.labels } }
            }
        });
    }

    const ctxAreas = document.getElementById('chartAreas');
    if(ctxAreas) {
        const dadosValores = <?= json_encode($valores) ?>;
        const dadosLabels  = <?= json_encode($labels) ?>;
        new Chart(ctxAreas, {
            type: 'doughnut',
            data: {
                labels: dadosLabels,
                datasets: [{
                    data: dadosValores,
                    backgroundColor: ['#C8A96E','#3DAB6A','#D94F4F','#4A90D9','#E8A838'],
                    hoverOffset: 12,
                    borderWidth: 0
                }]
            },
            options: {
                maintainAspectRatio: false,
                cutout: '72%',
                plugins: { legend: { position:'bottom', labels: chartDefaults.plugins.legend.labels } }
            }
        });

        const maxVal = Math.max(...dadosValores);
        const insightEl = document.getElementById('insight-texto');
        if(insightEl && maxVal > 0) {
            const idx = dadosValores.indexOf(maxVal);
            insightEl.innerText = `Área crítica: ${dadosLabels[idx]} concentra o maior volume de paradas recentemente.`;
        } else if(insightEl) {
            insightEl.innerText = 'Operação estável — nenhuma área crítica identificada nos últimos 7 dias.';
        }
    }
});
</script>
</body>
</html>