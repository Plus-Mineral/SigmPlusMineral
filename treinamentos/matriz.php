<?php
/**
 * SIGM — Módulo Matriz de Treinamentos
 * Visualização da Matriz Completa (Grid Interativo)
 * Vigência: configurada pelo usuário via filtros
 */
require_once('../auth.php');
checkPageAccess($acesso_treinamentos);
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/matriz_helpers.php');
garantirMatrizTreinamentos($conn);
sincronizarMatrizTreinamentos($conn);

// ── Vigência Configurável ────────────────────────────────────────────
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

// Gera array de meses da vigência: ['YYYY-MM' => 'Mmm/YY']
$nomes_mes = ['Jan','Fev','Mar','Abr','Mai','Jun','Jul','Ago','Set','Out','Nov','Dez'];
$meses = [];
$cur = $dt_ini;
while ($cur <= $dt_fim) {
    $ym  = date('Y-m', $cur);
    $m   = (int)date('n', $cur);
    $y   = date('y', $cur);
    $meses[$ym] = $nomes_mes[$m - 1] . '/' . $y;
    $cur = strtotime('+1 month', $cur);
}

$data_ini_sql = date('Y-m-d', $dt_ini);
$data_fim_sql = date('Y-m-t', $dt_fim);  // último dia do mês fim

$label_vigencia = $nomes_mes[$vig_mes_ini - 1] . '/' . substr($vig_ano_ini, 2)
    . ' – ' . $nomes_mes[$vig_mes_fim - 1] . '/' . substr($vig_ano_fim, 2);

// Filtros de colaborador, categoria e setor/GES
$filtro_categoria = isset($_GET['categoria']) ? $_GET['categoria'] : '';
$filtro_matricula = isset($_GET['matricula']) ? trim($_GET['matricula']) : '';
$filtro_setor     = isset($_GET['setor']) ? (int)$_GET['setor'] : 0;

// Lista de GES para o filtro
$setores_grupos = $conn->query(
    "SELECT id, ges_numero, nome FROM setores_grupos ORDER BY ges_numero"
)->fetch_all(MYSQLI_ASSOC);

// Catálogo de treinamentos (se setor selecionado, filtra por GES)
$sql_cat = "SELECT * FROM matriz_treinamentos_catalogo WHERE ativo = 1";
$params_cat = [];
$types_cat = '';
if ($filtro_categoria) {
    $sql_cat .= " AND categoria = ?";
    $params_cat[] = $filtro_categoria;
    $types_cat .= 's';
}
if ($filtro_setor) {
    $sql_cat .= " AND id IN (SELECT catalogo_id FROM matriz_treinamentos_ges WHERE ges_id = ?)";
    $params_cat[] = $filtro_setor;
    $types_cat .= 'i';
}
$sql_cat .= " ORDER BY categoria, codigo_nr, nome_treinamento";

$stmt_cat = $conn->prepare($sql_cat);
if ($params_cat) {
    $stmt_cat->bind_param($types_cat, ...$params_cat);
}
$stmt_cat->execute();
$catalogo = $stmt_cat->get_result()->fetch_all(MYSQLI_ASSOC);

// Execuções no período — usa mes_referencia para garantir que todos R e P do período apareçam
// (mes_referencia = YYYY-MM-01, sempre preenchido ao cadastrar/sincronizar)
$mes_ini_sql = date('Y-m-01', $dt_ini);
$mes_fim_sql = date('Y-m-01', $dt_fim);
$data_vencimento_sql = expressaoDataVencimentoTreinamento('t', 'mtc_venc');

$sql_exec = "SELECT t.id,
                    t.catalogo_id,
                    t.data_treinamento,
                    {$data_vencimento_sql} AS data_vencimento,
                    COALESCE(DATE_FORMAT(t.mes_referencia, '%Y-%m'), DATE_FORMAT(t.data_treinamento, '%Y-%m')) as mes,
                    t.tipo_registro,
                    t.matricula,
                    u.nome_completo
             FROM seguranca_treinamentos t
             LEFT JOIN usuarios u ON u.matricula = t.matricula
             LEFT JOIN matriz_treinamentos_catalogo mtc_venc ON mtc_venc.id = t.catalogo_id
             WHERE (
                 (t.mes_referencia IS NOT NULL AND t.mes_referencia BETWEEN ? AND ?)
                 OR (t.mes_referencia IS NULL AND t.data_treinamento BETWEEN ? AND ?)
             )
             AND t.catalogo_id IS NOT NULL
             AND t.catalogo_id > 0";

$exec_params = [$mes_ini_sql, $mes_fim_sql, $data_ini_sql, $data_fim_sql];
$exec_types  = 'ssss';

