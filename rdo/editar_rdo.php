<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../helpers/bicos_pato.php');

$id = $_GET['id'] ?? null;
if (!$id) { header("Location: listar_rdos.php"); exit; }

$stmt = $conn->prepare("SELECT * FROM rdo_mineracao WHERE id = ?");
$stmt->bind_param("i", $id); $stmt->execute();
$rdo = $stmt->get_result()->fetch_assoc();
if (!$rdo) die("RDO não encontrado.");

$mapaBicosRdo = obterMapaBicosPatoRdo($conn, (int)$id);
if (empty($mapaBicosRdo)) {
    $mapaBicosRdo = obterUltimoMapaBicosPato($conn)['mapa'];
}

$stmt_paradas = $conn->prepare("SELECT * FROM rdo_paradas WHERE rdo_id = ?");
$stmt_paradas->bind_param('i', $id); $stmt_paradas->execute();
$res_paradas = $stmt_paradas->get_result(); $stmt_paradas->close();

$stmt_dens = $conn->prepare("SELECT * FROM rdo_densidades WHERE rdo_id = ? ORDER BY horario_amostra ASC");
$stmt_dens->bind_param('i', $id); $stmt_dens->execute();
$res_dens = $stmt_dens->get_result(); $stmt_dens->close();

$turno_rdo = sanitizeInput($rdo['turno']);
$sql_pre = "SELECT u.id AS usuario_id, u.nome_completo, p.status FROM usuarios u LEFT JOIN rdo_presenca p ON u.id = p.usuario_id AND p.rdo_id = ? WHERE u.turno = ? ORDER BY u.nome_completo ASC";
$stmt_presenca = $conn->prepare($sql_pre);
$stmt_presenca->bind_param('is', $id, $turno_rdo); $stmt_presenca->execute();
$res_presenca = $stmt_presenca->get_result(); $stmt_presenca->close();

