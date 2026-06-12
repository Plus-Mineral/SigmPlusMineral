<?php
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../cfg/logic.php');

$filtro = resolverFiltroPeriodo();
$data_inicio = $filtro['ini'];
$data_fim = $filtro['fim'];
$turno_selecionado = $filtro['turno'] === 'TODOS' ? '' : $filtro['turno'];
$per_dias = $filtro['periodo'];
$filtro_periodo = isset($_GET['periodo']) ? (int)$_GET['periodo'] : 0;

$producao = carregarDadosProducao($conn, $data_inicio, $data_fim, $filtro['turno']);
$rows = $producao['rows'];
$total_geral = $producao['total_geral'];
$stats_turno = $producao['stats_turno'];

$ind = carregarIndicadoresPeriodo($conn, $per_dias);
$fin = carregarMetasFinanceiro($conn, $producao, $per_dias);
$ult = carregarUltimoRdo($conn);
$top_paradas = carregarTopParadas($conn, $data_inicio, $data_fim, 10);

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
    <title>SIGM PLUS | Performance Detalhado</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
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
        --line:       rgba(200,169,110,0.15);
        --line-soft:  rgba(255,255,255,0.05);
        --success:    #4CAF50;
        --danger:     #D94F4F;
        --warn:       #E0A84F;
        --info:       #5B9BD5;
    }

    html { scroll-behavior: smooth; }

    body {
        font-family: 'Barlow', sans-serif;
        background: var(--ink);
        color: var(--cloud);
        min-height: 100vh;
    }

    body::before {
        content: '';
        position: fixed; inset: 0;
        background-image:
            repeating-linear-gradient(0deg, transparent, transparent 59px, rgba(255,255,255,0.012) 59px, rgba(255,255,255,0.012) 60px),
            repeating-linear-gradient(90deg, transparent, transparent 59px, rgba(255,255,255,0.012) 59px, rgba(255,255,255,0.012) 60px);
        pointer-events: none; z-index: 0;
    }

    .topbar {
        position: sticky; top: 0; z-index: 100;
        background: var(--slate);
        border-bottom: 1px solid var(--line);
        padding: .75rem 1.5rem;
        display: flex; align-items: center; gap: 1rem;
    }

    .topbar .logo {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 1.1rem; font-weight: 700; color: var(--ore);
        flex-shrink: 0;
    }
    .topbar .logo em { color: var(--info); font-style: normal; }

    .topbar .nav-links { display: flex; gap: .4rem; }

    .topbar a {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: .7rem; font-weight: 700; letter-spacing: .1em;
        text-transform: uppercase; text-decoration: none;
        padding: 4px 10px; border-radius: 3px;
        color: var(--mist); border: 1px solid transparent;
        transition: all .15s;
    }
    .topbar a:hover { color: var(--ore); border-color: rgba(200,169,110,0.3); }
    .topbar a.active { background: var(--ore); color: var(--ink); border-color: var(--ore); }

    .topbar .period-tag {
        font-size: .68rem; color: var(--mist);
        margin-left: auto;
    }

    .main { padding: 1.5rem; position: relative; z-index: 1; max-width: 1400px; margin: 0 auto; }

    .section-label {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: .7rem; font-weight: 700; letter-spacing: .22em;
        text-transform: uppercase; color: var(--ore);
        margin: 2rem 0 1rem;
        display: flex; align-items: center; gap: 1rem;
    }
    .section-label::after {
        content: ''; flex: 1; height: 1px;
        background: var(--line);
    }

    .card {
        background: var(--slate);
        border: 1px solid var(--line);
        border-radius: 5px;
        overflow: hidden;
    }
    .card-body { padding: 1.25rem; }

    .kpi-row {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(140px,1fr));
        gap: 1px;
        background: var(--line);
        border: 1px solid var(--line);
        border-radius: 5px;
        overflow: hidden;
        margin-bottom: 1rem;
    }
    .kpi-cell {
        background: var(--slate);
        padding: 1rem;
        text-align: center;
    }
    .kpi-label {
        font-size: .58rem; font-weight: 700; letter-spacing: .15em;
        text-transform: uppercase; color: var(--mist); margin-bottom: 4px;
    }
    .kpi-value {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 1.6rem; font-weight: 700; color: var(--white); line-height: 1;
    }
    .kpi-value.ore { color: var(--ore); }
    .kpi-value.success { color: var(--success); }
    .kpi-value.danger { color: var(--danger); }
    .kpi-value.warn { color: var(--warn); }
    .kpi-value.info { color: var(--info); }
    .kpi-sub { font-size: .62rem; color: var(--mist); margin-top: 4px; }

    .ore-table { width: 100%; border-collapse: collapse; font-size: .8rem; }
    .ore-table thead th {
        background: var(--steel); color: var(--mist);
        font-family: 'Barlow Condensed', sans-serif;
        font-size: .6rem; font-weight: 700; text-transform: uppercase;
        letter-spacing: .14em; padding: 8px 12px;
        border-bottom: 1px solid var(--line); white-space: nowrap;
    }
    .ore-table tbody td {
        padding: 8px 12px;
        border-bottom: 1px solid var(--line-soft);
        color: var(--cloud); vertical-align: middle;
    }
    .ore-table tbody tr:hover td { background: rgba(255,255,255,0.015); }
    .ore-table tbody tr:last-child td { border-bottom: none; }
    .ore-table .num { font-weight: 600; text-align: right; font-variant-numeric: tabular-nums; }

    .tag-turno {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: .65rem; font-weight: 700;
        background: var(--steel); color: var(--ore);
        border: 1px solid var(--line);
        padding: 1px 6px; border-radius: 3px; display: inline-block;
    }

    .pill {
        display: inline-block; font-size: .6rem; font-weight: 700;
        letter-spacing: .1em; text-transform: uppercase;
        padding: .15rem .5rem; border-radius: 3px;
    }
    .pill-ok   { background: rgba(76,175,80,.15); color: var(--success); }
    .pill-warn { background: rgba(224,168,79,.15); color: var(--warn); }
    .pill-bad  { background: rgba(217,79,79,.15); color: var(--danger); }

    .pbar { height: 4px; background: var(--steel); border-radius: 2px; margin-top: 6px; }
    .pbar-fill { height: 100%; border-radius: 2px; }
    .fill-success { background: var(--success); }
    .fill-warn { background: var(--warn); }
    .fill-danger { background: var(--danger); }
    .fill-ore { background: var(--ore); }
    .fill-info { background: var(--info); }

    .filter-bar {
        background: var(--slate);
        border: 1px solid var(--line);
        border-radius: 5px;
        padding: 1rem 1.25rem;
        margin-bottom: 1.5rem;
    }

    .form-label {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: .63rem; font-weight: 700;
        color: var(--mist); text-transform: uppercase; letter-spacing: .14em;
        margin-bottom: .3rem; display: block;
    }

    .form-select, .form-control {
        background: var(--steel) !important;
        border: 1px solid rgba(200,169,110,0.15) !important;
        color: var(--white) !important;
        font-family: 'Barlow', sans-serif;
        font-size: .82rem;
        border-radius: 4px;
        padding: .4rem .7rem;
        outline: none;
        transition: border-color .2s;
        width: 100%;
    }
    .form-select:focus, .form-control:focus { border-color: var(--ore) !important; box-shadow: none !important; }
    .form-select option { background: var(--slate); }

    .btn-ore {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: .78rem; font-weight: 700; letter-spacing: .1em;
        text-transform: uppercase;
        padding: .45rem 1rem; border-radius: 4px;
        border: none; cursor: pointer;
        display: inline-flex; align-items: center; gap: .35rem;
        transition: background .2s;
        text-decoration: none;
    }
    .btn-ore.primary { background: var(--ore); color: var(--ink); }
    .btn-ore.primary:hover { background: var(--ore-dk); }
    .btn-ore.ghost { background: transparent; color: var(--mist); border: 1px solid rgba(200,169,110,0.2); }
    .btn-ore.ghost:hover { border-color: var(--ore); color: var(--ore); }

    .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
    .grid-3 { display: grid; grid-template-columns: repeat(3,1fr); gap: 1rem; }
    .grid-4 { display: grid; grid-template-columns: repeat(4,1fr); gap: 1rem; }
    .grid-auto { display: grid; grid-template-columns: repeat(auto-fit,minmax(200px,1fr)); gap: 1rem; }

    .mb-2 { margin-bottom: 1rem; }
    .mb-3 { margin-bottom: 1.5rem; }
    .no-print {  }

    ::-webkit-scrollbar { width: 5px; }
    ::-webkit-scrollbar-track { background: transparent; }
    ::-webkit-scrollbar-thumb { background: var(--steel); border-radius: 3px; }

    @media (max-width: 900px) {
        .topbar { flex-wrap: wrap; padding: .5rem 1rem; }
        .topbar .nav-links { order: 3; width: 100%; }
        .grid-2, .grid-3, .grid-4 { grid-template-columns: 1fr; }
        .kpi-row { grid-template-columns: repeat(2,1fr); }
        .main { padding: 1rem; }
    }

    @media print {
        .topbar, .no-print { display: none !important; }
        body { background: white; color: black; }
        .card { border: 1px solid #ddd !important; background: white !important; }
    }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<div class="topbar">
    <div class="logo">SIGM <em>PLUS</em></div>
    <div class="nav-links">
        <a href="relatorio_executivo.php<?= $qs_filtro ? '?'.$qs_filtro : '' ?>"><i class="bi bi-speedometer2"></i> Performance</a>
        <a href="relatorio_apresentacao.php<?= $qs_filtro ? '?'.$qs_filtro : '' ?>"><i class="bi bi-file-earmark-bar-graph"></i> Apresentação</a>
        <a href="#" class="active"><i class="bi bi-table"></i> Detalhado</a>
    </div>
    <div class="period-tag">
        <i class="bi bi-calendar3"></i>
        <?= date('d/m/Y', strtotime($data_inicio)) ?> → <?= date('d/m/Y', strtotime($data_fim)) ?>
        <?php if ($filtro['turno'] !== 'TODOS'): ?>
        &nbsp;·&nbsp; Turno <?= $filtro['turno'] ?>
        <?php endif; ?>
    </div>
    <button onclick="window.print()" class="btn-ore ghost no-print" style="margin-left:auto;">
        <i class="bi bi-printer"></i> PDF
    </button>
</div>

<div class="main">

    <!-- FILTER BAR -->
    <div class="filter-bar no-print">
        <form class="row align-items-end" style="gap:.75rem;" method="GET">
            <div style="flex:1;min-width:140px;">
                <label class="form-label">Período</label>
                <select name="periodo" class="form-select">
                    <?php
                    $opcoes = [7=>'Últimos 7 Dias',15=>'Últimos 15 Dias',30=>'Este Mês',90=>'Último Trimestre'];
                    foreach($opcoes as $v=>$l) {
                        $sel = $filtro_periodo == $v ? 'selected' : '';
                        echo "<option value='$v' $sel>$l</option>";
                    }
                    ?>
                </select>
            </div>
            <div style="flex:1;min-width:100px;">
                <label class="form-label">Turno</label>
                <select name="turno" class="form-select">
                    <option value="" <?= $turno_selecionado === '' ? 'selected' : '' ?>>Todos</option>
                    <?php foreach(['A','B','C','D'] as $t):
                        $sel = $turno_selecionado === $t ? 'selected' : '';
                    ?>
                    <option value="<?=$t?>" <?=$sel?>>Turno <?=$t?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="flex:1;min-width:120px;">
                <label class="form-label">Data Início</label>
                <input type="date" name="data_ini" class="form-control" value="<?= $data_inicio ?>">
            </div>
            <div style="flex:1;min-width:120px;">
                <label class="form-label">Data Fim</label>
                <input type="date" name="data_fim" class="form-control" value="<?= $data_fim ?>">
            </div>
            <div style="flex:0 0 auto;">
                <button type="submit" class="btn-ore primary"><i class="bi bi-funnel"></i> Aplicar</button>
            </div>
        </form>
    </div>

    <!-- RESUMO KPIs -->
    <div class="section-label">Resumo do Período</div>

    <div class="kpi-row mb-3">
        <div class="kpi-cell">
            <div class="kpi-label">RDOs</div>
            <div class="kpi-value"><?= count($rows) ?></div>
            <div class="kpi-sub">Registros no período</div>
        </div>
        <div class="kpi-cell">
            <div class="kpi-label">Volume Total</div>
            <div class="kpi-value ore"><?= number_format($total_geral, 1, ',', '.') ?></div>
            <div class="kpi-sub">m³</div>
        </div>
        <div class="kpi-cell">
            <div class="kpi-label">Disp. Física</div>
            <div class="kpi-value <?= ($ind['df_pct']??0)>=90?'success':(($ind['df_pct']??0)>=75?'warn':'danger') ?>">
                <?= number_format($ind['df_pct']??0, 1, ',', '.') ?>%
            </div>
            <div class="kpi-sub">Meta 90%</div>
        </div>
        <div class="kpi-cell">
            <div class="kpi-label">Utilização</div>
            <div class="kpi-value <?= ($ind['ut_pct']??0)>=80?'success':(($ind['ut_pct']??0)>=68?'warn':'danger') ?>">
                <?= number_format($ind['ut_pct']??0, 1, ',', '.') ?>%
            </div>
            <div class="kpi-sub">Meta 80%</div>
        </div>
        <div class="kpi-cell">
            <div class="kpi-label">HM Manutenção</div>
            <div class="kpi-value danger"><?= number_format($ind['hm_pct']??0, 1, ',', '.') ?>%</div>
            <div class="kpi-sub">Mec <?= number_format($ind['mec_pct']??0,1) ?>% · Ele <?= number_format($ind['ele_pct']??0,1) ?>%</div>
        </div>
        <div class="kpi-cell">
            <div class="kpi-label">Fat. Estimado</div>
            <div class="kpi-value info" style="font-size:1.2rem;">R$ <?= number_format($fin['faturamento_est']??0, 0, ',', '.') ?></div>
            <div class="kpi-sub">Margem <?= number_format($fin['margem_pct']??0,1) ?>%</div>
        </div>
    </div>

    <!-- TABELA GERAL DE PRODUÇÃO -->
    <div class="section-label">
        Produção por Turno
        <span style="font-size:.55rem;color:var(--mist);letter-spacing:.08em;font-weight:400;">
            High/STD/Low em m³ · DF% · Paradas
        </span>
    </div>

    <div class="card mb-3" style="overflow:auto;">
        <table class="ore-table">
            <thead>
                <tr>
                    <th>Data</th>
                    <th>Turno</th>
                    <th style="color:var(--success);">High</th>
                    <th style="color:var(--warn);">STD</th>
                    <th style="color:var(--danger);">Low</th>
                    <th>Total m³</th>
                    <th>DF %</th>
                    <th>Paradas</th>
                    <th>Operador</th>
                    <th>BA01</th>
                    <th>BP01</th>
                    <th>BP02</th>
                    <th>BP03</th>
                    <th>Corr.</th>
                    <th>Vib.</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                <tr>
                    <td colspan="15" style="text-align:center;padding:2.5rem;color:var(--mist);">
                        <i class="bi bi-inbox" style="font-size:2rem;display:block;margin-bottom:.5rem;opacity:.3;"></i>
                        Nenhum dado encontrado para o período selecionado.
                    </td>
                </tr>
                <?php else: foreach ($rows as $r):
                    $data_r = $r['data_registro'] ?? $r['data_rdo'] ?? '';
                    $v_high = $r['v_high'] ?? 0;
                    $v_std  = $r['v_std']  ?? 0;
                    $v_low  = $r['v_low']  ?? 0;
                    $v_tot  = $r['total_m3'] ?? 0;
                    $df_v   = $r['df'] ?? 0;
                    $par_min = $r['min_paradas'] ?? 0;
                    $oper   = $r['operador'] ?? '—';
                    $df_cor = $df_v>=90 ? 'var(--success)' : ($df_v>=75 ? 'var(--warn)' : 'var(--danger)');
                    $par_cor = $par_min>30 ? 'var(--danger)' : 'var(--mist)';
                ?>
                <tr>
                    <td><strong><?= $data_r ? date('d/m/Y', strtotime($data_r)) : '—' ?></strong></td>
                    <td><span class="tag-turno"><?= htmlspecialchars($r['turno']??'—') ?></span></td>
                    <td class="num" style="color:var(--success);"><?= number_format($v_high,1) ?></td>
                    <td class="num" style="color:var(--warn);"><?= number_format($v_std,1) ?></td>
                    <td class="num" style="color:var(--danger);"><?= number_format($v_low,1) ?></td>
                    <td class="num" style="color:var(--white);font-weight:700;"><?= number_format($v_tot,1) ?></td>
                    <td class="num" style="color:<?=$df_cor?>;font-weight:700;"><?= number_format($df_v,1) ?>%</td>
                    <td class="num" style="color:<?=$par_cor?>;"><?= round($par_min) ?>min</td>
                    <td style="font-size:.75rem;color:var(--mist);"><?= htmlspecialchars($oper) ?></td>
                    <td class="num" style="font-size:.7rem;"><?= number_format($r['ms_ba']??0,2) ?></td>
                    <td class="num" style="font-size:.7rem;"><?= number_format($r['ms_bp1']??0,2) ?></td>
                    <td class="num" style="font-size:.7rem;"><?= number_format($r['ms_bp2']??0,2) ?></td>
                    <td class="num" style="font-size:.7rem;"><?= number_format($r['ms_bp3']??0,2) ?></td>
                    <td class="num" style="font-size:.7rem;"><?= number_format($r['ms_corr']??0,2) ?></td>
                    <td class="num" style="font-size:.7rem;"><?= number_format($r['ms_vib']??0,2) ?></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

    <!-- RESUMO POR TURNO -->
    <div class="section-label">Resumo por Turno</div>

    <div class="grid-4 mb-3">
        <?php foreach (['A','B','C','D'] as $t):
            $st = $stats_turno[$t] ?? ['high'=>0,'std'=>0,'low'=>0,'total'=>0,'qtd_rdos'=>0];
            $st_tot = ($st['high']??0) + ($st['std']??0) + ($st['low']??0);
        ?>
        <div class="card" style="text-align:center;">
            <div class="card-body">
                <span class="tag-turno" style="font-size:.8rem;padding:2px 12px;"><?= $t ?></span>
                <div style="margin-top:.75rem;">
                    <div style="display:flex;justify-content:space-between;font-size:.72rem;margin-bottom:3px;">
                        <span style="color:var(--success);">High</span>
                        <strong style="color:var(--success);"><?= number_format($st['high']??0,0) ?></strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;font-size:.72rem;margin-bottom:3px;">
                        <span style="color:var(--warn);">STD</span>
                        <strong style="color:var(--warn);"><?= number_format($st['std']??0,0) ?></strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;font-size:.72rem;margin-bottom:3px;">
                        <span style="color:var(--danger);">Low</span>
                        <strong style="color:var(--danger);"><?= number_format($st['low']??0,0) ?></strong>
                    </div>
                    <hr style="border-color:var(--line);margin:.5rem 0;">
                    <div style="display:flex;justify-content:space-between;font-size:.78rem;">
                        <span style="color:var(--mist);">Total</span>
                        <strong style="color:var(--white);"><?= number_format($st_tot,1) ?></strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;font-size:.7rem;margin-top:3px;">
                        <span style="color:var(--mist);">RDOs</span>
                        <strong style="color:var(--cloud);"><?= $st['qtd_rdos'] ?? 0 ?></strong>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- TOP PARADAS -->
    <?php if (!empty($top_paradas)): ?>
    <div class="section-label">Top Paradas</div>

    <div class="card mb-3">
        <div class="card-body" style="padding:.75rem 1.25rem;">
            <?php
            $max_min = $top_paradas[0]['total_min'] ?? 1;
            foreach ($top_paradas as $p):
                $pct_bar = $max_min > 0 ? ($p['total_min'] / $max_min) * 100 : 0;
            ?>
            <div style="margin-bottom:.6rem;">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:2px;">
                    <div>
                        <strong style="font-size:.78rem;color:var(--white);"><?= htmlspecialchars($p['motivo']) ?></strong>
                        <span style="font-size:.62rem;color:var(--mist);margin-left:6px;"><?= htmlspecialchars($p['area']) ?></span>
                    </div>
                    <div style="text-align:right;">
                        <strong style="font-size:.8rem;color:var(--danger);"><?= $p['total_h'] ?>h</strong>
                        <span style="font-size:.6rem;color:var(--mist);margin-left:4px;"><?= $p['ocorrencias'] ?>x</span>
                    </div>
                </div>
                <div class="pbar" style="height:3px;margin-top:0;">
                    <div class="pbar-fill fill-danger" style="width:<?= $pct_bar ?>%;"></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- ÚLTIMO RDO -->
    <?php if ($ult): ?>
    <div class="section-label">Último RDO — #<?= $ult['id'] ?> (<?= date('d/m/Y', strtotime($ult['data'])) ?> · Turno <?= htmlspecialchars($ult['turno']) ?>)</div>

    <div class="grid-auto mb-3">
        <div class="card" style="text-align:center;">
            <div class="card-body">
                <div class="kpi-label">Volume</div>
                <div class="kpi-value ore"><?= number_format($ult['total_m3'],1) ?></div>
                <div class="kpi-sub">m³</div>
            </div>
        </div>
        <div class="card" style="text-align:center;">
            <div class="card-body">
                <div class="kpi-label">UT</div>
                <div class="kpi-value <?= ($ult['ut_pct']??0)>=80?'success':'warn' ?>"><?= number_format($ult['ut_pct']??0,1) ?>%</div>
                <div class="kpi-sub">Meta 80%</div>
            </div>
        </div>
        <div class="card" style="text-align:center;">
            <div class="card-body">
                <div class="kpi-label">DF</div>
                <div class="kpi-value <?= ($ult['df_pct']??0)>=90?'success':'warn' ?>"><?= number_format($ult['df_pct']??0,1) ?>%</div>
                <div class="kpi-sub">Meta 90%</div>
            </div>
        </div>
        <div class="card" style="text-align:center;">
            <div class="card-body">
                <div class="kpi-label">High/STD/Low</div>
                <div class="kpi-value" style="font-size:1rem;">
                    <span style="color:var(--success);"><?= number_format($ult['v_high']??0,0) ?></span> ·
                    <span style="color:var(--warn);"><?= number_format($ult['v_std']??0,0) ?></span> ·
                    <span style="color:var(--danger);"><?= number_format($ult['v_low']??0,0) ?></span>
                </div>
                <div class="kpi-sub">m³ por qualidade</div>
            </div>
        </div>
        <?php if ($ult['paradas']): ?>
        <div class="card" style="text-align:center;">
            <div class="card-body">
                <div class="kpi-label">Paradas</div>
                <div class="kpi-value danger"><?= count($ult['paradas']) ?></div>
                <div class="kpi-sub">ocorrências no turno</div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Paradas do último RDO -->
    <?php if (!empty($ult['paradas'])): ?>
    <div class="card mb-3" style="overflow:auto;">
        <table class="ore-table">
            <thead>
                <tr>
                    <th>Área</th>
                    <th>Início</th>
                    <th>Término</th>
                    <th>Duração</th>
                    <th>Motivo</th>
                    <th style="text-align:center;">Aprov. Pe</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($ult['paradas'] as $p):
                    $al = mb_strtolower($p['area']??'','UTF-8');
                    $tag_cor = match(true) {
                        str_contains($al,'itaminas') => 'background:rgba(224,168,79,.15);color:var(--warn)',
                        str_contains($al,'mecanica')||str_contains($al,'mecânica')||str_contains($al,'eletrica')||str_contains($al,'elétrica') => 'background:rgba(217,79,79,.15);color:var(--danger)',
                        default => 'background:rgba(91,155,213,.15);color:var(--info)',
                    };
                    $h_fim = (!empty($p['horario_retomada'])&&$p['horario_retomada']!=='00:00:00')
                             ? date('H:i',strtotime($p['horario_retomada']))
                             : (isset($p['hora_termino']) ? date('H:i',strtotime($p['hora_termino'])) : '—');
                ?>
                <tr>
                    <td><span style="<?=$tag_cor?>;font-size:.62rem;font-weight:700;padding:1px 8px;border-radius:20px;"><?= htmlspecialchars($p['area']??'') ?></span></td>
                    <td><?= isset($p['hora_inicio']) ? date('H:i',strtotime($p['hora_inicio'])) : '—' ?></td>
                    <td><?= $h_fim ?></td>
                    <td class="num"><?= round(($p['real_min']??0)/60,1) ?>h</td>
                    <td style="font-size:.75rem;color:var(--mist);max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= htmlspecialchars($p['motivo']??'') ?></td>
                    <td style="text-align:center;">
                        <?php if (!empty($p['aproveitado_p2']) && $p['aproveitado_p2'] === 'Sim'): ?>
                        <i class="bi bi-check-circle-fill" style="color:var(--success);"></i>
                        <?php else: ?>
                        <span style="color:rgba(136,153,170,0.3);">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
    <?php endif; ?>

    <!-- FINANCEIRO -->
    <div class="section-label">Detalhamento Financeiro</div>

    <div class="grid-3 mb-3">
        <div class="card" style="text-align:center;">
            <div class="card-body">
                <div class="kpi-label">Meta Volume</div>
                <div class="kpi-value ore"><?= number_format($fin['meta_volume']??0, 1, ',', '.') ?></div>
                <div class="kpi-sub">m³ no período</div>
                <div class="pbar"><div class="pbar-fill fill-ore" style="width:<?= min(100, $fin['pct_atingimento']??0) ?>%;"></div></div>
                <div style="margin-top:4px;font-size:.7rem;display:flex;justify-content:space-between;">
                    <span style="color:var(--mist);">Atingimento</span>
                    <strong style="color:var(--ore);"><?= number_format($fin['pct_atingimento']??0,1) ?>%</strong>
                </div>
            </div>
        </div>
        <div class="card" style="text-align:center;">
            <div class="card-body">
                <div class="kpi-label">Faturamento Estimado</div>
                <div class="kpi-value info">R$ <?= number_format($fin['faturamento_est']??0, 0, ',', '.') ?></div>
                <div class="kpi-sub">
                    High: R$ <?= number_format($fin['ganho_high']??0,0,',','.') ?> ·
                    STD: R$ <?= number_format($fin['ganho_std']??0,0,',','.') ?> ·
                    Low: R$ <?= number_format($fin['ganho_low']??0,0,',','.') ?>
                </div>
            </div>
        </div>
        <div class="card" style="text-align:center;">
            <div class="card-body">
                <div class="kpi-label">Custo / Margem</div>
                <div class="kpi-value" style="color:var(--warn);">R$ <?= number_format($fin['custo_est']??0, 0, ',', '.') ?></div>
                <div class="kpi-sub">
                    Lucro: R$ <?= number_format($fin['lucro_est']??0,0,',','.') ?> ·
                    Margem: <?= number_format($fin['margem_pct']??0,1) ?>%
                </div>
            </div>
        </div>
    </div>

    <div style="text-align:center;padding:2rem 0;font-size:.7rem;color:var(--mist);border-top:1px solid var(--line);margin-top:2rem;">
        SIGM Master v3.2 · Plus Mineral · Relatório gerado em <?= date('d/m/Y H:i') ?>
    </div>

</div>

</body>
</html>
