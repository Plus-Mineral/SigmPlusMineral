<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../helpers/bicos_pato.php');

$id = $_GET['id'] ?? 0;
$stmt = $conn->prepare("SELECT * FROM rdo_mineracao WHERE id = ?");
$stmt->bind_param("i", $id); $stmt->execute();
$rdo = $stmt->get_result()->fetch_assoc();
if (!$rdo) die("RDO não encontrado.");

$mapaBicosRdo = obterMapaBicosPatoRdo($conn, (int)$id);
if (empty($mapaBicosRdo)) {
    $mapaBicosRdo = obterUltimoMapaBicosPato($conn)['mapa'];
}

$stmt_e = $conn->prepare("SELECT p.status, u.nome_completo, u.funcao FROM rdo_presenca p JOIN usuarios u ON p.usuario_id = u.id WHERE p.rdo_id = ? ORDER BY u.nome_completo ASC");
$stmt_e->bind_param("i", $id); $stmt_e->execute();
$equipe = $stmt_e->get_result();

$stmt_dens = $conn->prepare("SELECT horario_amostra, valor_densidade, vazao_m3h, tipo FROM rdo_densidades WHERE rdo_id = ? ORDER BY horario_amostra ASC");
$stmt_dens->bind_param("i", $id); $stmt_dens->execute();
$res_densidade = $stmt_dens->get_result();

$amostras_entrada = []; $amostras_saida = []; $amostras_por_hora = [];
while($d = $res_densidade->fetch_assoc()) {
    $hora = date('H:i', strtotime($d['horario_amostra']));
    if ($d['tipo'] == 'entrada') $amostras_entrada[] = $d;
    else $amostras_saida[] = $d;
    $amostras_por_hora[$hora][$d['tipo']] = (float)$d['valor_densidade'];
}
$labels = []; $dens_entrada_grafico = []; $dens_saida_grafico = [];
ksort($amostras_por_hora);
foreach($amostras_por_hora as $hora => $tipos) {
    $labels[] = $hora;
    $dens_entrada_grafico[] = $tipos['entrada'] ?? null;
    $dens_saida_grafico[] = $tipos['saida'] ?? null;
}

$stmt_p = $conn->prepare("SELECT area, hora_inicio, hora_termino, real_min, motivo, previsao_min, horario_retomada FROM rdo_paradas WHERE rdo_id = ?");
$stmt_p->bind_param("i", $id); $stmt_p->execute();
$paradas = $stmt_p->get_result();

$stmt_m = $conn->prepare("SELECT * FROM rdo_fotos WHERE rdo_id = ?");
$stmt_m->bind_param("i", $id); $stmt_m->execute();
$midias = $stmt_m->get_result();

