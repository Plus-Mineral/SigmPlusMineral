<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../treinamentos/matriz_helpers.php');
garantirMatrizTreinamentos($conn);

function dashboardDataValida($valor): string {
    $data = DateTime::createFromFormat('!Y-m-d', (string)$valor);
    return $data && $data->format('Y-m-d') === $valor ? $valor : '';
}

$data_inicio = dashboardDataValida($_GET['data_inicio'] ?? date('Y-m-01'));
$data_fim = dashboardDataValida($_GET['data_fim'] ?? date('Y-m-t', strtotime('+1 year')));
$ges_id = isset($_GET['ges_id']) ? (int)$_GET['ges_id'] : 0;
if ($data_inicio !== '' && $data_fim !== '' && $data_inicio > $data_fim) {
    [$data_inicio, $data_fim] = [$data_fim, $data_inicio];
}

$grupos_ges = [];
$res_grupos = $conn->query("SELECT id, nome, ges_numero FROM setores_grupos WHERE ativo = 1 ORDER BY ges_numero ASC");
if ($res_grupos) {
    $grupos_ges = $res_grupos->fetch_all(MYSQLI_ASSOC);
}

$filtro_visibilidade = function_exists('sqlFiltroVisibilidade') ? sqlFiltroVisibilidade('u') : '';
$filtro_ges = $ges_id > 0
    ? " AND EXISTS (SELECT 1 FROM colaborador_grupo cg_f INNER JOIN setores_grupos sg_f ON sg_f.id = cg_f.grupo_id WHERE cg_f.colaborador_id = u.id AND sg_f.id = $ges_id)"
    : '';
$filtro_periodo = '';
if ($data_inicio !== '') {
    $filtro_periodo .= " AND t.data_treinamento >= '" . $conn->real_escape_string($data_inicio) . "'";
}
if ($data_fim !== '') {
    $filtro_periodo .= " AND t.data_treinamento <= '" . $conn->real_escape_string($data_fim) . "'";
}

$total_ativos = (int)($conn->query("SELECT COUNT(*) FROM usuarios u WHERE u.status_conta = 'Ativo'" . (function_exists('sqlFiltroVisibilidade') ? sqlFiltroVisibilidade('u') : ''))->fetch_row()[0] ?? 0);

$sql_realizados = "SELECT COUNT(*) FROM seguranca_treinamentos t INNER JOIN usuarios u ON u.matricula = t.matricula WHERE t.tipo_registro = 'R' AND u.status_conta = 'Ativo' $filtro_visibilidade $filtro_ges $filtro_periodo";
$total_realizados = (int)($conn->query($sql_realizados)->fetch_row()[0] ?? 0);
$sql_planejados = "SELECT COUNT(*) FROM seguranca_treinamentos t INNER JOIN usuarios u ON u.matricula = t.matricula WHERE t.tipo_registro = 'P' AND u.status_conta = 'Ativo' $filtro_visibilidade $filtro_ges $filtro_periodo
    AND EXISTS (
        SELECT 1
        FROM seguranca_treinamentos r
        WHERE r.tipo_registro = 'R'
          AND r.matricula = t.matricula
          AND r.catalogo_id = t.catalogo_id
          AND DATE_SUB(r.data_vencimento, INTERVAL 7 DAY) = t.data_treinamento
    )";
$total_planejados = (int)($conn->query($sql_planejados)->fetch_row()[0] ?? 0);
$total_programado = $total_realizados + $total_planejados;
$pct_conformidade = $total_programado > 0 ? round(($total_realizados / $total_programado) * 100) : 0;

$sql_vencidos = "SELECT COUNT(DISTINCT t.matricula) FROM seguranca_treinamentos t INNER JOIN usuarios u ON u.matricula = t.matricula WHERE t.tipo_registro = 'R' AND t.bloqueia_credencial = 1 AND t.data_vencimento < CURDATE() AND u.status_conta = 'Ativo' $filtro_visibilidade $filtro_ges";
$total_vencidos = (int)($conn->query($sql_vencidos)->fetch_row()[0] ?? 0);
$sql_horas = "SELECT COALESCE(SUM(TIME_TO_SEC(REPLACE(t.carga_horaria, 'h', ''))), 0) FROM seguranca_treinamentos t INNER JOIN usuarios u ON u.matricula = t.matricula WHERE t.tipo_registro = 'R' AND u.status_conta = 'Ativo' $filtro_visibilidade $filtro_ges $filtro_periodo";
$total_horas = (int)($conn->query($sql_horas)->fetch_row()[0] ?? 0);
$total_horas_formatado = floor($total_horas / 3600);

