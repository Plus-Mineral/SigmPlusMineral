<?php
/**
 * SIGM PLUS — Relatório de Apresentação Executiva
 * Versão 1.0
 * Formato: Slide deck fullscreen navegável (teclado + clique)
 */
require_once('../auth.php');
checkPageAccess($acesso_gerencial);
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../cfg/logic.php');

// ── Período ──────────────────────────────────────────────────
$f               = resolverFiltroPeriodo();
$data_inicio     = $f['ini'];
$data_fim        = $f['fim'];
$periodo_dias    = $f['periodo'];
$turno           = $f['turno'];

// ── Dados ────────────────────────────────────────────────────
$producao        = carregarDadosProducao($conn, $data_inicio, $data_fim, $turno);
$rows            = $producao['rows'];
$total_geral     = $producao['total_geral'];
$stats_turno     = $producao['stats_turno'];

$fin             = carregarMetasFinanceiro($conn, $producao, $periodo_dias);
$ind             = carregarIndicadoresPeriodo($conn, $periodo_dias);
$evol            = carregarEvolucaoDiariaVolume($conn, $data_inicio, $data_fim);
$top_paradas     = carregarTopParadas($conn, $data_inicio, $data_fim, 5);
$ult             = carregarUltimoRdo($conn);

// ── Helpers de formatação ─────────────────────────────────────
$fmt_n  = fn($v, $dec=1) => number_format((float)$v, $dec, ',', '.');
$fmt_r  = fn($v)         => 'R$ '.number_format((float)$v, 0, ',', '.');
$pct_cor = function($v, $meta=80) {
    if($v >= $meta)         return '#4CAF50';
    if($v >= $meta * 0.85)  return '#E0A84F';
    return '#D94F4F';
};
$label_periodo = match(true) {
    $periodo_dias <= 7  => 'Últimos 7 dias',
    $periodo_dias <= 15 => 'Últimos 15 dias',
    $periodo_dias <= 31 => 'Este mês',
    default             => "Último trimestre",
};

