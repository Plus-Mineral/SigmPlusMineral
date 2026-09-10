<?php
/**
 * SIGM PLUS — Relatório SSMA Detalhado
 * Saúde, Segurança e Meio Ambiente
 * Versão 1.0
 */
require_once(__DIR__ . '/../auth.php');
checkPageAccess(array_unique(array_merge($acesso_gerencial, $acesso_seguranca, $acesso_treinamentos)));
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../cfg/logic.php');

// ── Período ──────────────────────────────────────────────────
$f            = resolverFiltroPeriodo();
$data_inicio  = $f['ini'];
$data_fim     = $f['fim'];
$periodo_dias = $f['periodo'];

// ── GES Filter ──────────────────────────────────────────────
$ges_id = isset($_GET['ges_id']) ? (int)$_GET['ges_id'] : 0;

$grupos_ges = [];
$res_grupos = $conn->query("SELECT id, nome, ges_numero FROM setores_grupos WHERE ativo = 1 ORDER BY ges_numero ASC");
if ($res_grupos) {
    $grupos_ges = $res_grupos->fetch_all(MYSQLI_ASSOC);
}

// ── Helpers ──────────────────────────────────────────────────
$filtro_vis = function_exists('sqlFiltroVisibilidade') ? sqlFiltroVisibilidade('u') : '';
$filtro_ges = $ges_id > 0
    ? " AND EXISTS (SELECT 1 FROM colaborador_grupo cg_f INNER JOIN setores_grupos sg_f ON sg_f.id = cg_f.grupo_id WHERE cg_f.colaborador_id = u.id AND sg_f.id = $ges_id)"
    : '';
$esc_ini = $conn->real_escape_string($data_inicio);
$esc_fim = $conn->real_escape_string($data_fim);

$fmt_n  = fn($v, $dec=1) => number_format((float)$v, $dec, ',', '.');
$fmt_r  = fn($v)         => 'R$ '.number_format((float)$v, 0, ',', '.');

$filtro_periodo_val = isset($_GET['periodo']) ? (int)$_GET['periodo'] : 0;
$turno_selecionado = ($f['turno'] ?? 'TODOS') === 'TODOS' ? '' : $f['turno'];

// Query string para preservar filtro entre páginas
$qs_filtro = http_build_query(array_filter([
    'periodo'  => $_GET['periodo'] ?? null,
    'turno'    => $_GET['turno'] ?? null,
    'data_ini' => $_GET['data_ini'] ?? null,
    'data_fim' => $_GET['data_fim'] ?? null,
    'ges_id'   => $ges_id > 0 ? $ges_id : null,
]));

$label_periodo = match(true) {
    $periodo_dias <= 7  => 'Últimos 7 dias',
    $periodo_dias <= 15 => 'Últimos 15 dias',
    $periodo_dias <= 31 => 'Este mês',
    default             => "Último trimestre",
};

// ══════════════════════════════════════════════════════════════
// CONSULTAS SSMA
// ══════════════════════════════════════════════════════════════

// ── 1. Efetivo Ativo ─────────────────────────────────────────
$sql_efetivo = "SELECT COUNT(*) FROM usuarios u WHERE u.status_conta = 'Ativo' $filtro_vis $filtro_ges";
$efetivo_ativo = (int)($conn->query($sql_efetivo)->fetch_row()[0] ?? 0);

// ── 2. HHT & HHI — Indicadores de Segurança NBR 14280 ──────
$horas_jornada = 7.33; // Jornada média diária (horas)
$hht = $efetivo_ativo * $periodo_dias * $horas_jornada;
$hhi = 0; // Horas-Homem de Incapacidade (sem tabela de acidentes, default 0)

// Acidentes no período (placeholder — sem tabela específica)
$total_acidentes = 0;
$dias_perdidos = 0;

// Taxa de Frequência = (Acidentes × 10^6) / HHT
$taxa_frequencia = $hht > 0 ? round(($total_acidentes * 1000000) / $hht, 2) : 0;

