<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

function calcularIndicadoresRDO($conn, $rdo_id, $data_rdo) {
    $min_cal = 720;
    $sql = "SELECT * FROM rdo_paradas WHERE rdo_id = $rdo_id";
    $res = $conn->query($sql);
    $p1 = 0; $p2 = 0; $hm_real = 0; $mecanica = 0; $eletrica = 0; $processo = 0;
    while ($row = $res->fetch_assoc()) {
        $min = (int)$row['real_min'];
        $area = mb_strtolower($row['area'] ?? '', 'UTF-8');
        if (strpos($area, 'itaminas') !== false) {
            $p2 += $min;
        } elseif (strpos($area, 'mec') !== false || strpos($area, 'ele') !== false) {
            $hm_real += $min;
            if (strpos($area, 'mec') !== false) $mecanica += $min;
            else $eletrica += $min;
        } else {
            $p1 += $min;
            if (strpos($area, 'processo') !== false) $processo += $min;
        }
    }
    $df = (($min_cal - $hm_real) / $min_cal) * 100;
    $ut = (max(0, $min_cal - ($p1 + $p2 + $hm_real)) / $min_cal) * 100;
    return ['df'=>$df,'ut'=>$ut,'p1'=>$p1,'p2'=>$p2,'mec'=>$mecanica,'ele'=>$eletrica,'proc'=>$processo,'cal'=>$min_cal];
}

$filtro_data  = sanitizeInput($_GET['data']  ?? '');
$filtro_turno = sanitizeInput($_GET['turno'] ?? '');

$sql = "SELECT r.*,
        (SELECT COUNT(*) FROM rdo_fotos f WHERE f.rdo_id = r.id) as total_fotos,
        (SELECT COUNT(*) FROM rdo_densidades d WHERE d.rdo_id = r.id) as total_densidades,
        (SELECT GROUP_CONCAT(DISTINCT area) FROM rdo_paradas WHERE rdo_id = r.id) as areas_paradas
        FROM rdo_mineracao r WHERE 1=1";