$sql_alertas = "SELECT u.nome_completo, u.matricula, t.nome_treinamento, t.data_vencimento, DATEDIFF(t.data_vencimento, CURDATE()) AS dias_restantes FROM seguranca_treinamentos t INNER JOIN usuarios u ON u.matricula = t.matricula WHERE t.tipo_registro = 'R' AND t.data_vencimento BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) AND u.status_conta = 'Ativo' $filtro_visibilidade $filtro_ges ORDER BY t.data_vencimento ASC LIMIT 8";
$alertas = [];
$res_alertas = $conn->query($sql_alertas);
if ($res_alertas) {
    $alertas = $res_alertas->fetch_all(MYSQLI_ASSOC);
}

$graf_inicio = $data_inicio ?: date('Y-m-d', strtotime('-11 months'));
$graf_fim = $data_fim ?: date('Y-m-d');
$graf_inicio_esc = $conn->real_escape_string($graf_inicio);
$graf_fim_esc = $conn->real_escape_string($graf_fim);
$sql_grafico = "SELECT DATE_FORMAT(t.data_treinamento, '%Y-%m') AS mes, SUM(t.tipo_registro = 'R') AS realizados, SUM(t.tipo_registro = 'P') AS planejados FROM seguranca_treinamentos t INNER JOIN usuarios u ON u.matricula = t.matricula WHERE t.data_treinamento BETWEEN '$graf_inicio_esc' AND '$graf_fim_esc' AND u.status_conta = 'Ativo' $filtro_visibilidade $filtro_ges GROUP BY mes ORDER BY mes ASC";
$graf_labels = [];
$graf_realizados = [];
$graf_planejados = [];
$res_grafico = $conn->query($sql_grafico);
if ($res_grafico) {
    while ($linha = $res_grafico->fetch_assoc()) {
        $graf_labels[] = date('m/Y', strtotime($linha['mes'] . '-01'));
        $graf_realizados[] = (int)$linha['realizados'];
        $graf_planejados[] = (int)$linha['planejados'];
    }
}

$ges_labels = [];
$ges_values = [];
$res_ges = $conn->query("SELECT sg.ges_numero, sg.nome, COUNT(DISTINCT u.id) AS total FROM setores_grupos sg LEFT JOIN colaborador_grupo cg ON cg.grupo_id = sg.id LEFT JOIN usuarios u ON u.id = cg.colaborador_id AND u.status_conta = 'Ativo' WHERE sg.ativo = 1 GROUP BY sg.id, sg.ges_numero, sg.nome ORDER BY sg.ges_numero ASC");
if ($res_ges) {
    while ($linha = $res_ges->fetch_assoc()) {
        $ges_labels[] = 'GES ' . (int)$linha['ges_numero'];
        $ges_values[] = (int)$linha['total'];
    }
}

