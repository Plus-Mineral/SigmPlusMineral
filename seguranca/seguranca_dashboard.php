<?php

require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../treinamentos/cursos_segurança.php');

/**
 * 1. LÓGICA DE DADOS (MATRIZ DE TREINAMENTOS)
 * Agrupada por funcionário
 */
$filtro = function_exists('sqlFiltroVisibilidade') ? sqlFiltroVisibilidade('u') : "";
$sql = "SELECT u.matricula, u.nome_completo, u.setor, u.status_conta,
               GROUP_CONCAT(CONCAT(t.nome_treinamento, ' (Venc: ', DATE_FORMAT(t.data_vencimento, '%d/%m/%Y'), ', Carga: ', t.carga_horaria, CASE WHEN t.bloqueia_credencial = 1 THEN ' - BLOQUEIA CREDENCIAL' ELSE '' END, ')') ORDER BY t.data_vencimento SEPARATOR '<br>') as treinamentos,
               t.cnh_categoria, t.venc_cnh,
               -- Calcula vencimento da credencial baseado no primeiro treinamento que bloqueia credencial
               (SELECT MIN(st.data_vencimento) FROM seguranca_treinamentos st
                WHERE st.matricula = u.matricula AND st.bloqueia_credencial = 1) as venc_credencial,
               MIN(CASE WHEN t.bloqueia_credencial = 1 THEN DATEDIFF(t.data_vencimento, CURDATE()) ELSE NULL END) as min_dias_para_vencer,
               DATEDIFF((SELECT MIN(st.data_vencimento) FROM seguranca_treinamentos st
                        WHERE st.matricula = u.matricula AND st.bloqueia_credencial = 1), CURDATE()) as dias_credencial
        FROM usuarios u
        LEFT JOIN seguranca_treinamentos t ON u.matricula = t.matricula
        WHERE 1=1 $filtro
        GROUP BY u.matricula
        ORDER BY u.status_conta ASC, u.nome_completo ASC";

$dados = $conn->query($sql);

// Contador de Bloqueados (apenas colaboradores ativos)
$sql_vencidos = "SELECT COUNT(DISTINCT t.matricula) as total FROM seguranca_treinamentos t
                 INNER JOIN usuarios u ON u.matricula = t.matricula
                 WHERE u.status_conta = 'Ativo' AND u.visibilidade != 'fantasma'
                 AND ((t.bloqueia_credencial = 1 AND t.data_vencimento < CURDATE())
                 OR (t.matricula IN (SELECT st.matricula FROM seguranca_treinamentos st WHERE st.bloqueia_credencial = 1 GROUP BY st.matricula HAVING MIN(st.data_vencimento) < CURDATE())))";
$total_vencidos = $conn->query($sql_vencidos)->fetch_assoc()['total'] ?? 0;

// Cálculo de Horas Totais
$sql_horas = "SELECT SUM(TIME_TO_SEC(REPLACE(carga_horaria, 'h', ''))) as total_segundos FROM seguranca_treinamentos";
$res_horas = $conn->query($sql_horas)->fetch_assoc();
$total_segundos = $res_horas['total_segundos'] ?? 0;
$total_horas_formatado = floor($total_segundos / 3600);


// Contadores de Colaboradores
$total_ativos = $conn->query("SELECT COUNT(*) FROM usuarios WHERE status_conta = 'Ativo' AND visibilidade != 'fantasma'")->fetch_row()[0];
$total_inativos = $conn->query("SELECT COUNT(*) FROM usuarios WHERE status_conta != 'Ativo' AND visibilidade != 'fantasma'")->fetch_row()[0];

// Verificar credenciais que vencem em 30 dias (apenas colaboradores ativos)
$sql_alerta_credencial = "SELECT u.matricula, u.nome_completo, t.venc_credencial, 
                         DATEDIFF(t.venc_credencial, CURDATE()) as dias_restantes
                         FROM usuarios u
                         INNER JOIN seguranca_treinamentos t ON u.matricula = t.matricula
                         WHERE u.status_conta = 'Ativo' 
                         AND u.visibilidade != 'fantasma'
                         AND t.venc_credencial BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                         GROUP BY u.matricula
                         ORDER BY t.venc_credencial ASC";