// Query string para preservar filtro entre páginas
$qs_filtro = http_build_query(array_filter([
    'periodo' => $_GET['periodo'] ?? null,
    'turno'   => $_GET['turno'] ?? null,
    'data_ini' => $_GET['data_ini'] ?? null,
    'data_fim' => $_GET['data_fim'] ?? null,
]));
$turno_selecionado = $turno === 'TODOS' ? '' : $turno;
$filtro_periodo = isset($_GET['periodo']) ? (int)$_GET['periodo'] : 0;
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SIGM PLUS | Apresentação Executiva</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://fonts.googleapis.com/css2?family=Barlow:ital,wght@0,300;0,400;0,500;0,600;1,300&family=Barlow+Condensed:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
    /* ══════════════════════════════════════════════════════
       PLUS MINERAL — PRESENTATION DESIGN SYSTEM
    ══════════════════════════════════════════════════════ */
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    :root {
        --ore:        #C8A96E;
        --ore-dk:     #A07840;
        --ore-lt:     rgba(200,169,110,0.12);
        --ink:        #0D1117;
        --slate:      #1A2233;
        --steel:      #263248;
        --mist:       #8899AA;
        --cloud:      #CDD5E0;
        --white:      #F0F4F8;
        --line:       rgba(200,169,110,0.18);
        --line-soft:  rgba(255,255,255,0.06);
        --success:    #4CAF50;
        --success-bg: rgba(76,175,80,0.12);
        --danger:     #D94F4F;
        --danger-bg:  rgba(217,79,79,0.12);
        --info:       #5B9BD5;
        --info-bg:    rgba(91,155,213,0.12);
        --warn:       #E0A84F;
        --warn-bg:    rgba(224,168,79,0.12);
    }

    html, body {
        width: 100%; height: 100%;
        overflow: hidden;
        font-family: 'Barlow', sans-serif;
        background: var(--ink);
        color: var(--cloud);
        user-select: none;
    }

    /* ── GRID BG ── */
    body::before {
        content: '';
        position: fixed; inset: 0;
        background-image:
            repeating-linear-gradient(0deg, transparent, transparent 59px, rgba(255,255,255,0.012) 59px, rgba(255,255,255,0.012) 60px),
            repeating-linear-gradient(90deg, transparent, transparent 59px, rgba(255,255,255,0.012) 59px, rgba(255,255,255,0.012) 60px);
        pointer-events: none; z-index: 0;
    }

    /* ══════════════════════════════════════════════════════
       PRESENTATION SHELL
    ══════════════════════════════════════════════════════ */
    .pres-shell {
        position: fixed; inset: 0;
        display: flex; flex-direction: column;
        z-index: 1;
    }

    /* ── TOP BAR ── */
    .pres-topbar {
        height: 48px; flex-shrink: 0;
        background: var(--slate);
        border-bottom: 1px solid var(--line);
        display: flex; align-items: center;
        padding: 0 1.5rem;
        gap: 1rem;
        z-index: 50;
    }
    .pres-topbar .logo {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 1.15rem; font-weight: 700; color: var(--ore);
        letter-spacing: -0.3px;
        flex-shrink: 0;
    }
    .pres-topbar .logo em { color: var(--info); font-style: normal; }
    .pres-topbar .divider { width: 1px; height: 20px; background: var(--line); flex-shrink: 0; }
    .pres-topbar .period-tag {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 0.7rem; font-weight: 600; letter-spacing: 0.12em;
        text-transform: uppercase; color: var(--mist);
    }
    .pres-topbar .spacer { flex: 1; }
    .pres-topbar .slide-counter {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 0.72rem; font-weight: 700; color: var(--mist);
        letter-spacing: 0.1em;
    }
    .pres-topbar .slide-counter span { color: var(--ore); }

    .topbar-btn {
        display: inline-flex; align-items: center; gap: 0.35rem;
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 0.72rem; font-weight: 700; letter-spacing: 0.1em;
        text-transform: uppercase; color: var(--mist);
        border: 1px solid rgba(200,169,110,0.2);
        background: transparent; border-radius: 3px;
        padding: 4px 10px; cursor: pointer;
        transition: all 0.15s; text-decoration: none;
    }
    .topbar-btn:hover { color: var(--ore); border-color: rgba(200,169,110,0.5); }
    .topbar-btn.primary { background: var(--ore); color: var(--ink); border-color: var(--ore); }
    .topbar-btn.primary:hover { background: var(--ore-dk); }

    /* ── SLIDES VIEWPORT ── */
    .slides-viewport {
        flex: 1; position: relative; overflow: hidden;
    }

    /* ── INDIVIDUAL SLIDE ── */
    .slide {
        position: absolute; inset: 0;
        display: flex; flex-direction: column;
        padding: 0;
        opacity: 0; pointer-events: none;
        transition: opacity 0.35s ease, transform 0.35s ease;
        transform: translateX(40px);
        overflow: hidden;
    }
    .slide.active {
        opacity: 1; pointer-events: all;
        transform: translateX(0);
    }
    .slide.leaving {
        opacity: 0; pointer-events: none;
        transform: translateX(-40px);
        transition: opacity 0.25s ease, transform 0.25s ease;
    }

    /* ── SLIDE HEADER ── */
    .slide-header {
        padding: 1.75rem 2.5rem 1.25rem;
        flex-shrink: 0;
        display: flex; align-items: flex-end; justify-content: space-between;
        border-bottom: 1px solid var(--line);
        background: linear-gradient(to right, rgba(200,169,110,0.04), transparent);
    }
    .slide-eyebrow {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 0.62rem; font-weight: 700; letter-spacing: 0.22em;
        text-transform: uppercase; color: var(--ore);
        margin-bottom: 0.3rem;
    }
    .slide-title {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 1.9rem; font-weight: 700; color: var(--white);
        letter-spacing: -0.02em; line-height: 1;
    }
    .slide-subtitle {
        font-size: 0.8rem; color: var(--mist); margin-top: 0.25rem;
    }
    .slide-tag {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 0.65rem; font-weight: 700; letter-spacing: 0.14em;
        text-transform: uppercase; color: var(--mist);
        background: var(--steel); border: 1px solid var(--line);
        padding: 0.25rem 0.65rem; border-radius: 3px;
    }

    /* ── SLIDE BODY ── */
    .slide-body {
        flex: 1; overflow-y: auto; padding: 1.5rem 2.5rem;
        display: flex; flex-direction: column; gap: 1rem;
    }
    .slide-body::-webkit-scrollbar { width: 5px; }
    .slide-body::-webkit-scrollbar-track { background: transparent; }
    .slide-body::-webkit-scrollbar-thumb { background: var(--steel); border-radius: 3px; }

    /* ── GRID LAYOUTS ── */
    .grid-2   { display: grid; grid-template-columns: 1fr 1fr;       gap: 1rem; }
    .grid-3   { display: grid; grid-template-columns: 1fr 1fr 1fr;   gap: 1rem; }
    .grid-4   { display: grid; grid-template-columns: repeat(4,1fr); gap: 1rem; }
    .grid-1-2 { display: grid; grid-template-columns: 1fr 2fr;       gap: 1rem; }
    .grid-2-1 { display: grid; grid-template-columns: 2fr 1fr;       gap: 1rem; }

    /* ── CARD ── */
    .card {
        background: var(--slate);
        border: 1px solid var(--line);
        border-radius: 5px;
        padding: 1.1rem 1.25rem;
        position: relative;
        overflow: hidden;
    }
    .card.accent-success { border-top: 2px solid var(--success); }
    .card.accent-danger  { border-top: 2px solid var(--danger); }
    .card.accent-warn    { border-top: 2px solid var(--warn); }
    .card.accent-info    { border-top: 2px solid var(--info); }
    .card.accent-ore     { border-top: 2px solid var(--ore); }
    .card.fill           { background: var(--steel); }

    /* ── CARD LABEL ── */
    .card-label {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 0.62rem; font-weight: 700; color: var(--mist);
        text-transform: uppercase; letter-spacing: 0.16em;
        margin-bottom: 0.5rem;
    }

    /* ── KPI NUMBERS ── */
    .kpi-xl {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 3rem; font-weight: 700; letter-spacing: -0.04em;
        line-height: 1;
    }
    .kpi-lg {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 2rem; font-weight: 700; letter-spacing: -0.03em;
        line-height: 1;
    }
    .kpi-md {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 1.5rem; font-weight: 700; letter-spacing: -0.02em;
        line-height: 1;
    }
    .kpi-unit { font-size: 0.75em; font-weight: 400; color: var(--mist); margin-left: 2px; }
    .kpi-sub  { font-size: 0.72rem; color: var(--mist); margin-top: 0.25rem; }

    /* ── PROGRESS BAR ── */
    .pbar { height: 5px; background: var(--steel); border-radius: 3px; margin-top: 8px; }
    .pbar-fill { height: 100%; border-radius: 3px; transition: width 1s ease 0.3s; }
    .fill-success { background: var(--success); }
    .fill-warn    { background: var(--warn); }
    .fill-danger  { background: var(--danger); }
    .fill-info    { background: var(--info); }
    .fill-ore     { background: var(--ore); }

    /* ── INDICATOR ROW ── */
    .ind-strip {
        background: var(--slate); border: 1px solid var(--line); border-radius: 5px;
        display: flex; overflow: hidden;
    }
    .ind-col {
        flex: 1; padding: 1rem 1.1rem; text-align: center;
        border-right: 1px solid var(--line-soft);
    }
    .ind-col:last-child { border-right: none; }

    /* ── PILL ── */
    .pill {
        display: inline-block; font-size: 0.6rem; font-weight: 700;
        letter-spacing: 0.1em; text-transform: uppercase;
        padding: 0.18rem 0.55rem; border-radius: 3px;
    }
    .pill-ok      { background: var(--success-bg); color: var(--success); }
    .pill-warn    { background: var(--warn-bg);    color: var(--warn); }
    .pill-danger  { background: var(--danger-bg);  color: var(--danger); }
    .pill-info    { background: var(--info-bg);    color: var(--info); }
    .pill-ore     { background: var(--ore-lt);     color: var(--ore); }

    /* ── TABLE ── */
    .ore-table { width: 100%; border-collapse: collapse; }
    .ore-table thead th {
        background: var(--steel); color: var(--mist);
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 0.6rem; font-weight: 700; text-transform: uppercase;
        letter-spacing: 0.14em; padding: 8px 12px;
        border-bottom: 1px solid var(--line); white-space: nowrap;
    }
    .ore-table tbody td {
        padding: 8px 12px;
        border-bottom: 1px solid var(--line-soft);
        color: var(--cloud); font-size: 0.8rem; vertical-align: middle;
    }
    .ore-table tbody tr:hover { background: rgba(255,255,255,0.015); }

    /* ── TAG TURNO ── */
    .tag-turno {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 0.65rem; font-weight: 700;
        background: var(--steel); color: var(--ore);
        border: 1px solid var(--line);
        padding: 1px 6px; border-radius: 3px; display: inline-block;
    }

    /* ── SECTION DIVIDER ── */
    .sec-div {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 0.62rem; font-weight: 700; letter-spacing: 0.2em;
        text-transform: uppercase; color: var(--ore);
        display: flex; align-items: center; gap: 0.75rem;
        margin: 0.25rem 0;
    }
    .sec-div::after { content: ''; flex: 1; height: 1px; background: var(--line); }

    /* ── COVER SLIDE ── */
    .cover-bg {
        position: absolute; inset: 0;
        background:
            radial-gradient(ellipse 60% 70% at 30% 50%, rgba(200,169,110,0.07) 0%, transparent 70%),
            radial-gradient(ellipse 40% 50% at 80% 30%, rgba(91,155,213,0.04) 0%, transparent 60%);
        pointer-events: none;
    }
    .cover-content {
        position: relative; z-index: 1;
        display: flex; flex-direction: column;
        justify-content: center; align-items: flex-start;
        height: 100%; padding: 3rem 4rem;
    }
    .cover-eyebrow {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 0.75rem; font-weight: 700; letter-spacing: 0.3em;
        text-transform: uppercase; color: var(--ore);
        margin-bottom: 1rem;
        display: flex; align-items: center; gap: 0.75rem;
    }
    .cover-eyebrow::before { content: ''; width: 24px; height: 2px; background: var(--ore); }
    .cover-title {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 4.5rem; font-weight: 800;
        color: var(--white); letter-spacing: -0.04em;
        line-height: 0.95; margin-bottom: 0.75rem;
    }
    .cover-title em { color: var(--ore); font-style: normal; }
    .cover-subtitle {
        font-size: 1.1rem; font-weight: 300; color: var(--cloud);
        letter-spacing: 0.02em; max-width: 520px; line-height: 1.5;
        margin-bottom: 2.5rem;
    }
    .cover-meta {
        display: flex; gap: 2rem;
    }
    .cover-meta-item .label { font-size: 0.62rem; color: var(--mist); text-transform: uppercase; letter-spacing: 0.14em; }
    .cover-meta-item .val   { font-family: 'Barlow Condensed', sans-serif; font-size: 1rem; font-weight: 700; color: var(--ore); margin-top: 2px; }

    /* ── CLOSING SLIDE ── */
    .closing-content {
        display: flex; flex-direction: column;
        justify-content: center; align-items: center;
        height: 100%; text-align: center;
        position: relative; z-index: 1;
    }
    .closing-icon { font-size: 3rem; color: var(--ore); opacity: 0.5; margin-bottom: 1rem; }
    .closing-title {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 2.5rem; font-weight: 700; color: var(--white);
        margin-bottom: 0.5rem;
    }
    .closing-sub { font-size: 0.85rem; color: var(--mist); margin-bottom: 2rem; }
    .closing-actions { display: flex; gap: 0.75rem; flex-wrap: wrap; justify-content: center; }

    /* ── BOTTOM NAV ── */
    .pres-nav {
        height: 56px; flex-shrink: 0;
        background: var(--slate); border-top: 1px solid var(--line);
        display: flex; align-items: center; justify-content: center;
        gap: 0.5rem; padding: 0 1.5rem;
        position: relative;
    }
    .nav-btn {
        display: flex; align-items: center; gap: 0.4rem;
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 0.75rem; font-weight: 700; letter-spacing: 0.1em;
        text-transform: uppercase; padding: 7px 18px; border-radius: 4px;
        border: 1px solid var(--line); background: var(--steel);
        color: var(--mist); cursor: pointer; transition: all 0.15s;
        margin-right: 10px;
    }
    .nav-btn:hover { border-color: var(--ore); color: var(--ore); background: var(--ore-lt); }
    .nav-btn:disabled { opacity: 0.3; cursor: not-allowed; pointer-events: none; }
    .nav-btn.primary { background: var(--ore); color: var(--ink); border-color: var(--ore); margin-left: 150px; }
    .nav-btn.primary:hover { background: var(--ore-dk); }

    /* Dot indicators */
    .nav-dots {
        display: flex; gap: 5px; align-items: center;
        position: absolute; left: 50%; transform: translateX(-50%);
    }
    .dot {
        width: 6px; height: 6px; border-radius: 50%;
        background: var(--steel); border: 1px solid rgba(200,169,110,0.2);
        cursor: pointer; transition: all 0.2s;
    }
    .dot.active { background: var(--ore); border-color: var(--ore); width: 18px; border-radius: 3px; }
    .dot:hover:not(.active) { background: var(--mist); }

    /* Progress line */
    .progress-line {
        position: absolute; top: 0; left: 0;
        height: 2px; background: var(--ore);
        transition: width 0.35s ease;
    }

    /* ── CHART WRAPPERS ── */
    .chart-wrap { position: relative; }
    .chart-wrap canvas { display: block; }

    /* ── PRINT ── */
    @media print {
        .pres-topbar, .pres-nav { display: none !important; }
        .slides-viewport { position: static; overflow: visible; }
        .slide { position: static; opacity: 1; pointer-events: all; transform: none; page-break-after: always; min-height: 90vh; }
        body, html { overflow: visible; }
    }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<div class="pres-shell">

    <!-- ── TOP BAR ── -->
    <div class="pres-topbar">
        <div class="logo">SIGM <em>PLUS</em></div>
        <a href="relatorio_executivo.php<?= $qs_filtro ? '?'.$qs_filtro : '' ?>" class="topbar-btn" style="margin-left: 10px; border: none;">
        <i class="bi bi-arrow-left-short" style="font-size: 1.2rem;"></i> Sair
    </a>
        <div class="divider"></div>
        <div class="period-tag">
            <i class="bi bi-calendar3" style="margin-right:4px;"></i>
            <?= htmlspecialchars($label_periodo) ?> &nbsp;·&nbsp;
            <?= date('d/m/Y', strtotime($data_inicio)) ?> → <?= date('d/m/Y', strtotime($data_fim)) ?>
        </div>
        <div class="pres-filtro" style="display:flex;gap:3px;margin-left:.75rem;align-items:center;">
            <?php foreach([7=>'7d',15=>'15d',30=>'30d',90=>'90d'] as $d=>$l):
                $active = $periodo_dias == $d;
                $url = '?' . http_build_query(array_filter(array_merge($_GET, ['periodo'=>$d])));
            ?>
            <a href="<?= $url ?>" class="topbar-btn" style="padding:3px 8px;font-size:.65rem;<?= $active ? 'background:var(--ore);color:var(--ink);border-color:var(--ore);' : '' ?>"><?= $l ?></a>
            <?php endforeach; ?>
            <span class="divider" style="margin:0 6px;"></span>
            <?php
            $turno_opts = [''=>'Todos','A'=>'A','B'=>'B','C'=>'C','D'=>'D'];
            foreach($turno_opts as $tv=>$tl):
                $active = $turno === ($tv ?: 'TODOS') || ($turno === 'TODOS' && $tv === '');
                $url2 = '?' . http_build_query(array_filter(array_merge($_GET, $tv ? ['turno'=>$tv] : ['turno'=>''])));
            ?>
            <a href="<?= $url2 ?>" class="topbar-btn" style="padding:3px 8px;font-size:.65rem;<?= $active ? 'background:var(--ore);color:var(--ink);border-color:var(--ore);' : '' ?>"><?= $tl ?></a>
            <?php endforeach; ?>
        </div>
        <div class="spacer"></div>
        <div class="slide-counter">Slide <span id="counterCurrent">1</span> / <span id="counterTotal">—</span></div>
        <div class="divider"></div>
        <a href="relatorio_performance.php" class="topbar-btn">
            <i class="bi bi-table"></i> Detalhado
        </a>
        <button onclick="window.print()" class="topbar-btn">
            <i class="bi bi-printer"></i> Imprimir
        </button>
        <button class="topbar-btn primary" onclick="toggleFullscreen()">
            <i class="bi bi-fullscreen" id="fsIcon"></i> Fullscreen
        </button>
    </div>

    <!-- ════════════════════════════════════════ SLIDES -->
    <div class="slides-viewport" id="slidesViewport">

        <!-- ════ SLIDE 1 — CAPA ════ -->
        <div class="slide active" data-slide="1">
            <div class="cover-bg"></div>
            <div class="cover-content">
                <div class="cover-eyebrow">Plus Mineral · SIGM Master v3.2</div>
                <div class="cover-title">
                    Relatório de<br>
                    <em>Performance</em><br>
                    Executivo
                </div>
                <div class="cover-subtitle">
                    Análise integrada de produção, disponibilidade física,
                    indicadores operacionais e resultados financeiros.
                </div>
                <div class="cover-meta">
                    <div class="cover-meta-item">
                        <div class="label">Período</div>
                        <div class="val"><?= htmlspecialchars($label_periodo) ?></div>
                    </div>
                    <div class="cover-meta-item">
                        <div class="label">Data Geração</div>
                        <div class="val"><?= date('d/m/Y H:i') ?></div>
                    </div>
                    <div class="cover-meta-item">
                        <div class="label">Turno Filtro</div>
                        <div class="val"><?= $turno === 'TODOS' ? 'Todos' : 'Turno '.$turno ?></div>
                    </div>
                    <div class="cover-meta-item">
                        <div class="label">Registros (RDO)</div>
                        <div class="val"><?= count($rows) ?></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ════ SLIDE 2 — RESUMO EXECUTIVO ════ -->
        <div class="slide" data-slide="2">
            <div class="slide-header">
                <div>
                    <div class="slide-eyebrow">01 · Resumo Executivo</div>
                    <div class="slide-title">Principais KPIs do Período</div>
                    <div class="slide-subtitle">Visão geral · Produção · Disponibilidade · Financeiro</div>
                </div>
                <span class="slide-tag"><?= htmlspecialchars($label_periodo) ?></span>
            </div>
            <div class="slide-body">
                <?php
                $ut_pct  = $ind['ut_pct']  ?? 0;
                $df_pct  = $ind['df_pct']  ?? 0;
                $pct_at  = $fin['pct_atingimento'] ?? 0;
                $margem  = $fin['margem_pct'] ?? 0;
                ?>
                <div class="grid-4">
                    <!-- Volume Total -->
                    <div class="card accent-ore">
                        <div class="card-label">Volume Total</div>
                        <div class="kpi-xl" style="color:var(--ore);">
                            <?= $fmt_n($total_geral, 0) ?><span class="kpi-unit">m³</span>
                        </div>
                        <div class="kpi-sub">Meta: <?= $fmt_n($fin['meta_volume'] ?? 0, 0) ?> m³</div>
                        <div class="pbar">
                            <div class="pbar-fill fill-ore" style="width:<?= min(100,$pct_at) ?>%;"></div>
                        </div>
                        <div style="display:flex;justify-content:space-between;margin-top:6px;font-size:.68rem;color:var(--mist);">
                            <span>Atingimento</span>
                            <strong style="color:var(--ore);"><?= $fmt_n($pct_at) ?>%</strong>
                        </div>
                    </div>
                    <!-- Utilização -->
                    <div class="card <?= $ut_pct>=80?'accent-success':($ut_pct>=70?'accent-warn':'accent-danger') ?>">
                        <div class="card-label">Utilização (UT) <span class="pill pill-ore" style="float:right;">Meta 80%</span></div>
                        <div class="kpi-xl" style="color:<?= $pct_cor($ut_pct) ?>;">
                            <?= $fmt_n($ut_pct) ?><span class="kpi-unit">%</span>
                        </div>
                        <div class="kpi-sub"><?= $ut_pct>=80?'✔ Dentro da meta':'✖ Abaixo da meta' ?></div>
                        <div class="pbar" style="margin-top:10px;">
                            <div class="pbar-fill <?= $ut_pct>=80?'fill-success':($ut_pct>=70?'fill-warn':'fill-danger') ?>" style="width:<?= min(100,$ut_pct) ?>%;"></div>
                        </div>
                    </div>
                    <!-- DF -->
                    <div class="card <?= $df_pct>=90?'accent-success':($df_pct>=75?'accent-warn':'accent-danger') ?>">
                        <div class="card-label">Disp. Física (DF) <span class="pill pill-ore" style="float:right;">Meta 90%</span></div>
                        <div class="kpi-xl" style="color:<?= $pct_cor($df_pct,90) ?>;">
                            <?= $fmt_n($df_pct) ?><span class="kpi-unit">%</span>
                        </div>
                        <div class="kpi-sub">HM acum.: <?= $fmt_n(($ind['hm_pct']??0)) ?>% do calendário</div>
                        <div class="pbar" style="margin-top:10px;">
                            <div class="pbar-fill <?= $df_pct>=90?'fill-success':($df_pct>=75?'fill-warn':'fill-danger') ?>" style="width:<?= min(100,$df_pct) ?>%;"></div>
                        </div>
                    </div>
                    <!-- Receita -->
                    <div class="card accent-info">
                        <div class="card-label">Receita Estimada</div>
                        <div class="kpi-lg" style="color:var(--info);margin:4px 0;">
                            <?= $fmt_r($fin['faturamento_est']??0) ?>
                        </div>
                        <div class="kpi-sub">Custo: <?= $fmt_r($fin['custo_est']??0) ?></div>
                        <div style="margin-top:8px;display:flex;justify-content:space-between;font-size:.72rem;">
                            <span style="color:var(--mist);">Margem Est.</span>
                            <strong style="color:var(--success);"><?= $fmt_n($margem) ?>%</strong>
                        </div>
                    </div>
                </div>

                <!-- Indicadores operacionais numa linha -->
                <div class="ind-strip">
                    <?php
                    $ind_cols = [
                        ['Horas Cal.', round(($ind['min_cal']??0)/60,1).'h', 'var(--cloud)', ''],
                        ['Pi — Op.',   $fmt_n($ind['p1_pct']??0).'%',        'var(--info)',   'fill-info'],
                        ['Pe — Ita.',  $fmt_n($ind['p2_pct']??0).'%',        'var(--warn)',   'fill-warn'],
                        ['HM Total',  $fmt_n($ind['hm_pct']??0).'%',        'var(--danger)', 'fill-danger'],
                        ['Mecânica',  $fmt_n($ind['mec_pct']??0).'%',       'var(--danger)', 'fill-danger'],
                        ['Elétrica',  $fmt_n($ind['ele_pct']??0).'%',       '#F09090',       'fill-danger'],
                    ];
                    foreach($ind_cols as [$lbl,$val,$cor,$pf]):
                    ?>
                    <div class="ind-col">
                        <div class="card-label"><?= $lbl ?></div>
                        <div class="kpi-md" style="color:<?= $cor ?>;"><?= $val ?></div>
                        <?php if($pf): ?>
                        <div class="pbar"><div class="pbar-fill <?= $pf ?>" style="width:<?= min(100,(float)$val) ?>%;"></div></div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Volume por qualidade -->
                <div class="grid-3">
                    <?php
                    $qual = [
                        ['High','success',$producao['total_high']??0,PRECO_HIGH],
                        ['STD', 'warn',   $producao['total_std'] ??0,PRECO_STD],
                        ['Low', 'danger', $producao['total_low'] ??0,PRECO_LOW],
                    ];
                    foreach($qual as [$nome,$cls,$vol,$preco]):
                        $pct_vol = $total_geral > 0 ? ($vol/$total_geral)*100 : 0;
                    ?>
                    <div class="card fill">
                        <div class="card-label"><?= $nome ?> <small style="color:var(--mist);font-size:.6rem;">R$ <?= $preco ?>/m³</small></div>
                        <div class="kpi-md" style="color:var(--<?= $cls ?>);"><?= $fmt_n($vol,0) ?><span class="kpi-unit">m³</span></div>
                        <div class="kpi-sub"><?= $fmt_n($pct_vol) ?>% do total &nbsp;·&nbsp; <?= $fmt_r($vol*$preco) ?></div>
                        <div class="pbar"><div class="pbar-fill fill-<?= $cls ?>" style="width:<?= min(100,$pct_vol) ?>%;"></div></div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- ════ SLIDE 3 — PRODUÇÃO POR TURNO ════ -->
        <div class="slide" data-slide="3">
            <div class="slide-header">
                <div>
                    <div class="slide-eyebrow">02 · Produção</div>
                    <div class="slide-title">Desempenho por Turno</div>
                    <div class="slide-subtitle">Volume acumulado · Média por turno · Distribuição High/STD/Low</div>
                </div>
                <span class="slide-tag"><?= count($rows) ?> RDOs analisados</span>
            </div>
            <div class="slide-body">
                <div class="grid-2">
                    <div>
                        <!-- Tabela resumo por turno -->
                        <div class="sec-div" style="margin-bottom:.75rem;">Resumo por Turno</div>
                        <div class="card p-0" style="overflow:hidden;">
                            <table class="ore-table">
                                <thead>
                                    <tr>
                                        <th>Turno</th>
                                        <th>RDOs</th>
                                        <th style="color:#4CAF50;">High m³</th>
                                        <th style="color:#E0A84F;">STD m³</th>
                                        <th style="color:#D94F4F;">Low m³</th>
                                        <th>Total</th>
                                        <th>Média/RDO</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
