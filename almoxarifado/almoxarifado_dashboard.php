<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

// 1. Total de Itens em Estoque (Soma física de todas as unidades)
$res_total = $conn->query("SELECT SUM(quantidade) as total FROM almoxarifado_estoque");
$total_itens = $res_total->fetch_assoc()['total'] ?? 0;

// 2. Alerta de Estoque Crítico (Ignora descontinuados)
$sql_baixo = "SELECT COUNT(DISTINCT e.produto_id) as baixo 
              FROM almoxarifado_estoque e 
              JOIN almoxarifado_produtos p ON e.produto_id = p.id 
              WHERE e.quantidade <= p.estoque_minimo 
              AND p.status_produto = 'ativo'"; 
$itens_baixos = $conn->query($sql_baixo)->fetch_assoc()['baixo'] ?? 0;

// 3. Movimentações do Dia (Entregas realizadas hoje)
$hoje = date('Y-m-d');
$stmt_hoje = $conn->prepare("SELECT COUNT(*) as saidas FROM almoxarifado_movimentacao WHERE tipo = 'Saida' AND DATE(data_movimento) = ?");
$stmt_hoje->bind_param("s", $hoje);
$stmt_hoje->execute();
$saidas_hoje = $stmt_hoje->get_result()->fetch_assoc()['saidas'] ?? 0;

// SQL REFATORADO: Trazendo cada variação individual com seu respectivo setor
$sql = "SELECT 
            e.id as estoque_id, 
            p.id as prod_id, 
            p.codigo_produto, 
            p.codigo_patrimonio, 
            p.nome, 
            p.local_setor, 
            p.estoque_minimo, 
            p.status_produto,
            e.codigo_ca,
            e.tamanho,
            e.quantidade
        FROM almoxarifado_produtos p
        INNER JOIN almoxarifado_estoque e ON p.id = e.produto_id
        WHERE p.status_produto = 'ativo'
        ORDER BY p.local_setor ASC, p.nome ASC, e.tamanho ASC";

$res = $conn->query($sql);

// Inicializamos os setores alvo para a separação
$setores = [
    'Almoxarifado' => [],
    'Segurança do Trabalho' => [],
    'Ferramentas' => []
];

while($row = $res->fetch_assoc()) {
    $setor = $row['local_setor'];
    
    // Identifica a CATEGORIA (Ex: "Luva", "Bota") para agrupamento visual na tabela
    $nomeLimpo = trim($row['nome']);
    $categoria = explode(' ', $nomeLimpo)[0]; 
    $row['categoria_agrupadora'] = mb_convert_case($categoria, MB_CASE_TITLE, "UTF-8");

    // Organiza o item no seu respectivo setor para alimentar as Abas (Tabs)
    if (isset($setores[$setor])) {
        $setores[$setor][] = $row;
    } else {
        // Caso o setor no banco seja diferente dos 3 principais, cai no Almoxarifado por padrão
        $setores['Almoxarifado'][] = $row;
    }
}
// Alerta Geral de Assinaturas Pendentes (Visão do DP/Master)
$exibir_alerta_assinaturas_geral = false;
$lista_pendencias_geral = [];

