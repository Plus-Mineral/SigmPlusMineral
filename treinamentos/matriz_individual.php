<?php
/**
 * SIGM — Módulo Matriz de Treinamentos
 * Visualização e Impressão da Matriz Individual do Funcionário
 */
require_once('../auth.php');
checkPageAccess($acesso_treinamentos);
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/matriz_helpers.php');
garantirMatrizTreinamentos($conn);

$selected_matricula = isset($_GET['matricula']) ? trim($_GET['matricula']) : '';

// ── Colaboradores para o select ──
$colaboradores = $conn->query(
    "SELECT matricula, nome_completo, setor, funcao 
     FROM usuarios 
     WHERE status_conta = 'Ativo' AND visibilidade != 'fantasma' 
     ORDER BY nome_completo"
)->fetch_all(MYSQLI_ASSOC);

// Detalhes do colaborador selecionado
$colaborador = null;
if (!empty($selected_matricula)) {
    $stmt = $conn->prepare("SELECT matricula, nome_completo, setor, funcao, data_contratacao FROM usuarios WHERE matricula = ? LIMIT 1");
    $stmt->bind_param('s', $selected_matricula);
    $stmt->execute();
    $colaborador = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$catalogo = [];
$historico = [];
$kpis = [
    'total' => 0,
    'realizados' => 0,
    'planejados' => 0,
    'vencidos' => 0,
    'pendentes' => 0,
    'conformidade' => 0
];

if ($colaborador) {
    $conn->query(
        "UPDATE seguranca_treinamentos st
         INNER JOIN matriz_treinamentos_catalogo mtc ON mtc.id = st.catalogo_id
         SET st.data_vencimento = DATE_ADD(st.data_treinamento, INTERVAL mtc.validade_anos YEAR)
         WHERE st.matricula = '" . $conn->real_escape_string($selected_matricula) . "'
           AND st.tipo_registro = 'R'
           AND st.data_treinamento IS NOT NULL
           AND mtc.validade_anos < 99
           AND mtc.ativo = 1"
    );

    // ── Obter GES do colaborador (pode estar em múltiplos grupos) ──
    $stmt_ges = $conn->prepare("SELECT DISTINCT grupo_id FROM colaborador_grupo WHERE colaborador_id = (SELECT id FROM usuarios WHERE matricula = ?) LIMIT 10");
    $stmt_ges->bind_param('s', $selected_matricula);
    $stmt_ges->execute();
    $ges_result = $stmt_ges->get_result();
    $colaborador_ges = [];
    while ($row = $ges_result->fetch_assoc()) {
        $colaborador_ges[] = (int)$row['grupo_id'];
    }
    $stmt_ges->close();

    // Include required courses and every course with records, even if inactive in the catalog.
    if (!empty($colaborador_ges)) {
        $ges_placeholders = implode(',', $colaborador_ges);
        $stmt_catalogo = $conn->prepare(
            "SELECT DISTINCT mtc.*
             FROM matriz_treinamentos_catalogo mtc
             WHERE (
                 (mtc.ativo = 1 AND mtc.id IN (
                     SELECT catalogo_id FROM matriz_treinamentos_ges WHERE ges_id IN ($ges_placeholders)
                 ))
                 OR EXISTS (
                     SELECT 1 FROM seguranca_treinamentos st
                     WHERE st.matricula = ? AND st.catalogo_id = mtc.id
                 )
             )
             ORDER BY mtc.categoria, mtc.codigo_nr, mtc.nome_treinamento"
        );
        $stmt_catalogo->bind_param('s', $selected_matricula);
    } else {
        $stmt_catalogo = $conn->prepare(
            "SELECT DISTINCT mtc.*
             FROM matriz_treinamentos_catalogo mtc
             WHERE mtc.ativo = 1 OR EXISTS (
                 SELECT 1 FROM seguranca_treinamentos st
                 WHERE st.matricula = ? AND st.catalogo_id = mtc.id
             )
             ORDER BY mtc.categoria, mtc.codigo_nr, mtc.nome_treinamento"
        );
        $stmt_catalogo->bind_param('s', $selected_matricula);
    }
    $stmt_catalogo->execute();
    $catalogo = $stmt_catalogo->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_catalogo->close();
    $kpis['total'] = count($catalogo);

    // Load the employee's complete record history so expired and upcoming courses are visible.
    $data_vencimento_sql = expressaoDataVencimentoTreinamento('st', 'mtc_venc');
    $stmt = $conn->prepare(
        "SELECT st.*, {$data_vencimento_sql} AS data_vencimento_calculada
         FROM seguranca_treinamentos st
         LEFT JOIN matriz_treinamentos_catalogo mtc_venc ON mtc_venc.id = st.catalogo_id
         WHERE st.matricula = ? AND st.tipo_registro IN ('R', 'P')
         ORDER BY st.data_treinamento DESC, st.id DESC"
    );
    $stmt->bind_param('s', $selected_matricula);
    $stmt->execute();
    $execucoes_raw = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    foreach ($execucoes_raw as &$execucao) {
        $execucao['data_vencimento'] = $execucao['data_vencimento_calculada'];
        unset($execucao['data_vencimento_calculada']);
    }
    unset($execucao);

    $catalogoPorNome = [];
    foreach ($catalogo as $item) {
        $catalogoPorNome[strtolower(trim((string)$item['nome_treinamento']))] = (string)$item['id'];
    }

    // Index records by catalog ID, matching legacy records by name when possible.
    foreach ($execucoes_raw as $e) {
        $catalogoId = (int)($e['catalogo_id'] ?? 0);
        $nomeTreinamento = trim((string)$e['nome_treinamento']);
        $nomeNormalizado = strtolower($nomeTreinamento);
        $cid = $catalogoId > 0
            ? (string)$catalogoId
            : ($catalogoPorNome[$nomeNormalizado] ?? 'legacy:' . $nomeNormalizado);
        $tipo = $e['tipo_registro'] ?? 'R';

        if (strncmp($cid, 'legacy:', 7) === 0 && !isset($historico[$cid])) {
            $catalogo[] = [
                'id' => $cid,
                'codigo_nr' => '—',
                'nome_treinamento' => $nomeTreinamento,
                'categoria' => 'SSO',
                'carga_horaria' => $e['carga_horaria'] ?? null,
                'periodicidade' => null,
            ];
            $kpis['total']++;
        }

        if (!isset($historico[$cid])) {
            $historico[$cid] = [];
        }
        $historico[$cid][$tipo][] = $e;
    }

    // Calcular os KPIs Individuais
    foreach ($catalogo as $item) {
        $cid = $item['id'];
        $hasR = isset($historico[$cid]['R']) && count($historico[$cid]['R']) > 0;
        $hasP = isset($historico[$cid]['P']) && count($historico[$cid]['P']) > 0;

        if ($hasR) {
            // Pegar o mais recente realizado
            $ultimo_r = $historico[$cid]['R'][0];
            $data_venc = $ultimo_r['data_vencimento'];
            if (!empty($data_venc) && $data_venc < date('Y-m-d')) {
                $kpis['vencidos']++;
            } else {
                $kpis['realizados']++;
            }
        } elseif ($hasP) {
            $kpis['planejados']++;
        } else {
            $kpis['pendentes']++;
        }
    }

    $kpis['conformidade'] = $kpis['total'] > 0 
        ? round(($kpis['realizados'] / $kpis['total']) * 100) 
        : 0;
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Matriz Individual | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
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

        /* ── MAIN CONTENT ── */
        main { position: relative; z-index: 1; padding: 2rem; max-width: 1200px; margin: 0 auto; }

        /* ── FILTER HEADER ── */
        .filter-panel {
            background: var(--slate); border: 1px solid var(--border); border-radius: 10px;
            padding: 1.5rem; margin-bottom: 2rem; display: flex; flex-direction: column; gap: 1rem;
        }
        .filter-row { display: flex; align-items: center; gap: 1rem; flex-wrap: wrap; }
        .filter-row label { font-family: 'Barlow Condensed', sans-serif; font-size: 0.85rem; font-weight: 600; text-transform: uppercase; color: var(--mist); }
        .filter-select {
            flex: 1; min-width: 280px; background: var(--steel); color: var(--cloud);
            border: 1px solid var(--border); border-radius: 6px; padding: 0.5rem 1rem;
            font-family: 'Barlow', sans-serif; font-size: 0.95rem; cursor: pointer;
        }
        .filter-select:focus { outline: none; border-color: var(--ore); }

        /* ── EMPLOYEE INFO CARD ── */
        .employee-card {
            background: linear-gradient(135deg, var(--slate) 0%, #162030 100%);
            border: 1px solid var(--border); border-radius: 10px; padding: 1.5rem;
            margin-bottom: 2rem; display: flex; justify-content: space-between; align-items: center;
            flex-wrap: wrap; gap: 1.5rem;
        }
        .emp-details { display: flex; align-items: center; gap: 1.25rem; }
        .emp-avatar {
            width: 60px; height: 60px; border-radius: 50%; background: var(--ore-lt);
            border: 2px solid var(--ore); display: flex; align-items: center; justify-content: center;
            font-size: 1.8rem; color: var(--ore);
        }
        .emp-avatar-link { text-decoration: none; transition: transform 0.2s, background 0.2s; flex-shrink: 0; }
        .emp-avatar-link:hover { transform: scale(1.06); background: var(--ore); color: var(--ink); }
        .emp-avatar-link:focus-visible { outline: 3px solid var(--white); outline-offset: 3px; }
        .emp-meta h2 { font-family: 'Barlow Condensed', sans-serif; font-size: 1.5rem; font-weight: 700; color: var(--white); }
        .emp-meta p { font-size: 0.88rem; color: var(--mist); margin-top: 0.2rem; }
        .emp-meta span { color: var(--ore); font-weight: 500; }

        /* ── STATS RING ── */
        .progress-block { display: flex; align-items: center; gap: 1rem; }
        .progress-ring { position: relative; width: 64px; height: 64px; }
        .progress-ring svg { transform: rotate(-90deg); }
        .progress-ring .ring-bg { fill: none; stroke: rgba(255,255,255,0.06); stroke-width: 6; }
        .progress-ring .ring-fg { fill: none; stroke: var(--success); stroke-width: 6; stroke-linecap: round; }
        .progress-ring .ring-text {
            position: absolute; inset: 0; display: flex; align-items: center; justify-content: center;
            font-family: 'Barlow Condensed', sans-serif; font-size: 0.95rem; font-weight: 700; color: var(--white);
        }

        /* ── SUMMARY STATS ── */
        .summary-stats { display: flex; gap: 1rem; flex-wrap: wrap; }
        .stat-box {
            background: var(--steel); border: 1px solid rgba(255, 255, 255, 0.04);
            border-radius: 8px; padding: 0.75rem 1.2rem; text-align: center; min-width: 90px;
        }
        .stat-box .num { font-family: 'Barlow Condensed', sans-serif; font-size: 1.4rem; font-weight: 700; color: var(--white); }
        .stat-box .label { font-size: 0.65rem; font-weight: 600; text-transform: uppercase; color: var(--mist); margin-top: 0.2rem; }

        /* ── TABLE SYSTEM ── */
        .panel {
            background: var(--slate); border: 1px solid var(--border); border-radius: 10px; overflow: hidden;
            margin-bottom: 2rem;
        }
        .panel-header { padding: 1rem 1.4rem; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; }
        .panel-title { font-family: 'Barlow Condensed', sans-serif; font-size: 1rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: var(--ore); }
        .data-table { width: 100%; border-collapse: collapse; font-size: 0.88rem; }
        .data-table th {
            padding: 0.8rem 1.2rem; text-align: left;
            font-family: 'Barlow Condensed', sans-serif; font-size: 0.72rem; font-weight: 700;
            letter-spacing: 0.12em; text-transform: uppercase; color: var(--mist);
            border-bottom: 1px solid var(--border); background: var(--steel);
        }
        .data-table td { padding: 0.8rem 1.2rem; border-bottom: 1px solid rgba(255,255,255,0.04); vertical-align: middle; }
        .data-table tr:hover td { background: rgba(200,169,110,0.03); }

        /* BADGES */
        .badge {
            display: inline-flex; align-items: center; gap: 0.3rem;
            padding: 0.25rem 0.6rem; border-radius: 4px;
            font-family: 'Barlow Condensed', sans-serif; font-size: 0.75rem; font-weight: 600; letter-spacing: 0.08em;
        }
        .badge-realizado { background: var(--success-bg); color: var(--success); border: 1px solid rgba(76,175,80,0.2); }
        .badge-planejado { background: var(--info-bg); color: var(--info); border: 1px solid rgba(91,155,213,0.2); }
        .badge-vencendo  { background: var(--warn-bg); color: var(--warn); border: 1px solid rgba(224,168,79,0.2); }
        .badge-vencido   { background: var(--danger-bg); color: var(--danger); border: 1px solid rgba(217,79,79,0.2); }
        .badge-pendente  { background: rgba(255,255,255,0.04); color: var(--mist); border: 1px solid rgba(255,255,255,0.06); }

        .cat-badge { display: inline-block; padding: 0.15rem 0.45rem; border-radius: 3px; font-family: 'Barlow Condensed', sans-serif; font-size: 0.65rem; font-weight: 700; letter-spacing: 0.06em; }
        .cat-SSO        { background: rgba(200,169,110,0.15); color: var(--ore); }
        .cat-SAUDE      { background: rgba(76,175,80,0.12); color: #4CAF50; }
        .cat-AMBIENTAL  { background: rgba(91,155,213,0.12); color: var(--info); }
        .cat-OPERACIONAL{ background: rgba(224,168,79,0.12); color: var(--warn); }

        /* ── PRINT ── */
        @media print {
            .topbar, .filter-panel, .btn-nav, button { display: none !important; }
            body { background: white !important; color: black !important; padding: 0; }
            body::before { display: none; }
            main { padding: 0; max-width: 100%; }
            .employee-card { background: white !important; border: 1px solid #ddd !important; color: black !important; padding: 1rem; }
            .emp-avatar { background: #f0f0f0 !important; border-color: #333 !important; color: #333 !important; }
            .emp-meta h2 { color: black !important; }
            .emp-meta span { color: black !important; }
            .progress-ring .ring-bg { stroke: #eee !important; }
            .progress-ring .ring-fg { stroke: #28a745 !important; }
            .progress-ring .ring-text { color: black !important; }
            .stat-box { background: #f5f5f5 !important; border: 1px solid #ddd !important; color: black !important; }
            .stat-box .num { color: black !important; }
            .panel { background: white !important; border: 1px solid #ccc !important; }
            .panel-header { border-bottom: 1px solid #ccc !important; }
            .panel-title { color: black !important; }
            .data-table th { background: #f0f0f0 !important; color: #333 !important; border-bottom: 1px solid #ccc !important; }
            .data-table td { border-bottom: 1px solid #eee !important; color: #333 !important; }
            .badge-realizado { background: #d4edda !important; color: #155724 !important; border: 1px solid #c3e6cb !important; }
            .badge-planejado { background: #cce5ff !important; color: #004085 !important; border: 1px solid #b8daff !important; }
            .badge-vencendo  { background: #fff3cd !important; color: #856404 !important; border: 1px solid #ffeeba !important; }
            .badge-vencido   { background: #f8d7da !important; color: #721c24 !important; border: 1px solid #f5c6cb !important; }
            .badge-pendente  { background: #f0f0f0 !important; color: #666 !important; border: 1px solid #ddd !important; }
            .cat-SSO { background: #eee !important; color: #333 !important; border: 1px solid #ccc !important; }
            .cat-SAUDE { background: #eee !important; color: #333 !important; border: 1px solid #ccc !important; }
            .cat-AMBIENTAL { background: #eee !important; color: #333 !important; border: 1px solid #ccc !important; }
            .cat-OPERACIONAL { background: #eee !important; color: #333 !important; border: 1px solid #ccc !important; }
        }
    </style>
</head>
<body>

<!-- TOPBAR -->
<header class="topbar">
    <a href="index.php" class="topbar-brand">
        <span class="sigm">SIGM</span>
        <span class="divider-v"></span>
        <span class="module-name">Ficha Individual de Treinamento</span>
    </a>
    <nav class="topbar-nav">
        <a href="index.php"       class="btn-nav"><i class="bi bi-speedometer2"></i> Dashboard</a>
        <a href="matriz.php"      class="btn-nav"><i class="bi bi-grid-3x3-gap"></i> Matriz Geral</a>
        <a href="treinamentos_previstos.php" class="btn-nav"><i class="bi bi-diagram-3"></i> Previstos p/ GES</a>
        <a href="cadastrar.php"   class="btn-nav primary"><i class="bi bi-plus-lg"></i> Registrar</a>
        <?php if ($colaborador): ?>
            <button onclick="window.print()" class="btn-nav"><i class="bi bi-printer"></i> Imprimir Ficha</button>
        <?php endif; ?>
        <a href="../dashboard.php" class="btn-nav"><i class="bi bi-house"></i></a>
    </nav>
</header>

<main>

    <!-- FORM SELEÇÃO -->
    <div class="filter-panel">
        <form method="GET" class="filter-row">
            <div style="display:flex;align-items:center;gap:0.4rem;">
                <label for="matricula">Funcionário:</label>
                <select name="matricula" id="matricula" class="filter-select" style="flex:none;min-width:260px;" onchange="this.form.submit()">
                    <option value="">-- Escolha um colaborador --</option>
                    <?php foreach ($colaboradores as $c): ?>
                        <option value="<?= htmlspecialchars($c['matricula']) ?>" <?= $selected_matricula === $c['matricula'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($c['nome_completo']) ?> (<?= htmlspecialchars($c['funcao'] ?? 'Sem Função') ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <span style="color:var(--mist);font-size:.82rem;">Exibindo todos os períodos</span>
        </form>
    </div>

    <?php if (!$colaborador): ?>
        <div class="panel" style="padding: 3rem; text-align: center;">
            <i class="bi bi-person-bounding-box" style="font-size: 3.5rem; color: var(--ore); opacity: 0.7; display: block; margin-bottom: 1rem;"></i>
            <h3 style="font-family: 'Barlow Condensed', sans-serif; font-size: 1.4rem; color: var(--white);">Nenhum colaborador selecionado</h3>
            <p style="color: var(--mist); margin-top: 0.5rem; font-size: 0.95rem;">Por favor, selecione um funcionário no dropdown acima para visualizar sua matriz individual e ficha de conformidade.</p>
        </div>
    <?php else: ?>

        <!-- CARD DE PERFIL -->
        <div class="employee-card">
            <div class="emp-details">
                <a class="emp-avatar emp-avatar-link"
                   href="gerar_credencial.php?matricula=<?= rawurlencode((string) $colaborador['matricula']) ?>"
                   target="_blank" rel="noopener"
                   aria-label="Gerar credencial de <?= htmlspecialchars($colaborador['nome_completo'], ENT_QUOTES, 'UTF-8') ?>"
                   title="Gerar credencial individual">
                    <i class="bi bi-person-fill"></i>
                </a>
                <div class="emp-meta">
                    <h2><?= htmlspecialchars($colaborador['nome_completo']) ?></h2>
                    <p>Função: <span><?= htmlspecialchars($colaborador['funcao'] ?? '—') ?></span> &nbsp;|&nbsp; Setor: <span><?= htmlspecialchars($colaborador['setor'] ?? '—') ?></span></p>
                    <p>Matrícula: <span><?= htmlspecialchars($colaborador['matricula']) ?></span> &nbsp;|&nbsp; Admissão: <span><?= !empty($colaborador['data_contratacao']) ? date('d/m/Y', strtotime($colaborador['data_contratacao'])) : '—' ?></span></p>
                </div>
            </div>

            <div class="progress-block">
                <!-- Ring -->
                <?php
                    $circumference = 2 * M_PI * 26; // raio = 26
                    $offset = $circumference - ($kpis['conformidade'] / 100) * $circumference;
                ?>
                <div class="progress-ring">
                    <svg viewBox="0 0 60 60" width="64" height="64">
                        <circle class="ring-bg" cx="30" cy="30" r="26"/>
                        <circle class="ring-fg" cx="30" cy="30" r="26"
                            stroke-dasharray="<?= $circumference ?>"
                            stroke-dashoffset="<?= $offset ?>"/>
                    </svg>
                    <div class="ring-text"><?= $kpis['conformidade'] ?>%</div>
                </div>

                <!-- Stats -->
                <div class="summary-stats">
                    <div class="stat-box">
                        <div class="num"><?= $kpis['total'] ?></div>
                        <div class="label">Exigidos</div>
                    </div>
                    <div class="stat-box">
                        <div class="num" style="color: var(--success);"><?= $kpis['realizados'] ?></div>
                        <div class="label">Válidos</div>
                    </div>
                    <div class="stat-box">
                        <div class="num" style="color: var(--info);"><?= $kpis['planejados'] ?></div>
                        <div class="label">Planejados</div>
                    </div>
                    <div class="stat-box">
                        <div class="num" style="color: var(--danger);"><?= $kpis['vencidos'] ?></div>
                        <div class="label">Vencidos</div>
                    </div>
                    <div class="stat-box">
                        <div class="num" style="color: var(--mist);"><?= $kpis['pendentes'] ?></div>
                        <div class="label">Pendente</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TABELA DE TREINAMENTOS -->
        <div class="panel">
            <div class="panel-header">
                <span class="panel-title"><i class="bi bi-check2-square"></i>&nbsp; Matriz de Conformidade e Exigências</span>
            </div>
            <div style="overflow-x: auto;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Código/NR</th>
                            <th>Treinamento</th>
                            <th>Categoria</th>
                            <th>Carga Horária</th>
                            <th>Periodicidade</th>
                            <th>Última Realização</th>
                            <th>Validade</th>
                            <th>Data Planejada</th>
                            <th style="text-align: center;">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($catalogo as $item): 
                            $cid = $item['id'];
                            $hasR = isset($historico[$cid]['R']) && count($historico[$cid]['R']) > 0;
                            $hasP = isset($historico[$cid]['P']) && count($historico[$cid]['P']) > 0;

                            $ultimo_realizado = $hasR ? $historico[$cid]['R'][0] : null;
                            $ultimo_planejado = $hasP ? $historico[$cid]['P'][0] : null;

                            // Determinar Status
                            if ($ultimo_realizado) {
                                $data_venc = $ultimo_realizado['data_vencimento'];
                                if (!empty($data_venc) && $data_venc < date('Y-m-d')) {
                                    $status_cls = 'badge-vencido';
                                    $status_lbl = 'VENCIDO';
                                } elseif (!empty($data_venc) && $data_venc <= date('Y-m-d', strtotime('+30 days'))) {
                                    $status_cls = 'badge-vencendo';
                                    $status_lbl = 'VENCENDO';
                                } else {
                                    $status_cls = 'badge-realizado';
                                    $status_lbl = 'VALIDADO';
                                }
                                $ultima_data = date('d/m/Y', strtotime($ultimo_realizado['data_treinamento']));
                                $validade_data = !empty($data_venc) ? date('d/m/Y', strtotime($data_venc)) : 'Sem vencimento';
                            } elseif ($ultimo_planejado) {
                                $status_cls = 'badge-planejado';
                                $status_lbl = 'PLANEJADO';
                                $ultima_data = '—';
                                $validade_data = '—';
                            } else {
                                $status_cls = 'badge-pendente';
                                $status_lbl = 'PENDENTE';
                                $ultima_data = '—';
                                $validade_data = '—';
                            }
                            $data_planejada = !empty($ultimo_planejado['data_treinamento'])
                                ? date('d/m/Y', strtotime($ultimo_planejado['data_treinamento']))
                                : '—';
                        ?>
                            <tr>
                                <td style="color: var(--ore); font-family: 'Barlow Condensed', sans-serif; font-weight: 700;"><?= htmlspecialchars($item['codigo_nr']) ?></td>
                                <td>
                                    <strong><?= htmlspecialchars($item['nome_treinamento']) ?></strong>
                                    <?php if (!empty($ultimo_realizado['local_treinamento'])): ?>
                                        <br><small style="color: var(--mist);"><i class="bi bi-geo-alt"></i> <?= htmlspecialchars($ultimo_realizado['local_treinamento']) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><span class="cat-badge cat-<?= $item['categoria'] ?>"><?= $item['categoria'] ?></span></td>
                                <td><?= htmlspecialchars(formatarCargaHoraria($item['carga_horaria'] ?? null)) ?></td>
                                <td><?= htmlspecialchars($item['periodicidade'] ?? '—') ?></td>
                                <td><?= $ultima_data ?></td>
                                <td><?= $validade_data ?></td>
                                <td><?= $data_planejada ?></td>
                                <td style="text-align: center;"><span class="badge <?= $status_cls ?>"><?= $status_lbl ?></span></td>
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
