<?php
require_once('../auth.php');
checkPageAccess($acesso_qualidade);
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../helpers/qualidade.php');

$periodos = periodosRelatorioQualidade();
$periodoSelecionado = is_string($_GET['periodo'] ?? null) && isset($periodos[$_GET['periodo']])
    ? $_GET['periodo']
    : 'mensal';
$dataFinal = date('Y-m-d');
$dataInicial = $periodos[$periodoSelecionado]['dias'] !== null
    ? (new DateTimeImmutable($dataFinal))->modify('-' . ($periodos[$periodoSelecionado]['dias'] - 1) . ' days')->format('Y-m-d')
    : null;
$relatorio = obterRelatorioQualidade($conn, $dataInicial, $dataInicial !== null ? $dataFinal : null);
$relatorioJson = json_encode(
    $relatorio,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
);
$indicador = is_string($_GET['indicador'] ?? null) ? $_GET['indicador'] : 'fe';
$indicadores = [
    'fe' => ['label' => 'Ferro (Fe)', 'tipo' => 'quimica', 'componente' => 'fe', 'unidade' => '%'],
    'si' => ['label' => 'Sílica (SiO₂)', 'tipo' => 'quimica', 'componente' => 'si', 'unidade' => '%'],
    'al2o3' => ['label' => 'Alumina (Al₂O₃)', 'tipo' => 'quimica', 'componente' => 'al2o3', 'unidade' => '%'],
    'p' => ['label' => 'Fósforo (P)', 'tipo' => 'quimica', 'componente' => 'p', 'unidade' => '%'],
    'mn' => ['label' => 'Manganês (Mn)', 'tipo' => 'quimica', 'componente' => 'mn', 'unidade' => '%'],
    'ppc' => ['label' => 'PPC', 'tipo' => 'quimica', 'componente' => 'ppc', 'unidade' => '%'],
    'recuperacao_teores' => ['label' => 'Recuperação mássica pelos teores', 'tipo' => 'recuperacao', 'componente' => 'recuperacao_teores', 'unidade' => '%'],
    'recuperacao_instrumentos' => ['label' => 'Recuperação mássica instrumental', 'tipo' => 'recuperacao', 'componente' => 'recuperacao_instrumentos', 'unidade' => '%'],
    'recuperacao_metalurgica' => ['label' => 'Recuperação metalúrgica', 'tipo' => 'recuperacao', 'componente' => 'recuperacao_metalurgica', 'unidade' => '%'],
];
if (!isset($indicadores[$indicador])) {
    $indicador = 'fe';
}
$fluxo = is_string($_GET['fluxo'] ?? null) && in_array($_GET['fluxo'], ['alimentacao', 'concentrado', 'rejeito'], true)
    ? $_GET['fluxo']
    : 'concentrado';
