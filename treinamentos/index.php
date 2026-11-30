<?php
/**
 * SIGM — Módulo Matriz de Treinamentos
 * Dashboard / Página Principal
 * Acesso: dp + segurança
 */
require_once('../auth.php');
checkPageAccess($acesso_treinamentos);
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/matriz_helpers.php');
garantirMatrizTreinamentos($conn);

// ── Vigência Configurável ────────────────────────────────────────────────────
$vig_mes_cur = (int)date('n');
$vig_ano_cur = (int)date('Y');
$vig_ano_ini = isset($_GET['ano_ini']) ? (int)$_GET['ano_ini'] : $vig_ano_cur;
$vig_mes_ini = isset($_GET['mes_ini']) ? max(1, min(12, (int)$_GET['mes_ini'])) : $vig_mes_cur;
$vig_ano_fim = isset($_GET['ano_fim']) ? (int)$_GET['ano_fim'] : $vig_ano_cur + 1;
$vig_mes_fim = isset($_GET['mes_fim']) ? max(1, min(12, (int)$_GET['mes_fim'])) : $vig_mes_cur;

// Garante que o fim não é anterior ao início
$dt_ini = mktime(0, 0, 0, $vig_mes_ini, 1, $vig_ano_ini);
$dt_fim = mktime(0, 0, 0, $vig_mes_fim, 1, $vig_ano_fim);
if ($dt_fim < $dt_ini) {
    $dt_fim = $dt_ini;
    $vig_ano_fim = $vig_ano_ini;
    $vig_mes_fim = $vig_mes_ini;
}

$nomes_mes = ['Jan','Fev','Mar','Abr','Mai','Jun','Jul','Ago','Set','Out','Nov','Dez'];
$data_ini_sql = date('Y-m-01', $dt_ini);
$data_fim_sql = date('Y-m-t', $dt_fim);

$label_vigencia = $nomes_mes[$vig_mes_ini - 1] . '/' . substr($vig_ano_ini, 2)
    . ' – ' . $nomes_mes[$vig_mes_fim - 1] . '/' . substr($vig_ano_fim, 2);

// Total de treinamentos no catálogo
$total_catalogo = $conn->query(
    "SELECT COUNT(*) FROM matriz_treinamentos_catalogo WHERE ativo = 1"
)->fetch_row()[0] ?? 0;

// Treinamentos realizados no ciclo (somente colaboradores ativos)
$sql_realizados = "SELECT COUNT(*)
                   FROM seguranca_treinamentos t
                   INNER JOIN usuarios u ON u.matricula = t.matricula
                   WHERE t.tipo_registro = 'R'
                     AND u.status_conta = 'Ativo'
                     AND u.visibilidade != 'fantasma'
                     AND t.data_treinamento BETWEEN '$data_ini_sql' AND '$data_fim_sql'";
$total_realizados = $conn->query($sql_realizados)->fetch_row()[0] ?? 0;

// Treinamentos planejados no ciclo (somente colaboradores ativos)
// O planejado deve corresponder ao treinamento realizado com vencimento em 7 dias
$sql_planejados = "SELECT COUNT(*)
                   FROM seguranca_treinamentos t
                   INNER JOIN usuarios u ON u.matricula = t.matricula
                   WHERE t.tipo_registro = 'P'
                     AND u.status_conta = 'Ativo'
                     AND u.visibilidade != 'fantasma'
                     AND t.data_treinamento BETWEEN '$data_ini_sql' AND '$data_fim_sql'
                     AND EXISTS (
                         SELECT 1
                         FROM seguranca_treinamentos r
                         INNER JOIN usuarios ur ON ur.matricula = r.matricula
                         WHERE r.tipo_registro = 'R'
                           AND ur.status_conta = 'Ativo'
                           AND ur.visibilidade != 'fantasma'
                           AND r.matricula = t.matricula
                           AND r.catalogo_id = t.catalogo_id
                           AND DATE_SUB(r.data_vencimento, INTERVAL 7 DAY) = t.data_treinamento
                     )";
$total_planejados = $conn->query($sql_planejados)->fetch_row()[0] ?? 0;

// Conformidade: realizados / (planejados + realizados)
$total_executados = $total_planejados + $total_realizados;
$pct_conformidade = $total_executados > 0
    ? round(($total_realizados / $total_executados) * 100)
    : 0;

$data_vencimento_sql = expressaoDataVencimentoTreinamento('t', 'mtc_venc');
$filtro_treinamento_ges = "AND EXISTS (
    SELECT 1
    FROM colaborador_grupo cg_alerta
    INNER JOIN matriz_treinamentos_ges mtg_alerta ON mtg_alerta.ges_id = cg_alerta.grupo_id
    INNER JOIN matriz_treinamentos_catalogo mtc_alerta ON mtc_alerta.id = mtg_alerta.catalogo_id
    WHERE cg_alerta.colaborador_id = u.id
      AND (
          (t.catalogo_id IS NOT NULL AND t.catalogo_id > 0 AND mtc_alerta.id = t.catalogo_id)
          OR ((t.catalogo_id IS NULL OR t.catalogo_id = 0) AND mtc_alerta.nome_treinamento = t.nome_treinamento)
      )
)";

// Colaboradores ativos com ao menos um treinamento cuja última realização venceu
$sql_vencidos = "SELECT u.matricula, u.nome_completo, COUNT(DISTINCT t.id) AS total_treinamentos
                 FROM seguranca_treinamentos t
                 INNER JOIN usuarios u ON u.matricula = t.matricula
                                 LEFT JOIN matriz_treinamentos_catalogo mtc_venc ON mtc_venc.id = t.catalogo_id
                 WHERE u.status_conta = 'Ativo'
                   AND u.visibilidade != 'fantasma'
                   AND t.tipo_registro = 'R'
                                     AND ({$data_vencimento_sql}) IS NOT NULL
                                     AND ({$data_vencimento_sql}) < CURDATE()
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
                   )
                 GROUP BY u.matricula, u.nome_completo
                 ORDER BY u.nome_completo";
