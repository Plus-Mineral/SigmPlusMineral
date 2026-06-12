<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../cfg/logic.php');

// Resolver filtros
$filtro = resolverFiltroPeriodo();
$data_inicio = $filtro['ini'];
$data_fim = $filtro['fim'];
$turno_selecionado = $filtro['turno'] === 'TODOS' ? '' : $filtro['turno'];
$per_dias = $filtro['periodo'];
$filtro_periodo = isset($_GET['periodo']) ? (int)$_GET['periodo'] : 0;

// Carregar dados de produção (RDO)
$producao = carregarDadosProducao($conn, $data_inicio, $data_fim, $filtro['turno']);
$rows = $producao['rows'];
$total_geral = $producao['total_geral'];
$stats_turno = $producao['stats_turno'];

// Indicadores do período
$ind = carregarIndicadoresPeriodo($conn, $per_dias);
$per_res = $ind; // compatibilidade com blocos que usam $per_res

// Financeiro
$fin = carregarMetasFinanceiro($conn, $producao, $per_dias);

// Último RDO
$ult = carregarUltimoRdo($conn);

// Totais de qualidade (para gráficos)
$total_high = $producao['total_high'] ?? 0;
$total_std  = $producao['total_std']  ?? 0;
$total_low  = $producao['total_low']  ?? 0;