if ($filtro_matricula) {
    $sql_exec   .= " AND t.matricula = ?";
    $exec_params[] = $filtro_matricula;
    $exec_types   .= 's';
}
$sql_exec .= " ORDER BY t.data_treinamento";

$stmt_exec = $conn->prepare($sql_exec);
$stmt_exec->bind_param($exec_types, ...$exec_params);
$stmt_exec->execute();
$execucoes_raw = $stmt_exec->get_result()->fetch_all(MYSQLI_ASSOC);

// Sobreposição na Matriz:
// Se houver um treinamento TIPO R registrado em data anterior ao TIPO P gerado automaticamente,
// esse TIPO R sobrepõe o P antigo e move o agendamento P para a nova data planejada do TIPO R.

// 1. Identificar o último 'R' para cada colaborador e catálogo
$ultimo_r_por_colab = [];
foreach ($execucoes_raw as $e) {
    if (($e['tipo_registro'] ?? '') === 'R') {
        $key = $e['matricula'] . '_' . ($e['catalogo_id'] ?? 0);
        if (!isset($ultimo_r_por_colab[$key]) || $e['data_treinamento'] > $ultimo_r_por_colab[$key]['data_treinamento']) {
            $ultimo_r_por_colab[$key] = $e;
        }
    }
}

// 2. Filtrar e reposicionar execuções
$execucoes_ajustadas = [];
$p_adicionados = [];

foreach ($execucoes_raw as $e) {
    $cid = $e['catalogo_id'] ?? 0;
    $tipo = $e['tipo_registro'] ?? 'R';
    $mat = $e['matricula'];
    $key = $mat . '_' . $cid;

    if ($tipo === 'R') {
        $execucoes_ajustadas[] = $e;

        // Ao realizar o R, garantir que o P seja posicionado na nova data planejada derivada do R
        if (!empty($e['data_vencimento'])) {
            $nova_data_p = date('Y-m-d', strtotime($e['data_vencimento'] . ' -7 days'));
            $novo_mes_p = date('Y-m', strtotime($nova_data_p));

            // Verifica se a nova data cai na vigência exibida
            if ($nova_data_p >= $data_ini_sql && $nova_data_p <= $data_fim_sql && !isset($p_adicionados[$key][$novo_mes_p])) {
                $execucoes_ajustadas[] = [
                    'id' => 0,
                    'catalogo_id' => $cid,
                    'data_treinamento' => $nova_data_p,
                    'data_vencimento' => $e['data_vencimento'],
                    'mes' => $novo_mes_p,
                    'tipo_registro' => 'P',
                    'matricula' => $mat,
                    'nome_completo' => $e['nome_completo']
                ];
                $p_adicionados[$key][$novo_mes_p] = true;
            }
        }
    } elseif ($tipo === 'P') {
        // Se existe um R para o mesmo colaborador e treinamento:
        if (isset($ultimo_r_por_colab[$key])) {
            $ur = $ultimo_r_por_colab[$key];
            // Se o P tem data <= data do R (R foi antecipado ou ocorreu depois do P),
            // ou se o P é anterior à nova data planejada do R, ele foi sobreposto e não deve aparecer na data antiga
            $nova_data_p = !empty($ur['data_vencimento']) ? date('Y-m-d', strtotime($ur['data_vencimento'] . ' -7 days')) : null;
            if ($e['data_treinamento'] <= $ur['data_treinamento'] || ($nova_data_p && $e['data_treinamento'] < $nova_data_p)) {
                // Sobreposto pelo novo R: desconsidera da data antiga
                continue;
            }
        }
        $execucoes_ajustadas[] = $e;
    }
}

// Indexar execuções: [catalogo_id][mes] => [tipo] => array de colaboradores ['matricula', 'nome_completo']
$grid = [];
foreach ($execucoes_ajustadas as $e) {
    $cid  = $e['catalogo_id'] ?? 0;
    $mes  = $e['mes'];
    $tipo = $e['tipo_registro'] ?? 'R';
    if (!isset($grid[$cid][$mes])) {
        $grid[$cid][$mes] = [];
    }
    if (!isset($grid[$cid][$mes][$tipo])) {
        $grid[$cid][$mes][$tipo] = [];
    }
    $label_colab = $e['nome_completo'] . ' (' . $e['matricula'] . ')';
    if (!in_array($label_colab, $grid[$cid][$mes][$tipo], true)) {
        $grid[$cid][$mes][$tipo][] = $label_colab;
    }
}