$result_alerta = $conn->query($sql_alerta_credencial);
$alertas_credencial = [];
while ($row = $result_alerta->fetch_assoc()) {
    $alertas_credencial[] = $row;
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SESMT | Matriz de Qualificação</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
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
            --mist:       #8899AA;
            --cloud:      #CDD5E0;
            --white:      #F0F4F8;
            --line:       rgba(200,169,110,0.15);
            --danger:     #D94F4F;
            --danger-bg:  rgba(217,79,79,0.1);
            --success:    #4CAF50;
            --success-bg: rgba(76,175,80,0.1);
            --info:       #5B9BD5;
            --info-bg:    rgba(91,155,213,0.1);
            --warn:       #E0A84F;
            --warn-bg:    rgba(224,168,79,0.1);
        }

        html, body {
            font-family: 'Barlow', sans-serif;
            background: var(--ink);
            color: var(--cloud);
            min-height: 100vh;
        }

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

        /* ── HEADER ── */
        .page-header {
            position: relative;
            z-index: 10;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 1.25rem 2rem;
            background: var(--slate);
            border-bottom: 1px solid var(--line);
            flex-wrap: wrap;
            gap: 0.75rem;
        }

        .brand-mark { display: flex; align-items: baseline; gap: 0.75rem; }
        .brand-mark .sigm {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 1.75rem;
            font-weight: 700;
            color: var(--ore);
            letter-spacing: -0.02em;
            line-height: 1;
        }
        .brand-mark .divider-v {
            width: 1px; height: 20px;
            background: var(--line);
            align-self: center;
        }
        .brand-mark .page-title {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 1rem;
            font-weight: 600;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            color: var(--mist);
        }

        /* ── BUTTONS ── */
        .btn-ore {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 0.82rem;
            font-weight: 700;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            padding: 0.5rem 1.1rem;
            border-radius: 4px;
            border: none;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            transition: background 0.2s, color 0.2s, border-color 0.2s;
            text-decoration: none;
        }
        .btn-ore.primary { background: var(--ore); color: var(--ink); }
        .btn-ore.primary:hover { background: var(--ore-dk); color: var(--ink); }
        .btn-ore.ghost {
            background: transparent;
            color: var(--mist);
            border: 1px solid rgba(200,169,110,0.2);
        }
        .btn-ore.ghost:hover { border-color: var(--ore); color: var(--ore); }

        /* ── PAGE BODY ── */
        .page-wrapper {
            position: relative;
            z-index: 1;
            padding: 2rem;
        }

        /* ── STAT CARDS ── */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .stat-card {
            background: var(--slate);
            border: 1px solid var(--line);
            border-radius: 6px;
            padding: 1.1rem 1.3rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: relative;
            overflow: hidden;
            animation: fadeUp 0.4s ease both;
        }
        .stat-card:nth-child(1) { animation-delay: 0.05s; }
        .stat-card:nth-child(2) { animation-delay: 0.10s; }
        .stat-card:nth-child(3) { animation-delay: 0.15s; }
        .stat-card:nth-child(4) { animation-delay: 0.20s; }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 2px;
        }
        .stat-card.green::before  { background: var(--success); }
        .stat-card.gray::before   { background: var(--mist); }
        .stat-card.red::before    { background: var(--danger); }
        .stat-card.gold::before   { background: var(--warn); }

        .stat-card .label {
            font-size: 0.65rem;
            font-weight: 600;
            letter-spacing: 0.15em;
            text-transform: uppercase;
            color: var(--mist);
            margin-bottom: 0.35rem;
        }
        .stat-card .value {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 2rem;
            font-weight: 700;
            line-height: 1;
            letter-spacing: -0.02em;
        }
        .stat-card.green .value  { color: var(--success); }
        .stat-card.gray .value   { color: var(--mist); }
        .stat-card.red .value    { color: var(--danger); }
        .stat-card.gold .value   { color: var(--warn); }

        .stat-card .icon {
            font-size: 2.25rem;
            opacity: 0.13;
        }
        .stat-card.green .icon  { color: var(--success); }
        .stat-card.gray .icon   { color: var(--mist); }
        .stat-card.red .icon    { color: var(--danger); }
        .stat-card.gold .icon   { color: var(--warn); }
        .stat-card.clickable { cursor: pointer; }
        .stat-card.clickable:hover { transform: translateY(-1px); }

        /* ── ALERT BANNER ── */
        .alert-banner {
            background: var(--slate);
            border: 1px solid rgba(224,168,79,0.3);
            border-left: 3px solid var(--warn);
            border-radius: 6px;
            padding: 1.1rem 1.4rem;
            margin-bottom: 1.5rem;
            animation: fadeUp 0.4s 0.15s ease both;
        }
        .alert-banner .alert-head {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            margin-bottom: 0.75rem;
        }
        .alert-banner .alert-head i {
            color: var(--warn);
            font-size: 1.1rem;
        }
        .alert-banner .alert-head strong {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 0.9rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--warn);
        }
        .alert-banner p {
            font-size: 0.8rem;
            color: var(--mist);
            margin-bottom: 0.5rem;
        }
        .alert-banner ul {
            list-style: none;
            padding: 0;
            margin: 0;
            display: flex;
            flex-wrap: wrap;
            gap: 0.4rem;
        }
        .alert-banner ul li {
            background: var(--warn-bg);
            border: 1px solid rgba(224,168,79,0.2);
            border-radius: 4px;
            padding: 0.35rem 0.75rem;
            font-size: 0.78rem;
            color: var(--cloud);
        }
        .alert-banner ul li strong { color: var(--warn); }

        /* ── MSG ALERTS ── */
        .msg-alert {
            padding: 0.75rem 1rem;
            border-radius: 4px;
            font-size: 0.85rem;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .msg-success { background: var(--success-bg); border: 1px solid rgba(76,175,80,0.25); color: #8FD493; }
        .msg-danger  { background: var(--danger-bg);  border: 1px solid rgba(217,79,79,0.25);  color: #F4A0A0; }

        /* ── PANEL ── */
        .panel {
            background: var(--slate);
            border: 1px solid var(--line);
            border-radius: 6px;
            overflow: hidden;
            animation: fadeUp 0.4s 0.25s ease both;
        }
        .panel-header {
            padding: 1rem 1.5rem;
            border-bottom: 1px solid var(--line);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            flex-wrap: wrap;
        }
        .panel-title {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 1rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--white);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        /* ── SEARCH ── */
        .search-wrap { position: relative; min-width: 220px; }
        .search-wrap i {
            position: absolute; left: 0.75rem; top: 50%;
            transform: translateY(-50%);
            color: var(--mist); font-size: 0.85rem;
        }
        .search-wrap input {
            width: 100%;
            background: var(--steel);
            border: 1px solid rgba(200,169,110,0.15);
            border-radius: 4px;
            padding: 0.5rem 1rem 0.5rem 2rem;
            font-family: 'Barlow', sans-serif;
            font-size: 0.85rem;
            color: var(--white);
            outline: none;
            transition: border-color 0.2s;
        }
        .search-wrap input::placeholder { color: rgba(136,153,170,0.45); }
        .search-wrap input:focus { border-color: var(--ore); }

        .filter-summary {
            margin-top: 1rem;
            background: rgba(91,155,213,0.08);
            border: 1px solid rgba(91,155,213,0.22);
            border-radius: 6px;
            padding: 0.9rem 1rem;
            color: var(--cloud);
            font-size: 0.86rem;
            line-height: 1.6;
        }

        /* ── TABLE ── */
        .table-wrap { overflow-x: auto; }

        table.ore-table {
            width: 100%;
            border-collapse: collapse;
        }
        table.ore-table thead tr {
            background: var(--steel);
            border-bottom: 1px solid var(--line);
        }
        table.ore-table thead th {
            font-size: 0.63rem;
            font-weight: 600;
            letter-spacing: 0.15em;
            text-transform: uppercase;
            color: var(--mist);
            padding: 0.7rem 0.85rem;
            white-space: nowrap;
            border: none;
        }
        table.ore-table tbody tr {
            border-bottom: 1px solid rgba(200,169,110,0.06);
            transition: background 0.15s;
        }
        table.ore-table tbody tr:hover { background: rgba(200,169,110,0.035); }
        table.ore-table tbody td {
            padding: 0.6rem 0.85rem;
            font-size: 0.82rem;
            color: var(--cloud);
            border: none;
            vertical-align: middle;
        }

        /* Section separator rows */
        .section-row td {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 0.65rem;
            font-weight: 700;
            letter-spacing: 0.2em;
            text-transform: uppercase;
            padding: 0.45rem 0.85rem !important;
            border: none !important;
        }
        .section-row.ativos td  { color: var(--success); background: rgba(76,175,80,0.06) !important; border-top: 1px solid rgba(76,175,80,0.15) !important; }
        .section-row.inativos td { color: var(--mist);   background: rgba(136,153,170,0.05) !important; border-top: 1px solid rgba(136,153,170,0.1) !important; }

        /* Training cell */
        .treino-cell { font-size: 0.72rem; line-height: 1.6; color: var(--mist); }
        .treino-cell span { display: block; }

        /* ── STATUS PILLS ── */
        .pill {
            display: inline-block;
            font-size: 0.62rem;
            font-weight: 700;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            padding: 0.2rem 0.55rem;
            border-radius: 3px;
        }
        .pill-blocked  { background: var(--danger-bg);  color: var(--danger); }
        .pill-critical { background: rgba(176,42,55,0.15); color: #E57373; }
        .pill-warn     { background: var(--warn-bg);    color: var(--warn); }
        .pill-ok       { background: var(--success-bg); color: var(--success); }

        /* Date cells */
        .date-expired { color: var(--danger); font-weight: 600; }
        .date-ok      { color: var(--info); }

        /* Collab name cell */
        .collab-name  { font-weight: 600; color: var(--white); font-size: 0.85rem; cursor: pointer; }
        .collab-setor { font-size: 0.7rem; color: var(--mist); margin-top: 1px; }
        .curso-resumo-nome { color: var(--ore); text-decoration: none; cursor: pointer; }
        .curso-resumo-nome:hover { text-decoration: underline; }
        .row-highlight { animation: highlightRow 2s ease forwards; }

        @keyframes highlightRow {
            0% { background: rgba(255, 255, 255, 0.15); }
            100% { background: transparent; }
        }

        /* Action buttons */
        .action-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 30px; height: 30px;
            border-radius: 4px;
            border: 1px solid var(--line);
            background: var(--steel);
            color: var(--mist);
            font-size: 0.85rem;
            cursor: pointer;
            transition: background 0.15s, color 0.15s, border-color 0.15s;
            text-decoration: none;
        }
        .action-btn:hover { background: var(--ore-lt); color: var(--ore); border-color: rgba(200,169,110,0.35); }
        .action-btn.warn:hover { background: var(--warn-bg); color: var(--warn); border-color: rgba(224,168,79,0.3); }

        /* ── MODALS ── */
        .modal-content {
            background: var(--slate) !important;
            border: 1px solid var(--line) !important;
            border-radius: 6px !important;
            color: var(--cloud) !important;
        }
        .modal-header {
            border-bottom: 1px solid var(--line) !important;
            padding: 1rem 1.5rem !important;
            background: var(--steel) !important;
        }
        .modal-header .modal-title {
            font-family: 'Barlow Condensed', sans-serif !important;
            font-size: 1rem !important;
            font-weight: 700 !important;
            letter-spacing: 0.08em !important;
            text-transform: uppercase !important;
            color: var(--white) !important;
        }
        .modal-header .btn-close { filter: invert(1) opacity(0.5); }
        .modal-header .btn-close:hover { opacity: 1; filter: invert(1); }
        .modal-body { padding: 1.5rem !important; }
        .modal-footer {
            border-top: 1px solid var(--line) !important;
            background: var(--steel) !important;
            padding: 1rem 1.5rem !important;
        }

        /* Form labels */
        .modal label, .mini-label {
            font-size: 0.63rem !important;
            font-weight: 700 !important;
            letter-spacing: 0.15em !important;
            text-transform: uppercase !important;
            color: var(--mist) !important;
            margin-bottom: 0.3rem !important;
            display: block !important;
        }

        /* Inputs / selects in modals */
        .modal input[type="text"],
        .modal input[type="date"],
        .modal input[type="number"],
        .modal select,
        .modal textarea {
            background: var(--steel) !important;
            border: 1px solid rgba(200,169,110,0.15) !important;
            border-radius: 4px !important;
            color: var(--white) !important;
            font-family: 'Barlow', sans-serif !important;
            font-size: 0.875rem !important;
            padding: 0.55rem 0.85rem !important;
            width: 100% !important;
            outline: none !important;
            transition: border-color 0.2s;
        }
        .modal input:focus,
        .modal select:focus { border-color: var(--ore) !important; box-shadow: none !important; }
        .modal input[readonly] { opacity: 0.55 !important; }
        .modal input::placeholder { color: rgba(136,153,170,0.4) !important; }
        .modal select option { background: var(--slate); color: var(--cloud); }
        .modal optgroup { background: var(--steel); color: var(--mist); font-style: normal; }

        /* Specific danger-border field */
        .modal input.border-danger { border-color: rgba(217,79,79,0.35) !important; }
        .modal input.border-danger:focus { border-color: var(--danger) !important; }

        /* Modal section divider */
        .modal hr { border-color: var(--line) !important; margin: 1.25rem 0 !important; }

        /* Curso item row */
        .curso-item {
            background: var(--steel);
            border: 1px solid var(--line) !important;
            border-radius: 4px;
            padding: 1rem !important;
            margin-bottom: 0.75rem !important;
        }
        .curso-item:last-child { margin-bottom: 0 !important; }

        /* Switch/toggle */
        .form-check.form-switch { padding-left: 2.5rem; }
        .modal .form-check-input {
            background-color: var(--steel) !important;
            border-color: var(--mist) !important;
            width: 2.25rem !important;
            height: 1.1rem !important;
        }
        .modal .form-check-input:checked {
            background-color: var(--ore) !important;
            border-color: var(--ore) !important;
        }

        /* Modal action buttons */
        .modal .btn-primary {
            background: var(--ore) !important;
            color: var(--ink) !important;
            border: none !important;
            font-family: 'Barlow Condensed', sans-serif !important;
            font-weight: 700 !important;
            letter-spacing: 0.1em !important;
            text-transform: uppercase !important;
        }
        .modal .btn-primary:hover { background: var(--ore-dk) !important; }
        .modal .btn-secondary {
            background: transparent !important;
            color: var(--mist) !important;
            border: 1px solid rgba(200,169,110,0.2) !important;
            font-family: 'Barlow Condensed', sans-serif !important;
            letter-spacing: 0.08em !important;
            text-transform: uppercase !important;
        }
        .modal .btn-secondary:hover { color: var(--cloud) !important; }
        .modal .btn-success {
            background: var(--success-bg) !important;
            color: var(--success) !important;
            border: 1px solid rgba(76,175,80,0.3) !important;
            font-family: 'Barlow Condensed', sans-serif !important;
            font-weight: 700 !important;
            font-size: 0.78rem !important;
            letter-spacing: 0.08em !important;
        }
        .modal .btn-success:hover { background: rgba(76,175,80,0.18) !important; }
        .modal .btn-outline-danger {
            background: transparent !important;
            color: var(--danger) !important;
            border: 1px solid rgba(217,79,79,0.3) !important;
            font-size: 0.8rem !important;
        }
        .modal .btn-outline-danger:hover { background: var(--danger-bg) !important; }

        /* Collaborator name badge inside modal */
        #nome_colab_loader {
            font-size: 0.8rem !important;
            color: var(--success) !important;
            min-height: 20px;
        }

        /* Curso section header */
        .curso-section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 0.85rem;
        }
        .curso-section-header span {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 0.8rem;
            font-weight: 700;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            color: var(--ore);
            display: flex;
            align-items: center;
            gap: 0.4rem;
        }

        /* ── SCROLLBAR ── */
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: var(--ink); }
        ::-webkit-scrollbar-thumb { background: var(--steel); border-radius: 3px; }
        ::-webkit-scrollbar-thumb:hover { background: var(--mist); }

        /* ── ANIMATIONS ── */
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(10px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: 1fr 1fr; }
            .page-header { padding: 1rem; }
            .page-wrapper { padding: 1rem; }
        }
    </style>
