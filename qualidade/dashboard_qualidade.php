<?php
require_once('../auth.php');
checkPageAccess($acesso_qualidade); 
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../helpers/qualidade.php');

$hoje = date('Y-m-d');
$periodosRelatorio = periodosRelatorioQualidade();
$periodoSelecionado = is_string($_GET['periodo'] ?? null) && isset($periodosRelatorio[$_GET['periodo']])
    ? $_GET['periodo']
    : 'mensal';
$dataFinalRelatorio = $hoje;
$dataInicialRelatorio = $periodosRelatorio[$periodoSelecionado]['dias'] !== null
    ? (new DateTimeImmutable($hoje))->modify('-' . ($periodosRelatorio[$periodoSelecionado]['dias'] - 1) . ' days')->format('Y-m-d')
    : null;
$relatorioQualidade = obterRelatorioQualidade($conn, $dataInicialRelatorio, $dataInicialRelatorio !== null ? $dataFinalRelatorio : null);
$reportJson = json_encode(
    $relatorioQualidade,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
);
$formatarPercentual = static fn($valor): string => $valor === null
    ? '—'
    : number_format((float)$valor, 2, ',', '.') . '%';

// 1. MÉDIAS GERAIS (QUÍMICA)
$sql_media = "SELECT AVG(concentrado_fe) as media_fe
              FROM qualidade WHERE data_amostra = ?";
$stmt = $conn->prepare($sql_media);
$stmt->bind_param("s", $hoje);
$stmt->execute();
$dados = $stmt->get_result()->fetch_assoc();
$valor_gauge = $dados['media_fe'] ?? 0;

