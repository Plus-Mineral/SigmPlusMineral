<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../treinamentos/matriz_helpers.php');
garantirMatrizTreinamentos($conn);

$filtro_visibilidade = function_exists('sqlFiltroVisibilidade') ? sqlFiltroVisibilidade('u') : '';
$consultarInteiro = static function (string $sql, string $contexto) use ($conn): int {
    $resultado = $conn->query($sql);
    if (!$resultado) {
        throw new RuntimeException($contexto . ': ' . $conn->error);
    }
    $linha = $resultado->fetch_row();
    $resultado->free();
    return (int)($linha[0] ?? 0);
};

$total_ativos = $consultarInteiro(
    "SELECT COUNT(*)
     FROM usuarios u
     WHERE u.status_conta = 'Ativo'
       AND u.visibilidade != 'fantasma'
       AND (u.data_contratacao IS NULL OR u.data_contratacao <= CURDATE())
       AND (u.data_desligamento IS NULL OR u.data_desligamento >= CURDATE())"
       . $filtro_visibilidade,
    'Não foi possível consultar os colaboradores ativos de hoje'
);

$sql_realizados = "SELECT COUNT(*) FROM seguranca_treinamentos t INNER JOIN usuarios u ON u.matricula = t.matricula WHERE t.tipo_registro = 'R' AND u.status_conta = 'Ativo' $filtro_visibilidade";
$total_realizados = $consultarInteiro($sql_realizados, 'Não foi possível contar os treinamentos realizados');
$sql_planejados = "SELECT COUNT(*) FROM seguranca_treinamentos t INNER JOIN usuarios u ON u.matricula = t.matricula WHERE t.tipo_registro = 'P' AND u.status_conta = 'Ativo' $filtro_visibilidade
    AND EXISTS (
        SELECT 1
        FROM seguranca_treinamentos r
        WHERE r.tipo_registro = 'R'
          AND r.matricula = t.matricula
          AND r.catalogo_id = t.catalogo_id
          AND DATE_SUB(r.data_vencimento, INTERVAL 7 DAY) = t.data_treinamento
    )";
$total_planejados = $consultarInteiro($sql_planejados, 'Não foi possível contar os treinamentos planejados');
$total_programado = $total_realizados + $total_planejados;
$pct_conformidade = $total_programado > 0 ? round(($total_realizados / $total_programado) * 100) : 0;

$data_vencimento_sql = expressaoDataVencimentoTreinamento('t', 'mtc_venc');
$filtro_treinamento_ges = expressaoFiltroTreinamentoGes();
$filtro_base_validade = "FROM seguranca_treinamentos t
    INNER JOIN usuarios u ON u.matricula = t.matricula
    LEFT JOIN matriz_treinamentos_catalogo mtc_venc ON mtc_venc.id = t.catalogo_id
    WHERE u.status_conta = 'Ativo'
      AND u.visibilidade != 'fantasma'
      AND t.tipo_registro = 'R'
      $filtro_treinamento_ges
      AND t.id = (
          SELECT r2.id
          FROM seguranca_treinamentos r2
          WHERE r2.matricula = t.matricula
            AND (
                (t.catalogo_id > 0 AND r2.catalogo_id = t.catalogo_id)
                OR ((t.catalogo_id IS NULL OR t.catalogo_id = 0) AND r2.nome_treinamento = t.nome_treinamento)
            )
            AND r2.tipo_registro = 'R'
          ORDER BY r2.data_treinamento DESC, r2.id DESC
          LIMIT 1
      )";

$sql_vencidos = "SELECT COUNT(DISTINCT u.matricula) $filtro_base_validade
    AND ({$data_vencimento_sql}) IS NOT NULL
    AND ({$data_vencimento_sql}) < CURDATE()";
$total_vencidos = $consultarInteiro($sql_vencidos, 'Não foi possível contar os treinamentos vencidos');

$filtro_proximos = "$filtro_base_validade
    AND ({$data_vencimento_sql}) BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)";
$sql_alertas = "SELECT u.nome_completo, u.matricula, u.setor, t.nome_treinamento,
                       ({$data_vencimento_sql}) AS data_vencimento,
                       DATEDIFF(({$data_vencimento_sql}), CURDATE()) AS dias_restantes
                $filtro_proximos
                ORDER BY data_vencimento ASC, u.nome_completo ASC
                LIMIT 8";
