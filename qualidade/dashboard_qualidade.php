<?php
require_once('../auth.php');
checkPageAccess($acesso_qualidade); 
require_once(__DIR__ . '/../cfg/config.php');

$hoje = date('Y-m-d');

// 1. MÉDIAS GERAIS (QUÍMICA)
$sql_media = "SELECT AVG(concentrado_fe) as media_fe, AVG(concentrado_si) as media_si, 
                     AVG(alimentacao_fe) as media_ali_fe, AVG(rejeito_fe) as media_rej_fe 
              FROM qualidade WHERE data_amostra = ?";
$stmt = $conn->prepare($sql_media);
$stmt->bind_param("s", $hoje);
$stmt->execute();
$dados = $stmt->get_result()->fetch_assoc();
$valor_gauge = $dados['media_fe'] ?? 0;

// 2. BUSCA PRODUÇÕES DO DIA (TURNOS)
$sql_p = "SELECT *, horario_amostragem as hora_inicio_turno FROM producao_mineracao WHERE data_registro = ?";
$stmt_p = $conn->prepare($sql_p);
$stmt_p->bind_param("s", $hoje);
$stmt_p->execute();
$producoes = $stmt_p->get_result()->fetch_all(MYSQLI_ASSOC);

// 3. BUSCA AMOSTRAS DO DIA
$sql_q = "SELECT hora_amostra, concentrado_fe FROM qualidade WHERE data_amostra = ? ORDER BY hora_amostra ASC";
$stmt_q = $conn->prepare($sql_q);
$stmt_q->bind_param("s", $hoje);
$stmt_q->execute();
$amostras = $stmt_q->get_result()->fetch_all(MYSQLI_ASSOC);

$prod_qualidade = ['high' => 0, 'std' => 0, 'low' => 0];
$detalhes_producao = ['high' => [], 'std' => [], 'low' => []];