if ($is_dp || $is_almoxarifado) {
    $sql_geral = "SELECT 
                u.nome_completo, 
                u.matricula,
                COUNT(m.id) as total_pendente
              FROM usuarios u
              INNER JOIN almoxarifado_movimentacao m 
                ON u.matricula COLLATE utf8mb4_unicode_ci = m.usuario_matricula COLLATE utf8mb4_unicode_ci
              WHERE m.status_assinatura = 'pendente'
              AND u.status_conta = 'Ativo'
              GROUP BY u.matricula, u.nome_completo
              ORDER BY total_pendente DESC";
                  
    $res_geral = $conn->query($sql_geral);
    if($res_geral && $res_geral->num_rows > 0) {
        $exibir_alerta_assinaturas_geral = true;
        while($row = $res_geral->fetch_assoc()) {
            $lista_pendencias_geral[] = $row;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Almoxarifado | Dashboard Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/signature_pad@4.0.0/dist/signature_pad.umd.min.js"></script>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --ore:       #C8A96E;
            --ore-dk:    #A07840;
            --ore-lt:    rgba(200, 169, 110, 0.12);
            --ink:       #0D1117;
            --slate:     #1A2233;
            --steel:     #263248;
            --steel-lt:  #2e3d56;
            --mist:      #8899AA;
            --cloud:     #CDD5E0;
            --white:     #F0F4F8;
            --danger:    #D94F4F;
            --danger-bg: rgba(217, 79, 79, 0.10);
            --success:   #4e9e6e;
            --success-bg: rgba(78, 158, 110, 0.10);
            --warn:      #c8913e;
            --warn-bg:   rgba(200, 145, 62, 0.12);
            --border:    rgba(200, 169, 110, 0.15);
            --border-soft: rgba(255,255,255,0.05);
        }

        html { scroll-behavior: smooth; }

        body {
            font-family: 'Barlow', sans-serif;
            background-color: var(--ink);
            color: var(--cloud);
            min-height: 100vh;
        }

        /* Grid background */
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

        /* ---- TOPBAR ---- */
        .topbar {
            position: sticky;
            top: 0;
            z-index: 100;
            background: var(--slate);
            border-bottom: 1px solid var(--border);
            padding: 0 2rem;
            height: 60px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            backdrop-filter: blur(8px);
        }

        .topbar-brand {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .topbar-brand .sigm {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 1.6rem;
            font-weight: 700;
            color: var(--ore);
            letter-spacing: -0.01em;
            line-height: 1;
        }

        .topbar-brand .divider-v {
            width: 1px;
            height: 24px;
            background: var(--border);
        }

        .topbar-brand .module-name {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 0.8rem;
            font-weight: 600;
            letter-spacing: 0.18em;
            text-transform: uppercase;
            color: var(--mist);
        }

        .topbar-nav {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .btn-nav {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.4rem 0.9rem;
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 0.82rem;
            font-weight: 600;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            text-decoration: none;
            border-radius: 4px;
            border: 1px solid transparent;
            transition: all 0.2s;
            cursor: pointer;
            background: transparent;
        }

        .btn-nav-ghost {
            color: var(--mist);
            border-color: var(--border-soft);
        }
        .btn-nav-ghost:hover {
            color: var(--white);
            border-color: var(--border);
            background: rgba(255,255,255,0.04);
        }

        .btn-nav-ore {
            color: var(--ink);
            background: var(--ore);
            border-color: var(--ore);
        }
        .btn-nav-ore:hover {
            background: var(--ore-dk);
            border-color: var(--ore-dk);
            color: var(--ink);
        }

        .btn-nav-outline {
            color: var(--ore);
            border-color: var(--border);
        }
        .btn-nav-outline:hover {
            background: var(--ore-lt);
            border-color: var(--ore);
        }

        .btn-nav-dark {
            color: var(--cloud);
            background: var(--steel);
            border-color: var(--border-soft);
        }
        .btn-nav-dark:hover {
            background: var(--steel-lt);
            border-color: var(--border);
        }

        /* ---- MAIN CONTENT ---- */
        .main {
            position: relative;
            z-index: 1;
            padding: 2rem;
            max-width: 1400px;
            margin: 0 auto;
        }

        /* ---- PAGE HEADER ---- */
        .page-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            margin-bottom: 2rem;
            padding-bottom: 1.5rem;
            border-bottom: 1px solid var(--border);
            animation: fadeUp 0.5s ease both;
        }

        .page-header-left h1 {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 2rem;
            font-weight: 700;
            color: var(--white);
            letter-spacing: -0.01em;
            line-height: 1;
        }

        .page-header-left p {
            font-size: 0.82rem;
            color: var(--mist);
            margin-top: 0.35rem;
            letter-spacing: 0.04em;
        }

        .ore-rule {
            width: 36px;
            height: 2px;
            background: var(--ore);
            margin: 0.6rem 0;
        }

        /* ---- STAT CARDS ---- */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1rem;
            margin-bottom: 2rem;
            animation: fadeUp 0.5s 0.05s ease both;
        }

        .stat-card {
            background: var(--slate);
            border: 1px solid var(--border);
            border-radius: 6px;
            padding: 1.25rem 1.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            transition: border-color 0.2s;
        }

        .stat-card:hover { border-color: rgba(200,169,110,0.4); }

        .stat-card-label {
            font-size: 0.68rem;
            font-weight: 600;
            letter-spacing: 0.18em;
            text-transform: uppercase;
            color: var(--mist);
            margin-bottom: 0.4rem;
        }

        .stat-card-value {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 2rem;
            font-weight: 700;
            line-height: 1;
            letter-spacing: -0.01em;
        }

        .stat-card-unit {
            font-size: 0.85rem;
            font-weight: 400;
            color: var(--mist);
            margin-left: 0.3rem;
        }

        .stat-card-icon {
            font-size: 2rem;
            opacity: 0.15;
        }

        .stat-ore   .stat-card-value { color: var(--ore); }
        .stat-ore   .stat-card-icon  { color: var(--ore); }
        .stat-warn  .stat-card-value { color: var(--warn); }
        .stat-warn  .stat-card-icon  { color: var(--warn); }
        .stat-warn  { border-left: 2px solid var(--warn); cursor: pointer; }
        .stat-danger .stat-card-value { color: var(--danger); }
        .stat-danger .stat-card-icon  { color: var(--danger); }

        /* ---- ALERT ASSINATURAS ---- */
        .sig-alert {
            background: var(--slate);
            border: 1px solid rgba(99, 140, 230, 0.25);
            border-left: 3px solid #638ce6;
            border-radius: 6px;
            padding: 1.25rem 1.5rem;
            margin-bottom: 2rem;
            animation: fadeUp 0.5s 0.1s ease both;
        }

        .sig-alert-header {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 1rem;
        }

        .sig-alert-icon {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: rgba(99, 140, 230, 0.12);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #638ce6;
            font-size: 1.1rem;
            flex-shrink: 0;
        }

        .sig-alert-title {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 1rem;
            font-weight: 600;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: var(--white);
        }

        .sig-alert-sub {
            font-size: 0.78rem;
            color: var(--mist);
        }

        /* Container de Alerta Sigma */
.sig-alert {
    background: var(--slate);
    border-left: 4px solid var(--ore);
    border-radius: 4px;
    padding: 1.25rem;
    margin-bottom: 1.5rem;
    border-top: 1px solid var(--steel);
    border-right: 1px solid var(--steel);
    border-bottom: 1px solid var(--steel);
}

.sig-alert-header {
    display: flex;
    align-items: center;
    gap: 1rem;
    margin-bottom: 1.25rem;
}

.sig-alert-icon {
    width: 40px;
    height: 40px;
    background: rgba(200, 169, 110, 0.1);
    color: var(--ore);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
    border: 1px solid rgba(200, 169, 110, 0.2);
}

.sig-alert-title {
    font-family: 'Barlow Condensed', sans-serif;
    color: var(--ore);
    font-size: 1.1rem;
    text-transform: uppercase;
    font-weight: 700;
    letter-spacing: 0.5px;
}

.sig-alert-sub {
    color: var(--mist);
    font-size: 0.85rem;
}

/* Grid de Itens */
.sig-pending-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
    gap: 0.75rem;
}

.sig-pending-item {
    background: rgba(0, 0, 0, 0.2);
    border: 1px solid var(--steel);
    padding: 0.75rem;
    border-radius: 4px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    transition: 0.2s;
}

.sig-pending-item:hover {
    border-color: var(--ore-dk);
    background: rgba(200, 169, 110, 0.05);
}

.sig-pending-mat {
    display: block;
    font-size: 0.65rem;
    color: var(--ore);
    font-weight: 700;
}

.sig-pending-name {
    font-size: 0.9rem;
    color: var(--white);
    font-weight: 500;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 150px;
}

/* Badge de Pendência */
.sig-badge-pending {
    background: rgba(217, 79, 79, 0.1);
    color: var(--danger);
    border: 1px solid var(--danger);
    font-size: 0.7rem;
    padding: 2px 8px;
    border-radius: 2px;
    font-weight: 700;
}

/* Botão Customizado */
.btn-sigma-outline {
    border: 1px solid var(--ore);
    color: var(--ore);
    background: transparent;
    font-family: 'Barlow Condensed', sans-serif;
    text-transform: uppercase;
    letter-spacing: 1px;
    transition: 0.3s;
}

.btn-sigma-outline:hover {
    background: var(--ore);
    color: var(--ink);
}

        .sig-badge {
            background: var(--danger-bg);
            border: 1px solid rgba(217,79,79,0.25);
            color: #f09090;
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.05em;
            padding: 0.15rem 0.5rem;
            border-radius: 20px;
            white-space: nowrap;
        }

        /* ---- MAIN PANEL ---- */
        .panel {
            background: var(--slate);
            border: 1px solid var(--border);
            border-radius: 6px;
            overflow: hidden;
            animation: fadeUp 0.5s 0.15s ease both;
        }

        .panel-header {
            padding: 1.25rem 1.5rem 0;
            border-bottom: 1px solid var(--border-soft);
        }

        .panel-title {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 0.85rem;
            font-weight: 600;
            letter-spacing: 0.15em;
            text-transform: uppercase;
            color: var(--mist);
            margin-bottom: 1rem;
        }

        /* Search */
        .search-bar {
            display: flex;
            align-items: center;
            background: var(--steel);
            border: 1px solid var(--border);
            border-radius: 4px;
            overflow: hidden;
            max-width: 380px;
            margin-bottom: 1rem;
            transition: border-color 0.2s;
        }

        .search-bar:focus-within {
            border-color: var(--ore);
        }

        .search-bar-icon {
            padding: 0 0.75rem;
            color: var(--mist);
            font-size: 0.9rem;
        }

        .search-bar input {
            flex: 1;
            background: transparent;
            border: none;
            outline: none;
            padding: 0.55rem 0;
            font-family: 'Barlow', sans-serif;
            font-size: 0.88rem;
            color: var(--white);
        }

        .search-bar input::placeholder { color: rgba(136,153,170,0.5); }

        .search-bar button {
            background: transparent;
            border: none;
            border-left: 1px solid var(--border-soft);
            padding: 0.55rem 0.75rem;
            color: var(--mist);
            cursor: pointer;
            transition: color 0.2s;
        }

        .search-bar button:hover { color: var(--white); }

        /* Tabs */
        .tab-list {
            display: flex;
            gap: 0;
            list-style: none;
        }

        .tab-btn {
            background: transparent;
            border: none;
            border-bottom: 2px solid transparent;
            padding: 0.65rem 1.1rem;
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 0.82rem;
            font-weight: 600;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            color: var(--mist);
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 0.4rem;
        }

        .tab-btn:hover {
            color: var(--cloud);
        }

        .tab-btn.active {
            color: var(--ore);
            border-bottom-color: var(--ore);
        }

        /* Table */
        .panel-body { padding: 0; }

        .table-wrap {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.88rem;
        }

        thead th {
            padding: 0.7rem 1rem;
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 0.72rem;
            font-weight: 600;
            letter-spacing: 0.15em;
            text-transform: uppercase;
            color: var(--mist);
            background: var(--steel);
            border-bottom: 1px solid var(--border);
            white-space: nowrap;
        }

        tbody tr.category-row {
            background: rgba(200,169,110,0.04);
            border-top: 1px solid var(--border-soft);
        }

        tbody tr.category-row td {
            padding: 0.5rem 1rem;
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.18em;
            text-transform: uppercase;
            color: var(--ore);
        }

        tbody tr.linha-produto {
            border-bottom: 1px solid var(--border-soft);
            transition: background 0.15s;
            cursor: pointer;
        }

        tbody tr.linha-produto:hover {
            background: rgba(255,255,255,0.03);
        }

        tbody td {
            padding: 0.7rem 1rem;
            color: var(--cloud);
            vertical-align: middle;
        }

        tbody td.muted { color: var(--mist); font-size: 0.8rem; }

        .code-badge {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 0.78rem;
            letter-spacing: 0.06em;
            background: var(--steel);
            border: 1px solid var(--border-soft);
            color: var(--mist);
            padding: 0.15rem 0.5rem;
            border-radius: 3px;
        }

        .product-name {
            font-weight: 600;
            color: var(--white);
        }

        .product-ca {
            font-size: 0.75rem;
            color: var(--mist);
            margin-top: 0.1rem;
        }

        .size-badge {
            background: var(--steel);
            border: 1px solid var(--border-soft);
            color: var(--cloud);
            font-size: 0.75rem;
            font-weight: 600;
            padding: 0.15rem 0.5rem;
            border-radius: 3px;
        }

        .qty-ok    { color: var(--white); font-weight: 700; font-family: 'Barlow Condensed', sans-serif; font-size: 1rem; }
        .qty-zero  { color: var(--danger); font-weight: 700; font-family: 'Barlow Condensed', sans-serif; font-size: 1rem; }

        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            padding: 0.2rem 0.6rem;
            border-radius: 20px;
        }

        .pill-ok {
            background: var(--success-bg);
            border: 1px solid rgba(78,158,110,0.3);
            color: #7ecf9a;
        }

        .pill-low {
            background: var(--warn-bg);
            border: 1px solid rgba(200,145,62,0.3);
            color: #dba96a;
        }

        .pill-empty {
            background: var(--danger-bg);
            border: 1px solid rgba(217,79,79,0.3);
            color: #f09090;
        }

        .tab-pane { display: none; }
        .tab-pane.active { display: block; }

        /* ---- MODAL OVERRIDES ---- */
        .modal-content {
            background: var(--slate) !important;
            border: 1px solid var(--border) !important;
            color: var(--cloud) !important;
            font-family: 'Barlow', sans-serif;
        }

        .modal-header {
            border-bottom: 1px solid var(--border-soft) !important;
            padding: 1rem 1.25rem !important;
        }

        .modal-header .modal-title {
            font-family: 'Barlow Condensed', sans-serif !important;
            font-size: 1rem !important;
            font-weight: 700 !important;
            letter-spacing: 0.1em !important;
            text-transform: uppercase !important;
            color: var(--white) !important;
        }

        .modal-header.bg-success { background: rgba(78,158,110,0.15) !important; border-bottom-color: rgba(78,158,110,0.2) !important; }
        .modal-header.bg-success .modal-title { color: #7ecf9a !important; }
        .modal-header.bg-primary { background: rgba(99,140,230,0.12) !important; border-bottom-color: rgba(99,140,230,0.2) !important; }
        .modal-header.bg-primary .modal-title { color: #8eb0f0 !important; }
        .modal-header.bg-warning { background: rgba(200,145,62,0.12) !important; border-bottom-color: rgba(200,145,62,0.2) !important; }
        .modal-header.bg-warning .modal-title { color: #dba96a !important; }
        .modal-header.bg-dark    { background: var(--steel) !important; border-bottom-color: var(--border) !important; }
        .modal-header.bg-dark .modal-title { color: var(--white) !important; }

        .modal-header .btn-close,
        .modal-header .btn-close-white {
            filter: invert(1) opacity(0.5) !important;
        }

        .modal-footer {
            border-top: 1px solid var(--border-soft) !important;
            background: var(--ink) !important;
            padding: 0.75rem 1.25rem !important;
        }

        .modal-body label {
            font-size: 0.72rem;
            font-weight: 600;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            color: var(--mist);
            display: block;
            margin-bottom: 0.4rem;
        }

        .modal-body input[type="text"],
        .modal-body input[type="number"],
        .modal-body input[type="date"],
        .modal-body input[type="password"],
        .modal-body select,
        .modal-body textarea {
            width: 100%;
            background: var(--steel) !important;
            border: 1px solid var(--border) !important;
            border-radius: 4px !important;
            padding: 0.6rem 0.9rem !important;
            font-family: 'Barlow', sans-serif !important;
            font-size: 0.9rem !important;
            color: var(--white) !important;
            outline: none !important;
            transition: border-color 0.2s !important;
        }

        .modal-body input:focus,
        .modal-body select:focus,
        .modal-body textarea:focus {
            border-color: var(--ore) !important;
            background: rgba(200,169,110,0.04) !important;
        }

        .modal-body input::placeholder,
        .modal-body textarea::placeholder { color: rgba(136,153,170,0.45) !important; }

        .modal-body select option { background: var(--slate); color: var(--white); }

        .modal-body .p-3.border.rounded-3.bg-light,
        .modal-body .p-3.border.rounded-3 {
            background: var(--steel) !important;
            border-color: var(--border) !important;
            border-radius: 4px !important;
        }

        .modal-body .bg-white.rounded {
            background: var(--ink) !important;
            border-color: var(--border-soft) !important;
        }

        .modal-body .form-text { color: var(--mist) !important; font-size: 0.75rem; }

        /* modal action buttons */
        .modal-body .btn-success { background: rgba(78,158,110,0.2) !important; border: 1px solid rgba(78,158,110,0.4) !important; color: #7ecf9a !important; }
        .modal-body .btn-primary { background: rgba(99,140,230,0.15) !important; border: 1px solid rgba(99,140,230,0.35) !important; color: #8eb0f0 !important; }
        .modal-body .btn-info    { background: rgba(80,200,210,0.12) !important; border: 1px solid rgba(80,200,210,0.3) !important;  color: #7ad8e0 !important; }
        .modal-body .btn-success:hover { background: rgba(78,158,110,0.3) !important; }
        .modal-body .btn-primary:hover { background: rgba(99,140,230,0.25) !important; }
        .modal-body .btn-info:hover    { background: rgba(80,200,210,0.22) !important; }

        .modal-footer .btn-success { background: rgba(78,158,110,0.2) !important; border: 1px solid rgba(78,158,110,0.4) !important; color: #7ecf9a !important; font-family: 'Barlow Condensed', sans-serif !important; font-weight: 700 !important; letter-spacing: 0.1em !important; text-transform: uppercase !important; padding: 0.7rem 1rem !important; }
        .modal-footer .btn-primary { background: rgba(99,140,230,0.15) !important; border: 1px solid rgba(99,140,230,0.35) !important; color: #8eb0f0 !important; font-family: 'Barlow Condensed', sans-serif !important; font-weight: 700 !important; letter-spacing: 0.1em !important; text-transform: uppercase !important; padding: 0.7rem 1rem !important; }
        .modal-footer .btn-warning { background: rgba(200,145,62,0.15) !important; border: 1px solid rgba(200,145,62,0.35) !important; color: #dba96a !important; font-family: 'Barlow Condensed', sans-serif !important; font-weight: 700 !important; letter-spacing: 0.1em !important; text-transform: uppercase !important; padding: 0.7rem 1rem !important; }
        .modal-footer .btn-secondary { background: transparent !important; border: 1px solid var(--border) !important; color: var(--mist) !important; font-family: 'Barlow Condensed', sans-serif !important; font-weight: 600 !important; letter-spacing: 0.1em !important; text-transform: uppercase !important; }

        /* modal inline form-switch */
        .modal-body .form-check.form-switch.p-3.border.rounded-3 {
            background: var(--steel) !important;
            border-color: var(--border) !important;
        }

        .modal-body .form-check-label { text-transform: none !important; letter-spacing: 0 !important; color: var(--cloud) !important; }
        .modal-body .form-check-label.text-danger { color: #f09090 !important; }
        .modal-body .small.text-muted { color: var(--mist) !important; }
        .modal-body .text-info { color: #8eb0f0 !important; }
        .modal-body .text-success { color: #7ecf9a !important; }
        .modal-body .text-primary { color: #8eb0f0 !important; }
        .modal-body .text-warning { color: #dba96a !important; }

        .modal-body .alert-info {
            background: rgba(99,140,230,0.08) !important;
            border: 1px solid rgba(99,140,230,0.2) !important;
            color: #8eb0f0 !important;
            font-size: 0.8rem !important;
        }

        /* Edit modal label */
        #label_nome_produto { color: var(--ore) !important; }

        /* ---- EMPTY STATE ---- */
        .empty-state {
            text-align: center;
            padding: 3rem 1rem;
            color: var(--mist);
            font-size: 0.85rem;
        }

        /* ---- REPORT LINK ---- */
        .report-link {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            color: #638ce6;
            text-decoration: none;
            padding: 0.4rem 0.9rem;
            border: 1px solid rgba(99,140,230,0.25);
            border-radius: 4px;
            transition: all 0.2s;
        }

        .report-link:hover {
            background: rgba(99,140,230,0.08);
            border-color: rgba(99,140,230,0.5);
            color: #8eb0f0;
        }

        /* ---- SIGNATURE PAD ---- */
        #signature-pad {
            border: 1px solid var(--border) !important;
            background: var(--steel) !important;
            width: 100%;
            height: 200px;
            touch-action: none;
            border-radius: 4px;
        }

        /* ---- ANIMATIONS ---- */
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(12px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        /* ---- RESPONSIVE ---- */
        @media (max-width: 768px) {
            .topbar { padding: 0 1rem; }
            .main   { padding: 1rem; }
            .stats-grid { grid-template-columns: 1fr; }
            .topbar-nav .btn-nav span { display: none; }
        }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
    <header class="topbar">
        <div class="topbar-brand">
            <span class="sigm">SIGM</span>
            <div class="divider-v"></div>
            <span class="module-name">Almoxarifado</span>
        </div>
        <nav class="topbar-nav">
        <a href="../dashboard.php" class="btn-nav btn-nav-ghost">
            <i class="bi bi-house-door"></i>
            <span>Início</span>
        </a>
        <a href="ficha_epi.php" class="btn-nav btn-nav-ghost">
            <i class="bi bi-file-earmark-person"></i>
            <span>Ficha EPI</span>
        </a>
        <a href="ficha_ferramentas.php" class="btn-nav btn-nav-ghost">
            <i class="bi bi-tools"></i>
            <span>Ferramentas</span>
        </a>
        <a href="almoxarifado_cadastrar.php" class="btn-nav btn-nav-outline">
            <i class="bi bi-plus-circle"></i>
            <span>Cadastrar</span>
        </a>
        <a href="almoxarifado_historico.php" class="btn-nav btn-nav-dark">
            <i class="bi bi-clock-history"></i>
            <span>Histórico</span>
        </a>
    </nav>
    </header>

    <!-- MAIN -->
<main class="main">

    <!-- PAGE HEADER -->
    <div class="page-header">
        <div class="page-header-left">
            <p style="font-size:0.72rem;letter-spacing:0.18em;text-transform:uppercase;color:var(--mist);margin:0">Plus Mineral</p>
            <div class="ore-rule"></div>
            <h1>Gestão de Materiais</h1>
            <p>Almoxarifado Central · <?= date('d/m/Y') ?></p>
        </div>
    </div>

        <!-- STATS -->
    <div class="stats-grid">
        <div class="stat-card stat-ore">
            <div>
                <div class="stat-card-label">Total em estoque</div>
                <div class="stat-card-value">
                    <?= number_format($total_itens, 0, ',', '.') ?>
                    <span class="stat-card-unit">unid.</span>
                </div>
            </div>
            <i class="bi bi-box-seam stat-card-icon"></i>
        </div>

        <div class="stat-card stat-warn" data-bs-toggle="modal" data-bs-target="#modalAlertasEstoque">
            <div>
                <div class="stat-card-label">Reposição necessária</div>
                <div class="stat-card-value">
                    <?= $itens_baixos ?>
                    <span class="stat-card-unit">alertas</span>
                </div>
            </div>
            <i class="bi bi-exclamation-triangle stat-card-icon"></i>
        </div>

        <div class="stat-card stat-danger">
            <div>
                <div class="stat-card-label">Saídas hoje</div>
                <div class="stat-card-value">
                    <?= $saidas_hoje ?>
                    <span class="stat-card-unit">entregas</span>
                </div>
            </div>
            <i class="bi bi-person-badge stat-card-icon"></i>
        </div>
    </div>

        <?php if ($exibir_alerta_assinaturas_geral): ?>
    <section class="sig-alert">
        <div class="sig-alert-header">
            <div class="sig-alert-icon">
                <i class="bi bi-pen-fill"></i>
            </div>
            <div>
                <div class="sig-alert-title">Assinaturas Pendentes</div>
                <div class="sig-alert-sub">Colaboradores aguardando regularização de cautelas</div>
            </div>
        </div>

        <div class="sig-pending-grid">
            <?php foreach($lista_pendencias_geral as $p): ?>
                <div class="sig-pending-item">
                    <div>
                        <span class="sig-pending-mat">MAT: <?= htmlspecialchars($p['matricula']) ?></span>
                        <div class="sig-pending-name"><?= htmlspecialchars($p['nome_completo']) ?></div>
                    </div>
                    <span class="sig-badge-pending">
                        <?= $p['total_pendente'] ?> <small>ITENS</small>
                    </span>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="mt-4 pt-3 border-top border-secondary d-flex justify-content-center justify-content-md-end">
            <a href="relatorio_pendencias.php" class="btn btn-sm btn-sigma-outline px-4 fw-bold">
                <i class="bi bi-file-earmark-text me-2"></i>Ver Relatório Detalhado
            </a> 
        </div>
    </section>
<?php endif; ?>

        <!-- MAIN PANEL -->
    <div class="panel">
        <div class="panel-header">
            <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:0.75rem">
                <div class="panel-title"><i class="bi bi-grid-3x3-gap" style="margin-right:0.4rem"></i>Estoque por Setor</div>
                <div class="search-bar">
                    <span class="search-bar-icon"><i class="bi bi-search"></i></span>
                    <input type="text" id="filtroGlobal" placeholder="Nome, CA, Patrimônio...">
                    <button id="limparBusca" title="Limpar"><i class="bi bi-x"></i></button>
                </div>
            </div>

            <ul class="tab-list" id="tabList" role="tablist">
                <li>
                    <button class="tab-btn active" data-target="tab-almoxarifado">
                        <i class="bi bi-box-seam"></i> Almoxarifado
                    </button>
                </li>
                <li>
                    <button class="tab-btn" data-target="tab-seguranca">
                        <i class="bi bi-shield-shaded"></i> Seg. do Trabalho
                    </button>
                </li>
                <li>
                    <button class="tab-btn" data-target="tab-ferramentas">
                        <i class="bi bi-tools"></i> Ferramentas
                    </button>
                </li>
            </ul>
        </div>

        <div class="panel-body">
            <?php 
            $mapeamento = [
                'tab-almoxarifado' => 'Almoxarifado',
                'tab-seguranca'    => 'Segurança do Trabalho',
                'tab-ferramentas'  => 'Ferramentas'
            ];
            foreach($mapeamento as $idTab => $nomeSetor): 
                $activeClass = ($idTab == 'tab-almoxarifado') ? 'active' : '';
            ?>
            <div class="tab-pane <?= $activeClass ?>" id="<?= $idTab ?>" role="tabpanel">
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th style="width:8%">ID</th>
                                <th style="width:14%">Ref / CA</th>
                                <th style="width:34%">Produto</th>
                                <th style="width:9%">Tam.</th>
                                <th style="width:8%;text-align:center">Qtd</th>
                                <th style="width:12%">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($setores[$nomeSetor])): ?>
                                <tr><td colspan="6"><div class="empty-state"><i class="bi bi-inbox" style="font-size:1.5rem;display:block;margin-bottom:0.5rem"></i>Nenhum item cadastrado.</div></td></tr>
                            <?php else:
                                $categorias = [];
                                foreach($setores[$nomeSetor] as $item) {
                                    $pv = explode(' ', trim($item['nome']))[0];
                                    $categorias[$pv][] = $item;
                                }
                                foreach($categorias as $nomeCat => $produtos): ?>
                                    <tr class="category-row">
                                        <td colspan="6"><i class="bi bi-collection" style="margin-right:0.5rem;opacity:0.6"></i><?= mb_strtoupper($nomeCat) ?></td>
                                    </tr>
                                    <?php foreach($produtos as $item):
                                        $corQtd = ($item['quantidade'] <= 0) ? 'qty-zero' : 'qty-ok';
                                    ?>
                                    <tr class="linha-produto"
                                        data-id="<?= $item['prod_id'] ?>"
                                        data-estoque-id="<?= $item['estoque_id'] ?>"
                                        data-nome="<?= htmlspecialchars($item['nome']) ?>"
                                        data-setor="<?= $nomeSetor ?>"
                                        data-ca="<?= $item['codigo_ca'] ?>"
                                        data-tamanho="<?= $item['tamanho'] ?>"
                                        onclick="abrirAcaoRapida(this)">

                                        <td class="muted">#<?= $item['estoque_id'] ?></td>

                                        <td>
                                            <span class="code-badge">
                                                <?= !empty($item['codigo_ca']) && $item['codigo_ca'] !== 'N/A'
                                                    ? $item['codigo_ca']
                                                    : ($item['codigo_patrimonio'] ?: 'ID:'.$item['prod_id']) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <div class="product-name"><?= htmlspecialchars($item['nome']) ?></div>
                                            <div class="product-ca">CA: <?= $item['codigo_ca'] ?: 'N/A' ?></div>
                                        </td>

                                        <td><span class="size-badge"><?= $item['tamanho'] ?: 'Único' ?></span></td>

                                        <td style="text-align:center">
                                            <span class="<?= $corQtd ?>"><?= (int)$item['quantidade'] ?></span>
                                        </td>

                                        <td>
                                            <?php if($item['quantidade'] <= 0): ?>
                                                <span class="status-pill pill-empty">
                                                    <i class="bi bi-x-circle" style="font-size:0.7rem"></i> Esgotado
                                                </span>
                                            <?php elseif($item['quantidade'] <= $item['estoque_minimo']): ?>
                                                <span class="status-pill pill-low">
                                                    <i class="bi bi-exclamation-circle" style="font-size:0.7rem"></i> Repor
                                                </span>
                                            <?php else: ?>
                                                <span class="status-pill pill-ok">
                                                    <i class="bi bi-check-circle" style="font-size:0.7rem"></i> Estável
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

</main>





<div class="modal fade" id="modalEscolhaAcao" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content text-center">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title w-100 fw-bold" id="nomeProdutoAcao">Produto</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">Selecione a movimentação:</p>
                <div class="d-grid gap-2">
    <button class="btn btn-success" onclick="dispararAcao('Entrada')">
        <i class="bi bi-plus-circle me-2"></i>Dar Entrada
    </button>
    <button class="btn btn-primary" onclick="dispararAcao('Saida')">
        <i class="bi bi-box-arrow-up me-2"></i>Dar Saída
    </button>
    
    <button class="btn btn-info text-dark" onclick="dispararAcao('Editar')">
        <i class="bi bi-pencil me-2"></i>Editar Produto
    </button>
</div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalEditarProduto" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form action="almoxarifado_acoes.php" method="POST" class="modal-content border-0 shadow">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <input type="hidden" name="acao" value="editar_produto">
            <input type="hidden" name="produto_id" id="edit_prod_id">
            
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title"><i class="bi bi-pencil-square me-2"></i>Editar Produto: <span id="label_nome_produto" class="text-info"></span></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="p-3 border rounded-3 bg-light mb-4">
                    <label class="fw-bold small text-primary">Identificar Produto (Código ou CA)</label>
                    <input type="text" id="edit_busca_trigger" class="form-control form-control-lg border-primary" placeholder="Digite o código para carregar os dados..." autocomplete="off">
                </div>

                <div class="info_prod_area_edit d-none">
                    <div class="row g-3">
                        <div class="col-md-12">
                            <label class="fw-bold small">Nome do Produto</label>
                            <input type="text" name="nome" id="edit_nome" class="form-control" required>
                        </div>

                        <div class="col-md-12">
                            <label class="fw-bold small text-primary">Certificados (CA) Disponíveis</label>
                            <input type="text" name="codigo_ca" id="edit_ca" class="form-control border-primary" placeholder="Ex: 12345, 67890 (separe por vírgula)">
                            <div class="form-text">Ao alterar, o sistema atualizará a grade do produto.</div>
                        </div>

                        <div class="col-md-8">
                            <label class="fw-bold small text-success">Grade de Tamanhos</label>
                            <input type="text" name="tamanhos" id="edit_tamanhos" class="form-control border-success" placeholder="Ex: P, M, G, 40, 42">
                        </div>
                        
                        <div class="col-md-12 mt-3">
    <div class="form-check form-switch p-3 border rounded-3 bg-white shadow-sm">
        <input class="form-check-input" type="checkbox" name="limpar_grade" id="limpar_grade" value="1">
        <label class="form-check-label fw-bold text-danger" for="limpar_grade">
            <i class="bi bi-trash3-fill me-1"></i> APAGAR GRADE ATUAL E SUBSTITUIR
        </label>
        <div class="small text-muted mt-1">
            <b>Desmarcado:</b> Adiciona novos CAs/Tamanhos à lista que já existe.<br>
            <b>Marcado:</b> Remove tudo o que existe hoje e deixa apenas o que você digitou acima.
        </div>
    </div>
</div>

                        <div class="col-md-4">
                            <label class="fw-bold small">Estoque Mínimo</label>
                            <input type="number" name="estoque_minimo" id="edit_minimo" class="form-control" required>
                        </div>
                        
                        
                    </div>
                </div>
            </div>

            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">CANCELAR</button>
                <button type="submit" class="btn btn-primary px-4 fw-bold shadow-sm">
                    <i class="bi bi-save me-2"></i>SALVAR ALTERAÇÕES
                </button>
            </div>
        </form>
    </div>
</div>

                  

<div class="modal fade" id="modalEntrada" tabindex="-1">
    <div class="modal-dialog">
        <form action="almoxarifado_movimentar.php" method="POST" class="modal-content border-0">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <input type="hidden" name="tipo" value="Entrada">
            <input type="hidden" name="produto_id" class="hidden_prod_id">
            <input type="hidden" name="estoque_id" class="hidden_estoque_id">
            <input type="hidden" name="codigo_ca" class="mov_codigo_ca">

            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="bi bi-arrow-down-circle me-2"></i>Entrada de Material</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="fw-bold small">Data de Entrada</label>
                    <input type="date" name="data_movimento" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>

                <div class="p-3 border rounded-3 bg-light mb-3">
                    <label class="fw-bold small">Código</label>
                    <input type="text" class="form-control busca_ca_trigger" placeholder="Escaneie ou digite o código" required autocomplete="off">
                    
                    <div class="info_prod_area mt-2 p-2 border bg-white rounded d-none">
                        <div class="res_nome_display fw-bold text-success"></div>
                    </div>
                </div>
                
                <div class="row g-2 mb-3">
                    <div class="col-8">
                        <label class="fw-bold small">Tamanho / Modelo</label>
                        <select name="tamanho" class="form-select select_tamanho_trigger" required>
                            <option value="">Aguardando identificação...</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="fw-bold small">Quantidade</label>
                        <input type="number" name="quantidade" class="form-control" min="1" value="1" required>
                    </div>
                </div>

                <div class="mb-0">
                    <label class="fw-bold small text-secondary">Observação / Origem</label>
                    <textarea name="observacao" class="form-control" rows="2" placeholder="Ex: NF 123, Reposição..."></textarea>
                </div>
            </div>
            <div class="modal-footer border-0">
                <button type="submit" class="btn btn-success w-100 fw-bold shadow-sm py-2">
                    <i class="bi bi-check-circle me-2"></i>CONFIRMAR ENTRADA
                </button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalSaida" tabindex="-1">
    <div class="modal-dialog">
        <form action="almoxarifado_movimentar.php" method="POST" class="modal-content border-0">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <input type="hidden" name="tipo" value="Saida">
            <input type="hidden" name="produto_id" class="hidden_prod_id">
            <input type="hidden" name="estoque_id" class="hidden_estoque_id">
            <input type="hidden" name="codigo_ca" class="mov_codigo_ca">
            <input type="hidden" name="setor_item" class="hidden_setor">
            <input type="hidden" name="origem_estoque" class="hidden_origem_estoque">

            <div class="modal-header bg-primary text-white"> 
                <h5 class="modal-title"><i class="bi bi-box-seam me-2"></i>Registrar Saída (Entrega)</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="mb-3">
                    <label class="fw-bold small">Data da Entrega</label>
                    <input type="date" name="data_movimento" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>

                <div class="p-3 border rounded-3 bg-light mb-3">
                    <label class="fw-bold small">Buscar Item (CA ou Patrimônio)</label>
                    <input type="text" class="form-control busca_ca_trigger" placeholder="Escaneie o item..." required autocomplete="off">
                    
                    <div class="info_prod_area mt-2 p-2 border bg-white rounded d-none">
                        <div class="res_nome_display fw-bold text-primary"></div>
                    </div>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-8">
                        <label class="fw-bold small">Tamanho / Modelo</label>
                        <select name="tamanho" class="form-select select_tamanho_trigger" required>
                            <option value="">Aguardando...</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="fw-bold small">Quantidade</label>
                        <input type="number" name="quantidade" class="form-control" min="1" value="1" required>
                    </div>
                </div>

                <div class="p-3 border rounded-3 bg-light mb-3">
                    <label class="fw-bold small">Matrícula do Destinatário</label>
                    <input type="text" name="matricula" class="form-control matricula_trigger" required placeholder="Digite a matrícula...">
                    <div class="res_colaborador_display fw-bold text-primary mt-2 small">
                        <em>Aguardando identificação...</em>
                    </div>
                </div>

                <div class="form-check form-switch mb-3">
                    <input class="form-check-input checkbox_origem_estoque" type="checkbox" role="switch" id="checkboxOrigemEstoque">
                    <label class="form-check-label fw-bold small text-secondary" for="checkboxOrigemEstoque">Saída Estoque 2</label>
                </div>

                <div class="mb-0">
                    <label class="fw-bold small text-secondary">Observação</label>
                    <textarea name="observacao" class="form-control" rows="2" placeholder="Ex: Número de série..."></textarea>
                </div>

                <div class="alert alert-info py-2 px-3 mb-0" style="font-size: 0.8rem;">
                    <i class="bi bi-info-circle-fill me-2"></i>
                    <span class="texto-origem-estoque">Este item gerará uma pendência de assinatura para o colaborador.</span>
                </div>
            </div>

            <div class="modal-footer border-0">
                <button type="submit" class="btn btn-primary w-100 py-2 fw-bold shadow-sm">
                    <i class="bi bi-check-lg me-2"></i>CONFIRMAR ENTREGA
                </button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalDevolucao" tabindex="-1">
    <div class="modal-dialog">
        <form action="almoxarifado_movimentar.php" method="POST" class="modal-content border-0">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <input type="hidden" name="tipo" value="Saida">
            <input type="hidden" name="devolver" value="1">
            <input type="hidden" name="produto_id" class="hidden_prod_id">
            <input type="hidden" name="estoque_id" class="hidden_estoque_id">
            <input type="hidden" name="codigo_ca" class="mov_codigo_ca">

            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title"><i class="bi bi-arrow-return-left me-2"></i>Registrar Devolução</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="fw-bold small">Data do Retorno</label>
                        <input type="date" name="data_devolucao" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="fw-bold small text-danger">Destino</label>
                        <select name="destino" class="form-select border-danger fw-bold" required>
                            <option value="estoque">Estoque (Disponível)</option>
                            <option value="manutencao">Manutenção</option>
                            <option value="descarte">Descarte</option>
                        </select>
                    </div>
                </div>

                <div class="p-3 border rounded-3 bg-light mb-3">
                    <label class="fw-bold small">Matrícula de quem está devolvendo</label>
                    <input type="text" name="matricula" class="form-control matricula_trigger" required placeholder="Digite a matrícula...">
                    <div class="res_colaborador_display fw-bold text-primary mt-2 small"><em>Aguardando...</em></div>
                </div>

                <div class="p-3 border rounded-3 bg-light mb-3">
                    <label class="fw-bold small">CA ou Patrimônio do Item</label>
                    <input type="text" class="form-control busca_ca_trigger" placeholder="Escaneie o item" required autocomplete="off">
                    
                    <div class="info_prod_area mt-2 p-2 border bg-white rounded d-none">
                        <div class="res_nome_display fw-bold text-warning"></div>
                    </div>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="fw-bold small">Tamanho / Modelo</label>
                        <select name="tamanho" class="form-select select_tamanho_trigger" required>
                            <option value="">Aguardando...</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="fw-bold small">Quantidade</label>
                        <input type="number" name="quantidade" class="form-control" min="1" value="1" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0">
                <button type="submit" class="btn btn-warning w-100 fw-bold shadow-sm py-2">
                    <i class="bi bi-arrow-repeat me-2"></i>FINALIZAR RETORNO
                </button>
            </div>
        </form>
    </div>
</div>

</body>




<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const tabButtons = document.querySelectorAll('.tab-btn');
    const tabPanes = document.querySelectorAll('.tab-pane');

    tabButtons.forEach(btn => {
        btn.addEventListener('click', function() {
            // 1. Remover classe 'active' de todos os botões
            tabButtons.forEach(b => b.classList.remove('active'));
            
            // 2. Adicionar 'active' ao botão clicado
            this.classList.add('active');

            // 3. Esconder todos os painéis de conteúdo
            tabPanes.forEach(pane => pane.classList.remove('active'));

            // 4. Mostrar o painel correspondente ao data-target do botão
            const targetId = this.getAttribute('data-target');
            const targetPane = document.getElementById(targetId);
            if (targetPane) {
                targetPane.classList.add('active');
            }
        });
    });
});
</script>
<script>
//Status produto
    function alternarStatusVariacao(idVariacao, statusAtual) {
    const novoStatus = (statusAtual === 'ativo') ? 'descontinuado' : 'ativo';
    const acaoMsg = (novoStatus === 'ativo') ? 'reativar' : 'descontinuar';

    if (confirm(`Deseja realmente ${acaoMsg} apenas esta variação (Tamanho/CA)?`)) {
        window.location.href = `almoxarifado_acoes.php?acao=status_variacao&id=${idVariacao}&status=${novoStatus}`;
    }
}
</script>

<script>
/** * CATEGORIA 1: FILTRO E INTERFACE GLOBAL 
 * Mantive sua lógica, apenas garanti que busque também pelo ID do estoque
 */
document.addEventListener('DOMContentLoaded', function() {
    const filtroInput = document.getElementById('filtroGlobal');
    const btnLimpar = document.getElementById('limparBusca');
    const linhasProdutos = document.querySelectorAll('.linha-produto');
    const linhasCategorias = document.querySelectorAll('.category-row');

    function filtrar() {
        const termo = filtroInput.value.toLowerCase().trim();

        // 1. Filtrar as linhas de produtos
        linhasProdutos.forEach(linha => {
            // Busca nos atributos data que você já definiu no PHP
            const nome = (linha.getAttribute('data-nome') || '').toLowerCase();
            const ca = (linha.getAttribute('data-ca') || '').toLowerCase();
            const id = (linha.getAttribute('data-estoque-id') || '').toLowerCase();
            
            if (nome.includes(termo) || ca.includes(termo) || id.includes(termo)) {
                linha.style.display = "";
            } else {
                linha.style.display = "none";
            }
        });

        // 2. Lógica para esconder categorias vazias após o filtro
        linhasCategorias.forEach(catRow => {
            // Verifica se existe alguma linha de produto visível após esta linha de categoria
            // até encontrar a próxima categoria ou o fim da tabela
            let temProdutoVisivel = false;
            let proximo = catRow.nextElementSibling;

            while (proximo && !proximo.classList.contains('category-row')) {
                if (proximo.classList.contains('linha-produto') && proximo.style.display !== "none") {
                    temProdutoVisivel = true;
                    break;
                }
                proximo = proximo.nextElementSibling;
            }

            catRow.style.display = temProdutoVisivel ? "" : "none";
        });
        
        // Se o campo estiver vazio, mostra todas as categorias novamente
        if (termo === "") {
            linhasCategorias.forEach(cat => cat.style.display = "");
        }
    }

    filtroInput.addEventListener('input', filtrar);

    btnLimpar.addEventListener('click', function() {
        filtroInput.value = "";
        filtrar();
        filtroInput.focus();
    });
});
</script>
<script>
/** * CATEGORIA 2: EDIÇÃO DE PRODUTO (DINÂMICA) 
 * Baseada na lógica de busca do Modal de Entrada
 */
$(document).on('change', '#edit_busca_trigger', function() {
    const termo = $(this).val().trim();
    const $modal = $('#modalEditarProduto');
    const $areaInfo = $modal.find('.info_prod_area_edit');
    const $selectTamanho = $('#edit_tamanho_modelo');
    const $hiddenProdId = $('#edit_prod_id');

    if (termo.length === 0) return;

    // Busca os dados completos do produto
    $.getJSON('buscar_dados.php?acao=produto&ca=' + encodeURIComponent(termo), function(data) {
        if (!data.error) {
            // Preenche os campos de texto básicos
            $areaInfo.removeClass('d-none');
            $('#label_nome_produto').text(data.nome);
            $('#edit_nome').val(data.nome);
            $('#edit_minimo').val(data.minimo);
            $hiddenProdId.val(data.id);

            // Popula o Select de Tamanhos/Grade para visualização/seleção
            $selectTamanho.empty().append('<option value="">Selecione para editar...</option>');
            
            if (data.grades && data.grades.length > 0) {
                // Formata os campos de CA e Tamanhos com a lista completa para edição global
                let listaCAs = [...new Set(data.grades.map(g => g.ca))].filter(ca => ca && ca !== 'N/A' && ca !== '---').join(', ');
                let listaTams = [...new Set(data.grades.map(g => g.tamanho))].join(', ');

                $('#edit_ca').val(listaCAs);
                $('#edit_tamanhos').val(listaTams);

                // Popula o select caso queira ver os detalhes individuais
                data.grades.forEach(item => {
                    let caTexto = (item.ca && item.ca !== '---') ? ` (CA: ${item.ca})` : '';
                    $selectTamanho.append(`<option value="${item.tamanho}">${item.tamanho}${caTexto}</option>`);
                });
            }
        } else {
            $areaInfo.addClass('d-none');
            alert("Produto não encontrado.");
        }
    });
    // Opcional: Limpar duplicatas no próprio campo antes de enviar
$(document).on('blur', '#edit_tamanhos, #edit_ca', function() {
    let valor = $(this).val();
    let unico = [...new Set(valor.split(',').map(s => s.trim()))].filter(s => s !== '').join(', ');
    $(this).val(unico);
});
});

// Função para abrir o modal via botão da tabela (caso ainda use)
function prepararModalEdicao(dados) {
    const $modal = $('#modalEditarProduto');
    $modal.find('form')[0].reset();
    
    // Se já vierem dados da linha, preenchemos o gatilho de busca e disparamos o evento
    if(dados.id || dados.codigo) {
        $('#edit_busca_trigger').val(dados.codigo || dados.id).trigger('change');
    }
    
    const instance = bootstrap.Modal.getInstance($modal[0]) || new bootstrap.Modal($modal[0]);
    instance.show();
}
</script>
<script>
/** * CATEGORIA 3: MOVIMENTAÇÕES (ENTRADA/SAÍDA/DEVOLUÇÃO) 
 * Ajustado para suportar múltiplos CAs por produto/tamanho
 */
$(document).ready(function() {
    
    // 1. Gatilho de busca (quando digita ou escaneia o código/CA)
    $(document).on('change', '.busca_ca_trigger', function() {
        const termo = $(this).val().trim();
        const $modal = $(this).closest('.modal');
        const $selectTamanho = $modal.find('.select_tamanho_trigger');
        const $areaInfo = $modal.find('.info_prod_area');
        const $hiddenProdId = $modal.find('.hidden_prod_id');

        if (termo.length === 0) return;

        // Chamada AJAX para buscar o produto e suas variações (grades)
        $.getJSON('buscar_dados.php?acao=produto&ca=' + encodeURIComponent(termo), function(data) {
            if (!data.error) {
                // Exibe área de informações e define o ID do produto
                $areaInfo.removeClass('d-none');
                $modal.find('.res_nome_display').html(`<i class="bi bi-tag-fill me-2"></i>${data.nome}`);
                $hiddenProdId.val(data.id);

                // Limpa e popula o Select de Tamanhos
                $selectTamanho.empty().append('<option value="">Selecione o Tamanho/CA...</option>');
                
                // Popula as opções com base no que o banco retornou
                if (data.grades && data.grades.length > 0) {
                    data.grades.forEach(item => {
                        // Formatação do label: "G (CA: 12345) - Qtd: 10"
                        let caTexto = (item.ca && item.ca !== '---' && item.ca !== 'N/A') ? ` (CA: ${item.ca})` : '';
                        let label = `${item.tamanho}${caTexto} - Estoque: ${item.qtd}`;

                        // Guardamos o CA no atributo data-ca para recuperar no próximo evento
                        $selectTamanho.append(`<option value="${item.tamanho}" data-ca="${item.ca || 'N/A'}">${label}</option>`);
                    });

                    // Lógica de pré-seleção
                    if (data.grades.length === 1) {
                        $selectTamanho.val(data.grades[0].tamanho).trigger('change');
                    }
                }
            } else {
                // Caso não encontre nada
                $areaInfo.addClass('d-none');
                $hiddenProdId.val('');
                $selectTamanho.empty().append('<option value="">Item não encontrado ou sem estoque</option>');
                alert("Produto não localizado para o código: " + termo);
            }
        }).fail(function() {
            console.error("Erro na requisição de busca de dados.");
        });
    });

    // 2. Atualiza o input hidden 'codigo_ca'
$(document).on('change', '.select_tamanho_trigger', function() {
    const $option = $(this).find('option:selected');
    let caSelecionado = $option.data('ca'); 

    // Se for 'N/A', indefinido ou vazio, mandamos string vazia para o PHP
    if (!caSelecionado || caSelecionado === 'N/A') {
        caSelecionado = '';
    }
    
    const $modal = $(this).closest('.modal');
    // Busca por nome garante que pegamos o input correto independente da classe
    $modal.find('input[name="codigo_ca"]').val(caSelecionado);
    
    console.log("Produto ID:", $modal.find('.hidden_prod_id').val(), "| CA Enviado:", caSelecionado);
});

});
</script>

<script>
/** * CATEGORIA 4: ORQUESTRADOR DE AÇÕES (AJUSTADA)
 * Esta função captura o clique na linha da tabela e prepara os modais
 */
let dadosTemporarios = {};

function abrirAcaoRapida(elemento) {
    // Captura os dados da linha clicada (id, estoque-id, nome, ca, tamanho, setor)
    dadosTemporarios = { ...elemento.dataset };
    
    const label = document.getElementById('nomeProdutoAcao');
    if (label) {
        const infoExtra = dadosTemporarios.tamanho ? ` (${dadosTemporarios.tamanho})` : '';
        label.innerText = dadosTemporarios.nome + infoExtra;
    }
    
    const modalEl = document.getElementById('modalEscolhaAcao');
    let instance = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
    instance.show();
}

function dispararAcao(tipo) {
    const instanceEscolha = bootstrap.Modal.getInstance(document.getElementById('modalEscolhaAcao'));
    if (instanceEscolha) instanceEscolha.hide();

    if (tipo === 'Editar') {
        prepararModalEdicao({
            codigo: dadosTemporarios.id,
            id: dadosTemporarios.id
        });
    } else {
        const idModal = '#modal' + tipo;
        const $modal = $(idModal);

        if ($modal.length) {
            $modal.find('form')[0].reset();
            $modal.find('.info_prod_area').addClass('d-none');
            $modal.find('.checkbox_origem_estoque').prop('checked', false);
            $modal.find('.hidden_origem_estoque').val('real');
            $modal.find('.texto-origem-estoque').text('Este item gerará uma pendência de assinatura para o colaborador.');

            $modal.find('.hidden_setor').val(dadosTemporarios.setor || '');
            $modal.find('.hidden_estoque_id').val(dadosTemporarios.estoqueId || '');
            $modal.find('.alert-info').fadeIn();

            let instanceAcao = bootstrap.Modal.getInstance($modal[0]) || new bootstrap.Modal($modal[0]);
            instanceAcao.show();

            setTimeout(() => {
                const busca = (dadosTemporarios.ca && dadosTemporarios.ca !== 'N/A')
                    ? dadosTemporarios.ca
                    : dadosTemporarios.id;

                $modal.find('.busca_ca_trigger').val(busca).trigger('change');

                $(document).one('ajaxComplete', function() {
                    if (dadosTemporarios.tamanho) {
                        $modal.find('.select_tamanho_trigger').val(dadosTemporarios.tamanho).trigger('change');
                    }
                });
            }, 400);
        }
    }
}
</script>
<script>
$(document).on('change', '.checkbox_origem_estoque', function() {
    const $modal = $(this).closest('.modal');
    const virtual = $(this).is(':checked');
    $modal.find('.hidden_origem_estoque').val(virtual ? 'virtual' : 'real');
    $modal.find('.texto-origem-estoque').text(virtual
        ? 'Essa entrega será registrada como saída do Estoque 2'
        : 'Este item gerará uma pendência de assinatura para o colaborador.');
});
</script>
<script>
// 2. BUSCA DE COLABORADOR PELA MATRÍCULA
    $('.matricula_trigger').on('change', function() {
        let mat = $(this).val();
        let $displayUser = $(this).closest('.modal').find('.res_colaborador_display');

        if (mat.length > 0) {
            $.getJSON('buscar_dados.php?acao=usuario&matricula=' + mat, function(data) {
                if (data && data.nome) {
                    $displayUser.html('<i class="bi bi-person-check-fill me-1 text-success"></i> ' + data.nome);
                } else {
                    $displayUser.html('<span class="text-danger"><i class="bi bi-x-circle"></i> Funcionário não encontrado!</span>');
                }
            });
        }
    });
</script>
<?php if(isset($_GET['erro'])): ?>
<script>
    // Usa o SweetAlert2 se você tiver, ou um alert comum
    alert("Ops! " + "<?= htmlspecialchars($_GET['erro']) ?>");
</script>
<?php endif; ?>

</body>
</html>