$colaboradores_vencidos = $conn->query($sql_vencidos)->fetch_all(MYSQLI_ASSOC);
$total_vencidos = count($colaboradores_vencidos);

// Treinamentos que vencem nos próximos 30 dias (somente última realização 'R')
$sql_alertas = "SELECT u.matricula, u.nome_completo, u.setor,
                       t.nome_treinamento,
                                             ({$data_vencimento_sql}) AS data_vencimento,
                                             DATEDIFF(({$data_vencimento_sql}), CURDATE()) AS dias_restantes
                FROM seguranca_treinamentos t
                INNER JOIN usuarios u ON u.matricula = t.matricula
                                LEFT JOIN matriz_treinamentos_catalogo mtc_venc ON mtc_venc.id = t.catalogo_id
                WHERE u.status_conta = 'Ativo'
                  AND u.visibilidade != 'fantasma'
                  AND t.tipo_registro = 'R'
                                    AND ({$data_vencimento_sql}) BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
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
                  )
                ORDER BY data_vencimento ASC
                LIMIT 20";
$stmt_alertas = $conn->prepare($sql_alertas);
$stmt_alertas->execute();
$alertas = $stmt_alertas->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_alertas->close();

// Colaboradores com ao menos um treinamento vencendo nos próximos 30 dias
$sql_colaboradores_vencendo = "SELECT u.matricula, u.nome_completo, COUNT(DISTINCT t.id) AS total_treinamentos,
                                                                            MIN({$data_vencimento_sql}) AS proximo_vencimento
                               FROM seguranca_treinamentos t
                               INNER JOIN usuarios u ON u.matricula = t.matricula
                                                             LEFT JOIN matriz_treinamentos_catalogo mtc_venc ON mtc_venc.id = t.catalogo_id
                               WHERE u.status_conta = 'Ativo'
                                 AND u.visibilidade != 'fantasma'
                                 AND t.tipo_registro = 'R'
                                                                 AND ({$data_vencimento_sql}) BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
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
                                 )
                               GROUP BY u.matricula, u.nome_completo
                               ORDER BY proximo_vencimento, u.nome_completo";
$colaboradores_vencendo = $conn->query($sql_colaboradores_vencendo)->fetch_all(MYSQLI_ASSOC);

// Realizados por mês (últimos 12 meses para o gráfico, somente ativos)
$sql_graf = "SELECT DATE_FORMAT(t.data_treinamento, '%Y-%m') as mes,
                    COUNT(*) as total
             FROM seguranca_treinamentos t
             INNER JOIN usuarios u ON u.matricula = t.matricula
             WHERE t.tipo_registro = 'R'
               AND u.status_conta = 'Ativo'
               AND u.visibilidade != 'fantasma'
               AND t.data_treinamento >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
             GROUP BY mes ORDER BY mes ASC";
$res_graf = $conn->query($sql_graf);
$graf_labels = [];
$graf_values = [];
while ($r = $res_graf->fetch_assoc()) {
    $graf_labels[] = date('M/y', strtotime($r['mes'] . '-01'));
    $graf_values[] = (int)$r['total'];
}

// Últimas execuções registradas (somente colaboradores ativos)
$sql_ultimas = "SELECT t.nome_treinamento, t.data_treinamento, t.tipo_registro,
                       t.carga_horaria, u.nome_completo, u.setor
                FROM seguranca_treinamentos t
                INNER JOIN usuarios u ON u.matricula = t.matricula
                WHERE u.status_conta = 'Ativo'
                  AND u.visibilidade != 'fantasma'
                ORDER BY t.data_registro DESC LIMIT 10";
$ultimas = $conn->query($sql_ultimas)->fetch_all(MYSQLI_ASSOC);

$csrf = generateCsrfToken();