foreach(['A','B','C','D'] as $t):
    $st = $stats_turno[$t] ?? [
        'high' => 0, 
        'std' => 0, 
        'low' => 0, 
        'total' => 0, 
        'qtd_rdos' => 0 //
    ];
    $tot_t = ($st['high'] ?? 0) + ($st['std'] ?? 0) + ($st['low'] ?? 0);
?>
    <tr>
        <td><span class="tag-turno"><?= $t ?></span></td>
        <td style="color:var(--mist);"><?= $st['qtd_rdos'] ?? 0 ?></td>
        
        <td style="color:var(--success);font-weight:700;"><?= $fmt_n($st['high'] ?? 0, 0) ?></td>
        <td style="color:var(--warn);font-weight:700;"><?= $fmt_n($st['std'] ?? 0, 0) ?></td>
        <td style="color:var(--danger);font-weight:700;"><?= $fmt_n($st['low'] ?? 0, 0) ?></td>
        
        <td style="font-weight:700;color:var(--white);"><?= $fmt_n($tot_t, 0) ?></td>
        
        <td style="color:var(--mist);">
            <?php 
                $qtd = $st['qtd_rdos'] ?? 0;
                echo ($qtd > 0) ? $fmt_n($tot_t / $qtd, 1) : '—'; 
            ?>
        </td>
    </tr>
