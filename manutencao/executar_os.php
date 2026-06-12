<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

$sql_lista = "SELECT id, tag_equipamento, status, prioridade_real, data_inicio 
              FROM manutencao_ordens_servico 
              WHERE status IN ('Aberta', 'Em Execução') 
              ORDER BY CASE WHEN prioridade_real = 'Urgente' THEN 1 WHEN prioridade_real = 'Alta' THEN 2 WHEN prioridade_real = 'Média' THEN 3 ELSE 4 END, data_inicio ASC";
$res_lista = $conn->query($sql_lista);

$id_selecionado = intval($_GET['id'] ?? 0);
$os             = null;
$res_equipe_os  = null;
$res_mat        = null;
$atividades     = [];
$passagens_turno = [];

if ($id_selecionado > 0) {
    $res_os = $conn->query("SELECT os.*, s.numero_controle, s.prioridade
                             FROM manutencao_ordens_servico os
                             LEFT JOIN manutencao_solicitacoes s ON os.solicitacao_id = s.id
                             WHERE os.id = $id_selecionado");
    $os = $res_os ? $res_os->fetch_assoc() : null;

    if ($os) {
        $res_equipe_os = $conn->query("SELECT u.nome_completo 
                                       FROM manutencao_os_equipe e 
                                       JOIN usuarios u ON e.usuario_id = u.id 
                                       WHERE e.os_id = $id_selecionado");

        $res_mat = $conn->query("SELECT m.*, p.nome, p.unidade_medida 
                                 FROM manutencao_os_materiais m 
                                 JOIN almoxarifado_produtos p ON m.produto_id = p.id 
                                 WHERE m.os_id = $id_selecionado");

        $raw = $os['servico_executar'] ?? $os['descricao_servico'] ?? '';
        $atividades = array_filter(array_map('trim', explode("\n", $raw)));

        $res_pass = $conn->query("SELECT * FROM manutencao_os_passagem_turno WHERE os_id = $id_selecionado ORDER BY data_hora_criacao DESC");
        if ($res_pass) $passagens_turno = $res_pass->fetch_all(MYSQLI_ASSOC);
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Painel de Execução | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow:ital,wght@0,300;0,400;0,500;0,600;1,400&family=Barlow+Condensed:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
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
            --border-soft:rgba(255,255,255,0.05);
            --success:    #4e9e6e;
            --warn:       #C8913E;
            --danger:     #D94F4F;
        }

        html { scroll-behavior: smooth; }

        body {
            font-family: 'Barlow', sans-serif;
            background: var(--ink);
            color: var(--cloud);
            height: 100vh;
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }

        /* grid background */
        body::before {
            content: '';
            position: fixed;
            inset: 0;
            background-image:
                repeating-linear-gradient(0deg, transparent, transparent 59px, rgba(255,255,255,.018) 59px, rgba(255,255,255,.018) 60px),
                repeating-linear-gradient(90deg, transparent, transparent 59px, rgba(255,255,255,.018) 59px, rgba(255,255,255,.018) 60px);
            pointer-events: none;
            z-index: 0;
        }

        /* ─── TOPBAR ─────────────────────────────────────── */
        .topbar {
            position: relative;
            z-index: 200;
            background: var(--slate);
            border-bottom: 1px solid var(--border);
            padding: 0 1.5rem;
            height: 60px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-shrink: 0;
        }
        .topbar-brand { display: flex; align-items: center; gap: .75rem; }
        .topbar-brand .sigm { font-family: 'Barlow Condensed', sans-serif; font-size: 1.6rem; font-weight: 700; color: var(--ore); }
        .topbar-brand .divider-v { width: 1px; height: 24px; background: var(--border); }
        .topbar-brand .module-name { font-family: 'Barlow Condensed', sans-serif; font-size: .8rem; font-weight: 600; letter-spacing: .18em; text-transform: uppercase; color: var(--mist); }
        .topbar-nav { display: flex; align-items: center; gap: .5rem; }
        .btn-nav {
            display: inline-flex; align-items: center; gap: .4rem;
            padding: .4rem .9rem;
            font-family: 'Barlow Condensed', sans-serif; font-size: .82rem; font-weight: 600; letter-spacing: .1em; text-transform: uppercase;
            text-decoration: none; border-radius: 4px; border: 1px solid transparent; transition: all .2s; cursor: pointer; background: transparent;
        }
        .btn-nav-ghost { color: var(--mist); border-color: var(--border-soft); }
        .btn-nav-ghost:hover { color: var(--white); border-color: var(--border); background: rgba(255,255,255,.04); }
        .btn-nav-ore { color: var(--ink); background: var(--ore); border-color: var(--ore); }
        .btn-nav-ore:hover { background: var(--ore-dk); color: var(--ink); }

        /* ─── LAYOUT ─────────────────────────────────────── */
        .page-wrap {
            position: relative;
            z-index: 1;
            display: grid;
            grid-template-columns: 300px 1fr;
            flex: 1;
            overflow: hidden;
        }

        /* ─── SIDEBAR ────────────────────────────────────── */
        .sidebar {
            background: var(--slate);
            border-right: 1px solid var(--border);
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }
        .sidebar-header {
            padding: 1rem 1.25rem;
            border-bottom: 1px solid var(--border-soft);
            flex-shrink: 0;
        }
        .sidebar-header-title {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: .78rem; font-weight: 600; letter-spacing: .18em; text-transform: uppercase;
            color: var(--mist); display: flex; align-items: center; gap: .5rem;
        }
        .sidebar-count {
            margin-top: .35rem;
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 1.5rem; font-weight: 700; color: var(--white); line-height: 1;
        }
        .sidebar-count small {
            font-family: 'Barlow', sans-serif;
            font-size: .72rem; font-weight: 400; color: var(--mist); margin-left: .35rem;
        }
        .sidebar-list { overflow-y: auto; flex: 1; }

        /* OS items */
        .os-item {
            display: block;
            text-decoration: none;
            color: inherit;
            padding: .9rem 1.1rem;
            border-bottom: 1px solid var(--border-soft);
            border-left: 3px solid transparent;
            transition: background .15s, border-color .15s;
            touch-action: manipulation;
        }
        .os-item:hover { background: rgba(255,255,255,.03); }
        .os-item.active { border-left-color: var(--ore); background: var(--ore-lt); }

        .os-item-top { display: flex; align-items: center; justify-content: space-between; margin-bottom: .3rem; }
        .os-item-num { font-family: 'Barlow Condensed', sans-serif; font-size: 1rem; font-weight: 700; color: var(--ore); }
        .os-item-tag { font-size: .82rem; font-weight: 600; color: var(--white); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .os-item-bottom { display: flex; align-items: center; justify-content: space-between; margin-top: .4rem; }
        .os-item-date { font-size: .68rem; color: var(--mist); }

        /* priority / status pills  */
        .pill {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: .62rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase;
            padding: .12rem .5rem; border-radius: 20px;
        }
        .p-urgente { background: rgba(217,79,79,.15); border: 1px solid rgba(217,79,79,.35); color: #f09090; }
        .p-alta    { background: var(--ore-lt);       border: 1px solid var(--border);         color: var(--ore); }
        .p-media   { background: rgba(99,140,230,.1); border: 1px solid rgba(99,140,230,.3);   color: #8eb0f0; }
        .p-baixa   { background: rgba(78,158,110,.1); border: 1px solid rgba(78,158,110,.3);   color: #7ecf9a; }

        .st-aberta    { background: rgba(99,140,230,.1); border: 1px solid rgba(99,140,230,.3); color: #8eb0f0; }
        .st-execucao  { background: var(--ore-lt);       border: 1px solid var(--border);        color: var(--ore); }

        /* ─── SCROLLBAR ──────────────────────────────────── */
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: var(--steel); border-radius: 3px; }
        ::-webkit-scrollbar-thumb:hover { background: var(--mist); }
        .main-panel::-webkit-scrollbar-thumb { background: var(--steel-lt); }
        .main-panel::-webkit-scrollbar-thumb:hover { background: var(--mist); }

        /* ─── MAIN ───────────────────────────────────────── */
        .main-panel { overflow-y: auto; padding: 1.5rem; display: flex; flex-direction: column; gap: 1.25rem; }

        /* empty state */
        .empty-state {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 1rem;
            color: var(--mist);
            text-align: center;
            padding: 4rem 2rem;
        }
        .empty-state i { font-size: 4rem; opacity: .15; }
        .empty-state h3 { font-family: 'Barlow Condensed', sans-serif; font-size: 1.3rem; font-weight: 700; letter-spacing: .04em; color: var(--cloud); opacity: .4; }
        .empty-state p { font-size: .82rem; max-width: 280px; line-height: 1.6; opacity: .5; }

        /* ─── OS HEADER CARD ─────────────────────────────── */
        .os-header-card {
            background: var(--slate);
            border: 1px solid var(--border);
            border-radius: 5px;
            overflow: hidden;
        }
        .os-header-band {
            background: linear-gradient(135deg, var(--steel) 0%, #1e2d44 100%);
            border-bottom: 2px solid var(--ore);
            padding: 1.1rem 1.5rem;
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 1rem;
        }
        .os-big-num { font-family: 'Barlow Condensed', sans-serif; font-size: 2.5rem; font-weight: 700; color: var(--ore); line-height: 1; }
        .os-tag { font-family: 'Barlow Condensed', sans-serif; font-size: 1.25rem; font-weight: 700; color: var(--white); margin-top: .15rem; }
        .os-control-ref { font-size: .72rem; color: var(--mist); margin-top: .15rem; letter-spacing: .06em; }
        .os-header-meta { display: flex; flex-direction: column; align-items: flex-end; gap: .5rem; }

        .os-meta-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 0; border-top: 1px solid var(--border-soft); }
        .os-meta-cell { padding: .85rem 1.25rem; border-right: 1px solid var(--border-soft); }
        .os-meta-cell:last-child { border-right: none; }
        .os-meta-label { font-size: .62rem; font-weight: 600; letter-spacing: .14em; text-transform: uppercase; color: var(--mist); margin-bottom: .25rem; }
        .os-meta-val { font-size: .88rem; font-weight: 500; color: var(--white); }

        /* ─── INFO PANELS ────────────────────────────────── */
        .info-grid { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 1rem; }

        .panel {
            background: var(--slate);
            border: 1px solid var(--border);
            border-radius: 5px;
            overflow: hidden;
        }
        .panel-header {
            padding: .75rem 1.1rem;
            border-bottom: 1px solid var(--border-soft);
            font-family: 'Barlow Condensed', sans-serif;
            font-size: .72rem; font-weight: 600; letter-spacing: .18em; text-transform: uppercase;
            color: var(--mist);
            display: flex; align-items: center; gap: .5rem;
        }
        .panel-body { padding: 1rem 1.1rem; }

        /* equipe tags */
        .member-tag {
            display: inline-flex; align-items: center; gap: .35rem;
            background: var(--steel); border: 1px solid var(--border-soft);
            border-radius: 20px; padding: .2rem .7rem;
            font-size: .78rem; color: var(--cloud);
        }
        .member-tag i { color: var(--ore); font-size: .75rem; }

        /* material list */
        .mat-row {
            display: flex; align-items: center; justify-content: space-between;
            padding: .45rem 0; border-bottom: 1px solid var(--border-soft); font-size: .82rem;
        }
        .mat-row:last-child { border-bottom: none; }
        .mat-qty {
            font-family: 'Barlow Condensed', sans-serif; font-size: .85rem; font-weight: 700;
            color: var(--ore); white-space: nowrap; margin-left: .5rem;
        }

        /* ─── CHECKLIST ──────────────────────────────────── */
        .checklist-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }

        .checklist-panel { background: var(--slate); border: 1px solid var(--border); border-radius: 5px; overflow: hidden; }
        .checklist-header {
            padding: .75rem 1.1rem;
            border-bottom: 1px solid var(--border-soft);
            display: flex; align-items: center; justify-content: space-between;
        }
        .checklist-title { font-family: 'Barlow Condensed', sans-serif; font-size: .72rem; font-weight: 600; letter-spacing: .18em; text-transform: uppercase; color: var(--mist); display: flex; align-items: center; gap: .5rem; }
        .checklist-counter { font-family: 'Barlow Condensed', sans-serif; font-size: .78rem; font-weight: 700; color: var(--mist); }
        .checklist-counter.done { color: var(--success); }

        .task-item {
            padding: .85rem 1.1rem;
            border-bottom: 1px solid var(--border-soft);
            display: grid;
            grid-template-columns: 1fr auto auto;
            align-items: center;
            gap: .75rem;
            transition: background .15s;
        }
        .task-item:last-child { border-bottom: none; }
        .task-item:hover { background: rgba(255,255,255,.02); }
        .task-desc { font-size: .84rem; color: var(--cloud); line-height: 1.4; }
        .task-timestamps { font-size: .7rem; color: var(--mist); margin-top: .2rem; font-family: 'Barlow Condensed', sans-serif; letter-spacing: .04em; }

        .check-pair { display: flex; flex-direction: column; gap: .4rem; }
        .check-label {
            display: flex; align-items: center; gap: .4rem;
            font-family: 'Barlow Condensed', sans-serif; font-size: .68rem; font-weight: 600;
            letter-spacing: .1em; text-transform: uppercase; cursor: pointer;
        }
        .check-label input[type="checkbox"] { display: none; }
        .check-box {
            width: 20px; height: 20px; border-radius: 3px;
            border: 1px solid var(--border);
            background: var(--steel);
            display: flex; align-items: center; justify-content: center;
            font-size: .7rem; color: transparent;
            transition: all .2s;
            flex-shrink: 0;
        }
        .check-label.inicio .check-box { border-color: rgba(99,140,230,.4); }
        .check-label.fim    .check-box { border-color: rgba(78,158,110,.4); }
        .check-label.inicio input:checked ~ .check-box { background: rgba(99,140,230,.25); border-color: #638ce6; color: #8eb0f0; }
        .check-label.fim    input:checked ~ .check-box { background: rgba(78,158,110,.2);  border-color: var(--success); color: #7ecf9a; }
        .check-label.inicio .check-text { color: #8eb0f0; }
        .check-label.fim    .check-text { color: #7ecf9a; }

        /* progress bar */
        .progress-bar-wrap { height: 3px; background: var(--steel); border-radius: 0; }
        .progress-bar-fill { height: 100%; background: var(--ore); border-radius: 0; transition: width .4s ease; }

        /* ─── FOTO UPLOAD ────────────────────────────────── */
        .upload-panel { background: var(--slate); border: 1px solid var(--border); border-radius: 5px; overflow: hidden; }
        .upload-zone {
            margin: 1rem;
            border: 1px dashed rgba(200,169,110,.3);
            border-radius: 4px;
            padding: 1.5rem 1rem;
            text-align: center;
            cursor: pointer;
            transition: all .2s;
        }
        .upload-zone:hover { border-color: var(--ore); background: var(--ore-lt); }
        .upload-zone i { font-size: 1.8rem; color: var(--mist); display: block; margin-bottom: .5rem; }
        .upload-zone p { font-size: .78rem; color: var(--mist); line-height: 1.5; }
        .photo-grid { display: flex; flex-wrap: wrap; gap: .5rem; padding: 0 1rem 1rem; }
        .photo-thumb {
            width: 80px; height: 80px; object-fit: cover;
            border-radius: 4px; border: 1px solid var(--border);
        }
        .photo-thumb-wrap { position: relative; }
        .photo-badge {
            position: absolute; bottom: 2px; right: 2px;
            background: var(--success); color: #fff;
            font-size: .55rem; font-family: 'Barlow Condensed', sans-serif;
            font-weight: 700; letter-spacing: .06em; text-transform: uppercase;
            padding: 1px 4px; border-radius: 2px;
        }

        /* ─── ACTION BAR ─────────────────────────────────── */
        .action-bar {
            background: var(--slate);
            border: 1px solid var(--border);
            border-radius: 5px;
            padding: 1rem 1.25rem;
            display: flex;
            align-items: center;
            gap: .75rem;
        }
        .btn-action {
            flex: 1;
            padding: .85rem 1rem;
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 1rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase;
            border: none; border-radius: 4px; cursor: pointer;
            display: flex; align-items: center; justify-content: center; gap: .5rem;
            transition: all .2s;
        }
        .btn-iniciar   { background: var(--ore);     color: var(--ink); }
        .btn-iniciar:hover   { background: var(--ore-dk); }
        .btn-finalizar { background: rgba(78,158,110,.85); color: #fff; }
        .btn-finalizar:hover { background: var(--success); }
        .btn-action:disabled { opacity: .5; cursor: not-allowed; }

        .action-bar-label { font-size: .72rem; color: var(--mist); flex-shrink: 0; }

        /* ─── MODAL ──────────────────────────────────────── */
        .modal-overlay {
            position: fixed; inset: 0;
            background: rgba(0,0,0,.7); z-index: 9999;
            overflow-y: auto; padding: 2rem 1rem;
            display: none;
            flex-direction: column;
            align-items: center;
            justify-content: flex-start;
        }
        .modal-overlay.show { 
            display: flex !important; 
        }
        .modal-box {
            background: var(--slate);
            border: 1px solid var(--border);
            border-radius: 6px; max-width: 860px; margin: 0 auto; overflow: hidden;
            margin-top: 2rem;
            z-index: 10000;
        }
        .modal-head {
            background: var(--steel); border-bottom: 1px solid var(--border-soft);
            padding: 1rem 1.25rem;
            display: flex; align-items: center; justify-content: space-between;
        }
        .modal-title {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 1rem; font-weight: 700; letter-spacing: .1em;
            text-transform: uppercase; color: var(--white);
        }
        .modal-close {
            background: transparent; border: none; color: var(--mist);
            cursor: pointer; font-size: 1.1rem; transition: color .15s;
        }
        .modal-close:hover { color: var(--white); }
        .modal-body { padding: 1.5rem; }

        .field { display: flex; flex-direction: column; gap: .35rem; }
        .field label {
            font-size: .68rem; font-weight: 600; letter-spacing: .12em;
            text-transform: uppercase; color: var(--mist);
        }
        .input-wrap {
            display: flex; align-items: center;
            background: var(--steel); border: 1px solid var(--border);
            border-radius: 4px; overflow: hidden; transition: border-color .2s;
        }
        .input-wrap:focus-within { border-color: var(--ore); }
        .input-icon { padding: 0 .7rem; color: var(--mist); font-size: .9rem; flex-shrink: 0; }
        .input-wrap input, .input-wrap select, .input-wrap textarea {
            flex: 1; background: transparent; border: none; outline: none;
            padding: .6rem .75rem .6rem 0;
            font-family: 'Barlow', sans-serif; font-size: .88rem; color: var(--white);
            -webkit-appearance: none;
        }
        .input-wrap textarea { resize: vertical; min-height: 70px; padding-top: .6rem; line-height: 1.5; }
        .input-wrap input::placeholder, .input-wrap textarea::placeholder { color: rgba(136,153,170,.45); }
        .input-wrap select option { background: var(--slate); }
        .input-wrap input[readonly] { color: var(--mist); }

        .submit-row { display: flex; gap: .75rem; margin-top: 1.25rem; }
        .btn-submit {
            flex: 1; padding: .75rem;
            font-family: 'Barlow Condensed', sans-serif;
            font-size: .95rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase;
            background: var(--ore); color: var(--ink); border: none; border-radius: 4px;
            cursor: pointer; transition: background .2s;
        }
        .btn-submit:hover { background: var(--ore-dk); }
        .btn-cancel {
            padding: .75rem 1.25rem;
            font-family: 'Barlow Condensed', sans-serif;
            font-size: .85rem; font-weight: 600; letter-spacing: .1em; text-transform: uppercase;
            background: transparent; color: var(--mist);
            border: 1px solid var(--border-soft); border-radius: 4px;
            cursor: pointer; transition: all .2s;
        }
        .btn-cancel:hover { background: rgba(255,255,255,.03); color: var(--white); border-color: var(--border); }

        /* ─── MOBILE & RESPONSIVIDADE ─────────────────────────────────────── */
    
    /* Overlay e Botão Flutuante (FAB) */
    .sidebar-overlay {
        display: none; 
        position: fixed; 
        inset: 0;
        background: rgba(0,0,0,.5); 
        z-index: 300;
    }
    .sidebar-overlay.active { display: block; }

    .fab-toggle {
        display: none; 
        position: fixed; 
        bottom: 1.5rem; 
        right: 1.5rem;
        z-index: 400; 
        width: 52px; 
        height: 52px; 
        border-radius: 50%;
        background: var(--ore); 
        border: none; 
        color: var(--ink);
        font-size: 1.2rem; 
        cursor: pointer; 
        align-items: center; 
        justify-content: center;
        box-shadow: 0 4px 16px rgba(0,0,0,.4);
    }

    .d-none { display: none !important; }

    /* Media Query Unificada para Tablets e Celulares (992px) */
    @media (max-width: 992px) {
        .page-wrap { 
            grid-template-columns: 1fr; 
        }

        /* LÓGICA DE EXIBIÇÃO CONDICIONAL (PHP + CSS) */
        <?php if ($id_selecionado > 0): ?>
            /* CASO 1: OS SELECIONADA - Foco Total na Execução */
            .sidebar {
                display: none !important; /* Esconde a lista lateral completamente */
            }
            .main-panel, .main-content {
                margin-left: 0 !important;
                width: 100% !important;
                display: block !important;
                padding: 1rem;
            }
            .fab-toggle { display: none; } /* Não precisa de toggle se já está executando */
        <?php else: ?>
            /* CASO 2: NENHUMA OS SELECIONADA - Foco Total na Lista */
            .main-panel, .main-content {
                display: none !important; /* Esconde o painel de mensagens/vazio */
            }
            .sidebar {
                width: 100% !important;
                position: relative !important;
                left: 0 !important;
                display: block !important;
                box-shadow: none;
            }
        <?php endif; ?>

        /* Ajustes de Grid Internos para Mobile */
        .info-grid, .checklist-grid, .os-header-band { 
            grid-template-columns: 1fr; 
            flex-direction: column;
        }
        
        .os-meta-grid { 
            grid-template-columns: 1fr 1fr; 
        }
        
        .os-header-meta { 
            align-items: flex-start; 
        }
    }

    /* Ajuste para Telas Muito Pequenas (Celulares Antigos) */
    @media (max-width: 560px) {
        .os-meta-grid { 
            grid-template-columns: 1fr; 
        }
        .main-panel { 
            padding: .75rem; 
            gap: 1rem; 
        }
        .logo { font-size: 1.1rem; }
    }

    /* Melhoria de Scroll para Lista de OS no Touch */
    .sidebar-list {
        overflow-y: auto;
        -webkit-overflow-scrolling: touch;
    }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<!-- TOPBAR -->
<header class="topbar">
    <div class="topbar-brand">
        <span class="sigm">PLUS</span>
        <div class="divider-v"></div>
        <span class="module-name">Execução</span>
    </div>
    <nav class="topbar-nav">
        <a href="../dashboard.php"   class="btn-nav btn-nav-ghost"><i class="bi bi-house-door"></i> <span>Início</span></a>
        <a href="gerenciar_os.php"   class="btn-nav btn-nav-ghost"><i class="bi bi-sliders"></i> Gerenciar OS</a>
    </nav>
</header>

<!-- OVERLAY MOBILE -->
<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>
<button class="fab-toggle" id="fabToggle" onclick="toggleSidebar()"><i class="bi bi-list"></i></button>

<div class="page-wrap">

    <!-- SIDEBAR -->
    <aside class="sidebar" id="sidebarOS">
        <div class="sidebar-header">
            <div class="sidebar-header-title"><i class="bi bi-activity"></i> OS Pendentes</div>
            <div class="sidebar-count">
                <?= $res_lista->num_rows ?>
                <small>ordens em aberto</small>
            </div>
        </div>
        <div class="sidebar-list">
            <?php
            // reset pointer after counting
            $res_lista->data_seek(0);
            while ($item = $res_lista->fetch_assoc()):
                $prio_lower = strtolower($item['prioridade_real']);
                $pill_cls = match($prio_lower) {
                    'urgente' => 'p-urgente',
                    'alta'    => 'p-alta',
                    'média','media' => 'p-media',
                    default   => 'p-baixa'
                };
                $st_cls = ($item['status'] === 'Em Execução') ? 'st-execucao' : 'st-aberta';
            ?>
            <a href="./executar_os.php?id=<?= $item['id'] ?>" class="os-item <?= ($id_selecionado == $item['id']) ? 'active' : '' ?>" onclick="event.preventDefault(); fecharSidebarMobile(); window.location.href=this.href; return false;">
                <div class="os-item-top">
                    <span class="os-item-num">#<?= $item['id'] ?></span>
                    <span class="pill <?= $pill_cls ?>"><?= htmlspecialchars($item['prioridade_real']) ?></span>
                </div>
                <div class="os-item-tag"><?= htmlspecialchars($item['tag_equipamento']) ?></div>
                <div class="os-item-bottom">
                    <span class="pill <?= $st_cls ?>"><?= htmlspecialchars($item['status']) ?></span>
                    <span class="os-item-date"><?= date('d/m H:i', strtotime($item['data_inicio'])) ?></span>
                </div>
            </a>
            <?php endwhile; ?>
        </div>
    </aside>

    <!-- MAIN PANEL -->
    <div class="main-panel">

        <?php if ($os): ?>

        <!-- OS HEADER -->
        <div class="os-header-card">
            <div class="os-header-band">
                <div>
                    <div class="os-big-num">OS #<?= $os['id'] ?></div>
                    <div class="os-tag"><?= htmlspecialchars($os['tag_equipamento']) ?></div>
                    <?php if (!empty($os['numero_controle'])): ?>
                    <div class="os-control-ref">REF: <?= htmlspecialchars($os['numero_controle']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="os-header-meta">
                    <?php
                    $prio_lower = strtolower($os['prioridade_real'] ?? '');
                    $pill_cls = match($prio_lower) {
                        'urgente' => 'p-urgente', 'alta' => 'p-alta',
                        'média','media' => 'p-media', default => 'p-baixa'
                    };
                    ?>
                    <span class="pill <?= $pill_cls ?>" style="font-size:.72rem;padding:.2rem .7rem"><?= htmlspecialchars($os['prioridade_real']) ?></span>
                    <?php if ($os['status'] === 'Em Execução'): ?>
                    <span class="pill st-execucao" style="font-size:.72rem;padding:.2rem .7rem"><i class="bi bi-play-circle"></i> Em Execução</span>
                    <?php else: ?>
                    <span class="pill st-aberta" style="font-size:.72rem;padding:.2rem .7rem">Aberta</span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Meta strip -->
            <div class="os-meta-grid">
                <div class="os-meta-cell">
                    <div class="os-meta-label">Tipo</div>
                    <div class="os-meta-val"><?= htmlspecialchars($os['tipo_manutencao'] ?? '—') ?></div>
                </div>
                <div class="os-meta-cell">
                    <div class="os-meta-label">Área</div>
                    <div class="os-meta-val"><?= htmlspecialchars($os['area_manutencao'] ?? '—') ?></div>
                </div>
                <div class="os-meta-cell">
                    <div class="os-meta-label">Turno</div>
                    <div class="os-meta-val"><?= htmlspecialchars($os['turno'] ?? '—') ?></div>
                </div>
                <div class="os-meta-cell">
                    <div class="os-meta-label">Previsão</div>
                    <div class="os-meta-val">
                        <?= !empty($os['data_previsao_termino']) ? date('d/m H:i', strtotime($os['data_previsao_termino'])) : '—' ?>
                    </div>
                </div>
            </div>

            <!-- Progress bar -->
            <div class="progress-bar-wrap">
                <div class="progress-bar-fill" id="progressBar" style="width: 0%"></div>
            </div>
        </div>

        <!-- INFO GRID (Detalhes / Equipe / Materiais) -->
        <div class="info-grid">

            <!-- Detalhes -->
            <div class="panel">
                <div class="panel-header"><i class="bi bi-info-circle"></i> Detalhes</div>
                <div class="panel-body" style="display:flex;flex-direction:column;gap:.6rem">
                    <?php
                    $rows = [
                        ['Técnico Abertura', 'tecnico_abertura', 'bi-person-badge'],
                        ['Equip. de Apoio',  'maquinas_pesadas', 'bi-truck'],
                        ['Observações',      'observacoes_os',   'bi-chat-left-text'],
                    ];
                    foreach ($rows as [$label, $field, $icon]): if (empty($os[$field])) continue; ?>
                    <div>
                        <div style="font-size:.62rem;font-weight:600;letter-spacing:.12em;text-transform:uppercase;color:var(--mist);margin-bottom:.2rem">
                            <i class="bi <?= $icon ?>" style="margin-right:.3rem"></i><?= $label ?>
                        </div>
                        <div style="font-size:.84rem;color:var(--white)"><?= htmlspecialchars($os[$field]) ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Equipe -->
            <div class="panel">
                <div class="panel-header"><i class="bi bi-people"></i> Equipe Técnica</div>
                <div class="panel-body" style="display:flex;flex-wrap:wrap;gap:.45rem;align-content:flex-start">
                    <?php if ($res_equipe_os && $res_equipe_os->num_rows > 0):
                        while ($tecnico = $res_equipe_os->fetch_assoc()): ?>
                        <span class="member-tag">
                            <i class="bi bi-person-circle"></i>
                            <?= htmlspecialchars(explode(' ', $tecnico['nome_completo'])[0]) ?>
                        </span>
                    <?php endwhile; else: ?>
                        <span style="font-size:.78rem;color:var(--mist)">Sem equipe escalada.</span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Materiais -->
            <div class="panel">
                <div class="panel-header"><i class="bi bi-box-seam"></i> Materiais</div>
                <div class="panel-body" style="padding:.6rem 1.1rem">
                    <?php if ($res_mat && $res_mat->num_rows > 0):
                        while ($m = $res_mat->fetch_assoc()): ?>
                        <div class="mat-row">
                            <span style="font-size:.82rem;color:var(--cloud)"><?= htmlspecialchars($m['nome']) ?></span>
                            <span class="mat-qty"><?= $m['quantidade'] ?> <?= htmlspecialchars($m['unidade_medida'] ?? '') ?></span>
                        </div>
                    <?php endwhile; else: ?>
                        <span style="font-size:.78rem;color:var(--mist)">Sem materiais.</span>
                    <?php endif; ?>
                </div>
            </div>

        </div><!-- /info-grid -->

        <!-- CHECKLIST + FOTOS -->
        <div class="checklist-grid">

            <!-- Tarefas -->
            <div class="checklist-panel">
                <div class="checklist-header">
                    <div class="checklist-title"><i class="bi bi-list-check"></i> Atividades</div>
                    <span class="checklist-counter" id="taskCounter">0 / <?= count($atividades) ?></span>
                </div>
                <?php foreach (array_values($atividades) as $index => $tarefa): ?>
                <div class="task-item">
                    <div>
                        <div class="task-desc"><?= htmlspecialchars($tarefa) ?></div>
                        <div class="task-timestamps" id="status-<?= $index ?>"></div>
                    </div>
                    <div class="check-pair">
                        <label class="check-label inicio" for="start_<?= $index ?>">
                            <input type="checkbox" id="start_<?= $index ?>"
                                   onchange="salvarTempoReal(<?= $os['id'] ?>, <?= $index ?>, '<?= addslashes($tarefa) ?>', 'inicio', this)">
                            <span class="check-box"><i class="bi bi-check2"></i></span>
                            <span class="check-text">INÍCIO</span>
                        </label>
                        <label class="check-label fim" for="end_<?= $index ?>">
                            <input type="checkbox" id="end_<?= $index ?>"
                                   onchange="salvarTempoReal(<?= $os['id'] ?>, <?= $index ?>, '<?= addslashes($tarefa) ?>', 'fim', this)">
                            <span class="check-box"><i class="bi bi-check2"></i></span>
                            <span class="check-text">FIM</span>
                        </label>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Fotos -->
            <div class="upload-panel">
                <div class="panel-header"><i class="bi bi-camera"></i> Registrar Evidências</div>
                <div class="upload-zone" onclick="document.getElementById('foto_os').click()">
                    <i class="bi bi-cloud-upload"></i>
                    <p>Clique para anexar fotos<br><small>PNG, JPG · máx. 5 MB por arquivo</small></p>
                    <input type="file" id="foto_os" class="d-none" accept="image/*" multiple onchange="previewImages()" style="display:none">
                </div>
                <div class="photo-grid" id="previewContainer"></div>
            </div>

        </div><!-- /checklist-grid -->

        <!-- ACTION BAR -->
        <div class="action-bar" style="flex-wrap:wrap;">
            <?php if ($os['status'] === 'Aberta'): ?>
            <span class="action-bar-label"><i class="bi bi-lightning" style="color:var(--ore)"></i></span>
            <button id="btn-acao" class="btn-action btn-iniciar" onclick="atualizarStatus('Em Execução')">
                <i class="bi bi-play-circle-fill"></i> Iniciar Manutenção
            </button>
            <div style="flex:1;min-width:60px;"></div>
            <button class="btn-action" style="flex:0;background:rgba(217,79,79,.1);color:var(--danger);font-size:.85rem;padding:.6rem 1rem;" onclick="atualizarStatus('Cancelada')">
                <i class="bi bi-x-circle"></i> Cancelar OS
            </button>
            <?php elseif ($os['status'] === 'Em Execução'): ?>
            <span class="action-bar-label"><i class="bi bi-check-all" style="color:#7ecf9a"></i></span>
            <button id="btn-acao" class="btn-action btn-finalizar" onclick="atualizarStatus('Finalizada')">
                <i class="bi bi-check-circle-fill"></i> Finalizar e Enviar Evidências
            </button>
            <button class="btn-action" style="flex:0 1 auto;background:rgba(200,169,110,.12);color:var(--ore);font-size:.85rem;padding:.6rem 1rem;" onclick="atualizarStatus('Aguardando Peça')">
                <i class="bi bi-pause-circle"></i> Aguardando Peça
            </button>
            <?php elseif ($os['status'] === 'Aguardando Peça'): ?>
            <span class="action-bar-label"><i class="bi bi-arrow-clockwise" style="color:var(--ore)"></i></span>
            <button id="btn-acao" class="btn-action btn-iniciar" onclick="atualizarStatus('Em Execução')">
                <i class="bi bi-play-circle-fill"></i> Retomar Execução
            </button>
            <?php else: ?>
            <span style="font-size:.82rem;color:var(--mist)">Status atual: <strong><?= htmlspecialchars($os['status']) ?></strong></span>
            <?php endif; ?>
        </div>

        <!-- PASSAGEM DE TURNO -->
        <?php if ($os && $os['status'] !== 'Finalizada' && $os['status'] !== 'Cancelada'): ?>
        <div class="panel">
            <div class="panel-header" style="cursor:pointer;" onclick="document.getElementById('passagemTurnoBody').classList.toggle('d-none')">
                <i class="bi bi-arrow-left-right"></i> Passagem de Turno
                <span style="margin-left:auto;font-size:.65rem;color:var(--mist);font-weight:400;letter-spacing:0">
                    <i class="bi bi-chevron-down"></i> <?= count($passagens_turno) ?> registro(s)
                </span>
            </div>
            <div id="passagemTurnoBody">
                <?php if (!empty($passagens_turno)): ?>
                <div style="padding:.75rem 1.1rem;border-bottom:1px solid var(--border-soft);font-size:.72rem;color:var(--mist);display:flex;flex-direction:column;gap:.5rem;">
                    <?php foreach ($passagens_turno as $pt): ?>
                    <div style="background:var(--steel);border-radius:4px;padding:.6rem .8rem;border-left:3px solid var(--ore);">
                        <div style="display:flex;justify-content:space-between;font-size:.78rem;">
                            <strong style="color:var(--white);"><?= htmlspecialchars($pt['tecnico_saida']) ?></strong>
                            <span style="color:var(--ore);font-family:'Barlow Condensed',sans-serif;font-size:.72rem;">
                                → <?= date('d/m H:i', strtotime($pt['data_hora_criacao'])) ?>
                            </span>
                        </div>
                        <?php if ($pt['observacoes']): ?>
                        <div style="font-size:.78rem;color:var(--mist);margin-top:.25rem;"><?= htmlspecialchars($pt['observacoes']) ?></div>
                        <?php endif; ?>
                        <?php if ($pt['data_hora_recebimento']): ?>
                        <div style="font-size:.68rem;color:var(--success);margin-top:.25rem;">
                            <i class="bi bi-check2"></i> Recebido em <?= date('d/m H:i', strtotime($pt['data_hora_recebimento'])) ?>
                            <?php if ($pt['tecnico_entrada']): ?>por <?= htmlspecialchars($pt['tecnico_entrada']) ?><?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <div style="padding:1rem 1.1rem;">
                    <button class="btn-action" style="flex:0 1 auto;background:var(--steel);color:var(--cloud);font-size:.85rem;padding:.6rem 1rem;border:1px solid var(--border);" onclick="abrirPassagemTurno()">
                        <i class="bi bi-plus-circle"></i> Registrar Passagem de Turno
                    </button>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php else: /* ── Empty state ── */ ?>
        <div class="empty-state">
            <i class="bi bi-arrow-left-circle"></i>
            <h3>Selecione uma OS</h3>
            <p>Escolha uma ordem de serviço na lista ao lado para visualizar e executar.</p>
        </div>
        <?php endif; ?>

    </div><!-- /main-panel -->
</div><!-- /page-wrap -->

<!-- ===== MODAL: PASSAGEM DE TURNO ===== -->
<div class="modal-overlay" id="modalPassagemTurno" onclick="if(event.target===this) fecharPassagemTurno()">
    <div class="modal-box" style="max-width:500px;">
        <div class="modal-head">
            <span class="modal-title">Passagem de Turno — OS #<?= $id_selecionado ?></span>
            <button class="modal-close" type="button" onclick="fecharPassagemTurno()"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="modal-body">
            <form id="formPassagemTurno" onsubmit="return salvarPassagemTurno(event)">
                <input type="hidden" name="os_id" value="<?= $id_selecionado ?>">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <div class="field" style="margin-bottom:1rem;">
                    <label>Técnico Saindo (Responsável)</label>
                    <div class="input-wrap"><span class="input-icon"><i class="bi bi-person"></i></span>
                        <input type="text" name="tecnico_saida" value="<?= htmlspecialchars($nome_tecnico_logado ?? '') ?>" required placeholder="Nome do técnico que está saindo">
                    </div>
                </div>
                <div class="field" style="margin-bottom:1rem;">
                    <label>Observações da Passagem</label>
                    <div class="input-wrap" style="align-items:flex-start">
                        <span class="input-icon" style="padding-top:.6rem"><i class="bi bi-chat-left-text"></i></span>
                        <textarea name="observacoes" required style="min-height:100px;" placeholder="Descreva o andamento do serviço, o que falta fazer, materiais necessários, alertas…"></textarea>
                    </div>
                </div>
                <div class="submit-row">
                    <button type="submit" class="btn-submit"><i class="bi bi-check-lg"></i> Registrar Passagem</button>
                    <button type="button" class="btn-cancel" onclick="fecharPassagemTurno()">Cancelar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
/* ── Mobile sidebar toggle ── */
function toggleSidebar() {
    document.getElementById('sidebarOS').classList.toggle('active');
    document.getElementById('sidebarOverlay').classList.toggle('active');
}
function fecharSidebarMobile() {
    if (window.innerWidth <= 900) {
        document.getElementById('sidebarOS').classList.remove('active');
        document.getElementById('sidebarOverlay').classList.remove('active');
    }
}

/* ── Progress bar ── */
function atualizarProgresso() {
    const total     = document.querySelectorAll('[id^="end_"]').length;
    const concluidas = document.querySelectorAll('[id^="end_"]:checked').length;
    const pct       = total > 0 ? Math.round((concluidas / total) * 100) : 0;

    const bar     = document.getElementById('progressBar');
    const counter = document.getElementById('taskCounter');
    if (bar)     bar.style.width = pct + '%';
    if (counter) {
        counter.textContent = concluidas + ' / ' + total;
        counter.classList.toggle('done', concluidas === total && total > 0);
    }
}

/* ── Checklist save ── */
function salvarTempoReal(osId, index, descricao, tipo, checkbox) {
    if (!checkbox.checked) return;

    const statusEl = document.getElementById('status-' + index);
    if (statusEl) statusEl.innerHTML = '<span style="color:var(--ore)">Salvando…</span>';

    fetch('salvar_tarefa_tempo.php', {
        method : 'POST',
        headers: { 'Content-Type': 'application/json' },
        body   : JSON.stringify({ os_id: osId, tarefa_index: index, descricao, tipo })
    })
    .then(r => r.json())
    .then(result => {
        if (result.status === 'success') {
            const hora = new Date().toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
            if (statusEl) statusEl.innerHTML =
                `<span style="color:#7ecf9a"><i class="bi bi-check2"></i> ${tipo.toUpperCase()} às ${hora}</span>`;
            checkbox.disabled = true;
            if (tipo === 'fim') atualizarProgresso();
        } else {
            alert('Erro ao salvar: ' + result.message);
            checkbox.checked = false;
            if (statusEl) statusEl.innerHTML = '';
        }
    })
    .catch(() => {
        if (statusEl) statusEl.innerHTML = '<span style="color:#f09090">Erro de conexão</span>';
        checkbox.checked = false;
    });
}

/* ── Atualizar status OS ── */
async function atualizarStatus(novoStatus) {
    if (!confirm('Deseja alterar o status para "' + novoStatus + '"?')) return;

    const btn = document.getElementById('btn-acao');
    if (btn) btn.disabled = true;

    try {
        const formData = new FormData();
        formData.append('os_id',      <?= $id_selecionado ?>);
        formData.append('novo_status', novoStatus);

        if (novoStatus === 'Finalizada') {
            const inputFotos = document.getElementById('foto_os');
            if (inputFotos?.files) {
                for (const f of inputFotos.files) formData.append('fotos[]', f);
            }
        }

        const resp   = await fetch('atualizar_status_os.php', { method: 'POST', body: formData });
        const result = await resp.json();

        if (result.status === 'success') {
            window.location.reload();
        } else {
            throw new Error(result.message);
        }
    } catch (err) {
        alert('Erro: ' + err.message);
        if (btn) btn.disabled = false;
    }
}

/* ── Foto preview ── */
function previewImages() {
    const container = document.getElementById('previewContainer');
    const files     = document.getElementById('foto_os').files;
    container.innerHTML = '';
    Array.from(files).forEach(file => {
        const reader = new FileReader();
        reader.onload = e => {
            const wrap = document.createElement('div');
            wrap.className = 'photo-thumb-wrap';
            wrap.innerHTML = `<img src="${e.target.result}" class="photo-thumb"><span class="photo-badge">OK</span>`;
            container.appendChild(wrap);
        };
        reader.readAsDataURL(file);
    });
}

/* ── Passagem de Turno ── */
function abrirPassagemTurno() {
    const modal = document.getElementById('modalPassagemTurno');
    if (modal) {
        modal.classList.remove('d-none');
        modal.classList.add('show');
        document.body.style.overflow = 'hidden';
        modal.style.display = 'flex';
    }
}
function fecharPassagemTurno() {
    const modal = document.getElementById('modalPassagemTurno');
    if (modal) {
        modal.classList.remove('show');
        modal.classList.add('d-none');
        document.body.style.overflow = 'auto';
        modal.style.display = 'none';
    }
}
async function salvarPassagemTurno(event) {
    event.preventDefault();
    const form = document.getElementById('formPassagemTurno');
    const formData = new FormData(form);
    formData.append('action', 'salvar_passagem');

    try {
        const resp = await fetch('salvar_passagem_turno.php', { method: 'POST', body: formData });
        const result = await resp.json();
        if (result.status === 'success') {
            window.location.reload();
        } else {
            alert('Erro: ' + (result.message || 'desconhecido'));
        }
    } catch (err) {
        alert('Erro de conexão: ' + err.message);
    }
    return false;
}

/* init */
atualizarProgresso();
</script>
</body>
</html>