$distribuicaoQualidade = obterDistribuicaoProducaoQualidade($conn, $hoje);
$prod_qualidade = [
    'high' => $distribuicaoQualidade['high'],
    'std' => $distribuicaoQualidade['std'],
    'low' => $distribuicaoQualidade['low'],
    'unclassified' => $distribuicaoQualidade['unclassified'],
];
$detalhes_producao = [];
foreach ($distribuicaoQualidade['details'] as $categoria => $detalhes) {
    $detalhes_producao[$categoria] = [];
    foreach ($detalhes as $detalhe) {
        $detalhes_producao[$categoria][] = [
            'turno' => $detalhe['turno'],
            'amostra' => $detalhe['sample_time'] instanceof DateTimeImmutable
                ? $detalhe['sample_time']->format('H:i')
                : 'Sem amostra',
            'janela' => $detalhe['start']->format('d/m H:i') . ' – ' . $detalhe['end']->format('d/m H:i'),
            'teor' => $detalhe['grade'],
            'paradas' => $detalhe['stopped_minutes'],
            'vol' => $detalhe['volume'],
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Qualidade | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <script type="text/javascript" src="https://www.gstatic.com/charts/loader.js"></script>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --ore:        #C8A96E;
            --ore-dk:     #A07840;
            --ore-lt:     rgba(200, 169, 110, 0.12);
            --ink:        #0D1117;
            --slate:      #1A2233;
            --steel:      #263248;
            --steel-lt:   #2e3d56;
            --mist:       #8899AA;
            --cloud:      #CDD5E0;
            --white:      #F0F4F8;
            --border:     rgba(200, 169, 110, 0.15);
            --border-soft: rgba(255,255,255,0.05);
            --success:    #3DAB6A;
            --success-bg: rgba(61,171,106,0.10);
            --warn:       #E8A838;
            --warn-bg:    rgba(232,168,56,0.12);
            --danger:     #D94F4F;
            --danger-bg:  rgba(217,79,79,0.10);
        }

        html { scroll-behavior: smooth; }

        body {
            font-family: 'Barlow', sans-serif;
            background-color: var(--ink);
            color: var(--cloud);
            min-height: 100vh;
        }

        body::before {
            content: '';
            position: fixed;
            inset: 0;
            background-image:
                repeating-linear-gradient(0deg, transparent, transparent 59px, rgba(255,255,255,0.018) 59px, rgba(255,255,255,0.018) 60px),
                repeating-linear-gradient(90deg, transparent, transparent 59px, rgba(255,255,255,0.018) 59px, rgba(255,255,255,0.018) 60px);
            pointer-events: none;
            z-index: 0;
        }

        /* TOPBAR */
        .topbar {
            position: sticky; top: 0; z-index: 100;
            background: var(--slate);
            border-bottom: 1px solid var(--border);
            padding: 0 2rem; height: 60px;
            display: flex; align-items: center; justify-content: space-between;
        }
        .topbar-brand { display: flex; align-items: center; gap: 0.75rem; }
        .topbar-brand .sigm { font-family: 'Barlow Condensed', sans-serif; font-size: 1.6rem; font-weight: 700; color: var(--ore); letter-spacing: -0.01em; }
        .topbar-brand .divider-v { width: 1px; height: 24px; background: var(--border); }
        .topbar-brand .module-name { font-family: 'Barlow Condensed', sans-serif; font-size: 0.8rem; font-weight: 600; letter-spacing: 0.18em; text-transform: uppercase; color: var(--mist); }
        .topbar-nav { display: flex; align-items: center; gap: 0.5rem; }

        .btn-nav {
            display: inline-flex; align-items: center; gap: 0.4rem;
            padding: 0.4rem 0.9rem;
            font-family: 'Barlow Condensed', sans-serif; font-size: 0.82rem; font-weight: 600;
            letter-spacing: 0.1em; text-transform: uppercase; text-decoration: none;
            border-radius: 4px; border: 1px solid transparent;
            transition: all 0.2s; cursor: pointer; background: transparent;
        }
        .btn-nav-ghost { color: var(--mist); border-color: var(--border-soft); }
        .btn-nav-ghost:hover { color: var(--white); border-color: var(--border); background: rgba(255,255,255,0.04); }
        .btn-nav-ore { color: var(--ink); background: var(--ore); border-color: var(--ore); }
        .btn-nav-ore:hover { background: var(--ore-dk); border-color: var(--ore-dk); color: var(--ink); }
        .btn-nav-outline { color: var(--ore); border-color: var(--border); }
        .btn-nav-outline:hover { background: var(--ore-lt); border-color: var(--ore); }

        /* MAIN */
        .main { position: relative; z-index: 1; padding: 2rem; max-width: 1400px; margin: 0 auto; }

        /* PAGE HEADER */
        .page-header { display: flex; align-items: flex-start; justify-content: space-between; margin-bottom: 2rem; padding-bottom: 1.5rem; border-bottom: 1px solid var(--border); animation: fadeUp 0.5s ease both; }
        .page-header h1 { font-family: 'Barlow Condensed', sans-serif; font-size: 2rem; font-weight: 700; color: var(--white); letter-spacing: -0.01em; line-height: 1; }
        .page-header p { font-size: 0.82rem; color: var(--mist); margin-top: 0.35rem; }
        .ore-rule { width: 36px; height: 2px; background: var(--ore); margin: 0.6rem 0; }

        /* GRID */
        .dash-grid {
            display: grid;
            grid-template-columns: 380px 1fr;
            gap: 1.5rem;
            animation: fadeUp 0.5s 0.05s ease both;
        }

        /* PANEL */
        .panel {
            background: var(--slate);
            border: 1px solid var(--border);
            border-radius: 6px;
            overflow: hidden;
        }
        .panel-header {
            padding: 0.9rem 1.25rem;
            border-bottom: 1px solid var(--border-soft);
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 0.78rem;
            font-weight: 600;
            letter-spacing: 0.18em;
            text-transform: uppercase;
            color: var(--mist);
        }
        .panel-body { padding: 1.5rem; }
        .quality-report { margin-top:1.5rem; }
        .report-toolbar { display:flex; align-items:flex-end; justify-content:space-between; gap:1rem; flex-wrap:wrap; padding:1rem 1.25rem; border-bottom:1px solid var(--border-soft); }
        .report-toolbar p { color:var(--mist); font-size:.8rem; }
        .report-filter { display:flex; align-items:flex-end; gap:.55rem; flex-wrap:wrap; }
        .report-filter label { display:grid; gap:.3rem; color:var(--mist); font-size:.68rem; text-transform:uppercase; letter-spacing:.08em; }
        .report-filter select { min-width:190px; padding:.55rem .65rem; color:var(--white); background:var(--steel); border:1px solid var(--border); border-radius:4px; font:inherit; }
        .report-filter button { min-height:36px; padding:.5rem .75rem; color:var(--ink); background:var(--ore); border:0; border-radius:4px; font:600 .78rem 'Barlow Condensed',sans-serif; cursor:pointer; }
        .report-charts { display:grid; grid-template-columns:1fr; gap:1rem; padding:1.25rem; }
        .report-chart-card { min-width:0; background:var(--steel); border:1px solid var(--border-soft); border-radius:5px; padding:1rem; }
        .report-chart-head { display:flex; justify-content:space-between; align-items:center; gap:.75rem; flex-wrap:wrap; margin-bottom:.5rem; }
        .report-chart-head h3 { color:var(--white); font:600 .9rem 'Barlow Condensed',sans-serif; text-transform:uppercase; letter-spacing:.08em; }
        .report-chart-head select { padding:.4rem .55rem; color:var(--white); background:var(--slate); border:1px solid var(--border); border-radius:4px; }
        .report-chart-head label { display:flex; align-items:center; gap:.5rem; color:var(--mist); font-size:.72rem; }
        .report-chart-head .muted { color:var(--mist); font-size:.72rem; }
        .report-chart { width:100%; min-height:330px; }
        .report-table-wrap { overflow:auto; padding:0 1.25rem 1.25rem; }
        .report-table { width:100%; border-collapse:collapse; font-size:.77rem; }
        .report-table th { padding:.65rem .5rem; color:var(--mist); background:var(--steel); border-bottom:1px solid var(--border); text-align:center; white-space:nowrap; }
        .report-table td { padding:.55rem .5rem; border-bottom:1px solid var(--border-soft); text-align:center; white-space:nowrap; }
        .report-table .flow-name { color:var(--white); font-weight:600; text-align:left; }
        .report-table .date-cell { color:var(--ore); font-weight:600; }
        .report-table .recovery-cell { color:var(--white); font-weight:700; font-size:.9rem; }
        .report-empty { padding:2rem; color:var(--mist); text-align:center; }

        /* GAUGE WRAPPER */
        .gauge-wrapper {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
            padding: 1rem 0;
        }

        #gauge_div { display: flex; justify-content: center; align-items: center; }

        .gauge-value {
            text-align: center;
        }
        .gauge-value-num {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 2.8rem;
            font-weight: 700;
            letter-spacing: -0.02em;
            line-height: 1;
            color: var(--ore);
        }
        .gauge-value-label {
            font-size: 0.68rem;
            letter-spacing: 0.18em;
            text-transform: uppercase;
            color: var(--mist);
            margin-top: 0.3rem;
        }

        /* META CHIPS */
        .meta-chips {
            display: flex;
            gap: 0.5rem;
            justify-content: center;
            flex-wrap: wrap;
            padding: 0.75rem 1.25rem;
            border-top: 1px solid var(--border-soft);
        }
        .meta-chip {
            display: flex;
            flex-direction: column;
            align-items: center;
            background: var(--steel);
            border: 1px solid var(--border-soft);
            border-radius: 4px;
            padding: 0.5rem 0.9rem;
            min-width: 90px;
        }
        .meta-chip-label { font-size: 0.65rem; letter-spacing: 0.12em; text-transform: uppercase; color: var(--mist); }
        .meta-chip-val { font-family: 'Barlow Condensed', sans-serif; font-size: 1.1rem; font-weight: 700; margin-top: 0.15rem; }
        .meta-chip-val.ok { color: var(--success); }
        .meta-chip-val.warn { color: var(--warn); }
        .meta-chip-val.bad { color: var(--danger); }

        /* GRADE CARDS */
        .grade-list { display: flex; flex-direction: column; gap: 0.75rem; }

        .grade-card {
            background: var(--steel);
            border: 1px solid var(--border-soft);
            border-left: 3px solid transparent;
            border-radius: 4px;
            padding: 1rem 1.25rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
        }
        .grade-card:hover { background: var(--steel-lt); border-color: transparent; }
        .grade-card.high { border-left-color: var(--success); }
        .grade-card.high:hover { border-left-color: var(--success); }
        .grade-card.std  { border-left-color: var(--warn); }
        .grade-card.std:hover  { border-left-color: var(--warn); }
        .grade-card.low  { border-left-color: var(--danger); }
        .grade-card.low:hover  { border-left-color: var(--danger); }
        .grade-card.unclassified { border-left-color: var(--mist); }
        .grade-card.unclassified .grade-card-label { color: var(--mist); }
        .grade-card.unclassified:hover { border-left-color: var(--cloud); }

        .grade-card-label {
            font-size: 0.7rem;
            font-weight: 600;
            letter-spacing: 0.14em;
            text-transform: uppercase;
        }
        .grade-card-sub { font-size: 0.72rem; color: var(--mist); margin-top: 0.15rem; }
        .grade-card.high .grade-card-label { color: var(--success); }
        .grade-card.std  .grade-card-label { color: var(--warn); }
        .grade-card.low  .grade-card-label { color: var(--danger); }

        .grade-card-value {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 1.6rem;
            font-weight: 700;
            color: var(--white);
            letter-spacing: -0.01em;
            text-align: right;
        }
        .grade-card-unit { font-size: 0.8rem; font-weight: 400; color: var(--mist); margin-left: 0.2rem; }
        .grade-note { margin-top:.85rem; color:var(--mist); font-size:.75rem; line-height:1.45; }

        .grade-card-arrow { color: var(--mist); font-size: 0.85rem; margin-left: 0.5rem; }

        /* ACTION BUTTONS */
        .action-row { display: flex; gap: 0.75rem; margin-top: 1.25rem; flex-wrap: wrap; }

        /* MODAL */
        .modal-content {
            background: var(--slate) !important;
            border: 1px solid var(--border) !important;
            color: var(--cloud) !important;
            font-family: 'Barlow', sans-serif;
        }
        .modal-header {
            background: var(--steel) !important;
            border-bottom: 1px solid var(--border-soft) !important;
            padding: 1rem 1.25rem !important;
        }
        .modal-title {
            font-family: 'Barlow Condensed', sans-serif !important;
            font-size: 0.9rem !important;
            font-weight: 700 !important;
            letter-spacing: 0.14em !important;
            text-transform: uppercase !important;
            color: var(--white) !important;
        }
        .modal-header .btn-close,
        .modal-header .btn-close-white { filter: invert(1) opacity(0.5) !important; }
        .modal-footer { background: var(--ink) !important; border-top: 1px solid var(--border-soft) !important; }

        /* Modal table */
        .modal-table { width: 100%; border-collapse: collapse; font-size: 0.85rem; }
        .modal-table thead th {
            padding: 0.6rem 1rem;
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 0.7rem; font-weight: 600;
            letter-spacing: 0.14em; text-transform: uppercase;
            color: var(--mist);
            background: var(--steel);
            border-bottom: 1px solid var(--border-soft);
        }
        .modal-table tbody tr { border-bottom: 1px solid var(--border-soft); }
        .modal-table tbody tr:hover { background: rgba(255,255,255,0.03); }
        .modal-table tbody td { padding: 0.65rem 1rem; color: var(--cloud); vertical-align: middle; }
        .modal-table .text-end { text-align: right; font-family: 'Barlow Condensed', sans-serif; font-size: 1rem; font-weight: 700; color: var(--white); }
        .modal-table .empty-row td { text-align: center; padding: 2.5rem; color: var(--mist); }

        /* Proj badge */
        .proj-badge {
            font-size: 0.65rem; font-weight: 700; letter-spacing: 0.1em;
            background: rgba(200,169,110,0.12); border: 1px solid rgba(200,169,110,0.2);
            color: var(--ore); padding: 0.1rem 0.4rem; border-radius: 3px;
            margin-left: 0.3rem; vertical-align: middle;
        }

        /* ANIMATIONS */
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(12px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        /* RESPONSIVE */
        @media (max-width: 900px) {
            .dash-grid { grid-template-columns: 1fr; }
            .page-header { flex-wrap:wrap; gap:1rem; }
            .topbar { padding: 0 1rem; }
            .main { padding: 1rem; }
        }
        @media (max-width: 640px) {
            .report-chart { min-height:280px; }
            .report-table-wrap { padding:0 .6rem .8rem; }
            .report-toolbar { padding:.85rem; }
            .report-charts { padding:.65rem; }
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
        <span class="module-name">Qualidade</span>
    </div>
    <nav class="topbar-nav">
        <a href="../dashboard.php" class="btn-nav btn-nav-ghost">
            <i class="bi bi-house-door"></i> <span>Início</span>
        </a>
        <a href="listar_amostras.php" class="btn-nav btn-nav-ghost">
            <i class="bi bi-list-check"></i> <span>Histórico</span>
        </a>
        <a href="cadastrar_qualidade.php" class="btn-nav btn-nav-ore">
            <i class="bi bi-plus-circle"></i> <span>Nova Análise</span>
        </a>
    </nav>
</header>

<!-- MAIN -->
<main class="main">

    <!-- PAGE HEADER -->
    <div class="page-header">
        <div>
            <p style="font-size:0.72rem;letter-spacing:0.18em;text-transform:uppercase;color:var(--mist)">Plus Mineral</p>
            <div class="ore-rule"></div>
            <h1>Dashboard de Qualidade</h1>
            <p>Análise química · <?= date('d/m/Y') ?></p>
        </div>
        <a href="evolucao_qualidade.php" class="btn-nav btn-nav-outline">
            <i class="bi bi-graph-up"></i> Evolução em linhas
        </a>
    </div>

    <!-- DASH GRID -->
    <div class="dash-grid">

        <!-- LEFT: GAUGE -->
        <div class="panel">
            <div class="panel-header"><i class="bi bi-speedometer2" style="margin-right:0.4rem"></i>Média de Teor de Fe — Hoje</div>
            <div class="panel-body">
                <div class="gauge-wrapper">
                    <div id="gauge_div" style="height:220px;width:100%"></div>
                    <div class="gauge-value">
                        <div class="gauge-value-num"><?= number_format($valor_gauge, 2, ',', '.') ?>%</div>
                        <div class="gauge-value-label">Teor Médio Atual</div>
                    </div>
                </div>
            </div>
            <div class="meta-chips">
                <div class="meta-chip">
                    <span class="meta-chip-label">Meta Fe</span>
                    <span class="meta-chip-val ok">&gt; 62%</span>
                </div>
                <div class="meta-chip">
                    <span class="meta-chip-label">Meta Si</span>
                    <span class="meta-chip-val warn">&lt; 2.0%</span>
                </div>
                <div class="meta-chip">
                    <span class="meta-chip-label">Perda Máx</span>
                    <span class="meta-chip-val bad">&lt; 15%</span>
                </div>
            </div>
        </div>

        <!-- RIGHT: DISTRIBUIÇÃO -->
        <div class="panel">
            <div class="panel-header"><i class="bi bi-bar-chart-line" style="margin-right:0.4rem"></i>Distribuição de Produção</div>
            <div class="panel-body">
                <div class="grade-list">
                    <?php
                    $grades = [
                        'high' => ['HIGH GRADE', '≥ 62% Fe', 'high'],
                        'std'  => ['STANDARD',   '60 – 61,99% Fe', 'std'],
                        'low'  => ['LOW GRADE',  '< 60% Fe', 'low'],
                        'unclassified' => ['SEM CLASSIFICAÇÃO', 'Sem amostra ou Fe válido', 'unclassified'],
                    ];
                    foreach($grades as $k => $g): ?>
                    <div class="grade-card <?= $g[2] ?>" data-bs-toggle="modal" data-bs-target="#modal<?= $k ?>">
                        <div>
                            <div class="grade-card-label"><?= $g[0] ?></div>
                            <div class="grade-card-sub"><?= $g[1] ?></div>
                        </div>
                        <div style="display:flex;align-items:center">
                            <div class="grade-card-value">
                                <?= number_format($prod_qualidade[$k], 1, ',', '.') ?>
                                <span class="grade-card-unit">m³</span>
                            </div>
                            <i class="bi bi-chevron-right grade-card-arrow"></i>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <p class="grade-note">Volumes calculados das amostras até a leitura seguinte, descontando as paradas. Períodos sem Fe válido ficam sem classificação, não como LOW.</p>

                <div class="action-row">
                    <a href="cadastrar_qualidade.php" class="btn-nav btn-nav-ore" style="flex:1;justify-content:center;padding:0.7rem">
                        <i class="bi bi-plus-lg"></i> Nova Análise
                    </a>
                    <a href="listar_amostras.php" class="btn-nav btn-nav-outline" style="flex:1;justify-content:center;padding:0.7rem">
                        <i class="bi bi-list-check"></i> Histórico
                    </a>
                    <a href="../dashboard.php" class="btn-nav btn-nav-ghost" style="padding:0.7rem 1rem">
                        <i class="bi bi-house-door"></i>
                    </a>
                </div>
            </div>
        </div>

    </div>

    <section class="panel quality-report" aria-labelledby="quality-report-title">
        <div class="panel-header" id="quality-report-title">
            <i class="bi bi-graph-up-arrow" style="margin-right:0.4rem"></i>Relatório de resultado médio diário TCM
        </div>
        <div class="report-toolbar">
            <p><?= htmlspecialchars($periodosRelatorio[$periodoSelecionado]['label']) ?>
                <?= $dataInicialRelatorio !== null ? ' · ' . date('d/m/Y', strtotime($dataInicialRelatorio)) . ' a ' . date('d/m/Y', strtotime($dataFinalRelatorio)) : '' ?>
            </p>
            <form method="GET" class="report-filter">
                <label for="report-period">Período
                    <select id="report-period" name="periodo">
                        <?php foreach ($periodosRelatorio as $chavePeriodo => $periodo): ?>
                            <option value="<?= htmlspecialchars($chavePeriodo) ?>" <?= $periodoSelecionado === $chavePeriodo ? 'selected' : '' ?>>
                                <?= htmlspecialchars($periodo['label']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit"><i class="bi bi-funnel"></i> Aplicar</button>
            </form>
        </div>

        <div class="report-charts">
            <?php if (!$relatorioQualidade): ?>
                <div class="report-empty">Não há amostras de qualidade nesta janela.</div>
            <?php else: ?>
                <div class="report-chart-card">
                    <div class="report-chart-head">
                        <h3>Evolução química média por fluxo</h3>
                        <label for="report-analyte">
                            <span class="muted">Componente</span>
                            <select id="report-analyte">
                                <?php foreach (['fe' => 'Fe (%)', 'si' => 'SiO₂ (%)', 'al2o3' => 'Al₂O₃ (%)', 'p' => 'P (%)', 'mn' => 'Mn (%)', 'ppc' => 'PPC (%)'] as $componente => $rotulo): ?>
                                    <option value="<?= htmlspecialchars($componente) ?>"><?= htmlspecialchars($rotulo) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </div>
                    <div id="chemistry-chart" class="report-chart" role="img" aria-label="Gráfico de barras da evolução dos teores químicos"></div>
                </div>
                <div class="report-chart-card">
                    <div class="report-chart-head"><h3>Recuperações médias diárias</h3></div>
                    <div id="recovery-chart" class="report-chart" role="img" aria-label="Gráfico de barras das recuperações por teores, instrumentos e metalúrgica"></div>
                </div>
            <?php endif; ?>
        </div>

        <script type="application/json" id="quality-report-data"><?= $reportJson ?></script>
        <?php if ($relatorioQualidade): ?>
            <div class="report-table-wrap">
                <table class="report-table">
                    <thead>
                        <tr>
                            <th>Data</th><th>Fluxo</th><th>Fe (%)</th><th>SiO₂ (%)</th><th>Al₂O₃ (%)</th><th>P (%)</th><th>Mn (%)</th><th>PPC (%)</th>
                            <th>R mássica pelos teores (%)</th><th>R mássica pelos instrumentos (%)</th><th>Recuperação metalúrgica (%)</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($relatorioQualidade as $dia):
                        $fluxosRelatorio = [
                            'alimentacao' => 'ALIMENTAÇÃO',
                            'concentrado' => 'CONCENTRADO',
                            'rejeito' => 'REJEITO',
                        ];
                        $componentesRelatorio = ['fe', 'si', 'al2o3', 'p', 'mn', 'ppc'];
                        $primeiroFluxo = true;
                        foreach ($fluxosRelatorio as $chaveFluxo => $nomeFluxo):
                    ?>
                        <tr>
                            <?php if ($primeiroFluxo): ?>
                                <td class="date-cell" rowspan="3">
                                    <?= htmlspecialchars($dia['data_label']) ?><br>
                                    <small><?= (int)$dia['quantidade'] ?> amostra<?= (int)$dia['quantidade'] === 1 ? '' : 's' ?></small>
                                </td>
                            <?php endif; ?>
                            <td class="flow-name"><?= htmlspecialchars($nomeFluxo) ?></td>
                            <?php foreach ($componentesRelatorio as $componente): ?>
                                <td><?= htmlspecialchars($formatarPercentual($dia['quimica'][$chaveFluxo][$componente] ?? null)) ?></td>
                            <?php endforeach; ?>
                            <?php if ($primeiroFluxo): ?>
                                <td class="recovery-cell" rowspan="3"><?= htmlspecialchars($formatarPercentual($dia['recuperacao_teores'])) ?></td>
                                <td class="recovery-cell" rowspan="3"><?= htmlspecialchars($formatarPercentual($dia['recuperacao_instrumentos'])) ?></td>
                                <td class="recovery-cell" rowspan="3"><?= htmlspecialchars($formatarPercentual($dia['recuperacao_metalurgica'])) ?></td>
                            <?php endif; ?>
                        </tr>
                    <?php
                            $primeiroFluxo = false;
                        endforeach;
                    endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</main>

<!-- MODAIS -->
<?php foreach(['high' => 'HIGH GRADE', 'std' => 'STANDARD', 'low' => 'LOW GRADE', 'unclassified' => 'SEM CLASSIFICAÇÃO'] as $k => $titulo): ?>
<div class="modal fade" id="modal<?= $k ?>" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <span class="modal-title">
                    <i class="bi bi-bar-chart-steps" style="margin-right:0.4rem"></i>
                    Detalhamento — <?= $titulo ?>
                </span>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="padding:0">
                <div style="overflow-x:auto">
                    <table class="modal-table">
                        <thead>
                            <tr>
                                <th>Turno</th>
                                <th>Referência</th>
                                <th>Janela</th>
                                <th>Fe</th>
                                <th>Paradas</th>
                                <th class="text-end" style="text-align:right;padding-right:1.25rem">Volume</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($detalhes_producao[$k])): ?>
                                <tr class="empty-row"><td colspan="6"><i class="bi bi-inbox" style="display:block;font-size:1.3rem;margin-bottom:0.4rem;opacity:0.4"></i>Nenhum volume apurado nesta categoria.</td></tr>
                            <?php else: foreach($detalhes_producao[$k] as $d): ?>
                                <tr>
                                    <td><?= htmlspecialchars($d['turno']) ?></td>
                                    <td>
                                        <?= htmlspecialchars($d['amostra']) ?>
                                    </td>
                                    <td style="white-space:nowrap;color:var(--mist);font-size:0.82rem"><?= htmlspecialchars($d['janela']) ?></td>
                                    <td style="font-weight:600"><?= $d['teor'] !== null ? number_format((float)$d['teor'], 2, ',', '.') . '%' : '—' ?></td>
                                    <td><?= number_format($d['paradas'], 0, ',', '.') ?> min</td>
                                    <td class="text-end" style="text-align:right;padding-right:1.25rem">
                                        <?= number_format($d['vol'], 1, ',', '.') ?> m³
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endforeach; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    google.charts.load('current', {'packages': ['gauge', 'corechart']});
    google.charts.setOnLoadCallback(drawDashboardCharts);

    var qualityReport = JSON.parse(document.getElementById('quality-report-data').textContent);
    var chemistryChart = null;
    var recoveryChart = null;

    function drawDashboardCharts() {
        drawGauge();
        drawQualityCharts();
    }

    function drawGauge() {
        var gaugeContainer = document.getElementById('gauge_div');
        if (!gaugeContainer) return;
        var data = google.visualization.arrayToDataTable([
            ['Label', 'Value'],
            ['Fe %', <?= (float)$valor_gauge ?>]
        ]);
        var w = Math.min(gaugeContainer.offsetWidth, 280);
        var options = {
            width: w, height: w,
            min: 55, max: 68,
            redFrom: 55, redTo: 60,
            yellowFrom: 60, yellowTo: 62,
            greenFrom: 62, greenTo: 68,
            redColor: '#D94F4F',
            yellowColor: '#E8A838',
            greenColor: '#3DAB6A',
            textColor: '#F0F4F8',
            minorTicks: 5,
            backgroundColor: '#1A2233',
        };
        var chart = new google.visualization.Gauge(gaugeContainer);
        chart.draw(data, options);
    }

    function drawChemistryChart() {
        var container = document.getElementById('chemistry-chart');
        if (!container || !qualityReport.length) return;

        var analyteSelect = document.getElementById('report-analyte');
        var analyte = analyteSelect ? analyteSelect.value : 'fe';
        var data = new google.visualization.DataTable();
        data.addColumn('string', 'Data');
        data.addColumn('number', 'Alimentação');
        data.addColumn('number', 'Concentrado');
        data.addColumn('number', 'Rejeito');
        qualityReport.forEach(function (day) {
            var flows = day.quimica || {};
            data.addRow([
                day.data_label,
                flows.alimentacao ? flows.alimentacao[analyte] : null,
                flows.concentrado ? flows.concentrado[analyte] : null,
                flows.rejeito ? flows.rejeito[analyte] : null
            ]);
        });

        var options = {
            backgroundColor: 'transparent',
            colors: ['#C8A96E', '#3DAB6A', '#4A90D9'],
            fontName: 'Barlow',
            fontSize: 12,
            chartArea: {left: 55, top: 20, width: '87%', height: '72%'},
            legend: {position: 'bottom', textStyle: {color: '#CDD5E0'}},
            hAxis: {textStyle: {color: '#8899AA'}, slantedText: qualityReport.length > 14, showTextEvery: Math.max(1, Math.ceil(qualityReport.length / 14))},
            vAxis: {title: 'Teor (%)', minValue: 0, textStyle: {color: '#8899AA'}, titleTextStyle: {color: '#8899AA'}},
            bar: {groupWidth: '75%'},
            focusTarget: 'category'
        };
        if (!chemistryChart) chemistryChart = new google.visualization.ColumnChart(container);
        chemistryChart.draw(data, options);
    }

    function drawRecoveryChart() {
        var container = document.getElementById('recovery-chart');
        if (!container || !qualityReport.length) return;

        var data = new google.visualization.DataTable();
        data.addColumn('string', 'Data');
        data.addColumn('number', 'Pelos teores');
        data.addColumn('number', 'Pelos instrumentos');
        data.addColumn('number', 'Metalúrgica');
        qualityReport.forEach(function (day) {
            data.addRow([
                day.data_label,
                day.recuperacao_teores,
                day.recuperacao_instrumentos,
                day.recuperacao_metalurgica
            ]);
        });

        var options = {
            backgroundColor: 'transparent',
            colors: ['#C8A96E', '#3DAB6A', '#4A90D9'],
            fontName: 'Barlow',
            fontSize: 12,
            chartArea: {left: 65, top: 20, width: '85%', height: '72%'},
            legend: {position: 'bottom', textStyle: {color: '#CDD5E0'}},
            hAxis: {textStyle: {color: '#8899AA'}, slantedText: qualityReport.length > 14, showTextEvery: Math.max(1, Math.ceil(qualityReport.length / 14))},
            vAxis: {title: 'Recuperação (%)', textStyle: {color: '#8899AA'}, titleTextStyle: {color: '#8899AA'}},
            bar: {groupWidth: '75%'},
            focusTarget: 'category'
        };
        if (!recoveryChart) recoveryChart = new google.visualization.ColumnChart(container);
        recoveryChart.draw(data, options);
    }

    function drawQualityCharts() {
        drawChemistryChart();
        drawRecoveryChart();
    }

    var analyteSelect = document.getElementById('report-analyte');
    if (analyteSelect) analyteSelect.addEventListener('change', drawChemistryChart);
    window.addEventListener('resize', function () {
        if (google.visualization && google.visualization.Gauge) drawGauge();
        if (google.visualization && google.visualization.ColumnChart) drawQualityCharts();
    });
</script>
</body>
</html>