<?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- Últimos RDOs -->
                        <div class="sec-div" style="margin:1rem 0 .75rem;">Últimas Produções</div>
                        <div class="card p-0" style="overflow:hidden;">
                            <table class="ore-table">
                                <thead>
                                    <tr>
                                        <th>Data</th>
                                        <th>Turno</th>
                                        <th>Total m³</th>
                                        <th>DF %</th>
                                        <th>Paradas</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach(array_slice($rows, 0, 6) as $r):
                                        $df_r = (float)($r['df']??0);
                                    ?>
                                    <tr>
                                        <td><?= $r['data_registro'] ? date('d/m', strtotime($r['data_registro'])) : '—' ?></td>
                                        <td><span class="tag-turno"><?= htmlspecialchars($r['turno']??'—') ?></span></td>
                                        <td style="font-weight:700;color:var(--white);"><?= $fmt_n($r['total_m3']??0) ?></td>
                                        <td style="color:<?= $pct_cor($df_r,90) ?>;font-weight:600;"><?= $fmt_n($df_r) ?>%</td>
                                        <td style="color:<?= ($r['min_paradas']??0)>30?'var(--danger)':'var(--mist)' ?>;"><?= round($r['min_paradas']??0) ?> min</td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Gráficos -->
                    <div style="display:flex;flex-direction:column;gap:1rem;">
                        <div class="card" style="flex:1;">
                            <div class="card-label">Volume por Turno — High/STD/Low (m³)</div>
                            <div class="chart-wrap" style="height:180px;">
                                <canvas id="chartTurnos"></canvas>
                            </div>
                        </div>
                        <div class="card" style="flex:1;">
                            <div class="card-label">Evolução Diária de Volume (m³)</div>
                            <div class="chart-wrap" style="height:150px;">
                                <canvas id="chartEvolucao"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ════ SLIDE 4 — DISPONIBILIDADE & PARADAS ════ -->
        <div class="slide" data-slide="4">
            <div class="slide-header">
                <div>
                    <div class="slide-eyebrow">03 · Disponibilidade</div>
                    <div class="slide-title">DF · HM · Principais Paradas</div>
                    <div class="slide-subtitle">Impacto de manutenção · Distribuição do tempo · Aproveitamento Pe</div>
                </div>
                <span class="slide-tag">DF Meta: 90%</span>
            </div>
            <div class="slide-body">
                <div class="grid-3" style="align-items:start;">
                    <!-- KPIs DF/HM -->
                    <div style="display:flex;flex-direction:column;gap:1rem;">
                        <div class="card <?= $df_pct>=90?'accent-success':($df_pct>=75?'accent-warn':'accent-danger') ?>">
                            <div class="card-label">Disponibilidade Física (DF)</div>
                            <div class="kpi-xl" style="color:<?= $pct_cor($df_pct,90) ?>;"><?= $fmt_n($df_pct) ?><span class="kpi-unit">%</span></div>
                            <div class="pbar"><div class="pbar-fill <?= $df_pct>=90?'fill-success':($df_pct>=75?'fill-warn':'fill-danger') ?>" style="width:<?= min(100,$df_pct) ?>%;"></div></div>
                            <div class="kpi-sub" style="margin-top:6px;">Meta: 90% &nbsp;·&nbsp; <?= $df_pct>=90?'✔ Atingida':'✖ Não atingida' ?></div>
                        </div>
                        <div class="card accent-danger">
                            <div class="card-label">HM Manutenção</div>
                            <div class="kpi-lg" style="color:var(--danger);"><?= $fmt_n($ind['hm_pct']??0) ?><span class="kpi-unit">%</span></div>
                            <div style="margin-top:8px;font-size:.72rem;">
                                <div style="display:flex;justify-content:space-between;margin-bottom:4px;"><span style="color:var(--mist);">Mecânica</span><strong style="color:#F09090;"><?= $fmt_n($ind['mec_pct']??0) ?>%</strong></div>
                                <div style="display:flex;justify-content:space-between;"><span style="color:var(--mist);">Elétrica</span><strong style="color:#F09090;"><?= $fmt_n($ind['ele_pct']??0) ?>%</strong></div>
                            </div>
                        </div>
                        <div class="card fill">
                            <div class="card-label"><i class="bi bi-wrench" style="color:var(--warn);"></i> HM Aproveitado (Pe)</div>
                            <div style="font-size:.75rem;display:flex;flex-direction:column;gap:4px;margin-top:4px;">
                                <?php foreach([['Mecânica',$ind['mecanica_aprov']??0],['Elétrica',$ind['eletrica_aprov']??0],['Processo',$ind['processo_aprov']??0]] as [$cat,$min]): ?>
                                <div style="display:flex;justify-content:space-between;">
                                    <span style="color:var(--mist);"><?= $cat ?></span>
                                    <strong style="color:var(--warn);"><?= round($min/60,1) ?>h</strong>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Gráfico pizza -->
                    <div class="card" style="display:flex;flex-direction:column;">
                        <div class="card-label">Distribuição do Tempo (%)</div>
                        <div class="chart-wrap" style="flex:1;min-height:200px;">
                            <canvas id="chartPizza"></canvas>
                        </div>
                    </div>

                    <!-- Top paradas -->
                    <div>
                        <div class="sec-div" style="margin-bottom:.75rem;">Top <?= count($top_paradas) ?> Motivos de Parada</div>
                        <?php if(empty($top_paradas)): ?>
                        <div class="card fill" style="text-align:center;padding:2rem;color:var(--mist);">
                            <i class="bi bi-check-circle" style="font-size:1.5rem;display:block;margin-bottom:.5rem;color:var(--success);opacity:.5;"></i>
                            Nenhum dado de parada
                        </div>
                        <?php else: foreach($top_paradas as $i=>$p):
                            $maxMin = $top_paradas[0]['total_min'];
                            $pct_bar = $maxMin>0 ? ($p['total_min']/$maxMin)*100 : 0;
                        ?>
                        <div class="card fill" style="margin-bottom:0.5rem;padding:.8rem 1rem;">
                            <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:4px;">
                                <div>
                                    <div style="font-size:.78rem;font-weight:600;color:var(--white);"><?= htmlspecialchars($p['motivo']) ?></div>
                                    <div style="font-size:.65rem;color:var(--mist);"><?= htmlspecialchars($p['area']) ?> · <?= $p['ocorrencias'] ?> ocorr.</div>
                                </div>
                                <strong style="font-size:.85rem;color:var(--danger);white-space:nowrap;margin-left:.5rem;"><?= $p['total_h'] ?>h</strong>
                            </div>
                            <div class="pbar" style="height:3px;">
                                <div class="pbar-fill fill-danger" style="width:<?= $pct_bar ?>%;"></div>
                            </div>
                        </div>
                        <?php endforeach; endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- ════ SLIDE 5 — FINANCEIRO ════ -->
        <div class="slide" data-slide="5">
            <div class="slide-header">
                <div>
                    <div class="slide-eyebrow">04 · Financeiro</div>
                    <div class="slide-title">Receita · Custo · Margem</div>
                    <div class="slide-subtitle">Estimativa baseada em volumes e preços por qualidade de minério</div>
                </div>
                <span class="slide-tag">Estimado</span>
            </div>
            <div class="slide-body">
                <div class="grid-3">
                    <div class="card accent-success" style="text-align:center;padding:1.5rem;">
                        <div class="card-label">Receita Estimada</div>
                        <div class="kpi-xl" style="color:var(--success);margin:8px 0;"><?= $fmt_r($fin['faturamento_est']??0) ?></div>
                        <div class="kpi-sub">High+STD+Low combinados</div>
                    </div>
                    <div class="card accent-danger" style="text-align:center;padding:1.5rem;">
                        <div class="card-label">Custo Estimado</div>
                        <div class="kpi-xl" style="color:var(--danger);margin:8px 0;"><?= $fmt_r($fin['custo_est']??0) ?></div>
                        <div class="kpi-sub">R$ <?= CUSTO_M3 ?>/m³ · <?= $fmt_n($total_geral,0) ?> m³</div>
                    </div>
                    <div class="card accent-ore" style="text-align:center;padding:1.5rem;">
                        <div class="card-label">Margem / Lucro Est.</div>
                        <div class="kpi-xl" style="color:var(--ore);margin:8px 0;"><?= $fmt_r($fin['lucro_est']??0) ?></div>
                        <div class="kpi-sub">Margem: <?= $fmt_n($fin['margem_pct']??0) ?>%</div>
                    </div>
                </div>

                <div class="grid-2">
                    <!-- Receita por qualidade -->
                    <div class="card">
                        <div class="card-label">Receita por Qualidade</div>
                        <div class="chart-wrap" style="height:200px;">
                            <canvas id="chartFinRecQual"></canvas>
                        </div>
                    </div>
                    <!-- Meta x Realizado -->
                    <div class="card">
                        <div class="card-label">Meta de Volume vs. Realizado</div>
                        <div style="display:flex;flex-direction:column;gap:1rem;margin-top:.5rem;">
                            <?php
                            $items_meta = [
                                ['Realizado', $total_geral,             'var(--ore)',     $total_geral],
                                ['Meta',      $fin['meta_volume']??0,  'var(--mist)',    $fin['meta_volume']??0],
                                ['High',      $producao['total_high']??0,'var(--success)',$fin['meta_volume']??0],
                                ['STD',       $producao['total_std'] ??0,'var(--warn)',   $fin['meta_volume']??0],
                                ['Low',       $producao['total_low'] ??0,'var(--danger)', $fin['meta_volume']??0],
                            ];
                            $meta_ref = max($fin['meta_volume']??0, $total_geral, 1);
                            foreach($items_meta as [$nm,$val,$cor,$_]):
                                $pct_w = ($val/$meta_ref)*100;
                            ?>
                            <div>
                                <div style="display:flex;justify-content:space-between;font-size:.72rem;margin-bottom:4px;">
                                    <span style="color:var(--mist);"><?= $nm ?></span>
                                    <strong style="color:<?= $cor ?>"><?= $fmt_n($val,0) ?> m³</strong>
                                </div>
                                <div class="pbar" style="height:6px;">
                                    <div class="pbar-fill" style="width:<?= min(100,$pct_w) ?>%;background:<?= $cor ?>;"></div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ════ SLIDE 6 — ÚLTIMO RDO ════ -->
        <div class="slide" data-slide="6">
            <div class="slide-header">
                <div>
                    <div class="slide-eyebrow">05 · Último RDO</div>
                    <div class="slide-title">Detalhes do Turno Recente</div>
                    <div class="slide-subtitle">
                        <?php if($ult): ?>
                        ID #<?= $ult['id'] ?> &nbsp;·&nbsp;
                        <?= date('d/m/Y', strtotime($ult['data'])) ?> &nbsp;·&nbsp;
                        Turno <?= htmlspecialchars($ult['turno']) ?> &nbsp;·&nbsp;
                        <?= $ult['em_andamento'] ? '🔴 Em andamento' : '⬛ Encerrado' ?>
                        <?php else: ?>
                        Nenhum RDO encontrado
                        <?php endif; ?>
                    </div>
                </div>
                <?php if($ult): ?>
                <span class="pill <?= $ult['ut_pct']>=80?'pill-ok':'pill-warn' ?>" style="font-size:.7rem;padding:.3rem .8rem;">
                    <?= htmlspecialchars($ult['status_txt']) ?>
                </span>
                <?php endif; ?>
            </div>
            <div class="slide-body">
                <?php if(!$ult): ?>
                <div class="card fill" style="text-align:center;padding:3rem;color:var(--mist);">
                    <i class="bi bi-inbox" style="font-size:2rem;display:block;margin-bottom:.5rem;opacity:.3;"></i>
                    Nenhum RDO disponível
                </div>
                <?php else: ?>
                <div class="grid-4">
                    <?php
                    $rdo_kpis = [
                        ['Horas Cal.', round($ult['min_cal']/60,1).'h',        'var(--cloud)',   ''],
                        ['Util. (UT)', $fmt_n($ult['ut_pct']).'%',             $pct_cor($ult['ut_pct']), $ult['ut_pct']>=80?'fill-success':'fill-warn'],
                        ['Disp. (DF)', $fmt_n($ult['df_pct']).'%',             $pct_cor($ult['df_pct'],90), $ult['df_pct']>=90?'fill-success':'fill-warn'],
                        ['Volume',     $fmt_n($ult['total_m3']).' m³',         'var(--ore)',     'fill-ore'],
                    ];
                    foreach($rdo_kpis as [$lbl,$val,$cor,$pf]):
                    ?>
                    <div class="card fill">
                        <div class="card-label"><?= $lbl ?></div>
                        <div class="kpi-lg" style="color:<?= $cor ?>;"><?= $val ?></div>
                        <?php if($pf): ?>
                        <div class="pbar"><div class="pbar-fill <?= $pf ?>" style="width:<?= min(100,(float)$val) ?>%;"></div></div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Parâmetros de engenharia -->
                <div class="sec-div">Parâmetros de Engenharia — Velocidades Periféricas</div>
                <div class="grid-4" style="grid-template-columns:repeat(6,1fr);">
                    <?php
                    $bombas_rdo = [
                        ['BA 01', $ult['ms_ba']??0,  '#4CAF50'],
                        ['BP 01', $ult['ms_bp1']??0, '#5B9BD5'],
                        ['BP 02', $ult['ms_bp2']??0, '#5B9BD5'],
                        ['BP 03', $ult['ms_bp3']??0, '#5B9BD5'],
                        ['Correia',$ult['ms_corr']??0,'#d97706'],
                        ['Vibrat.',$ult['ms_vib']??0, '#6366f1'],
                    ];
                    $lim = defined('LIMITE_CRITICO_MS') ? LIMITE_CRITICO_MS : 25.0;
                    foreach($bombas_rdo as [$nb,$ms,$cor]):
                        $status_ms = $ms>=$lim?'pill-danger':($ms>=$lim*0.8?'pill-warn':'pill-ok');
                    ?>
                    <div class="card fill" style="text-align:center;padding:.8rem .6rem;">
                        <div style="font-size:.6rem;color:var(--mist);text-transform:uppercase;letter-spacing:.1em;"><?= $nb ?></div>
                        <div style="font-family:'Barlow Condensed',sans-serif;font-size:1.4rem;font-weight:700;color:<?= $cor ?>;margin:3px 0;"><?= $fmt_n($ms,2) ?></div>
                        <div style="font-size:.58rem;color:var(--mist);">m/s</div>
                        <span class="pill <?= $status_ms ?>" style="margin-top:4px;font-size:.55rem;"><?= $ms>=$lim?'CRÍTICO':($ms>=$lim*0.8?'ALERTA':'OK') ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Paradas do turno -->
                <?php if(!empty($ult['paradas'])): ?>
                <div class="sec-div">Paradas do Turno</div>
                <div class="card p-0" style="overflow:hidden;">
                    <table class="ore-table">
                        <thead>
                            <tr>
                                <th>Área / Tipo</th>
                                <th>Início</th>
                                <th>Término</th>
                                <th>Duração</th>
                                <th>Motivo</th>
                                <th style="text-align:center;">Aprov. Pe</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($ult['paradas'] as $p):
                                $al = mb_strtolower($p['area']??'','UTF-8');
                                if(str_contains($al,'itaminas'))   $tag='background:rgba(224,168,79,.15);color:var(--warn)';
                                elseif(str_contains($al,'mecanica')||str_contains($al,'mecânica')||str_contains($al,'eletrica')||str_contains($al,'elétrica'))
                                                                    $tag='background:rgba(217,79,79,.15);color:var(--danger)';
                                else                                $tag='background:rgba(91,155,213,.15);color:var(--info)';
                                $h_fim = (!empty($p['horario_retomada'])&&$p['horario_retomada']!=='00:00:00')
                                         ? date('H:i',strtotime($p['horario_retomada']))
                                         : (isset($p['hora_termino']) ? date('H:i',strtotime($p['hora_termino'])) : '—');
                            ?>
                            <tr>
                                <td><span style="<?=$tag?>;font-size:.62rem;font-weight:700;padding:2px 8px;border-radius:20px;display:inline-block;"><?= htmlspecialchars($p['area']??'') ?></span></td>
                                <td><?= isset($p['hora_inicio']) ? date('H:i',strtotime($p['hora_inicio'])) : '—' ?></td>
                                <td><?= $h_fim ?></td>
                                <td style="font-weight:700;"><?= round(($p['real_min']??0)/60,1) ?>h</td>
                                <td style="color:var(--mist);font-size:.75rem;"><?= htmlspecialchars($p['motivo']??'') ?></td>
                                <td style="text-align:center;">
                                    <?= (!empty($p['aproveitado_p2'])&&$p['aproveitado_p2']==='Sim')
                                        ? '<i class="bi bi-check-circle-fill" style="color:var(--success);"></i>'
                                        : '<span style="color:rgba(136,153,170,.3);">—</span>'
                                    ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- ════ SLIDE 7 — ENCERRAMENTO ════ -->
        <div class="slide" data-slide="7">
            <div class="cover-bg"></div>
            <div class="closing-content">
                <div class="closing-icon"><i class="bi bi-bar-chart-line-fill"></i></div>
                <div class="closing-title">Obrigado</div>
                <div class="closing-sub">
                    Relatório gerado em <?= date('d/m/Y \à\s H:i') ?> · SIGM Master v3.2 · Plus Mineral
                </div>
                <div class="closing-actions">
                    <a href="relatorio_performance.php" class="topbar-btn primary">
                        <i class="bi bi-table"></i> Ver Detalhado
                    </a>
                    <button onclick="window.print()" class="topbar-btn">
                        <i class="bi bi-file-earmark-pdf"></i> Exportar PDF
                    </button>
                    <a href="../dashboard.php" class="topbar-btn">
                        <i class="bi bi-grid-1x2"></i> Dashboard
                    </a>
                </div>
                <!-- Mini resumo final -->
                <div style="display:flex;gap:2rem;margin-top:2rem;flex-wrap:wrap;justify-content:center;">
                    <?php
                    $resumo_final = [
                        ['Total Produzido', $fmt_n($total_geral,0).' m³', 'var(--ore)'],
                        ['Utilização (UT)', $fmt_n($ut_pct).'%',          $pct_cor($ut_pct)],
                        ['Disp. Física',   $fmt_n($df_pct).'%',           $pct_cor($df_pct,90)],
                        ['Receita Est.',   $fmt_r($fin['faturamento_est']??0), 'var(--info)'],
                    ];
                    foreach($resumo_final as [$lbl,$val,$cor]):
                    ?>
                    <div style="text-align:center;">
                        <div style="font-family:'Barlow Condensed',sans-serif;font-size:1.6rem;font-weight:700;color:<?= $cor ?>;"><?= $val ?></div>
                        <div style="font-size:.65rem;color:var(--mist);text-transform:uppercase;letter-spacing:.12em;"><?= $lbl ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

    </div><!-- /slides-viewport -->

    <!-- ── BOTTOM NAV ── -->
    <div class="pres-nav">
        <div class="progress-line" id="progressLine"></div>
        <button class="nav-btn" id="btnPrev" onclick="prevSlide()">
            <i class="bi bi-chevron-left"></i> Anterior
        </button>
        <div class="nav-dots" id="navDots"></div>
        <button class="nav-btn primary" id="btnNext" onclick="nextSlide()">
            Próximo <i class="bi bi-chevron-right"></i>
        </button>
    </div>