// Query string para preservar filtro entre páginas
$qs_filtro = http_build_query(array_filter([
    'periodo' => $_GET['periodo'] ?? null,
    'turno'   => $_GET['turno'] ?? null,
    'data_ini' => $_GET['data_ini'] ?? null,
    'data_fim' => $_GET['data_fim'] ?? null,
]));
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SIGM PLUS | Performance Master 3.2</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
    /* ══════════════════════════════════════════════════════════
       PLUS MINERAL — DESIGN SYSTEM (Industrial Dark v3.2)
    ══════════════════════════════════════════════════════════ */
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    :root {
        --ore:        #C8A96E;
        --ore-dk:     #A07840;
        --ore-lt:     rgba(200,169,110,0.12);
        --ink:        #0D1117;
        --slate:      #1A2233;
        --steel:      #263248;
        --steel-lt:   #2E3D56;
        --mist:       #8899AA;
        --cloud:      #CDD5E0;
        --white:      #F0F4F8;
        --line:       rgba(200,169,110,0.15);
        --line-soft:  rgba(255,255,255,0.05);
        --success:    #4CAF50;
        --success-bg: rgba(76,175,80,0.1);
        --danger:     #D94F4F;
        --danger-bg:  rgba(217,79,79,0.1);
        --info:       #5B9BD5;
        --info-bg:    rgba(91,155,213,0.1);
        --warn:       #E0A84F;
        --warn-bg:    rgba(224,168,79,0.1);
        --high:       #4CAF50;
        --low:        #D94F4F;
        --sidebar-w:  220px;
    }

    html { scroll-behavior: smooth; }

    body {
        font-family: 'Barlow', sans-serif;
        background: var(--ink);
        color: var(--cloud);
        min-height: 100vh;
        display: flex;
        overflow-x: hidden;
        position: relative;
    }

    body::before {
        content: '';
        position: fixed; inset: 0;
        background-image:
            repeating-linear-gradient(0deg, transparent, transparent 59px, rgba(255,255,255,0.015) 59px, rgba(255,255,255,0.015) 60px),
            repeating-linear-gradient(90deg, transparent, transparent 59px, rgba(255,255,255,0.015) 59px, rgba(255,255,255,0.015) 60px);
        pointer-events: none;
        z-index: 0;
    }

    /* ── SIDEBAR ── */
    .sidebar {
        position: fixed; top: 0; left: 0;
        width: var(--sidebar-w); height: 100vh;
        background: var(--slate);
        border-right: 1px solid var(--line);
        display: flex; flex-direction: column;
        padding: 1.5rem 1.1rem 1.25rem;
        z-index: 200;
        gap: 0;
    }

    .sidebar-logo {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 1.65rem; font-weight: 700;
        color: var(--ore); letter-spacing: -0.5px;
        line-height: 1;
    }
    .sidebar-logo em { color: var(--info); font-style: normal; }

    .sidebar-sub {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 0.65rem; color: var(--mist);
        text-transform: uppercase; letter-spacing: 0.18em;
        margin-top: 0.2rem; margin-bottom: 1.75rem;
    }

    .sidebar-section {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 0.6rem; color: var(--ore-dk);
        text-transform: uppercase; letter-spacing: 0.2em;
        padding: 0 0.4rem;
        margin-bottom: 0.5rem; margin-top: 1.25rem;
    }
    .sidebar-section:first-of-type { margin-top: 0; }

    .sidebar-nav { list-style: none; padding: 0; margin: 0; }
    .sidebar-nav li { margin-bottom: 1px; }
    .sidebar-nav a {
        display: flex; align-items: center; gap: 10px;
        color: var(--mist); font-size: 0.82rem; font-weight: 500;
        text-decoration: none; padding: 8px 12px; border-radius: 4px;
        transition: all 0.18s;
        border-left: 2px solid transparent;
    }
    .sidebar-nav a:hover  { background: rgba(255,255,255,0.04); color: var(--white); }
    .sidebar-nav a.active { background: var(--ore-lt); color: var(--ore); border-left-color: var(--ore); }
    .sidebar-nav a i      { font-size: 1rem; width: 18px; text-align: center; }

    .sidebar-footer {
        margin-top: auto;
        font-size: 0.65rem; color: rgba(136,153,170,0.45);
        letter-spacing: 0.04em; line-height: 1.7;
        padding-top: 1rem; border-top: 1px solid var(--line);
    }

    /* ── MAIN ── */
    .main {
        margin-left: var(--sidebar-w);
        padding: 2rem;
        flex: 1;
        position: relative; z-index: 1;
        max-width: 100%;
    }

    /* ── TOPBAR ── */
    .topbar {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        margin-bottom: 1.5rem;
        flex-wrap: wrap;
        gap: 0.75rem;
    }
    .topbar-title {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 1.6rem; font-weight: 700;
        color: var(--white); letter-spacing: -0.02em;
        display: flex; align-items: center; gap: 0.6rem;
    }
    .topbar-sub {
        font-size: 0.75rem; color: var(--mist);
        letter-spacing: 0.05em; margin-top: 2px;
    }
    .badge-version {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 0.7rem; font-weight: 700;
        background: var(--ore-lt);
        color: var(--ore);
        border: 1px solid rgba(200,169,110,0.25);
        padding: 0.15rem 0.55rem;
        border-radius: 3px;
        letter-spacing: 0.05em;
    }

    /* ── FILTER BAR ── */
    .filter-bar {
        background: var(--slate);
        border: 1px solid var(--line);
        border-radius: 5px;
        padding: 1.1rem 1.25rem;
        margin-bottom: 1.5rem;
    }
    .form-label {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 0.65rem; font-weight: 700;
        color: var(--mist); text-transform: uppercase; letter-spacing: 0.14em;
        margin-bottom: 0.35rem; display: block;
    }
    .form-select, .form-control {
        background: var(--steel) !important;
        border: 1px solid rgba(200,169,110,0.15) !important;
        color: var(--white) !important;
        font-family: 'Barlow', sans-serif;
        font-size: 0.85rem;
        border-radius: 4px;
        padding: 0.5rem 0.8rem;
        outline: none;
        transition: border-color 0.2s;
        width: 100%;
    }
    .form-select:focus, .form-control:focus { border-color: var(--ore) !important; box-shadow: none !important; }
    .form-select option { background: var(--slate); }

    /* ── BUTTONS ── */
    .btn-ore {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 0.82rem; font-weight: 700; letter-spacing: 0.1em;
        text-transform: uppercase;
        padding: 0.5rem 1.1rem; border-radius: 4px;
        border: none; cursor: pointer;
        display: inline-flex; align-items: center; gap: 0.4rem;
        transition: background 0.2s, color 0.2s;
        text-decoration: none;
    }
    .btn-ore.primary { background: var(--ore); color: var(--ink); }
    .btn-ore.primary:hover { background: var(--ore-dk); }
    .btn-ore.ghost { background: transparent; color: var(--mist); border: 1px solid rgba(200,169,110,0.2); }
    .btn-ore.ghost:hover { border-color: var(--ore); color: var(--ore); }

    /* ── SECTION LABEL ── */
    .section-label {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 0.7rem; font-weight: 700; letter-spacing: 0.22em;
        text-transform: uppercase; color: var(--ore);
        margin: 2rem 0 1rem;
        display: flex; align-items: center; gap: 1rem;
    }
    .section-label::after {
        content: ''; flex: 1; height: 1px;
        background: var(--line);
    }
    .section-label .badge-section {
        font-size: 0.6rem; background: var(--ore-lt);
        border: 1px solid rgba(200,169,110,0.2);
        color: var(--mist); padding: 0.1rem 0.5rem; border-radius: 3px;
        letter-spacing: 0.08em; white-space: nowrap;
    }

    /* ── CARDS ── */
    .card-dark {
        background: var(--slate);
        border: 1px solid var(--line);
        border-radius: 5px;
        padding: 1.25rem;
    }
    .card-label {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 0.63rem; font-weight: 700; color: var(--mist);
        text-transform: uppercase; letter-spacing: 0.16em;
        margin-bottom: 0.5rem;
    }

    /* ── KPI STAT SIZES ── */
    .stat-xl {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 2.4rem; font-weight: 700; color: var(--white);
        line-height: 1; letter-spacing: -0.02em;
    }
    .stat-lg {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 1.75rem; font-weight: 700; color: var(--ore);
        line-height: 1;
    }
    .stat-md {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 1.35rem; font-weight: 700; color: var(--white);
        line-height: 1;
    }

    /* ── PROGRESS BAR ── */
    .pbar { height: 4px; background: var(--steel); border-radius: 2px; margin-top: 8px; }
    .pbar-fill { height: 100%; border-radius: 2px; transition: width 0.8s ease; }
    .fill-success { background: var(--success); }
    .fill-warning { background: var(--warn); }
    .fill-danger  { background: var(--danger); }
    .fill-info    { background: var(--info); }
    .fill-ore     { background: var(--ore); }

    /* ── INDICATOR ROW ── */
    .ind-row {
        background: var(--slate);
        border: 1px solid var(--line);
        border-radius: 5px;
        display: flex;
        overflow: hidden;
    }
    .ind-col {
        flex: 1;
        padding: 1.1rem 1.25rem;
        text-align: center;
        border-right: 1px solid var(--line-soft);
        position: relative;
    }
    .ind-col:last-child { border-right: none; }
    .ind-col.meta-ok   { border-top: 2px solid var(--success); background: rgba(76,175,80,0.04); }
    .ind-col.meta-warn { border-top: 2px solid var(--warn);    background: rgba(224,168,79,0.04); }
    .ind-col.meta-bad  { border-top: 2px solid var(--danger);  background: rgba(217,79,79,0.04); }

    /* ── PERIOD SELECTOR ── */
    .period-wrap {
        display: flex; gap: 0.4rem; flex-wrap: wrap; margin-bottom: 1rem;
    }
    .period-btn {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 0.72rem; font-weight: 700; letter-spacing: 0.1em;
        text-transform: uppercase; padding: 5px 14px; border-radius: 4px;
        border: 1px solid var(--line-soft);
        background: var(--steel); color: var(--mist);
        text-decoration: none; transition: all 0.18s; cursor: pointer;
    }
    .period-btn:hover, .period-btn.active {
        background: var(--ore); color: var(--ink); border-color: var(--ore);
    }

    /* ── TABLE ── */
    .ore-table { width: 100%; border-collapse: collapse; }
    .ore-table thead th {
        background: var(--steel);
        color: var(--mist);
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 0.62rem; font-weight: 700;
        text-transform: uppercase; letter-spacing: 0.14em;
        padding: 10px 14px;
        border-bottom: 1px solid var(--line);
        white-space: nowrap;
    }
    .ore-table tbody td {
        padding: 10px 14px;
        border-bottom: 1px solid var(--line-soft);
        color: var(--cloud); font-size: 0.83rem;
        vertical-align: middle;
    }
    .ore-table tbody tr:hover { background: rgba(255,255,255,0.018); }
    .tag-turno {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 0.68rem; font-weight: 700;
        background: var(--steel); color: var(--ore);
        border: 1px solid var(--line);
        padding: 1px 7px; border-radius: 3px;
        display: inline-block;
    }

    /* ── PILLS ── */
    .pill {
        display: inline-block; font-size: 0.62rem; font-weight: 700;
        letter-spacing: 0.1em; text-transform: uppercase;
        padding: 0.18rem 0.55rem; border-radius: 3px;
    }
    .pill-ok      { background: var(--success-bg); color: var(--success); }
    .pill-warn    { background: var(--warn-bg);    color: var(--warn); }
    .pill-danger  { background: var(--danger-bg);  color: var(--danger); }
    .pill-info    { background: var(--info-bg);    color: var(--info); }
    .pill-ore     { background: var(--ore-lt);     color: var(--ore); }

    /* ── PARAM CARD ── */
    .param-card {
        background: var(--steel);
        border: 1px solid var(--line);
        border-radius: 4px;
        padding: 0.85rem;
        text-align: center;
    }
    .param-card .p-label { font-size: 0.62rem; color: var(--mist); text-transform: uppercase; letter-spacing: 0.12em; }
    .param-card .p-val   { font-family: 'Barlow Condensed', sans-serif; font-size: 1.5rem; font-weight: 700; color: var(--white); margin: 3px 0; }
    .param-card .p-unit  { font-size: 0.6rem; color: var(--mist); }
    .param-card .p-ms    { font-size: 0.72rem; font-weight: 600; padding: 2px 8px; border-radius: 20px; margin-top: 5px; display: inline-block; }

    /* ── MODAL ── */
    .modal-content {
        background: var(--slate) !important;
        border: 1px solid var(--line) !important;
        border-radius: 6px !important;
        color: var(--cloud) !important;
    }
    .modal-header-dark {
        padding: 0.9rem 1.25rem;
        background: var(--steel);
        border-bottom: 1px solid var(--line);
        border-radius: 5px 5px 0 0;
    }
    .modal-body-custom {
        padding: 1.25rem;
    }
    .btn-close-white { filter: invert(1) opacity(0.6); }
    .btn-close-white:hover { opacity: 1; filter: invert(1); }

    /* ── ICON BUTTON ── */
    .btn-icon {
        display: inline-flex; align-items: center; justify-content: center;
        width: 28px; height: 28px;
        background: var(--steel); border: 1px solid var(--line);
        border-radius: 4px; color: var(--mist); cursor: pointer;
        transition: all 0.15s;
    }
    .btn-icon:hover { background: var(--ore-lt); color: var(--ore); border-color: rgba(200,169,110,0.35); }

    /* ── APROV STRIP ── */
    .aprov-strip {
        background: rgba(224,168,79,0.06);
        border: 1px solid rgba(224,168,79,0.15);
        border-radius: 4px;
        padding: 0.85rem 1.1rem;
    }

    /* ── EXPANSION SLOT ── */
    .expansion-slot {
        background: var(--slate);
        border: 1px dashed rgba(200,169,110,0.2);
        border-radius: 5px;
        padding: 2rem;
        text-align: center;
        color: var(--mist);
        transition: border-color 0.2s, background 0.2s;
    }
    .expansion-slot:hover {
        border-color: rgba(200,169,110,0.4);
        background: rgba(200,169,110,0.03);
    }
    .expansion-slot i { font-size: 1.5rem; opacity: 0.35; display: block; margin-bottom: 0.5rem; }
    .expansion-slot span {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 0.72rem; font-weight: 700;
        letter-spacing: 0.15em; text-transform: uppercase;
    }

    /* ── SCROLLBAR ── */
    ::-webkit-scrollbar { width: 6px; height: 6px; }
    ::-webkit-scrollbar-track { background: var(--ink); }
    ::-webkit-scrollbar-thumb { background: var(--steel); border-radius: 3px; }
    ::-webkit-scrollbar-thumb:hover { background: var(--mist); }

    /* ── PRINT ── */
    @media print {
        .sidebar, .no-print { display: none !important; }
        .main { margin-left: 0 !important; padding: 0 !important; }
        body { background: white; color: black; }
        .card-dark { border: 1px solid #ddd !important; background: white !important; }
    }

    /* ── CANVAS WRAPPER (evita loop infinito de resize do Chart.js) ── */
    .card-dark canvas { display: block; width: 100% !important; height: 100% !important; }

    /* ── H-100 UTILITY (fallback sem Bootstrap CSS) ── */
    .h-100 { height: 100%; }

    /* ── ANIMATIONS ── */
    @keyframes fadeUp {
        from { opacity: 0; transform: translateY(10px); }
        to   { opacity: 1; transform: translateY(0); }
    }
    .card-dark { animation: fadeUp 0.4s ease both; }

    /* ── RESPONSIVE ── */
    @media (max-width: 900px) {
        .sidebar { display: none; }
        .main { margin-left: 0; padding: 1rem; }
        .ind-row { flex-direction: column; }
        .ind-col { border-right: none; border-bottom: 1px solid var(--line-soft); }
    }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<!-- ════════════════════════════════════════ SIDEBAR -->
<aside class="sidebar no-print">
    <div class="sidebar-logo">SIGM <em>PLUS</em></div>
    <div class="sidebar-sub">Controle de Mineração</div>

    <div class="sidebar-section">Relatórios</div>
    <ul class="sidebar-nav">
        <li><a href="#" class="active"><i class="bi bi-speedometer2"></i> Performance Master</a></li>
        <li><a href="relatorio_apresentacao.php<?= $qs_filtro ? '?'.$qs_filtro : '' ?>"><i class="bi bi-file-earmark-bar-graph"></i> Apresentação</a></li>
    </ul>

    <div class="sidebar-section">Operação</div>
    <ul class="sidebar-nav">
        <li><a href="../dashboard.php"><i class="bi bi-grid-1x2"></i> Dashboard</a></li>
        <li><a href="../rdo/listar_rdos.php"><i class="bi bi-journal-text"></i> RDO</a></li>
        <li><a href="../manutencao/gerenciar_os.php"><i class="bi bi-wrench"></i> Manutenção</a></li>
    </ul>

    <div class="sidebar-section">Módulos</div>
    <ul class="sidebar-nav">
        <li><a href="../almoxarifado/almoxarifado_dashboard.php"><i class="bi bi-boxes"></i> Almoxarifado</a></li>
        <li><a href="../seguranca/seguranca_dashboard.php"><i class="bi bi-shield-shaded"></i> SESMT</a></li>
    </ul>

    <div class="sidebar-footer">
        SIGM Master v3.2<br>
        <?php echo date('d/m/Y H:i'); ?><br>
        Plus Mineral
    </div>
</aside>

<!-- ════════════════════════════════════════ MAIN -->
<main class="main">

    <!-- TOPBAR -->
    <div class="topbar">
        <div>
            <div class="topbar-title">
                Performance Master
                <span class="badge-version">v3.2</span>
            </div>
            <div class="topbar-sub">Engenharia · Qualidade · Financeiro · Manutenção</div>
        </div>
        <div class="d-flex gap-2 no-print" style="flex-wrap:wrap;">
            <button onclick="window.print()" class="btn-ore ghost">
                <i class="bi bi-printer"></i> Gerar PDF
            </button>
            <a href="relatorio_apresentacao.php<?= $qs_filtro ? '?'.$qs_filtro : '' ?>" class="btn-ore primary">
                <i class="bi bi-file-earmark-bar-graph"></i> Apresentação
            </a>
        </div>
    </div>

    <!-- ── FILTER BAR ── -->
    <div class="filter-bar no-print">
        <form class="row align-items-end" style="gap:0.75rem;" method="GET">
            <div style="flex:1;min-width:160px;">
                <label class="form-label">Período de Análise</label>
                <select name="periodo" class="form-select">
                    <?php
                    $opcoes = [7=>'Últimos 7 Dias',15=>'Últimos 15 Dias',30=>'Este Mês',90=>'Último Trimestre'];
                    foreach($opcoes as $v=>$l) {
                        $sel = (isset($filtro_periodo) && $filtro_periodo==$v) ? 'selected' : '';
                        echo "<option value='$v' $sel>$l</option>";
                    }
                    ?>
                </select>
            </div>
            <div style="flex:1;min-width:140px;">
                <label class="form-label">Turno</label>
                <select name="turno" class="form-select">
                    <option value="" <?= empty($turno_selecionado) ? 'selected' : '' ?>>Todos (A, B, C, D)</option>
                    <?php foreach(['A','B','C','D'] as $t):
                        $sel = (!empty($turno_selecionado) && $turno_selecionado==$t) ? 'selected' : '';
                    ?>
                    <option value="<?=$t?>" <?=$sel?>>Turno <?=$t?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="flex:1;min-width:140px;">
                <label class="form-label">Data Início</label>
                <input type="date" name="data_ini" class="form-control" value="<?= isset($data_inicio) ? $data_inicio : date('Y-m-01') ?>">
            </div>
            <div style="flex:1;min-width:140px;">
                <label class="form-label">Data Fim</label>
                <input type="date" name="data_fim" class="form-control" value="<?= isset($data_fim) ? $data_fim : date('Y-m-d') ?>">
            </div>
            <div style="flex:0 0 auto;">
                <button type="submit" class="btn-ore primary">
                    <i class="bi bi-funnel"></i> Aplicar
                </button>
            </div>
        </form>
    </div>

    <!-- ══════════════════════════════════════════════════════
         BLOCO 1 — KPIs PRINCIPAIS
    ══════════════════════════════════════════════════════ -->
    <div class="section-label">
        KPIs Principais
        <span class="badge-section">Produção · Financeiro · Eficiência</span>
    </div>

    <div class="row g-3 mb-3" style="--bs-gutter-x:1rem;">

        <!-- Meta de Volume -->
        <div class="col-md-3">
            <div class="card-dark h-100">
                <div class="card-label">Meta do Período</div>
                <div class="stat-xl" style="color:var(--warn); margin: 8px 0 4px;">
                    <?= isset($fin) ? number_format($fin['pct_atingimento'],1) : '—' ?>%
                </div>
                <div style="font-size:.72rem; color:var(--mist); margin-bottom:12px;">Progresso de volume</div>
                <div style="font-size:.72rem; color:var(--mist); display:flex; justify-content:space-between; margin-bottom:4px;">
                    <span>Produção real</span>
                    <span><?= isset($total_geral) ? number_format($total_geral,1) : '—' ?> m³</span>
                </div>
                <div class="pbar">
                    <div class="pbar-fill fill-ore" style="width:<?= isset($fin) ? min(100,$fin['pct_atingimento']) : 0 ?>%"></div>
                </div>
                <div style="margin-top:10px; font-size:.7rem; color:var(--mist); display:flex; justify-content:space-between;">
                    <span>Meta</span>
                    <span><?= isset($fin['meta_volume']) ? number_format($fin['meta_volume'],1) : '5.000' ?> m³</span>
                </div>
            </div>
        </div>

        <!-- Receita Estimada -->
        <div class="col-md-3">
            <div class="card-dark h-100">
                <div class="card-label">Receita Estimada</div>
                <div class="stat-lg" style="margin: 6px 0 4px;">
                    R$ <?= isset($fin) ? number_format($fin['faturamento_est'],0,',','.') : '—' ?>
                </div>
                <div style="font-size:.7rem; color:var(--mist); margin-bottom:12px;">Custo est.: R$ <?= isset($fin) ? number_format($fin['custo_est'],0,',','.') : '—' ?></div>
                <div style="height:80px;position:relative;"><canvas id="chartFinanceiro"></canvas></div>
            </div>
        </div>

        <!-- Volume por Turno -->
        <div class="col-md-3">
            <div class="card-dark h-100">
                <div class="card-label">Volume por Turno (m³)</div>
                <div style="height:130px;position:relative;"><canvas id="chartTurnos"></canvas></div>
            </div>
        </div>

        <!-- Distribuição temporal -->
        <div class="col-md-3">
            <div class="card-dark h-100">
                <div class="card-label">Distribuição do Tempo (%)</div>
                <div style="height:130px;position:relative;"><canvas id="graficoPizzaTempo"></canvas></div>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════
         BLOCO 2 — INDICADORES DO PERÍODO
    ══════════════════════════════════════════════════════ -->
    <div class="section-label">
        Indicadores Operacionais
        <span class="badge-section">DF · HM · Pi · Pe · UT</span>
    </div>

    <div class="period-wrap no-print">
        <?php foreach([7=>'7 Dias',15=>'15 Dias',30=>'30 Dias',90=>'Trimestre'] as $d=>$lbl):
            $ativo = (isset($per_dias) && $per_dias==$d) ? 'active' : '';
        ?>
        <a href="?periodo=<?=$d?>" class="period-btn <?=$ativo?>"><?=$lbl?></a>
        <?php endforeach; ?>
    </div>

    <div class="ind-row mb-3">
        <?php
        // Dados com fallback seguro
        $ind_safe = isset($ind) ? $ind : [];
        $hcal   = isset($ind_safe['min_cal'])  ? round($ind_safe['min_cal']/60,1)     : 0;
        $df_pct = isset($ind_safe['df_pct'])   ? $ind_safe['df_pct']                  : 0;
        $hm_pct = isset($ind_safe['hm_pct'])   ? $ind_safe['hm_pct']                  : 0;
        $p1_pct = isset($ind_safe['p1_pct'])   ? $ind_safe['p1_pct']                  : 0;
        $p2_pct = isset($ind_safe['p2_pct'])   ? $ind_safe['p2_pct']                  : 0;
        $ut_pct = isset($ind_safe['ut_pct'])   ? $ind_safe['ut_pct']                  : 0;
        $mec_pct= isset($ind_safe['mec_pct'])  ? $ind_safe['mec_pct']                 : (isset($ind_safe['paradas']['mecanica'],$ind_safe['min_cal']) && $ind_safe['min_cal']>0 ? ($ind_safe['paradas']['mecanica']/$ind_safe['min_cal'])*100 : 0);
        $ele_pct= isset($ind_safe['ele_pct'])  ? $ind_safe['ele_pct']                 : (isset($ind_safe['paradas']['eletrica'],$ind_safe['min_cal']) && $ind_safe['min_cal']>0 ? ($ind_safe['paradas']['eletrica']/$ind_safe['min_cal'])*100 : 0);
        $ut_meta= $ut_pct >= 80;
        ?>
        <div class="ind-col">
            <div class="card-label">Horas Calendário</div>
            <div class="stat-md"><?= $hcal ?>h</div>
            <div style="font-size:.6rem;color:var(--mist);margin-top:4px;">Período analisado</div>
        </div>
        <div class="ind-col <?= $df_pct>=90?'meta-ok':($df_pct>=75?'meta-warn':'meta-bad') ?>">
            <div class="card-label">Disp. Física (DF)</div>
            <div class="stat-md" style="color:<?= $df_pct>=90?'var(--success)':($df_pct>=75?'var(--warn)':'var(--danger)') ?>"><?= number_format($df_pct,1) ?>%</div>
            <div class="pbar"><div class="pbar-fill <?= $df_pct>=90?'fill-success':($df_pct>=75?'fill-warning':'fill-danger') ?>" style="width:<?= min(100,$df_pct) ?>%"></div></div>
            <div style="font-size:.6rem;color:var(--mist);margin-top:4px;">HM Impacto</div>
        </div>
        <div class="ind-col">
            <div class="card-label">HM — Manutenção</div>
            <div class="stat-md" style="color:var(--danger)"><?= number_format($hm_pct,1) ?>%</div>
            <div style="font-size:.62rem;color:var(--mist);margin-top:5px;">
                Mec: <?= number_format($mec_pct,1) ?>% &nbsp;·&nbsp; Ele: <?= number_format($ele_pct,1) ?>%
            </div>
        </div>
        <div class="ind-col">
            <div class="card-label">Pi — Operação</div>
            <div class="stat-md" style="color:var(--info)"><?= number_format($p1_pct,1) ?>%</div>
            <div class="pbar"><div class="pbar-fill fill-info" style="width:<?= min(100,$p1_pct) ?>%"></div></div>
        </div>
        <div class="ind-col">
            <div class="card-label">Pe — Itaminas</div>
            <div class="stat-md" style="color:var(--warn)"><?= number_format($p2_pct,1) ?>%</div>
            <div class="pbar"><div class="pbar-fill fill-warning" style="width:<?= min(100,$p2_pct) ?>%"></div></div>
        </div>
        <div class="ind-col <?= $ut_meta?'meta-ok':'meta-warn' ?>">
            <div class="card-label" style="display:flex;justify-content:space-between;align-items:center;">
                Utilização Efetiva
                <span style="font-size:.52rem;background:<?=$ut_meta?'var(--success)':'var(--warn)'?>;color:var(--ink);padding:1px 6px;border-radius:20px;font-weight:700;">META 80%</span>
            </div>
            <div class="stat-lg" style="color:<?= $ut_meta?'var(--success)':'var(--warn)' ?>">
                <?= number_format($ut_pct,1,',','.') ?>%
            </div>
            <div class="pbar">
                <div class="pbar-fill <?= $ut_meta?'fill-success':'fill-warning' ?>" style="width:<?= min(100,$ut_pct) ?>%"></div>
            </div>
            <small style="font-size:.6rem;color:var(--mist);"><?= $ut_meta?'Dentro da meta':'Abaixo da meta' ?></small>
        </div>
    </div>

    <!-- HM Aproveitado -->
    <?php $par = isset($per_res) ? $per_res : []; ?>
    <div class="aprov-strip mb-4 no-print">
        <div style="font-size:.62rem;font-weight:700;text-transform:uppercase;letter-spacing:1px;color:var(--warn);margin-bottom:8px;">
            <i class="bi bi-wrench me-1"></i> HM Aproveitado em Janela Pe (Manutenção Oportunista)
        </div>
        <div style="display:flex;gap:2.5rem;flex-wrap:wrap;font-size:.8rem;">
            <div><span style="color:var(--mist);">Mecânica:</span> <strong style="color:var(--cloud);"><?= isset($par['mecanica_aprov']) ? round($par['mecanica_aprov']/60,1) : '—' ?>h</strong></div>
            <div><span style="color:var(--mist);">Elétrica:</span>  <strong style="color:var(--cloud);"><?= isset($par['eletrica_aprov']) ? round($par['eletrica_aprov']/60,1) : '—' ?>h</strong></div>
            <div><span style="color:var(--mist);">Processo:</span>  <strong style="color:var(--cloud);"><?= isset($par['processo_aprov']) ? round($par['processo_aprov']/60,1) : '—' ?>h</strong></div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════
         BLOCO 3 — GRÁFICOS DO PERÍODO
    ══════════════════════════════════════════════════════ -->
    <div class="section-label">
        Análise Gráfica do Período
        <span class="badge-section">Tendências · Distribuição</span>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-7">
            <div class="card-dark">
                <div class="card-label">Horas Reais por Categoria</div>
                <div style="height:160px;position:relative;"><canvas id="graficoBarrasHoras"></canvas></div>
            </div>
        </div>
        <div class="col-md-5">
            <div class="card-dark">
                <div class="card-label">Evolução Diária — Volume (m³)</div>
                <div style="height:160px;position:relative;"><canvas id="graficoEvolucaoVolume"></canvas></div>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════
         BLOCO 4 — DETALHAMENTO DE PRODUÇÃO
    ══════════════════════════════════════════════════════ -->
    <div class="section-label">
        Detalhamento de Produção
        <span class="badge-section"><?= isset($data_inicio,$data_fim) ? "$data_inicio a $data_fim" : '' ?></span>
    </div>

    <div class="card-dark p-0 mb-4" style="overflow:hidden;">
        <table class="ore-table">
            <thead>
                <tr>
                    <th>Data / Turno</th>
                    <th>Paradas</th>
                    <th style="color:#4CAF50;">High (m³)</th>
                    <th style="color:#E0A84F;">STD (m³)</th>
                    <th style="color:#D94F4F;">Low (m³)</th>
                    <th>Total Real</th>
                    <th>DF %</th>
                    <th>Operador</th>
                    <th class="no-print" style="text-align:center;">Eng.</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $rows_safe = isset($rows) ? $rows : [];
                $modais_eng = '';
                if(empty($rows_safe)):
                ?>
                <tr>
                    <td colspan="9" style="text-align:center;padding:2.5rem;color:var(--mist);">
                        <i class="bi bi-inbox" style="font-size:2rem;display:block;margin-bottom:0.5rem;opacity:0.3;"></i>
                        Nenhum dado encontrado para o período selecionado.
                    </td>
                </tr>
                <?php else: foreach($rows_safe as $idx => $r):
                    // Normaliza campos com fallback seguro
                    $r_data    = $r['data_registro'] ?? $r['data_rdo'] ?? '';
                    $r_turno   = $r['turno'] ?? '—';
                    $r_paradas = $r['min_paradas'] ?? 0;
                    $r_high    = $r['v_high'] ?? 0;
                    $r_std     = $r['v_std']  ?? 0;
                    $r_low     = $r['v_low']  ?? 0;
                    $r_total   = $r['total_m3'] ?? $r['volume_m3'] ?? ($r_high+$r_std+$r_low);
                    $r_df      = $r['df'] ?? 0;
                    $r_oper    = $r['operador'] ?? '—';
                    $df_cor    = $r_df>=90?'var(--success)':($r_df>=75?'var(--warn)':'var(--danger)');
                ?>
                <tr>
                    <td>
                        <strong><?= $r_data ? date('d/m/Y', strtotime($r_data)) : '—' ?></strong>
                        <span class="tag-turno" style="margin-left:6px;"><?= htmlspecialchars($r_turno) ?></span>
                    </td>
                    <td style="color:<?= $r_paradas>30?'var(--danger)':'var(--mist)' ?>;font-weight:600;">
                        <?= round($r_paradas) ?> min
                    </td>
                    <td style="color:var(--success);font-weight:700;"><?= number_format($r_high,1) ?></td>
                    <td style="color:var(--warn);font-weight:700;"><?= number_format($r_std,1) ?></td>
                    <td style="color:var(--danger);font-weight:700;"><?= number_format($r_low,1) ?></td>
                    <td style="font-weight:700;color:var(--white);"><?= number_format($r_total,1) ?></td>
                    <td>
                        <div style="display:flex;align-items:center;gap:7px;">
                            <strong style="font-size:.78rem;color:<?=$df_cor?>"><?= (int)$r_df ?>%</strong>
                            <div class="pbar" style="width:44px;margin:0;">
                                <div class="pbar-fill <?= $r_df>=90?'fill-success':($r_df>=75?'fill-warning':'fill-danger') ?>" style="width:<?= min(100,$r_df) ?>%"></div>
                            </div>
                        </div>
                    </td>
                    <td style="color:var(--mist);font-size:.78rem;"><?= htmlspecialchars($r_oper) ?></td>
                    <td class="no-print" style="text-align:center;">
                        <button class="btn-icon" data-bs-toggle="modal" data-bs-target="#m-<?=$idx?>">
                            <i class="bi bi-search"></i>
                        </button>
                    </td>
                </tr>

                <?php
                // Monta HTML do modal em buffer para evitar divs soltas dentro de <tbody>
                ob_start();
                ?>
                <div class="modal fade" id="m-<?=$idx?>" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-lg">
                        <div class="modal-content border-0">
                            <div class="modal-header-dark d-flex justify-content-between align-items-center">
                                <span style="color:var(--ore);font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:.95rem;letter-spacing:.05em;text-transform:uppercase;">
                                    <i class="bi bi-speedometer2 me-2"></i>
                                    Parâmetros de Engenharia — <?= $r_data ? date('d/m', strtotime($r_data)) : '—' ?> / Turno <?= htmlspecialchars($r_turno) ?>
                                </span>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body-custom">

                                <?php
                                if(function_exists('calcularParametrosEngenharia')) {
                                    calcularParametrosEngenharia($r);
                                } else {
                                    $D = ['ba'=>0.400,'bp1'=>0.350,'bp2'=>0.380,'bp3'=>0.350,'corr'=>0.500,'vib'=>0.220];
                                    $ms = function($rpm,$d) { return $rpm>0 ? (pi()*$d*$rpm)/60 : 0; };
                                    $r['ms_ba']  = $ms($r['ba_01_rpm']??0,  $D['ba']);
                                    $r['ms_bp1'] = $ms($r['bp_01_rpm']??0,  $D['bp1']);
                                    $r['ms_bp2'] = $ms($r['bp_02_rpm']??0,  $D['bp2']);
                                    $r['ms_bp3'] = $ms($r['bp_03_rpm']??0,  $D['bp3']);
                                    $r['ms_corr']= $ms($r['correia_rpm']??0,$D['corr']);
                                    $r['ms_vib'] = $ms($r['vibratorio_rpm']??0,$D['vib']);
                                }
                                $lim_crit = defined('LIMITE_CRITICO_MS') ? LIMITE_CRITICO_MS : 25.0;
                                $msColor = function($ms) use($lim_crit) {
                                    return $ms>=$lim_crit ? 'var(--danger)' : ($ms>20 ? 'var(--warn)' : 'var(--success)');
                                };
                                ?>

                                <!-- Bombas -->
                                <div style="font-size:.62rem;font-weight:700;text-transform:uppercase;letter-spacing:1px;color:var(--mist);margin-bottom:10px;">
                                    <i class="bi bi-water me-1"></i> Sistema de Bombeamento
                                </div>
                                <div class="row g-2 mb-4">
                                    <?php
                                    $bombas = [
                                        'BA 01' => ['rpm'=>$r['ba_01_rpm']??0,  'ms'=>$r['ms_ba']],
                                        'BP 01' => ['rpm'=>$r['bp_01_rpm']??0,  'ms'=>$r['ms_bp1']],
                                        'BP 02' => ['rpm'=>$r['bp_02_rpm']??0,  'ms'=>$r['ms_bp2']],
                                        'BP 03' => ['rpm'=>$r['bp_03_rpm']??0,  'ms'=>$r['ms_bp3']],
                                    ];
                                    foreach($bombas as $nb=>$b):
                                        $cor = $msColor($b['ms']);
                                    ?>
                                    <div class="col-md-3 col-6">
                                        <div class="param-card">
                                            <div class="p-label"><?= $nb ?></div>
                                            <div class="p-val"><?= (int)$b['rpm'] ?></div>
                                            <div class="p-unit">RPM</div>
                                            <div class="p-ms" style="color:<?=$cor?>;background:<?=$cor?>1a;">
                                                <?= number_format($b['ms'],2) ?> m/s
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>

                                <!-- Mecânica & Vibração -->
                                <div style="font-size:.62rem;font-weight:700;text-transform:uppercase;letter-spacing:1px;color:var(--mist);margin-bottom:10px;">
                                    <i class="bi bi-gear me-1"></i> Mecânica &amp; Vibração
                                </div>
                                <div class="row g-2 mb-4">
                                    <?php
                                    $mec_params = [
                                        'Correia'    => ['val'=>$r['correia_rpm']??0,     'ms'=>$r['ms_corr'], 'unit'=>'RPM',  'cor'=>'#d97706'],
                                        'Vibratório' => ['val'=>$r['vibratorio_rpm']??0,  'ms'=>$r['ms_vib'],  'unit'=>'RPM',  'cor'=>'#0891b2'],
                                        'Amplitude'  => ['val'=>$r['amplitude_vibratorio']??0, 'ms'=>null,     'unit'=>'mm',   'cor'=>'#6366f1'],
                                    ];
                                    foreach($mec_params as $nm=>$mp):
                                    ?>
                                    <div class="col-md-4">
                                        <div class="param-card" style="border-left:3px solid <?=$mp['cor']?>;">
                                            <div class="p-label"><?=$nm?></div>
                                            <div class="p-val" style="color:<?=$mp['cor']?>"><?= number_format($mp['val'],2) ?></div>
                                            <div class="p-unit"><?=$mp['unit']?></div>
                                            <?php if($mp['ms']!==null): ?>
                                            <div class="p-ms" style="color:<?=$mp['cor']?>;background:<?=$mp['cor']?>1a;">
                                                <?= number_format($mp['ms'],2) ?> m/s
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>

                                <!-- Rodapé do modal -->
                                <div style="display:flex;justify-content:space-between;align-items:center;background:var(--steel);border-radius:4px;padding:10px 14px;border:1px solid var(--line);">
                                    <div>
                                        <div style="font-size:.6rem;color:var(--mist);text-transform:uppercase;letter-spacing:.1em;">Operador</div>
                                        <div style="font-weight:700;color:var(--white);"><?= htmlspecialchars($r_oper) ?></div>
                                    </div>
                                    <div style="text-align:right;">
                                        <div style="font-size:.6rem;color:var(--mist);text-transform:uppercase;letter-spacing:.1em;">DF do Turno</div>
                                        <div style="font-family:'Barlow Condensed',sans-serif;font-size:1.5rem;font-weight:700;color:<?=$df_cor?>;">
                                            <?= number_format($r_df,1) ?>%
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php $modais_eng .= ob_get_clean(); endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <?= $modais_eng  // Modais renderizados fora do card-dark/table para evitar invalidação de layout ?>

    <!-- ══════════════════════════════════════════════════════
         BLOCO 5 — ÚLTIMO RDO
    ══════════════════════════════════════════════════════ -->
    <?php if(isset($ult) && $ult): ?>
    <div class="section-label">
        Último RDO
        <span class="badge-section">ID #<?= $ult['id'] ?> — <?= isset($ult['data']) ? date('d/m/Y', strtotime($ult['data'])) : '—' ?></span>
    </div>

    <div class="ind-row mb-3">
        <div class="ind-col">
            <div class="card-label">Horas Calendário</div>
            <div class="stat-md"><?= round(($ult['min_cal']??0)/60,1) ?>h</div>
            <small style="font-size:.6rem;color:var(--mist);">
                <?= ($ult['em_andamento']??false) ? 'Turno em andamento' : 'Turno encerrado' ?>
            </small>
        </div>
        <div class="ind-col <?= ($ult['df_pct']??0)>=90?'meta-ok':'meta-warn' ?>">
            <div class="card-label">Disp. Física (DF)</div>
            <div class="stat-md" style="color:var(--success)"><?= number_format($ult['df_pct']??0,1) ?>%</div>
            <div class="pbar"><div class="pbar-fill fill-success" style="width:<?= min(100,$ult['df_pct']??0) ?>%"></div></div>
        </div>
        <div class="ind-col">
            <div class="card-label">Pi — Operação</div>
            <div class="stat-md" style="color:var(--info)"><?= round(($ult['res']['p1']??0)/60,1) ?>h</div>
            <div style="font-size:.65rem;color:var(--mist);"><?= number_format($ult['p1_pct']??0,1) ?>% do calendário</div>
        </div>
        <div class="ind-col">
            <div class="card-label">Pe — Itaminas</div>
            <div class="stat-md" style="color:var(--warn)"><?= round(($ult['res']['p2']??0)/60,1) ?>h</div>
            <div style="font-size:.65rem;color:var(--mist);"><?= number_format($ult['p2_pct']??0,1) ?>% do calendário</div>
        </div>
        <div class="ind-col <?= ($ult['ut_pct']??0)>=80?'meta-ok':'meta-warn' ?>">
            <div class="card-label" style="display:flex;justify-content:space-between;align-items:center;">
                Utilização (UT)
                <span style="font-size:.52rem;background:<?=($ult['ut_pct']??0)>=80?'var(--success)':'var(--warn)'?>;color:var(--ink);padding:1px 6px;border-radius:20px;font-weight:700;">META 80%</span>
            </div>
            <div class="stat-lg" style="color:<?= ($ult['ut_pct']??0)>=80?'var(--success)':'var(--warn)' ?>">
                <?= number_format($ult['ut_pct']??0,1,',','.') ?>%
            </div>
            <div class="pbar">
                <div class="pbar-fill <?= ($ult['ut_pct']??0)>=80?'fill-success':'fill-warning' ?>" style="width:<?= min(100,$ult['ut_pct']??0) ?>%"></div>
            </div>
            <small style="font-size:.6rem;color:var(--mist);"><?= $ult['status_txt']??'' ?></small>
        </div>
    </div>

    <!-- Paradas do Último RDO -->
    <div class="card-dark p-0 mb-4" style="overflow:hidden;">
        <div style="padding:12px 16px;border-bottom:1px solid var(--line);display:flex;align-items:center;gap:0.6rem;">
            <i class="bi bi-clock-history" style="color:var(--ore);"></i>
            <span style="font-family:'Barlow Condensed',sans-serif;font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.12em;color:var(--mist);">
                Paradas do Último RDO
            </span>
        </div>
        <table class="ore-table">
            <thead>
                <tr>
                    <th style="text-align:left;">Área / Tipo</th>
                    <th>Início</th>
                    <th>Término</th>
                    <th>Duração</th>
                    <th>Motivo</th>
                    <th style="text-align:center;">Aprov. Pe</th>
                </tr>
            </thead>
            <tbody>
                <?php if(!empty($ult['paradas'])): foreach($ult['paradas'] as $p):
                    $area_lc = mb_strtolower($p['area']??'','UTF-8');
                    if(strpos($area_lc,'itaminas')!==false)       $tag_style='background:rgba(224,168,79,0.15);color:var(--warn)';
                    elseif(strpos($area_lc,'mecanica')!==false||strpos($area_lc,'eletrica')!==false) $tag_style='background:rgba(217,79,79,0.15);color:var(--danger)';
                    else $tag_style='background:rgba(91,155,213,0.15);color:var(--info)';
                    $h_fim = (!empty($p['horario_retomada'])&&$p['horario_retomada']!=='00:00:00')
                             ? date('H:i',strtotime($p['horario_retomada']))
                             : date('H:i',strtotime($p['hora_termino']??'00:00'));
                ?>
                <tr>
                    <td>
                        <span style="<?=$tag_style?>;font-size:.65rem;font-weight:700;padding:2px 9px;border-radius:20px;display:inline-block;">
                            <?= htmlspecialchars($p['area']??'') ?>
                        </span>
                    </td>
                    <td><?= isset($p['hora_inicio']) ? date('H:i',strtotime($p['hora_inicio'])) : '—' ?></td>
                    <td><?= $h_fim ?></td>
                    <td style="font-weight:700;color:var(--cloud);"><?= round(($p['real_min']??0)/60,1) ?>h</td>
                    <td style="color:var(--mist);font-size:.78rem;"><?= htmlspecialchars($p['motivo']??'') ?></td>
                    <td style="text-align:center;">
                        <?php if(!empty($p['aproveitado_p2'])&&$p['aproveitado_p2']==='Sim'): ?>
                            <i class="bi bi-check-circle-fill" style="color:var(--success)"></i>
                        <?php else: ?>
                            <span style="color:rgba(136,153,170,0.3);">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; else: ?>
                <tr><td colspan="6" style="text-align:center;padding:1.5rem;color:var(--mist);">Nenhum registro de parada.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <!-- ══════════════════════════════════════════════════════
         BLOCO 6 — RESUMO FINANCEIRO
    ══════════════════════════════════════════════════════ -->
    <div class="section-label">
        Resumo Financeiro
        <span class="badge-section">Faturamento · Custo · Margem</span>
    </div>

    <div class="row g-3 mb-4">
        <?php
        $fin_s = isset($fin) ? $fin : [];
        $kpis_fin = [
            ['label'=>'Faturamento Est.',  'val'=>'R$ '.number_format($fin_s['faturamento_est']??0,0,',','.'), 'cor'=>'var(--success)', 'icon'=>'bi-graph-up-arrow'],
            ['label'=>'Custo Est.',         'val'=>'R$ '.number_format($fin_s['custo_est']??0,0,',','.'),       'cor'=>'var(--danger)',  'icon'=>'bi-arrow-down-circle'],
            ['label'=>'Margem Est.',        'val'=>'R$ '.number_format($fin_s['lucro_est']??0,0,',','.'),       'cor'=>'var(--ore)',     'icon'=>'bi-cash-stack'],
            ['label'=>'Atingimento Meta',   'val'=>number_format($fin_s['pct_atingimento']??0,1).'%',          'cor'=>'var(--info)',    'icon'=>'bi-bullseye'],
        ];
        foreach($kpis_fin as $k):
        ?>
        <div class="col-md-3 col-6">
            <div class="card-dark" style="display:flex;align-items:center;gap:1rem;">
                <i class="bi <?=$k['icon']?>" style="font-size:1.8rem;color:<?=$k['cor']?>;opacity:0.7;"></i>
                <div>
                    <div class="card-label"><?=$k['label']?></div>
                    <div class="stat-md" style="color:<?=$k['cor']?>"><?=$k['val']?></div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- ══════════════════════════════════════════════════════
         BLOCO 7 — SLOTS DE EXPANSÃO
         Adicione novos blocos aqui sem quebrar o layout.
    ══════════════════════════════════════════════════════ -->
    <div class="section-label">
        Expansão de Dados
        <span class="badge-section">Pronto para implementação</span>
    </div>

    <div class="row g-3 mb-4">
        <!-- SLOT A: Qualidade do Produto -->
        <div class="col-md-4">
            <div class="expansion-slot" style="min-height:140px;">
                <i class="bi bi-bar-chart-steps"></i>
                <span>Qualidade do Produto</span>
                <div style="font-size:.68rem;color:var(--mist);margin-top:.4rem;">Granulometria · Umidade · Rejeito</div>
            </div>
        </div>
        <!-- SLOT B: Indicadores de Segurança -->
        <div class="col-md-4">
            <div class="expansion-slot" style="min-height:140px;">
                <i class="bi bi-shield-exclamation"></i>
                <span>Indicadores de Segurança</span>
                <div style="font-size:.68rem;color:var(--mist);margin-top:.4rem;">Quase-acidentes · Inspeções · SESMT</div>
            </div>
        </div>
        <!-- SLOT C: Consumo de Insumos -->
        <div class="col-md-4">
            <div class="expansion-slot" style="min-height:140px;">
                <i class="bi bi-fuel-pump"></i>
                <span>Consumo de Insumos</span>
                <div style="font-size:.68rem;color:var(--mist);margin-top:.4rem;">Energia · Combustível · Água</div>
            </div>
        </div>
        <!-- SLOT D: Manutenção Preventiva -->
        <div class="col-md-6">
            <div class="expansion-slot" style="min-height:120px;">
                <i class="bi bi-tools"></i>
                <span>Manutenção Preventiva — Cronograma</span>
                <div style="font-size:.68rem;color:var(--mist);margin-top:.4rem;">Calendário de PM · Horas equipamento · Histórico de ordens</div>
            </div>
        </div>
        <!-- SLOT E: RH / Escala de Turnos -->
        <div class="col-md-6">
            <div class="expansion-slot" style="min-height:120px;">
                <i class="bi bi-people"></i>
                <span>RH / Escala de Turnos</span>
                <div style="font-size:.68rem;color:var(--mist);margin-top:.4rem;">Presença · Horas extras · Absenteísmo</div>
            </div>
        </div>
    </div>

    <!-- PRINT FOOTER -->
    <div class="d-none d-print-block text-center" style="margin-top:40px;padding-top:14px;border-top:1px solid #ccc;font-size:.72rem;color:#888">
        Relatório gerado em <?= date('d/m/Y H:i') ?> · SIGM Master v3.2 · Plus Mineral
    </div>

</main><!-- /main -->

<!-- Bootstrap Bundle (modals) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
/* ── CHART.JS DEFAULTS ────────────────────────────── */
Chart.defaults.font.family = "'Barlow', system-ui";
Chart.defaults.color        = '#8899AA';
// Previne loop infinito de resize: delay de 300ms + redimensionamento suave
Chart.defaults.responsive = true;
Chart.defaults.maintainAspectRatio = false;
Chart.defaults.resizeDelay = 300;

const gridColor  = 'rgba(200,169,110,0.08)';
const tickColor  = '#8899AA';
const scaleOpts  = (axis) => ({
    grid:   { color: axis==='y' ? gridColor : 'transparent' },
    ticks:  { color: tickColor, font: { size: 10 } },
    border: { display: false }
});

/* ── DATA FROM PHP ─────────────────────────────────── */
const finData = {
    ganho_high: <?= isset($fin['ganho_high']) ? (float)$fin['ganho_high'] : 0 ?>,
    ganho_std:  <?= isset($fin['ganho_std'])  ? (float)$fin['ganho_std']  : 0 ?>,
    ganho_low:  <?= isset($fin['ganho_low'])  ? (float)$fin['ganho_low']  : 0 ?>,
};

const turnosData = {
    A: { high: <?= isset($stats_turno['A']['high']) ? (float)$stats_turno['A']['high'] : 0 ?>, std: <?= isset($stats_turno['A']['std']) ? (float)$stats_turno['A']['std'] : 0 ?>, low: <?= isset($stats_turno['A']['low']) ? (float)$stats_turno['A']['low'] : 0 ?> },
    B: { high: <?= isset($stats_turno['B']['high']) ? (float)$stats_turno['B']['high'] : 0 ?>, std: <?= isset($stats_turno['B']['std']) ? (float)$stats_turno['B']['std'] : 0 ?>, low: <?= isset($stats_turno['B']['low']) ? (float)$stats_turno['B']['low'] : 0 ?> },
    C: { high: <?= isset($stats_turno['C']['high']) ? (float)$stats_turno['C']['high'] : 0 ?>, std: <?= isset($stats_turno['C']['std']) ? (float)$stats_turno['C']['std'] : 0 ?>, low: <?= isset($stats_turno['C']['low']) ? (float)$stats_turno['C']['low'] : 0 ?> },
    D: { high: <?= isset($stats_turno['D']['high']) ? (float)$stats_turno['D']['high'] : 0 ?>, std: <?= isset($stats_turno['D']['std']) ? (float)$stats_turno['D']['std'] : 0 ?>, low: <?= isset($stats_turno['D']['low']) ? (float)$stats_turno['D']['low'] : 0 ?> },
};

const periodData = {
    p1:        <?= isset($per_res['p1'])       ? round($per_res['p1']/60,1)        : 0 ?>,
    p2:        <?= isset($per_res['p2'])       ? round($per_res['p2']/60,1)        : 0 ?>,
    mecanica:  <?= isset($per_res['mecanica']) ? round($per_res['mecanica']/60,1)  : 0 ?>,
    eletrica:  <?= isset($per_res['eletrica']) ? round($per_res['eletrica']/60,1)  : 0 ?>,
    processo:  <?= isset($per_res['processo']) ? round($per_res['processo']/60,1)  : 0 ?>,
};

const indData = {
    ut:  <?= isset($ind['ut_pct'])  ? round($ind['ut_pct'],1)  : 0 ?>,
    p1:  <?= isset($ind['p1_pct'])  ? round($ind['p1_pct'],1)  : 0 ?>,
    p2:  <?= isset($ind['p2_pct'])  ? round($ind['p2_pct'],1)  : 0 ?>,
    hm:  <?= isset($ind['hm_pct'])  ? round($ind['hm_pct'],1)  : 0 ?>,
};

// Evolução diária de volume (array de rows)
const rowsVol = <?php
    $dates = []; $vols = [];
    foreach($rows_safe as $r2) {
        $d = $r2['data_registro']??$r2['data_rdo']??'';
        $v = $r2['total_m3']??$r2['volume_m3']??0;
        if($d) { $dates[] = date('d/m',strtotime($d)); $vols[] = round($v,1); }
    }
    echo json_encode(['labels'=>$dates,'data'=>$vols]);
?>;

/* ── CHART: FINANCEIRO (mini bar) ─── */
new Chart(document.getElementById('chartFinanceiro'), {
    type: 'bar',
    data: {
        labels: ['High','STD','Low'],
        datasets: [{
            data: [finData.ganho_high, finData.ganho_std, finData.ganho_low],
            backgroundColor: ['rgba(76,175,80,0.7)','rgba(224,168,79,0.7)','rgba(217,79,79,0.7)'],
            borderRadius: 5, barThickness: 28
        }]
    },
    options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            y: { ...scaleOpts('y'), beginAtZero: true, ticks: { callback: v => 'R$' + v.toLocaleString('pt-BR'), font: {size:9} } },
            x: scaleOpts('x')
        }
    }
});