// ── Histórico de períodos anteriores ──
$historico_periodos = [];
$hist_anos = range($vig_ano_cur - 3, $vig_ano_cur);
foreach ($hist_anos as $ha) {
    foreach ([1 => 'Jan–Jun', 7 => 'Jul–Dez'] as $hm => $hl) {
        $hfim = $hm === 1 ? 6 : 12;
        $hdt_ini = date('Y-m-01', mktime(0,0,0,$hm,1,$ha));
        $hdt_fim = date('Y-m-t', mktime(0,0,0,$hfim,1,$ha));
        if ($hdt_fim >= date('Y-m-01')) continue; // só passado
        $hreal = $conn->query(
            "SELECT COUNT(*)
             FROM seguranca_treinamentos t
             INNER JOIN usuarios u ON u.matricula = t.matricula
             WHERE t.tipo_registro='R'
               AND u.status_conta = 'Ativo'
               AND u.visibilidade != 'fantasma'
               AND t.data_treinamento BETWEEN '$hdt_ini' AND '$hdt_fim'"
        )->fetch_row()[0] ?? 0;
        $hplan = $conn->query(
            "SELECT COUNT(*)
             FROM seguranca_treinamentos t
             INNER JOIN usuarios u ON u.matricula = t.matricula
             WHERE t.tipo_registro='P'
               AND u.status_conta = 'Ativo'
               AND u.visibilidade != 'fantasma'
               AND t.data_treinamento BETWEEN '$hdt_ini' AND '$hdt_fim'"
        )->fetch_row()[0] ?? 0;
        $historico_periodos[] = [
            'label' => "$hl/$ha",
            'realizados' => $hreal,
            'planejados' => $hplan,
        ];
    }
}
$historico_periodos = array_reverse($historico_periodos);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Matriz de Treinamentos | Plus Mineral</title>
    <meta name="description" content="Painel de controle e conformidade da Matriz de Treinamentos SSO 2025/2026 – Plus Mineral S.A.">
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --ore:        #C8A96E;
            --ore-dk:     #A07840;
            --ore-lt:     rgba(200,169,110,0.12);
            --ink:        #0D1117;
            --slate:      #1A2233;
            --steel:      #263248;
            --steel-lt:   #2e3d56;
            --mist:       #8899AA;
            --cloud:      #CDD5E0;
            --white:      #F0F4F8;
            --border:     rgba(200,169,110,0.15);
            --danger:     #D94F4F;
            --danger-bg:  rgba(217,79,79,0.10);
            --success:    #4CAF50;
            --success-bg: rgba(76,175,80,0.10);
            --warn:       #E0A84F;
            --warn-bg:    rgba(224,168,79,0.10);
            --info:       #5B9BD5;
            --info-bg:    rgba(91,155,213,0.10);
        }

        html { scroll-behavior: smooth; }
        body { font-family: 'Barlow', sans-serif; background: var(--ink); color: var(--cloud); min-height: 100vh; }
        body::before {
            content: ''; position: fixed; inset: 0;
            background-image:
                repeating-linear-gradient(0deg, transparent, transparent 59px, rgba(255,255,255,0.018) 59px, rgba(255,255,255,0.018) 60px),
                repeating-linear-gradient(90deg, transparent, transparent 59px, rgba(255,255,255,0.018) 59px, rgba(255,255,255,0.018) 60px);
            pointer-events: none; z-index: 0;
        }

        /* ── TOPBAR ── */
        .topbar {
            position: sticky; top: 0; z-index: 100;
            background: var(--slate); border-bottom: 1px solid var(--border);
            padding: 0 2rem; height: 60px;
            display: flex; align-items: center; justify-content: space-between;
        }
        .topbar-brand { display: flex; align-items: center; gap: 0.75rem; text-decoration: none; }
        .topbar-brand .sigm { font-family: 'Barlow Condensed', sans-serif; font-size: 1.6rem; font-weight: 700; color: var(--ore); }
        .topbar-brand .divider-v { width: 1px; height: 24px; background: var(--border); }
        .topbar-brand .module-name { font-family: 'Barlow Condensed', sans-serif; font-size: 0.78rem; font-weight: 600; letter-spacing: 0.18em; text-transform: uppercase; color: var(--mist); }
        .topbar-nav { display: flex; align-items: center; gap: 0.5rem; }
        .btn-nav {
            display: inline-flex; align-items: center; gap: 0.4rem;
            padding: 0.4rem 0.9rem;
            font-family: 'Barlow Condensed', sans-serif; font-size: 0.82rem; font-weight: 600;
            letter-spacing: 0.1em; text-transform: uppercase; text-decoration: none;
            border-radius: 4px; border: 1px solid transparent; transition: all 0.2s; cursor: pointer; background: transparent; color: var(--cloud);
        }
        .btn-nav:hover { background: var(--ore-lt); border-color: var(--border); color: var(--ore); }
        .btn-nav.primary { background: var(--ore); color: var(--ink); border-color: var(--ore); }
        .btn-nav.primary:hover { background: var(--ore-dk); border-color: var(--ore-dk); }

        /* ── HERO ── */
        .hero {
            position: relative; z-index: 1;
            background: linear-gradient(135deg, var(--slate) 0%, #162030 60%, #0a1520 100%);
            border-bottom: 1px solid var(--border);
            padding: 2.5rem 2rem 2rem;
        }
        .hero-tag { font-family: 'Barlow Condensed', sans-serif; font-size: 0.72rem; font-weight: 700; letter-spacing: 0.22em; text-transform: uppercase; color: var(--ore); margin-bottom: 0.5rem; }
        .hero h1 { font-family: 'Barlow Condensed', sans-serif; font-size: 2rem; font-weight: 700; color: var(--white); line-height: 1.1; }
        .hero-sub { color: var(--mist); font-size: 0.9rem; margin-top: 0.4rem; }
        .hero-actions { margin-top: 1.5rem; display: flex; gap: 0.75rem; flex-wrap: wrap; }

        /* ── MAIN ── */
        main { position: relative; z-index: 1; padding: 2rem; max-width: 1400px; margin: 0 auto; }

        /* ── KPI CARDS ── */
        .kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 1.25rem; margin-bottom: 2rem; }
        .kpi-card {
            background: var(--slate); border: 1px solid var(--border);
            border-radius: 10px; padding: 1.4rem 1.6rem;
            display: flex; align-items: flex-start; gap: 1rem;
            transition: transform 0.2s, border-color 0.2s, box-shadow 0.2s;
            animation: fadeUp 0.5s ease both;
            cursor: pointer;
        }
        .kpi-card:hover { transform: translateY(-4px); border-color: var(--ore); box-shadow: 0 8px 24px rgba(200, 169, 110, 0.15); }

        /* ── MODAL ── */
        .kpi-modal-backdrop {
            position: fixed; inset: 0; background: rgba(13, 17, 23, 0.85);
            backdrop-filter: blur(8px); display: none; align-items: center; justify-content: center;
            z-index: 9999; opacity: 0; transition: opacity 0.25s ease;
        }
        .kpi-modal-backdrop.show { display: flex; opacity: 1; }
        .kpi-modal-content {
            background: #1A2233; border: 1px solid var(--border); border-radius: 12px;
            width: 90%; max-width: 900px; max-height: 80vh; display: flex; flex-direction: column;
            box-shadow: 0 10px 30px rgba(0,0,0,0.5); transform: translateY(-20px); transition: transform 0.25s ease;
        }
        .kpi-modal-backdrop.show .kpi-modal-content { transform: translateY(0); }
        .kpi-modal-header {
            padding: 1.2rem 1.6rem; border-bottom: 1px solid var(--border);
            display: flex; align-items: center; justify-content: space-between;
        }
        .kpi-modal-header h3 { font-family: 'Barlow Condensed', sans-serif; font-size: 1.3rem; font-weight: 700; color: var(--ore); letter-spacing: 0.05em; text-transform: uppercase; }
        .kpi-modal-close { background: none; border: none; color: var(--mist); font-size: 1.8rem; cursor: pointer; line-height: 1; transition: color 0.2s; }
        .kpi-modal-close:hover { color: var(--danger); }
        .kpi-modal-body { padding: 1.6rem; overflow-y: auto; flex: 1; }
        
        .kpi-modal-body .data-table { width: 100%; border-collapse: collapse; font-size: 0.875rem; }
        .kpi-modal-body .data-table th {
            padding: 0.7rem 1rem; text-align: left;
            font-family: 'Barlow Condensed', sans-serif; font-size: 0.72rem; font-weight: 700;
            letter-spacing: 0.12em; text-transform: uppercase; color: var(--mist);
            border-bottom: 1px solid var(--border);
        }
        .kpi-modal-body .data-table td { padding: 0.75rem 1rem; border-bottom: 1px solid rgba(255,255,255,0.04); vertical-align: middle; }
        .kpi-modal-body .data-table tr:hover td { background: rgba(200,169,110,0.04); }

        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        .animate-spin { display: inline-block; animation: spin 1.2s linear infinite; }
        .kpi-icon { width: 44px; height: 44px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 1.3rem; flex-shrink: 0; }
        .kpi-icon.ore  { background: var(--ore-lt); color: var(--ore); }
        .kpi-icon.success { background: var(--success-bg); color: var(--success); }
        .kpi-icon.danger  { background: var(--danger-bg); color: var(--danger); }
        .kpi-icon.warn    { background: var(--warn-bg); color: var(--warn); }
        .kpi-icon.info    { background: var(--info-bg); color: var(--info); }
        .kpi-body { flex: 1; }
        .kpi-label { font-size: 0.72rem; font-weight: 600; letter-spacing: 0.12em; text-transform: uppercase; color: var(--mist); margin-bottom: 0.3rem; }
        .kpi-value { font-family: 'Barlow Condensed', sans-serif; font-size: 2rem; font-weight: 700; color: var(--white); line-height: 1; }
        .kpi-sub { font-size: 0.78rem; color: var(--mist); margin-top: 0.2rem; }

        /* ── CONFORMIDADE RING ── */
        .conformity-ring { position: relative; width: 56px; height: 56px; flex-shrink: 0; }
        .conformity-ring svg { transform: rotate(-90deg); }
        .conformity-ring .ring-bg { fill: none; stroke: rgba(255,255,255,0.08); stroke-width: 5; }
        .conformity-ring .ring-fg { fill: none; stroke: var(--success); stroke-width: 5; stroke-linecap: round; transition: stroke-dashoffset 1s ease; }
        .conformity-ring .ring-text { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; font-family: 'Barlow Condensed', sans-serif; font-size: 0.82rem; font-weight: 700; color: var(--white); }

        /* ── PANELS ── */
        .panel-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; margin-bottom: 2rem; }
        @media(max-width: 900px) { .panel-grid { grid-template-columns: 1fr; } }
        .panel {
            background: var(--slate); border: 1px solid var(--border);
            border-radius: 10px; overflow: hidden;
            animation: fadeUp 0.5s 0.1s ease both;
        }
        .panel-header {
            padding: 1rem 1.4rem; border-bottom: 1px solid var(--border);
            display: flex; align-items: center; justify-content: space-between;
        }
        .panel-title { font-family: 'Barlow Condensed', sans-serif; font-size: 0.9rem; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; color: var(--ore); }
        .panel-body { padding: 1.4rem; }
        .chart-wrap { position: relative; height: 240px; }

        /* ── ALERT STRIP ── */
        .alert-strip {
            background: var(--danger-bg); border: 1px solid rgba(217,79,79,0.25);
            border-left: 3px solid var(--danger); border-radius: 8px;
            padding: 1rem 1.4rem; margin-bottom: 1.5rem;
            display: flex; align-items: flex-start; gap: 0.75rem;
            animation: fadeUp 0.4s ease both;
        }
        .alert-strip.warn { background: var(--warn-bg); border-color: rgba(224,168,79,0.25); border-left-color: var(--warn); }
        .alert-strip i { font-size: 1.3rem; flex-shrink: 0; }
        .alert-strip.danger i { color: var(--danger); }
        .alert-strip.warn i   { color: var(--warn); }
        .alert-content { flex: 1; min-width: 0; }
        .alert-people { display: flex; flex-wrap: wrap; gap: 0.45rem; max-height: 130px; overflow-y: auto; margin-top: 0.65rem; }
        .alert-person { display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.3rem 0.55rem; border: 1px solid var(--border); border-radius: 5px; color: var(--cloud); background: rgba(13,17,23,0.35); font-size: 0.78rem; text-decoration: none; }
        .alert-person i { font-size: 0.8rem; }
        .alert-person:hover { border-color: currentColor; color: var(--white); }
        .alert-strip.danger .alert-person { border-color: rgba(217,79,79,0.3); }
        .alert-strip.warn .alert-person { border-color: rgba(224,168,79,0.3); }

        /* ── TABLE ── */
        .data-table { width: 100%; border-collapse: collapse; font-size: 0.875rem; }
        .data-table th {
            padding: 0.7rem 1rem; text-align: left;
            font-family: 'Barlow Condensed', sans-serif; font-size: 0.72rem; font-weight: 700;
            letter-spacing: 0.12em; text-transform: uppercase; color: var(--mist);
            border-bottom: 1px solid var(--border);
        }
        .data-table td { padding: 0.75rem 1rem; border-bottom: 1px solid rgba(255,255,255,0.04); vertical-align: middle; }
        .data-table tr:last-child td { border-bottom: none; }
        .data-table tr:hover td { background: rgba(200,169,110,0.04); }
        .badge {
            display: inline-flex; align-items: center; gap: 0.3rem;
            padding: 0.2rem 0.6rem; border-radius: 4px;
            font-family: 'Barlow Condensed', sans-serif; font-size: 0.75rem; font-weight: 600; letter-spacing: 0.08em;
        }
        .badge-realizado { background: var(--success-bg); color: var(--success); }
        .badge-planejado { background: var(--info-bg); color: var(--info); }
        .badge-vencendo  { background: var(--warn-bg); color: var(--warn); }
        .badge-vencido   { background: var(--danger-bg); color: var(--danger); }

        /* ── SECTION TITLE ── */
        .section-title {
            font-family: 'Barlow Condensed', sans-serif; font-size: 1rem; font-weight: 700;
            letter-spacing: 0.1em; text-transform: uppercase; color: var(--cloud);
            margin-bottom: 1rem; padding-bottom: 0.5rem;
            border-bottom: 1px solid var(--border);
            display: flex; align-items: center; gap: 0.5rem;
        }
        .section-title::before { content: ''; display: block; width: 3px; height: 18px; background: var(--ore); border-radius: 2px; }

        /* ── ANIMATIONS ── */
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(14px); }
            to   { opacity: 1; transform: translateY(0); }
        }
    </style>