$res_alertas = $conn->query($sql_alertas);
if (!$res_alertas) {
    throw new RuntimeException('Não foi possível consultar os próximos vencimentos: ' . $conn->error);
}
$alertas = $res_alertas->fetch_all(MYSQLI_ASSOC);
$res_alertas->free();
$total_alertas = $consultarInteiro(
    "SELECT COUNT(*) $filtro_proximos",
    'Não foi possível contar os próximos vencimentos'
);

$sql_horas = "SELECT COALESCE(SUM(TIME_TO_SEC(REPLACE(t.carga_horaria, 'h', ''))), 0) FROM seguranca_treinamentos t INNER JOIN usuarios u ON u.matricula = t.matricula WHERE t.tipo_registro = 'R' AND u.status_conta = 'Ativo' $filtro_visibilidade";
$total_horas = $consultarInteiro($sql_horas, 'Não foi possível somar as horas de treinamento');
$total_horas_formatado = floor($total_horas / 3600);

$sst_indicadores = obterIndicadoresSst($conn);
$sst_hht_anual = $sst_indicadores['hht_anual'];
$sst_hhi_anual = $sst_indicadores['hhi_anual'];
$sst_hht_rotulo = $sst_indicadores['hht_origem'] === 'importado' ? 'importado' : 'estimado';
$sst_mes_atual = $sst_indicadores['mes_atual'];
$sst_nomes_mes = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
$sst_trabalhadores_mes = $sst_indicadores['trabalhadores_mes'];
$sst_hht_mes = $sst_indicadores['hht_mes'];
$sst_hhi_mes = $sst_indicadores['hhi_mes'];
$sst_horas_treinamento_mes = $sst_indicadores['horas_treinamento_mes'];
$sst_efetivo_mes_atual = $sst_indicadores['efetivo_mes_atual'];
$sst_horas_treinamento_anual = array_sum($sst_indicadores['horas_treinamento_mes']);
$sst_efetividade_treinamentos = $sst_hhi_anual > 0
    ? round(($sst_horas_treinamento_anual / $sst_hhi_anual) * 100, 1)
    : null;

$total_acidentes_ano = null;
$resultadoTabelaDiaria = $conn->query(
    "SELECT 1
     FROM information_schema.tables
     WHERE table_schema = DATABASE()
       AND table_name = 'relatorios_diarios'
     LIMIT 1"
);
if (!$resultadoTabelaDiaria) {
    throw new RuntimeException('Não foi possível verificar os Relatórios Diários: ' . $conn->error);
}
$temTabelaDiaria = $resultadoTabelaDiaria->num_rows > 0;
$resultadoTabelaDiaria->free();