// Taxa de Gravidade = (Dias Perdidos × 10^6) / HHT
$taxa_gravidade = $hht > 0 ? round(($dias_perdidos * 1000000) / $hht, 2) : 0;

// Dias sem acidentes (simplificado: período inteiro se zero acidentes)
$dias_sem_acidente = $total_acidentes === 0 ? $periodo_dias : 0;

// ── 3. Treinamentos Realizados no Período ────────────────────
$sql_tr_r = "SELECT COUNT(*) FROM seguranca_treinamentos t
             INNER JOIN usuarios u ON u.matricula = t.matricula
             WHERE t.tipo_registro = 'R'
               AND u.status_conta = 'Ativo' $filtro_vis $filtro_ges
               AND t.data_treinamento BETWEEN '$esc_ini' AND '$esc_fim'";
$total_tr_realizados = (int)($conn->query($sql_tr_r)->fetch_row()[0] ?? 0);

// ── 4. Treinamentos Planejados no Período ────────────────────
$sql_tr_p = "SELECT COUNT(*) FROM seguranca_treinamentos t
             INNER JOIN usuarios u ON u.matricula = t.matricula
             WHERE t.tipo_registro = 'P'
               AND u.status_conta = 'Ativo' $filtro_vis $filtro_ges
               AND t.data_treinamento BETWEEN '$esc_ini' AND '$esc_fim'
               AND EXISTS (
                   SELECT 1 FROM seguranca_treinamentos r
                   WHERE r.tipo_registro = 'R' AND r.matricula = t.matricula
                     AND r.catalogo_id = t.catalogo_id
                     AND DATE_SUB(r.data_vencimento, INTERVAL 7 DAY) = t.data_treinamento
               )";
$total_tr_planejados = (int)($conn->query($sql_tr_p)->fetch_row()[0] ?? 0);

$total_programado = $total_tr_realizados + $total_tr_planejados;
$pct_conformidade = $total_programado > 0
    ? round(($total_tr_realizados / $total_programado) * 100)
    : 0;

// ── 5. Horas de SSO (Segurança e Saúde Ocupacional) ─────────
$sql_horas = "SELECT COALESCE(SUM(
    CASE
        WHEN t.carga_horaria LIKE '%:%' THEN TIME_TO_SEC(t.carga_horaria)
        WHEN t.carga_horaria REGEXP '^[0-9]+$' THEN CAST(t.carga_horaria AS UNSIGNED) * 3600
        ELSE 0
    END
), 0) FROM seguranca_treinamentos t
INNER JOIN usuarios u ON u.matricula = t.matricula
WHERE t.tipo_registro = 'R' AND u.status_conta = 'Ativo' $filtro_vis $filtro_ges
  AND t.data_treinamento BETWEEN '$esc_ini' AND '$esc_fim'";
$total_horas_seg = (int)($conn->query($sql_horas)->fetch_row()[0] ?? 0);
$total_horas_formatado = floor($total_horas_seg / 3600);

// ── 6. Treinamentos Vencidos (tipo R, última realização) ─────
$sql_vencidos = "SELECT COUNT(DISTINCT CONCAT(t.matricula, '-', COALESCE(t.catalogo_id, t.nome_treinamento)))
    FROM seguranca_treinamentos t
    INNER JOIN usuarios u ON u.matricula = t.matricula
    WHERE u.status_conta = 'Ativo' $filtro_vis $filtro_ges
      AND t.tipo_registro = 'R'
      AND t.data_vencimento IS NOT NULL
      AND t.data_vencimento < CURDATE()
      AND t.id = (
          SELECT r2.id FROM seguranca_treinamentos r2
          WHERE r2.matricula = t.matricula
            AND (
                (t.catalogo_id > 0 AND r2.catalogo_id = t.catalogo_id)
                OR ((t.catalogo_id IS NULL OR t.catalogo_id = 0) AND r2.nome_treinamento = t.nome_treinamento)
            )
            AND r2.tipo_registro = 'R'
          ORDER BY r2.data_treinamento DESC, r2.id DESC
          LIMIT 1
      )";