</head>
<body>

<!-- TOPBAR -->
<header class="topbar">
    <a href="../dashboard.php" class="topbar-brand">
        <span class="sigm">SIGM</span>
        <span class="divider-v"></span>
        <span class="module-name">Matriz de Treinamentos</span>
    </a>
    <nav class="topbar-nav">
        <a href="matriz.php"      class="btn-nav"><i class="bi bi-grid-3x3-gap"></i> Matriz Geral</a>
        <a href="matriz_individual.php" class="btn-nav"><i class="bi bi-person-badge"></i> Matriz Individual</a>
        <a href="treinamentos_previstos.php" class="btn-nav"><i class="bi bi-diagram-3"></i> Previstos p/ GES</a>
        <a href="cadastrar.php"   class="btn-nav primary"><i class="bi bi-plus-lg"></i> Registrar</a>
        <a href="exportar.php"    class="btn-nav"><i class="bi bi-download"></i> Exportar</a>
        <a href="../seguranca/seguranca_dashboard.php" class="btn-nav"><i class="bi bi-shield-check"></i> SESMT</a>
        <a href="../dashboard.php" class="btn-nav"><i class="bi bi-house"></i></a>
    </nav>
</header>

<!-- HERO -->
<div class="hero">
    <div class="hero-tag"><i class="bi bi-mortarboard"></i> &nbsp; SSO — Vigência <?= htmlspecialchars($label_vigencia) ?></div>
    <h1>Matriz de Treinamentos<br><span style="color:var(--ore)">Plus Mineral S.A.</span></h1>
    <p class="hero-sub">Cronograma de Campanhas de SSO <?= $vig_ano_ini ?>/<?= $vig_ano_fim ?> — Controle e conformidade</p>
    <div class="hero-actions">
        <a href="matriz.php"    class="btn-nav primary"><i class="bi bi-grid-3x3-gap"></i>&nbsp;Ver Matriz Completa</a>
        <a href="cadastrar.php" class="btn-nav"><i class="bi bi-plus-circle"></i>&nbsp;Registrar Execução</a>
        <a href="exportar.php"  class="btn-nav"><i class="bi bi-file-earmark-spreadsheet"></i>&nbsp;Exportar Relatório</a>
    </div>