if ($temTabelaDiaria) {
    $data_inicio_ano = sprintf('%04d-01-01', $sst_indicadores['ano']);
    $stmtDiarios = $conn->prepare(
        'SELECT data_relatorio, dados_json
         FROM relatorios_diarios
         WHERE data_relatorio BETWEEN ? AND ?
         ORDER BY data_relatorio ASC'
    );
    if (!$stmtDiarios) {
        throw new RuntimeException('Não foi possível preparar a consulta dos Relatórios Diários: ' . $conn->error);
    }
    if (!$stmtDiarios->bind_param('ss', $data_inicio_ano, $sst_indicadores['hoje']) || !$stmtDiarios->execute()) {
        $erro = $stmtDiarios->error;
        $stmtDiarios->close();
        throw new RuntimeException('Não foi possível consultar os Relatórios Diários: ' . $erro);
    }

    $resultadoDiarios = $stmtDiarios->get_result();
    if ($resultadoDiarios->num_rows > 0) {
        $total_acidentes_ano = 0;
        while ($diario = $resultadoDiarios->fetch_assoc()) {
            try {
                $dadosDiario = json_decode($diario['dados_json'], true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                error_log('JSON inválido no Relatório Diário de ' . $diario['data_relatorio']);
                $stmtDiarios->close();
                throw new RuntimeException('Há dados inválidos em um Relatório Diário; a taxa de acidentes não pode ser calculada.', 0, $exception);
            }
            if (!is_array($dadosDiario)) {
                $stmtDiarios->close();
                throw new RuntimeException('A estrutura de um Relatório Diário está inválida; a taxa de acidentes não pode ser calculada.');
            }

            $seguranca = is_array($dadosDiario['seguranca'] ?? null) ? $dadosDiario['seguranca'] : [];
            $comPerda = filter_var($seguranca['acidentes_com_perda_tempo'] ?? 0, FILTER_VALIDATE_INT);
            $semPerda = filter_var($seguranca['acidentes_sem_perda_tempo'] ?? 0, FILTER_VALIDATE_INT);
            if ($comPerda === false || $semPerda === false || $comPerda < 0 || $semPerda < 0) {
                $stmtDiarios->close();
                throw new RuntimeException('Há contagens inválidas em um Relatório Diário; a taxa de acidentes não pode ser calculada.');
            }
            $total_acidentes_ano += $comPerda + $semPerda;
        }
    }
    $stmtDiarios->close();
}

$sst_taxa_acidentes = $total_acidentes_ano !== null && $sst_hht_anual > 0
    ? round(($total_acidentes_ano * 1000000) / $sst_hht_anual, 2)
    : null;

$sql_grafico = "SELECT DATE_FORMAT(t.data_treinamento, '%Y-%m') AS mes, SUM(t.tipo_registro = 'R') AS realizados, SUM(t.tipo_registro = 'P') AS planejados FROM seguranca_treinamentos t INNER JOIN usuarios u ON u.matricula = t.matricula WHERE u.status_conta = 'Ativo' $filtro_visibilidade GROUP BY mes ORDER BY mes ASC";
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
        grid-template-columns: 1fr;
        gap: 1.4rem;
        margin-bottom: 1.4rem
    }

    .sst-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 1.4rem;
        margin-bottom: .65rem
    }

    .sst-grid .panel-wide {
        grid-column: 1 / -1
    }

    .sst-note {
        margin: 0 0 1.4rem;
        color: var(--mist);
        font-size: .78rem;
        line-height: 1.5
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

        .sst-grid {
            grid-template-columns: 1fr
        }

        .sst-grid .panel-wide {
            grid-column: auto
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
                Início                </a><a
                    href="../treinamentos/index.php"
                class="btn-nav primary"><i class="bi bi-mortarboard"></i> Treinamentos</a><a
                href="gerir_validade_epi.php" class="btn-nav"><i class="bi bi-shield-check"></i> EPIs</a>
            <?php if ($is_seguranca || $is_admin || $is_master): ?><a href="importar_hht.php" class="btn-nav"><i
                    class="bi bi-upload"></i> Importar HHT</a><?php endif; ?>
            <?php if ($is_seguranca || $is_admin || $is_master): ?><a href="exportar_dashboard.php" class="btn-nav"><i
                    class="bi bi-file-earmark-bar-graph"></i> Exportar SST Excel</a><?php endif; ?>
        </nav>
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
        <section class="kpis">
            <article class="kpi">
                <div class="kpi-icon gold"><i class="bi bi-clock-history"></i></div>
                <div>
                    <div class="kpi-label">HHT total do ano</div>
                    <div class="kpi-value"><?= number_format($sst_hht_anual, 1, ',', '.') ?></div>
                    <div class="kpi-sub">Horas-homem <?= $sst_hht_rotulo ?> em <?= (int)$sst_indicadores['ano'] ?></div>
                </div>
            </article>
            <article class="kpi">
                <div class="kpi-icon blue"><i class="bi bi-activity"></i></div>
                <div>
                    <div class="kpi-label">HHI anual</div>
                    <div class="kpi-value"><?= number_format($sst_hhi_anual, 1, ',', '.') ?></div>
                    <div class="kpi-sub">2% do HHT <?= $sst_hht_rotulo ?> em <?= (int)$sst_indicadores['ano'] ?></div>
                </div>
            </article>
            <article class="kpi">
                <div class="kpi-icon blue"><i class="bi bi-people"></i></div>
                <div>
                    <div class="kpi-label">Funcionários ativos</div>
                    <div class="kpi-value"><?= number_format($total_ativos, 0, ',', '.') ?></div>
                    <div class="kpi-sub">Ativos em <?= date('d/m/Y') ?></div>
                </div>
            </article>
            <article class="kpi">
                <div class="kpi-icon blue"><i class="bi bi-people-fill"></i></div>
                <div>
                    <div class="kpi-label">Funcionários ativos no mês</div>
                    <div class="kpi-value"><?= number_format($sst_efetivo_mes_atual, 0, ',', '.') ?></div>
                    <div class="kpi-sub">Efetivo em <?= $sst_nomes_mes[$sst_mes_atual - 1] ?>/<?= (int)$sst_indicadores['ano'] ?></div>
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
                    <div class="kpi-label">Funcionários vencidos</div>
                    <div class="kpi-value"><?= $total_vencidos ?></div>
                    <div class="kpi-sub">Última realização obrigatória vencida</div>
                </div>
            </article>
            <article class="kpi">
                <div class="kpi-icon gold"><i class="bi bi-calendar2-week"></i></div>
                <div>
                    <div class="kpi-label">Vencimentos em 30 dias</div>
                    <div class="kpi-value"><?= number_format($total_alertas, 0, ',', '.') ?></div>
                    <div class="kpi-sub">Treinamentos obrigatórios da última realização</div>
                </div>
            </article>
            <article class="kpi">
                <div class="kpi-icon green"><i class="bi bi-mortarboard"></i></div>
                <div>
                    <div class="kpi-label">Efetividade dos treinamentos</div>
                    <div class="kpi-value"><?= $sst_efetividade_treinamentos === null ? 'N/D' : number_format($sst_efetividade_treinamentos, 1, ',', '.') . '%' ?></div>
                    <div class="kpi-sub">Base geral: cobertura <?= number_format($sst_horas_treinamento_anual, 1, ',', '.') ?> h / <?= number_format($sst_hhi_anual, 1, ',', '.') ?> h HHI em <?= (int)$sst_indicadores['ano'] ?></div>
                </div>
            </article>
            <article class="kpi">
                <div class="kpi-icon red"><i class="bi bi-activity"></i></div>
                <div>
                    <div class="kpi-label">Taxa de acidentes / 1.000.000 HHT</div>
                    <div class="kpi-value"><?= $sst_taxa_acidentes === null ? 'N/D' : number_format($sst_taxa_acidentes, 2, ',', '.') ?></div>
                    <div class="kpi-sub">Base geral: <?= $total_acidentes_ano === null ? 'sem Relatórios Diários no ano' : number_format($total_acidentes_ano, 0, ',', '.') . ' acidentes' ?> / <?= number_format($sst_hht_anual, 1, ',', '.') ?> h HHT <?= $sst_hht_rotulo ?> em <?= (int)$sst_indicadores['ano'] ?>; taxa descritiva dos relatórios disponíveis, não probabilidade</div>
                </div>
            </article>
        </section>
        <div class="eyebrow" style="margin:0 0 .8rem;">Indicadores de segurança do trabalho · <?= (int)$sst_indicadores['ano'] ?></div>
        <section class="sst-grid">
            <article class="panel">
                <div class="panel-head"><span class="panel-title"><i class="bi bi-people"></i> Trabalhadores por mês</span></div>
                <div class="panel-body">
                    <div class="chart-box"><canvas id="chartSstTrabalhadores"></canvas></div>
                </div>
            </article>
            <article class="panel">
                <div class="panel-head"><span class="panel-title"><i class="bi bi-bar-chart-line"></i> HHT por mês (horas-homem de exposição)</span></div>
                <div class="panel-body">
                    <div class="chart-box"><canvas id="chartSstHht"></canvas></div>
                </div>
            </article>
            <article class="panel panel-wide">
                <div class="panel-head"><span class="panel-title"><i class="bi bi-graph-up"></i> HHI × treinamentos realizados por mês (horas)</span></div>
                <div class="panel-body">
                    <div class="chart-box"><canvas id="chartSstHhiTreinamentos"></canvas></div>
                </div>
            </article>
        </section>
        <p class="sst-note"><?= $sst_hht_rotulo === 'importado' ? 'HHT importado por mês da aba Estatísticas de Segurança.' : 'Sem importação para o ano atual: HHT estimado por efetivo cadastrado × dias úteis (segunda a sexta, sem descontar feriados) × 7,33 h/dia.' ?> HHI = 2% do HHT; o mês atual considera dados até hoje. Horas de treinamento somam todas as realizações registradas, inclusive fora dos GES obrigatórios.</p>
        <section class="grid">
            <article class="panel">
                <div class="panel-head"><span class="panel-title"><i class="bi bi-bar-chart-line"></i> Treinamentos em
                        todo o histórico</span></div>
                <div class="panel-body">
                    <div class="chart-box"><canvas id="graficoTreinamentos"></canvas></div>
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
                            <th>Funcionários</th>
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
            </div><?php else: ?><div class="empty">Nenhum treinamento obrigatório vencendo nos próximos 30 dias.
            </div><?php endif; ?>
        </section>
        <div class="eyebrow" style="margin:0 0 .8rem;">Módulos de segurança</div>
        <section class="module-grid"><a href="cartao_bloqueio.php" class="module"><i
                    class="bi bi-person-vcard"></i><strong>Cartão de bloqueio</strong><small>Editar, identificar e imprimir o cartão do Funcionário.</small></a><a href="../treinamentos/index.php" class="module"><i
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
    const sstLabels = <?= json_encode(array_map('strtoupper', $sst_nomes_mes), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const sstTrabalhadores = <?= json_encode($sst_trabalhadores_mes) ?>;
    const sstHht = <?= json_encode($sst_hht_mes) ?>;
    const sstHhi = <?= json_encode($sst_hhi_mes) ?>;
    const sstHorasTreinamento = <?= json_encode($sst_horas_treinamento_mes) ?>;
    const sstGridColor = 'rgba(255,255,255,0.05)';
    const sstTickColor = '#8899AA';
    const sstTooltipHoras = context => ` ${Number(context.parsed.y).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} h`;

    new Chart(document.getElementById('chartSstTrabalhadores').getContext('2d'), {
        type: 'bar',
        data: {
            labels: sstLabels,
            datasets: [{
                label: 'Trabalhadores',
                data: sstTrabalhadores,
                backgroundColor: 'rgba(200,169,110,0.25)',
                borderColor: '#C8A96E',
                borderWidth: 2,
                borderRadius: 4,
                borderSkipped: false
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { label: context => ` ${context.parsed.y} trabalhador(es)` } }
            },
            scales: {
                x: { grid: { color: sstGridColor }, ticks: { color: sstTickColor, font: { family: 'Barlow Condensed', size: 12 } } },
                y: { beginAtZero: true, grid: { color: sstGridColor }, ticks: { color: sstTickColor, precision: 0 } }
            }
        }
    });

    new Chart(document.getElementById('chartSstHht').getContext('2d'), {
        type: 'bar',
        data: {
            labels: sstLabels,
            datasets: [{
                label: <?= json_encode('HHT ' . $sst_hht_rotulo, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,
                data: sstHht,
                backgroundColor: 'rgba(200,169,110,0.25)',
                borderColor: '#C8A96E',
                borderWidth: 2,
                borderRadius: 4,
                borderSkipped: false
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { label: sstTooltipHoras } }
            },
            scales: {
                x: { grid: { color: sstGridColor }, ticks: { color: sstTickColor, font: { family: 'Barlow Condensed', size: 12 } } },
                y: { beginAtZero: true, grid: { color: sstGridColor }, ticks: { color: sstTickColor } }
            }
        }
    });

    new Chart(document.getElementById('chartSstHhiTreinamentos').getContext('2d'), {
        type: 'bar',
        data: {
            labels: sstLabels,
            datasets: [
                {
                    type: 'bar',
                    label: 'Treinamentos realizados (H)',
                    data: sstHorasTreinamento,
                    backgroundColor: 'rgba(91,155,213,0.35)',
                    borderColor: '#5B9BD5',
                    borderWidth: 2,
                    borderRadius: 4,
                    borderSkipped: false
                },
                {
                    type: 'line',
                    label: 'HHI (2% do HHT)',
                    data: sstHhi,
                    borderColor: '#00C853',
                    backgroundColor: '#00C853',
                    pointBackgroundColor: '#00C853',
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    tension: 0.35
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: true, labels: { color: '#CDD5E0', font: { family: 'Barlow', size: 11 } } },
                tooltip: { callbacks: { label: sstTooltipHoras } }
            },
            scales: {
                x: { grid: { color: sstGridColor }, ticks: { color: sstTickColor, font: { family: 'Barlow Condensed', size: 12 } } },
                y: { beginAtZero: true, grid: { color: sstGridColor }, ticks: { color: sstTickColor } }
            }
        }
    });
    </script>
</body>

</html>