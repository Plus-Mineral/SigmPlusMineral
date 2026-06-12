<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

$id = intval($_GET['id'] ?? 0);

$stmt_os = $conn->prepare("SELECT os.*, s.numero_controle, s.prioridade as prioridade_solicitacao 
         FROM manutencao_ordens_servico os
        LEFT JOIN manutencao_solicitacoes s ON os.solicitacao_id = s.id
        WHERE os.id = ?");
$stmt_os->bind_param('i', $id);
$stmt_os->execute();
$os = $stmt_os->get_result()->fetch_assoc();
$stmt_os->close();
if (!$os) die("Ordem de Serviço não encontrada.");

/* ATRASO */
$atraso_texto = '';
if ($os['status'] == 'Finalizada' && !empty($os['data_previsao_termino'])) {
    $st_uf = $conn->prepare("SELECT MAX(data_fim) as ultimo FROM manutencao_os_checklist_tempos WHERE os_id = ?");
    $st_uf->bind_param('i', $id); $st_uf->execute();
    $ultimo_fim = $st_uf->get_result()->fetch_assoc()['ultimo'];
    $st_uf->close();
    if ($ultimo_fim) {
        $prev = new DateTime($os['data_previsao_termino']);
        $real = new DateTime($ultimo_fim);
        $diff = $prev->diff($real);
        $atraso_texto = $real > $prev
            ? ' (Atraso de ' . $diff->h . 'h ' . $diff->i . 'min)'
            : ' (Finalizado antecipadamente)';
    }
}

/* EQUIPE */
$stmt_eq = $conn->prepare("SELECT u.nome_completo FROM manutencao_os_equipe e JOIN usuarios u ON e.usuario_id=u.id WHERE e.os_id=?");
$stmt_eq->bind_param('i', $id); $stmt_eq->execute();
$res_equipe = $stmt_eq->get_result(); $stmt_eq->close();

/* MATERIAIS */
$stmt_mat = $conn->prepare("SELECT m.*, p.nome, p.unidade_medida FROM manutencao_os_materiais m JOIN almoxarifado_produtos p ON m.produto_id=p.id WHERE m.os_id=?");
$stmt_mat->bind_param('i', $id); $stmt_mat->execute();
$res_mat = $stmt_mat->get_result(); $stmt_mat->close();

/* FOTOS / DADOS DA OS */
$fotos = [];
// Alterado 'os_id' para 'id' e garantido o uso de 'data_solicitacao'
$sql_fotos = "SELECT * FROM manutencao_solicitacoes WHERE id = ? ORDER BY data_solicitacao ASC";

$stmt_fotos = $conn->prepare($sql_fotos);
if ($stmt_fotos) {
    $stmt_fotos->bind_param('i', $id);
    $stmt_fotos->execute();
    $res_fotos = $stmt_fotos->get_result();
    
    while ($f = $res_fotos->fetch_assoc()) {
        $fotos[] = $f;
    }
    $stmt_fotos->close();
} else {
    // Caso queira debugar o erro de preparação da SQL
    die("Erro na SQL: " . $conn->error);
}

/* TAREFAS */
$linhas = preg_split('/[,\n]+/', $os['descricao_servico'] ?? '');
$res_tempos = $conn->query("SELECT * FROM manutencao_os_checklist_tempos WHERE os_id = $id ORDER BY tarefa_index ASC");
$tempos_reais = [];
while ($row = $res_tempos->fetch_assoc()) $tempos_reais[$row['tarefa_index']] = $row;

$data_inicio_base = !empty($os['data_inicio']) ? date('Y-m-d', strtotime($os['data_inicio'])) : date('Y-m-d');
$progresso_geral  = match(trim($os['status'])) { 'Finalizada' => 100, 'Em Execução' => 50, default => 0 };

$tarefas_gantt = [];
$acu = 0;
foreach ($linhas as $linha) {
    $nome = trim($linha);
    if (empty($nome) || $nome === 'Nenhuma tarefa detalhada informada.') continue;
    $start = date('Y-m-d', strtotime("$data_inicio_base + $acu days"));
    $end   = date('Y-m-d', strtotime("$start + 1 day"));
    $tarefas_gantt[] = ['name' => htmlspecialchars($nome), 'start' => $start, 'end' => $end, 'progress' => $progresso_geral];
    $acu++;
}
if (empty($tarefas_gantt)) $tarefas_gantt[] = ['name' => 'Execução Geral', 'start' => $data_inicio_base, 'end' => date('Y-m-d', strtotime($data_inicio_base . ' + 1 day')), 'progress' => $progresso_geral];

function calcularDuracao($ini, $fim) {
    if (!$ini || !$fim) return '—';
    $t1 = new DateTime($ini); $t2 = new DateTime($fim); $d = $t1->diff($t2);
    $p = [];
    if ($d->h) $p[] = $d->h . 'h';
    if ($d->i) $p[] = $d->i . 'min';
    if ($d->s && !$p) $p[] = $d->s . 's';
    return $p ? implode(' ', $p) : '0min';
}

$badge_cls = match(trim($os['status'])) {
    'Em Execução'     => 'st-execucao',
    'Aguardando Peça' => 'st-peca',
    'Concluída','Finalizada' => 'st-concluida',
    'Cancelada'       => 'st-cancelada',
    default           => 'st-aberta'
};
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>OS #<?= $id ?> | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        *, *::before, *::after { box-sizing:border-box; margin:0; padding:0; }
        :root {
            --ore:#C8A96E; --ore-dk:#A07840; --ore-lt:rgba(200,169,110,0.12);
            --ink:#0D1117; --slate:#1A2233; --steel:#263248; --steel-lt:#2e3d56;
            --mist:#8899AA; --cloud:#CDD5E0; --white:#F0F4F8;
            --border:rgba(200,169,110,0.15); --border-soft:rgba(255,255,255,0.05);
            --success-bg:rgba(78,158,110,0.10); --danger-bg:rgba(217,79,79,0.10); --warn-bg:rgba(200,145,62,0.12);
        }
        html { scroll-behavior:smooth; }
        body { font-family:'Barlow',sans-serif; background:var(--ink); color:var(--cloud); min-height:100vh; }
        body::before {
            content:''; position:fixed; inset:0;
            background-image:
                repeating-linear-gradient(0deg,transparent,transparent 59px,rgba(255,255,255,.018) 59px,rgba(255,255,255,.018) 60px),
                repeating-linear-gradient(90deg,transparent,transparent 59px,rgba(255,255,255,.018) 59px,rgba(255,255,255,.018) 60px);
            pointer-events:none; z-index:0;
        }

        /* TOPBAR */
        .topbar { position:sticky;top:0;z-index:100;background:var(--slate);border-bottom:1px solid var(--border);padding:0 2rem;height:60px;display:flex;align-items:center;justify-content:space-between; }
        .topbar-brand { display:flex;align-items:center;gap:.75rem; }
        .topbar-brand .sigm { font-family:'Barlow Condensed',sans-serif;font-size:1.6rem;font-weight:700;color:var(--ore); }
        .topbar-brand .divider-v { width:1px;height:24px;background:var(--border); }
        .topbar-brand .module-name { font-family:'Barlow Condensed',sans-serif;font-size:.8rem;font-weight:600;letter-spacing:.18em;text-transform:uppercase;color:var(--mist); }
        .topbar-nav { display:flex;align-items:center;gap:.5rem; }
        .btn-nav { display:inline-flex;align-items:center;gap:.4rem;padding:.4rem .9rem;font-family:'Barlow Condensed',sans-serif;font-size:.82rem;font-weight:600;letter-spacing:.1em;text-transform:uppercase;text-decoration:none;border-radius:4px;border:1px solid transparent;transition:all .2s;cursor:pointer;background:transparent; }
        .btn-nav-ghost { color:var(--mist);border-color:var(--border-soft); }
        .btn-nav-ghost:hover { color:var(--white);border-color:var(--border);background:rgba(255,255,255,.04); }
        .btn-nav-ore { color:var(--ink);background:var(--ore);border-color:var(--ore); }
        .btn-nav-ore:hover { background:var(--ore-dk);color:var(--ink); }
        .btn-nav-ghost.danger { color:#f09090;border-color:rgba(217,79,79,.25); }
        .btn-nav-ghost.danger:hover { background:var(--danger-bg);border-color:rgba(217,79,79,.5); }

        /* MAIN */
        .main { position:relative;z-index:1;padding:2rem;max-width:1300px;margin:0 auto; }

        /* PAGE HEADER */
        .page-header { display:flex;align-items:flex-start;justify-content:space-between;gap:1rem;margin-bottom:2rem;padding-bottom:1.5rem;border-bottom:1px solid var(--border); }
        .page-header h1 { font-family:'Barlow Condensed',sans-serif;font-size:2rem;font-weight:700;color:var(--white);letter-spacing:-.01em;line-height:1; }
        .page-header p { font-size:.82rem;color:var(--mist);margin-top:.35rem; }
        .ore-rule { width:36px;height:2px;background:var(--ore);margin:.6rem 0; }

        /* STATUS PILL */
        .status-pill { font-family:'Barlow Condensed',sans-serif;font-size:.75rem;font-weight:700;letter-spacing:.1em;text-transform:uppercase;padding:.25rem .75rem;border-radius:20px;display:inline-flex;align-items:center;gap:.3rem; }
        .st-aberta   { background:rgba(99,140,230,.1);border:1px solid rgba(99,140,230,.3);color:#8eb0f0; }
        .st-execucao { background:var(--ore-lt);border:1px solid var(--border);color:var(--ore); }
        .st-peca     { background:var(--danger-bg);border:1px solid rgba(217,79,79,.3);color:#f09090; }
        .st-concluida{ background:var(--success-bg);border:1px solid rgba(78,158,110,.3);color:#7ecf9a; }
        .st-cancelada{ background:rgba(136,153,170,.1);border:1px solid rgba(136,153,170,.3);color:var(--mist); }

        /* GRID LAYOUT */
        .os-grid { display:grid;grid-template-columns:1fr 320px;gap:1.5rem; }

        /* PANEL */
        .panel { background:var(--slate);border:1px solid var(--border);border-radius:6px;overflow:hidden;margin-bottom:1.25rem; }
        .panel-header { padding:.85rem 1.25rem;border-bottom:1px solid var(--border-soft);font-family:'Barlow Condensed',sans-serif;font-size:.78rem;font-weight:600;letter-spacing:.18em;text-transform:uppercase;color:var(--mist);display:flex;align-items:center;justify-content:space-between; }
        .panel-body { padding:1.25rem 1.5rem; }

        /* FORM FIELDS */
        .info-grid { display:grid;grid-template-columns:repeat(3,1fr);gap:1rem;margin-bottom:1rem; }
        .info-field { display:flex;flex-direction:column;gap:.3rem; }
        .info-field label { font-size:.65rem;font-weight:600;letter-spacing:.14em;text-transform:uppercase;color:var(--mist); }
        .input-wrap { display:flex;align-items:center;background:var(--steel);border:1px solid var(--border);border-radius:4px;overflow:hidden;transition:border-color .2s; }
        .input-wrap:focus-within { border-color:var(--ore); }
        .input-icon { padding:0 .7rem;color:var(--mist);font-size:.9rem;flex-shrink:0; }
        .input-wrap input,.input-wrap select,.input-wrap textarea {
            flex:1;background:transparent;border:none;outline:none;
            padding:.6rem .75rem .6rem 0;font-family:'Barlow',sans-serif;font-size:.88rem;color:var(--white);
        }
        .input-wrap input[readonly] { color:var(--cloud); }
        .input-wrap textarea { resize:vertical;min-height:70px;padding-top:.6rem;line-height:1.5; }
        .info-val-static { font-size:.92rem;font-weight:600;color:var(--white);padding:.5rem 0; }

        /* EQUIPE */
        .team-member { display:flex;align-items:center;gap:.6rem;padding:.55rem .75rem;background:var(--steel);border:1px solid var(--border-soft);border-radius:4px;margin-bottom:.4rem; }
        .team-avatar { width:28px;height:28px;border-radius:50%;background:var(--ore-lt);border:1px solid var(--border);display:flex;align-items:center;justify-content:center;color:var(--ore);font-size:.8rem;flex-shrink:0; }
        .team-name { font-size:.85rem;font-weight:600;color:var(--white); }

        /* MATERIAIS */
        .mat-row { display:flex;align-items:center;justify-content:space-between;padding:.55rem .75rem;border-bottom:1px solid var(--border-soft); }
        .mat-row:last-child { border-bottom:none; }
        .mat-name { font-size:.84rem;color:var(--white);font-weight:600; }
        .mat-qty { font-family:'Barlow Condensed',sans-serif;font-size:.9rem;font-weight:700;color:var(--ore); }

        /* CHECKLIST TABLE */
        .ck-table { width:100%;border-collapse:collapse;font-size:.84rem; }
        .ck-table th { padding:.55rem .9rem;font-size:.65rem;font-weight:600;letter-spacing:.14em;text-transform:uppercase;color:var(--mist);background:var(--steel);border-bottom:1px solid var(--border); }
        .ck-table td { padding:.6rem .9rem;border-bottom:1px solid var(--border-soft);vertical-align:middle; }
        .ck-table tr:last-child td { border-bottom:none; }
        .ck-badge { font-family:'Barlow Condensed',sans-serif;font-size:.68rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;padding:.15rem .55rem;border-radius:20px; }
        .ck-ok   { background:var(--success-bg);border:1px solid rgba(78,158,110,.3);color:#7ecf9a; }
        .ck-inc  { background:var(--warn-bg);border:1px solid rgba(200,145,62,.3);color:#dba96a; }
        .ck-none { background:var(--border-soft);border:1px solid var(--border-soft);color:var(--mist); }
        .ck-time { font-family:'Barlow Condensed',sans-serif;font-size:.95rem;font-weight:700;color:var(--ore); }

        /* ATRASO BADGE */
        .delay-badge { font-size:.75rem;color:#dba96a;padding:.2rem .6rem;background:var(--warn-bg);border:1px solid rgba(200,145,62,.3);border-radius:4px;display:inline-block;margin-top:.35rem; }

        /* ===== GALERIA DE FOTOS ===== */
        .photo-gallery { display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:.75rem; }
        .photo-item { position:relative;aspect-ratio:1;background:var(--steel);border:1px solid var(--border-soft);border-radius:4px;overflow:hidden;cursor:pointer;transition:border-color .2s,transform .15s; }
        .photo-item:hover { border-color:var(--ore);transform:scale(1.02); }
        .photo-item img { width:100%;height:100%;object-fit:cover;display:block; }
        .photo-item .photo-label { position:absolute;bottom:0;left:0;right:0;background:linear-gradient(transparent,rgba(0,0,0,.7));padding:.3rem .5rem;font-size:.68rem;color:rgba(255,255,255,.8);white-space:nowrap;overflow:hidden;text-overflow:ellipsis; }
        .photo-item .photo-type-icon { position:absolute;top:.4rem;right:.4rem;font-size:1rem;color:var(--ore); }
        .photo-empty { text-align:center;padding:2rem;color:var(--mist);font-size:.85rem; }
        .photo-empty i { display:block;font-size:2rem;margin-bottom:.5rem;opacity:.3; }

        /* LIGHTBOX */
        .lightbox { display:none;position:fixed;inset:0;background:rgba(0,0,0,.9);z-index:9999;align-items:center;justify-content:center;flex-direction:column; }
        .lightbox.open { display:flex; }
        .lightbox img { max-width:90vw;max-height:80vh;object-fit:contain;border-radius:4px;border:1px solid var(--border); }
        .lightbox-close { position:absolute;top:1.5rem;right:1.5rem;background:transparent;border:1px solid var(--border);color:var(--cloud);border-radius:4px;padding:.4rem .75rem;cursor:pointer;font-size:.85rem;transition:all .15s; }
        .lightbox-close:hover { background:rgba(255,255,255,.08); }
        .lightbox-caption { margin-top:.75rem;font-size:.8rem;color:var(--mist);max-width:600px;text-align:center; }
        .lightbox-nav { display:flex;gap:.5rem;margin-top:.75rem; }
        .lightbox-nav button { background:transparent;border:1px solid var(--border);color:var(--cloud);border-radius:4px;padding:.4rem .9rem;cursor:pointer;transition:all .15s; }
        .lightbox-nav button:hover { background:rgba(255,255,255,.06);color:var(--white); }

        /* GANTT */
        .gantt-wrap { background:var(--steel);border-radius:4px;padding:1rem;overflow-x:auto; }
        canvas#ganttCanvas { display:block; }

        /* PRINT */
        @media print {
            .topbar,.btn-nav,.no-print { display:none !important; }
            body { background:white;color:black; }
            .panel { border:1px solid #ddd; }
        }

        /* RESPONSIVE */
        @media(max-width:960px) { .os-grid { grid-template-columns:1fr; } .info-grid { grid-template-columns:1fr 1fr; } }
        @media(max-width:560px) { .main { padding:1rem; } .topbar { padding:0 1rem; } .info-grid { grid-template-columns:1fr; } }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<!-- TOPBAR -->
<header class="topbar">
    <div class="topbar-brand">
        <span class="sigm">PLUS</span>
        <div class="divider-v"></div>
        <span class="module-name">OS #<?= $id ?></span>
    </div>
    <nav class="topbar-nav no-print">
        <a href="gerenciar_os.php" class="btn-nav btn-nav-ghost"><i class="bi bi-arrow-left"></i> <span>Painel</span></a>
        <button class="btn-nav btn-nav-ghost" onclick="habilitarEdicao()"><i class="bi bi-pencil"></i> Editar</button>
        <button class="btn-nav btn-nav-ore" onclick="gerarPDF()"><i class="bi bi-file-pdf"></i> PDF</button>
    </nav>
</header>

<!-- MAIN -->
<main class="main" id="conteudo-os">

    <!-- PAGE HEADER -->
    <div class="page-header">
        <div>
            <p style="font-size:.72rem;letter-spacing:.18em;text-transform:uppercase;color:var(--mist)">Plus Mineral · Manutenção</p>
            <div class="ore-rule"></div>
            <h1>Ordem de Serviço #<?= $id ?></h1>
            <p><?= htmlspecialchars($os['tag_equipamento']) ?> · <?= htmlspecialchars($os['tipo_manutencao']) ?> / <?= htmlspecialchars($os['area_manutencao']) ?></p>
        </div>
        <div style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap">
            <span class="status-pill <?= $badge_cls ?>"><?= htmlspecialchars($os['status']) ?></span>
            <?php if ($atraso_texto): ?>
            <span class="delay-badge"><i class="bi bi-clock-history" style="margin-right:.3rem"></i><?= htmlspecialchars($atraso_texto) ?></span>
            <?php endif; ?>
        </div>
    </div>

    <div class="os-grid">

        <!-- COLUNA ESQUERDA -->
        <div>

            <!-- INFORMAÇÕES GERAIS -->
            <div class="panel">
                <div class="panel-header"><span><i class="bi bi-info-circle" style="margin-right:.4rem"></i>Informações Gerais</span>
                    <span style="font-size:.72rem;color:var(--mist)">SS: <?= htmlspecialchars($os['numero_controle'] ?? 'S/N') ?></span>
                </div>
                <div class="panel-body">
                    <form id="formEdicao">
                        <div class="info-grid">
                            <div class="info-field">
                                <label>TAG / Equipamento</label>
                                <div class="input-wrap"><span class="input-icon"><i class="bi bi-tools"></i></span>
                                    <input type="text" name="tag_equipamento" value="<?= htmlspecialchars($os['tag_equipamento']) ?>" readonly>
                                </div>
                            </div>
                            <div class="info-field">
                                <label>Prioridade Real</label>
                                <div class="input-wrap"><span class="input-icon" style="color:#f09090"><i class="bi bi-exclamation-triangle"></i></span>
                                    <input type="text" value="<?= htmlspecialchars($os['prioridade_real'] ?? 'Normal') ?>" readonly>
                                </div>
                            </div>
                            <div class="info-field">
                                <label>Tipo / Área</label>
                                <div class="input-wrap"><span class="input-icon"><i class="bi bi-gear"></i></span>
                                    <input type="text" value="<?= htmlspecialchars($os['tipo_manutencao']) ?> / <?= htmlspecialchars($os['area_manutencao']) ?>" readonly>
                                </div>
                            </div>
                        </div>
                        <div class="info-grid">
                            <div class="info-field">
                                <label>Data Início</label>
                                <div class="input-wrap"><span class="input-icon"><i class="bi bi-play-circle"></i></span>
                                    <input type="datetime-local" name="data_inicio" value="<?= date('Y-m-d\TH:i', strtotime($os['data_inicio'])) ?>" readonly>
                                </div>
                            </div>
                            <div class="info-field">
                                <label>Previsão Término</label>
                                <div class="input-wrap"><span class="input-icon"><i class="bi bi-stop-circle"></i></span>
                                    <input type="datetime-local" name="data_previsao_termino" value="<?= $os['data_previsao_termino'] ? date('Y-m-d\TH:i', strtotime($os['data_previsao_termino'])) : '' ?>" readonly>
                                </div>
                            </div>
                            <div class="info-field">
                                <label>Tempo Estimado</label>
                                <div class="input-wrap"><span class="input-icon"><i class="bi bi-hourglass-split"></i></span>
                                    <input type="text" name="tempo_estimado" value="<?= htmlspecialchars($os['tempo_estimado'] ?? '') ?>" readonly>
                                </div>
                            </div>
                        </div>
                        <div class="info-grid" style="grid-template-columns:1fr 1fr">
                            <div class="info-field">
                                <label>Equipamentos de Apoio</label>
                                <div class="input-wrap"><span class="input-icon"><i class="bi bi-truck"></i></span>
                                    <input type="text" name="maquinas_pesadas" value="<?= htmlspecialchars($os['maquinas_pesadas'] ?? '') ?>" readonly>
                                </div>
                            </div>
                            <div class="info-field">
                                <label>Observações</label>
                                <div class="input-wrap"><span class="input-icon"><i class="bi bi-chat-left-text"></i></span>
                                    <input type="text" name="observacoes" value="<?= htmlspecialchars($os['observacoes'] ?? '') ?>" readonly>
                                </div>
                            </div>
                        </div>
                        <div class="info-field">
                            <label>Descrição do Serviço</label>
                            <div class="input-wrap" style="align-items:flex-start"><span class="input-icon" style="padding-top:.65rem"><i class="bi bi-card-text"></i></span>
                                <textarea name="descricao_servico" readonly><?= htmlspecialchars($os['descricao_servico'] ?? '') ?></textarea>
                            </div>
                        </div>
                        <button type="submit" id="btnSalvar" class="btn-nav btn-nav-ore no-print" style="display:none;width:100%;justify-content:center;padding:.75rem;margin-top:1rem">
                            <i class="bi bi-save"></i> Salvar Alterações
                        </button>
                    </form>
                </div>
            </div>

            <!-- CHECKLIST (só se finalizada) -->
            <?php if ($os['status'] === 'Finalizada'): ?>
            <div class="panel">
                <div class="panel-header"><i class="bi bi-list-check" style="margin-right:.4rem"></i>Relatório de Execução</div>
                <div style="overflow-x:auto">
                    <table class="ck-table">
                        <thead><tr><th style="padding-left:1.25rem">Atividade</th><th>Início</th><th>Término</th><th>Duração</th><th>Status</th></tr></thead>
                        <tbody>
                        <?php foreach ($linhas as $i => $linha):
                            $nome = trim($linha);
                            if (!$nome || $nome === 'Nenhuma tarefa detalhada informada.') continue;
                            $real  = $tempos_reais[$i] ?? null;
                            $ini   = $real['data_inicio'] ?? null;
                            $fim   = $real['data_fim']    ?? null;
                            $dur   = calcularDuracao($ini, $fim);
                        ?>
                        <tr>
                            <td style="padding-left:1.25rem;font-weight:600;color:var(--white)"><?= htmlspecialchars($nome) ?></td>
                            <td style="font-size:.8rem;color:var(--mist)"><?= $ini ? date('d/m H:i', strtotime($ini)) : '—' ?></td>
                            <td style="font-size:.8rem;color:var(--mist)"><?= $fim ? date('d/m H:i', strtotime($fim)) : '—' ?></td>
                            <td class="ck-time"><?= $dur ?></td>
                            <td>
                                <?php if ($fim): ?>
                                    <span class="ck-badge ck-ok"><i class="bi bi-check2" style="margin-right:.2rem"></i>Concluída</span>
                                <?php elseif ($ini): ?>
                                    <span class="ck-badge ck-inc"><i class="bi bi-dash" style="margin-right:.2rem"></i>Incompleta</span>
                                <?php else: ?>
                                    <span class="ck-badge ck-none">Não iniciada</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

            <!-- GANTT -->
            <div class="panel">
                <div class="panel-header"><i class="bi bi-bar-chart-steps" style="margin-right:.4rem"></i>Cronograma de Atividades</div>
                <div class="panel-body">
                    <div class="gantt-wrap"><canvas id="ganttCanvas"></canvas></div>
                </div>
            </div>

            <!-- ===== GALERIA DE FOTOS / EVIDÊNCIAS ===== -->
            <div class="panel">
                <div class="panel-header">
                    <span><i class="bi bi-images" style="margin-right:.4rem"></i>Evidências e Fotos</span>
                    <span style="font-size:.72rem;color:var(--ore)"><?= count($fotos) ?> arquivo<?= count($fotos) !== 1 ? 's' : '' ?></span>
                </div>
                <div class="panel-body">
                    <?php if (empty($fotos)): ?>
                    <div class="photo-empty">
                        <i class="bi bi-camera"></i>
                        Nenhuma evidência registrada para esta OS.
                    </div>
                    <?php else: ?>
                    <div class="photo-gallery" id="photoGallery">
                        <?php foreach ($fotos as $idx => $foto):
                            $caminho  = '../' . $foto['caminho'];
                            $ext      = strtolower(pathinfo($foto['caminho'], PATHINFO_EXTENSION));
                            $is_image = in_array($ext, ['jpg','jpeg','png','gif','webp']);
                            $is_video = in_array($ext, ['mp4','mov','webm']);
                            $is_pdf   = $ext === 'pdf';
                            $label    = $foto['descricao'] ?? basename($foto['caminho']);
                        ?>
                        <div class="photo-item" onclick="abrirLightbox(<?= $idx ?>)" data-path="<?= htmlspecialchars($caminho) ?>" data-type="<?= $is_video ? 'video' : ($is_pdf ? 'pdf' : 'image') ?>" data-label="<?= htmlspecialchars($label) ?>">
                            <?php if ($is_image): ?>
                                <img src="<?= htmlspecialchars($caminho) ?>" alt="<?= htmlspecialchars($label) ?>" loading="lazy">
                            <?php elseif ($is_video): ?>
                                <div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;background:var(--steel-lt)">
                                    <i class="bi bi-play-circle" style="font-size:2.5rem;color:var(--ore)"></i>
                                </div>
                                <span class="photo-type-icon"><i class="bi bi-film"></i></span>
                            <?php elseif ($is_pdf): ?>
                                <div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;background:var(--steel-lt)">
                                    <i class="bi bi-file-earmark-pdf" style="font-size:2.5rem;color:#f09090"></i>
                                </div>
                                <span class="photo-type-icon"><i class="bi bi-file-earmark-pdf" style="color:#f09090"></i></span>
                            <?php endif; ?>
                            <div class="photo-label"><?= htmlspecialchars($label) ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

        </div>

        <!-- COLUNA DIREITA -->
        <div>

            <!-- EQUIPE -->
            <div class="panel">
                <div class="panel-header"><i class="bi bi-people-fill" style="margin-right:.4rem"></i>Equipe Técnica</div>
                <div class="panel-body">
                    <?php
                    $equipe_vazia = true;
                    while ($eq = $res_equipe->fetch_assoc()):
                        $equipe_vazia = false;
                        $primeiro = explode(' ', $eq['nome_completo'])[0];
                    ?>
                    <div class="team-member">
                        <div class="team-avatar"><i class="bi bi-person"></i></div>
                        <div class="team-name"><?= htmlspecialchars($eq['nome_completo']) ?></div>
                    </div>
                    <?php endwhile;
                    if ($equipe_vazia): ?>
                    <p style="font-size:.82rem;color:var(--mist)">Nenhum técnico escalado.</p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- MATERIAIS -->
            <div class="panel">
                <div class="panel-header"><i class="bi bi-box-seam" style="margin-right:.4rem"></i>Materiais / Peças</div>
                <div>
                    <?php
                    $mat_vazio = true;
                    while ($mat = $res_mat->fetch_assoc()):
                        $mat_vazio = false;
                    ?>
                    <div class="mat-row">
                        <div>
                            <div class="mat-name"><?= htmlspecialchars($mat['nome']) ?></div>
                            <div style="font-size:.72rem;color:var(--mist)"><?= htmlspecialchars($mat['unidade_medida'] ?? '') ?></div>
                        </div>
                        <span class="mat-qty"><?= (int)$mat['quantidade'] ?> un.</span>
                    </div>
                    <?php endwhile;
                    if ($mat_vazio): ?>
                    <div style="padding:1.25rem;font-size:.82rem;color:var(--mist)">Nenhum material solicitado.</div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- INFO CARD -->
            <div class="panel">
                <div class="panel-header"><i class="bi bi-card-checklist" style="margin-right:.4rem"></i>Resumo</div>
                <div class="panel-body" style="display:flex;flex-direction:column;gap:.6rem;font-size:.84rem">
                    <div style="display:flex;justify-content:space-between">
                        <span style="color:var(--mist)">Controle SS</span>
                        <span style="font-weight:600;color:var(--ore)"><?= htmlspecialchars($os['numero_controle'] ?? 'S/N') ?></span>
                    </div>
                    <div style="display:flex;justify-content:space-between">
                        <span style="color:var(--mist)">Tipo</span>
                        <span style="font-weight:600"><?= htmlspecialchars($os['tipo_manutencao']) ?></span>
                    </div>
                    <div style="display:flex;justify-content:space-between">
                        <span style="color:var(--mist)">Área</span>
                        <span style="font-weight:600"><?= htmlspecialchars($os['area_manutencao']) ?></span>
                    </div>
                    <div style="display:flex;justify-content:space-between">
                        <span style="color:var(--mist)">Evidências</span>
                        <span style="font-weight:600;color:var(--ore)"><?= count($fotos) ?></span>
                    </div>
                    <div style="height:1px;background:var(--border-soft);margin:.25rem 0"></div>
                    <div style="display:flex;justify-content:space-between">
                        <span style="color:var(--mist)">Prioridade</span>
                        <span style="font-weight:700;color:#f09090"><?= htmlspecialchars($os['prioridade_real'] ?? 'Normal') ?></span>
                    </div>
                </div>
            </div>

        </div>
    </div>
</main>

<!-- ===== LIGHTBOX ===== -->
<div class="lightbox" id="lightbox" onclick="fecharLightbox(event)">
    <button class="lightbox-close" onclick="fecharLightbox()"><i class="bi bi-x-lg"></i> Fechar</button>
    <img id="lbImg" src="" alt="" style="display:none">
    <video id="lbVideo" controls style="display:none;max-width:90vw;max-height:75vh;border-radius:4px"></video>
    <div id="lbPdfMsg" style="display:none;text-align:center;color:var(--cloud)">
        <i class="bi bi-file-earmark-pdf" style="font-size:4rem;color:#f09090;display:block;margin-bottom:1rem"></i>
        <div id="lbPdfName" style="font-size:.95rem;margin-bottom:1rem"></div>
        <a id="lbPdfLink" href="#" target="_blank" class="btn-nav btn-nav-ore" style="display:inline-flex">
            <i class="bi bi-box-arrow-up-right"></i> Abrir PDF
        </a>
    </div>
    <div class="lightbox-caption" id="lbCaption"></div>
    <div class="lightbox-nav" id="lbNav">
        <button onclick="lbStep(-1)"><i class="bi bi-chevron-left"></i> Anterior</button>
        <button onclick="lbStep(1)">Próxima <i class="bi bi-chevron-right"></i></button>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script>
/* ---- EDIÇÃO ---- */
function habilitarEdicao() {
    document.getElementById('formEdicao').querySelectorAll('input,textarea').forEach(el => el.readOnly = false);
    document.getElementById('btnSalvar').style.display = 'flex';
}

/* ---- PDF ---- */
async function gerarPDF() {
    const { jsPDF } = window.jspdf;
    const doc = new jsPDF('p', 'mm', 'a4');
    const el  = document.getElementById('conteudo-os');
    await html2canvas(el, { scale:2, backgroundColor:'#1A2233' }).then(canvas => {
        const img = canvas.toDataURL('image/png');
        const pw  = doc.internal.pageSize.getWidth();
        const ph  = (canvas.height * pw) / canvas.width;
        doc.addImage(img, 'PNG', 0, 0, pw, ph);
        doc.save('OS_<?= $id ?>_Plus_Mineral.pdf');
    });
}

/* ---- GANTT ---- */
document.addEventListener('DOMContentLoaded', () => {
    const tarefas = <?= json_encode($tarefas_gantt) ?>;
    const canvas  = document.getElementById('ganttCanvas');
    const ctx     = canvas.getContext('2d');
    const rH = 46, lW = 190, barH = 24, pad = 12;
    canvas.width  = Math.max(800, lW + tarefas.length * 60 + 40);
    canvas.height = tarefas.length * rH + 40;

    // Fundo
    ctx.fillStyle = '#263248';
    ctx.fillRect(0, 0, canvas.width, canvas.height);

    // Cabeçalho
    ctx.fillStyle = '#1A2233';
    ctx.fillRect(0, 0, canvas.width, 30);
    ctx.fillStyle = '#8899AA';
    ctx.font = 'bold 10px Barlow Condensed, sans-serif';
    ctx.fillText('ATIVIDADES', 10, 20);
    ctx.fillText('CRONOGRAMA', lW + 10, 20);

    tarefas.forEach((t, i) => {
        const y = i * rH + 30;
        // Linha alternada
        ctx.fillStyle = i % 2 === 0 ? 'rgba(255,255,255,0.02)' : 'transparent';
        ctx.fillRect(0, y, canvas.width, rH);

        // Nome
        ctx.fillStyle = '#CDD5E0';
        ctx.font = '600 11px Barlow, sans-serif';
        const nome = t.name.length > 22 ? t.name.slice(0, 22) + '…' : t.name;
        ctx.fillText(nome, 10, y + rH / 2 + 4);

        // Barra
        const bx = lW + i * 50 + pad;
        const bw = Math.max(80, canvas.width - lW - i * 50 - pad * 2 - 10);
        // Track
        ctx.fillStyle = '#0D1117';
        ctx.beginPath(); ctx.roundRect(bx, y + (rH - barH) / 2, bw, barH, 3); ctx.fill();
        // Progresso
        if (t.progress > 0) {
            ctx.fillStyle = t.progress === 100 ? '#4e9e6e' : '#C8A96E';
            ctx.beginPath(); ctx.roundRect(bx, y + (rH - barH) / 2, bw * t.progress / 100, barH, 3); ctx.fill();
        }
        // Datas
        ctx.fillStyle = '#8899AA';
        ctx.font = '10px Barlow, sans-serif';
        ctx.fillText(t.start + ' → ' + t.end, bx, y + (rH - barH) / 2 - 3);
        // % texto
        if (t.progress > 0) {
            ctx.fillStyle = '#ffffff';
            ctx.font = 'bold 10px Barlow Condensed, sans-serif';
            ctx.fillText(t.progress + '%', bx + 6, y + (rH - barH) / 2 + barH / 2 + 4);
        }
    });

    // Linha divisória
    ctx.strokeStyle = 'rgba(200,169,110,0.2)';
    ctx.beginPath(); ctx.moveTo(lW, 0); ctx.lineTo(lW, canvas.height); ctx.stroke();
});

/* ===== LIGHTBOX ===== */
const lbItems = Array.from(document.querySelectorAll('.photo-item')).map(el => ({
    path:  el.dataset.path,
    type:  el.dataset.type,
    label: el.dataset.label
}));
let lbIndex = 0;

function abrirLightbox(idx) {
    lbIndex = idx;
    renderLightbox();
    document.getElementById('lightbox').classList.add('open');
    document.addEventListener('keydown', lbKey);
}

function fecharLightbox(e) {
    if (e && e.target !== document.getElementById('lightbox') && !e.currentTarget.classList.contains('lightbox-close')) return;
    document.getElementById('lightbox').classList.remove('open');
    const vid = document.getElementById('lbVideo');
    vid.pause(); vid.src = '';
    document.removeEventListener('keydown', lbKey);
}

function renderLightbox() {
    const item = lbItems[lbIndex];
    const img  = document.getElementById('lbImg');
    const vid  = document.getElementById('lbVideo');
    const pdf  = document.getElementById('lbPdfMsg');
    img.style.display = vid.style.display = pdf.style.display = 'none';

    if (item.type === 'image') {
        img.src = item.path; img.alt = item.label; img.style.display = 'block';
    } else if (item.type === 'video') {
        vid.src = item.path; vid.style.display = 'block';
    } else if (item.type === 'pdf') {
        document.getElementById('lbPdfName').textContent = item.label;
        document.getElementById('lbPdfLink').href = item.path;
        pdf.style.display = 'block';
    }
    document.getElementById('lbCaption').textContent = item.label + ' (' + (lbIndex + 1) + '/' + lbItems.length + ')';
    document.getElementById('lbNav').style.display = lbItems.length > 1 ? 'flex' : 'none';
}

function lbStep(dir) {
    const vid = document.getElementById('lbVideo');
    vid.pause(); vid.src = '';
    lbIndex = (lbIndex + dir + lbItems.length) % lbItems.length;
    renderLightbox();
}

function lbKey(e) {
    if (e.key === 'ArrowRight') lbStep(1);
    if (e.key === 'ArrowLeft')  lbStep(-1);
    if (e.key === 'Escape')     document.getElementById('lightbox').classList.remove('open');
}
</script>
</body>
</html>