</div><!-- /pres-shell -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
/* ══════════════════════════════════════════════════════
   PRESENTATION ENGINE
══════════════════════════════════════════════════════ */
const slides    = document.querySelectorAll('.slide');
const totalSlides = slides.length;
let current = 0;
let chartsInit = {}; // tracks which slide charts are built

document.getElementById('counterTotal').textContent = totalSlides;

/* ── DOTS ── */
const dotsEl = document.getElementById('navDots');
slides.forEach((_, i) => {
    const dot = document.createElement('div');
    dot.className = 'dot' + (i === 0 ? ' active' : '');
    dot.onclick = () => goTo(i);
    dotsEl.appendChild(dot);
});

function updateNav() {
    const dots = dotsEl.querySelectorAll('.dot');
    dots.forEach((d, i) => d.classList.toggle('active', i === current));
    document.getElementById('counterCurrent').textContent = current + 1;
    document.getElementById('btnPrev').disabled = current === 0;
    document.getElementById('btnNext').disabled = current === totalSlides - 1;
    document.getElementById('btnNext').textContent = current === totalSlides - 2
        ? ' Encerrar ' : '';
    document.getElementById('btnNext').innerHTML = current === totalSlides - 2
        ? 'Encerrar <i class="bi bi-check-lg"></i>'
        : 'Próximo <i class="bi bi-chevron-right"></i>';
    // Progress line
    const pct = ((current + 1) / totalSlides) * 100;
    document.getElementById('progressLine').style.width = pct + '%';
}

