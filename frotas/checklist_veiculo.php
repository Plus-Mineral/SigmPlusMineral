<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

$veiculo_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$tipo_checklist = sanitizeInput($_GET['tipo'] ?? 'inspecao');
$allowed_checklists = ['inspecao', 'saida', 'baixa'];
$tipo_checklist = in_array($tipo_checklist, $allowed_checklists, true) ? $tipo_checklist : 'inspecao';
$veiculo = null; $dados_saida = null; $respostas_anteriores = [];
$ultima_operacao = null;

if ($veiculo_id > 0) {
    $stmt = $conn->prepare("SELECT * FROM frota_alugada WHERE id = ?");
    $stmt->bind_param('i', $veiculo_id); $stmt->execute();
    $veiculo = $stmt->get_result()->fetch_assoc(); $stmt->close();

    if ($veiculo) {
        $stmt_operacao = $conn->prepare(
            "SELECT id, usuario_id, tipo_operacao FROM vistorias_veiculos
             WHERE veiculo_id = ? AND tipo_operacao IN ('saida', 'baixa')
             ORDER BY data_hora DESC, id DESC LIMIT 1"
        );
        if (!$stmt_operacao) {
            error_log('Falha ao consultar retirada ativa do veículo: ' . $conn->error);
            http_response_code(500);
            exit('Não foi possível verificar o responsável atual pelo veículo.');
        }
        $stmt_operacao->bind_param('i', $veiculo_id);
        $stmt_operacao->execute();
        $ultima_operacao = $stmt_operacao->get_result()->fetch_assoc();
        $stmt_operacao->close();
    }

    if ($tipo_checklist === 'baixa' && $veiculo) {
        $responsavelAtivo = is_array($ultima_operacao)
            && ($ultima_operacao['tipo_operacao'] ?? '') === 'saida'
            ? (int)$ultima_operacao['usuario_id']
            : 0;
        if (($veiculo['status_veiculo'] ?? '') !== 'Em Uso' || $responsavelAtivo === 0) {
            $_SESSION['flash_frota'] = [
                'mensagem' => 'Este veículo não possui uma retirada ativa para devolver.',
                'tipo' => 'danger',
            ];
            header('Location: frota.php');
            exit;
        }
        if ($responsavelAtivo !== (int)($_SESSION['usuario_id'] ?? 0)) {
            $_SESSION['flash_frota'] = [
                'mensagem' => 'Somente o funcionário que retirou o veículo pode registrar a baixa. Para assumir o veículo, use “Transferir”.',
                'tipo' => 'danger',
            ];
            header('Location: frota.php');
            exit;
        }

        $stmt_saida = $conn->prepare("SELECT * FROM vistorias_veiculos WHERE id = ? LIMIT 1");
        $saidaId = (int)$ultima_operacao['id'];
        $stmt_saida->bind_param('i', $saidaId);
        $stmt_saida->execute();
        $res_saida = $stmt_saida->get_result();
        if ($res_saida && $res_saida->num_rows > 0) {
            $dados_saida = $res_saida->fetch_assoc();
            $respostas_anteriores = json_decode($dados_saida['respostas'], true) ?? [];
        }
        $stmt_saida->close();
    }
}
if (!$veiculo) { header("Location: frota.php?erro=veiculo_nao_encontrado"); exit; }

$responsavelAtivo = is_array($ultima_operacao)
    && ($ultima_operacao['tipo_operacao'] ?? '') === 'saida'
    ? (int)$ultima_operacao['usuario_id']
    : 0;
if ($tipo_checklist === 'saida' && ($veiculo['status_veiculo'] ?? '') === 'Em Uso'
    && $responsavelAtivo === (int)($_SESSION['usuario_id'] ?? 0)) {
    $_SESSION['flash_frota'] = [
        'mensagem' => 'Você já é o responsável pela retirada ativa. Use “Baixa” antes de iniciar outra saída.',
        'tipo' => 'danger',
    ];
    header('Location: frota.php');
    exit;
}

$nome_exibicao = $_SESSION['nome_completo'] ?? $_SESSION['usuario_nome'] ?? $_SESSION['nome'] ?? 'Usuário Logado';