$stmt_midias = $conn->prepare("SELECT * FROM rdo_fotos WHERE rdo_id = ?");
$stmt_midias->bind_param('i', $id); $stmt_midias->execute();
$res_midias = $stmt_midias->get_result(); $stmt_midias->close();
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar RDO #<?= $id ?> | SIGM</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    :root {
        --ore:#C8A96E; --ore-dk:#A07840; --ore-lt:rgba(200,169,110,0.1);
        --ink:#0D1117; --slate:#1A2233; --steel:#263248;
        --mist:#8899AA; --cloud:#CDD5E0; --white:#F0F4F8;
        --danger:#D94F4F; --success:#3DAB6A; --warning:#E8A838; --info:#4A90D9;
        --radius:8px; --radius-lg:12px;
    }
    body {
        font-family: 'Barlow', sans-serif;
        background: #111827; color: var(--cloud);
        min-height: 100vh; padding: 1.5rem; font-size: 14px;
    }
    body::before {
        content: ''; position: fixed; inset: 0;
        background-image:
            repeating-linear-gradient(0deg,transparent,transparent 39px,rgba(255,255,255,0.018) 39px,rgba(255,255,255,0.018) 40px),
            repeating-linear-gradient(90deg,transparent,transparent 39px,rgba(255,255,255,0.018) 39px,rgba(255,255,255,0.018) 40px);
        pointer-events: none; z-index: 0;
    }
    .wrap { position: relative; z-index: 1; max-width: 960px; margin: 0 auto; }

    /* HEADER */
    .rdo-header {
        background: var(--slate);
        border: 1px solid rgba(200,169,110,0.15);
        border-radius: var(--radius-lg);
        padding: 1.25rem 1.5rem;
        display: flex; align-items: center; justify-content: space-between;
        margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;
    }
    .rdo-id { font-family: 'Barlow Condensed',sans-serif; font-size:1.8rem; font-weight:700; color:var(--ore); line-height:1; }
    .rdo-sub { font-size:0.72rem; color:var(--mist); margin-top:4px; }

    /* FORM CARD */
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
    .section-title {
        font-size: 0.62rem; font-weight: 700;
        letter-spacing: 0.18em; text-transform: uppercase;
        color: var(--ore); display: flex; align-items: center; gap: 6px;
    }
    .card-body { padding: 1.25rem; }

    /* FIELDS */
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
        padding: 8px 12px;
        font-family: 'Barlow', sans-serif; font-size: 0.88rem;
        color: var(--white); outline: none;
        transition: border-color 0.15s;
        width: 100%;
    }
    .field-group input:focus,
    .field-group select:focus,
    .field-group textarea:focus { border-color: var(--ore); }
    .field-group select option { background: var(--slate); }
    .field-group input[readonly] { color: var(--mist); cursor: not-allowed; }
    .field-group textarea { resize: vertical; min-height: 100px; line-height: 1.6; }

    /* PARADA CARD */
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
        background: none; border: none;
        color: var(--mist); font-size: 1rem; cursor: pointer;
        width: 24px; height: 24px;
        display: flex; align-items: center; justify-content: center;
        border-radius: var(--radius); transition: color 0.15s, background 0.15s;
    }
    .btn-remove:hover { color: var(--danger); background: rgba(217,79,79,0.08); }

    /* PRESENÇA */
    .presenca-table { width: 100%; border-collapse: collapse; }
    .presenca-table thead th {
        padding: 8px 12px; font-size: 0.6rem; font-weight: 700;
        letter-spacing: 0.14em; text-transform: uppercase; color: var(--mist);
        background: rgba(200,169,110,0.04);
        border-bottom: 1px solid rgba(200,169,110,0.08);
    }
    .presenca-table tbody td {
        padding: 8px 12px; border-bottom: 1px solid rgba(255,255,255,0.04);
        color: var(--cloud); font-size: 0.82rem;
    }
    .presenca-table tbody tr:last-child td { border-bottom: none; }

    .radio-group { display: flex; gap: 4px; }
    .radio-btn input[type=radio] { display: none; }
    .radio-btn label {
        padding: 5px 12px; border-radius: var(--radius);
        border: 1px solid rgba(200,169,110,0.2);
        font-size: 0.7rem; font-weight: 700; letter-spacing: 0.08em;
        text-transform: uppercase; cursor: pointer;
        transition: all 0.15s; color: var(--mist);
        display: inline-block;
    }
    .radio-btn input[type=radio][value=presente]:checked + label { background: rgba(61,171,106,0.15); color: #6FD4A0; border-color: rgba(61,171,106,0.3); }
    .radio-btn input[type=radio][value=ausente]:checked  + label { background: rgba(217,79,79,0.15);  color: #F4A0A0; border-color: rgba(217,79,79,0.3);  }
    .radio-btn label:hover { border-color: var(--ore); color: var(--ore); }

    /* DENSITY TABLE */
    .dens-table { width: 100%; border-collapse: collapse; font-size: 0.8rem; }
    .dens-table thead th {
        padding: 7px 10px; font-size: 0.58rem; font-weight: 700;
        letter-spacing: 0.12em; text-transform: uppercase; color: var(--mist);
        border-bottom: 1px solid rgba(200,169,110,0.08);
    }
    .dens-table tbody td { padding: 6px 8px; border-bottom: 1px solid rgba(255,255,255,0.03); }
    .dens-table input {
        background: var(--steel); border: 1px solid rgba(200,169,110,0.12);
        border-radius: 4px; padding: 5px 8px;
        font-family: 'Barlow', sans-serif; font-size: 0.8rem;
        color: var(--white); outline: none; width: 100%;
        transition: border-color 0.15s;
    }
    .dens-table input:focus { border-color: var(--ore); }

    /* BUTTONS */
    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 8px 16px; border-radius: var(--radius);
        font-size: 0.78rem; font-weight: 600; letter-spacing: 0.06em;
        text-transform: uppercase; text-decoration: none; border: 1px solid;
        cursor: pointer; transition: background 0.15s, color 0.15s;
        font-family: 'Barlow', sans-serif;
    }
    .btn-ghost  { border-color: rgba(200,169,110,0.2); color: var(--mist); background: transparent; }
    .btn-ghost:hover  { border-color: var(--ore); color: var(--ore); }
    .btn-ore    { border-color: var(--ore);     color: var(--ink);  background: var(--ore); }
    .btn-ore:hover    { background: var(--ore-dk); }
    .btn-outline { border-color: rgba(200,169,110,0.2); color: var(--ore); background: transparent; }
    .btn-outline:hover { background: var(--ore-lt); }
    .btn-success { border-color: var(--success); color: var(--ink); background: var(--success); }
    .btn-success:hover { background: #2e8a55; }
    .btn-danger  { border-color: rgba(217,79,79,0.3); color: #F4A0A0; background: transparent; }
    .btn-danger:hover  { background: rgba(217,79,79,0.1); }

    .btn-add {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 6px 14px; border-radius: 20px;
        font-size: 0.72rem; font-weight: 700; letter-spacing: 0.08em;
        text-transform: uppercase; border: 1px solid; cursor: pointer;
        font-family: 'Barlow', sans-serif; transition: all 0.15s;
    }
    .btn-add-info { border-color: rgba(74,144,217,0.3); color: #90C0F0; background: transparent; }
    .btn-add-info:hover { background: rgba(74,144,217,0.1); }
    .btn-add-success { border-color: rgba(61,171,106,0.3); color: #6FD4A0; background: transparent; }
    .btn-add-success:hover { background: rgba(61,171,106,0.1); }
    .btn-add-ore { border-color: rgba(200,169,110,0.3); color: var(--ore); background: transparent; }
    .btn-add-ore:hover { background: var(--ore-lt); }

    /* MEDIA */
    .media-grid { display: flex; flex-wrap: wrap; gap: 10px; }
    .media-thumb {
        position: relative; width: 90px; height: 90px;
        border-radius: var(--radius); overflow: hidden;
        border: 1px solid rgba(200,169,110,0.15); background: var(--ink);
        flex-shrink: 0;
    }
    .media-thumb img, .media-thumb video { width: 100%; height: 100%; object-fit: cover; }
    .btn-del-media {
        position: absolute; top: 3px; right: 3px;
        background: rgba(217,79,79,0.85); color: #fff; border: none;
        border-radius: 50%; width: 20px; height: 20px;
        font-size: 11px; cursor: pointer; line-height: 1;
        display: flex; align-items: center; justify-content: center;
    }
    .media-thumb.marked { opacity: 0.25; filter: grayscale(1); outline: 2px solid var(--danger); }

    /* ESPINHA */
    .espinha-wrap { overflow-x: auto; }
    .espinha-grid { display: flex; gap: 7px; justify-content: center; min-width: 1160px; padding: 1.25rem; }
    .coluna-bicos { display: flex; flex-direction: column; gap: 5px; align-items: center; }
    .bico { width: 13px; height: 13px; background: rgba(200,169,110,0.08); border: 1px solid rgba(200,169,110,0.2); border-radius: 3px; cursor: pointer; transition: all 0.1s; }
    .bico:hover { border-color: var(--ore); background: var(--ore-lt); }
    .bico.selected { background: var(--danger); border-color: #900; box-shadow: 0 0 5px rgba(217,79,79,0.5); }
    .col-lbl { font-size: 8px; color: var(--mist); margin-top: 4px; }
    .espinha-eixo { width: 4px; min-height: 160px; background: var(--ore); border-radius: 4px; flex-shrink: 0; margin: 0 6px; position: relative; }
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
    .rdo-map-nozzle-circle { stroke-width:1.2; }
    .rdo-map-open .rdo-map-nozzle-circle { fill:#3DAB6A; stroke:#a0e3bb; }
    .rdo-map-closed .rdo-map-nozzle-circle { fill:#3a1c22; stroke:#c24747; }
    .rdo-map-obstructed .rdo-map-nozzle-circle { fill:#d94f4f; stroke:#ff9a9a; }
    .rdo-map-missing .rdo-map-nozzle-circle { fill:#3b2a16; stroke:#e8a838; }
    .rdo-map-cap { stroke:#d94f4f; stroke-width:1.4; }
    .rdo-map-missing-mark { stroke:#fde3a7; stroke-width:1.5; }
    .rdo-map-beak { fill:#7fd9a0; stroke:#a0e3bb; }

    .submit-bar {
        display: flex; gap: 10px; margin-top: 1.5rem;
        padding: 1.25rem; background: var(--slate);
        border: 1px solid rgba(200,169,110,0.1);
        border-radius: var(--radius-lg);
    }

    @keyframes fadeUp { from{opacity:0;transform:translateY(8px);}to{opacity:1;transform:translateY(0);} }
    .card { animation: fadeUp 0.35s ease both; }

    @media(max-width:600px) {
        .form-grid, .form-grid-2 { grid-template-columns: 1fr; }
    }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="wrap">

    <!-- HEADER -->
    <div class="rdo-header">
        <div>
            <div class="rdo-id">Editar RDO #<?= $id ?></div>
            <div class="rdo-sub">Registro original: <?= date('d/m/Y', strtotime($rdo['data_rdo'])) ?> · Turno <?= $rdo['turno'] ?></div>
        </div>
        <a href="listar_rdos.php" class="btn btn-ghost"><i class="bi bi-arrow-left"></i> Voltar</a>
    </div>

    <form action="atualizar_rdo.php" method="POST" enctype="multipart/form-data">
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">

        <!-- DADOS PRINCIPAIS -->
        <div class="card">
            <div class="card-header"><span class="section-title"><i class="bi bi-calendar3"></i> Dados do Turno</span></div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="field-group">
                        <label>Data Operacional</label>
                        <input type="date" name="data_rdo" value="<?= $rdo['data_rdo'] ?>" required>
                    </div>
                    <div class="field-group">
                        <label>Turno</label>
                        <select name="turno">
                            <?php foreach(['A','B','C','D'] as $t): ?>
                            <option value="<?= $t ?>" <?= $rdo['turno']==$t?'selected':'' ?>>Turno <?= $t ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field-group">
                        <label>Condição Climática</label>
                        <select name="clima">
                            <?php foreach(['Sol','Nublado','Chuva','Chuva Forte'] as $c): ?>
                            <option value="<?= $c ?>" <?= $rdo['clima']==$c?'selected':'' ?>><?= $c ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field-group">
                        <label>Líder de Turno</label>
                        <input type="text" name="lider_turno" value="<?= htmlspecialchars($rdo['lider_turno']) ?>">
                    </div>
                </div>
            </div>
        </div>

        <!-- CHECKLIST -->
        <div class="card">
            <div class="card-header"><span class="section-title"><i class="bi bi-clipboard-check"></i> Check-list de Integridade</span></div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="field-group">
                        <label>Tanque &gt; 85%?</label>
                        <select name="nivel_agua_ok">
                            <option value="1" <?= $rdo['nivel_agua_ok']==1?'selected':'' ?>>Sim — Dentro da meta</option>
                            <option value="0" <?= $rdo['nivel_agua_ok']==0?'selected':'' ?>>Não — Abaixo</option>
                        </select>
                    </div>
                    <div class="field-group">
                        <label>Calha Obstruída?</label>
                        <select name="calha_obstruida">
                            <option value="0" <?= $rdo['calha_obstruida']==0?'selected':'' ?>>Não</option>
                            <option value="1" <?= $rdo['calha_obstruida']==1?'selected':'' ?>>Sim</option>
                        </select>
                    </div>
                    <div class="field-group">
                        <label>Bicos Entupidos?</label>
                        <select name="obstrucao_bicos" onchange="toggleEspinha(this.value=='1')">
                            <option value="0" <?= $rdo['obstrucao_bicos']==0?'selected':'' ?>>Não</option>
                            <option value="1" <?= $rdo['obstrucao_bicos']==1?'selected':'' ?>>Sim</option>
                        </select>
                    </div>
                </div>

                <!-- ESPINHA -->
                <div id="container-espinha" style="display:<?= $rdo['obstrucao_bicos']?'block':'none' ?>;margin-top:1.25rem;">
                    <div style="font-size:0.65rem;font-weight:700;letter-spacing:0.15em;text-transform:uppercase;color:var(--danger);margin-bottom:8px;">
                        <i class="bi bi-exclamation-octagon me-1"></i> Mapa de Obstrução — clique nos bicos afetados
                    </div>
                    <div class="rdo-bicos-stage"><div id="gridEspinha"></div></div>
                    <input type="hidden" name="mapa_obstrucao" id="mapa_obstrucao" value="<?= htmlspecialchars($rdo['mapa_obstrucao'] ?? '') ?>">
                </div>
            </div>
        </div>

        <!-- PRESENÇA -->
        <div class="card">
            <div class="card-header"><span class="section-title"><i class="bi bi-people"></i> Lista de Presença — Turno <?= $turno_rdo ?></span></div>
            <div class="card-body" style="padding:0;">
                <table class="presenca-table">
                    <thead><tr><th style="padding-left:1.25rem;">Funcionário</th><th style="text-align:center;padding-right:1.25rem;">Status</th></tr></thead>
                    <tbody>
                    <?php if($res_presenca->num_rows > 0): ?>
                        <?php while($pre = $res_presenca->fetch_assoc()): ?>
                        <tr>
                            <td style="padding-left:1.25rem;font-weight:500;color:var(--white);"><?= htmlspecialchars($pre['nome_completo']) ?></td>
                            <td style="text-align:center;padding-right:1.25rem;">
                                <div class="radio-group">
                                    <div class="radio-btn">
                                        <input type="radio" name="presenca[<?= $pre['usuario_id'] ?>]" id="p_<?= $pre['usuario_id'] ?>" value="presente" <?= $pre['status']=='presente'?'checked':'' ?>>
                                        <label for="p_<?= $pre['usuario_id'] ?>">Presente</label>
                                    </div>
                                    <div class="radio-btn">
                                        <input type="radio" name="presenca[<?= $pre['usuario_id'] ?>]" id="a_<?= $pre['usuario_id'] ?>" value="ausente" <?= $pre['status']=='ausente'?'checked':'' ?>>
                                        <label for="a_<?= $pre['usuario_id'] ?>">Ausente</label>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="2" style="text-align:center;color:var(--mist);padding:1.5rem;">Nenhum funcionário para o Turno <?= $turno_rdo ?>.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- PARADAS -->
        <div class="card">
            <div class="card-header">
                <span class="section-title"><i class="bi bi-pause-circle"></i> Registro de Paradas</span>
                <button type="button" class="btn-add btn-add-ore" onclick="addParada()"><i class="bi bi-plus-lg"></i> Nova Parada</button>
            </div>
            <div class="card-body">
                <div id="container-paradas">
                <?php while($p = $res_paradas->fetch_assoc()): ?>
                <div class="parada-card">
                    <button type="button" class="btn-remove" onclick="this.parentElement.remove()" title="Remover"><i class="bi bi-x"></i></button>
                    <div class="form-grid" style="padding-right:2rem;">
                        <div class="field-group">
                            <label>Área</label>
                            <select name="area_parada[]">
                                <?php foreach(['Elétrica','Mecânica','Processo','Itaminas'] as $a): ?>
                                <option value="<?= $a ?>" <?= $p['area']==$a?'selected':'' ?>><?= $a ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field-group">
                            <label>Início</label>
                            <input type="time" name="hora_inicio[]" value="<?= $p['hora_inicio'] ?>" onchange="calcularTempoReal(this)">
                        </div>
                        <div class="field-group">
                            <label>Término</label>
                            <input type="time" name="hora_termino[]" value="<?= $p['hora_termino'] ?>" onchange="calcularTempoReal(this)">
                        </div>
                        <div class="field-group">
                            <label>Real (min)</label>
                            <input type="number" name="tempo_real[]" value="<?= $p['real_min'] ?>" readonly>
                        </div>
                        <div class="field-group">
                            <label>Retomada</label>
                            <input type="time" name="horario_retomada[]" value="<?= $p['horario_retomada'] ?>">
                        </div>
                        <div class="field-group" style="grid-column: 1/-1;">
                            <label>Motivo</label>
                            <input type="text" name="motivo_parada[]" value="<?= htmlspecialchars($p['motivo']) ?>">
                        </div>
                    </div>
                </div>
                <?php endwhile; ?>
                </div>
            </div>
        </div>

        <!-- DENSIDADE -->
        <div class="card">
            <div class="card-header"><span class="section-title"><i class="bi bi-activity"></i> Vazão e Densidade</span></div>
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
                            <thead><tr><th>Horário</th><th>M³/h</th><th>g/cm³</th><th width="30"></th></tr></thead>
                            <tbody id="container-entrada">
                            <?php $res_dens->data_seek(0); while($d=$res_dens->fetch_assoc()): if($d['tipo']!='entrada') continue; ?>
                            <tr>
                                <td><input type="time" name="dens_hora[entrada][]" value="<?= $d['horario_amostra'] ?>" required></td>
                                <td><input type="number" step="0.01" name="dens_vazao[entrada][]" value="<?= $d['vazao_m3h'] ?>" required></td>
                                <td><input type="number" step="0.001" name="dens_valor[entrada][]" value="<?= $d['valor_densidade'] ?>" required></td>
                                <td><button type="button" onclick="this.closest('tr').remove()" style="background:none;border:none;color:var(--danger);cursor:pointer;font-size:0.9rem;"><i class="bi bi-trash"></i></button></td>
                            </tr>
                            <?php endwhile; ?>
                            </tbody>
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
                            <thead><tr><th>Horário</th><th>M³/h</th><th>g/cm³</th><th width="30"></th></tr></thead>
                            <tbody id="container-saida">
                            <?php $res_dens->data_seek(0); while($d=$res_dens->fetch_assoc()): if($d['tipo']!='saida') continue; ?>
                            <tr>
                                <td><input type="time" name="dens_hora[saida][]" value="<?= $d['horario_amostra'] ?>" required></td>
                                <td><input type="number" step="0.01" name="dens_vazao[saida][]" value="<?= $d['vazao_m3h'] ?>" required></td>
                                <td><input type="number" step="0.001" name="dens_valor[saida][]" value="<?= $d['valor_densidade'] ?>" required></td>
                                <td><button type="button" onclick="this.closest('tr').remove()" style="background:none;border:none;color:var(--danger);cursor:pointer;font-size:0.9rem;"><i class="bi bi-trash"></i></button></td>
                            </tr>
                            <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- MÍDIAS -->
        <div class="card">
            <div class="card-header"><span class="section-title"><i class="bi bi-camera"></i> Evidências e Mídias</span></div>
            <div class="card-body">
                <div class="media-grid" id="lista-midias-atuais" style="margin-bottom:1rem;">
                <?php while($m = $res_midias->fetch_assoc()):
                    $ext = pathinfo($m['caminho'], PATHINFO_EXTENSION);
                    $is_video = in_array(strtolower($ext),['mp4','webm','ogg']);
                ?>
                <div class="media-thumb" id="midia_container_<?= $m['id'] ?>">
                    <?php if($is_video): ?>
                        <video src="<?= $m['caminho'] ?>"></video>
                    <?php else: ?>
                        <img src="<?= $m['caminho'] ?>" alt="Evidência">
                    <?php endif; ?>
                    <button type="button" class="btn-del-media" onclick="removerMidia(<?= $m['id'] ?>)">×</button>
                    <input type="hidden" name="delete_midias[]" id="input_del_<?= $m['id'] ?>" value="" disabled>
                </div>
                <?php endwhile; ?>
                </div>
                <div class="field-group">
                    <label>Adicionar Novas Mídias</label>
                    <input type="file" name="novas_midias[]" multiple accept="image/*,video/*">
                </div>
                <div style="font-size:0.7rem;color:var(--mist);margin-top:6px;">Selecione várias imagens ou vídeos de uma vez.</div>
            </div>
        </div>

        <!-- OBSERVAÇÕES -->
        <div class="card">
            <div class="card-header"><span class="section-title"><i class="bi bi-chat-text"></i> Observações Gerais</span></div>
            <div class="card-body">
                <div class="field-group">
                    <label>Relatório descritivo do turno</label>
                    <textarea name="comentarios" rows="5"><?= htmlspecialchars($rdo['comentarios']) ?></textarea>
                </div>
            </div>
        </div>

        <div class="card" style="border-color:rgba(232,168,56,.35);">
            <div class="card-header"><span class="section-title" style="color:var(--warning);"><i class="bi bi-shield-check"></i> Justificativa da edição</span></div>
            <div class="card-body">
                <div class="field-group">
                    <label>Por que este RDO está sendo alterado?</label>
                    <textarea name="justificativa_edicao" rows="3" minlength="10" maxlength="1000" required placeholder="Descreva o motivo da correção ou alteração..."></textarea>
                </div>
            </div>
        </div>

        <!-- SUBMIT -->
        <div class="submit-bar">
            <button type="submit" class="btn btn-success" style="flex:1;justify-content:center;padding:12px;">
                <i class="bi bi-check-circle"></i> Atualizar RDO
            </button>
            <a href="listar_rdos.php" class="btn btn-ghost">Cancelar</a>
        </div>

    </form>

    <div style="text-align:center;padding:1rem 0 0.5rem;font-size:0.65rem;color:rgba(136,153,170,0.3);letter-spacing:0.1em;">
        &copy; 2026 SIGM v2.0 · Plus Mineral S.A.
    </div>
</div>

<script src="../js/mapa_bicos_pato.js"></script>
<script>
const mapaSalvo = "<?= addslashes($rdo['mapa_obstrucao'] ?? '') ?>";

function renderMapaObstrucao() {
    if(!window.RdoMapaBicos) return;
    window.RdoMapaBicos.render({
        containerId:'gridEspinha',
        hiddenInputId:'mapa_obstrucao',
        map:<?= json_encode($mapaBicosRdo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
        obstructed:mapaSalvo,
        interactive:true
    });
}

function toggleEspinha(show) {
    document.getElementById('container-espinha').style.display = show ? 'block' : 'none';
    if(show) renderMapaObstrucao();
}

// PARADAS
function calcularTempoReal(input) {
    const row = input.closest('.form-grid');
    const hIni = row.querySelector('[name="hora_inicio[]"]').value;
    const hFim = row.querySelector('[name="hora_termino[]"]').value;
    const inputReal = row.querySelector('[name="tempo_real[]"]');
    if(hIni && hFim) {
        let [h1,m1] = hIni.split(':').map(Number);
        let [h2,m2] = hFim.split(':').map(Number);
        let t1 = h1*60+m1, t2 = h2*60+m2;
        if(t2<t1) t2+=1440;
        inputReal.value = t2-t1;
    }
}

function addParada() {
    const el = document.createElement('div');
    el.className = 'parada-card';
    el.innerHTML = `
        <button type="button" class="btn-remove" onclick="this.parentElement.remove()"><i class="bi bi-x"></i></button>
        <div class="form-grid" style="padding-right:2rem;">
            <div class="field-group">
                <label>Área</label>
                <select name="area_parada[]">
                    <option value="Elétrica">Elétrica</option>
                    <option value="Mecânica">Mecânica</option>
                    <option value="Processo">Processo</option>
                    <option value="Itaminas">Itaminas</option>
                </select>
            </div>
            <div class="field-group">
                <label>Início</label>
                <input type="time" name="hora_inicio[]" onchange="calcularTempoReal(this)">
            </div>
            <div class="field-group">
                <label>Término</label>
                <input type="time" name="hora_termino[]" onchange="calcularTempoReal(this)">
            </div>
            <div class="field-group">
                <label>Real (min)</label>
                <input type="number" name="tempo_real[]" readonly>
            </div>
            <div class="field-group">
                <label>Retomada</label>
                <input type="time" name="horario_retomada[]">
            </div>
            <div class="field-group" style="grid-column:1/-1;">
                <label>Motivo</label>
                <input type="text" name="motivo_parada[]">
            </div>
        </div>`;
    document.getElementById('container-paradas').appendChild(el);
}

// DENSIDADE
function addAmostra(tipo) {
    const el = document.createElement('tr');
    el.innerHTML = `
        <td><input type="time" name="dens_hora[${tipo}][]" required></td>
        <td><input type="number" step="0.01" name="dens_vazao[${tipo}][]" placeholder="m³/h" required></td>
        <td><input type="number" step="0.001" name="dens_valor[${tipo}][]" placeholder="g/cm³" required></td>
        <td><button type="button" onclick="this.closest('tr').remove()" style="background:none;border:none;color:var(--danger);cursor:pointer;font-size:0.9rem;"><i class="bi bi-trash"></i></button></td>`;
    document.getElementById('container-' + tipo).appendChild(el);
}

// MÍDIAS
function removerMidia(id) {
    const c = document.getElementById('midia_container_' + id);
    const inp = document.getElementById('input_del_' + id);
    if(c.classList.contains('marked')) {
        c.classList.remove('marked'); inp.value = ''; inp.disabled = true;
    } else {
        if(confirm('Deseja excluir esta mídia ao atualizar?')) {
            c.classList.add('marked'); inp.value = id; inp.disabled = false;
        }
    }
}

window.onload = () => {
    if(<?= (int)$rdo['obstrucao_bicos'] ?>) renderMapaObstrucao();
};
</script>
</body>
</html>