</head>
<body>


<!-- ── HEADER ── -->
<header class="page-header">
    <div class="brand-mark">
        <span class="sigm">PLUS MINERAL</span>
        <span class="divider-v"></span>
        <span class="page-title"><i class="bi bi-shield-shaded me-1"></i>Engenharia de Segurança — SESMT</span>
    </div>
    <div style="display:flex;gap:0.5rem;align-items:center;flex-wrap:wrap;">
        <a href="../dashboard.php" class="btn-ore ghost"><i class="bi bi-house-door"></i> Início</a>
        <button class="btn-ore primary" data-bs-toggle="modal" data-bs-target="#modalNovoTreinamento">
            <i class="bi bi-patch-check-fill"></i> Nova Capacitação
        </button>
        <a href="gerir_validade_epi.php" class="btn-ore ghost">
            <i class="bi bi-calendar-range"></i> Gerenciar Validade EPI
        </a>
        <a href="inspecao_epi.php" class="btn-ore primary" style="font-size:0.75rem;">
            <i class="bi bi-shield-check"></i> Inspeção de EPI
        </a>
    </div>
</header>

    <div class="page-wrapper">

    <!-- ── FLASH MESSAGES ── -->
    <?php if(isset($_GET['msg'])): ?>
    <div class="msg-alert <?= strpos($_GET['msg'], 'sucesso') !== false ? 'msg-success' : 'msg-danger' ?>">
        <?php
            if($_GET['msg'] == 'sucesso')     echo "<i class='bi bi-check-circle-fill'></i> Treinamento registrado com êxito.";
            if($_GET['msg'] == 'sucesso_del') echo "<i class='bi bi-check-circle-fill'></i> Registro removido do prontuário.";
            if($_GET['msg'] == 'erro_db')     echo "<i class='bi bi-x-circle-fill'></i> Não foi possível gravar. Tente novamente.";
            if($_GET['msg'] == 'campos_vazio')echo "<i class='bi bi-x-circle-fill'></i> Preencha todos os campos obrigatórios.";
        ?>
    </div>
    <?php endif; ?>

    <!-- ── CREDENTIAL ALERT ── -->
    <?php if(!empty($alertas_credencial)): ?>
    <div class="alert-banner">
        <div class="alert-head">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <strong>Credenciais próximas do vencimento</strong>
        </div>
        <p>Os colaboradores abaixo vencerão nos próximos 30 dias:</p>
        <ul>
            <?php foreach($alertas_credencial as $alerta): ?>
            <li>
                <strong><?= htmlspecialchars($alerta['nome_completo']) ?></strong>
                &nbsp;·&nbsp; Mat: <?= htmlspecialchars($alerta['matricula']) ?>
                &nbsp;·&nbsp; Vence em <strong><?= date('d/m/Y', strtotime($alerta['venc_credencial'])) ?></strong>
                (<?= $alerta['dias_restantes'] ?> dias)
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

     <!-- ── STAT CARDS ── -->
    <div class="stats-grid">
        <div class="stat-card green">
            <div>
                <div class="label">Ativos</div>
                <div class="value"><?= $total_ativos ?></div>
            </div>
            <i class="bi bi-person-check icon"></i>
        </div>
        <div class="stat-card gray">
            <div>
                <div class="label">Inativos</div>
                <div class="value"><?= $total_inativos ?></div>
            </div>
            <i class="bi bi-person-x icon"></i>
        </div>
        <div class="stat-card red clickable" onclick="filtrarBloqueadosAtivos()" role="button" title="Mostrar colaboradores ativos bloqueados">
            <div>
                <div class="label">Bloqueados / Vencidos</div>
                <div class="value"><?= $total_vencidos ?></div>
            </div>
            <i class="bi bi-shield-x icon"></i>
        </div>
        <div class="stat-card gold">
            <div>
                <div class="label">Investimento (Horas)</div>
                <div class="value"><?= number_format($total_horas_formatado, 0, ',', '.') ?><span style="font-size:1rem;font-weight:400;color:var(--mist);margin-left:2px;">h</span></div>
            </div>
            <i class="bi bi-clock-history icon"></i>
        </div>
    </div>


    <!-- ── MAIN PANEL ── -->
    <div class="panel">
        <div class="panel-header">
            <span class="panel-title"><i class="bi bi-grid-3x3-gap"></i> Matriz de Qualificação</span>
            <div class="search-wrap">
                <i class="bi bi-search"></i>
                <input type="text" id="filtroMatriz" placeholder="Filtrar colaborador...">
            </div>
            <div class="search-wrap">
                <i class="bi bi-list-ul"></i>
                <input type="text" id="filtroCurso" placeholder="Filtrar curso...">
            </div>
            <div class="search-wrap">
                <i class="bi bi-hourglass-split"></i>
                <select id="filtroPrazo" class="form-select form-select-sm">
                    <option value="">Todos os prazos</option>
                    <option value="31_60">&gt;31 a 60 dias</option>
                    <option value="lt30">&lt;30 dias</option>
                </select>
            </div>
        </div>
        <div id="cursoResumo" class="filter-summary" style="display:none;">
            <span id="cursoResumoTexto"></span>
        </div>
        <div class="table-wrap">
            <table class="ore-table">
                <thead>
                    <tr>
                        <th style="text-align:center;">Matrícula</th>
                        <th>Colaborador / Setor</th>
                        <th>Capacitações (NR/POP)</th>
                        <th style="text-align:center;">CNH</th>
                        <th style="text-align:center;">Venc. CNH</th>
                        <th style="text-align:center;">Venc. Credencial</th>
                        <th style="text-align:center;">Status</th>
                        <th style="text-align:center;">Ações</th>
                    </tr>
                </thead>
                <tbody id="corpoMatriz">
                    <?php
                    $current_status = '';
                    while($row = $dados->fetch_assoc()):
                        $vencido_cnh  = (!empty($row['venc_cnh'])        && strtotime($row['venc_cnh'])        < time());
                        $vencido_cred = (!empty($row['venc_credencial'])  && strtotime($row['venc_credencial']) < time());
                        $min_dias     = $row['min_dias_para_vencer'];
                        $dias_cred    = $row['dias_credencial'];
                        $status_atual = $row['status_conta'];
                        $bloqueado    = $vencido_cred || ($min_dias !== null && $min_dias < 0);
 
                        if ($status_atual != $current_status) {
                            $current_status = $status_atual;
                            $cls = ($status_atual == 'Ativo') ? 'ativos' : 'inativos';
                            $lbl = ($status_atual == 'Ativo') ? 'Colaboradores Ativos' : 'Colaboradores Inativos';
                            echo "<tr class='section-row $cls'><td colspan='8'><i class='bi bi-" . ($status_atual == 'Ativo' ? 'check-circle' : 'dash-circle') . " me-2'></i>$lbl</td></tr>";
                        }
                    ?>
                    <tr data-status="<?= htmlspecialchars($status_atual) ?>" data-blocked="<?= $bloqueado ? '1' : '0' ?>">
                        <td style="text-align:center;font-family:'Barlow Condensed',sans-serif;font-weight:700;color:var(--mist);font-size:0.85rem;"><?= $row['matricula'] ?></td>
                        <td>
                            <div class="collab-name"><?= htmlspecialchars($row['nome_completo']) ?></div>
                            <div class="collab-setor"><?= htmlspecialchars($row['setor']) ?></div>
                        </td>
                        <td class="treino-cell">
                            <?php if($row['treinamentos']): ?>
                                <?php foreach(explode('<br>', $row['treinamentos']) as $t): ?>
                                    <span><?= htmlspecialchars(strip_tags($t)) ?></span>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <span style="color:rgba(136,153,170,0.4);">—</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:center;">
                            <?= !empty($row['cnh_categoria']) ? '<span class="pill pill-ok" style="background:rgba(91,155,213,0.1);color:var(--info);">CAT '.$row['cnh_categoria'].'</span>' : '<span style="color:rgba(136,153,170,0.3);">—</span>' ?>
                        </td>
                        <td style="text-align:center;" class="<?= $vencido_cnh ? 'date-expired' : 'date-ok' ?>">
                            <?= !empty($row['venc_cnh']) ? date('d/m/Y', strtotime($row['venc_cnh'])) : '<span style="color:rgba(136,153,170,0.3);">—</span>' ?>
                        </td>
                        <td style="text-align:center;font-weight:600;" class="<?= $vencido_cred ? 'date-expired' : 'date-ok' ?>">
                            <?= !empty($row['venc_credencial']) ? date('d/m/Y', strtotime($row['venc_credencial'])) : '<span style="color:rgba(136,153,170,0.3);">—</span>' ?>
                        </td>
                        <td style="text-align:center;">
                            <?php
                            if($vencido_cred || ($min_dias !== null && $min_dias < 0)) {
                                echo '<span class="pill pill-blocked">Bloqueado</span>';
                            } elseif(($dias_cred !== null && $dias_cred <= 15) || ($min_dias !== null && $min_dias <= 15)) {
                                echo '<span class="pill pill-critical">Crítico</span>';
                            } elseif(($dias_cred !== null && $dias_cred <= 30) || ($min_dias !== null && $min_dias <= 30)) {
                                echo '<span class="pill pill-warn">Renovar</span>';
                            } else {
                                echo '<span class="pill pill-ok">Em Dia</span>';
                            }
                            ?>
                        </td>
                        <td style="text-align:center;">
                            <div style="display:inline-flex;gap:0.35rem;">
                                <button class="action-btn warn" onclick="editarTreinos('<?= $row['matricula'] ?>')" title="Editar Treinamentos">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <a href="gerar_credencial.php?matricula=<?= $row['matricula'] ?>" class="action-btn" title="Credencial">
                                    <i class="bi bi-person-vcard"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
 