$total_vencidos = (int)($conn->query($sql_vencidos)->fetch_row()[0] ?? 0);

// ── 7. Treinamentos Vencendo em 30 dias (alertas) ────────────
$sql_alertas = "SELECT u.matricula, u.nome_completo, u.setor,
                       t.nome_treinamento, t.data_vencimento,
                       DATEDIFF(t.data_vencimento, CURDATE()) as dias_restantes
                FROM seguranca_treinamentos t
                INNER JOIN usuarios u ON u.matricula = t.matricula
                WHERE u.status_conta = 'Ativo' $filtro_vis $filtro_ges
                  AND t.tipo_registro = 'R'
                  AND t.data_vencimento BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                  AND t.id = (
                      SELECT r2.id FROM seguranca_treinamentos r2
                      WHERE r2.matricula = t.matricula
                        AND (
                            (t.catalogo_id > 0 AND r2.catalogo_id = t.catalogo_id)
                            OR ((t.catalogo_id IS NULL OR t.catalogo_id = 0) AND r2.nome_treinamento = t.nome_treinamento)
                        )
                        AND r2.tipo_registro = 'R'
                      ORDER BY r2.data_treinamento DESC, r2.id DESC
                      LIMIT 1
                  )
                ORDER BY t.data_vencimento ASC
                LIMIT 20";
$stmt_al = $conn->prepare($sql_alertas);
$stmt_al->execute();
$alertas = $stmt_al->get_result()->fetch_all(MYSQLI_ASSOC);
$total_vencendo = count($alertas);

// ── 8. Entregas de EPIs no Período ───────────────────────────
$sql_epis = "SELECT p.nome AS epi_nome,
                     COUNT(*) AS qtd_entregas,
                     SUM(m.quantidade) AS qtd_total
              FROM almoxarifado_movimentacao m
              JOIN almoxarifado_produtos p ON m.produto_id = p.id
              JOIN usuarios u
                ON u.matricula COLLATE utf8mb4_unicode_ci
                 = m.usuario_matricula COLLATE utf8mb4_unicode_ci
              WHERE m.tipo = 'Saida'
                AND p.local_setor = 'Segurança do Trabalho'
                AND u.status_conta = 'Ativo' $filtro_vis
                AND DATE(m.data_movimento) BETWEEN '$esc_ini' AND '$esc_fim'
              GROUP BY p.id, p.nome
              ORDER BY qtd_entregas DESC
              LIMIT 15";
$res_epis = $conn->query($sql_epis);
$epis_entregues = $res_epis ? $res_epis->fetch_all(MYSQLI_ASSOC) : [];

$total_entregas_epi = 0;
foreach ($epis_entregues as $e) {
    $total_entregas_epi += (int)$e['qtd_entregas'];
}

// ── 9. Distribuição GES ──────────────────────────────────────
$sql_ges_dist = "SELECT sg.id, sg.ges_numero, sg.nome,
    COUNT(DISTINCT u.id) AS total_colab,
    (SELECT COUNT(*) FROM seguranca_treinamentos t2
     INNER JOIN usuarios u2 ON u2.matricula = t2.matricula
     INNER JOIN colaborador_grupo cg2 ON cg2.colaborador_id = u2.id AND cg2.grupo_id = sg.id
     WHERE t2.tipo_registro = 'R' AND u2.status_conta = 'Ativo'
       AND t2.data_treinamento BETWEEN '$esc_ini' AND '$esc_fim') AS tr_realizados
FROM setores_grupos sg
LEFT JOIN colaborador_grupo cg ON cg.grupo_id = sg.id
LEFT JOIN usuarios u ON u.id = cg.colaborador_id AND u.status_conta = 'Ativo'
WHERE sg.ativo = 1
GROUP BY sg.id, sg.ges_numero, sg.nome
ORDER BY sg.ges_numero ASC";
$res_ges_dist = $conn->query($sql_ges_dist);
$ges_distribuicao = $res_ges_dist ? $res_ges_dist->fetch_all(MYSQLI_ASSOC) : [];