$fluxos = [
    'alimentacao' => 'Alimentação',
    'concentrado' => 'Concentrado',
    'rejeito' => 'Rejeito',
];
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Evolução de Qualidade | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@400;500;600;700&family=Barlow+Condensed:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <script src="https://www.gstatic.com/charts/loader.js"></script>
    <style>
        body { background:#0D1117; color:#CDD5E0; font-family:'Barlow',sans-serif; }
        .quality-topbar { position:sticky; top:0; z-index:10; display:flex; align-items:center; justify-content:space-between; gap:1rem; min-height:64px; padding:.7rem max(1.25rem,calc((100vw - 1360px)/2)); background:#1A2233; border-bottom:1px solid rgba(200,169,110,.2); }
        .brand { display:flex; align-items:center; gap:.75rem; min-width:max-content; }
        .brand-mark { color:#C8A96E; font:700 1.45rem 'Barlow Condensed',sans-serif; letter-spacing:.02em; }
        .brand-divider { width:1px; height:26px; background:rgba(200,169,110,.35); }
        .brand-title { color:#8899AA; font:600 .75rem 'Barlow Condensed',sans-serif; letter-spacing:.14em; text-transform:uppercase; }
        .top-actions { display:flex; align-items:center; justify-content:flex-end; gap:.5rem; flex-wrap:wrap; }
        .top-actions a { display:inline-flex; align-items:center; gap:.45rem; padding:.5rem .75rem; color:#CDD5E0; border:1px solid rgba(255,255,255,.09); border-radius:6px; font-size:.8rem; font-weight:600; transition:.2s; }
        .top-actions a:hover { color:#C8A96E; border-color:#C8A96E; background:rgba(200,169,110,.08); }
        .quality-main { position:relative; z-index:1; width:min(1360px,100%); margin:0 auto; padding:2rem 1.25rem 3rem; }
        .page-heading { display:flex; justify-content:space-between; align-items:flex-end; gap:1rem; margin-bottom:1.5rem; padding-bottom:1.25rem; border-bottom:1px solid rgba(200,169,110,.2); }
        .eyebrow { color:#C8A96E; font-size:.7rem; font-weight:700; letter-spacing:.14em; text-transform:uppercase; }
        .page-heading h1 { margin:.25rem 0; color:#F0F4F8; font:700 clamp(1.6rem,3vw,2.2rem) 'Barlow Condensed',sans-serif; }
        .page-heading p { color:#8899AA; font-size:.88rem; }
        .panel { overflow:hidden; background:#1A2233; border:1px solid rgba(200,169,110,.15); border-radius:10px; box-shadow:0 12px 32px rgba(0,0,0,.18); }
        .filter-panel { margin-bottom:1rem; padding:1rem; }
        .filter-form { display:grid; grid-template-columns:repeat(3,minmax(150px,1fr)) auto; align-items:end; gap:.75rem; }
        .filter-field { display:grid; gap:.38rem; }
        .filter-field label { color:#8899AA; font-size:.7rem; font-weight:700; letter-spacing:.08em; text-transform:uppercase; }
        .filter-field select { width:100%; min-height:42px; padding:.55rem .7rem; color:#F0F4F8; background:#263248; border:1px solid rgba(200,169,110,.2); border-radius:6px; font:500 .88rem 'Barlow',sans-serif; }
        .filter-field select:focus { outline:2px solid rgba(200,169,110,.45); outline-offset:1px; }
        .filter-field select:disabled { opacity:.55; cursor:not-allowed; }
        .filter-submit { min-height:42px; padding:.55rem 1rem; color:#0D1117; background:#C8A96E; border:1px solid #C8A96E; border-radius:6px; font:700 .82rem 'Barlow Condensed',sans-serif; letter-spacing:.06em; text-transform:uppercase; cursor:pointer; }
        .filter-submit:hover { background:#A07840; border-color:#A07840; }
        .chart-panel { padding:1rem 1rem .5rem; }
        .chart-heading { display:flex; justify-content:space-between; align-items:flex-start; gap:.75rem; padding:.25rem .25rem .75rem; }
        .chart-heading h2 { color:#F0F4F8; font:600 1rem 'Barlow Condensed',sans-serif; letter-spacing:.06em; text-transform:uppercase; }
        .chart-heading p { margin-top:.25rem; color:#8899AA; font-size:.78rem; }
        #quality-line-chart { width:100%; min-height:420px; }
        .chart-empty { display:none; min-height:300px; place-content:center; padding:2rem; color:#8899AA; text-align:center; }
        .chart-empty i { display:block; margin-bottom:.5rem; color:#C8A96E; font-size:1.8rem; }
        .metric-cards { display:grid; grid-template-columns:repeat(4,1fr); gap:.75rem; margin-top:1rem; }
        .metric-card { padding:.9rem 1rem; background:#1A2233; border:1px solid rgba(200,169,110,.13); border-radius:8px; }
        .metric-card span { display:block; color:#8899AA; font-size:.68rem; font-weight:700; letter-spacing:.08em; text-transform:uppercase; }
        .metric-card strong { display:block; margin-top:.3rem; color:#F0F4F8; font:700 1.3rem 'Barlow Condensed',sans-serif; }
        .period-caption { margin:1rem .15rem 0; color:#8899AA; font-size:.78rem; text-align:right; }
        @media (max-width:900px) { .filter-form { grid-template-columns:repeat(2,minmax(150px,1fr)); } .filter-submit { grid-column:1/-1; } }
        @media (max-width:600px) { .quality-topbar { align-items:flex-start; padding:.7rem 1rem; } .top-actions a span { display:none; } .quality-main { padding:1.25rem .75rem 2rem; } .page-heading { align-items:flex-start; flex-direction:column; } .filter-form { grid-template-columns:1fr; } .filter-submit { grid-column:auto; } .metric-cards { grid-template-columns:repeat(2,minmax(0,1fr)); } #quality-line-chart { min-height:330px; } .chart-panel { padding:.75rem .45rem .35rem; } }
    </style>
</head>
<body>
<header class="quality-topbar">
    <div class="brand">
        <span class="brand-mark">PLUS</span>
        <span class="brand-divider"></span>
        <span class="brand-title">Qualidade · Evolução</span>
    </div>
    <nav class="top-actions" aria-label="Navegação da qualidade">
        <a href="dashboard_qualidade.php" aria-label="Voltar ao painel"><i class="bi bi-speedometer2"></i><span>Painel</span></a>
        <a href="listar_amostras.php" aria-label="Histórico de amostras"><i class="bi bi-list-check"></i><span>Amostras</span></a>
        <a href="cadastrar_qualidade.php" aria-label="Cadastrar nova análise"><i class="bi bi-plus-circle"></i><span>Nova análise</span></a>
    </nav>
</header>

<main class="quality-main">
    <section class="page-heading">
        <div>
            <div class="eyebrow">Indicadores operacionais</div>
            <h1>Evolução da qualidade</h1>
            <p>Acompanhe a variação diária dos teores e das recuperações.</p>
        </div>
    </section>

    <section class="panel filter-panel" aria-label="Filtros do gráfico">
        <form method="GET" class="filter-form">
            <div class="filter-field">
                <label for="filter-period">Período</label>
                <select id="filter-period" name="periodo">
                    <?php foreach ($periodos as $chave => $periodo): ?>
                        <option value="<?= htmlspecialchars($chave) ?>" <?= $periodoSelecionado === $chave ? 'selected' : '' ?>>
                            <?= htmlspecialchars($periodo['label']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-field">
                <label for="filter-indicator">Indicador</label>
                <select id="filter-indicator" name="indicador">
                    <?php foreach ($indicadores as $chave => $definicao): ?>
                        <option value="<?= htmlspecialchars($chave) ?>" <?= $indicador === $chave ? 'selected' : '' ?>>
                            <?= htmlspecialchars($definicao['label']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-field" id="flow-filter">
                <label for="filter-flow">Fluxo</label>
                <select id="filter-flow" name="fluxo" <?= $indicadores[$indicador]['tipo'] === 'recuperacao' ? 'disabled' : '' ?>>
                    <?php foreach ($fluxos as $chave => $rotulo): ?>
                        <option value="<?= htmlspecialchars($chave) ?>" <?= $fluxo === $chave ? 'selected' : '' ?>>
                            <?= htmlspecialchars($rotulo) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="filter-submit"><i class="bi bi-funnel"></i> Aplicar filtros</button>
        </form>
    </section>

    <section class="panel chart-panel" aria-labelledby="chart-title">
        <div class="chart-heading">
            <div>
                <h2 id="chart-title"><?= htmlspecialchars($indicadores[$indicador]['label']) ?><?= $indicadores[$indicador]['tipo'] === 'quimica' ? ' · ' . htmlspecialchars($fluxos[$fluxo]) : '' ?></h2>
                <p><?= htmlspecialchars($periodos[$periodoSelecionado]['label']) ?> · médias diárias</p>
            </div>
            <i class="bi bi-graph-up-arrow" aria-hidden="true" style="color:#C8A96E;font-size:1.25rem"></i>
        </div>
        <div id="quality-line-chart" role="img" aria-label="Gráfico de linhas da evolução diária do indicador selecionado"></div>
        <div id="chart-empty" class="chart-empty"><div><i class="bi bi-graph-down"></i>Não há valores registrados para este indicador e fluxo no período.</div></div>
    </section>

    <section class="metric-cards" aria-label="Resumo do indicador">
        <div class="metric-card"><span>Média do período</span><strong id="metric-average">—</strong></div>
        <div class="metric-card"><span>Menor valor</span><strong id="metric-minimum">—</strong></div>
        <div class="metric-card"><span>Maior valor</span><strong id="metric-maximum">—</strong></div>
        <div class="metric-card"><span>Dias com dados</span><strong id="metric-count">—</strong></div>
    </section>
    <p class="period-caption">
        <?= $dataInicial !== null ? 'Janela: ' . date('d/m/Y', strtotime($dataInicial)) . ' a ' . date('d/m/Y', strtotime($dataFinal)) : 'Janela: todo o histórico disponível' ?>
    </p>
</main>

<script type="application/json" id="quality-data"><?= $relatorioJson ?></script>
<script>
    google.charts.load('current', {packages: ['corechart']});
    google.charts.setOnLoadCallback(drawQualityLine);

    var reportData = JSON.parse(document.getElementById('quality-data').textContent);
    var chart = null;
    var indicator = <?= json_encode($indicadores[$indicador]['componente']) ?>;
    var indicatorType = <?= json_encode($indicadores[$indicador]['tipo']) ?>;
    var flow = <?= json_encode($fluxo) ?>;
    var periodStart = <?= json_encode($dataInicial) ?>;
    var periodEnd = <?= json_encode($dataFinal) ?>;
    var seriesColor = indicatorType === 'recuperacao'
        ? '#C8A96E'
        : (flow === 'alimentacao' ? '#C8A96E' : (flow === 'concentrado' ? '#3DAB6A' : '#4A90D9'));
    var percentFormatter = new Intl.NumberFormat('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2});

    function drawQualityLine() {
        var container = document.getElementById('quality-line-chart');
        if (!container) return;

        var recordsByDate = Object.create(null);
        reportData.forEach(function (row) {
            var value = indicatorType === 'quimica'
                ? (row.quimica[flow] ? row.quimica[flow][indicator] : null)
                : row[indicator];
            recordsByDate[row.data] = {
                date: row.data_label,
                value: value === null || value === undefined ? null : Number(value)
            };
        });

        var chartPoints = [];
        if (periodStart && periodEnd) {
            var day = new Date(periodStart + 'T00:00:00Z');
            var finalDay = new Date(periodEnd + 'T00:00:00Z');
            while (day <= finalDay) {
                var isoDate = day.toISOString().slice(0, 10);
                var record = recordsByDate[isoDate];
                chartPoints.push({
                    date: record ? record.date : day.toLocaleDateString('pt-BR', {timeZone: 'UTC'}),
                    value: record ? record.value : null
                });
                day.setUTCDate(day.getUTCDate() + 1);
            }
        } else {
            chartPoints = reportData.map(function (row) {
                return recordsByDate[row.data];
            });
        }
        var values = chartPoints.filter(function (point) {
            return point.value !== null && Number.isFinite(point.value);
        });

        document.getElementById('metric-average').textContent = '—';
        document.getElementById('metric-minimum').textContent = '—';
        document.getElementById('metric-maximum').textContent = '—';
        document.getElementById('metric-count').textContent = String(values.length);
        if (!values.length) {
            container.style.display = 'none';
            document.getElementById('chart-empty').style.display = 'grid';
            return;
        }
        container.style.display = 'block';
        document.getElementById('chart-empty').style.display = 'none';

        var sum = values.reduce(function (total, point) { return total + point.value; }, 0);
        var numbers = values.map(function (point) { return point.value; });
        document.getElementById('metric-average').textContent = percentFormatter.format(sum / values.length) + '%';
        document.getElementById('metric-minimum').textContent = percentFormatter.format(Math.min.apply(null, numbers)) + '%';
        document.getElementById('metric-maximum').textContent = percentFormatter.format(Math.max.apply(null, numbers)) + '%';

        var data = new google.visualization.DataTable();
        data.addColumn('string', 'Data');
        data.addColumn('number', <?= json_encode($indicadores[$indicador]['label'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
        data.addColumn({type: 'string', role: 'tooltip'});
        chartPoints.forEach(function (point) {
            var tooltip = point.value === null
                ? point.date + ': sem amostra'
                : point.date + ': ' + percentFormatter.format(point.value) + '%';
            data.addRow([point.date, point.value, tooltip]);
        });
        var options = {
            backgroundColor: '#1A2233',
            colors: [seriesColor],
            fontName: 'Barlow',
            fontSize: 12,
            chartArea: {left: 65, top: 20, width: '88%', height: '72%'},
            legend: {position: 'none'},
            lineWidth: 3,
            pointSize: chartPoints.length > 120 ? 0 : 5,
            pointsVisible: chartPoints.length <= 120,
            hAxis: {
                textStyle: {color: '#8899AA'},
                slantedText: chartPoints.length > 14,
                showTextEvery: Math.max(1, Math.ceil(chartPoints.length / 14))
            },
            vAxis: {
                title: 'Percentual (%)',
                format: '#,##0.00',
                textStyle: {color: '#8899AA'},
                titleTextStyle: {color: '#8899AA'},
                gridlines: {color: 'rgba(255,255,255,0.08)'}
            },
            tooltip: {isHtml: false},
            interpolateNulls: false
        };
        if (!chart) chart = new google.visualization.LineChart(container);
        chart.draw(data, options);
    }

    var indicatorSelect = document.getElementById('filter-indicator');
    var flowFilter = document.getElementById('flow-filter');
    var flowSelect = document.getElementById('filter-flow');
    if (indicatorSelect && flowFilter && flowSelect) {
        indicatorSelect.addEventListener('change', function () {
            var recovery = this.value.indexOf('recuperacao_') === 0;
            flowFilter.style.opacity = recovery ? '.45' : '1';
            flowSelect.disabled = recovery;
        });
    }
    window.addEventListener('resize', function () {
        if (google.visualization && google.visualization.LineChart) drawQualityLine();
    });
</script>
</body>
</html>