</div><!-- /page-wrapper -->
 
 
<!-- ── MODAL: NOVO TREINAMENTO ── -->
<div class="modal fade" id="modalNovoTreinamento" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <form action="processar_treinamento.php" method="POST" class="modal-content border-0">
            <div class="modal-header">
                <span class="modal-title"><i class="bi bi-shield-check me-2" style="color:var(--ore);"></i>Registrar Capacitações SESMT</span>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <!-- Identificação -->
                <div style="display:grid;grid-template-columns:2fr 1fr 1fr 1fr;gap:1rem;margin-bottom:1.25rem;">
                    <div>
                        <label>Matrícula</label>
                        <input type="text" name="matricula" class="input_mat_trigger" required placeholder="Digite a matrícula...">
                        <div id="nome_colab_loader" style="min-height:20px;margin-top:0.3rem;font-size:0.78rem;color:var(--success);"></div>
                    </div>
                    <div>
                        <label>Categoria CNH</label>
                        <select name="cnh_categoria">
                            <option value="">N/A</option>
                            <option value="A">A</option><option value="B">B</option><option value="AB">AB</option>
                            <option value="C">C</option><option value="D">D</option><option value="E">E</option>
                        </select>
                    </div>
                    <div>
                        <label>Validade CNH</label>
                        <input type="date" name="venc_cnh">
                    </div>
                    <div>
                        <label style="color:var(--danger)!important;">Val. Credencial</label>
                        <input type="date" name="venc_credencial" class="border-danger" required>
                    </div>
                </div>
 
                <hr>
 
                <!-- Cursos -->
                <div class="curso-section-header">
                    <span><i class="bi bi-journal-check"></i> Lista de Cursos</span>
                    <button type="button" id="btnAdicionarCurso" class="btn btn-success btn-sm">
                        <i class="bi bi-plus-lg me-1"></i> Adicionar Curso
                    </button>
                </div>
 
                <div id="container-cursos">
                    <div class="curso-item row g-2">
                        <div class="col-md-4">
                            <label class="mini-label">Treinamento</label>
                            <?= renderSelectTreinamento('nome_treinamento[]') ?>
                        </div>
                        <div class="col-md-2">
                            <label class="mini-label">Realização</label>
                            <input type="date" name="data_treinamento[]" required>
                        </div>
                        <div class="col-md-2">
                            <label class="mini-label">Vencimento</label>
                            <input type="date" name="data_vencimento[]" required>
                        </div>
                        <div class="col-md-2">
                            <label class="mini-label">Carga H.</label>
                            <input type="text" name="carga_horaria[]" placeholder="08:00h">
                        </div>
                        <div class="col-md-2">
                            <label class="mini-label">Bloqueia Cred.</label>
                            <div class="form-check form-switch" style="margin-top:0.4rem;">
                                <input type="hidden" name="bloqueia_credencial[]" value="0">
                                <input type="checkbox" name="bloqueia_credencial[]" class="form-check-input bloqueia-credencial" value="1">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Salvar no Prontuário</button>
            </div>
        </form>
    </div>