/* ── CHART: TURNOS (grouped bar) ─── */
new Chart(document.getElementById('chartTurnos'), {
    type: 'bar',
    data: {
        labels: ['T-A','T-B','T-C','T-D'],
        datasets: [
            { label:'High', data:[turnosData.A.high,turnosData.B.high,turnosData.C.high,turnosData.D.high], backgroundColor:'rgba(76,175,80,0.75)',  borderRadius:4 },
            { label:'STD',  data:[turnosData.A.std, turnosData.B.std, turnosData.C.std, turnosData.D.std],  backgroundColor:'rgba(224,168,79,0.75)', borderRadius:4 },
            { label:'Low',  data:[turnosData.A.low, turnosData.B.low, turnosData.C.low, turnosData.D.low],  backgroundColor:'rgba(217,79,79,0.75)',  borderRadius:4 },
        ]
    },
    options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { position:'bottom', labels: { usePointStyle:true, font:{size:9}, color:'#8899AA', padding:10 } } },
        scales: { x: scaleOpts('x'), y: { ...scaleOpts('y'), beginAtZero:true } }
    }
});

/* ── CHART: PIZZA TEMPO ─── */
new Chart(document.getElementById('graficoPizzaTempo'), {
    type: 'doughnut',
    data: {
        labels: ['Produção (UT)','Pi Op.','Pe Ita.','HM Manut.'],
        datasets: [{
            data: [indData.ut, indData.p1, indData.p2, indData.hm],
            backgroundColor: ['rgba(76,175,80,0.8)','rgba(91,155,213,0.8)','rgba(224,168,79,0.8)','rgba(217,79,79,0.8)'],
            borderWidth: 0, hoverOffset: 6
        }]
    },
    options: {
        cutout: '68%', maintainAspectRatio: false,
        plugins: {
            legend: { position:'bottom', labels: { usePointStyle:true, font:{size:9}, color:'#8899AA', padding:8 } }
        }
    }
});