function goTo(idx) {
    if (idx < 0 || idx >= totalSlides) return;
    slides[current].classList.remove('active');
    slides[current].classList.add('leaving');
    setTimeout(() => slides[current].classList.remove('leaving'), 350);
    current = idx;
    slides[current].classList.add('active');
    updateNav();
    // Lazy-init charts for this slide
    setTimeout(() => buildChartsForSlide(current), 100);
}

function nextSlide() { goTo(current + 1); }
function prevSlide() { goTo(current - 1); }

/* ── KEYBOARD ── */
document.addEventListener('keydown', e => {
    if (e.key === 'ArrowRight' || e.key === 'ArrowDown' || e.key === ' ') { e.preventDefault(); nextSlide(); }
    if (e.key === 'ArrowLeft'  || e.key === 'ArrowUp')                    { e.preventDefault(); prevSlide(); }
    if (e.key === 'f' || e.key === 'F') toggleFullscreen();
});

/* ── SWIPE ── */
let touchStartX = 0;
document.addEventListener('touchstart', e => touchStartX = e.touches[0].clientX, {passive:true});
document.addEventListener('touchend',   e => {
    const dx = e.changedTouches[0].clientX - touchStartX;
    if (Math.abs(dx) > 60) dx < 0 ? nextSlide() : prevSlide();
});

