<?php
/**
 * SIGM PLUS — Apresentação Executiva SSMA
 * Saúde, Segurança e Meio Ambiente
 * Formato: Slide deck fullscreen navegável (teclado + clique)
 * Gerador nativo de PowerPoint (.pptx) via PptxGenJS
 */
require_once('../auth.php');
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
// CONSULTAS SSMA (mesmas do relatório detalhado)
// ══════════════════════════════════════════════════════════════

// ── 1. Efetivo Ativo ─────────────────────────────────────────
$sql_efetivo = "SELECT COUNT(*) FROM usuarios u WHERE u.status_conta = 'Ativo' $filtro_vis $filtro_ges";
$efetivo_ativo = (int)($conn->query($sql_efetivo)->fetch_row()[0] ?? 0);

// ── 2. HHT & HHI — Indicadores de Segurança NBR 14280 ──────
$horas_jornada = 7.33;
$hht = $efetivo_ativo * $periodo_dias * $horas_jornada;
$hhi = 0;

$total_acidentes = 0;
$dias_perdidos = 0;

$taxa_frequencia = $hht > 0 ? round(($total_acidentes * 1000000) / $hht, 2) : 0;
$taxa_gravidade = $hht > 0 ? round(($dias_perdidos * 1000000) / $hht, 2) : 0;
$dias_sem_acidente = $total_acidentes === 0 ? $periodo_dias : 0;

// ── 3. Treinamentos Realizados ───────────────────────────────
$sql_tr_r = "SELECT COUNT(*) FROM seguranca_treinamentos t
             INNER JOIN usuarios u ON u.matricula = t.matricula
             WHERE t.tipo_registro = 'R'
               AND u.status_conta = 'Ativo' $filtro_vis $filtro_ges
               AND t.data_treinamento BETWEEN '$esc_ini' AND '$esc_fim'";
$total_tr_realizados = (int)($conn->query($sql_tr_r)->fetch_row()[0] ?? 0);

// ── 4. Treinamentos Planejados ───────────────────────────────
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

// ── 5. Horas de SSO ─────────────────────────────────────────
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

// ── 6. Treinamentos Vencidos ─────────────────────────────────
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

// ── 7. Alertas de Vencimento (30 dias) ───────────────────────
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
                LIMIT 15";
$stmt_al = $conn->prepare($sql_alertas);
$stmt_al->execute();
$alertas = $stmt_al->get_result()->fetch_all(MYSQLI_ASSOC);
$total_vencendo = count($alertas);

// ── 8. Entregas de EPIs ──────────────────────────────────────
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
              LIMIT 10";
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

// ── 10. Gráfico Treinamentos por Mês (12 meses) ─────────────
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