</div>
 
<!-- ── MODAL: EDITAR TREINAMENTO ── -->
<div class="modal fade" id="modalEditarTreinamento" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <form action="processar_treinamento.php" method="POST" class="modal-content border-0">
            <div class="modal-header">
                <span class="modal-title"><i class="bi bi-pencil-square me-2" style="color:var(--ore);"></i>Editar Capacitações SESMT</span>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="editar_matricula" id="editar_matricula">
                <div style="display:grid;grid-template-columns:2fr 1fr 1fr 1fr;gap:1rem;margin-bottom:1.25rem;">
                    <div>
                        <label>Matrícula</label>
                        <input type="text" id="editar_matricula_display" readonly>
                    </div>
                    <div>
                        <label>Categoria CNH</label>
                        <select name="cnh_categoria" id="editar_cnh_categoria">
                            <option value="">N/A</option>
                            <option value="A">A</option><option value="B">B</option><option value="AB">AB</option>
                            <option value="C">C</option><option value="D">D</option><option value="E">E</option>
                        </select>
                    </div>
                    <div>
                        <label>Validade CNH</label>
                        <input type="date" name="venc_cnh" id="editar_venc_cnh">
                    </div>
                    <div>
                        <label style="color:var(--danger)!important;">Val. Credencial</label>
                        <input type="date" name="venc_credencial" id="editar_venc_credencial" class="border-danger" required>
                    </div>
                </div>
 
                <hr>
 
                <div class="curso-section-header">
                    <span><i class="bi bi-journal-check"></i> Lista de Cursos</span>
                    <button type="button" id="btnAdicionarCursoEditar" class="btn btn-success btn-sm">
                        <i class="bi bi-plus-lg me-1"></i> Adicionar Curso
                    </button>
                </div>
 
                <div id="container-cursos-editar">
                    <!-- filled dynamically -->
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" name="editar" class="btn btn-primary">Atualizar Prontuário</button>
            </div>
        </form>
    </div>
</div>
 
<?php
// Helper renderSelectTreinamento() definido em ../treinamentos/cursos_segurança.php (incluído acima)
 ?>
 
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
 