$filtro_query = http_build_query(array_filter(['data_inicio' => $data_inicio, 'data_fim' => $data_fim, 'ges_id' => $ges_id > 0 ? $ges_id : '']));
?>
<!DOCTYPE html>
<html lang="pt-br">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SESMT | Dashboard de Segurança</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600;700&family=Barlow+Condensed:wght@500;600;700&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
    :root {
        --ink: #0D1117;
        --slate: #1A2233;
        --steel: #263248;
        --ore: #C8A96E;
        --ore-dk: #A07840;
        --mist: #8899AA;
        --cloud: #CDD5E0;
        --white: #F0F4F8;
        --line: rgba(200, 169, 110, .15);
        --success: #4CAF50;
        --danger: #D94F4F;
        --warn: #E0A84F;
        --info: #5B9BD5
    }

    * {
        box-sizing: border-box
    }

    body {
        margin: 0;
        min-height: 100vh;
        background: var(--ink);
        color: var(--cloud);
        font-family: 'Barlow', sans-serif
    }

    body::before {
        content: '';
        position: fixed;
        inset: 0;
        pointer-events: none;
        background-image: repeating-linear-gradient(0deg, transparent, transparent 59px, rgba(255, 255, 255, .018) 59px, rgba(255, 255, 255, .018) 60px), repeating-linear-gradient(90deg, transparent, transparent 59px, rgba(255, 255, 255, .018) 59px, rgba(255, 255, 255, .018) 60px)
    }

    .topbar {
        position: sticky;
        top: 0;
        z-index: 10;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 1rem;
        flex-wrap: wrap;
        padding: .8rem 2rem;
        background: var(--slate);
        border-bottom: 1px solid var(--line)
    }

    .brand {
        display: flex;
        align-items: center;
        gap: .7rem
    }

    .brand strong {
        color: var(--ore);
        font: 700 1.55rem/1 'Barlow Condensed', sans-serif;
        letter-spacing: .08em
    }

    .brand span {
        padding-left: .7rem;
        border-left: 1px solid var(--line);
        color: var(--mist);
        font: 600 .78rem 'Barlow Condensed', sans-serif;
        letter-spacing: .14em;
        text-transform: uppercase
    }

    .nav-actions {
        display: flex;
        gap: .5rem;
        flex-wrap: wrap
    }

    .btn-nav {
        display: inline-flex;
        align-items: center;
        gap: .4rem;
        padding: .45rem .8rem;
        border: 1px solid var(--line);
        border-radius: 4px;
        color: var(--cloud);
        background: transparent;
        font: 600 .76rem 'Barlow Condensed', sans-serif;
        letter-spacing: .08em;
        text-decoration: none;
        text-transform: uppercase
    }

    .btn-nav:hover {
        color: var(--ore);
        border-color: var(--ore)
    }

    .btn-nav.primary {
        color: var(--ink);
        background: var(--ore);
        border-color: var(--ore)
    }

    main {
        position: relative;
        z-index: 1;
        max-width: 1500px;
        margin: auto;
        padding: 1.7rem 2rem 3rem
    }

    .hero {
        display: flex;
        justify-content: space-between;
        align-items: end;
        gap: 1rem;
        margin-bottom: 1.4rem
    }

    .eyebrow {
        color: var(--ore);
        font: 700 .7rem 'Barlow Condensed', sans-serif;
        letter-spacing: .2em;
        text-transform: uppercase
    }

    h1 {
        margin: .25rem 0 0;
        color: var(--white);
        font: 700 2rem/1 'Barlow Condensed', sans-serif;
        text-transform: uppercase
    }

    .hero p {
        margin: .45rem 0 0;
        color: var(--mist);
        font-size: .88rem
    }

    .filters {
        display: flex;
        align-items: end;
        gap: .7rem;
        flex-wrap: wrap;
        padding: 1rem 1.1rem;
        margin-bottom: 1.4rem;
        background: var(--slate);
        border: 1px solid var(--line);
        border-radius: 7px
    }

    .field {
        min-width: 160px;
        flex: 1
    }

    .field.ges {
        min-width: 230px
    }

    .field label {
        display: block;
        margin-bottom: .3rem;
        color: var(--mist);
        font: 600 .63rem 'Barlow Condensed', sans-serif;
        letter-spacing: .14em;
        text-transform: uppercase
    }

    .field input,
    .field select {
        width: 100%;
        min-height: 35px;
        padding: .4rem .6rem;
        color: var(--white);
        background: var(--steel);
        border: 1px solid var(--line);
        border-radius: 4px;
        font: .8rem 'Barlow', sans-serif
    }

    .field input:focus,
    .field select:focus {
        outline: none;
        border-color: var(--ore)
    }

    .field select option {
        background: var(--slate)
    }

    .filter-actions {
        display: flex;
        gap: .5rem
    }

    .btn-filter {
        min-height: 35px;
        padding: .4rem .8rem;
        border: 1px solid var(--ore);
        border-radius: 4px;
        color: var(--ink);
        background: var(--ore);
        font: 700 .72rem 'Barlow Condensed', sans-serif;
        letter-spacing: .1em;
        text-transform: uppercase;
        cursor: pointer
    }

    .btn-filter.clear {
        color: var(--mist);
        background: transparent;
        border-color: var(--line);
        text-decoration: none
    }

    .kpis {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 1rem;
        margin-bottom: 1.4rem
    }

    .kpi,
    .panel {
        background: var(--slate);
        border: 1px solid var(--line);
        border-radius: 7px
    }

    .kpi {
        display: flex;
        align-items: center;
        gap: .9rem;
        padding: 1rem 1.1rem
    }

    .kpi-icon {
        display: grid;
        place-items: center;
        width: 42px;
        height: 42px;
        border-radius: 6px;
        font-size: 1.25rem
    }

    .kpi-icon.blue {
        color: var(--info);
        background: rgba(91, 155, 213, .12)
    }

    .kpi-icon.green {
        color: var(--success);
        background: rgba(76, 175, 80, .12)
    }

    .kpi-icon.gold {
        color: var(--ore);
        background: rgba(200, 169, 110, .12)
    }

    .kpi-icon.red {
        color: var(--danger);
        background: rgba(217, 79, 79, .12)
    }

    .kpi-label {
        color: var(--mist);
        font-size: .65rem;
        font-weight: 600;
        letter-spacing: .13em;
        text-transform: uppercase
    }

    .kpi-value {
        margin-top: .2rem;
        color: var(--white);
        font: 700 1.8rem/1 'Barlow Condensed', sans-serif
    }

    .kpi-sub {
        margin-top: .25rem;
        color: var(--mist);
        font-size: .72rem
    }

    .grid {
        display: grid;
        grid-template-columns: 1.35fr 1fr;
        gap: 1.4rem;
        margin-bottom: 1.4rem
    }

    .panel-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: .7rem;
        padding: .9rem 1.1rem;
        border-bottom: 1px solid var(--line)
    }

    .panel-title {
        color: var(--white);
        font: 700 .82rem 'Barlow Condensed', sans-serif;
        letter-spacing: .12em;
        text-transform: uppercase
    }

    .panel-title i {
        margin-right: .4rem;
        color: var(--ore)
    }

    .panel-body {
        padding: 1rem 1.1rem
    }

    .chart-box {
        position: relative;
        height: 250px
    }

    .alert-panel {
        margin-bottom: 1.4rem
    }

    .alert-table {
        width: 100%;
        border-collapse: collapse;
        font-size: .8rem
    }

    .alert-table th {
        padding: .6rem .7rem;
        color: var(--mist);
        border-bottom: 1px solid var(--line);
        font: 600 .62rem 'Barlow Condensed', sans-serif;
        letter-spacing: .12em;
        text-align: left;
        text-transform: uppercase
    }

    .alert-table td {
        padding: .65rem .7rem;
        border-bottom: 1px solid rgba(255, 255, 255, .04)
    }

    .alert-table tr:last-child td {
        border-bottom: 0
    }

    .badge-warn {
        padding: .2rem .45rem;
        color: var(--warn);
        background: rgba(224, 168, 79, .12);
        border-radius: 3px;
        font-size: .7rem
    }

    .empty {
        padding: 1.6rem;
        color: var(--mist);
        text-align: center;
        font-size: .82rem
    }

    .module-grid {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 1rem
    }

    .module {
        min-height: 118px;
        padding: 1rem;
        background: var(--slate);
        border: 1px solid var(--line);
        border-radius: 7px;
        text-decoration: none
    }

    .module:hover {
        border-color: var(--ore);
        transform: translateY(-2px)
    }

    .module i {
        color: var(--ore);
        font-size: 1.3rem
    }

    .module strong {
        display: block;
        margin-top: .6rem;
        color: var(--white);
        font: 700 .9rem 'Barlow Condensed', sans-serif;
        letter-spacing: .08em;
        text-transform: uppercase
    }

    .module small {
        display: block;
        margin-top: .25rem;
        color: var(--mist);
        font-size: .72rem
    }

    .module.pending {
        opacity: .65;
        cursor: default
    }

    @media(max-width:1000px) {
        .kpis {
            grid-template-columns: repeat(2, 1fr)
        }

        .grid {
            grid-template-columns: 1fr
        }

        .module-grid {
            grid-template-columns: repeat(2, 1fr)
        }
    }

    @media(max-width:600px) {
        main {
            padding: 1.2rem 1rem 2rem
        }

        .topbar {
            padding: .8rem 1rem
        }

        .hero {
            display: block
        }

        .kpis,
        .module-grid {
            grid-template-columns: 1fr
        }

        .brand span {
            display: none
        }
    }
    </style>