$params = []; $types = '';
if (!empty($filtro_data)) {
    $filtro_data = validateDate($filtro_data) ?: '';
    if ($filtro_data !== '') { $sql .= " AND r.data_rdo = ?"; $types .= 's'; $params[] = $filtro_data; }
}
if (!empty($filtro_turno)) { $sql .= " AND r.turno = ?"; $types .= 's'; $params[] = $filtro_turno; }
$sql .= " ORDER BY r.data_rdo DESC, r.id DESC";
$stmt = $conn->prepare($sql);
if ($types !== '') $stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();
$stmt->close();
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Histórico de RDOs | SIGM</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    :root {
        --ore:    #C8A96E; --ore-dk: #A07840; --ore-lt: rgba(200,169,110,0.1);
        --ink:    #0D1117; --slate:  #1A2233; --steel:  #263248;
        --mist:   #8899AA; --cloud:  #CDD5E0; --white:  #F0F4F8;
        --danger: #D94F4F; --success:#3DAB6A; --warning:#E8A838; --info:#4A90D9;
        --radius: 8px; --radius-lg: 12px;
    }
    body {
        font-family: 'Barlow', sans-serif;
        background: #111827;
        color: var(--cloud);
        min-height: 100vh;
        padding: 1.5rem;
        font-size: 14px;
    }
    body::before {
        content: '';
        position: fixed; inset: 0;
        background-image:
            repeating-linear-gradient(0deg,transparent,transparent 39px,rgba(255,255,255,0.018) 39px,rgba(255,255,255,0.018) 40px),
            repeating-linear-gradient(90deg,transparent,transparent 39px,rgba(255,255,255,0.018) 39px,rgba(255,255,255,0.018) 40px);
        pointer-events: none; z-index: 0;
    }
    .wrap { position: relative; z-index: 1; max-width: 1100px; margin: 0 auto; }

    /* PAGE HEADER */
    .page-header {
        display: flex; align-items: center; justify-content: space-between;
        margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;
    }
    .page-title {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 1.5rem; font-weight: 700;
        color: var(--white); letter-spacing: 0.03em;
    }
    .page-title span { color: var(--ore); }
    .page-sub { font-size: 0.75rem; color: var(--mist); margin-top: 2px; }

    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 8px 16px; border-radius: var(--radius);
        font-size: 0.78rem; font-weight: 600;
        letter-spacing: 0.06em; text-transform: uppercase;
        text-decoration: none; border: 1px solid; cursor: pointer;
        transition: background 0.15s, color 0.15s;
    }
    .btn-ghost { border-color: rgba(200,169,110,0.2); color: var(--mist); background: transparent; }
    .btn-ghost:hover { border-color: var(--ore); color: var(--ore); }
    .btn-primary { border-color: var(--success); color: var(--ink); background: var(--success); }
    .btn-primary:hover { background: #2e8a55; }

    /* FILTER CARD */
    .filter-card {
        background: var(--slate);
        border: 1px solid rgba(200,169,110,0.1);
        border-radius: var(--radius-lg);
        padding: 1rem 1.25rem;
        margin-bottom: 1.25rem;
        display: flex; align-items: flex-end; gap: 1rem; flex-wrap: wrap;
    }
    .field { display: flex; flex-direction: column; gap: 4px; }
    .field label {
        font-size: 0.6rem; font-weight: 700;
        letter-spacing: 0.15em; text-transform: uppercase; color: var(--mist);
    }
    .field input, .field select {
        background: var(--steel); border: 1px solid rgba(200,169,110,0.15);
        border-radius: var(--radius); padding: 8px 12px;
        font-family: 'Barlow', sans-serif; font-size: 0.82rem;
        color: var(--white); outline: none;
        transition: border-color 0.15s;
    }
    .field input:focus, .field select:focus { border-color: var(--ore); }
    .field select option { background: var(--steel); }

    .btn-filter {
        padding: 8px 16px; background: var(--ore); border: none;
        border-radius: var(--radius); color: var(--ink);
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 0.85rem; font-weight: 700;
        letter-spacing: 0.1em; text-transform: uppercase;
        cursor: pointer; transition: background 0.15s;
        display: inline-flex; align-items: center; gap: 6px;
    }
    .btn-filter:hover { background: var(--ore-dk); }

    .btn-clear {
        padding: 8px 12px; background: transparent;
        border: 1px solid rgba(200,169,110,0.15);
        border-radius: var(--radius); color: var(--mist);
        font-size: 0.8rem; cursor: pointer; transition: all 0.15s;
        text-decoration: none; display: inline-flex; align-items: center;
    }
    .btn-clear:hover { border-color: var(--ore); color: var(--ore); }

    /* TABLE */
    .table-card {
        background: var(--slate);
        border: 1px solid rgba(200,169,110,0.1);
        border-radius: var(--radius-lg);
        overflow: hidden;
    }
    table { width: 100%; border-collapse: collapse; }
    thead th {
        padding: 12px 16px;
        font-size: 0.6rem; font-weight: 700;
        letter-spacing: 0.15em; text-transform: uppercase;
        color: var(--mist); background: rgba(200,169,110,0.04);
        border-bottom: 1px solid rgba(200,169,110,0.1);
        white-space: nowrap;
    }
    tbody tr { cursor: pointer; transition: background 0.15s; }
    tbody tr.main-row:hover td { background: rgba(200,169,110,0.04); }
    tbody td {
        padding: 12px 16px;
        border-bottom: 1px solid rgba(255,255,255,0.04);
        color: var(--cloud); vertical-align: middle;
    }
    tbody tr.detail-row td { padding: 0; border-bottom: 1px solid rgba(200,169,110,0.1); }
    tbody tr:last-child td { border-bottom: none; }

    /* TURNO BADGES */
    .turno-badge {
        width: 30px; height: 30px; border-radius: 50%;
        display: inline-flex; align-items: center; justify-content: center;
        font-family: 'Barlow Condensed', sans-serif;
        font-weight: 700; font-size: 0.85rem;
    }
    .t-a { background: rgba(74,144,217,0.15); color: #90C0F0; border: 1px solid rgba(74,144,217,0.25); }
    .t-b { background: rgba(136,153,170,0.12); color: var(--mist); border: 1px solid rgba(136,153,170,0.2); }
    .t-c { background: rgba(232,168,56,0.15); color: #F0C874; border: 1px solid rgba(232,168,56,0.25); }
    .t-d { background: rgba(61,171,106,0.15); color: #6FD4A0; border: 1px solid rgba(61,171,106,0.25); }

    /* UT BAR */
    .ut-wrap { display: flex; align-items: center; gap: 8px; }
    .ut-bar { flex: 1; height: 4px; border-radius: 2px; background: rgba(255,255,255,0.06); overflow: hidden; min-width: 60px; }
    .ut-fill { height: 100%; border-radius: 2px; transition: width 0.6s ease; }

    /* BADGE */
    .badge {
        display: inline-flex; align-items: center; gap: 4px;
        padding: 3px 8px; border-radius: 20px;
        font-size: 0.62rem; font-weight: 700; white-space: nowrap;
    }
    .badge.success { background: rgba(61,171,106,0.15); color: #6FD4A0; border: 1px solid rgba(61,171,106,0.25); }
    .badge.danger  { background: rgba(217,79,79,0.15);  color: #F4A0A0; border: 1px solid rgba(217,79,79,0.25); }
    .badge.warning { background: rgba(232,168,56,0.15); color: #F0C874; border: 1px solid rgba(232,168,56,0.25); }

    /* ACTION BTNS */
    .action-btn {
        width: 30px; height: 30px; border-radius: var(--radius);
        display: inline-flex; align-items: center; justify-content: center;
        border: 1px solid rgba(200,169,110,0.15); color: var(--mist);
        background: transparent; font-size: 0.85rem;
        text-decoration: none; transition: all 0.15s; cursor: pointer;
    }
    .action-btn:hover { border-color: var(--ore); color: var(--ore); background: var(--ore-lt); }
    .action-btn.edit:hover { border-color: var(--warning); color: var(--warning); background: rgba(232,168,56,0.08); }

    /* EXPAND ICON */
    .chevron { transition: transform 0.2s; color: var(--mist); font-size: 0.75rem; }
    .chevron.open { transform: rotate(180deg); }

    /* DETAIL PANEL */
    .detail-panel {
        background: rgba(200,169,110,0.03);
        border-top: 1px solid rgba(200,169,110,0.08);
        padding: 1.25rem 1.5rem;
        display: none;
    }
    .detail-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px,1fr)); gap: 12px; }
    .detail-kpi {
        background: var(--steel);
        border: 1px solid rgba(200,169,110,0.1);
        border-radius: var(--radius); padding: 10px 12px;
    }
    .detail-kpi .lbl { font-size: 0.58rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--mist); margin-bottom: 5px; }
    .detail-kpi .val { font-family: 'Barlow Condensed', sans-serif; font-size: 1.4rem; font-weight: 700; color: var(--white); line-height: 1; }
    .detail-kpi .val.info    { color: var(--info); }
    .detail-kpi .val.success { color: var(--success); }
    .kpi-progress { height: 3px; border-radius: 2px; background: rgba(255,255,255,0.06); margin-top: 6px; overflow: hidden; }
    .kpi-fill { height: 100%; border-radius: 2px; }

    .maint-row { display: flex; gap: 1rem; margin-top: 12px; }
    .maint-cell { flex: 1; background: var(--steel); border: 1px solid rgba(200,169,110,0.1); border-radius: var(--radius); padding: 8px 12px; text-align: center; }
    .maint-cell .lbl { font-size: 0.58rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--mist); }
    .maint-cell .val { font-family: 'Barlow Condensed', sans-serif; font-size: 1.2rem; font-weight: 700; color: var(--danger); }

    @keyframes fadeUp { from { opacity:0; transform:translateY(8px); } to { opacity:1; transform:translateY(0); } }
    .table-card { animation: fadeUp 0.4s ease both; }

    .empty-state { padding: 3rem; text-align: center; color: var(--mist); }
    .empty-state i { font-size: 2.5rem; display: block; margin-bottom: 0.75rem; opacity: 0.3; }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="wrap">

    <!-- PAGE HEADER -->
    <div class="page-header">
        <div>
            <div class="page-title"><i class="bi bi-journal-check" style="color:var(--ore);margin-right:8px;"></i>Histórico de <span>RDOs</span></div>
            <div class="page-sub">Monitoramento de Processos e Densidade · Plus Mineral S.A.</div>
        </div>
        <div style="display:flex;gap:8px;align-items:center;">
            <a href="../dashboard.php" class="btn btn-ghost"><i class="bi bi-speedometer2"></i> Painel</a>
            <a href="lancar_rdo.php" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Novo RDO</a>
        </div>
    </div>

    <!-- FILTER -->
    <form method="GET">
        <div class="filter-card">
            <div class="field">
                <label>Data do Relatório</label>
                <input type="date" name="data" value="<?= htmlspecialchars($filtro_data) ?>">
            </div>
            <div class="field">
                <label>Turno</label>
                <select name="turno">
                    <option value="">Todos os turnos</option>
                    <?php foreach(['A','B','C','D'] as $t): ?>
                    <option value="<?= $t ?>" <?= $filtro_turno == $t ? 'selected' : '' ?>>Turno <?= $t ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn-filter"><i class="bi bi-funnel"></i> Filtrar</button>
            <a href="listar_rdos.php" class="btn-clear" title="Limpar filtros"><i class="bi bi-eraser"></i></a>
        </div>
    </form>

    <!-- TABLE -->
    <div class="table-card">
        <table>
            <thead>
                <tr>
                    <th style="padding-left:20px;">Data</th>
                    <th style="text-align:center;">Turno</th>
                    <th>Líder</th>
                    <th>Utilização (UT)</th>
                    <th style="text-align:center;">Status</th>
                    <th style="text-align:right;padding-right:20px;">Ações</th>
                </tr>
            </thead>
            <tbody>
            <?php if($result && $result->num_rows > 0): ?>
                <?php while($r = $result->fetch_assoc()):
                    $ind = calcularIndicadoresRDO($conn, $r['id'], $r['data_rdo']);
                    $ut_ok = $ind['ut'] >= 80;
                    $ut_color = $ut_ok ? 'var(--success)' : 'var(--danger)';
                    $turno_cls = 't-' . strtolower($r['turno']);
                ?>
                <!-- MAIN ROW -->
                <tr class="main-row" onclick="toggleDetails(<?= $r['id'] ?>)">
                    <td style="padding-left:20px;">
                        <strong style="color:var(--white);"><?= date('d/m/Y', strtotime($r['data_rdo'])) ?></strong>
                        <div style="font-size:0.65rem;color:var(--mist);"><?= date('l', strtotime($r['data_rdo'])) ?></div>
                    </td>
                    <td style="text-align:center;">
                        <span class="turno-badge <?= $turno_cls ?>"><?= $r['turno'] ?></span>
                    </td>
                    <td>
                        <span style="font-weight:600;color:var(--white);font-size:0.82rem;"><?= htmlspecialchars($r['lider_turno']) ?></span>
                    </td>
                    <td>
                        <div class="ut-wrap">
                            <span style="font-family:'Barlow Condensed',sans-serif;font-size:1.1rem;font-weight:700;color:<?= $ut_color ?>;min-width:46px;">
                                <?= number_format($ind['ut'], 1) ?>%
                            </span>
                            <div class="ut-bar">
                                <div class="ut-fill" style="width:<?= $ind['ut'] ?>%;background:<?= $ut_color ?>;"></div>
                            </div>
                        </div>
                    </td>
                    <td style="text-align:center;">
                        <i class="bi bi-chevron-down chevron" id="chevron-<?= $r['id'] ?>"></i>
                    </td>
                    <td style="text-align:right;padding-right:20px;" onclick="event.stopPropagation()">
                        <a href="ver_rdo.php?id=<?= $r['id'] ?>" class="action-btn" title="Visualizar"><i class="bi bi-eye"></i></a>
                        <a href="editar_rdo.php?id=<?= $r['id'] ?>" class="action-btn edit" title="Editar"><i class="bi bi-pencil-square"></i></a>
                    </td>
                </tr>

                <!-- DETAIL ROW -->
                <tr class="detail-row" id="details-<?= $r['id'] ?>">
                    <td colspan="6">
                        <div class="detail-panel" id="panel-<?= $r['id'] ?>">
                            <div class="detail-grid">
                                <div class="detail-kpi">
                                    <div class="lbl">Disponib. Física (DF)</div>
                                    <div class="val info"><?= number_format($ind['df'], 1) ?>%</div>
                                    <div class="kpi-progress"><div class="kpi-fill" style="width:<?= $ind['df'] ?>%;background:var(--info);"></div></div>
                                </div>
                                <div class="detail-kpi">
                                    <div class="lbl">Paradas Pi</div>
                                    <div class="val" style="color:var(--info);"><?= round($ind['p1']/60, 1) ?>h</div>
                                    <div style="font-size:0.65rem;color:var(--mist);margin-top:3px;">Operacionais internas</div>
                                </div>
                                <div class="detail-kpi">
                                    <div class="lbl">Paradas Pe</div>
                                    <div class="val" style="color:var(--warning);"><?= round($ind['p2']/60, 1) ?>h</div>
                                    <div style="font-size:0.65rem;color:var(--mist);margin-top:3px;">Itaminas</div>
                                </div>
                            </div>
                            <div class="maint-row">
                                <div class="maint-cell">
                                    <div class="lbl">Mecânica</div>
                                    <div class="val"><?= round($ind['mec']/60, 1) ?>h</div>
                                </div>
                                <div class="maint-cell">
                                    <div class="lbl">Elétrica</div>
                                    <div class="val"><?= round($ind['ele']/60, 1) ?>h</div>
                                </div>
                                <div class="maint-cell">
                                    <div class="lbl">Processo</div>
                                    <div class="val"><?= round($ind['proc']/60, 1) ?>h</div>
                                </div>
                                <div class="maint-cell" style="border-color:rgba(200,169,110,0.2);">
                                    <div class="lbl">Calendário</div>
                                    <div class="val" style="color:var(--ore);"><?= $ind['cal']/60 ?>h</div>
                                </div>
                            </div>
                        </div>
                    </td>
                </tr>

                <?php endwhile; ?>
            <?php else: ?>
                <tr><td colspan="6">
                    <div class="empty-state">
                        <i class="bi bi-journal-x"></i>
                        Nenhum RDO encontrado para os filtros aplicados.
                    </div>
                </td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div style="text-align:center;padding:1.5rem 0 0.5rem;font-size:0.65rem;color:rgba(136,153,170,0.3);letter-spacing:0.1em;">
        &copy; 2026 SIGM v2.0 · Plus Mineral S.A.
    </div>

</div>
<script>
function toggleDetails(id) {
    const panel = document.getElementById('panel-' + id);
    const chevron = document.getElementById('chevron-' + id);

    document.querySelectorAll('.detail-panel').forEach(p => {
        if (p !== panel) p.style.display = 'none';
    });
    document.querySelectorAll('.chevron').forEach(c => {
        if (c !== chevron) c.classList.remove('open');
    });

    const isOpen = panel.style.display === 'block';
    panel.style.display = isOpen ? 'none' : 'block';
    chevron.classList.toggle('open', !isOpen);
}
</script>
</body>
</html>