</div>

<main>

    <!-- TOOLBAR DE VIGÊNCIA -->
    <form method="GET" class="panel" style="margin-bottom: 1.5rem; padding: 1rem 1.4rem; display: flex; align-items: center; gap: 1rem; flex-wrap: wrap; border-color: var(--border);">
        <div style="display: flex; align-items: center; gap: 0.5rem;">
            <span style="font-family: 'Barlow Condensed', sans-serif; font-size: 0.85rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: var(--ore);"><i class="bi bi-calendar-range"></i>&nbsp; Vigência do Painel:</span>
            
            <select name="mes_ini" onchange="this.form.submit()" style="background: var(--steel); color: var(--cloud); border: 1px solid var(--border); border-radius: 4px; padding: 0.35rem 0.5rem; font-family: 'Barlow', sans-serif; font-size: 0.85rem; cursor: pointer;">
                <?php for ($m = 1; $m <= 12; $m++): ?>
                <option value="<?= $m ?>" <?= $m === $vig_mes_ini ? 'selected' : '' ?>>
                    <?= $nomes_mes[$m - 1] ?>
                </option>
                <?php endfor; ?>
            </select>
            
            <select name="ano_ini" onchange="this.form.submit()" style="background: var(--steel); color: var(--cloud); border: 1px solid var(--border); border-radius: 4px; padding: 0.35rem 0.5rem; font-family: 'Barlow', sans-serif; font-size: 0.85rem; cursor: pointer;">
                <?php 
                $ano_min = 2024;
                $ano_max = (int)date('Y') + 3;
                for ($a = $ano_min; $a <= $ano_max; $a++): ?>
                <option value="<?= $a ?>" <?= $a === $vig_ano_ini ? 'selected' : '' ?>><?= $a ?></option>
                <?php endfor; ?>
            </select>
            
            <span style="color: var(--mist);">→</span>
            
            <select name="mes_fim" onchange="this.form.submit()" style="background: var(--steel); color: var(--cloud); border: 1px solid var(--border); border-radius: 4px; padding: 0.35rem 0.5rem; font-family: 'Barlow', sans-serif; font-size: 0.85rem; cursor: pointer;">
                <?php for ($m = 1; $m <= 12; $m++): ?>
                <option value="<?= $m ?>" <?= $m === $vig_mes_fim ? 'selected' : '' ?>>
                    <?= $nomes_mes[$m - 1] ?>
                </option>
                <?php endfor; ?>
            </select>
            
            <select name="ano_fim" onchange="this.form.submit()" style="background: var(--steel); color: var(--cloud); border: 1px solid var(--border); border-radius: 4px; padding: 0.35rem 0.5rem; font-family: 'Barlow', sans-serif; font-size: 0.85rem; cursor: pointer;">
                <?php for ($a = $ano_min; $a <= $ano_max; $a++): ?>
                <option value="<?= $a ?>" <?= $a === $vig_ano_fim ? 'selected' : '' ?>><?= $a ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <?php if ($vig_mes_ini !== $vig_mes_cur || $vig_ano_ini !== $vig_ano_cur || $vig_mes_fim !== $vig_mes_cur || $vig_ano_fim !== $vig_ano_cur + 1): ?>
            <a href="index.php" class="btn-nav" style="font-size: 0.8rem; padding: 0.35rem 0.7rem; border-color: var(--border);"><i class="bi bi-x-circle"></i> Restaurar Padrão</a>
        <?php endif; ?>
        <button type="button" onclick="openHistoricoModal()" class="btn-nav" style="font-size:0.8rem; padding:0.35rem 0.7rem; border-color:var(--border); margin-left:auto;"><i class="bi bi-clock-history"></i> Histórico</button>
    </form>

    <?php if ($total_vencidos > 0): ?>
    <div class="alert-strip danger">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <div class="alert-content">
            <strong><?= $total_vencidos ?> colaborador(es)</strong> com treinamentos
            <strong>vencidos</strong>. Selecione um colaborador para abrir sua matriz individual.
            <div class="alert-people">
                <?php foreach ($colaboradores_vencidos as $colaborador_vencido): ?>
                    <a class="alert-person" href="matriz_individual.php?matricula=<?= rawurlencode((string)$colaborador_vencido['matricula']) ?>">
                        <i class="bi bi-person"></i>
                        <?= htmlspecialchars($colaborador_vencido['nome_completo']) ?>
                        <span>(<?= (int)$colaborador_vencido['total_treinamentos'] ?>)</span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if (count($colaboradores_vencendo) > 0): ?>
    <div class="alert-strip warn">
        <i class="bi bi-clock-history"></i>
        <div class="alert-content">
            <strong><?= count($colaboradores_vencendo) ?> colaborador(es)</strong> com treinamento vencendo nos próximos <strong>30 dias</strong>.
            <div class="alert-people">
                <?php foreach ($colaboradores_vencendo as $colaborador_vencendo): ?>
                    <a class="alert-person" href="matriz_individual.php?matricula=<?= rawurlencode((string)$colaborador_vencendo['matricula']) ?>">
                        <i class="bi bi-person"></i>
                        <?= htmlspecialchars($colaborador_vencendo['nome_completo']) ?>
                        <span>(<?= (int)$colaborador_vencendo['total_treinamentos'] ?>)</span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- KPIs -->
    <div class="kpi-grid">
        <div class="kpi-card" onclick="openKpiModal('catalogo', 'Treinamentos no Catálogo')" style="animation-delay:0s">
            <div class="kpi-icon ore"><i class="bi bi-journal-check"></i></div>
            <div class="kpi-body">
                <div class="kpi-label">Treinamentos no Catálogo</div>
                <div class="kpi-value"><?= $total_catalogo ?></div>
                <div class="kpi-sub">Vigência <?= $vig_ano_ini ?>/<?= $vig_ano_fim ?></div>
            </div>
        </div>
        <div class="kpi-card" onclick="openKpiModal('realizados', 'Treinamentos Realizados no Ciclo')" style="animation-delay:0.06s">
            <div class="kpi-icon success"><i class="bi bi-check-circle-fill"></i></div>
            <div class="kpi-body">
                <div class="kpi-label">Realizados no Ciclo</div>
                <div class="kpi-value"><?= $total_realizados ?></div>
                <div class="kpi-sub"><?= htmlspecialchars($label_vigencia) ?></div>
            </div>
        </div>
        <div class="kpi-card" onclick="openKpiModal('planejados', 'Treinamentos Planejados')" style="animation-delay:0.12s">
            <div class="kpi-icon info"><i class="bi bi-calendar-event"></i></div>
            <div class="kpi-body">
                <div class="kpi-label">Planejados</div>
                <div class="kpi-value"><?= $total_planejados ?></div>
                <div class="kpi-sub">Registros tipo P</div>
            </div>
        </div>
        <div class="kpi-card" onclick="openKpiModal('conformidade', 'Conformidade de Treinamentos')" style="animation-delay:0.18s">
            <!-- Ring de Conformidade -->
            <?php
                $circumference = 2 * M_PI * 22; // raio = 22
                $offset = $circumference - ($pct_conformidade / 100) * $circumference;
                $ring_color = $pct_conformidade >= 80 ? '#4CAF50' : ($pct_conformidade >= 50 ? '#E0A84F' : '#D94F4F');
            ?>
            <div class="conformity-ring">
                <svg viewBox="0 0 50 50" width="56" height="56">
                    <circle class="ring-bg" cx="25" cy="25" r="22"/>
                    <circle class="ring-fg" cx="25" cy="25" r="22"
                        stroke="<?= $ring_color ?>"
                        stroke-dasharray="<?= $circumference ?>"
                        stroke-dashoffset="<?= $offset ?>"/>
                </svg>
                <div class="ring-text"><?= $pct_conformidade ?>%</div>
            </div>
            <div class="kpi-body">
                <div class="kpi-label">Conformidade</div>
                <div class="kpi-value" style="color:<?= $ring_color ?>"><?= $pct_conformidade ?>%</div>
                <div class="kpi-sub"><?= $total_realizados ?> de <?= $total_executados ?> concluídos</div>
            </div>
        </div>
        <div class="kpi-card" onclick="openKpiModal('vencidos', 'Treinamentos Vencidos')" style="animation-delay:0.24s">
            <div class="kpi-icon <?= $total_vencidos > 0 ? 'danger' : 'success' ?>"><i class="bi bi-shield-<?= $total_vencidos > 0 ? 'x' : 'check' ?>"></i></div>
            <div class="kpi-body">
                <div class="kpi-label">Treinamentos Vencidos</div>
                <div class="kpi-value" style="color:var(--<?= $total_vencidos > 0 ? 'danger' : 'success' ?>)"><?= $total_vencidos ?></div>
                <div class="kpi-sub">Colaboradores afetados</div>
            </div>
        </div>
        <div class="kpi-card" onclick="openKpiModal('vencendo', 'Treinamentos Vencendo em 30 Dias')" style="animation-delay:0.30s">
            <div class="kpi-icon warn"><i class="bi bi-hourglass-split"></i></div>
            <div class="kpi-body">
                <div class="kpi-label">Vencendo em 30 Dias</div>
                <div class="kpi-value" style="color:var(--warn)"><?= count($alertas) ?></div>
                <div class="kpi-sub">Treinamentos</div>
            </div>
        </div>
    </div>

    <!-- GRÁFICO + ALERTAS -->
    <div class="panel-grid">
        <!-- Gráfico de execuções por mês -->
        <div class="panel">
            <div class="panel-header">
                <span class="panel-title"><i class="bi bi-bar-chart-fill"></i>&nbsp; Execuções por Mês</span>
                <a href="matriz.php" class="btn-nav" style="font-size:0.75rem; padding:0.3rem 0.7rem;">Ver Matriz →</a>
            </div>
            <div class="panel-body">
                <div class="chart-wrap">
                    <canvas id="chartMes"></canvas>
                </div>
            </div>
        </div>

        <!-- Alertas de vencimento -->
        <div class="panel">
            <div class="panel-header">
                <span class="panel-title"><i class="bi bi-bell-fill"></i>&nbsp; Próximos Vencimentos</span>
                <a href="matriz.php?filtro=vencendo" class="btn-nav" style="font-size:0.75rem; padding:0.3rem 0.7rem;">Ver todos →</a>
            </div>
            <div class="panel-body" style="padding:0; overflow-y:auto; max-height:300px;">
                <?php if (empty($alertas)): ?>
                    <div style="padding:2rem; text-align:center; color:var(--mist);">
                        <i class="bi bi-check-circle" style="font-size:2rem; color:var(--success); display:block; margin-bottom:0.5rem;"></i>
                        Nenhum vencimento nos próximos 30 dias.
                    </div>
                <?php else: ?>
                <table class="data-table">
                    <thead><tr>
                        <th>Colaborador</th>
                        <th>Treinamento</th>
                        <th>Vence em</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($alertas as $a):
                        $dias = (int)$a['dias_restantes'];
                        $cls  = $dias <= 7 ? 'vencido' : 'vencendo';
                    ?>
                        <tr>
                            <td>
                                <a href="matriz_individual.php?matricula=<?= rawurlencode((string)$a['matricula']) ?>" style="color:var(--cloud); text-decoration:underline; text-decoration-color:var(--border);">
                                    <?= htmlspecialchars($a['nome_completo']) ?>
                                </a><br>
                                <small style="color:var(--mist)"><?= htmlspecialchars($a['setor'] ?? '') ?></small>
                            </td>
                            <td style="max-width:180px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?= htmlspecialchars($a['nome_treinamento']) ?></td>
                            <td><span class="badge badge-<?= $cls ?>"><?= $dias ?>d</span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ÚLTIMOS REGISTROS -->
    <div class="section-title"><i class="bi bi-clock-history"></i>&nbsp;Últimas Execuções Registradas</div>
    <div class="panel" style="margin-bottom:2rem;">
        <div style="overflow-x:auto;">
        <table class="data-table">
            <thead><tr>
                <th>Treinamento</th>
                <th>Colaborador</th>
                <th>Setor</th>
                <th>Data</th>
                <th>Carga</th>
                <th>Tipo</th>
            </tr></thead>
            <tbody>
            <?php if (empty($ultimas)): ?>
                <tr><td colspan="6" style="text-align:center; color:var(--mist); padding:2rem;">Nenhum registro encontrado. <a href="cadastrar.php" style="color:var(--ore)">Registrar primeiro treinamento →</a></td></tr>
            <?php else: ?>
            <?php foreach ($ultimas as $r):
                $tipo = ($r['tipo_registro'] ?? 'R') === 'P' ? 'planejado' : 'realizado';
            ?>
                <tr>
                    <td style="max-width:250px;"><?= htmlspecialchars($r['nome_treinamento']) ?></td>
                    <td><?= htmlspecialchars($r['nome_completo'] ?? '—') ?></td>
                    <td style="color:var(--mist)"><?= htmlspecialchars($r['setor'] ?? '—') ?></td>
                    <td><?= date('d/m/Y', strtotime($r['data_treinamento'])) ?></td>
                    <td><?= htmlspecialchars($r['carga_horaria'] ?? '—') ?></td>
                    <td><span class="badge badge-<?= $tipo ?>"><?= strtoupper($tipo[0]) ?></span></td>
                </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
        </div>
    </div>