</head>

<body>
    <header class="topbar">
        <div class="brand"><strong>SIGM</strong><span>Dashboard de Segurança do Trabalho</span></div>
        <nav class="nav-actions"><a href="../dashboard.php" class="btn-nav"><i class="bi bi-house-door"></i>
                Início</a><a
                href="../treinamentos/index.php<?= $filtro_query ? '?' . htmlspecialchars($filtro_query) : '' ?>"
                class="btn-nav primary"><i class="bi bi-mortarboard"></i> Treinamentos</a><a
                href="gerir_validade_epi.php" class="btn-nav"><i class="bi bi-shield-check"></i> EPIs</a></nav>
    </header>
    <main>
        <section class="hero">
            <div>
                <div class="eyebrow">Visão geral · SESMT</div>
                <h1>Segurança do trabalho</h1>
                <p>Indicadores de conformidade, capacitação e atenção operacional.</p>
            </div>
            <div class="eyebrow">Atualizado em <?= date('d/m/Y H:i') ?></div>
        </section>
        <form class="filters" method="GET">
            <div class="field"><label for="data_inicio">Data inicial</label><input type="date" id="data_inicio"
                    name="data_inicio" value="<?= htmlspecialchars($data_inicio) ?>"></div>
            <div class="field"><label for="data_fim">Data final</label><input type="date" id="data_fim" name="data_fim"
                    value="<?= htmlspecialchars($data_fim) ?>"></div>
            <div class="field ges"><label for="ges_id">Grupo GES</label><select id="ges_id" name="ges_id">
                    <option value="0">Todos os grupos</option><?php foreach ($grupos_ges as $grupo): ?><option
                        value="<?= (int)$grupo['id'] ?>" <?= $ges_id === (int)$grupo['id'] ? 'selected' : '' ?>>GES
                        <?= (int)$grupo['ges_numero'] ?> - <?= htmlspecialchars($grupo['nome']) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="filter-actions"><button type="submit" class="btn-filter"><i class="bi bi-funnel"></i>
                    Filtrar</button><a href="seguranca_dashboard.php" class="btn-filter clear">Limpar</a></div>
        </form>
        <section class="kpis">
            <article class="kpi">
                <div class="kpi-icon blue"><i class="bi bi-people"></i></div>
                <div>
                    <div class="kpi-label">Colaboradores ativos</div>
                    <div class="kpi-value"><?= number_format($total_ativos, 0, ',', '.') ?></div>
                    <div class="kpi-sub">Base visível no sistema</div>
                </div>
            </article>
            <article class="kpi">
                <div class="kpi-icon green"><i class="bi bi-patch-check"></i></div>
                <div>
                    <div class="kpi-label">Conformidade</div>
                    <div class="kpi-value"><?= $pct_conformidade ?>%</div>
                    <div class="kpi-sub"><?= $total_realizados ?> realizados de <?= $total_programado ?> registros</div>
                </div>
            </article>
            <article class="kpi">
                <div class="kpi-icon gold"><i class="bi bi-clock-history"></i></div>
                <div>
                    <div class="kpi-label">Horas treinadas</div>
                    <div class="kpi-value"><?= number_format($total_horas_formatado, 0, ',', '.') ?>h</div>
                    <div class="kpi-sub"><?= $total_planejados ?> treinamentos planejados</div>
                </div>
            </article>
            <article class="kpi">
                <div class="kpi-icon red"><i class="bi bi-exclamation-triangle"></i></div>
                <div>
                    <div class="kpi-label">Colaboradores vencidos</div>
                    <div class="kpi-value"><?= $total_vencidos ?></div>
                    <div class="kpi-sub">Capacitação bloqueante vencida</div>
                </div>
            </article>
        </section>
        <section class="grid">
            <article class="panel">
                <div class="panel-head"><span class="panel-title"><i class="bi bi-bar-chart-line"></i> Treinamentos no
                        período</span></div>
                <div class="panel-body">
                    <div class="chart-box"><canvas id="graficoTreinamentos"></canvas></div>
                </div>
            </article>
            <article class="panel">
                <div class="panel-head"><span class="panel-title"><i class="bi bi-diagram-3"></i> Colaboradores por
                        GES</span></div>
                <div class="panel-body">
                    <div class="chart-box"><canvas id="graficoGes"></canvas></div>
                </div>
            </article>
        </section>
        <section class="panel alert-panel">
            <div class="panel-head"><span class="panel-title"><i class="bi bi-calendar2-week"></i> Próximos
                    vencimentos</span><a href="../treinamentos/index.php" class="btn-nav">Ver treinamentos</a></div>
            <?php if ($alertas): ?><div class="table-responsive">
                <table class="alert-table">
                    <thead>
                        <tr>
                            <th>Colaborador</th>
                            <th>Capacitação</th>
                            <th>Vencimento</th>
                            <th>Prazo</th>
                        </tr>
                    </thead>
                    <tbody><?php foreach ($alertas as $alerta): ?><tr>
                            <td><strong><?= htmlspecialchars($alerta['nome_completo']) ?></strong><br><small><?= htmlspecialchars($alerta['matricula']) ?></small>
                            </td>
                            <td><?= htmlspecialchars($alerta['nome_treinamento']) ?></td>
                            <td><?= date('d/m/Y', strtotime($alerta['data_vencimento'])) ?></td>
                            <td><span class="badge-warn">Em <?= (int)$alerta['dias_restantes'] ?> dias</span></td>
                        </tr><?php endforeach; ?></tbody>
                </table>
            </div><?php else: ?><div class="empty">Nenhum vencimento nos próximos 30 dias para os filtros selecionados.
            </div><?php endif; ?>
        </section>
        <div class="eyebrow" style="margin:0 0 .8rem;">Módulos de segurança</div>
        <section class="module-grid"><a href="cartao_bloqueio.php" class="module"><i
                    class="bi bi-person-vcard"></i><strong>Cartão de bloqueio</strong><small>Editar, identificar e imprimir o cartão do colaborador.</small></a><a href="../treinamentos/index.php" class="module"><i
                    class="bi bi-mortarboard"></i><strong>Matriz de treinamentos</strong><small>Catálogo, realizados,
                    planejados e conformidade.</small></a><a href="../relatorios.php" class="module"><i
                    class="bi bi-file-earmark-bar-graph"></i><strong>Relatórios</strong><small>Consultar relatórios
                    disponíveis no SIGM.</small></a>
            <div class="module pending"><i
                    class="bi bi-person-walking"></i><strong>Afastamentos</strong><small>Indicadores serão habilitados
                    após integração da base.</small></div>
            <div class="module pending"><i class="bi bi-clipboard2-pulse"></i><strong>Análise de
                    acidentes</strong><small>Indicadores serão habilitados após integração da base.</small></div>
        </section>
    </main>
    <script>
    const chartColors = {
        ore: '#C8A96E',
        success: '#4CAF50',
        info: '#5B9BD5',
        grid: 'rgba(205,213,224,.10)',
        text: '#8899AA'
    };
    new Chart(document.getElementById('graficoTreinamentos'), {
        type: 'bar',
        data: {
            labels: <?= json_encode($graf_labels) ?>,
            datasets: [{
                label: 'Realizados',
                data: <?= json_encode($graf_realizados) ?>,
                backgroundColor: chartColors.success,
                borderRadius: 3
            }, {
                label: 'Planejados',
                data: <?= json_encode($graf_planejados) ?>,
                backgroundColor: chartColors.info,
                borderRadius: 3
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    labels: {
                        color: chartColors.text,
                        font: {
                            family: 'Barlow'
                        }
                    }
                }
            },
            scales: {
                x: {
                    grid: {
                        display: false
                    },
                    ticks: {
                        color: chartColors.text
                    }
                },
                y: {
                    beginAtZero: true,
                    grid: {
                        color: chartColors.grid
                    },
                    ticks: {
                        color: chartColors.text,
                        precision: 0
                    }
                }
            }
        }
    });
    new Chart(document.getElementById('graficoGes'), {
        type: 'doughnut',
        data: {
            labels: <?= json_encode($ges_labels) ?>,
            datasets: [{
                data: <?= json_encode($ges_values) ?>,
                backgroundColor: ['#C8A96E', '#5B9BD5', '#4CAF50', '#E0A84F', '#D94F4F', '#8B7DB8',
                    '#6FB1A0', '#D47F5B'
                ],
                borderColor: '#1A2233',
                borderWidth: 3
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '62%',
            plugins: {
                legend: {
                    position: 'right',
                    labels: {
                        color: chartColors.text,
                        padding: 12,
                        font: {
                            family: 'Barlow'
                        }
                    }
                }
            }
        }
    });
    </script>
</body>

</html>