$total_catalogo = (int)($conn->query("SELECT COUNT(*) FROM matriz_treinamentos_catalogo WHERE ativo = 1")->fetch_row()[0] ?? 0);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SIGM PLUS | Apresentação SSMA</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://fonts.googleapis.com/css2?family=Barlow:ital,wght@0,300;0,400;0,500;0,600;1,300&family=Barlow+Condensed:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/gh/gitbrent/PptxGenJS@3.12.0/dist/pptxgen.bundle.js"></script>

    <style>
    /* ══════════════════════════════════════════════════════
       PLUS MINERAL — SSMA PRESENTATION DESIGN SYSTEM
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

    body::before {
        content: '';
        position: fixed; inset: 0;
        background-image:
            repeating-linear-gradient(0deg, transparent, transparent 59px, rgba(255,255,255,0.012) 59px, rgba(255,255,255,0.012) 60px),
            repeating-linear-gradient(90deg, transparent, transparent 59px, rgba(255,255,255,0.012) 59px, rgba(255,255,255,0.012) 60px);
        pointer-events: none; z-index: 0;
    }

    /* ── PRESENTATION SHELL ── */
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
    .topbar-btn.pptx { background: #B85C38; color: white; border-color: #B85C38; }
    .topbar-btn.pptx:hover { background: #9A4B2E; }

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
    .grid-6   { display: grid; grid-template-columns: repeat(6,1fr); gap: 1rem; }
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
        letter-spacing: 0.02em; max-width: 560px; line-height: 1.5;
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
        <a href="relatorio_ssma.php<?= $qs_filtro ? '?'.$qs_filtro : '' ?>" class="topbar-btn" style="margin-left: 10px; border: none;">
            <i class="bi bi-arrow-left-short" style="font-size: 1.2rem;"></i> Sair
        </a>
        <div class="divider"></div>
        <div class="period-tag">
            <i class="bi bi-shield-check" style="margin-right:4px;"></i>
            SSMA &nbsp;·&nbsp;
            <?= htmlspecialchars($label_periodo) ?> &nbsp;·&nbsp;
            <?= date('d/m/Y', strtotime($data_inicio)) ?> → <?= date('d/m/Y', strtotime($data_fim)) ?>
            <?php if ($ges_id > 0): ?> &nbsp;·&nbsp; GES <?= $ges_id ?><?php endif; ?>
        </div>
        <div class="pres-filtro" style="display:flex;gap:3px;margin-left:.75rem;align-items:center;">
            <?php foreach([7=>'7d',15=>'15d',30=>'30d',90=>'90d'] as $d=>$l):
                $active = $periodo_dias == $d;
                $url = '?' . http_build_query(array_filter(array_merge($_GET, ['periodo'=>$d])));
            ?>
            <a href="<?= $url ?>" class="topbar-btn" style="padding:3px 8px;font-size:.65rem;<?= $active ? 'background:var(--ore);color:var(--ink);border-color:var(--ore);' : '' ?>"><?= $l ?></a>
            <?php endforeach; ?>
        </div>
        <div class="spacer"></div>
        <div class="slide-counter">Slide <span id="counterCurrent">1</span> / <span id="counterTotal">—</span></div>
        <div class="divider"></div>
        <button onclick="gerarPPTX()" class="topbar-btn pptx">
            <i class="bi bi-file-earmark-ppt"></i> Baixar PPTX
        </button>
        <a href="relatorio_ssma.php<?= $qs_filtro ? '?'.$qs_filtro : '' ?>" class="topbar-btn">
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

        <!-- ════ SLIDE 0 — CAPA ════ -->
        <div class="slide active" data-slide="0">
            <div class="cover-bg"></div>
            <div class="cover-content">
                <div class="cover-eyebrow">Plus Mineral · SIGM PLUS v3.2</div>
                <div class="cover-title">
                    Relatório de<br>
                    <em>SSMA</em><br>
                    Executivo
                </div>
                <div class="cover-subtitle">
                    Saúde, Segurança e Meio Ambiente — Indicadores de segurança do trabalho,
                    gestão de treinamentos SSO, grupos de exposição e controle de EPIs.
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
                        <div class="label">Efetivo Monitorado</div>
                        <div class="val"><?= $efetivo_ativo ?> colaboradores</div>
                    </div>
                    <?php if ($ges_id > 0): ?>
                    <div class="cover-meta-item">
                        <div class="label">Filtro GES</div>
                        <div class="val">GES <?= $ges_id ?></div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ════ SLIDE 1 — INDICADORES DE SEGURANÇA ════ -->
        <div class="slide" data-slide="1">
            <div class="slide-header">
                <div>
                    <div class="slide-eyebrow">01 · Segurança do Trabalho</div>
                    <div class="slide-title">Indicadores de Segurança — NBR 14280</div>
                    <div class="slide-subtitle">HHT · HHI · Taxa de Frequência · Taxa de Gravidade · Dias sem Acidente</div>
                </div>
                <span class="slide-tag">Meta: Zero Acidentes</span>
            </div>
            <div class="slide-body">
                <div class="ind-strip">
                    <div class="ind-col">
                        <div class="card-label">Efetivo Ativo</div>
                        <div class="kpi-xl" style="color:var(--ore);"><?= $efetivo_ativo ?></div>
                        <div class="kpi-sub">Colaboradores monitorados</div>
                    </div>
                    <div class="ind-col">
                        <div class="card-label">HHT</div>
                        <div class="kpi-xl" style="color:var(--info);"><?= $fmt_n($hht, 0) ?></div>
                        <div class="kpi-sub">Horas-Homem Trabalhadas</div>
                    </div>
                    <div class="ind-col">
                        <div class="card-label">HHI</div>
                        <div class="kpi-xl" style="color:<?= $hhi > 0 ? 'var(--danger)' : 'var(--success)' ?>;"><?= $fmt_n($hhi, 0) ?></div>
                        <div class="kpi-sub">Horas-Homem Incapacidade</div>
                    </div>
                </div>

                <div class="grid-3">
                    <div class="card <?= $taxa_frequencia > 0 ? 'accent-danger' : 'accent-success' ?>" style="text-align:center;padding:1.5rem;">
                        <div class="card-label">Taxa de Frequência (TF)</div>
                        <div class="kpi-xl" style="color:<?= $taxa_frequencia > 0 ? 'var(--danger)' : 'var(--success)' ?>;margin:8px 0;">
                            <?= $fmt_n($taxa_frequencia, 2) ?>
                        </div>
                        <div class="kpi-sub">Acidentes × 10⁶ / HHT</div>
                        <div class="pbar"><div class="pbar-fill <?= $taxa_frequencia > 0 ? 'fill-danger' : 'fill-success' ?>" style="width:<?= min(100, $taxa_frequencia) ?>%;"></div></div>
                    </div>
                    <div class="card <?= $taxa_gravidade > 0 ? 'accent-danger' : 'accent-success' ?>" style="text-align:center;padding:1.5rem;">
                        <div class="card-label">Taxa de Gravidade (TG)</div>
                        <div class="kpi-xl" style="color:<?= $taxa_gravidade > 0 ? 'var(--danger)' : 'var(--success)' ?>;margin:8px 0;">
                            <?= $fmt_n($taxa_gravidade, 2) ?>
                        </div>
                        <div class="kpi-sub">Dias Perdidos × 10⁶ / HHT</div>
                        <div class="pbar"><div class="pbar-fill <?= $taxa_gravidade > 0 ? 'fill-danger' : 'fill-success' ?>" style="width:<?= min(100, $taxa_gravidade) ?>%;"></div></div>
                    </div>
                    <div class="card accent-success" style="text-align:center;padding:1.5rem;">
                        <div class="card-label">Dias sem Acidente</div>
                        <div class="kpi-xl" style="color:var(--success);margin:8px 0;"><?= $dias_sem_acidente ?></div>
                        <div class="kpi-sub">Meta: Zero Acidentes com Afastamento</div>
                        <div class="pbar"><div class="pbar-fill fill-success" style="width:100%;"></div></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ════ SLIDE 2 — TREINAMENTOS & SSO ════ -->
        <div class="slide" data-slide="2">
            <div class="slide-header">
                <div>
                    <div class="slide-eyebrow">02 · Capacitação SSO</div>
                    <div class="slide-title">Treinamentos & Horas de Capacitação</div>
                    <div class="slide-subtitle">Realizados · Planejados · Conformidade · Carga Horária Acumulada</div>
                </div>
                <span class="slide-tag"><?= $total_catalogo ?> no Catálogo</span>
            </div>
            <div class="slide-body">
                <div class="grid-4">
                    <div class="card accent-success" style="text-align:center;padding:1.25rem;">
                        <div class="card-label">Realizados</div>
                        <div class="kpi-xl" style="color:var(--success);"><?= $total_tr_realizados ?></div>
                        <div class="kpi-sub">No período</div>
                    </div>
                    <div class="card accent-info" style="text-align:center;padding:1.25rem;">
                        <div class="card-label">Planejados</div>
                        <div class="kpi-xl" style="color:var(--info);"><?= $total_tr_planejados ?></div>
                        <div class="kpi-sub">Previstos c/ reciclagem</div>
                    </div>
                    <div class="card <?= $pct_conformidade >= 80 ? 'accent-success' : ($pct_conformidade >= 60 ? 'accent-warn' : 'accent-danger') ?>" style="text-align:center;padding:1.25rem;">
                        <div class="card-label">Conformidade</div>
                        <div class="kpi-xl" style="color:<?= $pct_conformidade >= 80 ? 'var(--success)' : ($pct_conformidade >= 60 ? 'var(--warn)' : 'var(--danger)') ?>;">
                            <?= $pct_conformidade ?>%
                        </div>
                        <div class="kpi-sub">Realizados / Programados</div>
                        <div class="pbar"><div class="pbar-fill <?= $pct_conformidade >= 80 ? 'fill-success' : ($pct_conformidade >= 60 ? 'fill-warn' : 'fill-danger') ?>" style="width:<?= min(100, $pct_conformidade) ?>%;"></div></div>
                    </div>
                    <div class="card accent-ore" style="text-align:center;padding:1.25rem;">
                        <div class="card-label">Horas SSO</div>
                        <div class="kpi-xl" style="color:var(--ore);"><?= $total_horas_formatado ?>h</div>
                        <div class="kpi-sub">Carga horária acumulada</div>
                    </div>
                </div>

                <div class="grid-2">
                    <!-- Gráfico Mensal -->
                    <div class="card">
                        <div class="card-label"><i class="bi bi-graph-up" style="color:var(--ore);"></i> Treinamentos por Mês — Realizados × Planejados</div>
                        <div class="chart-wrap" style="height:220px;">
                            <canvas id="chartTreinMensal"></canvas>
                        </div>
                    </div>

                    <!-- Resumo Vencimentos -->
                    <div style="display:flex;flex-direction:column;gap:1rem;">
                        <div class="card accent-danger" style="text-align:center;padding:1.25rem;">
                            <div class="card-label">Treinamentos Vencidos</div>
                            <div class="kpi-lg" style="color:var(--danger);"><?= $total_vencidos ?></div>
                            <div class="kpi-sub">Última realização expirada (tipo R)</div>
                        </div>
                        <div class="card accent-warn" style="text-align:center;padding:1.25rem;">
                            <div class="card-label">Vencendo em 30 Dias</div>
                            <div class="kpi-lg" style="color:var(--warn);"><?= $total_vencendo ?></div>
                            <div class="kpi-sub">Alertas de atenção pendentes</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ════ SLIDE 3 — GES ════ -->
        <div class="slide" data-slide="3">
            <div class="slide-header">
                <div>
                    <div class="slide-eyebrow">03 · Grupos de Exposição</div>
                    <div class="slide-title">Gestão por GES & Efetivo Monitorado</div>
                    <div class="slide-subtitle">Cobertura · Colaboradores por Grupo · Treinamentos Realizados</div>
                </div>
                <span class="slide-tag"><?= count($ges_distribuicao) ?> Grupos Ativos</span>
            </div>
            <div class="slide-body">
                <?php if (empty($ges_distribuicao)): ?>
                <div class="card fill" style="text-align:center;padding:3rem;color:var(--mist);">
                    <i class="bi bi-inbox" style="font-size:2rem;display:block;margin-bottom:.5rem;opacity:.3;"></i>
                    Nenhum grupo GES cadastrado.
                </div>
                <?php else: ?>
                <div class="grid-2">
                    <!-- Gráfico GES -->
                    <div class="card">
                        <div class="card-label"><i class="bi bi-pie-chart" style="color:var(--ore);"></i> Colaboradores por GES</div>
                        <div class="chart-wrap" style="height:260px;">
                            <canvas id="chartGES"></canvas>
                        </div>
                    </div>

                    <!-- Tabela GES -->
                    <div class="card" style="padding:0;overflow:hidden;">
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
                                    <td style="font-weight:700;color:var(--ore);text-align:right;"><?= (int)$g['total_colab'] ?></td>
                                    <td style="font-weight:700;color:var(--success);text-align:right;"><?= (int)$g['tr_realizados'] ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ════ SLIDE 4 — ALERTAS ════ -->
        <div class="slide" data-slide="4">
            <div class="slide-header">
                <div>
                    <div class="slide-eyebrow">04 · Alertas Críticos</div>
                    <div class="slide-title">Gestão de Validades & Vencimentos</div>
                    <div class="slide-subtitle">Treinamentos vencidos e a vencer nos próximos 30 dias (tipo R)</div>
                </div>
                <span class="slide-tag <?= $total_vencidos > 0 ? 'pill-danger' : 'pill-ok' ?>" style="font-size:.7rem;padding:.3rem .8rem;">
                    <?= $total_vencidos ?> vencidos · <?= $total_vencendo ?> alertas
                </span>
            </div>
            <div class="slide-body">
                <div class="grid-3" style="margin-bottom:.5rem;">
                    <div class="card accent-danger" style="text-align:center;padding:1.25rem;">
                        <div class="card-label">Vencidos</div>
                        <div class="kpi-xl" style="color:var(--danger);"><?= $total_vencidos ?></div>
                        <div class="kpi-sub">Treinamentos expirados</div>
                    </div>
                    <div class="card accent-warn" style="text-align:center;padding:1.25rem;">
                        <div class="card-label">Vencendo ≤ 30 dias</div>
                        <div class="kpi-xl" style="color:var(--warn);"><?= $total_vencendo ?></div>
                        <div class="kpi-sub">Ação preventiva necessária</div>
                    </div>
                    <div class="card accent-success" style="text-align:center;padding:1.25rem;">
                        <div class="card-label">Conformidade</div>
                        <div class="kpi-xl" style="color:var(--success);"><?= $pct_conformidade ?>%</div>
                        <div class="kpi-sub">Realizados / Programados</div>
                    </div>
                </div>

                <?php if (!empty($alertas)): ?>
                <div class="card" style="padding:0;overflow:hidden;">
                    <table class="ore-table">
                        <thead>
                            <tr>
                                <th>Matrícula</th>
                                <th>Colaborador</th>
                                <th>Treinamento</th>
                                <th>Vencimento</th>
                                <th>Dias</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_slice($alertas, 0, 8) as $a):
                                $dias = (int)$a['dias_restantes'];
                                $status_cls = $dias <= 7 ? 'pill-danger' : ($dias <= 15 ? 'pill-warn' : 'pill-ok');
                                $status_txt = $dias <= 7 ? 'Crítico' : ($dias <= 15 ? 'Atenção' : 'Normal');
                            ?>
                            <tr>
                                <td style="font-weight:600;color:var(--ore);"><?= htmlspecialchars($a['matricula']) ?></td>
                                <td><?= htmlspecialchars($a['nome_completo']) ?></td>
                                <td style="color:var(--mist);font-size:.75rem;"><?= htmlspecialchars($a['nome_treinamento']) ?></td>
                                <td style="font-weight:600;"><?= date('d/m/Y', strtotime($a['data_vencimento'])) ?></td>
                                <td style="font-weight:700;color:<?= $dias <= 7 ? 'var(--danger)' : ($dias <= 15 ? 'var(--warn)' : 'var(--success)') ?>;"><?= $dias ?>d</td>
                                <td><span class="pill <?= $status_cls ?>"><?= $status_txt ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="card fill" style="text-align:center;padding:2.5rem;color:var(--mist);">
                    <i class="bi bi-check-circle" style="font-size:2rem;display:block;margin-bottom:.5rem;color:var(--success);opacity:.5;"></i>
                    Nenhum treinamento vencendo nos próximos 30 dias.
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ════ SLIDE 5 — EPIs ════ -->
        <div class="slide" data-slide="5">
            <div class="slide-header">
                <div>
                    <div class="slide-eyebrow">05 · Equipamentos de Proteção</div>
                    <div class="slide-title">Fornecimento & Gestão de EPIs</div>
                    <div class="slide-subtitle">Entregas realizadas no período · Tipos de EPI · Quantidades</div>
                </div>
                <span class="slide-tag"><?= $total_entregas_epi ?> Entregas</span>
            </div>
            <div class="slide-body">
                <div class="grid-2" style="margin-bottom:.5rem;">
                    <div class="card accent-ore" style="text-align:center;padding:1.5rem;">
                        <div class="card-label">Total de Entregas</div>
                        <div class="kpi-xl" style="color:var(--ore);"><?= $total_entregas_epi ?></div>
                        <div class="kpi-sub">Movimentações de saída no período</div>
                    </div>
                    <div class="card accent-info" style="text-align:center;padding:1.5rem;">
                        <div class="card-label">Tipos de EPI</div>
                        <div class="kpi-xl" style="color:var(--info);"><?= count($epis_entregues) ?></div>
                        <div class="kpi-sub">Produtos distintos entregues</div>
                    </div>
                </div>

                <div class="grid-2">
                    <!-- Gráfico EPIs -->
                    <div class="card">
                        <div class="card-label"><i class="bi bi-bar-chart" style="color:var(--ore);"></i> Top EPIs por Entregas</div>
                        <div class="chart-wrap" style="height:240px;">
                            <canvas id="chartEPIs"></canvas>
                        </div>
                    </div>

                    <!-- Tabela EPIs -->
                    <div class="card" style="padding:0;overflow:hidden;">
                        <?php if (empty($epis_entregues)): ?>
                        <div style="text-align:center;padding:2.5rem;color:var(--mist);">
                            <i class="bi bi-inbox" style="font-size:2rem;display:block;margin-bottom:.5rem;opacity:.3;"></i>
                            Nenhuma entrega de EPI no período.
                        </div>
                        <?php else: ?>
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
                                    <td style="color:var(--ore);font-weight:700;text-align:right;"><?= (int)$e['qtd_entregas'] ?></td>
                                    <td style="text-align:right;"><?= (int)$e['qtd_total'] ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- ════ SLIDE 6 — ENCERRAMENTO ════ -->
        <div class="slide" data-slide="6">
            <div class="cover-bg"></div>
            <div class="closing-content">
                <div class="closing-icon"><i class="bi bi-shield-check"></i></div>
                <div class="closing-title">Segurança em Primeiro Lugar</div>
                <div class="closing-sub">
                    Relatório SSMA gerado em <?= date('d/m/Y \à\s H:i') ?> · SIGM PLUS v3.2 · Plus Mineral S.A.
                </div>
                <div class="closing-actions">
                    <button onclick="gerarPPTX()" class="topbar-btn pptx" style="font-size:.8rem;padding:.5rem 1.2rem;">
                        <i class="bi bi-file-earmark-ppt"></i> Baixar PowerPoint (.pptx)
                    </button>
                    <button onclick="window.print()" class="topbar-btn" style="font-size:.8rem;padding:.5rem 1.2rem;">
                        <i class="bi bi-file-earmark-pdf"></i> Exportar PDF
                    </button>
                    <a href="relatorio_ssma.php<?= $qs_filtro ? '?'.$qs_filtro : '' ?>" class="topbar-btn" style="font-size:.8rem;padding:.5rem 1.2rem;">
                        <i class="bi bi-table"></i> Ver Detalhado
                    </a>
                    <a href="../dashboard.php" class="topbar-btn" style="font-size:.8rem;padding:.5rem 1.2rem;">
                        <i class="bi bi-grid-1x2"></i> Dashboard
                    </a>
                </div>

                <!-- Mini resumo final -->
                <div style="display:flex;gap:2rem;margin-top:2rem;flex-wrap:wrap;justify-content:center;">
                    <?php
                    $resumo_final = [
                        ['HHT',           $fmt_n($hht, 0).'h',         'var(--info)'],
                        ['Dias s/ Acid.',  $dias_sem_acidente.' dias',  'var(--success)'],
                        ['Trein. Realiz.', $total_tr_realizados,        'var(--success)'],
                        ['Conformidade',   $pct_conformidade.'%',       'var(--ore)'],
                        ['EPIs Entregues', $total_entregas_epi,         'var(--info)'],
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

<script>
/* ══════════════════════════════════════════════════════
   PRESENTATION ENGINE
══════════════════════════════════════════════════════ */
const slides    = document.querySelectorAll('.slide');
const totalSlides = slides.length;
let current = 0;
let chartsInit = {};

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
    document.getElementById('btnNext').innerHTML = current === totalSlides - 2
        ? 'Encerrar <i class="bi bi-check-lg"></i>'
        : 'Próximo <i class="bi bi-chevron-right"></i>';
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
const grafLabels     = <?= json_encode($graf_labels) ?>;
const grafRealizados = <?= json_encode($graf_realizados) ?>;
const grafPlanejados = <?= json_encode($graf_planejados) ?>;

const gesData = <?= json_encode(array_map(fn($g) => [
    'label' => 'GES '.(int)$g['ges_numero'],
    'nome'  => $g['nome'],
    'colab' => (int)$g['total_colab'],
    'trein' => (int)$g['tr_realizados'],
], $ges_distribuicao)) ?>;

const episData = <?= json_encode(array_map(fn($e) => [
    'nome'     => $e['epi_nome'],
    'entregas' => (int)$e['qtd_entregas'],
    'qtd'      => (int)$e['qtd_total'],
], $epis_entregues)) ?>;

function buildChartsForSlide(idx) {
    if (chartsInit[idx]) return;
    chartsInit[idx] = true;

    // SLIDE 2 — Treinamentos Mensal
    if (idx === 2) {
        if (grafLabels.length > 0) {
            new Chart(document.getElementById('chartTreinMensal'), {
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
                    responsive: true, maintainAspectRatio: false,
                    plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, font: { size: 10 }, color: '#8899AA', padding: 8 } } },
                    scales: { x: scaleX, y: { ...scaleY, beginAtZero: true } }
                }
            });
        }
    }

    // SLIDE 3 — GES Distribution
    if (idx === 3 && gesData.length > 0) {
        const colors = ['#C8A96E','#5B9BD5','#4CAF50','#E0A84F','#D94F4F','#6366f1','#ec4899','#14b8a6','#f59e0b','#8b5cf6'];
        new Chart(document.getElementById('chartGES'), {
            type: 'doughnut',
            data: {
                labels: gesData.map(g => g.label + ' — ' + g.nome),
                datasets: [{
                    data: gesData.map(g => g.colab),
                    backgroundColor: gesData.map((_, i) => colors[i % colors.length] + 'CC'),
                    borderWidth: 0,
                    hoverOffset: 8
                }]
            },
            options: {
                cutout: '60%',
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { usePointStyle: true, font: { size: 9 }, color: '#8899AA', padding: 6 } }
                }
            }
        });
    }

    // SLIDE 5 — EPIs Chart
    if (idx === 5 && episData.length > 0) {
        new Chart(document.getElementById('chartEPIs'), {
            type: 'bar',
            data: {
                labels: episData.map(e => e.nome.length > 25 ? e.nome.substring(0,22)+'...' : e.nome),
                datasets: [{
                    label: 'Entregas',
                    data: episData.map(e => e.entregas),
                    backgroundColor: 'rgba(200,169,110,0.7)',
                    borderRadius: 4,
                    barThickness: 18
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { ...scaleY, beginAtZero: true },
                    y: { ...scaleX, ticks: { font: { size: 9 } } }
                }
            }
        });
    }
}

