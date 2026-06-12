<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

$id_logado = $_SESSION['usuario_id'] ?? null;
if (!$id_logado) { die("Sessão inválida."); }

$sql_user = "SELECT matricula, nome_completo, setor FROM usuarios WHERE id = ?";
$stmt = $conn->prepare($sql_user);
$stmt->bind_param("i", $id_logado);
$stmt->execute();
$usuario = $stmt->get_result()->fetch_assoc();
if (!$usuario) { die("Usuário não encontrado."); }

$matricula  = $usuario['matricula'];
$msg_type   = '';
$msg_text   = '';

/* ============================================================
   PROCESSAMENTO DO FORMULÁRIO
   ============================================================ */
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['registrar_ss'])) {

    $setor      = $_POST['setor']      ?? '';
    $equipamento = $_POST['equipamento'] ?? '';
    $descricao  = $_POST['descricao']  ?? '';
    $observacoes = $_POST['observacoes'] ?? '';
    $prioridade = $_POST['prioridade'] ?? 'Média';

    /* --- Número de controle sequencial anual --- */
    $ano = date('Y');
    $res = $conn->query("SELECT COUNT(id) as total FROM manutencao_solicitacoes WHERE YEAR(data_solicitacao) = $ano");
    $sequencial     = str_pad(($res->fetch_assoc()['total'] ?? 0) + 1, 3, '0', STR_PAD_LEFT);
    $numero_controle = "SS-{$ano}-{$sequencial}";

    /* --- Upload de arquivo --- */
    $caminho_anexo = null; // default: sem anexo
    if (!empty($_FILES['anexo']['name'])) {
        $ext_permitidas = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'mp4', 'mov'];
        $ext = strtolower(pathinfo($_FILES['anexo']['name'], PATHINFO_EXTENSION));

        if (!in_array($ext, $ext_permitidas)) {
            $msg_type = 'error';
            $msg_text = 'Tipo de arquivo não permitido. Use imagens, PDF ou vídeo.';
        } elseif ($_FILES['anexo']['size'] > 20 * 1024 * 1024) {
            $msg_type = 'error';
            $msg_text = 'Arquivo muito grande. Limite: 20 MB.';
        } else {
            $dir_upload = __DIR__ . '/../uploads/manutencao/';
            if (!is_dir($dir_upload)) mkdir($dir_upload, 0755, true);
            $nome_arquivo = $numero_controle . '_' . time() . '.' . $ext;
            $destino = $dir_upload . $nome_arquivo;
            if (move_uploaded_file($_FILES['anexo']['tmp_name'], $destino)) {
                $caminho_anexo = 'uploads/manutencao/' . $nome_arquivo;
            }
        }
    }

    /* --- Inserção principal --- */
    if ($msg_type !== 'error') {
        /*
         * SQL DE INSERÇÃO — inclui o campo `anexo_path` para armazenar
         * o caminho relativo do arquivo enviado.
         *
         * ALTER TABLE manutencao_solicitacoes
         *   ADD COLUMN anexo_path VARCHAR(255) NULL AFTER descricao_defeito;
         */
        $sql_ins = "INSERT INTO manutencao_solicitacoes
                        (numero_controle, matricula_solicitante, setor,
                         equipamento, descricao_defeito, observacoes, anexo_path, prioridade, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Pendente')";

        $stmt_ins = $conn->prepare($sql_ins);
        $stmt_ins->bind_param("ssssssss",
            $numero_controle, $matricula, $setor,
            $equipamento, $descricao, $observacoes, $caminho_anexo, $prioridade
        );

        if ($stmt_ins->execute()) {
            $ss_id    = $conn->insert_id;
            $msg_type = 'success';
            $msg_text = "Solicitação enviada com sucesso! Nº de controle: <strong>{$numero_controle}</strong>";

            /*
             * SQL DE ATUALIZAÇÃO DE STATUS — usado quando a manutenção
             * atualiza o andamento da SS (ex: via painel de gestão).
             *
             * UPDATE manutencao_solicitacoes
             *    SET status           = :novo_status,       -- 'Em Andamento' | 'Concluída' | 'Cancelada'
             *        tecnico_responsavel = :matricula_tec,
             *        data_atendimento = NOW(),
             *        observacao_tecnica = :obs
             *  WHERE id = :id_ss;
             *
             * Exemplo PHP:
             *   $sql_upd = "UPDATE manutencao_solicitacoes
             *                  SET status = ?, tecnico_responsavel = ?,
             *                      data_atendimento = NOW(), observacao_tecnica = ?
             *                WHERE id = ?";
             *   $stmt_upd = $conn->prepare($sql_upd);
             *   $stmt_upd->bind_param("sssi", $status, $tecnico, $obs, $ss_id);
             *   $stmt_upd->execute();
             */
        } else {
            $msg_type = 'error';
            $msg_text = 'Erro ao gravar: ' . $conn->error;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Solicitação de Serviço | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --ore:         #C8A96E;
            --ore-dk:      #A07840;
            --ore-lt:      rgba(200,169,110,0.12);
            --ink:         #0D1117;
            --slate:       #1A2233;
            --steel:       #263248;
            --steel-lt:    #2e3d56;
            --mist:        #8899AA;
            --cloud:       #CDD5E0;
            --white:       #F0F4F8;
            --border:      rgba(200,169,110,0.15);
            --border-soft: rgba(255,255,255,0.05);
            --success-bg:  rgba(78,158,110,0.10);
            --danger-bg:   rgba(217,79,79,0.10);
        }

        html { scroll-behavior: smooth; }
        body { font-family: 'Barlow', sans-serif; background-color: var(--ink); color: var(--cloud); min-height: 100vh; }
        body::before {
            content: ''; position: fixed; inset: 0;
            background-image:
                repeating-linear-gradient(0deg, transparent, transparent 59px, rgba(255,255,255,0.018) 59px, rgba(255,255,255,0.018) 60px),
                repeating-linear-gradient(90deg, transparent, transparent 59px, rgba(255,255,255,0.018) 59px, rgba(255,255,255,0.018) 60px);
            pointer-events: none; z-index: 0;
        }

        /* TOPBAR */
        .topbar {
            position: sticky; top: 0; z-index: 100;
            background: var(--slate); border-bottom: 1px solid var(--border);
            padding: 0 2rem; height: 60px;
            display: flex; align-items: center; justify-content: space-between;
        }
        .topbar-brand { display: flex; align-items: center; gap: 0.75rem; }
        .topbar-brand .sigm { font-family: 'Barlow Condensed', sans-serif; font-size: 1.6rem; font-weight: 700; color: var(--ore); }
        .topbar-brand .divider-v { width: 1px; height: 24px; background: var(--border); }
        .topbar-brand .module-name { font-family: 'Barlow Condensed', sans-serif; font-size: 0.8rem; font-weight: 600; letter-spacing: 0.18em; text-transform: uppercase; color: var(--mist); }
        .topbar-nav { display: flex; align-items: center; gap: 0.5rem; }
        .btn-nav {
            display: inline-flex; align-items: center; gap: 0.4rem;
            padding: 0.4rem 0.9rem;
            font-family: 'Barlow Condensed', sans-serif; font-size: 0.82rem; font-weight: 600;
            letter-spacing: 0.1em; text-transform: uppercase; text-decoration: none;
            border-radius: 4px; border: 1px solid transparent; transition: all 0.2s; cursor: pointer; background: transparent;
        }
        .btn-nav-ghost { color: var(--mist); border-color: var(--border-soft); }
        .btn-nav-ghost:hover { color: var(--white); border-color: var(--border); background: rgba(255,255,255,0.04); }
        .btn-nav-ore { color: var(--ink); background: var(--ore); border-color: var(--ore); font-size: 1rem; padding: 0.85rem; width: 100%; justify-content: center; border-radius: 4px; }
        .btn-nav-ore:hover { background: var(--ore-dk); color: var(--ink); }

        /* MAIN */
        .main { position: relative; z-index: 1; padding: 2rem; max-width: 680px; margin: 0 auto; }

        /* PAGE HEADER */
        .page-header { margin-bottom: 2rem; padding-bottom: 1.5rem; border-bottom: 1px solid var(--border); animation: fadeUp 0.5s ease both; }
        .page-header h1 { font-family: 'Barlow Condensed', sans-serif; font-size: 2rem; font-weight: 700; color: var(--white); letter-spacing: -0.01em; line-height: 1; }
        .page-header p { font-size: 0.82rem; color: var(--mist); margin-top: 0.35rem; }
        .ore-rule { width: 36px; height: 2px; background: var(--ore); margin: 0.6rem 0; }

        /* ALERT */
        .form-alert {
            border-radius: 4px; padding: 0.75rem 1rem; font-size: 0.88rem; margin-bottom: 1.5rem;
            display: flex; align-items: flex-start; gap: 0.6rem; animation: fadeUp 0.4s ease both;
            line-height: 1.5;
        }
        .form-alert i { flex-shrink: 0; margin-top: 0.1rem; }
        .form-alert.success { background: var(--success-bg); border: 1px solid rgba(78,158,110,0.3); color: #7ecf9a; }
        .form-alert.error   { background: var(--danger-bg);  border: 1px solid rgba(217,79,79,0.3);  color: #f09090; }
        .form-alert strong  { color: var(--white); }

        /* PANEL */
        .panel { background: var(--slate); border: 1px solid var(--border); border-radius: 6px; overflow: hidden; margin-bottom: 1.25rem; animation: fadeUp 0.5s ease both; }
        .panel-header {
            padding: 0.85rem 1.25rem; border-bottom: 1px solid var(--border-soft);
            font-family: 'Barlow Condensed', sans-serif; font-size: 0.78rem; font-weight: 600;
            letter-spacing: 0.18em; text-transform: uppercase; color: var(--mist);
            display: flex; align-items: center; gap: 0.5rem;
        }
        .panel-body { padding: 1.5rem; display: flex; flex-direction: column; gap: 1.1rem; }

        /* USER BANNER */
        .user-banner {
            background: var(--steel); border: 1px solid var(--border-soft);
            border-left: 3px solid var(--ore); border-radius: 4px;
            padding: 0.85rem 1.1rem;
            display: flex; align-items: center; justify-content: space-between; gap: 1rem;
            margin-bottom: 1.25rem; animation: fadeUp 0.5s 0.04s ease both;
        }
        .user-banner-name { font-weight: 600; color: var(--white); font-size: 0.95rem; }
        .user-banner-mat  { font-size: 0.72rem; color: var(--mist); margin-top: 0.15rem; letter-spacing: 0.06em; }
        .user-banner-right { text-align: right; }
        .user-banner-badge {
            font-family: 'Barlow Condensed', sans-serif; font-size: 0.78rem; font-weight: 700;
            letter-spacing: 0.1em; text-transform: uppercase;
            background: var(--ore-lt); border: 1px solid var(--border);
            color: var(--ore); padding: 0.2rem 0.65rem; border-radius: 3px;
        }

        /* FORM FIELDS */
        .field { display: flex; flex-direction: column; gap: 0.4rem; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }

        label {
            font-size: 0.7rem; font-weight: 600; letter-spacing: 0.12em;
            text-transform: uppercase; color: var(--mist);
        }
        .input-wrap {
            display: flex; align-items: center;
            background: var(--steel); border: 1px solid var(--border);
            border-radius: 4px; overflow: hidden; transition: border-color 0.2s;
        }
        .input-wrap:focus-within { border-color: var(--ore); background: rgba(200,169,110,0.04); }
        .input-icon { padding: 0 0.75rem; color: var(--mist); font-size: 0.9rem; flex-shrink: 0; }
        .input-wrap input,
        .input-wrap select,
        .input-wrap textarea {
            flex: 1; background: transparent; border: none; outline: none;
            padding: 0.65rem 0.75rem 0.65rem 0;
            font-family: 'Barlow', sans-serif; font-size: 0.9rem; color: var(--white);
            -webkit-appearance: none;
        }
        .input-wrap textarea { resize: vertical; min-height: 100px; line-height: 1.5; padding-top: 0.65rem; }
        .input-wrap input::placeholder,
        .input-wrap textarea::placeholder { color: rgba(136,153,170,0.45); }
        .input-wrap select option { background: var(--slate); color: var(--white); }

        /* PRIORITY SELECT COLORS */
        .input-wrap select[name="prioridade"] { font-weight: 600; }

        /* UPLOAD ZONE */
        .upload-zone {
            border: 2px dashed var(--border);
            border-radius: 4px;
            background: var(--steel);
            padding: 1.5rem 1rem;
            text-align: center;
            cursor: pointer;
            transition: border-color 0.2s, background 0.2s;
            position: relative;
        }
        .upload-zone:hover,
        .upload-zone.dragover {
            border-color: var(--ore);
            background: var(--ore-lt);
        }
        .upload-zone input[type="file"] {
            position: absolute; inset: 0; opacity: 0; cursor: pointer; width: 100%; height: 100%;
        }
        .upload-icon { font-size: 1.75rem; color: var(--mist); margin-bottom: 0.4rem; display: block; transition: color 0.2s; }
        .upload-zone:hover .upload-icon { color: var(--ore); }
        .upload-title { font-family: 'Barlow Condensed', sans-serif; font-size: 0.9rem; font-weight: 600; letter-spacing: 0.08em; color: var(--cloud); }
        .upload-sub { font-size: 0.72rem; color: var(--mist); margin-top: 0.25rem; }
        .upload-types { display: flex; gap: 0.4rem; justify-content: center; flex-wrap: wrap; margin-top: 0.6rem; }
        .upload-type-tag {
            font-size: 0.65rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase;
            background: var(--steel-lt, #2e3d56); border: 1px solid var(--border-soft);
            color: var(--mist); padding: 0.15rem 0.5rem; border-radius: 3px;
        }

        /* PREVIEW */
        #previewArea {
            display: none; margin-top: 0.75rem;
            background: var(--steel); border: 1px solid var(--border-soft);
            border-radius: 4px; padding: 0.75rem 1rem;
            display: none; align-items: center; gap: 0.75rem;
        }
        #previewArea.visible { display: flex; }
        #previewThumb { width: 48px; height: 48px; object-fit: cover; border-radius: 3px; border: 1px solid var(--border-soft); display: none; }
        #previewIcon { font-size: 2rem; color: var(--mist); display: none; }
        #previewName { font-size: 0.85rem; font-weight: 600; color: var(--white); flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        #previewSize { font-size: 0.72rem; color: var(--mist); }
        #btnRemoveFile { background: transparent; border: none; color: var(--mist); cursor: pointer; font-size: 1rem; transition: color 0.15s; }
        #btnRemoveFile:hover { color: #f09090; }

        /* PRIORIDADE PILL */
        .priority-badge {
            display: inline-flex; align-items: center; gap: 0.3rem;
            font-family: 'Barlow Condensed', sans-serif; font-size: 0.72rem;
            font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase;
            padding: 0.2rem 0.6rem; border-radius: 20px;
        }
        .p-baixa   { background: rgba(78,158,110,0.1);  border: 1px solid rgba(78,158,110,0.3);  color: #7ecf9a; }
        .p-media   { background: rgba(200,145,62,0.1);  border: 1px solid rgba(200,145,62,0.3);  color: #dba96a; }
        .p-alta    { background: rgba(217,79,79,0.1);   border: 1px solid rgba(217,79,79,0.3);   color: #f09090; }
        .p-urgente { background: rgba(217,79,79,0.18);  border: 1px solid rgba(217,79,79,0.5);   color: #ff6060; box-shadow: 0 0 8px rgba(217,79,79,0.2); }

        /* SUBMIT */
        .submit-section { margin-top: 0.25rem; animation: fadeUp 0.5s 0.15s ease both; }

        /* ANIMATIONS */
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(10px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        @media (max-width: 560px) {
            .main { padding: 1rem; }
            .topbar { padding: 0 1rem; }
            .topbar-nav .btn-nav span { display: none; }
            .grid-2 { grid-template-columns: 1fr; }
            .user-banner { flex-direction: column; align-items: flex-start; }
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
        <span class="module-name">Manutenção</span>
    </div>
    <nav class="topbar-nav">
        <a href="../dashboard.php" class="btn-nav btn-nav-ghost">
            <i class="bi bi-house-door"></i> <span>Início</span>
        </a>
    </nav>
</header>

<!-- MAIN -->
<main class="main">

    <!-- PAGE HEADER -->
    <div class="page-header">
        <p style="font-size:0.72rem;letter-spacing:0.18em;text-transform:uppercase;color:var(--mist)">Plus Mineral · Manutenção</p>
        <div class="ore-rule"></div>
        <h1>Ordem de Serviço</h1>
        <p>Solicitação de serviço para a equipe de manutenção</p>
    </div>

    <!-- USER BANNER -->
    <div class="user-banner">
        <div>
            <div class="user-banner-name"><?= mb_strtoupper(htmlspecialchars($usuario['nome_completo'])) ?></div>
            <div class="user-banner-mat">Mat. <?= htmlspecialchars($usuario['matricula']) ?> · <?= htmlspecialchars($usuario['setor'] ?? '—') ?></div>
        </div>
        <div class="user-banner-right">
            <span class="user-banner-badge"><i class="bi bi-person-badge" style="margin-right:0.3rem"></i>Solicitante</span>
        </div>
    </div>

    <!-- ALERT -->
    <?php if ($msg_text): ?>
    <div class="form-alert <?= $msg_type ?>">
        <i class="bi bi-<?= $msg_type === 'success' ? 'check-circle' : 'exclamation-triangle' ?>"></i>
        <span><?= $msg_text ?></span>
    </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" id="formSS">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
        <input type="hidden" name="registrar_ss" value="1">

        <!-- PAINEL 1: LOCALIZAÇÃO -->
        <div class="panel">
            <div class="panel-header">
                <i class="bi bi-geo-alt"></i> Localização e Prioridade
            </div>
            <div class="panel-body">
                <div class="grid-2">
                    <div class="field">
                        <label>Setor / Área</label>
                        <div class="input-wrap">
                            <span class="input-icon"><i class="bi bi-building"></i></span>
                            <input type="text" name="setor" placeholder="Ex: Mina, Usina, Oficina..." required>
                        </div>
                    </div>
                    <div class="field">
                        <label>Prioridade</label>
                        <div class="input-wrap">
                            <span class="input-icon"><i class="bi bi-flag-fill"></i></span>
                            <select name="prioridade" id="selectPrioridade" onchange="updatePriorityBadge(this.value)">
                                <option value="Baixa">Baixa</option>
                                <option value="Média" selected>Média</option>
                                <option value="Alta">Alta</option>
                                <option value="Urgente">Urgente</option>
                            </select>
                        </div>
                    </div>
                </div>
                <!-- Badge de prioridade visual -->
                <div style="display:flex;align-items:center;gap:0.5rem">
                    <span style="font-size:0.7rem;color:var(--mist);letter-spacing:0.08em;text-transform:uppercase">Nível selecionado:</span>
                    <span class="priority-badge p-media" id="priorityBadge">
                        <i class="bi bi-dash-circle"></i> Média
                    </span>
                </div>
            </div>
        </div>

        <!-- PAINEL 2: EQUIPAMENTO -->
        <div class="panel">
            <div class="panel-header">
                <i class="bi bi-gear-wide-connected"></i> Equipamento e Descrição
            </div>
            <div class="panel-body">
                <div class="field">
                    <label>Equipamento / TAG</label>
                    <div class="input-wrap">
                        <span class="input-icon"><i class="bi bi-tools"></i></span>
                        <input type="text" name="equipamento" placeholder="Ex: Caminhão-01, Britador-A, BP-02..." required>
                    </div>
                </div>
                <div class="field">
                    <label>Descrição do Defeito</label>
                    <div class="input-wrap" style="align-items:flex-start">
                        <span class="input-icon" style="padding-top:0.7rem"><i class="bi bi-chat-left-text"></i></span>
                        <textarea name="descricao" placeholder="Descreva detalhadamente o problema observado: sintomas, quando começou, frequência..." required></textarea>
                    </div>
                </div>
            </div>
        </div>

        <!-- PAINEL 3: OBSERVAÇÕES -->
        <div class="panel">
            <div class="panel-header">
                <i class="bi bi-file-text"></i> Observações
                <span style="margin-left:auto;font-size:0.68rem;color:var(--mist);font-weight:400;letter-spacing:0">opcional</span>
            </div>
            <div class="panel-body">
                <div class="field">
                    <label>Informações complementares</label>
                    <div class="input-wrap" style="align-items:flex-start">
                        <span class="input-icon" style="padding-top:0.7rem"><i class="bi bi-chat-left-dots"></i></span>
                        <textarea name="observacoes" placeholder="Observações adicionais sobre a solicitação, histórico, tentativas anteriores, etc." style="min-height:80px;"></textarea>
                    </div>
                </div>
            </div>
        </div>

        <!-- PAINEL 4: ANEXO -->
        <div class="panel">
            <div class="panel-header">
                <i class="bi bi-paperclip"></i> Evidência / Anexo
                <span style="margin-left:auto;font-size:0.68rem;color:var(--mist);font-weight:400;letter-spacing:0">opcional</span>
            </div>
            <div class="panel-body">
                <div class="field">
                    <label>Foto, vídeo ou documento do problema</label>

                    <div class="upload-zone" id="uploadZone">
                        <input type="file" name="anexo" id="inputAnexo"
                               accept="image/*,video/*,.pdf"
                               onchange="handleFileSelect(this)">
                        <i class="bi bi-cloud-arrow-up upload-icon"></i>
                        <div class="upload-title">Arraste o arquivo ou clique para selecionar</div>
                        <div class="upload-sub">Limite: 20 MB</div>
                        <div class="upload-types">
                            <span class="upload-type-tag">JPG</span>
                            <span class="upload-type-tag">PNG</span>
                            <span class="upload-type-tag">GIF</span>
                            <span class="upload-type-tag">WEBP</span>
                            <span class="upload-type-tag">PDF</span>
                            <span class="upload-type-tag">MP4</span>
                            <span class="upload-type-tag">MOV</span>
                        </div>
                    </div>

                    <!-- Preview do arquivo selecionado -->
                    <div id="previewArea">
                        <img id="previewThumb" src="" alt="preview">
                        <i class="bi bi-file-earmark-fill" id="previewIcon"></i>
                        <div style="flex:1;overflow:hidden">
                            <div id="previewName"></div>
                            <div id="previewSize"></div>
                        </div>
                        <button type="button" id="btnRemoveFile" onclick="removeFile()" title="Remover">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                </div>

                <div style="font-size:0.75rem;color:var(--mist);display:flex;align-items:flex-start;gap:0.4rem">
                    <i class="bi bi-info-circle" style="color:var(--ore);flex-shrink:0;margin-top:0.1rem"></i>
                    Enviar uma foto ou vídeo ajuda a equipe de manutenção a priorizar e preparar o atendimento com mais agilidade.
                </div>
            </div>
        </div>

        <!-- SUBMIT -->
        <div class="submit-section">
            <button type="submit" class="btn-nav btn-nav-ore">
                <i class="bi bi-send-check"></i> Enviar Solicitação
            </button>
        </div>

    </form>
</main>

<script>
/* ---- PRIORIDADE BADGE ---- */
const priorityConfig = {
    'Baixa':   { cls: 'p-baixa',   icon: 'bi-arrow-down-circle',  label: 'Baixa'   },
    'Média':   { cls: 'p-media',   icon: 'bi-dash-circle',        label: 'Média'   },
    'Alta':    { cls: 'p-alta',    icon: 'bi-arrow-up-circle',    label: 'Alta'    },
    'Urgente': { cls: 'p-urgente', icon: 'bi-exclamation-circle', label: 'URGENTE' },
};

function updatePriorityBadge(val) {
    const badge = document.getElementById('priorityBadge');
    const cfg   = priorityConfig[val] || priorityConfig['Média'];
    badge.className = 'priority-badge ' + cfg.cls;
    badge.innerHTML = `<i class="bi ${cfg.icon}"></i> ${cfg.label}`;
}

/* ---- UPLOAD / PREVIEW ---- */
function handleFileSelect(input) {
    const file = input.files[0];
    if (!file) return;

    const previewArea = document.getElementById('previewArea');
    const thumb       = document.getElementById('previewThumb');
    const icon        = document.getElementById('previewIcon');
    const nameEl      = document.getElementById('previewName');
    const sizeEl      = document.getElementById('previewSize');

    nameEl.textContent = file.name;
    sizeEl.textContent = formatBytes(file.size);
    previewArea.classList.add('visible');

    if (file.type.startsWith('image/')) {
        const reader = new FileReader();
        reader.onload = e => {
            thumb.src = e.target.result;
            thumb.style.display = 'block';
            icon.style.display  = 'none';
        };
        reader.readAsDataURL(file);
    } else {
        thumb.style.display = 'none';
        icon.className = 'bi ' + (file.type === 'application/pdf' ? 'bi-file-earmark-pdf' : 'bi-file-earmark-play') + ' fs-2';
        icon.style.display  = 'block';
        icon.style.color    = 'var(--ore)';
    }

    // Feedback visual na zona de upload
    document.getElementById('uploadZone').style.borderColor = 'var(--ore)';
    document.getElementById('uploadZone').style.background  = 'var(--ore-lt)';
}

function removeFile() {
    document.getElementById('inputAnexo').value    = '';
    document.getElementById('previewArea').classList.remove('visible');
    document.getElementById('previewThumb').style.display = 'none';
    document.getElementById('previewIcon').style.display  = 'none';
    document.getElementById('uploadZone').style.borderColor = '';
    document.getElementById('uploadZone').style.background  = '';
}

function formatBytes(b) {
    if (b < 1024)       return b + ' B';
    if (b < 1048576)    return (b / 1024).toFixed(1) + ' KB';
    return (b / 1048576).toFixed(1) + ' MB';
}

/* ---- DRAG AND DROP ---- */
const zone = document.getElementById('uploadZone');
zone.addEventListener('dragover',  e => { e.preventDefault(); zone.classList.add('dragover'); });
zone.addEventListener('dragleave', ()  => zone.classList.remove('dragover'));
zone.addEventListener('drop', e => {
    e.preventDefault();
    zone.classList.remove('dragover');
    const dt = e.dataTransfer;
    if (dt.files.length) {
        const input = document.getElementById('inputAnexo');
        // Transfere o arquivo para o input (compatível com FormData)
        const transfer = new DataTransfer();
        transfer.items.add(dt.files[0]);
        input.files = transfer.files;
        handleFileSelect(input);
    }
});
</script>
</body>
</html>