/* ── FULLSCREEN ── */
function toggleFullscreen() {
    if (!document.fullscreenElement) {
        document.documentElement.requestFullscreen();
        document.getElementById('fsIcon').className = 'bi bi-fullscreen-exit';
    } else {
        document.exitFullscreen();
        document.getElementById('fsIcon').className = 'bi bi-fullscreen';
    }
}

/* ══════════════════════════════════════════════════════
   CHART.JS — LAZY INIT PER SLIDE
══════════════════════════════════════════════════════ */
Chart.defaults.font.family = "'Barlow', system-ui";
Chart.defaults.color        = '#8899AA';

const gridColor = 'rgba(200,169,110,0.07)';
const scaleY = {
    grid:   { color: gridColor },
    ticks:  { color: '#8899AA', font:{size:10} },
    border: { display: false }
};
const scaleX = {
    grid:   { display: false },
    ticks:  { color: '#8899AA', font:{size:10} },
    border: { display: false }
};

// ── PHP DATA → JS ──
const turnosData = {
    A: { high: <?= (float)($stats_turno['A']['high']??0) ?>, std: <?= (float)($stats_turno['A']['std']??0) ?>, low: <?= (float)($stats_turno['A']['low']??0) ?> },
    B: { high: <?= (float)($stats_turno['B']['high']??0) ?>, std: <?= (float)($stats_turno['B']['std']??0) ?>, low: <?= (float)($stats_turno['B']['low']??0) ?> },
    C: { high: <?= (float)($stats_turno['C']['high']??0) ?>, std: <?= (float)($stats_turno['C']['std']??0) ?>, low: <?= (float)($stats_turno['C']['low']??0) ?> },
    D: { high: <?= (float)($stats_turno['D']['high']??0) ?>, std: <?= (float)($stats_turno['D']['std']??0) ?>, low: <?= (float)($stats_turno['D']['low']??0) ?> },
};