/* ── CHART: BARRAS HORAS ─── */
new Chart(document.getElementById('graficoBarrasHoras'), {
    type: 'bar',
    data: {
        labels: ['Pi (Op)','Pe (Ita)','Mecânica','Elétrica','Processo'],
        datasets: [{
            label: 'Horas (h)',
            data: [periodData.p1, periodData.p2, periodData.mecanica, periodData.eletrica, periodData.processo],
            backgroundColor: [
                'rgba(91,155,213,0.75)','rgba(224,168,79,0.75)',
                'rgba(217,79,79,0.75)','rgba(244,113,116,0.75)','rgba(136,153,170,0.55)'
            ],
            borderRadius: 5
        }]
    },
    options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            y: { ...scaleOpts('y'), beginAtZero:true, title:{display:true,text:'Horas (h)',color:'#8899AA',font:{size:10}} },
            x: scaleOpts('x')
        }
    }
});

/* ── CHART: EVOLUÇÃO VOLUME ─── */
new Chart(document.getElementById('graficoEvolucaoVolume'), {
    type: 'line',
    data: {
        labels: rowsVol.labels.length > 0 ? rowsVol.labels : ['—'],
        datasets: [{
            label: 'Volume (m³)',
            data: rowsVol.data.length > 0 ? rowsVol.data : [0],
            borderColor: '#C8A96E',
            backgroundColor: 'rgba(200,169,110,0.08)',
            borderWidth: 2, pointRadius: 4,
            pointBackgroundColor: '#C8A96E',
            fill: true, tension: 0.35
        }]
    },
    options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            x: scaleOpts('x'),
            y: { ...scaleOpts('y'), beginAtZero:true, title:{display:true,text:'m³',color:'#8899AA',font:{size:10}} }
        }
    }
});
</script>
</body>
</html>