<script>
/* ── TRAINING SELECT HTML (mirror of PHP for JS-built rows) ── */
const selectHtml = `<select name="nome_treinamento[]" class="form-select form-select-sm" required>
    <option value="">Selecione...</option>
    <optgroup label="Normas Regulamentadoras (NRs)">
        <option value="NR 01 - Integração ao Ambiente da Mineração">NR 01 - Integração ao Ambiente da Mineração</option>
        <option value="NR 06 - Equipamentos de Proteção (EPI)">NR 06 - Equipamentos de Proteção (EPI)</option>
        <option value="NR 10 - Segurança em Eletricidade">NR 10 - Segurança em Eletricidade</option>
        <option value="NR 11 - Transporte e Movimentação">NR 11 - Transporte e Movimentação</option>
        <option value="NR 12 - Máquinas e Equip. - TCM / básico">NR 12 - TCM</option>
        <option value="NR 12 - Ferramentas Eletroportáteis - Parafusadeira">NR 12 - Parafusadeira</option>
        <option value="NR 12 - Ferramentas Eletroportáteis - Lixadeira / Esmerilhadeira">NR 12 - Lixadeira / Esmerilhadeira</option>
        <option value="NR 18 - PTA">NR 18 - PTA</option>
        <option value="NR 22 - Segurança na Mineração">NR 22 - Segurança na Mineração</option>
        <option value="NR 34 - Kit Oxicorte">NR 34 - Kit Oxicorte</option>
        <option value="NR 34 - Máquina de Solda">NR 34 - Máquina de Solda</option>
        <option value="NR 35 - Trabalho em Altura">NR 35 - Trabalho em Altura</option>
    </optgroup>
    <optgroup label="Capacitações e POPs">
        <option value="Direção Defensiva">Direção Defensiva</option>
        <option value="Política de Trânsito">Política de Trânsito</option>
        <option value="ASO">ASO (Saúde Ocupacional)</option>
        <option value="Materiais Perigosos">Materiais Perigosos (HAZMAT)</option>
        <option value="Brigada">Brigada de Incêndio</option>
        <option value="Bloqueio Energia">Bloqueio de Energias Perigosas</option>
        <option value="Ferramental">Manuseio de Ferramental</option>
        <option value="Procedimento com Estilete - POP Ferramentas">Procedimento com Estilete - POP Ferramentas</option>
        <option value="Trabalho a quente (POP Itaminas)">Trabalho a quente (POP Itaminas)</option>
        <option value="PAE">PAE - Plano de Atendimento de Emergência</option>
    </optgroup>
</select>`;
 
/* ── HELPERS ── */
function buildCursoRow(treino = null) {
    const id   = treino ? treino.id : '';
    const dt   = treino ? treino.data_treinamento : '';
    const dv   = treino ? treino.data_vencimento  : '';
    const ch   = treino ? treino.carga_horaria    : '';
    const blk  = treino && treino.bloqueia_credencial == 1;
    const show = treino ? 'flex' : 'none';
 
    return `<div class="curso-item row g-2">
        <input type="hidden" name="treino_id[]" value="${id}">
        <div class="col-md-4">
            <label class="mini-label">Treinamento</label>
            ${selectHtml}
        </div>
        <div class="col-md-2">
            <label class="mini-label">Realização</label>
            <input type="date" name="data_treinamento[]" value="${dt}" required>
        </div>
        <div class="col-md-2">
            <label class="mini-label">Vencimento</label>
            <input type="date" name="data_vencimento[]" value="${dv}" required>
        </div>
        <div class="col-md-2">
            <label class="mini-label">Carga H.</label>
            <input type="text" name="carga_horaria[]" value="${ch}" placeholder="08:00h">
        </div>
        <div class="col-md-1">
            <label class="mini-label">Bloqueia</label>
            <div class="form-check form-switch" style="margin-top:0.4rem;">
                <input type="hidden" name="bloqueia_credencial[]" value="0">
                <input type="checkbox" name="bloqueia_credencial[]" class="form-check-input bloqueia-credencial" value="1" ${blk ? 'checked' : ''}>
            </div>
        </div>
        <div class="col-md-1 d-flex align-items-end">
            <button type="button" class="btn btn-outline-danger btn-sm w-100 btn-remover-curso" style="display:${show};">
                <i class="bi bi-trash"></i>
            </button>
        </div>
    </div>`;
}
 
function calcularValidadeCredencial(containerSel, inputSel) {
    let datas = [];
    $(containerSel + ' .curso-item').each(function() {
        if($(this).find('.bloqueia-credencial').is(':checked')) {
            const d = $(this).find('input[name^="data_vencimento"]').val();
            if(d) datas.push(d);
        }
    });
    datas.sort();
    $(inputSel).val(datas.length > 0 ? datas[0] : '');
}
 
function atualizarNomesCursos(containerSel) {
    $(containerSel + ' .curso-item').each(function(i) {
        $(this).find('input, select').each(function() {
            const name = $(this).attr('name');
            if(!name) return;
            const base = name.replace(/\[\d*\]$/, '').replace(/\[\]$/, '');
            $(this).attr('name', `${base}[${i}]`);
        });
    });
}
 