</main>

<script>
// Gráfico de barras – execuções por mês
(function() {
    const ctx = document.getElementById('chartMes').getContext('2d');
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: <?= json_encode($graf_labels) ?>,
            datasets: [{
                label: 'Treinamentos Realizados',
                data: <?= json_encode($graf_values) ?>,
                backgroundColor: 'rgba(200,169,110,0.25)',
                borderColor: '#C8A96E',
                borderWidth: 2,
                borderRadius: 5,
                borderSkipped: false,
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false }, tooltip: { callbacks: {
                label: ctx => ` ${ctx.parsed.y} treinamento(s)`
            }}},
            scales: {
                x: { grid: { color: 'rgba(255,255,255,0.05)' }, ticks: { color: '#8899AA', font: { family: 'Barlow Condensed', size: 12 }}},
                y: { beginAtZero: true, grid: { color: 'rgba(255,255,255,0.05)' }, ticks: { color: '#8899AA', stepSize: 1 }}
            }
        }
    });
})();

// Modal de Detalhes do KPI
function openKpiModal(kpiType, title) {
    const modal = document.getElementById('kpiModal');
    const modalTitle = document.getElementById('kpiModalTitle');
    const modalBody = document.getElementById('kpiModalBody');
    
    modalTitle.textContent = title;
    modalBody.innerHTML = '<div style="text-align:center; padding:3rem;"><i class="bi bi-arrow-clockwise animate-spin" style="font-size:2rem; color:var(--ore);"></i><p style="margin-top:0.5rem; color:var(--mist);">Buscando informações...</p></div>';
    
    modal.classList.add('show');
    
    const dataIni = '<?= $data_ini_sql ?>';
    const dataFim = '<?= $data_fim_sql ?>';
    
    fetch(`get_kpi_details.php?kpi=${kpiType}&data_ini=${dataIni}&data_fim=${dataFim}`)
        .then(response => response.text())
        .then(html => {
            modalBody.innerHTML = html;
        })
        .catch(err => {
            modalBody.innerHTML = `<p style="color:var(--danger); text-align:center; padding:2rem;">Erro ao carregar os dados: ${err.message}</p>`;
        });
}