// ── 10. Gráfico Treinamentos por Mês (últimos 12 meses) ─────
$sql_graf = "SELECT DATE_FORMAT(t.data_treinamento, '%Y-%m') as mes,
                    SUM(t.tipo_registro = 'R') AS realizados,
                    SUM(t.tipo_registro = 'P') AS planejados
             FROM seguranca_treinamentos t
             INNER JOIN usuarios u ON u.matricula = t.matricula
             WHERE u.status_conta = 'Ativo' $filtro_vis $filtro_ges
               AND t.data_treinamento >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
             GROUP BY mes ORDER BY mes ASC";
$res_graf = $conn->query($sql_graf);
$graf_labels = [];
$graf_realizados = [];
$graf_planejados = [];
if ($res_graf) {
    while ($r = $res_graf->fetch_assoc()) {
        $graf_labels[]     = date('M/y', strtotime($r['mes'] . '-01'));
        $graf_realizados[] = (int)$r['realizados'];
        $graf_planejados[] = (int)$r['planejados'];
    }
}

// Total catálogo
$total_catalogo = (int)($conn->query("SELECT COUNT(*) FROM matriz_treinamentos_catalogo WHERE ativo = 1")->fetch_row()[0] ?? 0);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SIGM PLUS | SSMA Detalhado</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
    /* ══════════════════════════════════════════════════════
       PLUS MINERAL — SSMA DESIGN SYSTEM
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

    .stat-card {
        background: var(--slate);
        border: 1px solid var(--line);
        border-radius: 5px;
        padding: 1.25rem;
        text-align: center;
        position: relative;
        overflow: hidden;
    }
    .stat-card.accent-success { border-top: 2px solid var(--success); }
    .stat-card.accent-danger  { border-top: 2px solid var(--danger); }
    .stat-card.accent-warn    { border-top: 2px solid var(--warn); }
    .stat-card.accent-info    { border-top: 2px solid var(--info); }
    .stat-card.accent-ore     { border-top: 2px solid var(--ore); }

    .stat-icon {
        font-size: 1.5rem;
        opacity: .15;
        position: absolute;
        top: .75rem; right: .75rem;
    }

    .chart-wrap { position: relative; }
    .chart-wrap canvas { display: block; }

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
        .card, .stat-card { border: 1px solid #ddd !important; background: white !important; }
    }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<div class="topbar">
    <a href="../dashboard.php" class="logo">
    SIGM <em>PLUS</em>
</a>
    <div class="nav-links">
        <a href="relatorio_executivo.php<?= $qs_filtro ? '?'.$qs_filtro : '' ?>"><i class="bi bi-speedometer2"></i> Performance</a>
        <a href="relatorio_ssma_apresentacao.php<?= $qs_filtro ? '?'.$qs_filtro : '' ?>"><i class="bi bi-file-earmark-bar-graph"></i> Apresentação SSMA</a>
        <a href="#" class="active"><i class="bi bi-shield-check"></i> SSMA Detalhado</a>
    </div>
    <div class="period-tag">
        <i class="bi bi-calendar3"></i>
        <?= date('d/m/Y', strtotime($data_inicio)) ?> → <?= date('d/m/Y', strtotime($data_fim)) ?>
        <?php if ($ges_id > 0): ?>
        &nbsp;·&nbsp; GES <?= $ges_id ?>
        <?php endif; ?>
    </div>
    <button onclick="window.print()" class="btn-ore ghost no-print" style="margin-left:auto;">
        <i class="bi bi-printer"></i> PDF
    </button>
</div>

<div class="main">

    <!-- FILTER BAR -->
    <div class="filter-bar no-print">
        <form style="display:flex;flex-wrap:wrap;gap:.75rem;align-items:flex-end;" method="GET">
            <div style="flex:1;min-width:140px;">
                <label class="form-label">Período</label>
                <select name="periodo" class="form-select">
                    <?php
                    $opcoes = [7=>'Últimos 7 Dias',15=>'Últimos 15 Dias',30=>'Este Mês',90=>'Último Trimestre'];
                    foreach($opcoes as $v=>$l) {
                        $sel = $filtro_periodo_val == $v ? 'selected' : '';
                        echo "<option value='$v' $sel>$l</option>";
                    }
                    ?>
                </select>
            </div>
            <div style="flex:1;min-width:140px;">
                <label class="form-label">Grupo (GES)</label>
                <select name="ges_id" class="form-select">
                    <option value="">Todos os Grupos</option>
                    <?php foreach ($grupos_ges as $g): ?>
                    <option value="<?= $g['id'] ?>" <?= $ges_id == $g['id'] ? 'selected' : '' ?>>
                        GES <?= (int)$g['ges_numero'] ?> — <?= htmlspecialchars($g['nome']) ?>
                    </option>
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

    <!-- ═══════════════════════════════════════════════════════
         INDICADORES DE SEGURANÇA
    ═══════════════════════════════════════════════════════ -->
    <div class="section-label"><i class="bi bi-shield-check"></i> Indicadores de Segurança — NBR 14280</div>

    <div class="kpi-row mb-3">
        <div class="kpi-cell">
            <div class="kpi-label">Efetivo Ativo</div>
            <div class="kpi-value ore"><?= $efetivo_ativo ?></div>
            <div class="kpi-sub">Colaboradores</div>
        </div>
        <div class="kpi-cell">
            <div class="kpi-label">HHT</div>
            <div class="kpi-value info"><?= $fmt_n($hht, 0) ?></div>
            <div class="kpi-sub">Horas-Homem Trabalhadas</div>
        </div>
        <div class="kpi-cell">
            <div class="kpi-label">HHI</div>
            <div class="kpi-value <?= $hhi > 0 ? 'danger' : 'success' ?>"><?= $fmt_n($hhi, 0) ?></div>
            <div class="kpi-sub">Horas-Homem Incapacidade</div>
        </div>
        <div class="kpi-cell">
            <div class="kpi-label">Taxa Frequência (TF)</div>
            <div class="kpi-value <?= $taxa_frequencia > 0 ? 'danger' : 'success' ?>"><?= $fmt_n($taxa_frequencia, 2) ?></div>
            <div class="kpi-sub">Acid. × 10⁶ / HHT</div>
        </div>
        <div class="kpi-cell">
            <div class="kpi-label">Taxa Gravidade (TG)</div>
            <div class="kpi-value <?= $taxa_gravidade > 0 ? 'danger' : 'success' ?>"><?= $fmt_n($taxa_gravidade, 2) ?></div>
            <div class="kpi-sub">Dias Perd. × 10⁶ / HHT</div>
        </div>
        <div class="kpi-cell">
            <div class="kpi-label">Dias sem Acidente</div>
            <div class="kpi-value success"><?= $dias_sem_acidente ?></div>
            <div class="kpi-sub">Meta: Zero Acidentes</div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════════
         TREINAMENTOS & SSO
    ═══════════════════════════════════════════════════════ -->
    <div class="section-label"><i class="bi bi-mortarboard"></i> Treinamentos & Horas SSO</div>

    <div class="kpi-row mb-3">
        <div class="kpi-cell">
            <div class="kpi-label">Catálogo</div>
            <div class="kpi-value"><?= $total_catalogo ?></div>
            <div class="kpi-sub">Treinamentos cadastrados</div>
        </div>
        <div class="kpi-cell">
            <div class="kpi-label">Realizados</div>
            <div class="kpi-value success"><?= $total_tr_realizados ?></div>
            <div class="kpi-sub">No período</div>
        </div>
        <div class="kpi-cell">
            <div class="kpi-label">Planejados</div>
            <div class="kpi-value info"><?= $total_tr_planejados ?></div>
            <div class="kpi-sub">Previstos com reciclagem</div>
        </div>
        <div class="kpi-cell">
            <div class="kpi-label">Conformidade</div>
            <div class="kpi-value <?= $pct_conformidade >= 80 ? 'success' : ($pct_conformidade >= 60 ? 'warn' : 'danger') ?>">
                <?= $pct_conformidade ?>%
            </div>
            <div class="kpi-sub">Realizados / Programados</div>
        </div>
        <div class="kpi-cell">
            <div class="kpi-label">Horas SSO</div>
            <div class="kpi-value ore"><?= $total_horas_formatado ?>h</div>
            <div class="kpi-sub">Carga horária acumulada</div>
        </div>
        <div class="kpi-cell">
            <div class="kpi-label">Vencidos</div>
            <div class="kpi-value danger"><?= $total_vencidos ?></div>
            <div class="kpi-sub">Treinamentos expirados</div>
        </div>
    </div>

    <!-- GRÁFICO + TABELA GES -->
    <div class="grid-2 mb-3">
        <!-- Gráfico Realizados × Planejados -->
        <div class="card">
            <div class="card-body">
                <div class="kpi-label" style="margin-bottom:.75rem;">
                    <i class="bi bi-graph-up" style="color:var(--ore);"></i>
                    Treinamentos por Mês — Realizados × Planejados
                </div>
                <div class="chart-wrap" style="height:240px;">
                    <canvas id="chartTreinamentos"></canvas>
                </div>
            </div>
        </div>

        <!-- Distribuição GES -->
        <div class="card">
            <div class="card-body">
                <div class="kpi-label" style="margin-bottom:.75rem;">
                    <i class="bi bi-people" style="color:var(--ore);"></i>
                    Cobertura por Grupo Homogêneo (GES)
                </div>
                <?php if (empty($ges_distribuicao)): ?>
                <div style="text-align:center;padding:2rem;color:var(--mist);">
                    <i class="bi bi-inbox" style="font-size:2rem;display:block;margin-bottom:.5rem;opacity:.3;"></i>
                    Nenhum grupo GES cadastrado.
                </div>
                <?php else: ?>
                <div style="overflow-x:auto;">
                    <table class="ore-table">
                        <thead>
                            <tr>
                                <th>GES</th>
                                <th>Grupo</th>
                                <th>Colaboradores</th>
                                <th>Trein. Realizados</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($ges_distribuicao as $g): ?>
                            <tr>
                                <td><span class="pill pill-ok"><?= (int)$g['ges_numero'] ?></span></td>
                                <td><?= htmlspecialchars($g['nome']) ?></td>
                                <td class="num"><?= (int)$g['total_colab'] ?></td>
                                <td class="num" style="color:var(--success);font-weight:700;"><?= (int)$g['tr_realizados'] ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════════════════════
         ALERTAS DE VENCIMENTO
    ═══════════════════════════════════════════════════════ -->
    <div class="section-label"><i class="bi bi-exclamation-triangle"></i> Alertas de Vencimento — Próximos 30 Dias</div>

    <div class="card mb-3">
        <?php if (empty($alertas)): ?>
        <div style="text-align:center;padding:2.5rem;color:var(--mist);">
            <i class="bi bi-check-circle" style="font-size:2rem;display:block;margin-bottom:.5rem;color:var(--success);opacity:.5;"></i>
            Nenhum treinamento vencendo nos próximos 30 dias.
        </div>
        <?php else: ?>
        <div style="overflow-x:auto;">
            <table class="ore-table">
                <thead>
                    <tr>
                        <th>Matrícula</th>
                        <th>Colaborador</th>
                        <th>Setor</th>
                        <th>Treinamento</th>
                        <th>Vencimento</th>
                        <th>Dias Restantes</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($alertas as $a):
                        $dias = (int)$a['dias_restantes'];
                        $status_cls = $dias <= 7 ? 'pill-bad' : ($dias <= 15 ? 'pill-warn' : 'pill-ok');
                        $status_txt = $dias <= 7 ? 'Crítico' : ($dias <= 15 ? 'Atenção' : 'Normal');
                    ?>
                    <tr>
                        <td style="font-weight:600;color:var(--ore);"><?= htmlspecialchars($a['matricula']) ?></td>
                        <td><?= htmlspecialchars($a['nome_completo']) ?></td>
                        <td style="color:var(--mist);font-size:.75rem;"><?= htmlspecialchars($a['setor'] ?? '—') ?></td>
                        <td><?= htmlspecialchars($a['nome_treinamento']) ?></td>
                        <td style="font-weight:600;"><?= date('d/m/Y', strtotime($a['data_vencimento'])) ?></td>
                        <td class="num" style="color:<?= $dias <= 7 ? 'var(--danger)' : ($dias <= 15 ? 'var(--warn)' : 'var(--success)') ?>;font-weight:700;">
                            <?= $dias ?>d
                        </td>
                        <td><span class="pill <?= $status_cls ?>"><?= $status_txt ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <!-- ═══════════════════════════════════════════════════════
         ENTREGAS DE EPIs
    ═══════════════════════════════════════════════════════ -->
    <div class="section-label"><i class="bi bi-shield-plus"></i> Fornecimento de EPIs — Período</div>

    <div class="grid-2 mb-3">
        <!-- Resumo -->
        <div class="kpi-row" style="margin-bottom:0;">
            <div class="kpi-cell">
                <div class="kpi-label">Total Entregas</div>
                <div class="kpi-value ore"><?= $total_entregas_epi ?></div>
                <div class="kpi-sub">Movimentações de saída</div>
            </div>
            <div class="kpi-cell">
                <div class="kpi-label">Tipos de EPI</div>
                <div class="kpi-value info"><?= count($epis_entregues) ?></div>
                <div class="kpi-sub">Produtos distintos</div>
            </div>
        </div>

        <!-- Tabela EPIs -->
        <div class="card">
            <?php if (empty($epis_entregues)): ?>
            <div style="text-align:center;padding:2.5rem;color:var(--mist);">
                <i class="bi bi-inbox" style="font-size:2rem;display:block;margin-bottom:.5rem;opacity:.3;"></i>
                Nenhuma entrega de EPI no período.
            </div>
            <?php else: ?>
            <div style="overflow-x:auto;">
                <table class="ore-table">
                    <thead>
                        <tr>
                            <th>EPI</th>
                            <th>Entregas</th>
                            <th>Qtd. Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($epis_entregues as $e): ?>
                        <tr>
                            <td><?= htmlspecialchars($e['epi_nome']) ?></td>
                            <td class="num" style="color:var(--ore);font-weight:700;"><?= (int)$e['qtd_entregas'] ?></td>
                            <td class="num"><?= (int)$e['qtd_total'] ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

</div>

<script>
/* ══════════════════════════════════════════════════════
   CHART.JS — Treinamentos por Mês
══════════════════════════════════════════════════════ */
Chart.defaults.font.family = "'Barlow', system-ui";
Chart.defaults.color        = '#8899AA';

const grafLabels     = <?= json_encode($graf_labels) ?>;
const grafRealizados = <?= json_encode($graf_realizados) ?>;
const grafPlanejados = <?= json_encode($graf_planejados) ?>;

const gridColor = 'rgba(200,169,110,0.07)';

if (grafLabels.length > 0) {
    new Chart(document.getElementById('chartTreinamentos'), {
        type: 'bar',
        data: {
            labels: grafLabels,
            datasets: [
                {
                    label: 'Realizados',
                    data: grafRealizados,
                    backgroundColor: 'rgba(76,175,80,0.75)',
                    borderRadius: 4
                },
                {
                    label: 'Planejados',
                    data: grafPlanejados,
                    backgroundColor: 'rgba(91,155,213,0.55)',
                    borderRadius: 4
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: { usePointStyle: true, font: { size: 10 }, color: '#8899AA', padding: 8 }
                }
            },
            scales: {
                x: { grid: { display: false }, ticks: { color: '#8899AA', font: { size: 10 } }, border: { display: false } },
                y: { grid: { color: gridColor }, ticks: { color: '#8899AA', font: { size: 10 } }, border: { display: false }, beginAtZero: true }
            }
        }
    });
}
</script>
</body>
</html>