$(document).ready(function() {
 
    /* Matrícula lookup */
    $('.input_mat_trigger').on('change', function() {
        const mat = $(this).val();
        if(!mat) return;
        $.getJSON('../almoxarifado/buscar_dados.php?acao=usuario&matricula=' + mat, function(data) {
            if(data.nome) {
                $('#nome_colab_loader').html('<i class="bi bi-check-circle-fill me-1"></i>' + data.nome);
            } else {
                $('#nome_colab_loader').html('<span style="color:var(--danger);"><i class="bi bi-x-circle me-1"></i>Não localizado!</span>');
                $('.input_mat_trigger').val('').focus();
            }
        });
    });
 
    /* Add course — Novo */
    $('#btnAdicionarCurso').on('click', function() {
        $('#container-cursos').append(buildCursoRow());
        atualizarNomesCursos('#container-cursos');
    });
 
    /* Add course — Editar */
    $('#btnAdicionarCursoEditar').on('click', function() {
        adicionarCursoEditar();
    });
 
    /* Remove course */
    $(document).on('click', '.btn-remover-curso', function() {
        $(this).closest('.curso-item').remove();
        setTimeout(() => {
            calcularValidadeCredencial('#container-cursos', 'input[name="venc_credencial"]');
            calcularValidadeCredencial('#container-cursos-editar', '#editar_venc_credencial');
        }, 50);
        atualizarNomesCursos('#container-cursos');
        atualizarNomesCursos('#container-cursos-editar');
    });
 
    /* Auto-fill expiry +1 year from training date */
    $(document).on('change', 'input[name^="data_treinamento"]', function() {
        const d = new Date($(this).val());
        if(isNaN(d.getTime())) return;
        d.setFullYear(d.getFullYear() + 1);
        $(this).closest('.curso-item').find('input[name^="data_vencimento"]').val(d.toISOString().split('T')[0]);
    });
 
    /* Recalculate credential validity on any change */
    $(document).on('change', '#container-cursos .bloqueia-credencial, #container-cursos input[name^="data_vencimento"]', function() {
        calcularValidadeCredencial('#container-cursos', 'input[name="venc_credencial"]');
    });
    $(document).on('change', '#container-cursos-editar .bloqueia-credencial, #container-cursos-editar input[name^="data_vencimento"]', function() {
        calcularValidadeCredencial('#container-cursos-editar', '#editar_venc_credencial');
    });
 
    /* Table filter */
    function updateSectionVisibility() {
        $('#corpoMatriz tr.section-row').each(function() {
            const $section = $(this);
            let show = false;
            let $next = $section.next();
            while($next.length && !$next.hasClass('section-row')) {
                if($next.is(':visible')) { show = true; break; }
                $next = $next.next();
            }
            $section.toggle(show);
        });
    }

    function scrollToRow($row) {
        if(!$row.length) return;
        $row[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
        $row.addClass('row-highlight');
        setTimeout(() => $row.removeClass('row-highlight'), 2200);
    }

    function rowMatchesPrazo(prazo, $row) {
        const hoje = new Date();
        let ok = false;
        $row.find('.treino-cell span').each(function() {
            const texto = $(this).text();
            const match = texto.match(/Venc\s*[:]?[ \t]*(\d{2}\/\d{2}\/\d{4})/i);
            if(!match) return;
            const parts = match[1].split('/');
            const date = new Date(`${parts[2]}-${parts[1]}-${parts[0]}`);
            const diff = Math.ceil((date - hoje) / (1000 * 60 * 60 * 24));
            if(prazo === '31_60' && diff > 31 && diff <= 60) ok = true;
            if(prazo === 'lt30' && diff < 30) ok = true;
        });
        return ok;
    }

    function findRowByCollaborator(name) {
        let $target = null;
        $('#corpoMatriz tr').each(function() {
            const $row = $(this);
            if($row.hasClass('section-row')) return;
            if($row.find('.collab-name').text().trim() === name) {
                $target = $row;
                return false;
            }
        });
        return $target;
    }

    function formatCountText(label, value) {
        return `<strong>${label}:</strong> ${value}`;
    }

    function atualizarResumoCurso() {
        const curso = $('#filtroCurso').val().trim();
        if(!curso) {
            $('#cursoResumo').hide();
            return;
        }

        let total = 0;
        const nomes60 = new Set();
        const nomes30 = new Set();
        const cursoLower = curso.toLowerCase();
        const hoje = new Date();

        $('#corpoMatriz tr').each(function() {
            const $row = $(this);
            if($row.hasClass('section-row')) return;
            const trainingLines = $row.find('.treino-cell span');
            let rowHasCourse = false;
            const nomeColaborador = $row.find('.collab-name').text().trim();

            trainingLines.each(function() {
                const linha = $(this).text();
                const linhaLower = linha.toLowerCase();
                if(!linhaLower.includes(cursoLower)) return;
                rowHasCourse = true;
                const match = linha.match(/Venc\s*[:]?\s*(\d{2}\/\d{2}\/\d{4})/i);
                if(match) {
                    const parts = match[1].split('/');
                    const date = new Date(`${parts[2]}-${parts[1]}-${parts[0]}`);
                    const diff = Math.ceil((date - hoje) / (1000 * 60 * 60 * 24));
                    if(diff >= 0 && diff <= 60) nomes60.add(nomeColaborador);
                    if(diff >= 0 && diff <= 30) nomes30.add(nomeColaborador);
                }
            });

            if(rowHasCourse) {
                total++;
            }
        });

        const summary = [];
        const lista60 = Array.from(nomes60).sort();
        const lista30 = Array.from(nomes30).sort();
        const lista60html = lista60.length ? lista60.map(name => `<a href="#" class="curso-resumo-nome" data-colab="${name}">${name}</a>`).join(', ') : 'Nenhum';
        const lista30html = lista30.length ? lista30.map(name => `<a href="#" class="curso-resumo-nome" data-colab="${name}">${name}</a>`).join(', ') : 'Nenhum';

        summary.push(formatCountText(`Funcionários com "${curso}"`, total));
        summary.push(formatCountText('Vencimento em até 60 dias', nomes60.size));
        summary.push(formatCountText('Vencimento em até 30 dias', nomes30.size));
        summary.push(`<div><strong>60 dias:</strong> ${lista60html}</div>`);
        summary.push(`<div><strong>30 dias:</strong> ${lista30html}</div>`);

        $('#cursoResumoTexto').html(summary.join(' &bull; '));
        $('#cursoResumo').show();
    }

    function applyMatrixFilters() {
        const text       = $('#filtroMatriz').val().toLowerCase();
        const curso      = $('#filtroCurso').val().toLowerCase();
        const prazo      = $('#filtroPrazo').val();

        $('#corpoMatriz tr').each(function() {
            const $row = $(this);
            if($row.hasClass('section-row')) return;
            let visible = true;
            const rowText = $row.text().toLowerCase();
            if(text && !rowText.includes(text)) visible = false;
            if(curso && !$row.find('.treino-cell').text().toLowerCase().includes(curso)) visible = false;
            if(prazo && !rowMatchesPrazo(prazo, $row)) visible = false;
            $row.toggle(visible);
        });
        updateSectionVisibility();
        atualizarResumoCurso();
    }

    $('#filtroMatriz').on('keyup', applyMatrixFilters);
    $('#filtroCurso').on('keyup', applyMatrixFilters);
    $('#filtroPrazo').on('change', applyMatrixFilters);
    $(document).on('click', '.collab-name', function() {
        const $row = $(this).closest('tr');
        scrollToRow($row);
    });
    $(document).on('click', '.curso-resumo-nome', function(e) {
        e.preventDefault();
        const nome = $(this).data('colab');
        const $row = findRowByCollaborator(nome);
        scrollToRow($row);
    });

    function filtrarBloqueadosAtivos() {
        $('#filtroMatriz').val('');
        $('#filtroCurso').val('');
        $('#filtroPrazo').val('');

        $('#corpoMatriz tr').each(function() {
            const $row = $(this);
            if($row.hasClass('section-row')) return;
            const active  = $row.data('status') === 'Ativo';
            const blocked = $row.data('blocked') == 1;
            $row.toggle(active && blocked);
        });
        updateSectionVisibility();
        atualizarResumoCurso();

        const $firstBlocked = $('#corpoMatriz tr[data-blocked="1"]:visible').first();
        scrollToRow($firstBlocked);
    }

    /* Modal init events */
    $('#modalNovoTreinamento').on('show.bs.modal', function() {
        atualizarNomesCursos('#container-cursos');
    });
    $('#modalEditarTreinamento').on('show.bs.modal', function() {
        atualizarNomesCursos('#container-cursos-editar');
    });
});
 
/* Edit function */
function editarTreinos(matricula) {
    $('#editar_matricula').val(matricula);
    $('#editar_matricula_display').val(matricula);
 
    $.getJSON('../almoxarifado/buscar_dados.php?acao=usuario&matricula=' + matricula, function(data) {
        if(data.nome) $('#editar_matricula_display').val(matricula + ' — ' + data.nome);
    });
 
    $.getJSON('buscar_treinamentos.php?matricula=' + matricula, function(data) {
        $('#container-cursos-editar').empty();
 
        if(data.treinamentos && data.treinamentos.length > 0) {
            data.treinamentos.forEach(treino => adicionarCursoEditar(treino));
        } else {
            adicionarCursoEditar();
        }
 
        $('#editar_cnh_categoria').val(data.cnh_categoria || '');
        $('#editar_venc_cnh').val(data.venc_cnh || '');
        $('#editar_venc_credencial').val(data.venc_credencial || '');
        atualizarNomesCursos('#container-cursos-editar');
    });
 
    new bootstrap.Modal(document.getElementById('modalEditarTreinamento')).show();
}
 
function adicionarCursoEditar(treino = null) {
    const $container = $('#container-cursos-editar');
    $container.append(buildCursoRow(treino));
 
    if(treino) {
        const $last = $container.find('.curso-item').last();
        $last.find('select[name^="nome_treinamento"]').val(treino.nome_treinamento);
        $last.find('input[name^="data_treinamento"]').val(treino.data_treinamento);
        $last.find('input[name^="data_vencimento"]').val(treino.data_vencimento);
        $last.find('input[name^="carga_horaria"]').val(treino.carga_horaria);
        $last.find('.bloqueia-credencial').prop('checked', treino.bloqueia_credencial == 1);
    }
 
    atualizarNomesCursos('#container-cursos-editar');
}
 
function excluirTreino(id) {
    if(confirm('Remover este registro permanentemente?')) {
        window.location.href = 'processar_treinamento.php?excluir=' + id;
    }
}
</script>

<!-- MODAL: GERENCIAR EPI -->
<div class="modal fade" id="modalGerenciarEPI" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0">
            <div class="modal-header">
                <h5 class="modal-title">Gerenciar EPI — Inspeção e Vencimento</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Matrícula</label>
                    <input type="text" id="epi_matricula" class="form-control" placeholder="Digite a matrícula do colaborador">
                </div>
                <div class="d-flex gap-2 mb-3">
                    <button id="btnBuscarEPI" class="btn btn-primary">Buscar EPIs</button>
                    <div id="epi_status" class="align-self-center text-muted"></div>
                </div>

                <div id="epi_lista"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>

<script>
function formatDate(d) {
    if(!d) return '—';
    const dt = new Date(d);
    if(isNaN(dt.getTime())) return d;
    return dt.toLocaleDateString('pt-BR');
}

$('#btnBuscarEPI').on('click', function(){
    const mat = $('#epi_matricula').val().trim();
    if(!mat) { $('#epi_status').text('Informe a matrícula.'); return; }
    $('#epi_status').text('Buscando...');
    $('#epi_lista').html('');
    $.getJSON('buscar_epi_movimentacoes.php?matricula=' + encodeURIComponent(mat), function(resp){
        $('#epi_status').text('');
        if(!resp || !resp.length) {
            $('#epi_lista').html('<div class="alert alert-warning">Nenhum EPI encontrado para essa matrícula.</div>');
            return;
        }
        let html = '<div class="list-group">';
        resp.forEach(item => {
            html += `<div class="list-group-item d-flex justify-content-between align-items-center">
                <div>
                    <strong>${item.nome}</strong><br>
                    CA: ${item.codigo_ca || 'N/A'} — Validade atual: <span class="fw-bold">${formatDate(item.data_validade_epi || item.data_previsao_devolucao)}</span>
                </div>
                <div class="text-end">
                    <button class="btn btn-sm btn-outline-secondary me-1" onclick="abrirEditarValidade(${item.id}, '${mat}', '${item.data_validade_epi || ''}')">Editar validade</button>
                    <button class="btn btn-sm btn-success" onclick="inspecionarEPI(${item.id}, '${mat}')">Inspecionar (Ok)</button>
                </div>
            </div>`;
        });
        html += '</div>';
        $('#epi_lista').html(html);
    }).fail(function(){
        $('#epi_status').text('Erro ao buscar.');
    });
});

function abrirEditarValidade(movId, matricula, valorAtual) {
    const novaData = prompt('Informe a nova validade do EPI (YYYY-MM-DD):', valorAtual || '');
    if (novaData === null) return;
    if (novaData !== '' && !/^\d{4}-\d{2}-\d{2}$/.test(novaData)) {
        alert('Formato inválido. Use YYYY-MM-DD.');
        return;
    }
    $.post('processar_epi_validade.php', { movimentacao_id: movId, data_validade_epi: novaData }, function(r) {
        try { var json = typeof r === 'object' ? r : JSON.parse(r); } catch(e){ alert('Resposta inválida'); return; }
        if (json.success) {
            alert('Validade atualizada para ' + (json.data_validade_epi ? new Date(json.data_validade_epi).toLocaleDateString('pt-BR') : 'removida'));
            $('#btnBuscarEPI').click();
        } else {
            alert('Falha: ' + (json.message||'erro'));
        }
    });
}

function carregarEPIsSetorSeguranca() {
    $('#epiSetorStatus').text('Carregando...');
    $('#epiSetorLista').html('');
    $.getJSON('buscar_epi_setor_seguranca.php', function(resp) {
        $('#epiSetorStatus').text('');
        if(!resp || !resp.length) {
            $('#epiSetorLista').html('<div class="alert alert-warning">Nenhum EPI encontrado no setor Segurança do Trabalho.</div>');
            return;
        }
        let html = '<div class="table-responsive"><table class="table table-striped table-sm"><thead><tr><th>Colaborador</th><th>EPI</th><th>Tamanho</th><th>CA</th><th>Validade</th><th>Ações</th></tr></thead><tbody>';
        resp.forEach(item => {
            const epiVal = item.data_validade_epi || '';
            html += `<tr>
                <td><strong>${item.colaborador_nome}</strong><br><small class="text-muted">Mat: ${item.usuario_matricula}</small></td>
                <td>${item.produto_nome}</td>
                <td>${item.tamanho || '—'}</td>
                <td>${item.codigo_ca || 'N/A'}</td>
                <td>${formatDate(item.validade_atual)}</td>
                <td style="white-space:nowrap;">
                    <button class="btn btn-sm btn-success me-1" onclick="inspecionarEPI(${item.id}, '${item.usuario_matricula}')"><i class="bi bi-check-lg"></i> Inspecionar</button>
                    <button class="btn btn-sm btn-outline-secondary" onclick="abrirEditarValidade(${item.id}, '${item.usuario_matricula}', '${epiVal}')"><i class="bi bi-pencil"></i></button>
                </td>
            </tr>`;
        });
        html += '</tbody></table></div>';
        $('#epiSetorLista').html(html);
    }).fail(function(){
        $('#epiSetorStatus').text('Erro ao carregar a lista.');
    });
}


function inspecionarEPI(movId, matricula) {
    if(!confirm('Confirmar inspeção: o EPI está em boas condições e terá validade extendida por +6 meses?')) return;
    $.post('processar_epi_inspecao.php', { movimentacao_id: movId, resultado: 'boa', comentario: 'Inspeção manual via dashboard' }, function(r){
        try { var json = typeof r === 'object' ? r : JSON.parse(r); } catch(e){ alert('Resposta inválida'); return; }
        if(json.success) {
            alert('Validade atualizada para ' + formatDate(json.novo_vencimento));
            $('#btnBuscarEPI').click();
            carregarEPIsSetorSeguranca();
        } else {
            alert('Falha: ' + (json.message||'erro'));
        }
    });
}
</script>

<!-- MODAL: LISTA DE EPIS DO SETOR -->
<div class="modal fade" id="modalEpiSetorSeguranca" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content border-0">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-shield-check me-2" style="color:var(--success);"></i>EPIs Ativos — Inspeção e Validade</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="epiSetorStatus" class="mb-3 text-muted"></div>
                <div id="epiSetorLista"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>
</body>
</html>