$transferencia = $tipo_checklist === 'saida'
    && ($veiculo['status_veiculo'] ?? '') === 'Em Uso'
    && is_array($ultima_operacao)
    && ($ultima_operacao['tipo_operacao'] ?? '') === 'saida'
    && (int)$ultima_operacao['usuario_id'] !== (int)($_SESSION['usuario_id'] ?? 0);
$titulo_acao = $transferencia
    ? 'Transferência de Responsabilidade'
    : ($tipo_checklist == 'saida' ? 'Retirada (Saída)' : ($tipo_checklist == 'baixa' ? 'Devolução (Baixa)' : 'Inspeção'));
$is_baixa = $tipo_checklist === 'baixa';
$accent_color = $is_baixa ? 'var(--danger)' : 'var(--ore)';
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="theme-color" content="#0D1117">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=0">
    <title>Checklist <?= htmlspecialchars($titulo_acao) ?> – <?= htmlspecialchars($veiculo['prefixo']) ?> | SIGM</title>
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
        min-height: 100vh; padding: 1.5rem 1rem; font-size: 14px;
    }
    body::before {
        content: ''; position: fixed; inset: 0;
        background-image:
            repeating-linear-gradient(0deg,transparent,transparent 39px,rgba(255,255,255,0.018) 39px,rgba(255,255,255,0.018) 40px),
            repeating-linear-gradient(90deg,transparent,transparent 39px,rgba(255,255,255,0.018) 39px,rgba(255,255,255,0.018) 40px);
        pointer-events: none; z-index: 0;
    }
    .wrap { position: relative; z-index: 1; max-width: 820px; margin: 0 auto; }

    /* HEADER */
    .checklist-header {
        background: var(--slate);
        border: 1px solid <?= $is_baixa ? 'rgba(217,79,79,0.3)' : 'rgba(200,169,110,0.2)' ?>;
        border-top: 3px solid <?= $accent_color ?>;
        border-radius: var(--radius-lg);
        padding: 1.25rem 1.5rem;
        margin-bottom: 1.5rem;
        text-align: center;
    }
    .checklist-tipo {
        font-size: 0.62rem; font-weight: 700; letter-spacing: 0.2em;
        text-transform: uppercase; color: var(--mist); margin-bottom: 4px;
    }
    .checklist-title {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 1.6rem; font-weight: 700; line-height: 1;
        color: <?= $accent_color ?>;
    }
    .checklist-title span { color: var(--white); }

    /* CARD */
    .card {
        background: var(--slate);
        border: 1px solid rgba(200,169,110,0.1);
        border-radius: var(--radius-lg);
        overflow: hidden; margin-bottom: 1.25rem;
    }
    .card-header-bar {
        display: flex; align-items: center; justify-content: space-between;
        padding: 10px 1.25rem;
        border-bottom: 1px solid rgba(200,169,110,0.1);
        background: rgba(200,169,110,0.03);
    }
    .section-label {
        font-size: 0.62rem; font-weight: 700;
        letter-spacing: 0.18em; text-transform: uppercase;
        color: var(--ore); display: flex; align-items: center; gap: 6px;
    }
    .section-label.danger { color: var(--danger); }
    .card-body { padding: 1.25rem; }

    /* META FIELDS */
    .meta-grid { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px; }
    @media(max-width:600px) { .meta-grid { grid-template-columns: 1fr 1fr; } }
    .field-group { display: flex; flex-direction: column; gap: 4px; }
    .field-group label { font-size: 0.58rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase; color: var(--mist); }
    .field-group input, .field-group textarea {
        background: var(--steel); border: 1px solid rgba(200,169,110,0.15);
        border-radius: var(--radius); padding: 8px 12px;
        font-family: 'Barlow', sans-serif; font-size: 0.85rem;
        color: var(--white); outline: none; transition: border-color 0.15s; width: 100%;
    }
    .field-group input:focus, .field-group textarea:focus { border-color: var(--ore); }
    .field-group input[readonly] { color: var(--mist); cursor: not-allowed; }
    .field-group textarea { resize: vertical; min-height: 80px; line-height: 1.6; }
    .field-group input.km-field { border-color: rgba(217,79,79,0.4); }
    .field-group input.km-field:focus { border-color: var(--danger); }

    /* CHECKLIST TABLE */
    .checklist-table { width: 100%; border-collapse: collapse; }
    .checklist-table thead th {
        padding: 9px 14px; font-size: 0.58rem; font-weight: 700;
        letter-spacing: 0.14em; text-transform: uppercase; color: var(--mist);
        background: rgba(200,169,110,0.04);
        border-bottom: 1px solid rgba(200,169,110,0.08);
    }
    .checklist-table thead th.center { text-align: center; }
    .checklist-table tbody td {
        padding: 10px 14px; border-bottom: 1px solid rgba(255,255,255,0.04);
        color: var(--cloud); vertical-align: middle;
    }
    .checklist-table tbody tr:last-child td { border-bottom: none; }
    .checklist-table tbody tr:hover td { background: rgba(200,169,110,0.03); }
    .item-num { font-family: 'Barlow Condensed', sans-serif; font-weight: 700; color: var(--ore); margin-right: 6px; }
    .td-radio { text-align: center; }

    /* CUSTOM RADIO */
    .radio-ok, .radio-nc { display: none; }
    .radio-ok + label, .radio-nc + label {
        display: inline-flex; align-items: center; justify-content: center;
        width: 32px; height: 32px; border-radius: 50%;
        border: 2px solid rgba(255,255,255,0.1); cursor: pointer;
        font-size: 0.9rem; transition: all 0.15s;
    }
    .radio-ok + label { color: rgba(61,171,106,0.4); }
    .radio-ok + label:hover { border-color: var(--success); color: var(--success); }
    .radio-ok:checked + label { background: rgba(61,171,106,0.15); border-color: var(--success); color: #6FD4A0; }
    .radio-nc + label { color: rgba(217,79,79,0.4); }
    .radio-nc + label:hover { border-color: var(--danger); color: var(--danger); }
    .radio-nc:checked + label { background: rgba(217,79,79,0.15); border-color: var(--danger); color: #F4A0A0; }

    /* Mobile checklist */
    @media(max-width:640px) {
        .checklist-table thead { display: none; }
        .checklist-table tbody tr {
            display: flex; align-items: center; justify-content: space-between;
            padding: 8px 14px; flex-wrap: nowrap;
        }
        .checklist-table tbody td { padding: 0; border: none; }
        .checklist-table tbody td.td-item { flex: 1; }
        .checklist-table tbody td.td-radio { flex-shrink: 0; }
        .radios-wrap { display: flex; gap: 6px; }
    }

    /* FOTOS */
    .foto-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px,1fr)); gap: 12px; }
    .foto-slot { display: flex; flex-direction: column; gap: 6px; }
    .foto-slot label { font-size: 0.6rem; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; color: var(--mist); }
    .foto-referencia {
        background: var(--ink); border: 1px solid rgba(200,169,110,0.15);
        border-radius: var(--radius); overflow: hidden; margin-bottom: 4px;
    }
    .foto-referencia img { width: 100%; height: 80px; object-fit: cover; cursor: zoom-in; transition: opacity 0.15s; }
    .foto-referencia img:hover { opacity: 0.85; }
    .foto-referencia .ref-label { font-size: 0.55rem; padding: 2px 6px; background: var(--ink); color: var(--mist); text-transform: uppercase; letter-spacing: 0.1em; }

    .foto-upload-area {
        background: var(--steel); border: 1px dashed rgba(200,169,110,0.2);
        border-radius: var(--radius); padding: 8px;
        transition: border-color 0.15s;
    }
    .foto-upload-area input[type=file] {
        width: 100%; font-size: 0.75rem; color: var(--mist);
        background: transparent; border: none; outline: none; cursor: pointer;
    }
    .foto-upload-area input[type=file]::file-selector-button {
        background: var(--steel); border: 1px solid rgba(200,169,110,0.2);
        border-radius: 4px; color: var(--ore); padding: 4px 10px;
        font-size: 0.72rem; cursor: pointer; font-family: 'Barlow', sans-serif; font-weight: 600;
        margin-right: 8px;
    }
    .foto-upload-area.uploaded { border-color: rgba(61,171,106,0.4); }
    .foto-preview { display: none; width: 100%; height: 100px; object-fit: cover; border-radius: 4px; margin-top: 4px; border: 1px solid rgba(61,171,106,0.2); }
    .upload-spinner { display: none; text-align: center; padding: 6px; font-size: 0.7rem; color: var(--mist); }

    /* BUTTONS */
    .submit-bar {
        display: flex; gap: 10px; margin-top: 1.5rem;
        padding: 1.25rem; background: var(--slate);
        border: 1px solid rgba(200,169,110,0.1);
        border-radius: var(--radius-lg);
    }
    .btn-submit {
        flex: 1; padding: 13px; border-radius: var(--radius);
        font-family: 'Barlow Condensed', sans-serif; font-size: 1rem; font-weight: 700;
        letter-spacing: 0.1em; text-transform: uppercase; cursor: pointer; border: none;
        display: flex; align-items: center; justify-content: center; gap: 8px;
        transition: all 0.15s;
    }
    .btn-submit-ok  { background: var(--success); color: var(--ink); }
    .btn-submit-ok:hover  { background: #2e8a55; }
    .btn-submit-low { background: var(--danger); color: var(--white); }
    .btn-submit-low:hover { background: #b03030; }
    .btn-cancel {
        padding: 13px 20px; border-radius: var(--radius);
        background: transparent; border: 1px solid rgba(200,169,110,0.2); color: var(--mist);
        font-family: 'Barlow', sans-serif; font-size: 0.82rem; font-weight: 600;
        letter-spacing: 0.06em; text-transform: uppercase; cursor: pointer; transition: all 0.15s;
    }
    .btn-cancel:hover { border-color: var(--ore); color: var(--ore); }

    @keyframes fadeUp { from{opacity:0;transform:translateY(8px);}to{opacity:1;transform:translateY(0);} }
    .card { animation: fadeUp 0.35s ease both; }
    .checklist-header { animation: fadeUp 0.3s ease both; }

    @media print {
        .no-print { display: none; }
        body { background: white; color: #000; padding: 0; }
        body::before { display: none; }
        .card { background: white; border: 1px solid #ddd; }
    }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="wrap">

    <!-- HEADER -->
    <div class="checklist-header no-print">
        <div class="checklist-tipo">Sistema de Gestão de Frota · Checklist</div>
        <div class="checklist-title"><?= htmlspecialchars($titulo_acao) ?> — <span><?= htmlspecialchars($veiculo['prefixo']) ?></span></div>
    </div>

    <?php if ($transferencia): ?>
    <div class="card no-print">
        <div class="card-body">
            <strong>Troca de responsável</strong>
            <p style="margin:.4rem 0 0;color:var(--mist);">
                Ao concluir este checklist, o SIGM registrará a devolução automática do responsável atual
                usando o KM informado e, na mesma operação, registrará sua nova saída.
            </p>
        </div>
    </div>
    <?php endif; ?>

    <form action="salvar_checklist.php" id="full-checklist" method="POST" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="veiculo_id" value="<?= htmlspecialchars($veiculo['id'], ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="tipo_operacao" value="<?= htmlspecialchars($tipo_checklist, ENT_QUOTES, 'UTF-8') ?>">

        <!-- META -->
        <div class="card">
            <div class="card-header-bar">
                <span class="section-label"><i class="bi bi-info-circle"></i> Dados do Registro</span>
            </div>
            <div class="card-body">
                <div class="meta-grid">
                    <div class="field-group" style="grid-column:span 1;">
                        <label>Funcionário responsável</label>
                        <input type="text" value="<?= htmlspecialchars($nome_exibicao) ?>" readonly>
                    </div>
                    <div class="field-group">
                        <label>Placa</label>
                        <input type="text" value="<?= htmlspecialchars($veiculo['placa']) ?>" readonly>
                    </div>
                    <div class="field-group">
                        <label style="color:rgba(217,79,79,0.8);">KM <?= $is_baixa ? 'de Devolução' : 'Atual' ?> *</label>
                        <input type="number" name="km_registro" class="km-field" value="<?= $veiculo['km_atual'] ?>" required>
                    </div>
                </div>
            </div>
        </div>

        <!-- CHECKLIST -->
        <div class="card">
            <div class="card-header-bar">
                <span class="section-label <?= $is_baixa ? 'danger' : '' ?>">
                    <i class="bi bi-clipboard-check"></i> Itens de Inspeção
                </span>
                <span style="font-size:0.65rem;color:var(--mist);">
                    <span style="color:#6FD4A0;font-weight:700;">C</span> = Conforme &nbsp;·&nbsp;
                    <span style="color:#F4A0A0;font-weight:700;">NC</span> = Não Conforme
                </span>
            </div>
            <table class="checklist-table">
                <thead>
                    <tr>
                        <th>Item de Inspeção</th>
                        <th class="center">C (OK)</th>
                        <th class="center">NC (Ruim)</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $itens = [
                    1=>"Bandeirola e Giroled", 2=>"Freios (Serviço e Estacionamento)",
                    3=>"Limpador e Palhetas", 4=>"Luzes (Faróis, Setas, Ré)",
                    5=>"Pneus e Estepe", 6=>"Óleo e Arrefecimento",
                    7=>"Retrovisores e Vidros", 8=>"Cintos de Segurança",
                    9=>"Extintor e Kit Socorro", 10=>"Limpeza Geral",
                    11=>"Documentação", 12=>"Nível de Combustível",
                    13=>"Ar Condicionado", 14=>"Macaco e Triângulo",
                    15=>"Avarias na Lataria", 16=>"Alarme de Ré"
                ];
                foreach($itens as $num => $texto):
                    $vp = $respostas_anteriores[$num] ?? 'Sim';
                ?>
                <tr>
                    <td class="td-item">
                        <span class="item-num"><?= $num ?>.</span><?= htmlspecialchars($texto) ?>
                    </td>
                    <td class="td-radio">
                        <div class="radios-wrap">
                            <input type="radio" class="radio-ok" name="item_<?= $num ?>" id="ok_<?= $num ?>" value="Sim" <?= $vp=='Sim'?'checked':'' ?>>
                            <label for="ok_<?= $num ?>"><i class="bi bi-check-lg"></i></label>
                        </div>
                    </td>
                    <td class="td-radio">
                        <div class="radios-wrap">
                            <input type="radio" class="radio-nc" name="item_<?= $num ?>" id="nc_<?= $num ?>" value="Não" <?= $vp=='Não'?'checked':'' ?>>
                            <label for="nc_<?= $num ?>"><i class="bi bi-x-lg"></i></label>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- FOTOS -->
        <div class="card">
            <div class="card-header-bar">
                <span class="section-label"><i class="bi bi-camera"></i> Fotos do Registro</span>
            </div>
            <div class="card-body">
                <div class="foto-grid">
                <?php
                $fotos_labels = ['frontal'=>'Frente','motorista'=>'Lado Motorista','traseira'=>'Trás','passageiro'=>'Lado Passageiro','odometro'=>'Odômetro'];
                foreach($fotos_labels as $key => $label):
                    $path_saida = $dados_saida['foto_'.$key] ?? null;
                ?>
                <div class="foto-slot">
                    <label><?= $label ?></label>
                    <?php if($tipo_checklist == 'baixa' && $path_saida): ?>
                    <div class="foto-referencia">
                        <div class="ref-label">Foto na saída</div>
                        <img src="<?= htmlspecialchars($path_saida) ?>" alt="Saída" onclick="window.open(this.src)">
                    </div>
                    <?php endif; ?>
                    <div class="foto-upload-area" id="area_<?= $key ?>">
                        <input type="file" name="foto_<?= $key ?>" accept="image/*" capture="environment" onchange="handleFoto(this, '<?= $key ?>')">
                        <div class="upload-spinner" id="spin_<?= $key ?>"><i class="bi bi-arrow-repeat"></i> Enviando...</div>
                        <img class="foto-preview" id="preview_<?= $key ?>" alt="">
                    </div>
                </div>
                <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- OBSERVAÇÕES -->
        <div class="card">
            <div class="card-header-bar"><span class="section-label"><i class="bi bi-chat-text"></i> Observações Gerais</span></div>
            <div class="card-body">
                <div class="field-group">
                    <label>Relate avarias, ajustes ou qualquer anormalidade</label>
                    <textarea name="observacoes" rows="4" placeholder="Descreva aqui..."><?= ($is_baixa && isset($dados_saida['observacoes'])) ? "Obs. Saída: ".$dados_saida['observacoes'] : "" ?></textarea>
                </div>
            </div>
        </div>

        <!-- SUBMIT -->
        <div class="submit-bar no-print">
            <button type="submit" name="finalizar_checklist" class="btn-submit <?= $is_baixa ? 'btn-submit-low' : 'btn-submit-ok' ?>">
                <i class="bi bi-check2-circle"></i> Finalizar <?= htmlspecialchars($titulo_acao) ?>
            </button>
            <button type="button" class="btn-cancel" onclick="cancelarChecklist()">Cancelar</button>
        </div>
    </form>

    <div style="text-align:center;padding:1.5rem 0 0.5rem;font-size:0.65rem;color:rgba(136,153,170,0.3);letter-spacing:0.1em;" class="no-print">
        &copy; 2026 SIGM v2.0 · Plus Mineral S.A.
    </div>
</div>

<script>
function cancelarChecklist() {
    if(confirm("Deseja realmente cancelar? Dados e fotos serão perdidos.")) window.location.href = "frota.php";
}

async function compressImage(file) {
    return new Promise((resolve, reject) => {
        let img = new Image();
        const url = URL.createObjectURL(file);
        img.onload = () => {
            const MAX = 1200; let w = img.width, h = img.height;
            if(w > MAX || h > MAX) { if(w > h) { h *= MAX/w; w = MAX; } else { w *= MAX/h; h = MAX; } }
            const c = document.createElement('canvas'); c.width = w; c.height = h;
            c.getContext('2d',{alpha:false}).drawImage(img,0,0,w,h);
            c.toBlob(blob => { URL.revokeObjectURL(url); resolve(new File([blob], file.name, {type:'image/jpeg'})); }, 'image/jpeg', 0.7);
        };
        img.onerror = () => { URL.revokeObjectURL(url); reject(); };
        img.src = url;
    });
}

async function handleFoto(input, key) {
    if(!input.files || !input.files[0]) return;
    const area = document.getElementById('area_' + key);
    const spin = document.getElementById('spin_' + key);
    const preview = document.getElementById('preview_' + key);
    area.classList.remove('uploaded');
    input.disabled = true; spin.style.display = 'block';
    setTimeout(async () => {
        try {
            const compressed = await compressImage(input.files[0]);
            preview.src = URL.createObjectURL(compressed);
            preview.style.display = 'block';
            const fd = new FormData();
            fd.append('foto', compressed); fd.append('campo', input.name);
            const xhr = new XMLHttpRequest();
            xhr.open('POST', 'upload_foto.php');
            xhr.onload = () => {
                input.disabled = false; spin.style.display = 'none';
                console.log('Status:', xhr.status, 'Resposta:', xhr.responseText);
                try {
                    const res = JSON.parse(xhr.responseText);
                    if(res.success) {
                        let hidden = document.querySelector(`input[name="${input.name}_path"]`);
                        if(!hidden) { hidden = document.createElement('input'); hidden.type = 'hidden'; hidden.name = input.name + '_path'; document.getElementById('full-checklist').appendChild(hidden); }
                        hidden.value = res.path;
                        area.classList.add('uploaded');
                    } else {
                        alert('Erro no upload: ' + (res.error || res.message || JSON.stringify(res)));
                    }
                } catch(e) {
                    console.error('Resposta inválida do servidor:', xhr.responseText);
                    alert('Erro ao processar resposta. Resposta: ' + xhr.responseText.substring(0, 200));
                }
            };
            xhr.onerror = () => {
                input.disabled = false; spin.style.display = 'none';
                alert('Erro de rede ao enviar foto.');
            };
            xhr.send(fd);
        } catch(err) { input.disabled = false; spin.style.display = 'none'; alert('Erro ao processar imagem.'); }
    }, 300);
}
</script>
</body>
</html>