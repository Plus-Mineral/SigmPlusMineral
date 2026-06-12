<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

$filtro_carro   = $conn->real_escape_string($_GET['carro']   ?? '');
$filtro_usuario = $conn->real_escape_string($_GET['usuario'] ?? '');
$filtro_data    = $conn->real_escape_string($_GET['data']    ?? '');

$lista_veiculos = $conn->query("SELECT id, prefixo FROM frota_alugada ORDER BY prefixo ASC");
$lista_usuarios = $conn->query("SELECT id, nome_completo FROM usuarios WHERE status_conta = 'Ativo' ORDER BY nome_completo ASC");

$where = " WHERE 1=1 ";
if (!empty($filtro_carro))   $where .= " AND v.veiculo_id = '$filtro_carro' ";
if (!empty($filtro_usuario)) $where .= " AND v.usuario_id = '$filtro_usuario' ";
if (!empty($filtro_data))    $where .= " AND DATE(v.data_hora) = '$filtro_data' ";

$sql = "SELECT v.*, f.prefixo, f.placa, u.nome_completo FROM vistorias_veiculos v JOIN frota_alugada f ON v.veiculo_id = f.id JOIN usuarios u ON v.usuario_id = u.id $where ORDER BY v.data_hora DESC";
$vistorias = $conn->query($sql);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Histórico de Vistorias | SIGM</title>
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
    .wrap { position: relative; z-index: 1; max-width: 1100px; margin: 0 auto; }

    /* PAGE HEADER */
    .page-header {
        display: flex; align-items: center; justify-content: space-between;
        margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;
    }
    .page-title { font-family:'Barlow Condensed',sans-serif; font-size:1.5rem; font-weight:700; color:var(--white); }
    .page-title span { color: var(--ore); }
    .page-sub { font-size:0.72rem; color:var(--mist); margin-top:2px; }

    /* BUTTON */
    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 8px 16px; border-radius: var(--radius);
        font-size: 0.75rem; font-weight: 600; letter-spacing: 0.06em;
        text-transform: uppercase; text-decoration: none; border: 1px solid;
        cursor: pointer; transition: all 0.15s; font-family: 'Barlow',sans-serif;
    }
    .btn-ghost { border-color:rgba(200,169,110,0.2); color:var(--mist); background:transparent; }
    .btn-ghost:hover { border-color:var(--ore); color:var(--ore); }

    /* FILTER */
    .filter-card {
        background: var(--slate);
        border: 1px solid rgba(200,169,110,0.1);
        border-radius: var(--radius-lg); padding: 1rem 1.25rem; margin-bottom: 1.25rem;
    }
    .filter-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px,1fr)); gap: 10px; align-items: end; }
    .field { display: flex; flex-direction: column; gap: 4px; }
    .field label { font-size: 0.58rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--mist); }
    .field input, .field select {
        background: var(--steel); border: 1px solid rgba(200,169,110,0.15);
        border-radius: var(--radius); padding: 7px 10px;
        font-family: 'Barlow',sans-serif; font-size: 0.82rem;
        color: var(--white); outline: none; transition: border-color 0.15s; width: 100%;
    }
    .field input:focus, .field select:focus { border-color: var(--ore); }
    .field select option { background: var(--slate); }
    .btn-filter {
        padding: 7px 14px; background: var(--ore); border: none;
        border-radius: var(--radius); color: var(--ink);
        font-family: 'Barlow Condensed',sans-serif; font-size: 0.85rem; font-weight: 700;
        letter-spacing: 0.1em; text-transform: uppercase; cursor: pointer; transition: background 0.15s;
        display: inline-flex; align-items: center; gap: 5px;
    }
    .btn-filter:hover { background: var(--ore-dk); }

    /* TABLE */
    .table-card {
        background: var(--slate);
        border: 1px solid rgba(200,169,110,0.1);
        border-radius: var(--radius-lg); overflow: hidden;
    }
    table { width: 100%; border-collapse: collapse; }
    thead th {
        padding: 11px 14px; font-size: 0.58rem; font-weight: 700;
        letter-spacing: 0.14em; text-transform: uppercase; color: var(--mist);
        background: rgba(200,169,110,0.04);
        border-bottom: 1px solid rgba(200,169,110,0.1); white-space: nowrap;
    }
    tbody tr { transition: background 0.15s; }
    tbody tr:hover td { background: rgba(200,169,110,0.03); }
    tbody td {
        padding: 10px 14px; border-bottom: 1px solid rgba(255,255,255,0.03);
        color: var(--cloud); vertical-align: middle; font-size: 0.8rem;
    }
    tbody tr:last-child td { border-bottom: none; }

    /* BADGE */
    .badge {
        display: inline-flex; align-items: center; gap: 4px;
        padding: 3px 9px; border-radius: 20px;
        font-size: 0.62rem; font-weight: 700; white-space: nowrap;
    }
    .badge.saida    { background:rgba(74,144,217,0.15); color:#90C0F0; border:1px solid rgba(74,144,217,0.25); }
    .badge.baixa    { background:rgba(136,153,170,0.12); color:var(--mist); border:1px solid rgba(136,153,170,0.2); }
    .badge.conforme   { background:rgba(61,171,106,0.15); color:#6FD4A0; border:1px solid rgba(61,171,106,0.25); }
    .badge.irregular  { background:rgba(217,79,79,0.15); color:#F4A0A0; border:1px solid rgba(217,79,79,0.25); }

    /* ACTION BTN */
    .action-btn {
        display: inline-flex; align-items: center; gap: 5px;
        padding: 5px 12px; border-radius: var(--radius);
        font-size: 0.7rem; font-weight: 600; letter-spacing: 0.06em;
        text-transform: uppercase; border: 1px solid rgba(200,169,110,0.2);
        color: var(--mist); background: transparent; cursor: pointer;
        transition: all 0.15s; font-family: 'Barlow',sans-serif;
    }
    .action-btn:hover { border-color: var(--ore); color: var(--ore); background: var(--ore-lt); }

    /* EMPTY */
    .empty-state { padding: 3rem; text-align: center; color: var(--mist); }
    .empty-state i { font-size: 2.5rem; display: block; margin-bottom: 0.75rem; opacity: 0.25; }

    /* MODAL */
    .modal-overlay {
        position: fixed; inset: 0; background: rgba(0,0,0,0.78);
        backdrop-filter: blur(5px); z-index: 2000;
        display: none; align-items: flex-start; justify-content: center;
        padding: 2rem 1rem; overflow-y: auto;
    }
    .modal-overlay.active { display: flex; }
    .modal-box {
        background: var(--slate); border: 1px solid rgba(200,169,110,0.2);
        border-radius: var(--radius-lg); width: 100%; max-width: 800px;
        margin: auto;
    }
    .modal-head {
        display: flex; align-items: center; justify-content: space-between;
        padding: 1rem 1.5rem; border-bottom: 1px solid rgba(200,169,110,0.1);
        background: rgba(200,169,110,0.03); position: sticky; top: 0;
    }
    .modal-title { font-family:'Barlow Condensed',sans-serif; font-size:1.1rem; font-weight:700; color:var(--white); display:flex; align-items:center; gap:8px; }
    .modal-body { padding: 1.5rem; }
    .modal-footer-bar { padding: 1rem 1.5rem; border-top: 1px solid rgba(200,169,110,0.1); display:flex; justify-content:flex-end; }
    .btn-close-modal { background:none; border:none; color:var(--mist); font-size:1.1rem; cursor:pointer; }
    .btn-close-modal:hover { color:var(--white); }

    /* Report inside modal */
    .report-header { text-align:center; margin-bottom:1.5rem; }
    .report-header h5 { font-family:'Barlow Condensed',sans-serif; font-size:1.4rem; font-weight:700; color:var(--white); }
    .report-header p { font-size:0.72rem; color:var(--mist); margin-top:3px; }

    .meta-strip { display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:1.25rem; padding-bottom:1.25rem; border-bottom:1px solid rgba(200,169,110,0.1); }
    .meta-item { font-size:0.78rem; }
    .meta-item strong { color:var(--white); display:block; font-size:0.6rem; letter-spacing:0.12em; text-transform:uppercase; color:var(--mist); font-weight:700; margin-bottom:2px; }

    .itens-grid { display:grid; grid-template-columns:1fr 1fr; gap:6px; margin-bottom:1.25rem; }
    .item-row { display:flex; align-items:center; justify-content:space-between; font-size:0.75rem; padding:5px 8px; background:var(--steel); border-radius:4px; }
    .item-row span { color:var(--cloud); }
    .item-ok  { color:#6FD4A0; font-weight:700; }
    .item-nc  { color:#F4A0A0; font-weight:700; }

    .fotos-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(180px,1fr)); gap:10px; margin-bottom:1.25rem; }
    .foto-card { background:var(--ink); border-radius:var(--radius); overflow:hidden; border:1px solid rgba(200,169,110,0.1); }
    .foto-card .foto-label { font-size:0.58rem; font-weight:700; letter-spacing:0.12em; text-transform:uppercase; color:var(--mist); padding:5px 8px; background:var(--steel); }
    .foto-card img { width:100%; height:150px; object-fit:cover; cursor:zoom-in; }

    .obs-box { background:var(--steel); border:1px solid rgba(200,169,110,0.1); border-radius:var(--radius); padding:10px 14px; font-size:0.8rem; line-height:1.6; color:var(--cloud); min-height:50px; }

    .btn-print { display:inline-flex; align-items:center; gap:6px; padding:8px 18px; background:var(--ore); border:none; border-radius:var(--radius); color:var(--ink); font-family:'Barlow Condensed',sans-serif; font-size:0.85rem; font-weight:700; letter-spacing:0.1em; text-transform:uppercase; cursor:pointer; transition:background 0.15s; }
    .btn-print:hover { background:var(--ore-dk); }

    @keyframes fadeUp { from{opacity:0;transform:translateY(8px);}to{opacity:1;transform:translateY(0);} }
    .table-card, .filter-card { animation: fadeUp 0.35s ease both; }

    @media print {
        .no-print { display: none !important; }
        body { background: white; color: #000; }
        body::before { display: none; }
        .modal-overlay { position: static; display: block; padding: 0; }
        .modal-box { border: none; background: white; }
        .modal-head, .modal-footer-bar { display: none; }
        .item-row { background: #f5f5f5; }
        .report-header h5, .meta-item strong, .item-row span { color: #000; }
    }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="wrap no-print">

    <!-- PAGE HEADER -->
    <div class="page-header">
        <div>
            <div class="page-title"><i class="bi bi-clock-history" style="color:var(--ore);margin-right:8px;"></i>Histórico de <span>Vistorias</span></div>
            <div class="page-sub">Auditoria de checklist de frota · Plus Mineral S.A.</div>
        </div>
        <a href="frota.php" class="btn btn-ghost"><i class="bi bi-arrow-left"></i> Frota</a>
    </div>

    <!-- FILTROS -->
    <form method="GET">
        <div class="filter-card">
            <div class="filter-grid">
                <div class="field">
                    <label>Veículo</label>
                    <select name="carro">
                        <option value="">Todos</option>
                        <?php while($lv = $lista_veiculos->fetch_assoc()): ?>
                        <option value="<?= $lv['id'] ?>" <?= $filtro_carro==$lv['id']?'selected':'' ?>><?= htmlspecialchars($lv['prefixo']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Colaborador</label>
                    <select name="usuario">
                        <option value="">Todos</option>
                        <?php while($lu = $lista_usuarios->fetch_assoc()): ?>
                        <option value="<?= $lu['id'] ?>" <?= $filtro_usuario==$lu['id']?'selected':'' ?>><?= htmlspecialchars($lu['nome_completo']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Data</label>
                    <input type="date" name="data" value="<?= htmlspecialchars($filtro_data) ?>">
                </div>
                <div class="field">
                    <label>&nbsp;</label>
                    <button type="submit" class="btn-filter"><i class="bi bi-funnel"></i> Filtrar</button>
                </div>
            </div>
        </div>
    </form>

    <!-- TABLE -->
    <div class="table-card">
        <div style="overflow-x:auto;">
            <table>
                <thead>
                    <tr>
                        <th>Data / Hora</th>
                        <th>Tipo</th>
                        <th>Veículo</th>
                        <th>Colaborador</th>
                        <th style="text-align:center;">Status</th>
                        <th style="text-align:center;">Detalhes</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $count = 0;
                while($v = $vistorias->fetch_assoc()):
                    $count++;
                    $respostas = json_decode($v['respostas'], true);
                    $falhas = array_filter($respostas ?? [], fn($r) => $r == 'Não');
                    $tipo = $v['tipo_operacao'] ?? 'saida';
                ?>
                <tr>
                    <td>
                        <strong style="color:var(--white);"><?= date('d/m/Y', strtotime($v['data_hora'])) ?></strong>
                        <span style="color:var(--mist);display:block;font-size:0.72rem;"><?= date('H:i', strtotime($v['data_hora'])) ?></span>
                    </td>
                    <td><span class="badge <?= $tipo ?>"><?= ucfirst($tipo) ?></span></td>
                    <td>
                        <strong style="color:var(--white);"><?= htmlspecialchars($v['prefixo']) ?></strong>
                        <span style="color:var(--mist);font-size:0.72rem;display:block;"><?= htmlspecialchars($v['placa']) ?></span>
                    </td>
                    <td><?= htmlspecialchars($v['nome_completo']) ?></td>
                    <td style="text-align:center;">
                        <?php if(count($falhas) > 0): ?>
                        <span class="badge irregular"><i class="bi bi-exclamation-triangle"></i> <?= count($falhas) ?> NC</span>
                        <?php else: ?>
                        <span class="badge conforme"><i class="bi bi-check-circle"></i> Conforme</span>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:center;">
                        <button class="action-btn" onclick='abrirDetalhes(<?= json_encode($v) ?>)'>
                            <i class="bi bi-eye"></i> Ver
                        </button>
                    </td>
                </tr>
                <?php endwhile; ?>
                <?php if($count === 0): ?>
                <tr><td colspan="6">
                    <div class="empty-state"><i class="bi bi-clipboard-x"></i>Nenhuma vistoria encontrada.</div>
                </td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div style="text-align:center;padding:1.5rem 0 0.5rem;font-size:0.65rem;color:rgba(136,153,170,0.3);letter-spacing:0.1em;">
        &copy; 2026 SIGM v2.0 · Plus Mineral S.A.
    </div>
</div>

<!-- MODAL DETALHES -->
<div id="modalDetalhes" class="modal-overlay" onclick="if(event.target===this)fecharModal()">
    <div class="modal-box">
        <div class="modal-head no-print">
            <div class="modal-title"><i class="bi bi-clipboard-check" style="color:var(--ore);"></i> Detalhes da Vistoria</div>
            <button class="btn-close-modal" onclick="fecharModal()"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="modal-body">
            <div class="report-header">
                <h5>Relatório de Inspeção Veicular — <span id="view_tipo_titulo" style="color:var(--ore);"></span></h5>
                <p>Plus Mineral S.A. · SIGM v2.0</p>
            </div>

            <div class="meta-strip">
                <div class="meta-item"><strong>Data / Hora</strong><span id="view_data_hora"></span></div>
                <div class="meta-item"><strong>Tipo</strong><span id="view_tipo_badge"></span></div>
                <div class="meta-item"><strong>Veículo</strong><span id="view_veiculo_nome"></span></div>
                <div class="meta-item"><strong>Responsável</strong><span id="view_usuario_nome"></span></div>
                <div class="meta-item"><strong>KM Registrado</strong><span id="view_km_valor"></span></div>
            </div>

            <div style="font-size:0.6rem;font-weight:700;letter-spacing:0.14em;text-transform:uppercase;color:var(--mist);margin-bottom:8px;">Itens Inspecionados</div>
            <div class="itens-grid" id="lista_itens_check"></div>

            <div style="font-size:0.6rem;font-weight:700;letter-spacing:0.14em;text-transform:uppercase;color:var(--mist);margin-bottom:8px;">Evidências Fotográficas</div>
            <div class="fotos-grid">
                <div class="foto-card"><div class="foto-label">Frontal</div><img id="img_f1" alt="Frontal"></div>
                <div class="foto-card"><div class="foto-label">Traseira</div><img id="img_f2" alt="Traseira"></div>
                <div class="foto-card"><div class="foto-label">Odômetro</div><img id="img_f3" alt="Odômetro"></div>
                <div class="foto-card"><div class="foto-label">Lat. Motorista</div><img id="img_f4" alt="Motorista"></div>
                <div class="foto-card"><div class="foto-label">Lat. Passageiro</div><img id="img_f5" alt="Passageiro"></div>
            </div>

            <div style="font-size:0.6rem;font-weight:700;letter-spacing:0.14em;text-transform:uppercase;color:var(--mist);margin-bottom:8px;">Observações</div>
            <div class="obs-box" id="view_observacao"></div>
        </div>
        <div class="modal-footer-bar no-print">
            <button class="btn-print" onclick="window.print()"><i class="bi bi-printer"></i> Imprimir PDF</button>
        </div>
    </div>
</div>

<script>
function fecharModal() {
    document.getElementById('modalDetalhes').classList.remove('active');
    document.body.style.overflow = '';
}

function abrirDetalhes(d) {
    try {
        const tipo = d.tipo_operacao || 'saida';
        document.getElementById('view_data_hora').innerText   = d.data_hora;
        document.getElementById('view_veiculo_nome').innerText = d.prefixo + ' (' + d.placa + ')';
        document.getElementById('view_usuario_nome').innerText = d.nome_completo;
        document.getElementById('view_km_valor').innerText    = (d.km_inicio || '—') + ' KM';
        document.getElementById('view_observacao').innerText  = d.observacoes || 'Nenhuma observação.';
        document.getElementById('view_tipo_titulo').innerText  = tipo.toUpperCase();

        const badgeEl = document.getElementById('view_tipo_badge');
        badgeEl.className = 'badge ' + tipo;
        badgeEl.innerText = tipo.charAt(0).toUpperCase() + tipo.slice(1);

        const pathBase = "uploads/checklists/";
        const limpar = (p) => (!p || p === "" || p === "null") ? "assets/no-image.png" : pathBase + p.split('/').pop();
        document.getElementById('img_f1').src = limpar(d.foto_frontal);
        document.getElementById('img_f2').src = limpar(d.foto_traseira);
        document.getElementById('img_f3').src = limpar(d.foto_odometro);
        document.getElementById('img_f4').src = limpar(d.foto_motorista);
        document.getElementById('img_f5').src = limpar(d.foto_passageiro);

        const nomes = {1:"Bandeirola/Giroled",2:"Freios",3:"Limpadores",4:"Luzes",5:"Pneus",6:"Óleo",7:"Retrovisores",8:"Cintos",9:"Extintor",10:"Limpeza",11:"Documentação",12:"Combustível",13:"Ar Condicionado",14:"Macaco/Triângulo",15:"Avarias",16:"Alarme Ré"};
        let respostas = JSON.parse(d.respostas);
        let html = '';
        for(let i=1;i<=16;i++) {
            if(respostas[i]) {
                const ok = respostas[i] === 'Sim';
                html += `<div class="item-row"><span>${i}. ${nomes[i]}</span><span class="${ok?'item-ok':'item-nc'}">${respostas[i]}</span></div>`;
            }
        }
        document.getElementById('lista_itens_check').innerHTML = html;

        document.getElementById('modalDetalhes').classList.add('active');
        document.body.style.overflow = 'hidden';
    } catch(e) {
        console.error(e); alert("Erro ao carregar dados.");
    }
}
document.addEventListener('keydown', e => { if(e.key === 'Escape') fecharModal(); });
</script>
</body>
</html>