function closeKpiModal(event) {
    const modal = document.getElementById('kpiModal');
    if (!event || event.target === modal || event.target.classList.contains('kpi-modal-close')) {
        modal.classList.remove('show');
    }
}

function openHistoricoModal() {
    document.getElementById('historicoModal').classList.add('show');
}
function closeHistoricoModal(event) {
    const modal = document.getElementById('historicoModal');
    if (!event || event.target === modal || event.target.classList.contains('kpi-modal-close')) {
        modal.classList.remove('show');
    }
}
</script>

<!-- Modal HTML -->
<div id="kpiModal" class="kpi-modal-backdrop" onclick="closeKpiModal(event)">
    <div class="kpi-modal-content">
        <div class="kpi-modal-header">
            <h3 id="kpiModalTitle">Detalhes</h3>
            <button class="kpi-modal-close" onclick="closeKpiModal()">&times;</button>
        </div>
        <div class="kpi-modal-body" id="kpiModalBody">
            <!-- Conteúdo carregado via AJAX -->
        </div>
    </div>
</div>

<!-- Modal Histórico -->
<div id="historicoModal" class="kpi-modal-backdrop" onclick="closeHistoricoModal(event)">
    <div class="kpi-modal-content" style="max-width:700px;">
        <div class="kpi-modal-header">
            <h3><i class="bi bi-clock-history"></i>&nbsp; Histórico de Períodos</h3>
            <button class="kpi-modal-close" onclick="closeHistoricoModal()">&times;</button>
        </div>
        <div class="kpi-modal-body">
            <?php if (empty($historico_periodos)): ?>
                <p style="text-align:center; color:var(--mist); padding:2rem;">Nenhum período anterior disponível.</p>
            <?php else: ?>
            <table class="data-table">
                <thead><tr>
                    <th>Período</th>
                    <th>Realizados</th>
                    <th>Planejados</th>
                    <th>Total</th>
                </tr></thead>
                <tbody>
                <?php foreach ($historico_periodos as $hp): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($hp['label']) ?></strong></td>
                        <td><span class="badge badge-realizado"><?= $hp['realizados'] ?></span></td>
                        <td><span class="badge badge-planejado"><?= $hp['planejados'] ?></span></td>
                        <td><?= $hp['realizados'] + $hp['planejados'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </div>
</div>
</body>
</html>