foreach ($producoes as $p) {
    $m3_hora_base = $p['concentrado_m3'];
    $h_total_turno = $p['horas_totais_turno'];
    $turno_nome = $p['turno'];
    $tempo_inicio_processamento = strtotime($hoje . ' ' . $p['hora_inicio_turno']);
    $fim_turno_limite = $tempo_inicio_processamento + ($h_total_turno * 3600);
    $cursor_tempo = $tempo_inicio_processamento;

    if (!empty($amostras)) {
        foreach ($amostras as $am) {
            $hora_amostra_ts = strtotime($hoje . ' ' . $am['hora_amostra']);
            $fim_janela = min($hora_amostra_ts, $fim_turno_limite);
            if ($fim_janela > $cursor_tempo) {
                $duracao_h = ($fim_janela - $cursor_tempo) / 3600;
                $sql_stop = "SELECT SUM(p.real_min) FROM rdo_paradas p 
                             JOIN rdo_mineracao r ON p.rdo_id = r.id 
                             WHERE r.data_rdo = ? AND r.turno = ? 
                             AND (p.hora_inicio < ? AND p.hora_termino > ?)";
                $st_p = $conn->prepare($sql_stop);
                $h_fim_sql = date('H:i:s', $fim_janela);
                $h_ini_sql = date('H:i:s', $cursor_tempo);
                $st_p->bind_param("ssss", $hoje, $turno_nome, $h_fim_sql, $h_ini_sql);
                $st_p->execute();
                $min_parados = $st_p->get_result()->fetch_row()[0] ?? 0;
                $vol_liquido = ($m3_hora_base * $duracao_h) - (($min_parados / 60) * $m3_hora_base);
                $teor_num = (float)str_replace(',', '.', $am['concentrado_fe']);
                $cat = ($teor_num >= 62) ? 'high' : (($teor_num >= 60) ? 'std' : 'low');
                if ($vol_liquido > 0) {
                    $prod_qualidade[$cat] += $vol_liquido;
                    $detalhes_producao[$cat][] = [
                        'turno' => $turno_nome,
                        'amostra' => $am['hora_amostra'],
                        'janela' => date('H:i', $cursor_tempo) . " - " . date('H:i', $fim_janela),
                        'teor' => $am['concentrado_fe'],
                        'vol' => $vol_liquido
                    ];
                }
                $cursor_tempo = $fim_janela;
            }
        }
        if ($cursor_tempo < $fim_turno_limite) {
            $agora = time();
            $fim_projecao = min($fim_turno_limite, $agora);
            if ($fim_projecao > $cursor_tempo) {
                $duracao_restante = ($fim_projecao - $cursor_tempo) / 3600;
                $ultima = end($amostras);
                $teor_p = (float)str_replace(',', '.', $ultima['concentrado_fe']);
                $cat_p = ($teor_p >= 62) ? 'high' : (($teor_p >= 60) ? 'std' : 'low');
                $vol_p = ($m3_hora_base * $duracao_restante);
                $prod_qualidade[$cat_p] += $vol_p;
                $detalhes_producao[$cat_p][] = [
                    'turno' => $turno_nome,
                    'amostra' => $ultima['hora_amostra'] . " (Proj.)",
                    'janela' => date('H:i', $cursor_tempo) . " - " . date('H:i', $fim_projecao),
                    'teor' => $ultima['concentrado_fe'],
                    'vol' => $vol_p
                ];
            }
        }
    } else {
        $vol_total = $m3_hora_base * $h_total_turno;
        $prod_qualidade['low'] += $vol_total;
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
            --success:    #4e9e6e;
            --success-bg: rgba(78,158,110,0.10);
            --warn:       #c8913e;
            --warn-bg:    rgba(200,145,62,0.12);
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
        .meta-chip-val.ok { color: #7ecf9a; }
        .meta-chip-val.warn { color: #dba96a; }
        .meta-chip-val.bad { color: #f09090; }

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
        .grade-card.high { border-left-color: #4e9e6e; }
        .grade-card.high:hover { border-left-color: #7ecf9a; }
        .grade-card.std  { border-left-color: #c8913e; }
        .grade-card.std:hover  { border-left-color: #dba96a; }
        .grade-card.low  { border-left-color: #D94F4F; }
        .grade-card.low:hover  { border-left-color: #f09090; }

        .grade-card-label {
            font-size: 0.7rem;
            font-weight: 600;
            letter-spacing: 0.14em;
            text-transform: uppercase;
        }
        .grade-card-sub { font-size: 0.72rem; color: var(--mist); margin-top: 0.15rem; }
        .grade-card.high .grade-card-label { color: #7ecf9a; }
        .grade-card.std  .grade-card-label { color: #dba96a; }
        .grade-card.low  .grade-card-label { color: #f09090; }

        .grade-card-value {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 1.6rem;
            font-weight: 700;
            color: var(--white);
            letter-spacing: -0.01em;
            text-align: right;
        }
        .grade-card-unit { font-size: 0.8rem; font-weight: 400; color: var(--mist); margin-left: 0.2rem; }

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
            .topbar { padding: 0 1rem; }
            .main { padding: 1rem; }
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
                        'high' => ['HIGH GRADE', '>= 62% Fe', 'high'],
                        'std'  => ['STANDARD',   '60 – 61.9% Fe', 'std'],
                        'low'  => ['LOW GRADE',  '< 60% Fe', 'low'],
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
</main>

<!-- MODAIS -->
<?php foreach(['high' => 'HIGH GRADE', 'std' => 'STANDARD', 'low' => 'LOW GRADE'] as $k => $titulo): ?>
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
                                <th>Amostra</th>
                                <th>Janela</th>
                                <th>Teor</th>
                                <th class="text-end" style="text-align:right;padding-right:1.25rem">Volume</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($detalhes_producao[$k])): ?>
                                <tr class="empty-row"><td colspan="5"><i class="bi bi-inbox" style="display:block;font-size:1.3rem;margin-bottom:0.4rem;opacity:0.4"></i>Nenhuma produção nesta categoria.</td></tr>
                            <?php else: foreach($detalhes_producao[$k] as $d): 
                                $is_proj = str_contains($d['amostra'], 'Proj.');
                            ?>
                                <tr>
                                    <td><?= htmlspecialchars($d['turno']) ?></td>
                                    <td>
                                        <?= htmlspecialchars(str_replace(' (Proj.)', '', $d['amostra'])) ?>
                                        <?php if($is_proj): ?><span class="proj-badge">PROJ</span><?php endif; ?>
                                    </td>
                                    <td style="white-space:nowrap;color:var(--mist);font-size:0.82rem"><?= $d['janela'] ?></td>
                                    <td style="font-weight:600"><?= $d['teor'] ?>%</td>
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
    google.charts.load('current', {'packages': ['gauge']});
    google.charts.setOnLoadCallback(drawChart);

    function drawChart() {
        var data = google.visualization.arrayToDataTable([
            ['Label', 'Value'],
            ['Fe %', <?= (float)$valor_gauge ?>]
        ]);
        var w = Math.min(document.getElementById('gauge_div').offsetWidth, 280);
        var options = {
            width: w, height: w,
            min: 55, max: 68,
            redFrom: 55, redTo: 60,
            yellowFrom: 60, yellowTo: 62,
            greenFrom: 62, greenTo: 68,
            minorTicks: 5,
            backgroundColor: 'transparent',
        };
        var chart = new google.visualization.Gauge(document.getElementById('gauge_div'));
        chart.draw(data, options);
    }

    window.addEventListener('resize', drawChart);
</script>
</body>
</html>