const evolucao = <?= json_encode([
    'labels'  => $evol['labels'],
    'volumes' => $evol['volumes'],
    'metas'   => $evol['metas'],
]) ?>;

const indPct = {
    ut:  <?= round($ind['ut_pct'] ??0,1) ?>,
    p1:  <?= round($ind['p1_pct'] ??0,1) ?>,
    p2:  <?= round($ind['p2_pct'] ??0,1) ?>,
    hm:  <?= round($ind['hm_pct'] ??0,1) ?>,
};

const finData = {
    high: <?= round($fin['ganho_high']??0,0) ?>,
    std:  <?= round($fin['ganho_std'] ??0,0) ?>,
    low:  <?= round($fin['ganho_low'] ??0,0) ?>,
};

function buildChartsForSlide(idx) {
    if (chartsInit[idx]) return;
    chartsInit[idx] = true;

    // SLIDE 3 — Produção por turno
    if (idx === 2) {
        new Chart(document.getElementById('chartTurnos'), {
            type: 'bar',
            data: {
                labels: ['T-A','T-B','T-C','T-D'],
                datasets: [
                    { label:'High', data:[turnosData.A.high,turnosData.B.high,turnosData.C.high,turnosData.D.high], backgroundColor:'rgba(76,175,80,.75)',  borderRadius:4 },
                    { label:'STD',  data:[turnosData.A.std, turnosData.B.std, turnosData.C.std, turnosData.D.std],  backgroundColor:'rgba(224,168,79,.75)', borderRadius:4 },
                    { label:'Low',  data:[turnosData.A.low, turnosData.B.low, turnosData.C.low, turnosData.D.low],  backgroundColor:'rgba(217,79,79,.75)',  borderRadius:4 },
                ]
            },
            options: {
                responsive:true, maintainAspectRatio:false,
                plugins:{ legend:{ position:'bottom', labels:{usePointStyle:true,font:{size:10},color:'#8899AA',padding:8} } },
                scales:{ x:scaleX, y:{ ...scaleY, beginAtZero:true } }
            }
        });

        if (evolucao.labels.length > 0) {
            new Chart(document.getElementById('chartEvolucao'), {
                type: 'line',
                data: {
                    labels: evolucao.labels,
                    datasets: [
                        {
                            label:'Volume (m³)',
                            data: evolucao.volumes,
                            borderColor:'#C8A96E', backgroundColor:'rgba(200,169,110,.08)',
                            borderWidth:2, pointRadius:3, pointBackgroundColor:'#C8A96E',
                            fill:true, tension:0.35
                        },
                        {
                            label:'Meta diária',
                            data: evolucao.metas,
                            borderColor:'rgba(91,155,213,.4)', borderDash:[5,4],
                            borderWidth:1.5, pointRadius:0, fill:false
                        }
                    ]
                },
                options: {
                    responsive:true, maintainAspectRatio:false,
                    plugins:{ legend:{ position:'bottom', labels:{usePointStyle:true,font:{size:9},color:'#8899AA',padding:6} } },
                    scales:{ x:scaleX, y:{ ...scaleY, beginAtZero:true } }
                }
            });
        }
    }

    // SLIDE 4 — DF & Paradas
    if (idx === 3) {
        new Chart(document.getElementById('chartPizza'), {
            type: 'doughnut',
            data: {
                labels: ['Produção (UT)','Pi Oper.','Pe Ita.','HM Manut.'],
                datasets: [{
                    data: [indPct.ut, indPct.p1, indPct.p2, indPct.hm],
                    backgroundColor: ['rgba(76,175,80,.8)','rgba(91,155,213,.8)','rgba(224,168,79,.8)','rgba(217,79,79,.8)'],
                    borderWidth:0, hoverOffset:8
                }]
            },
            options: {
                cutout:'66%', maintainAspectRatio:false,
                plugins:{ legend:{ position:'bottom', labels:{usePointStyle:true,font:{size:10},color:'#8899AA',padding:8} } }
            }
        });
    }

    // SLIDE 5 — Financeiro
    if (idx === 4) {
        new Chart(document.getElementById('chartFinRecQual'), {
            type: 'bar',
            data: {
                labels: ['High','STD','Low'],
                datasets: [{
                    label:'Receita (R$)',
                    data: [finData.high, finData.std, finData.low],
                    backgroundColor: ['rgba(76,175,80,.75)','rgba(224,168,79,.75)','rgba(217,79,79,.75)'],
                    borderRadius:6, barThickness:40
                }]
            },
            options: {
                responsive:true, maintainAspectRatio:false,
                plugins:{ legend:{display:false} },
                scales: {
                    x: scaleX,
                    y: { ...scaleY, beginAtZero:true, ticks:{ callback:v=>'R$'+v.toLocaleString('pt-BR'), font:{size:9} } }
                }
            }
        });
    }
}

// Init first slide
updateNav();
buildChartsForSlide(0);
</script>
</body>
</html>