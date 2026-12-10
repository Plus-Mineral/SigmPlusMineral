<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../helpers/bicos_pato.php');
$meu_turno_inicial = $_SESSION['turno'] ?? 'A';
$mapaPadraoBicosPato = obterUltimoMapaBicosPato($conn);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Novo RDO | SIGM</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    :root {
        --ore: #C8A96E; --ore-dk: #A07840; --ore-lt: rgba(200,169,110,0.1);
        --ink: #0D1117; --slate: #1A2233; --steel: #263248;
        --mist: #8899AA; --cloud: #CDD5E0; --white: #F0F4F8;
        --danger: #D94F4F; --success: #3DAB6A; --warning: #E8A838; --info: #4A90D9;
        --radius: 8px; --radius-lg: 12px;
    }
    body {
        font-family: 'Barlow', sans-serif;
        background: #111827; color: var(--cloud);
        min-height: 100vh; padding: 1.5rem 1rem; font-size: 14px;
    }
    body::before {
        content: ''; position: fixed; inset: 0;
        background-image:
            repeating-linear-gradient(0deg,transparent,transparent 39px,rgba(255,255,255,0.018) 39px,rgba(255,255,255,0.018) 40px),
            repeating-linear-gradient(90deg,transparent,transparent 39px,rgba(255,255,255,0.018) 39px,rgba(255,255,255,0.018) 40px);
        pointer-events: none; z-index: 0;
    }
    .wrap { position: relative; z-index: 1; max-width: 960px; margin: 0 auto; }

    /* ── PAGE HEADER ── */
    .page-header {
        background: var(--slate);
        border: 1px solid rgba(200,169,110,0.15);
        border-radius: var(--radius-lg);
        padding: 1.25rem 1.5rem;
        display: flex; align-items: center; justify-content: space-between;
        margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;
    }
    .page-title { font-family: 'Barlow Condensed',sans-serif; font-size: 1.8rem; font-weight: 700; color: var(--ore); line-height: 1; }
    .page-sub { font-size: 0.72rem; color: var(--mist); margin-top: 4px; }

    .status-pill {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 6px 14px; border-radius: 20px;
        background: rgba(61,171,106,0.12);
        border: 1px solid rgba(61,171,106,0.25);
        font-size: 0.7rem; font-weight: 700;
        letter-spacing: 0.1em; text-transform: uppercase; color: #6FD4A0;
    }

    /* ── SECTION TITLE ── */
    .section-title {
        display: flex; align-items: center; justify-content: space-between;
        margin: 1.5rem 0 0.75rem;
        padding-bottom: 8px;
        border-bottom: 1px solid rgba(200,169,110,0.15);
    }
    .section-label {
        font-size: 0.62rem; font-weight: 700;
        letter-spacing: 0.18em; text-transform: uppercase;
        color: var(--ore); display: flex; align-items: center; gap: 6px;
    }

    /* ── CARD ── */
    .card {
        background: var(--slate);
        border: 1px solid rgba(200,169,110,0.1);
        border-radius: var(--radius-lg);
        overflow: hidden; margin-bottom: 1.25rem;
    }
    .card-header {
        display: flex; align-items: center; justify-content: space-between;
        padding: 10px 1.25rem;
        border-bottom: 1px solid rgba(200,169,110,0.1);
        background: rgba(200,169,110,0.03);
    }
    .card-body { padding: 1.25rem; }

    /* ── FIELDS ── */
    .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px,1fr)); gap: 1rem; }
    .form-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
    .field-group { display: flex; flex-direction: column; gap: 5px; }
    .field-group label {
        font-size: 0.6rem; font-weight: 700;
        letter-spacing: 0.15em; text-transform: uppercase; color: var(--mist);
    }
    .field-group input,
    .field-group select,
    .field-group textarea {
        background: var(--steel);
        border: 1px solid rgba(200,169,110,0.15);
        border-radius: var(--radius);
        padding: 9px 12px;
        font-family: 'Barlow', sans-serif; font-size: 0.88rem;
        color: var(--white); outline: none;
        transition: border-color 0.15s; width: 100%;
    }
    .field-group input:focus,
    .field-group select:focus,
    .field-group textarea:focus { border-color: var(--ore); }
    .field-group select option { background: var(--slate); }
    .field-group input[readonly] { color: var(--mist); cursor: not-allowed; }
    .field-group textarea { resize: vertical; min-height: 120px; line-height: 1.7; }

    /* TURNO SELECT highlight */
    #selectTurno { border-color: rgba(200,169,110,0.4); }
    #selectTurno:focus { border-color: var(--ore); }

    /* ── CHECKLIST TOGGLE CARDS ── */
    .checklist-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px,1fr)); gap: 1rem; margin-bottom: 1.25rem; }

    .check-card {
        background: var(--steel);
        border: 1px solid rgba(200,169,110,0.1);
        border-radius: var(--radius-lg);
        padding: 1rem 1.25rem;
    }
    .check-card-label {
        font-size: 0.62rem; font-weight: 700;
        letter-spacing: 0.14em; text-transform: uppercase;
        color: var(--mist); margin-bottom: 10px; display: block;
    }

    /* radio toggle */
    .toggle-group { display: flex; gap: 4px; }
    .toggle-group input[type=radio] { display: none; }
    .toggle-group .t-label {
        flex: 1; text-align: center;
        padding: 7px 6px;
        border-radius: var(--radius);
        border: 1px solid rgba(200,169,110,0.15);
        font-size: 0.68rem; font-weight: 700;
        letter-spacing: 0.06em; text-transform: uppercase;
        cursor: pointer; color: var(--mist); transition: all 0.15s;
    }
    .toggle-group .t-label:hover { border-color: var(--ore); color: var(--ore); }
    .toggle-group input[type=radio].t-ok:checked   + .t-label { background: rgba(61,171,106,0.15); color: #6FD4A0; border-color: rgba(61,171,106,0.3); }
    .toggle-group input[type=radio].t-bad:checked  + .t-label { background: rgba(217,79,79,0.15);  color: #F4A0A0; border-color: rgba(217,79,79,0.3);  }
    .toggle-group input[type=radio].t-warn:checked + .t-label { background: rgba(232,168,56,0.15); color: #F0C874; border-color: rgba(232,168,56,0.3); }

    /* ── PRESENÇA ── */
    .presenca-table { width: 100%; border-collapse: collapse; }
    .presenca-table thead th {
        padding: 8px 12px; font-size: 0.58rem; font-weight: 700;
        letter-spacing: 0.14em; text-transform: uppercase; color: var(--mist);
        background: rgba(200,169,110,0.04);
        border-bottom: 1px solid rgba(200,169,110,0.08);
    }
    .presenca-table tbody td {
        padding: 7px 12px; border-bottom: 1px solid rgba(255,255,255,0.04);
        color: var(--cloud); font-size: 0.82rem;
    }
    .presenca-table tbody tr:last-child td { border-bottom: none; }
    .presenca-table tbody tr:hover td { background: rgba(200,169,110,0.03); }

    /* loading spinner */
    .spinner {
        width: 20px; height: 20px;
        border: 2px solid rgba(200,169,110,0.2);
        border-top-color: var(--ore);
        border-radius: 50%;
        animation: spin 0.7s linear infinite;
        margin: 1rem auto;
    }
    @keyframes spin { to { transform: rotate(360deg); } }

    /* radio presença */
    .radio-group { display: flex; gap: 4px; }
    .radio-btn input[type=radio] { display: none; }
    .radio-btn label {
        padding: 4px 10px; border-radius: var(--radius);
        border: 1px solid rgba(200,169,110,0.2);
        font-size: 0.68rem; font-weight: 700; letter-spacing: 0.06em;
        text-transform: uppercase; cursor: pointer; color: var(--mist);
        transition: all 0.15s; display: inline-block;
    }
    .radio-btn input[type=radio][value=presente]:checked + label { background: rgba(61,171,106,0.15); color: #6FD4A0; border-color: rgba(61,171,106,0.3); }
    .radio-btn input[type=radio][value=ausente]:checked  + label { background: rgba(217,79,79,0.15);  color: #F4A0A0; border-color: rgba(217,79,79,0.3);  }
    .radio-btn label:hover { border-color: var(--ore); color: var(--ore); }

    /* ── PARADA CARD ── */
    .parada-card {
        background: var(--steel);
        border: 1px solid rgba(200,169,110,0.1);
        border-left: 3px solid var(--ore);
        border-radius: var(--radius);
        padding: 1rem 1.25rem;
        margin-bottom: 0.75rem;
        position: relative;
    }
    .btn-remove {
        position: absolute; top: 10px; right: 10px;
        background: none; border: none; color: var(--mist);
        font-size: 1rem; cursor: pointer; width: 24px; height: 24px;
        display: flex; align-items: center; justify-content: center;
        border-radius: var(--radius); transition: color 0.15s, background 0.15s;
    }
    .btn-remove:hover { color: var(--danger); background: rgba(217,79,79,0.08); }

    /* ── DENSIDADE TABLE ── */
    .dens-table { width: 100%; border-collapse: collapse; font-size: 0.8rem; }
    .dens-table thead th {
        padding: 7px 8px; font-size: 0.57rem; font-weight: 700;
        letter-spacing: 0.12em; text-transform: uppercase; color: var(--mist);
        border-bottom: 1px solid rgba(200,169,110,0.08);
    }
    .dens-table tbody td { padding: 5px 6px; border-bottom: 1px solid rgba(255,255,255,0.03); }
    .dens-table input {
        background: var(--steel); border: 1px solid rgba(200,169,110,0.12);
        border-radius: 4px; padding: 5px 8px;
        font-family: 'Barlow', sans-serif; font-size: 0.8rem;
        color: var(--white); outline: none; width: 100%;
        transition: border-color 0.15s;
    }
    .dens-table input:focus { border-color: var(--ore); }

    /* ── ESPINHA ── */
    .espinha-wrap { overflow-x: auto; }
    .espinha-grid { display: flex; gap: 7px; justify-content: center; min-width: 1160px; padding: 1.25rem; }
    .coluna-bicos { display: flex; flex-direction: column; gap: 5px; align-items: center; }
    .bico { width: 13px; height: 13px; background: rgba(200,169,110,0.08); border: 1px solid rgba(200,169,110,0.2); border-radius: 3px; cursor: pointer; transition: all 0.1s; }
    .bico:hover { border-color: var(--ore); background: var(--ore-lt); }
    .bico.selected { background: var(--danger); border-color: #900; box-shadow: 0 0 5px rgba(217,79,79,0.5); }
    .col-lbl { font-size: 8px; color: var(--mist); margin-top: 4px; letter-spacing: 0.04em; }
    .espinha-eixo { width: 4px; min-height: 220px; background: var(--ore); border-radius: 4px; flex-shrink: 0; align-self: stretch; margin: 0 6px; position: relative; }
    .espinha-eixo::after { content: 'COLUNA CENTRAL'; position: absolute; top: 50%; left: 8px; writing-mode: vertical-rl; color: var(--ore); font-size: 8px; font-weight: 700; letter-spacing: .08em; }

    .rdo-bicos-stage { overflow-x:auto; background:radial-gradient(ellipse at 50% 0%,#1d2a40 0%,#131b29 70%); border:1px solid rgba(200,169,110,.12); border-radius:9px; padding:.25rem; }
    .rdo-bicos-svg { display:block; width:100%; min-width:820px; height:auto; }
    .rdo-bicos-svg text { font-family:'Barlow',sans-serif; fill:#8899AA; }
    .rdo-map-title { font:600 12px 'Barlow Condensed',sans-serif; letter-spacing:.14em; fill:#CDD5E0; }
    .rdo-map-center-chip { font:700 11px 'Barlow Condensed',sans-serif; letter-spacing:.12em; fill:#0D1117; }
    .rdo-map-num,.rdo-map-row { font:600 10px 'Barlow Condensed',sans-serif; fill:#CDD5E0; }
    .rdo-map-block { font:700 11px 'Barlow Condensed',sans-serif; letter-spacing:.1em; fill:#C8A96E; }
    .rdo-map-pipe { stroke:#8a7f4a; stroke-width:4; stroke-linecap:round; }
    .rdo-map-flow { stroke:#6cb6ff; stroke-width:2; stroke-dasharray:10 8; }
    .rdo-map-center-open { fill:#2fb8a6; stroke:#9ae8dc; cursor:pointer; }
    .rdo-map-center-obstructed { fill:#d94f4f; stroke:#ff9a9a; stroke-width:2; cursor:pointer; }
    .rdo-map-nozzle { cursor:pointer; }
    .rdo-map-nozzle-circle { stroke-width:1.2; transition:fill .15s,stroke .15s; }
    .rdo-map-open .rdo-map-nozzle-circle { fill:#3DAB6A; stroke:#a0e3bb; }
    .rdo-map-closed .rdo-map-nozzle-circle { fill:#3a1c22; stroke:#c24747; }
    .rdo-map-obstructed .rdo-map-nozzle-circle { fill:#d94f4f; stroke:#ff9a9a; }
    .rdo-map-missing .rdo-map-nozzle-circle { fill:#3b2a16; stroke:#e8a838; }
    .rdo-map-cap { stroke:#d94f4f; stroke-width:1.4; }
    .rdo-map-missing-mark { stroke:#fde3a7; stroke-width:1.5; }
    .rdo-map-beak { fill:#7fd9a0; stroke:#a0e3bb; stroke-width:.8; }

    /* ── UPLOAD AREA ── */
    .upload-area {
        border: 1px dashed rgba(200,169,110,0.25);
        border-radius: var(--radius-lg);
        background: rgba(200,169,110,0.03);
        padding: 2rem 1rem;
        text-align: center;
        transition: border-color 0.15s;
    }
    .upload-area:hover { border-color: var(--ore); }
    .upload-area i { font-size: 2rem; color: var(--mist); display: block; margin-bottom: 8px; }
    .upload-area input[type=file] { margin-top: 8px; }
    .upload-area input[type=file]::file-selector-button {
        background: var(--steel); border: 1px solid rgba(200,169,110,0.2);
        border-radius: var(--radius); color: var(--ore);
        padding: 5px 12px; font-size: 0.75rem; cursor: pointer;
        font-family: 'Barlow', sans-serif; font-weight: 600;
        letter-spacing: 0.06em;
    }

    /* ── BUTTONS ── */
    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 8px 16px; border-radius: var(--radius);
        font-size: 0.78rem; font-weight: 600; letter-spacing: 0.06em;
        text-transform: uppercase; text-decoration: none; border: 1px solid;
        cursor: pointer; transition: all 0.15s; font-family: 'Barlow', sans-serif;
    }
    .btn-ghost { border-color: rgba(200,169,110,0.2); color: var(--mist); background: transparent; }
    .btn-ghost:hover { border-color: var(--ore); color: var(--ore); }
    .btn-ore { border-color: var(--ore); color: var(--ink); background: var(--ore); }
    .btn-ore:hover { background: var(--ore-dk); }
    .btn-success { border-color: var(--success); color: var(--ink); background: var(--success); }
    .btn-success:hover { background: #2e8a55; }

    .btn-add {
        display: inline-flex; align-items: center; gap: 5px;
        padding: 5px 12px; border-radius: 20px;
        font-size: 0.7rem; font-weight: 700; letter-spacing: 0.07em;
        text-transform: uppercase; border: 1px solid; cursor: pointer;
        font-family: 'Barlow', sans-serif; transition: all 0.15s; background: transparent;
    }
    .btn-add-info    { border-color: rgba(74,144,217,0.3);  color: #90C0F0; }
    .btn-add-info:hover    { background: rgba(74,144,217,0.1); }
    .btn-add-success { border-color: rgba(61,171,106,0.3);  color: #6FD4A0; }
    .btn-add-success:hover { background: rgba(61,171,106,0.1); }
    .btn-add-ore     { border-color: rgba(200,169,110,0.3); color: var(--ore); }
    .btn-add-ore:hover     { background: var(--ore-lt); }

    /* ── SUBMIT BAR ── */
    .submit-bar {
        display: flex; gap: 10px; margin-top: 1.5rem;
        padding: 1.25rem; background: var(--slate);
        border: 1px solid rgba(200,169,110,0.1);
        border-radius: var(--radius-lg);
    }

    @keyframes fadeUp { from{opacity:0;transform:translateY(8px);}to{opacity:1;transform:translateY(0);} }
    .card { animation: fadeUp 0.35s ease both; }

    @media(max-width:640px) {
        .form-grid, .form-grid-2 { grid-template-columns: 1fr; }
        .checklist-grid { grid-template-columns: 1fr; }
    }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="wrap">

    <!-- PAGE HEADER -->
    <div class="page-header">
        <div>
            <div class="page-title">RDO Digital</div>
            <div class="page-sub">Relatório Diário de Obra · Plus Mineral S.A.</div>
        </div>
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
            <div class="status-pill">
                <i class="bi bi-shield-check"></i> Operação ativa
            </div>
            <a href="listar_rdos.php" class="btn btn-ghost"><i class="bi bi-arrow-left"></i> Voltar</a>
        </div>
    </div>

    <div class="page-sub" style="margin:-.75rem 0 1rem;">
        <?php if ($mapaPadraoBicosPato['origem_global_versao'] !== null): ?>
            <i class="bi bi-diagram-3"></i> O mapa global v<?= (int)$mapaPadraoBicosPato['origem_global_versao'] ?> será copiado automaticamente para este RDO.
        <?php elseif (!empty($mapaPadraoBicosPato['origem_rdo_id'])): ?>
            <i class="bi bi-diagram-3"></i> Sem mapa global publicado; será usada a última configuração do RDO #<?= (int)$mapaPadraoBicosPato['origem_rdo_id'] ?>.
        <?php else: ?>
            <i class="bi bi-exclamation-circle"></i> Ainda não existe mapa global. Configure-o no <a href="dashboard_bicos_pato.php">dashboard dos bicos de pato</a>.
        <?php endif; ?>
    </div>

    <form action="processar_rdo.php" method="POST" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">

        <!-- DADOS DO TURNO -->
        <div class="card">
            <div class="card-header">
                <span class="section-label"><i class="bi bi-calendar3"></i> Dados do Turno</span>
            </div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="field-group">
                        <label>Data Operacional</label>
                        <input type="date" name="data_rdo" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="field-group">
                        <label>Turno</label>
                        <select name="turno" id="selectTurno" onchange="atualizarListaPresenca(this.value); document.getElementById('labelTurno').innerText = 'Turno ' + this.value;">
                            <?php foreach(['A','B','C','D'] as $t): ?>
                            <option value="<?= $t ?>" <?= $meu_turno_inicial==$t?'selected':'' ?>>Turno <?= $t ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field-group">
                        <label>Condição Climática</label>
                        <select name="clima">
                            <option value="Sol">Sol / Céu Aberto</option>
                            <option value="Nublado">Nublado</option>
                            <option value="Chuva">Chuva Leve</option>
                            <option value="Chuva Forte">Chuva Forte / Raios</option>
                        </select>
                    </div>
                    <div class="field-group">
                        <label>Líder de Turno</label>
                        <input type="text" value="<?= $_SESSION['nome'] ?>" readonly>
                        <input type="hidden" name="lider_turno" value="<?= $_SESSION['nome'] ?>">
                    </div>
                </div>
            </div>
        </div>

        <!-- LISTA DE PRESENÇA -->
        <div class="card">
            <div class="card-header">
                <span class="section-label"><i class="bi bi-people"></i> Lista de Presença — <span id="labelTurno">Turno <?= $meu_turno_inicial ?></span></span>
            </div>
            <div id="containerPresenca" style="padding:0;">
                <div style="padding:1.5rem;text-align:center;"><div class="spinner"></div></div>
            </div>
        </div>

        <!-- CHECKLIST -->
        <div class="card">
            <div class="card-header">
                <span class="section-label"><i class="bi bi-clipboard-check"></i> Check-list de Integridade da Planta</span>
            </div>
            <div class="card-body">
                <div class="checklist-grid">

                    <!-- Tanque -->
                    <div class="check-card">
                        <span class="check-card-label">Nível do Tanque (&gt; 85%)?</span>
                        <div class="toggle-group">
                            <input type="radio" class="t-ok" name="nivel_agua_ok" id="agua_sim" value="1" required>
                            <label class="t-label" for="agua_sim">Dentro da meta</label>
                            <input type="radio" class="t-bad" name="nivel_agua_ok" id="agua_nao" value="0">
                            <label class="t-label" for="agua_nao">Abaixo</label>
                        </div>
                    </div>

                    <!-- Calha -->
                    <div class="check-card">
                        <span class="check-card-label">Calha Central Obstruída?</span>
                        <div class="toggle-group" style="margin-bottom:10px;">
                            <input type="radio" class="t-ok" name="calha_obstruida" id="calha_ok" value="0" checked>
                            <label class="t-label" for="calha_ok">Limpa</label>
                            <input type="radio" class="t-bad" name="calha_obstruida" id="calha_erro" value="1">
                            <label class="t-label" for="calha_erro">Obstruída</label>
                        </div>
                        <div class="field-group">
                            <label>Nível das Comportas</label>
                            <select name="nivel_comportas">
                                <option value="Correto">Correto (100% funcional)</option>
                                <option value="Ajuste Necessário">Ajuste necessário</option>
                            </select>
                        </div>
                    </div>

                    <!-- Bicos -->
                    <div class="check-card">
                        <span class="check-card-label">Obstrução nos Bicos de Pato?</span>
                        <div class="toggle-group">
                            <input type="radio" class="t-bad" name="obstrucao_bicos" id="bicos_sim" value="1" onclick="toggleEspinha(true)">
                            <label class="t-label" for="bicos_sim">Identificada</label>
                            <input type="radio" class="t-ok" name="obstrucao_bicos" id="bicos_nao" value="0" onclick="toggleEspinha(false)" checked>
                            <label class="t-label" for="bicos_nao">Tudo limpo</label>
                        </div>
                    </div>

                </div>

                <!-- ESPINHA DE PEIXE -->
                <div id="container-espinha" style="display:none;margin-top:1rem;">
                    <div style="font-size:0.62rem;font-weight:700;letter-spacing:0.15em;text-transform:uppercase;color:var(--danger);margin-bottom:10px;">
                        <i class="bi bi-exclamation-octagon"></i> &nbsp;Mapa de Obstrução — clique nos bicos afetados
                    </div>
                    <div class="rdo-bicos-stage"><div id="gridEspinha"></div></div>
                    <input type="hidden" name="mapa_obstrucao" id="mapa_obstrucao">
                </div>
            </div>
        </div>

        <!-- DENSIDADE -->
        <div class="card">
            <div class="card-header">
                <span class="section-label"><i class="bi bi-activity"></i> Controle de Vazão e Densidade</span>
            </div>
            <div class="card-body">
                <div class="form-grid-2">

                    <!-- ENTRADA -->
                    <div>
                        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;">
                            <span style="font-size:0.65rem;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:var(--info);display:flex;align-items:center;gap:6px;">
                                <i class="bi bi-arrow-right-circle"></i> Entrada
                            </span>
                            <button type="button" class="btn-add btn-add-info" onclick="addAmostra('entrada')"><i class="bi bi-plus-lg"></i> Adicionar</button>
                        </div>
                        <table class="dens-table">
                            <thead><tr><th>Horário</th><th>M³/h</th><th>g/cm³</th><th width="28"></th></tr></thead>
                            <tbody id="container-entrada"></tbody>
                        </table>
                    </div>

                    <!-- SAÍDA -->
                    <div>
                        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;">
                            <span style="font-size:0.65rem;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:var(--success);display:flex;align-items:center;gap:6px;">
                                <i class="bi bi-arrow-left-circle"></i> Saída
                            </span>
                            <button type="button" class="btn-add btn-add-success" onclick="addAmostra('saida')"><i class="bi bi-plus-lg"></i> Adicionar</button>
                        </div>
                        <table class="dens-table">
                            <thead><tr><th>Horário</th><th>M³/h</th><th>g/cm³</th><th width="28"></th></tr></thead>
                            <tbody id="container-saida"></tbody>
                        </table>
                    </div>

                </div>
            </div>
        </div>

        <!-- PARADAS -->
        <div class="card">
            <div class="card-header">
                <span class="section-label"><i class="bi bi-pause-circle"></i> Registro de Paradas e Ocorrências</span>
                <button type="button" class="btn-add btn-add-ore" onclick="addParada()"><i class="bi bi-plus-lg"></i> Nova Parada</button>
            </div>
            <div class="card-body">
                <div id="container-paradas"></div>
                <div id="paradas-empty" style="text-align:center;padding:1.5rem 0;color:var(--mist);font-size:0.8rem;">
                    <i class="bi bi-check-circle" style="font-size:1.5rem;display:block;margin-bottom:6px;opacity:0.3;"></i>
                    Nenhuma parada registrada — clique em "Nova Parada" para adicionar
                </div>
            </div>
        </div>

        <!-- OBSERVAÇÕES + MÍDIAS -->
        <div class="card">
            <div class="card-header">
                <span class="section-label"><i class="bi bi-chat-text"></i> Evidências e Observações Técnicas</span>
            </div>
            <div class="card-body">
                <div class="form-grid-2" style="gap:1.25rem;">
                    <div class="field-group">
                        <label>Relatório Descritivo do Turno</label>
                        <textarea name="comentarios" rows="6" placeholder="Descreva ajustes, trocas de bico, ou qualquer anormalidade observada no turno..."></textarea>
                    </div>
                    <div class="field-group">
                        <label>Mídia do Turno (Fotos / Vídeos)</label>
                        <div class="upload-area" style="flex:1;">
                            <i class="bi bi-cloud-arrow-up"></i>
                            <div style="font-size:0.78rem;color:var(--mist);">Arraste arquivos aqui ou selecione</div>
                            <input type="file" name="midia_rdo[]" multiple accept="image/*,video/*">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- SUBMIT -->
        <div class="submit-bar">
            <button type="submit" class="btn btn-success" style="flex:1;justify-content:center;padding:13px;font-size:0.85rem;">
                <i class="bi bi-check-all"></i> Finalizar RDO e Sincronizar
            </button>
            <a href="listar_rdos.php" class="btn btn-ghost" style="padding:13px 20px;">Cancelar</a>
        </div>

    </form>

    <div style="text-align:center;padding:1rem 0 0.5rem;font-size:0.65rem;color:rgba(136,153,170,0.3);letter-spacing:0.1em;">
        &copy; 2026 SIGM v2.0 · Plus Mineral S.A.
    </div>
</div>

<script src="../js/mapa_bicos_pato.js"></script>
<script>
// ── PRESENÇA (AJAX) ──
function atualizarListaPresenca(turno) {
    const c = document.getElementById('containerPresenca');
    c.innerHTML = '<div style="padding:1.5rem;text-align:center;"><div class="spinner"></div></div>';
    fetch('../buscar_equipe.php?turno=' + turno)
        .then(r => r.text())
        .then(html => { c.innerHTML = html || '<div style="padding:1rem;text-align:center;color:var(--mist);font-size:0.8rem;">Nenhum funcionário encontrado para este turno.</div>'; })
        .catch(() => { c.innerHTML = '<div style="padding:1rem;text-align:center;color:var(--danger);font-size:0.8rem;">Erro ao carregar equipe.</div>'; });
}

// ── DENSIDADE ──
function addAmostra(tipo) {
    const tbody = document.getElementById('container-' + tipo);
    const tr = document.createElement('tr');
    tr.innerHTML = `
        <td><input type="time" name="dens_hora[${tipo}][]" required></td>
        <td><input type="number" step="0.01" name="dens_vazao[${tipo}][]" placeholder="m³/h" required></td>
        <td><input type="number" step="0.001" name="dens_valor[${tipo}][]" placeholder="g/cm³" required></td>
        <td><button type="button" onclick="this.closest('tr').remove()" style="background:none;border:none;color:var(--danger);cursor:pointer;font-size:0.9rem;padding:2px 4px;"><i class="bi bi-trash"></i></button></td>`;
    tbody.appendChild(tr);
}

// ── PARADAS ──
function addParada() {
    document.getElementById('paradas-empty').style.display = 'none';
    const c = document.getElementById('container-paradas');
    const el = document.createElement('div');
    el.className = 'parada-card';
    el.innerHTML = `
        <button type="button" class="btn-remove" onclick="this.parentElement.remove(); checkParadasEmpty()"><i class="bi bi-x"></i></button>
        <div class="form-grid" style="padding-right:2rem;">
            <div class="field-group">
                <label>Área Afetada</label>
                <select name="area_parada[]">
                    <option value="Elétrica">Elétrica</option>
                    <option value="Mecânica">Mecânica</option>
                    <option value="Itaminas">Itaminas</option>
                    <option value="Processo">Processo / Operacional</option>
                </select>
            </div>
            <div class="field-group">
                <label>Início da Parada</label>
                <input type="time" name="hora_inicio[]" onchange="calcularTempoReal(this)" required>
            </div>
            <div class="field-group">
                <label>Término da Parada</label>
                <input type="time" name="hora_termino[]" onchange="calcularTempoReal(this)" required>
            </div>
            <div class="field-group">
                <label>Tempo Real (min)</label>
                <input type="number" name="tempo_real[]" readonly>
            </div>
            <div class="field-group">
                <label>Previsão Inicial (min)</label>
                <input type="number" name="tempo_previsao[]" placeholder="Ex: 30">
            </div>
            <div class="field-group">
                <label>Horário de Retomada</label>
                <input type="time" name="horario_retomada[]">
            </div>
            <div class="field-group" style="grid-column:1/-1;">
                <label>Motivo Detalhado</label>
                <input type="text" name="motivo_parada[]" placeholder="O que aconteceu?" required>
            </div>
        </div>`;
    c.appendChild(el);
}

function checkParadasEmpty() {
    const c = document.getElementById('container-paradas');
    document.getElementById('paradas-empty').style.display = c.children.length === 0 ? 'block' : 'none';
}

function calcularTempoReal(input) {
    const row = input.closest('.form-grid');
    const hI = row.querySelector('[name="hora_inicio[]"]').value;
    const hF = row.querySelector('[name="hora_termino[]"]').value;
    const out = row.querySelector('[name="tempo_real[]"]');
    if(hI && hF) {
        let [h1,m1] = hI.split(':').map(Number);
        let [h2,m2] = hF.split(':').map(Number);
        let diff = (h2*60+m2) - (h1*60+m1);
        if(diff < 0) diff += 1440;
        out.value = diff;
    }
}

// ── ESPINHA ──
function toggleEspinha(show) {
    document.getElementById('container-espinha').style.display = show ? 'block' : 'none';
    if(show) renderMapaObstrucao();
}

function renderMapaObstrucao() {
    if(!window.RdoMapaBicos) return;
    window.RdoMapaBicos.render({
        containerId:'gridEspinha',
        hiddenInputId:'mapa_obstrucao',
        map:<?= json_encode($mapaPadraoBicosPato['mapa'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
        obstructed:'',
        interactive:true
    });
}

// ── INIT ──
window.onload = function() {
    atualizarListaPresenca('<?= $meu_turno_inicial ?>');
    addAmostra('entrada');
    addAmostra('saida');
    addParada();
};
</script>
</body>
</html>