$stmt_h = $conn->prepare(
    "SELECT h.versao, h.acao, h.justificativa, h.snapshot_json, h.criado_em, u.nome_completo
     FROM rdo_historico_edicoes h
     LEFT JOIN usuarios u ON u.id = h.usuario_id
     WHERE h.rdo_id = ?
     ORDER BY h.versao DESC"
);
$stmt_h->bind_param("i", $id); $stmt_h->execute();
$historico_rdo = $stmt_h->get_result();
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RDO #<?= $rdo['id'] ?> | SIGM</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
    .wrap { position: relative; z-index: 1; max-width: 1100px; margin: 0 auto; }

    /* HEADER STRIP */
    .rdo-header {
        background: var(--slate);
        border: 1px solid rgba(200,169,110,0.15);
        border-radius: var(--radius-lg);
        padding: 1.25rem 1.5rem;
        display: flex; align-items: center; justify-content: space-between;
        margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;
    }
    .rdo-id {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 1.8rem; font-weight: 700; color: var(--ore); line-height: 1;
    }
    .rdo-sub { font-size: 0.75rem; color: var(--mist); margin-top: 4px; }
    .header-actions { display: flex; gap: 8px; }
    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 8px 16px; border-radius: var(--radius);
        font-size: 0.75rem; font-weight: 600;
        letter-spacing: 0.06em; text-transform: uppercase;
        text-decoration: none; border: 1px solid; cursor: pointer;
        transition: background 0.15s; font-family: 'Barlow', sans-serif;
    }
    .btn-ghost { border-color: rgba(200,169,110,0.2); color: var(--mist); background: transparent; }
    .btn-ghost:hover { border-color: var(--ore); color: var(--ore); }
    .btn-ore { border-color: var(--ore); color: var(--ink); background: var(--ore); }
    .btn-ore:hover { background: var(--ore-dk); }

    /* LAYOUT */
    .layout { display: grid; grid-template-columns: 1fr 320px; gap: 1.25rem; }
    @media(max-width:900px) { .layout { grid-template-columns: 1fr; } }

    /* CARD */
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
    }
    .section-title {
        font-size: 0.62rem; font-weight: 700;
        letter-spacing: 0.18em; text-transform: uppercase;
        color: var(--ore); display: flex; align-items: center; gap: 6px;
    }
    .card-body { padding: 1.25rem; }

    /* INFO GRID */
    .info-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(120px,1fr)); gap: 1px; background: rgba(200,169,110,0.08); border-radius: var(--radius); overflow: hidden; }
    .info-cell { background: var(--steel); padding: 12px 14px; text-align: center; }
    .info-lbl { font-size: 0.58rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--mist); margin-bottom: 6px; }
    .info-val { font-weight: 600; font-size: 0.88rem; color: var(--white); }

    /* BADGE */
    .badge {
        display: inline-flex; align-items: center; gap: 4px;
        padding: 3px 8px; border-radius: 20px;
        font-size: 0.62rem; font-weight: 700; white-space: nowrap;
    }
    .badge.success { background: rgba(61,171,106,0.15); color: #6FD4A0; border: 1px solid rgba(61,171,106,0.25); }
    .badge.danger  { background: rgba(217,79,79,0.15);  color: #F4A0A0; border: 1px solid rgba(217,79,79,0.25); }
    .badge.warning { background: rgba(232,168,56,0.15); color: #F0C874; border: 1px solid rgba(232,168,56,0.25); }
    .badge.info    { background: rgba(74,144,217,0.15); color: #90C0F0; border: 1px solid rgba(74,144,217,0.25); }
    .badge.neutral { background: rgba(136,153,170,0.12); color: var(--mist); border: 1px solid rgba(136,153,170,0.2); }

    /* EQUIPE */
    .equipe-item {
        display: flex; align-items: center; justify-content: space-between;
        padding: 8px 12px; border-radius: var(--radius);
        background: var(--steel); margin-bottom: 6px;
        border: 1px solid rgba(200,169,110,0.08);
    }
    .equipe-nome { font-weight: 600; font-size: 0.82rem; color: var(--white); }
    .equipe-cargo { font-size: 0.65rem; color: var(--mist); margin-top: 1px; }

    /* TABLE */
    table.data { width: 100%; border-collapse: collapse; font-size: 0.78rem; }
    table.data thead th {
        padding: 9px 12px; font-size: 0.58rem; font-weight: 700;
        letter-spacing: 0.14em; text-transform: uppercase;
        color: var(--mist); background: rgba(200,169,110,0.04);
        border-bottom: 1px solid rgba(200,169,110,0.08);
    }
    table.data tbody td {
        padding: 9px 12px; border-bottom: 1px solid rgba(255,255,255,0.04);
        color: var(--cloud); vertical-align: middle;
    }
    table.data tbody tr:last-child td { border-bottom: none; }
    table.data tbody tr:hover td { background: rgba(200,169,110,0.03); }

    /* DENSITY CHART */
    .chart-wrap { height: 220px; position: relative; }

    /* ESPINHA */
    .espinha-view { display: flex; gap: 7px; justify-content: center; overflow-x: auto; padding: 1.25rem; background: var(--steel); border-radius: var(--radius); min-width: 1160px; }
    .rdo-bicos-stage { overflow-x:auto; background:radial-gradient(ellipse at 50% 0%,#1d2a40 0%,#131b29 70%); border:1px solid rgba(200,169,110,.12); border-radius:9px; padding:.25rem; }
    .rdo-bicos-svg { display:block; width:100%; min-width:820px; height:auto; }
    .rdo-bicos-svg text { font-family:'Barlow',sans-serif; fill:#8899AA; }
    .rdo-map-title { font:600 12px 'Barlow Condensed',sans-serif; letter-spacing:.14em; fill:#CDD5E0; }
    .rdo-map-center-chip { font:700 11px 'Barlow Condensed',sans-serif; letter-spacing:.12em; fill:#0D1117; }
    .rdo-map-num,.rdo-map-row { font:600 10px 'Barlow Condensed',sans-serif; fill:#CDD5E0; }
    .rdo-map-block { font:700 11px 'Barlow Condensed',sans-serif; letter-spacing:.1em; fill:#C8A96E; }
    .rdo-map-pipe { stroke:#8a7f4a; stroke-width:4; stroke-linecap:round; }
    .rdo-map-flow { stroke:#6cb6ff; stroke-width:2; stroke-dasharray:10 8; }
    .rdo-map-center-open { fill:#2fb8a6; stroke:#9ae8dc; }
    .rdo-map-center-obstructed { fill:#d94f4f; stroke:#ff9a9a; stroke-width:2; }
    .rdo-map-nozzle-circle { stroke-width:1.2; }
    .rdo-map-open .rdo-map-nozzle-circle { fill:#3DAB6A; stroke:#a0e3bb; }
    .rdo-map-closed .rdo-map-nozzle-circle { fill:#3a1c22; stroke:#c24747; }
    .rdo-map-obstructed .rdo-map-nozzle-circle { fill:#d94f4f; stroke:#ff9a9a; }
    .rdo-map-missing .rdo-map-nozzle-circle { fill:#3b2a16; stroke:#e8a838; }
    .rdo-map-cap { stroke:#d94f4f; stroke-width:1.4; }
    .rdo-map-missing-mark { stroke:#fde3a7; stroke-width:1.5; }
    .rdo-map-beak { fill:#7fd9a0; stroke:#a0e3bb; }
    .espinha-centro-view { width: 3px; min-height: 150px; background: var(--ore); margin: 0 8px; border-radius: 4px; flex-shrink: 0; position: relative; }
    .espinha-centro-view::after { content: 'COLUNA CENTRAL'; position: absolute; top: 50%; left: 6px; writing-mode: vertical-rl; color: var(--ore); font-size: 8px; font-weight: 700; }
    .coluna-bicos { display: flex; flex-direction: column; gap: 3px; align-items: center; }
    .bico-v { width: 10px; height: 10px; background: rgba(200,169,110,0.1); border: 1px solid rgba(200,169,110,0.2); border-radius: 2px; }
    .bico-v.blocked { background: var(--danger); border-color: #900; box-shadow: 0 0 5px rgba(217,79,79,0.5); }
    .label-c { font-size: 8px; color: var(--mist); margin-top: 4px; letter-spacing: 0.05em; }

    /* MEDIA */
    .media-grid { display: grid; grid-template-columns: 1fr; gap: 10px; }
    .media-item { border-radius: var(--radius); overflow: hidden; background: #000; height: 220px; display: flex; align-items: center; justify-content: center; border: 1px solid rgba(200,169,110,0.1); }
    .media-item img, .media-item video { max-width: 100%; max-height: 100%; object-fit: contain; }

    /* COMMENTS */
    .comment-box {
        background: var(--steel); border: 1px solid rgba(200,169,110,0.1);
        border-radius: var(--radius); padding: 1rem;
        font-size: 0.85rem; line-height: 1.7; color: var(--cloud);
        white-space: pre-wrap; min-height: 80px;
    }

    /* VAZ TABLE */
    .vaz-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
    @media(max-width:600px) { .vaz-grid { grid-template-columns: 1fr; } }
    .vaz-head { font-size: 0.65rem; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; margin-bottom: 8px; display: flex; align-items: center; gap: 6px; }

    @keyframes fadeUp { from{opacity:0;transform:translateY(8px);}to{opacity:1;transform:translateY(0);} }
    .card { animation: fadeUp 0.35s ease both; }

    @media print {
        body { background: white; color: #000; padding: 0; }
        body::before { display: none; }
        .no-print { display: none; }
        .card { background: white; border: 1px solid #ddd; }
        .card-header { background: #073532; }
    }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="wrap">

    <!-- HEADER -->
    <div class="rdo-header no-print">
        <div>
            <div class="rdo-id">RDO #<?= $rdo['id'] ?></div>
            <div class="rdo-sub">
                <?= date('d/m/Y', strtotime($rdo['data_rdo'])) ?> &nbsp;·&nbsp;
                Turno <?= $rdo['turno'] ?> &nbsp;·&nbsp;
                <?= htmlspecialchars($rdo['lider_turno']) ?>
            </div>
        </div>
        <div class="header-actions">
            <button onclick="window.print()" class="btn btn-ghost"><i class="bi bi-printer"></i> Imprimir</button>
            <a href="editar_rdo.php?id=<?= $rdo['id'] ?>" class="btn btn-ghost"><i class="bi bi-pencil-square"></i> Editar</a>
            <a href="listar_rdos.php" class="btn btn-ore"><i class="bi bi-arrow-left"></i> Voltar</a>
        </div>
    </div>

    <div class="layout">
        <!-- MAIN COLUMN -->
        <div>

            <!-- INFORMAÇÕES GERAIS -->
            <div class="card">
                <div class="card-header"><span class="section-title"><i class="bi bi-info-circle"></i> Informações Gerais</span></div>
                <div class="card-body">
                    <div class="info-grid">
                        <div class="info-cell">
                            <div class="info-lbl">Clima</div>
                            <div class="info-val"><?= htmlspecialchars($rdo['clima']) ?></div>
                        </div>
                        <div class="info-cell">
                            <div class="info-lbl">Tanque</div>
                            <div class="info-val">
                                <span class="badge <?= $rdo['nivel_agua_ok'] ? 'success' : 'danger' ?>">
                                    <?= $rdo['nivel_agua_ok'] ? 'Dentro da meta' : 'Abaixo' ?>
                                </span>
                            </div>
                        </div>
                        <div class="info-cell">
                            <div class="info-lbl">Obstrução Bicos</div>
                            <div class="info-val">
                                <span class="badge <?= $rdo['obstrucao_bicos'] ? 'danger' : 'success' ?>">
                                    <?= $rdo['obstrucao_bicos'] ? 'Detectada' : 'Não' ?>
                                </span>
                            </div>
                        </div>
                        <div class="info-cell">
                            <div class="info-lbl">Calha</div>
                            <div class="info-val">
                                <span class="badge <?= $rdo['calha_obstruida'] ? 'danger' : 'success' ?>">
                                    <?= $rdo['calha_obstruida'] ? 'Obstruída' : 'Limpa' ?>
                                </span>
                            </div>
                        </div>
                        <div class="info-cell">
                            <div class="info-lbl">Comportas</div>
                            <div class="info-val">
                                <span class="badge <?= $rdo['calha_obstruida'] ? 'warning' : 'success' ?>">
                                    <?= $rdo['calha_obstruida'] ? 'Ajuste necessário' : 'Correto' ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- MAPA OBSTRUÇÃO -->
            <?php if($rdo['obstrucao_bicos']): ?>
            <div class="card">
                <div class="card-header">
                    <span class="section-title" style="color:var(--danger);"><i class="bi bi-exclamation-octagon"></i> Mapa de Obstrução de Bicos</span>
                </div>
                <div class="card-body">
                    <div class="rdo-bicos-stage"><div id="mapaView"></div></div>
                    <input type="hidden" id="dadosMapa" value="<?= htmlspecialchars($rdo['mapa_obstrucao']) ?>">
                    <div style="text-align:center;margin-top:10px;font-size:0.7rem;color:var(--mist);">
                        <span class="badge danger" style="margin-right:4px;">●</span> Bico obstruído
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- PARADAS -->
            <div class="card">
                <div class="card-header"><span class="section-title"><i class="bi bi-pause-circle"></i> Registro de Paradas</span></div>
                <table class="data">
                    <thead>
                        <tr>
                            <th>Área</th><th>Início</th><th>Término</th>
                            <th>Retomada</th><th>Prev (min)</th><th>Real (min)</th><th>Motivo</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if($paradas && $paradas->num_rows > 0): ?>
                        <?php while($p = $paradas->fetch_assoc()):
                            $area_l = mb_strtolower($p['area']);
                            if(strpos($area_l,'itaminas')!==false) $ab='warning';
                            elseif(strpos($area_l,'mec')!==false||strpos($area_l,'ele')!==false) $ab='danger';
                            else $ab='info';
                        ?>
                        <tr>
                            <td><span class="badge <?= $ab ?>"><?= $p['area'] ?></span></td>
                            <td><?= date('H:i', strtotime($p['hora_inicio'])) ?></td>
                            <td><?= date('H:i', strtotime($p['hora_termino'])) ?></td>
                            <td style="color:var(--success);"><?= !empty($p['horario_retomada']) ? date('H:i', strtotime($p['horario_retomada'])) : '—' ?></td>
                            <td style="color:var(--mist);text-align:center;"><?= $p['previsao_min'] ?></td>
                            <td style="text-align:center;font-weight:600;" class="<?= $p['real_min'] > $p['previsao_min'] ? 'text-danger' : '' ?>">
                                <?= $p['real_min'] ?>
                                <?php if($p['real_min'] > $p['previsao_min']): ?>
                                <span style="color:var(--danger);font-size:0.7rem;"> ▲</span>
                                <?php endif; ?>
                            </td>
                            <td style="color:var(--mist);font-size:0.78rem;"><?= htmlspecialchars($p['motivo']) ?></td>
                        </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="7" style="text-align:center;color:var(--mist);padding:2rem;">Nenhuma parada registrada.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- DENSIDADE -->
            <div class="card">
                <div class="card-header"><span class="section-title"><i class="bi bi-activity"></i> Controle de Vazão e Densidade</span></div>
                <div class="card-body">
                    <div class="chart-wrap" style="margin-bottom:1.25rem;">
                        <canvas id="graficoDensidade"></canvas>
                    </div>
                    <div class="vaz-grid">
                        <div>
                            <div class="vaz-head" style="color:var(--info);"><i class="bi bi-arrow-right-circle"></i> Vazão de Entrada</div>
                            <table class="data">
                                <thead><tr><th>Horário</th><th>M³/h</th><th>g/cm³</th></tr></thead>
                                <tbody>
                                <?php foreach($amostras_entrada as $am): ?>
                                <tr>
                                    <td><?= date('H:i', strtotime($am['horario_amostra'])) ?></td>
                                    <td><?= number_format($am['vazao_m3h'], 2, ',', '.') ?></td>
                                    <td style="font-weight:600;color:var(--white);"><?= number_format($am['valor_densidade'], 3, ',', '.') ?></td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if(empty($amostras_entrada)): ?>
                                <tr><td colspan="3" style="text-align:center;color:var(--mist);">Sem registros.</td></tr>
                                <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <div>
                            <div class="vaz-head" style="color:var(--success);"><i class="bi bi-arrow-left-circle"></i> Vazão de Saída</div>
                            <table class="data">
                                <thead><tr><th>Horário</th><th>M³/h</th><th>g/cm³</th></tr></thead>
                                <tbody>
                                <?php foreach($amostras_saida as $am): ?>
                                <tr>
                                    <td><?= date('H:i', strtotime($am['horario_amostra'])) ?></td>
                                    <td><?= number_format($am['vazao_m3h'], 2, ',', '.') ?></td>
                                    <td style="font-weight:600;color:var(--white);"><?= number_format($am['valor_densidade'], 3, ',', '.') ?></td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if(empty($amostras_saida)): ?>
                                <tr><td colspan="3" style="text-align:center;color:var(--mist);">Sem registros.</td></tr>
                                <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- OBSERVAÇÕES -->
            <div class="card">
                <div class="card-header"><span class="section-title"><i class="bi bi-chat-text"></i> Relatório Descritivo do Turno</span></div>
                <div class="card-body">
                    <div class="comment-box"><?= $rdo['comentarios'] ?: 'Nenhuma observação registrada.' ?></div>
                </div>
            </div>
        </div>

        <!-- SIDE COLUMN -->
        <div>

            <!-- EQUIPE -->
            <div class="card">
                <div class="card-header"><span class="section-title"><i class="bi bi-people"></i> Equipe do Turno</span></div>
                <div class="card-body">
                    <?php if($equipe && $equipe->num_rows > 0): ?>
                        <?php while($e = $equipe->fetch_assoc()): ?>
                        <div class="equipe-item">
                            <div>
                                <div class="equipe-nome"><?= htmlspecialchars($e['nome_completo']) ?></div>
                                <div class="equipe-cargo"><?= htmlspecialchars($e['funcao']) ?></div>
                            </div>
                            <span class="badge <?= $e['status'] == 'presente' ? 'success' : 'danger' ?>">
                                <?= strtoupper($e['status']) ?>
                            </span>
                        </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div style="text-align:center;color:var(--mist);font-size:0.78rem;padding:1rem 0;">Lista de presença não registrada.</div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- HISTÓRICO -->
            <div class="card">
                <div class="card-header"><span class="section-title"><i class="bi bi-clock-history"></i> Histórico do RDO</span></div>
                <div class="card-body">
                    <?php if($historico_rdo && $historico_rdo->num_rows > 0): ?>
                        <?php while($h = $historico_rdo->fetch_assoc()):
                            $autor = $h['nome_completo'] ?: 'Sistema';
                            $snapshot = json_decode((string)$h['snapshot_json'], true);
                            $mapa = $snapshot['rdo']['mapa_obstrucao'] ?? '';
                        ?>
                        <div class="equipe-item" style="align-items:flex-start;">
                            <div>
                                <div class="equipe-nome">Versão <?= (int)$h['versao'] ?> · <?= $h['acao'] === 'edicao' ? 'Editado' : 'Criado' ?></div>
                                <div class="equipe-cargo"><?= date('d/m/Y H:i', strtotime($h['criado_em'])) ?> · <?= htmlspecialchars($autor) ?></div>
                                <?php if(!empty($h['justificativa'])): ?>
                                    <div style="margin-top:6px;font-size:.75rem;color:var(--cloud);"><strong>Justificativa:</strong> <?= htmlspecialchars($h['justificativa']) ?></div>
                                <?php endif; ?>
                                <?php if($mapa !== ''): ?>
                                    <div style="margin-top:4px;font-size:.65rem;color:var(--mist);">Mapa: <?= htmlspecialchars($mapa) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div style="text-align:center;color:var(--mist);font-size:.78rem;padding:1rem 0;">Nenhuma versão registrada.</div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- MÍDIAS -->
            <div class="card">
                <div class="card-header"><span class="section-title"><i class="bi bi-camera"></i> Evidências Visuais</span></div>
                <div class="card-body">
                    <?php if($midias && $midias->num_rows > 0): ?>
                    <div class="media-grid">
                        <?php while($m = $midias->fetch_assoc()):
                            $ext = strtolower(pathinfo($m['caminho'], PATHINFO_EXTENSION));
                            $is_video = in_array($ext, ['mp4','webm','mov']);
                        ?>
                        <div class="media-item">
                            <?php if($is_video): ?>
                                <video controls><source src="<?= $m['caminho'] ?>" type="video/<?= $ext ?>"></video>
                            <?php else: ?>
                                <a href="<?= $m['caminho'] ?>" target="_blank">
                                    <img src="<?= $m['caminho'] ?>" alt="Foto Turno">
                                </a>
                            <?php endif; ?>
                        </div>
                        <?php endwhile; ?>
                    </div>
                    <?php else: ?>
                    <div style="text-align:center;padding:2rem 0;color:var(--mist);">
                        <i class="bi bi-camera-video-off" style="font-size:2rem;display:block;margin-bottom:8px;opacity:0.3;"></i>
                        Nenhuma evidência anexada.
                    </div>
                    <?php endif; ?>
                </div>
            </div>

        </div>
    </div>

    <div style="text-align:center;padding:1rem 0 0.5rem;font-size:0.65rem;color:rgba(136,153,170,0.3);letter-spacing:0.1em;" class="no-print">
        &copy; 2026 SIGM v2.0 · Plus Mineral S.A.
    </div>
</div>

<script src="../js/mapa_bicos_pato.js"></script>
<script>
// MAPA
function desenharMapaView() {
    if(!window.RdoMapaBicos) return;
    window.RdoMapaBicos.render({
        containerId:'mapaView',
        map:<?= json_encode($mapaBicosRdo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
        obstructed:document.getElementById('dadosMapa').value,
        interactive:false
    });
}

// CHART
const ctx = document.getElementById('graficoDensidade');
if(ctx) {
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?= json_encode($labels) ?>,
            datasets: [
                {
                    label: 'Entrada (g/cm³)',
                    data: <?= json_encode($dens_entrada_grafico) ?>,
                    borderColor: '#4A90D9',
                    backgroundColor: 'rgba(74,144,217,0.08)',
                    borderWidth: 2, tension: 0.4,
                    pointRadius: 4, fill: true
                },
                {
                    label: 'Saída (g/cm³)',
                    data: <?= json_encode($dens_saida_grafico) ?>,
                    borderColor: '#D94F4F',
                    borderDash: [5,5], borderWidth: 2,
                    tension: 0.4, pointRadius: 4
                }
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: {
                legend: { position:'top', labels: { color:'rgba(205,213,224,0.7)', usePointStyle:true, padding:16, font:{size:11,family:'Barlow'} } }
            },
            scales: {
                x: { ticks: { color:'rgba(136,153,170,0.7)', font:{size:11} }, grid: { color:'rgba(255,255,255,0.04)' } },
                y: { beginAtZero:false, ticks: { color:'rgba(136,153,170,0.7)', callback: v => v.toFixed(2) }, grid: { color:'rgba(255,255,255,0.04)' } }
            }
        }
    });
}

window.onload = desenharMapaView;
</script>
</body>
</html>