// Init first slide
updateNav();
buildChartsForSlide(0);

/* ══════════════════════════════════════════════════════
   PptxGenJS — GERADOR DE POWERPOINT
══════════════════════════════════════════════════════ */
function gerarPPTX() {
    const pptx = new PptxGenJS();
    pptx.defineLayout({ name:'WIDESCREEN', cx:13.33, cy:7.5 });
    pptx.layout = 'WIDESCREEN';

    const BG   = '0D1117';
    const ORE  = 'C8A96E';
    const WHT  = 'F0F4F8';
    const MST  = '8899AA';
    const SLC  = '1A2233';
    const OK   = '4CAF50';
    const WARN = 'E0A84F';
    const DNG  = 'D94F4F';
    const INFO = '5B9BD5';

    // Helper
    function addTitle(slide, eyebrow, title) {
        slide.addText(eyebrow, { x:0.5, y:0.3, w:12, h:0.3, fontSize:9, fontFace:'Arial', color:ORE, bold:true });
        slide.addText(title,   { x:0.5, y:0.6, w:12, h:0.5, fontSize:26, fontFace:'Arial', color:WHT, bold:true });
        slide.addShape(pptx.shapes.LINE, { x:0.5, y:1.15, w:12.3, h:0, line:{ color:ORE, width:0.5, dashType:'dash' } });
    }

    function addKpiBox(slide, x, y, w, h, label, value, color, sub) {
        slide.addShape(pptx.shapes.ROUNDED_RECTANGLE, { x, y, w, h, fill:{color:SLC}, line:{color:ORE, width:0.3}, rectRadius:0.08 });
        slide.addText(label, { x, y:y+0.08, w, h:0.25, fontSize:7, fontFace:'Arial', color:MST, bold:true, align:'center' });
        slide.addText(value, { x, y:y+0.3,  w, h:0.5,  fontSize:24, fontFace:'Arial', color, bold:true, align:'center' });
        if (sub) slide.addText(sub, { x, y:y+h-0.3, w, h:0.25, fontSize:7, fontFace:'Arial', color:MST, align:'center' });
    }

    // ── SLIDE 0 — CAPA ──
    let s0 = pptx.addSlide();
    s0.background = { fill: BG };
    s0.addText('PLUS MINERAL · SIGM PLUS v3.2', { x:0.8, y:1.5, w:8, h:0.3, fontSize:10, fontFace:'Arial', color:ORE, bold:true });
    s0.addText('Relatório de\nSSMA\nExecutivo', { x:0.8, y:2.0, w:8, h:2.5, fontSize:48, fontFace:'Arial', color:WHT, bold:true, lineSpacing:48 });
    s0.addText('Saúde, Segurança e Meio Ambiente — Indicadores de segurança do trabalho,\ngestão de treinamentos SSO, grupos de exposição e controle de EPIs.', {
        x:0.8, y:4.6, w:8, h:0.8, fontSize:11, fontFace:'Arial', color:MST
    });
    s0.addText([
        { text: 'Período: ', options: { color:MST, fontSize:9 } },
        { text: <?= json_encode($label_periodo) ?>, options: { color:ORE, fontSize:9, bold:true } },
        { text: '   ·   Gerado em: ', options: { color:MST, fontSize:9 } },
        { text: <?= json_encode(date('d/m/Y H:i')) ?>, options: { color:ORE, fontSize:9, bold:true } },
        { text: '   ·   Efetivo: ', options: { color:MST, fontSize:9 } },
        { text: <?= json_encode($efetivo_ativo) ?> + ' colaboradores', options: { color:ORE, fontSize:9, bold:true } },
    ], { x:0.8, y:5.8, w:10, h:0.3 });

    // ── SLIDE 1 — SEGURANÇA ──
    let s1 = pptx.addSlide();
    s1.background = { fill: BG };
    addTitle(s1, '01 · SEGURANÇA DO TRABALHO', 'Indicadores de Segurança — NBR 14280');

    addKpiBox(s1, 0.5, 1.4, 2.0, 1.2, 'EFETIVO ATIVO', <?= json_encode((string)$efetivo_ativo) ?>, ORE, 'Colaboradores');
    addKpiBox(s1, 2.7, 1.4, 2.0, 1.2, 'HHT', <?= json_encode($fmt_n($hht, 0)) ?>, INFO, 'Horas-Homem Trab.');
    addKpiBox(s1, 4.9, 1.4, 2.0, 1.2, 'HHI', <?= json_encode($fmt_n($hhi, 0)) ?>, <?= $hhi > 0 ? json_encode('D94F4F') : json_encode('4CAF50') ?>, 'Horas Incapacidade');

    addKpiBox(s1, 0.5, 2.9, 4.0, 1.5, 'TAXA DE FREQUÊNCIA (TF)', <?= json_encode($fmt_n($taxa_frequencia, 2)) ?>, <?= $taxa_frequencia > 0 ? "DNG" : "OK" ?>, 'Acidentes × 10⁶ / HHT');
    addKpiBox(s1, 4.7, 2.9, 4.0, 1.5, 'TAXA DE GRAVIDADE (TG)', <?= json_encode($fmt_n($taxa_gravidade, 2)) ?>, <?= $taxa_gravidade > 0 ? "DNG" : "OK" ?>, 'Dias Perd. × 10⁶ / HHT');
    addKpiBox(s1, 8.9, 2.9, 3.9, 1.5, 'DIAS SEM ACIDENTE', <?= json_encode((string)$dias_sem_acidente) ?>, OK, 'Meta: Zero Acidentes');

    // ── SLIDE 2 — TREINAMENTOS ──
    let s2 = pptx.addSlide();
    s2.background = { fill: BG };
    addTitle(s2, '02 · CAPACITAÇÃO SSO', 'Treinamentos & Horas de Capacitação');

    addKpiBox(s2, 0.5, 1.4, 3.0, 1.2, 'REALIZADOS', <?= json_encode((string)$total_tr_realizados) ?>, OK, 'No período');
    addKpiBox(s2, 3.7, 1.4, 3.0, 1.2, 'PLANEJADOS', <?= json_encode((string)$total_tr_planejados) ?>, INFO, 'Previstos c/ reciclagem');
    addKpiBox(s2, 6.9, 1.4, 3.0, 1.2, 'CONFORMIDADE', <?= json_encode($pct_conformidade.'%') ?>, <?= $pct_conformidade >= 80 ? "OK" : ($pct_conformidade >= 60 ? "WARN" : "DNG") ?>, 'Realizados / Programados');
    addKpiBox(s2, 10.1, 1.4, 2.7, 1.2, 'HORAS SSO', <?= json_encode($total_horas_formatado.'h') ?>, ORE, 'Carga horária acum.');

    addKpiBox(s2, 0.5, 3.0, 6.0, 1.2, 'TREINAMENTOS VENCIDOS', <?= json_encode((string)$total_vencidos) ?>, DNG, 'Última realização expirada (tipo R)');
    addKpiBox(s2, 6.7, 3.0, 6.1, 1.2, 'VENCENDO EM 30 DIAS', <?= json_encode((string)$total_vencendo) ?>, WARN, 'Alertas de atenção pendentes');

    // ── SLIDE 3 — GES ──
    let s3 = pptx.addSlide();
    s3.background = { fill: BG };
    addTitle(s3, '03 · GRUPOS DE EXPOSIÇÃO', 'Gestão por GES & Efetivo Monitorado');

    // Tabela GES
    let gesRows = [
        [
            { text:'GES', options:{bold:true, color:MST, fontSize:8, fill:{color:SLC}} },
            { text:'GRUPO', options:{bold:true, color:MST, fontSize:8, fill:{color:SLC}} },
            { text:'COLABORADORES', options:{bold:true, color:MST, fontSize:8, fill:{color:SLC}, align:'right'} },
            { text:'TREIN. REALIZADOS', options:{bold:true, color:MST, fontSize:8, fill:{color:SLC}, align:'right'} },
        ]
    ];
    gesData.forEach(g => {
        gesRows.push([
            { text: g.label, options: { color:OK, fontSize:8, bold:true } },
            { text: g.nome, options: { color:WHT, fontSize:8 } },
            { text: String(g.colab), options: { color:ORE, fontSize:8, bold:true, align:'right' } },
            { text: String(g.trein), options: { color:OK, fontSize:8, bold:true, align:'right' } },
        ]);
    });
    if (gesRows.length > 1) {
        s3.addTable(gesRows, {
            x:0.5, y:1.4, w:12.3, colW:[1.5,5.5,2.5,2.8],
            border: { type:'solid', pt:0.3, color:ORE },
            rowH: 0.35
        });
    }

    // ── SLIDE 4 — ALERTAS ──
    let s4 = pptx.addSlide();
    s4.background = { fill: BG };
    addTitle(s4, '04 · ALERTAS CRÍTICOS', 'Gestão de Validades & Vencimentos');

    addKpiBox(s4, 0.5, 1.4, 4.0, 1.2, 'VENCIDOS', <?= json_encode((string)$total_vencidos) ?>, DNG, 'Treinamentos expirados');
    addKpiBox(s4, 4.7, 1.4, 4.0, 1.2, 'VENCENDO ≤ 30 DIAS', <?= json_encode((string)$total_vencendo) ?>, WARN, 'Ação preventiva necessária');
    addKpiBox(s4, 8.9, 1.4, 3.9, 1.2, 'CONFORMIDADE', <?= json_encode($pct_conformidade.'%') ?>, OK, 'Realizados / Programados');

    <?php if (!empty($alertas)): ?>
    let alertaRows = [
        [
            { text:'MATRÍCULA', options:{bold:true,color:MST,fontSize:7,fill:{color:SLC}} },
            { text:'COLABORADOR', options:{bold:true,color:MST,fontSize:7,fill:{color:SLC}} },
            { text:'TREINAMENTO', options:{bold:true,color:MST,fontSize:7,fill:{color:SLC}} },
            { text:'VENCIMENTO', options:{bold:true,color:MST,fontSize:7,fill:{color:SLC}} },
            { text:'DIAS', options:{bold:true,color:MST,fontSize:7,fill:{color:SLC},align:'right'} },
            { text:'STATUS', options:{bold:true,color:MST,fontSize:7,fill:{color:SLC},align:'center'} },
        ]
    ];
    <?php foreach (array_slice($alertas, 0, 8) as $a):
        $dias = (int)$a['dias_restantes'];
        $cor_dias = $dias <= 7 ? 'D94F4F' : ($dias <= 15 ? 'E0A84F' : '4CAF50');
        $status_txt = $dias <= 7 ? 'CRÍTICO' : ($dias <= 15 ? 'ATENÇÃO' : 'NORMAL');
    ?>
    alertaRows.push([
        { text: <?= json_encode($a['matricula']) ?>, options:{color:ORE,fontSize:7,bold:true} },
        { text: <?= json_encode($a['nome_completo']) ?>, options:{color:WHT,fontSize:7} },
        { text: <?= json_encode($a['nome_treinamento']) ?>, options:{color:MST,fontSize:7} },
        { text: <?= json_encode(date('d/m/Y', strtotime($a['data_vencimento']))) ?>, options:{color:WHT,fontSize:7,bold:true} },
        { text: <?= json_encode($dias.'d') ?>, options:{color:'<?= $cor_dias ?>',fontSize:7,bold:true,align:'right'} },
        { text: <?= json_encode($status_txt) ?>, options:{color:'<?= $cor_dias ?>',fontSize:7,bold:true,align:'center'} },
    ]);
    <?php endforeach; ?>
    s4.addTable(alertaRows, {
        x:0.5, y:2.9, w:12.3, colW:[1.5,3,3,1.5,1,2.3],
        border:{type:'solid',pt:0.3,color:ORE}, rowH:0.3
    });
    <?php endif; ?>

    // ── SLIDE 5 — EPIs ──
    let s5 = pptx.addSlide();
    s5.background = { fill: BG };
    addTitle(s5, '05 · EQUIPAMENTOS DE PROTEÇÃO', 'Fornecimento & Gestão de EPIs');

    addKpiBox(s5, 0.5, 1.4, 6.0, 1.2, 'TOTAL DE ENTREGAS', <?= json_encode((string)$total_entregas_epi) ?>, ORE, 'Movimentações de saída');
    addKpiBox(s5, 6.7, 1.4, 6.1, 1.2, 'TIPOS DE EPI', <?= json_encode((string)count($epis_entregues)) ?>, INFO, 'Produtos distintos');

    <?php if (!empty($epis_entregues)): ?>
    let epiRows = [
        [
            { text:'EPI', options:{bold:true,color:MST,fontSize:8,fill:{color:SLC}} },
            { text:'ENTREGAS', options:{bold:true,color:MST,fontSize:8,fill:{color:SLC},align:'right'} },
            { text:'QTD. TOTAL', options:{bold:true,color:MST,fontSize:8,fill:{color:SLC},align:'right'} },
        ]
    ];
    <?php foreach ($epis_entregues as $e): ?>
    epiRows.push([
        { text: <?= json_encode($e['epi_nome']) ?>, options:{color:WHT,fontSize:8} },
        { text: <?= json_encode((string)(int)$e['qtd_entregas']) ?>, options:{color:ORE,fontSize:8,bold:true,align:'right'} },
        { text: <?= json_encode((string)(int)$e['qtd_total']) ?>, options:{color:WHT,fontSize:8,align:'right'} },
    ]);
    <?php endforeach; ?>
    s5.addTable(epiRows, {
        x:0.5, y:2.9, w:12.3, colW:[7,2.5,2.8],
        border:{type:'solid',pt:0.3,color:ORE}, rowH:0.35
    });
    <?php endif; ?>

    // ── SLIDE 6 — ENCERRAMENTO ──
    let s6 = pptx.addSlide();
    s6.background = { fill: BG };
    s6.addText('SEGURANÇA EM\nPRIMEIRO LUGAR', { x:2, y:1.5, w:9.3, h:2, fontSize:44, fontFace:'Arial', color:WHT, bold:true, align:'center', lineSpacing:48 });
    s6.addText('Relatório SSMA · SIGM PLUS v3.2 · Plus Mineral S.A.', { x:2, y:3.5, w:9.3, h:0.4, fontSize:11, fontFace:'Arial', color:MST, align:'center' });

    s6.addText([
        { text: 'HHT: ', options:{color:MST,fontSize:10} }, { text: <?= json_encode($fmt_n($hht, 0).'h') ?>, options:{color:INFO,fontSize:12,bold:true} },
        { text: '   ·   Dias s/ Acid.: ', options:{color:MST,fontSize:10} }, { text: <?= json_encode($dias_sem_acidente.' dias') ?>, options:{color:OK,fontSize:12,bold:true} },
        { text: '   ·   Trein. Realiz.: ', options:{color:MST,fontSize:10} }, { text: <?= json_encode((string)$total_tr_realizados) ?>, options:{color:OK,fontSize:12,bold:true} },
        { text: '   ·   Conformidade: ', options:{color:MST,fontSize:10} }, { text: <?= json_encode($pct_conformidade.'%') ?>, options:{color:ORE,fontSize:12,bold:true} },
        { text: '   ·   EPIs: ', options:{color:MST,fontSize:10} }, { text: <?= json_encode((string)$total_entregas_epi) ?>, options:{color:INFO,fontSize:12,bold:true} },
    ], { x:1, y:4.5, w:11.3, h:0.5, align:'center' });

    pptx.writeFile({ fileName: 'SSMA_PlusMineral_<?= date('Y-m-d') ?>.pptx' });
}
</script>
</body>
</html>