// Execuções sem catalogo_id (registros legados)
$stmt_leg = $conn->prepare(
    "SELECT nome_treinamento,
            DATE_FORMAT(data_treinamento, '%Y-%m') as mes,
            tipo_registro,
            matricula
     FROM seguranca_treinamentos
     WHERE data_treinamento BETWEEN ? AND ?
     AND (catalogo_id IS NULL OR catalogo_id = 0)
     GROUP BY nome_treinamento, mes, tipo_registro
     ORDER BY nome_treinamento, mes"
);
$stmt_leg->bind_param('ss', $data_ini_sql, $data_fim_sql);
$stmt_leg->execute();
$legado_rows = $stmt_leg->get_result()->fetch_all(MYSQLI_ASSOC);

// Colaboradores para filtro
$colaboradores = $conn->query(
    "SELECT matricula, nome_completo, setor FROM usuarios WHERE status_conta = 'Ativo' AND visibilidade != 'fantasma' ORDER BY nome_completo"
)->fetch_all(MYSQLI_ASSOC);

// Anos disponíveis para os selects (intervalo razoável)
$ano_min = (int)date('Y') - 2;
$ano_max = (int)date('Y') + 3;
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Matriz de Treinamentos | Plus Mineral</title>
    <meta name="description" content="Visualização da Matriz de Treinamentos SSO 2025/2026 – Plus Mineral S.A.">
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        :root {
            --ore:#C8A96E; --ore-dk:#A07840; --ore-lt:rgba(200,169,110,0.12);
            --ink:#0D1117; --slate:#1A2233; --steel:#263248; --steel-lt:#2e3d56;
            --mist:#8899AA; --cloud:#CDD5E0; --white:#F0F4F8;
            --border:rgba(200,169,110,0.15);
            --danger:#D94F4F; --danger-bg:rgba(217,79,79,0.10);
            --success:#4CAF50; --success-bg:rgba(76,175,80,0.10);
            --warn:#E0A84F; --warn-bg:rgba(224,168,79,0.10);
            --info:#5B9BD5; --info-bg:rgba(91,155,213,0.10);
        }
        html { scroll-behavior: smooth; }
        body { font-family:'Barlow',sans-serif; background:var(--ink); color:var(--cloud); min-height:100vh; }
        body::before {
            content:''; position:fixed; inset:0;
            background-image:
                repeating-linear-gradient(0deg,transparent,transparent 59px,rgba(255,255,255,0.018) 59px,rgba(255,255,255,0.018) 60px),
                repeating-linear-gradient(90deg,transparent,transparent 59px,rgba(255,255,255,0.018) 59px,rgba(255,255,255,0.018) 60px);
            pointer-events:none; z-index:0;
        }

        /* TOPBAR */
        .topbar { position:sticky; top:0; z-index:100; background:var(--slate); border-bottom:1px solid var(--border); padding:0 1.5rem; height:56px; display:flex; align-items:center; justify-content:space-between; }
        .topbar-brand { display:flex; align-items:center; gap:0.6rem; text-decoration:none; }
        .topbar-brand .sigm { font-family:'Barlow Condensed',sans-serif; font-size:1.5rem; font-weight:700; color:var(--ore); }
        .topbar-brand .divider-v { width:1px; height:22px; background:var(--border); }
        .topbar-brand .module-name { font-family:'Barlow Condensed',sans-serif; font-size:0.72rem; font-weight:600; letter-spacing:0.16em; text-transform:uppercase; color:var(--mist); }
        .topbar-nav { display:flex; align-items:center; gap:0.4rem; }
        .btn-nav {
            display:inline-flex; align-items:center; gap:0.35rem; padding:0.35rem 0.8rem;
            font-family:'Barlow Condensed',sans-serif; font-size:0.8rem; font-weight:600; letter-spacing:0.09em; text-transform:uppercase; text-decoration:none;
            border-radius:4px; border:1px solid transparent; transition:all 0.2s; cursor:pointer; background:transparent; color:var(--cloud);
        }
        .btn-nav:hover { background:var(--ore-lt); border-color:var(--border); color:var(--ore); }
        .btn-nav.primary { background:var(--ore); color:var(--ink); border-color:var(--ore); }
        .btn-nav.primary:hover { background:var(--ore-dk); }

        /* TOOLBAR */
        .toolbar { position:relative; z-index:1; background:var(--slate); border-bottom:1px solid var(--border); padding:0.75rem 1.5rem; display:flex; align-items:center; gap:1rem; flex-wrap:wrap; }
        .toolbar label { font-family:'Barlow Condensed',sans-serif; font-size:0.75rem; font-weight:600; letter-spacing:0.1em; text-transform:uppercase; color:var(--mist); margin-right:0.3rem; }
        .toolbar select { background:var(--steel); color:var(--cloud); border:1px solid var(--border); border-radius:4px; padding:0.35rem 0.75rem; font-family:'Barlow',sans-serif; font-size:0.85rem; cursor:pointer; }
        .toolbar select:focus { outline:none; border-color:var(--ore); }

        /* MAIN */
        main { position:relative; z-index:1; padding:1.5rem; overflow-x:auto; }

        /* LEGENDA */
        .legend { display:flex; align-items:center; gap:1.5rem; margin-bottom:1.25rem; flex-wrap:wrap; }
        .legend-item { display:flex; align-items:center; gap:0.4rem; font-size:0.82rem; color:var(--mist); }
        .legend-dot { width:22px; height:22px; border-radius:4px; display:flex; align-items:center; justify-content:center; font-family:'Barlow Condensed',sans-serif; font-size:0.75rem; font-weight:700; }

        /* CATEGORY BADGES */
        .cat-badge { display:inline-block; padding:0.15rem 0.45rem; border-radius:3px; font-family:'Barlow Condensed',sans-serif; font-size:0.68rem; font-weight:700; letter-spacing:0.06em; }
        .cat-SSO        { background:rgba(200,169,110,0.15); color:var(--ore); }
        .cat-SAUDE      { background:rgba(76,175,80,0.12); color:#4CAF50; }
        .cat-AMBIENTAL  { background:rgba(91,155,213,0.12); color:var(--info); }
        .cat-OPERACIONAL{ background:rgba(224,168,79,0.12); color:var(--warn); }

        /* MATRIZ TABLE */
        .matriz-wrap { overflow-x:auto; border-radius:8px; border:1px solid var(--border); }
        .matriz-table { border-collapse: separate; border-spacing:0; min-width:max-content; background:var(--slate); }

        /* Header rows */
        .matriz-table thead tr.row-title th {
            background:var(--steel); padding:0.7rem 0.8rem;
            font-family:'Barlow Condensed',sans-serif; font-size:0.68rem; font-weight:700; letter-spacing:0.1em; text-transform:uppercase; color:var(--mist);
            border-bottom:1px solid var(--border); white-space:nowrap;
        }
        .matriz-table thead tr.row-months th.month-header {
            background:var(--steel-lt); padding:0.55rem 0.4rem;
            font-family:'Barlow Condensed',sans-serif; font-size:0.72rem; font-weight:700; color:var(--cloud);
            border-bottom:2px solid var(--ore); text-align:center; min-width:56px;
        }
        .matriz-table thead tr.row-months th.month-header.current {
            background:var(--ore-lt); color:var(--ore);
        }
        .col-nr { width:90px; }
        .col-nome { min-width:260px; max-width:320px; }
        .col-carga { width:70px; }
        .col-period { width:120px; }
        .col-alvo { min-width:180px; max-width:240px; }
        .col-tipo { width:50px; text-align:center; }

        /* Body rows */
        .matriz-table tbody tr:nth-child(even) td { background:rgba(255,255,255,0.015); }
        .matriz-table tbody tr:hover td { background:rgba(200,169,110,0.05); }
        .matriz-table td {
            padding:0.65rem 0.8rem; border-bottom:1px solid rgba(255,255,255,0.04);
            font-size:0.84rem; vertical-align:middle;
        }
        .matriz-table td.cell-nome { font-weight:500; color:var(--cloud); }
        .matriz-table td.cell-text { color:var(--mist); font-size:0.78rem; }

        /* CELL ESTADOS */
        .cell-mes { text-align:center; vertical-align:middle; min-width:56px; }
        .cell-chip {
            display:inline-flex; align-items:center; justify-content:center;
            min-width:28px; width:28px; height:28px; border-radius:5px;
            padding:0.15rem 0.2rem;
            font-family:'Barlow Condensed',sans-serif; font-size:0.8rem; font-weight:700;
            cursor:pointer; transition:transform 0.15s; white-space:nowrap;
        }
        .cell-chip:hover { transform:scale(1.2); }
        .cell-chip.counts {
            width:auto; min-width:64px; height:auto; min-height:28px; padding:0.25rem 0.45rem;
            font-size:0.72rem; letter-spacing:0.02em;
        }
        .chip-R  { background:var(--success-bg); color:var(--success); border:1px solid rgba(76,175,80,0.3); }
        .chip-P  { background:var(--info-bg); color:var(--info); border:1px solid rgba(91,155,213,0.3); }
        .chip-PR { background:rgba(200,169,110,0.2); color:var(--ore); border:1px solid var(--border); }
        .chip-empty { background:rgba(255,255,255,0.03); color:rgba(255,255,255,0.12); border:1px solid rgba(255,255,255,0.06); }

        /* Group separator */
        .group-header td { background:var(--steel) !important; padding:0.5rem 0.8rem; }
        .group-label { font-family:'Barlow Condensed',sans-serif; font-size:0.72rem; font-weight:700; letter-spacing:0.14em; text-transform:uppercase; }

        /* Print styles */
        @media print {
            @page {
                size: A4 landscape;
                margin: 8mm;
            }

            html, body {
                background: #ffffff !important;
                color: #111111 !important;
                overflow: visible !important;
            }

            .topbar, .toolbar, .btn-nav, .legend { display:none!important; }
            main {
                padding: 0 !important;
                overflow: visible !important;
                max-width: none !important;
            }

            body, main, .matriz-wrap, .matriz-table, .matriz-table thead, .matriz-table tbody, .matriz-table tr, .matriz-table th, .matriz-table td {
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }

            .matriz-wrap {
                overflow: visible !important;
                border: 1px solid rgba(0,0,0,0.15) !important;
                box-shadow: none !important;
            }

            .matriz-table {
                width: max-content !important;
                min-width: 100% !important;
                font-size: 9px !important;
                border-collapse: separate !important;
                border-spacing: 0 !important;
                background: #ffffff !important;
                color: #111111 !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            .matriz-table thead tr.row-title th,
            .matriz-table thead tr.row-months th.month-header,
            .group-header td {
                background: #f3f1eb !important;
                color: #1f1f1f !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            .matriz-table td,
            .matriz-table th {
                padding: 4px 6px !important;
                font-size: 8.6px !important;
                color: #111111 !important;
                border-color: rgba(0,0,0,0.1) !important;
            }

            .matriz-table td.cell-nome,
            .matriz-table td.cell-text,
            .matriz-table td {
                background: #ffffff !important;
                color: #111111 !important;
            }

            .cell-chip {
                display:inline-flex !important;
                min-width: 70px !important;
                width: auto !important;
                min-height: 24px !important;
                height: auto !important;
                padding: 3px 6px !important;
                font-size: 9px !important;
                line-height: 1.2 !important;
                text-align:center !important;
            }

            .cell-chip.counts {
                min-width: 78px !important;
                width: auto !important;
            }

            .chip-R  { background:#d4edda !important; color:#155724 !important; border:1px solid rgba(21,87,36,0.35) !important; }
            .chip-P  { background:#cce5ff !important; color:#004085 !important; border:1px solid rgba(0,64,133,0.3) !important; }
            .chip-PR { background:#fff3cd !important; color:#856404 !important; border:1px solid rgba(133,100,4,0.35) !important; }
            .chip-empty { background:rgba(0,0,0,0.02) !important; color:rgba(0,0,0,0.35) !important; border:1px solid rgba(0,0,0,0.08) !important; }

            .cat-SSO        { background:rgba(200,169,110,0.18) !important; color:#8a6b2d !important; }
            .cat-SAUDE      { background:rgba(76,175,80,0.12) !important; color:#2d7d32 !important; }
            .cat-AMBIENTAL  { background:rgba(91,155,213,0.12) !important; color:#1d5d9a !important; }
            .cat-OPERACIONAL{ background:rgba(224,168,79,0.12) !important; color:#9a6a12 !important; }
        }
    </style>
</head>
<body>

<!-- TOPBAR -->
<header class="topbar">
    <a href="index.php" class="topbar-brand">
        <span class="sigm">SIGM</span>
        <span class="divider-v"></span>
        <span class="module-name">Matriz · Cronograma SSO</span>
    </a>
    <nav class="topbar-nav">
        <a href="index.php"     class="btn-nav"><i class="bi bi-speedometer2"></i> Dashboard</a>
        <a href="matriz_individual.php" class="btn-nav"><i class="bi bi-person-badge"></i> Matriz Individual</a>
        <a href="treinamentos_previstos.php" class="btn-nav"><i class="bi bi-diagram-3"></i> Previstos p/ GES</a>
        <a href="cadastrar.php" class="btn-nav primary"><i class="bi bi-plus-lg"></i> Registrar</a>
        <a href="exportar.php"  class="btn-nav"><i class="bi bi-download"></i> Exportar</a>
        <button type="button" onclick="window.print()" class="btn-nav"><i class="bi bi-file-earmark-pdf"></i> Gerar PDF</button>
        <a href="../dashboard.php" class="btn-nav"><i class="bi bi-house"></i></a>
    </nav>
</header>

<!-- TOOLBAR -->
<form method="GET" class="toolbar" id="formFiltro">

    <!-- Vigência: início -->
    <div style="display:flex;align-items:center;gap:0.4rem;">
        <label>Vigência</label>
        <select name="mes_ini" onchange="this.form.submit()" title="Mês início">
            <?php for ($m = 1; $m <= 12; $m++): ?>
            <option value="<?= $m ?>" <?= $m === $vig_mes_ini ? 'selected' : '' ?>>
                <?= $nomes_mes[$m - 1] ?>
            </option>
            <?php endfor; ?>
        </select>
        <select name="ano_ini" onchange="this.form.submit()" title="Ano início">
            <?php for ($a = $ano_min; $a <= $ano_max; $a++): ?>
            <option value="<?= $a ?>" <?= $a === $vig_ano_ini ? 'selected' : '' ?>><?= $a ?></option>
            <?php endfor; ?>
        </select>
        <span style="color:var(--mist); padding:0 0.2rem">→</span>
        <select name="mes_fim" onchange="this.form.submit()" title="Mês fim">
            <?php for ($m = 1; $m <= 12; $m++): ?>
            <option value="<?= $m ?>" <?= $m === $vig_mes_fim ? 'selected' : '' ?>>
                <?= $nomes_mes[$m - 1] ?>
            </option>
            <?php endfor; ?>
        </select>
        <select name="ano_fim" onchange="this.form.submit()" title="Ano fim">
            <?php for ($a = $ano_min; $a <= $ano_max; $a++): ?>
            <option value="<?= $a ?>" <?= $a === $vig_ano_fim ? 'selected' : '' ?>><?= $a ?></option>
            <?php endfor; ?>
        </select>
    </div>

    <div style="width:1px;height:24px;background:var(--border);"></div>

    <div>
        <label for="sel_categoria">Categoria</label>
        <select name="categoria" id="sel_categoria" onchange="this.form.submit()">
            <option value="">Todas</option>
            <option value="SSO"        <?= $filtro_categoria==='SSO' ? 'selected' : '' ?>>SSO</option>
            <option value="SAUDE"      <?= $filtro_categoria==='SAUDE' ? 'selected' : '' ?>>Saúde</option>
            <option value="AMBIENTAL"  <?= $filtro_categoria==='AMBIENTAL' ? 'selected' : '' ?>>Ambiental</option>
            <option value="OPERACIONAL"<?= $filtro_categoria==='OPERACIONAL' ? 'selected' : '' ?>>Operacional</option>
        </select>
    </div>
    <div>
        <label for="sel_setor">Setor / GES</label>
        <select name="setor" id="sel_setor" onchange="this.form.submit()">
            <option value="">Todos</option>
            <?php foreach ($setores_grupos as $sg): ?>
                <option value="<?= $sg['id'] ?>" <?= $filtro_setor === (int)$sg['id'] ? 'selected' : '' ?>>
                    GES <?= $sg['ges_numero'] ?> — <?= htmlspecialchars($sg['nome']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div style="width:1px;height:24px;background:var(--border);"></div>
    <div>
        <label for="sel_matricula">Colaborador</label>
        <select name="matricula" id="sel_matricula" onchange="this.form.submit()">
            <option value="">Todos</option>
            <?php foreach ($colaboradores as $c): ?>
                <option value="<?= htmlspecialchars($c['matricula']) ?>" <?= $filtro_matricula===$c['matricula']?'selected':'' ?>>
                    <?= htmlspecialchars($c['nome_completo']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php if ($filtro_categoria || $filtro_matricula || $filtro_setor || $vig_mes_ini !== $vig_mes_cur || $vig_ano_ini !== $vig_ano_cur || $vig_mes_fim !== $vig_mes_cur || $vig_ano_fim !== $vig_ano_cur + 1): ?>
        <a href="matriz.php" class="btn-nav"><i class="bi bi-x-circle"></i> Limpar</a>
    <?php endif; ?>
    <button type="button" onclick="window.print()" class="btn-nav" style="margin-left:auto;"><i class="bi bi-file-earmark-pdf"></i> Gerar PDF</button>
    <span style="color:var(--mist); font-size:0.8rem;">
        <i class="bi bi-calendar-range"></i>
        <?= count($meses) ?> meses &nbsp;|&nbsp; <?= htmlspecialchars($label_vigencia) ?>
    </span>
</form>


<main>
    <!-- LEGENDA -->
    <div class="legend">
        <span class="legend-item">
            <span class="legend-dot chip-R">R</span> Realizado
        </span>
        <span class="legend-item">
            <span class="legend-dot chip-P">P</span> Planejado
        </span>
        <span class="legend-item">
            <span class="legend-dot chip-PR">PR</span> Ambos
        </span>
        <span class="legend-item">
            <span class="legend-dot chip-empty">&nbsp;</span> Sem registro
        </span>
    </div>

    <!-- TÍTULO CABEÇALHO (replicando layout do Excel) -->
    <div style="background:var(--slate); border:1px solid var(--border); border-radius:8px 8px 0 0; padding:1rem 1.25rem; border-bottom:2px solid var(--ore);">
        <div style="font-family:'Barlow Condensed',sans-serif; font-size:0.72rem; font-weight:700; letter-spacing:0.2em; text-transform:uppercase; color:var(--ore);">
            PLUS MINERAL S.A. — MATRIZ DE TREINAMENTO / CONTROLE DE TREINAMENTO
        </div>
        <div style="font-family:'Barlow Condensed',sans-serif; font-size:1.1rem; font-weight:700; color:var(--white); margin-top:0.2rem;">
            Cronograma de Campanhas de SSO &nbsp;|&nbsp;
            <span style="color:var(--mist); font-size:0.85rem; font-weight:400;">Vigência: <?= htmlspecialchars($label_vigencia) ?></span>
        </div>
    </div>

    <!-- MATRIZ GRID -->
    <div class="matriz-wrap" style="border-top:none; border-radius:0 0 8px 8px;">
    <table class="matriz-table" id="tabelaMatriz">
        <thead>
            <tr class="row-title">
                <th class="col-nr">Exigência</th>
                <th class="col-nome">Treinamento / Instrução</th>
                <th class="col-carga">Carga<br>Horária</th>
                <th class="col-period">Periodicidade</th>
                <th class="col-alvo">Público Alvo</th>
                <?php
                $mes_atual = date('Y-m');
                foreach ($meses as $ym => $label):
                ?>
                <th class="month-header col-tipo <?= $ym === $mes_atual ? 'current' : '' ?>">
                    <?= $label ?><br>
                    <span style="font-size:0.62rem; opacity:0.6; font-weight:400;">P&nbsp;·&nbsp;R</span>
                </th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
        <?php
        $cat_atual = '';
        $cat_labels = [
            'SSO' => '⛑ Segurança e Saúde Ocupacional',
            'SAUDE' => '❤️ Programas de Saúde',
            'AMBIENTAL' => '🌱 Meio Ambiente',
            'OPERACIONAL' => '⚙️ Operacional',
        ];

        foreach ($catalogo as $item):
            // Separador de categoria
            if ($item['categoria'] !== $cat_atual):
                $cat_atual = $item['categoria'];
                $n_cols = 5 + count($meses);
        ?>
        <tr class="group-header">
            <td colspan="<?= $n_cols ?>">
                <span class="group-label"><?= htmlspecialchars($cat_labels[$cat_atual] ?? $cat_atual) ?></span>
                <span class="cat-badge cat-<?= $cat_atual ?>" style="margin-left:0.5rem;"><?= $cat_atual ?></span>
            </td>
        </tr>
        <?php
            endif;

            $cid = $item['id'];
        ?>
        <tr>
            <td style="color:var(--ore); font-family:'Barlow Condensed',sans-serif; font-weight:700; font-size:0.82rem; white-space:nowrap;">
                <?= htmlspecialchars($item['codigo_nr']) ?>
            </td>
            <td class="cell-nome" title="<?= htmlspecialchars($item['objetivo'] ?? '') ?>">
                <?= htmlspecialchars($item['nome_treinamento']) ?>
                <?php if ($item['meio_captacao'] === 'Externo'): ?>
                <span style="font-size:0.68rem; color:var(--info); margin-left:0.3rem;"><i class="bi bi-building"></i> Externo</span>
                <?php endif; ?>
            </td>
            <td class="cell-text"><?= htmlspecialchars(formatarCargaHoraria($item['carga_horaria'] ?? null)) ?></td>
            <td class="cell-text" style="max-width:120px;">
                <span title="<?= htmlspecialchars($item['periodicidade'] ?? '') ?>" style="display:block; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:110px;">
                    <?= htmlspecialchars($item['periodicidade'] ?? '—') ?>
                </span>
            </td>
            <td class="cell-text" style="max-width:180px;">
                <span title="<?= htmlspecialchars($item['publico_alvo'] ?? '') ?>" style="display:block; overflow:hidden; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical;">
                    <?= htmlspecialchars(mb_substr($item['publico_alvo'] ?? '—', 0, 80)) ?><?= strlen($item['publico_alvo'] ?? '') > 80 ? '…' : '' ?>
                </span>
            </td>
            <?php foreach ($meses as $ym => $label):
                $tipos = $grid[$cid][$ym] ?? [];
                $qtdeP = isset($tipos['P']) ? count($tipos['P']) : 0;
                $qtdeR = isset($tipos['R']) ? count($tipos['R']) : 0;

                $colabsP = isset($tipos['P']) ? implode("\n• ", $tipos['P']) : '';
                $colabsR = isset($tipos['R']) ? implode("\n• ", $tipos['R']) : '';

                if ($qtdeR > 0 && $qtdeP > 0) {
                    $cls = 'chip-PR';
                    $txt = 'P(' . $qtdeP . ')/R(' . $qtdeR . ')';
                    $title = "Planejado (" . $qtdeP . "):\n• " . $colabsP . "\n\nRealizado (" . $qtdeR . "):\n• " . $colabsR;
                }
                elseif ($qtdeR > 0) {
                    $cls = 'chip-R';
                    $txt = 'P(0)/R(' . $qtdeR . ')';
                    $title = "Planejado (0):\n• Nenhum\n\nRealizado (" . $qtdeR . "):\n• " . $colabsR;
                }
                elseif ($qtdeP > 0) {
                    $cls = 'chip-P';
                    $txt = 'P(' . $qtdeP . ')/R(0)';
                    $title = "Planejado (" . $qtdeP . "):\n• " . $colabsP . "\n\nRealizado (0):\n• Nenhum";
                }
                else {
                    $cls = 'chip-empty';
                    $txt = 'P(0)/R(0)';
                    $title = 'Sem registro';
                }
            ?>
            <td class="cell-mes">
                <a href="cadastrar.php?catalogo_id=<?= $cid ?>&mes=<?= $ym ?>"
                   class="cell-chip <?= $cls ?> <?= ($qtdeP > 0 || $qtdeR > 0) ? 'counts' : '' ?>"
                   title="<?= htmlspecialchars($title) ?> — <?= $label ?>">
                    <?= $txt ?>
                </a>
            </td>
            <?php endforeach; ?>
        </tr>
        <?php endforeach; ?>

        <?php if (empty($catalogo)): ?>
        <tr><td colspan="<?= 5 + count($meses) ?>" style="text-align:center; padding:3rem; color:var(--mist);">
            Nenhum treinamento encontrado. <a href="../sql/matriz_treinamentos.sql" style="color:var(--ore)">Execute o SQL de criação.</a>
        </td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>

    <?php if (!empty($legado_rows)): ?>
    <!-- Registros legados -->
    <div style="margin-top:2rem;">
        <div style="font-family:'Barlow Condensed',sans-serif; font-size:0.8rem; font-weight:600; letter-spacing:0.1em; text-transform:uppercase; color:var(--mist); margin-bottom:0.75rem;">
            <i class="bi bi-archive"></i>&nbsp; Registros sem vínculo ao catálogo atual
        </div>
        <div style="overflow-x:auto; border-radius:6px; border:1px solid var(--border);">
        <table style="width:100%; border-collapse:collapse; font-size:0.83rem;">
            <thead>
            <tr style="background:var(--steel);">
                <th style="padding:0.6rem 1rem; text-align:left; color:var(--mist); font-family:'Barlow Condensed',sans-serif; font-size:0.7rem; letter-spacing:0.1em; text-transform:uppercase;">Treinamento</th>
                <?php foreach ($meses as $ym => $label): ?>
                <th style="padding:0.5rem 0.4rem; text-align:center; color:var(--mist); font-size:0.72rem;"><?= $label ?></th>
                <?php endforeach; ?>
            </tr>
            </thead>
            <tbody>
            <?php
            // Agrupar legado por nome_treinamento
            $legado_by_nome = [];
            foreach ($legado_rows as $lr) {
                $legado_by_nome[$lr['nome_treinamento']][$lr['mes']][$lr['tipo_registro']] = true;
            }
            foreach ($legado_by_nome as $nome => $meses_data):
            ?>
            <tr style="border-bottom:1px solid rgba(255,255,255,0.04);">
                <td style="padding:0.6rem 1rem; color:var(--cloud);"><?= htmlspecialchars($nome) ?></td>
                <?php foreach ($meses as $ym => $label):
                    $tipos = $meses_data[$ym] ?? [];
                    $hasP = isset($tipos['P']); $hasR = isset($tipos['R']);
                    if ($hasR && $hasP) { $cls='chip-PR'; $txt='PR'; }
                    elseif ($hasR)      { $cls='chip-R';  $txt='R'; }
                    elseif ($hasP)      { $cls='chip-P';  $txt='P'; }
                    else                { $cls='chip-empty'; $txt='·'; }
                ?>
                <td style="text-align:center;">
                    <span class="cell-chip <?= $cls ?>"><?= $txt ?></span>
                </td>
                <?php endforeach; ?>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
    <?php endif; ?>

</main>
</body>
</html>
