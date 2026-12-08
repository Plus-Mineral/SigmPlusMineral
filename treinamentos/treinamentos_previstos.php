<?php
require_once('../auth.php');
checkPageAccess($acesso_treinamentos);
require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/matriz_helpers.php');

garantirMatrizTreinamentos($conn);
$check_icone_col = $conn->query("SHOW COLUMNS FROM matriz_treinamentos_catalogo LIKE 'icone'");
if (!$check_icone_col) {
    error_log('Falha ao verificar a coluna de ícone do catálogo: ' . $conn->error);
    throw new RuntimeException('Não foi possível verificar os ícones dos treinamentos.');
}
if ($check_icone_col->num_rows === 0 && !$conn->query("ALTER TABLE matriz_treinamentos_catalogo ADD COLUMN icone VARCHAR(255) NULL AFTER categoria")) {
    error_log('Falha ao adicionar a coluna de ícone ao catálogo: ' . $conn->error);
    throw new RuntimeException('Não foi possível preparar os ícones dos treinamentos.');
}

$ges_id = isset($_GET['ges_id']) ? (int)$_GET['ges_id'] : 0;
$csrf = generateCsrfToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_catalogo') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        exit('Requisição inválida. Atualize a página e tente novamente.');
    }
    $catalogo_id = (int)($_POST['catalogo_id'] ?? 0);
    $codigo = trim($_POST['codigo_nr'] ?? '');
    $nome = trim($_POST['nome_treinamento'] ?? '');
    $categoria = in_array($_POST['categoria'] ?? '', ['SSO', 'SAUDE', 'AMBIENTAL', 'OPERACIONAL'], true) ? $_POST['categoria'] : 'SSO';
    $validade_anos = max(1, min(99, (int)($_POST['validade_anos'] ?? 1)));
    $programacao = trim($_POST['programacao'] ?? '');
    $meio_captacao = trim($_POST['meio_captacao'] ?? 'Plus Mineral');
    $objetivo = trim($_POST['objetivo'] ?? '');
    $carga_horaria = normalizarCargaHoraria(trim($_POST['carga_horaria'] ?? ''));
    if ($carga_horaria === null) {
        http_response_code(400);
        exit('Carga horária inválida. Use o formato HH:MM, por exemplo 02:00.');
    }
    $periodicidade = trim($_POST['periodicidade'] ?? '');
    $publico_alvo = trim($_POST['publico_alvo'] ?? '');

    if ($codigo !== '' && $nome !== '') {
        $icone = null;
        $arquivo_icone = $_FILES['icone_upload'] ?? null;
        $erro_upload = is_array($arquivo_icone)
            ? (int)($arquivo_icone['error'] ?? UPLOAD_ERR_NO_FILE)
            : UPLOAD_ERR_NO_FILE;

        if ($erro_upload !== UPLOAD_ERR_NO_FILE) {
            if ($erro_upload !== UPLOAD_ERR_OK || empty($arquivo_icone['tmp_name']) || !is_uploaded_file($arquivo_icone['tmp_name'])) {
                http_response_code(400);
                exit('Não foi possível validar o arquivo de ícone enviado.');
            }
            if ((int)($arquivo_icone['size'] ?? 0) > 5 * 1024 * 1024) {
                http_response_code(400);
                exit('O ícone deve ter no máximo 5 MB.');
            }

            $tipos_icone = [
                'image/png' => 'png',
                'image/jpeg' => 'jpg',
                'image/gif' => 'gif',
                'image/webp' => 'webp',
                'image/svg+xml' => 'svg',
            ];
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime_icone = $finfo->file($arquivo_icone['tmp_name']);
            if (!isset($tipos_icone[$mime_icone])) {
                http_response_code(400);
                exit('Formato de ícone inválido. Envie PNG, JPG, GIF, WEBP ou SVG.');
            }

            $icone = bin2hex(random_bytes(16)) . '.' . $tipos_icone[$mime_icone];
            $destino_icone = __DIR__ . '/../img/' . $icone;
            if (!move_uploaded_file($arquivo_icone['tmp_name'], $destino_icone)) {
                error_log('Falha ao armazenar ícone de treinamento.');
                throw new RuntimeException('Não foi possível armazenar o ícone do treinamento.');
            }
        }

        $stmt_catalogo = $catalogo_id > 0
            ? $conn->prepare("UPDATE matriz_treinamentos_catalogo SET codigo_nr=?, nome_treinamento=?, programacao=?, meio_captacao=?, objetivo=?, carga_horaria=?, periodicidade=?, publico_alvo=?, categoria=?, validade_anos=?, icone=COALESCE(?, icone) WHERE id=?")
            : $conn->prepare("INSERT INTO matriz_treinamentos_catalogo (codigo_nr, nome_treinamento, programacao, meio_captacao, objetivo, carga_horaria, periodicidade, publico_alvo, categoria, validade_anos, icone, ativo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
        if (!$stmt_catalogo) {
            if ($icone !== null && is_file($destino_icone)) {
                unlink($destino_icone);
            }
            error_log('Falha ao preparar salvamento do catálogo: ' . $conn->error);
            throw new RuntimeException('Não foi possível salvar o treinamento.');
        }
        if ($catalogo_id > 0) {
            $stmt_catalogo->bind_param('sssssssssisi', $codigo, $nome, $programacao, $meio_captacao, $objetivo, $carga_horaria, $periodicidade, $publico_alvo, $categoria, $validade_anos, $icone, $catalogo_id);
        } else {
            $stmt_catalogo->bind_param('sssssssssis', $codigo, $nome, $programacao, $meio_captacao, $objetivo, $carga_horaria, $periodicidade, $publico_alvo, $categoria, $validade_anos, $icone);
        }
        if ($stmt_catalogo->execute()) {
            sincronizarMatrizTreinamentos($conn);
        } else {
            $erro_catalogo = $stmt_catalogo->error;
            $stmt_catalogo->close();
            if ($icone !== null && is_file($destino_icone)) {
                unlink($destino_icone);
            }
            error_log('Falha ao salvar treinamento do catálogo: ' . $erro_catalogo);
            throw new RuntimeException('Não foi possível salvar o treinamento.');
        }
        $stmt_catalogo->close();
    }
    header('Location: treinamentos_previstos.php' . ($ges_id > 0 ? '?ges_id=' . $ges_id : ''));
    exit;
}

// Garantir tabela de vínculo
$conn->query("CREATE TABLE IF NOT EXISTS matriz_treinamentos_ges (
    id INT AUTO_INCREMENT PRIMARY KEY,
    catalogo_id INT NOT NULL,
    ges_id INT NOT NULL,
    obrigatorio TINYINT(1) DEFAULT 1,
    UNIQUE KEY uk_catalogo_ges (catalogo_id, ges_id),
    FOREIGN KEY (catalogo_id) REFERENCES matriz_treinamentos_catalogo(id) ON DELETE CASCADE,
    FOREIGN KEY (ges_id) REFERENCES setores_grupos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// Seed se vazio
$check_vinculo = $conn->query("SELECT COUNT(*) AS cnt FROM matriz_treinamentos_ges");
$row_vinculo = $check_vinculo->fetch_assoc();
if ((int)$row_vinculo['cnt'] === 0) {
    $common_ges = [1,2,6];
    $common_codigos = ['NR 01','NR 06','NR 22','APRD','Materiais Perigosos'];
    $common_nomes = ['IST/AIDS','Uso de Extintores','Plano de Visita','Bloqueio de Energia',
                     'Ergonomia','Aspectos e Impactos','Semana da Saúde','Primeiros Socorros',
                     'Simulado de Emergência','Ferramentas Eletroportáteis','Divulgação do PAE',
                     'Divulgação do PGF','Divulgação do PCMSO','Prevenção às Drogas'];
    foreach ($common_ges as $gid) {
        foreach ($common_codigos as $cod) {
            $conn->query("INSERT IGNORE INTO matriz_treinamentos_ges (catalogo_id, ges_id)
                SELECT id, $gid FROM matriz_treinamentos_catalogo WHERE codigo_nr = '$cod'");
        }
        foreach ($common_nomes as $nome) {
            $conn->query("INSERT IGNORE INTO matriz_treinamentos_ges (catalogo_id, ges_id)
                SELECT id, $gid FROM matriz_treinamentos_catalogo WHERE nome_treinamento LIKE '%$nome%'");
        }
    }
    $operacionais = [3,4,7,8];
    $op_codigos = ['NR 35','NR 34','NR 33','NR 11','PPR','PCA'];
    foreach ($operacionais as $gid) {
        foreach ($op_codigos as $cod) {
            $conn->query("INSERT IGNORE INTO matriz_treinamentos_ges (catalogo_id, ges_id)
                SELECT id, $gid FROM matriz_treinamentos_catalogo WHERE codigo_nr = '$cod'");
        }
    }
    $conn->query("INSERT IGNORE INTO matriz_treinamentos_ges (catalogo_id, ges_id)
        SELECT c.id, 8 FROM matriz_treinamentos_catalogo c WHERE c.codigo_nr = 'NR 10'");
    $conn->query("INSERT IGNORE INTO matriz_treinamentos_ges (catalogo_id, ges_id)
        SELECT c.id, 9 FROM matriz_treinamentos_catalogo c WHERE c.nome_treinamento LIKE '%Brigada de Incêndio%'");
}

// ── Salvar vínculos via modal ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_vinculos') {
    $ges_id_post = (int)($_POST['ges_id'] ?? 0);
    $selected = isset($_POST['catalogo_ids']) && is_array($_POST['catalogo_ids']) ? $_POST['catalogo_ids'] : [];
    $obrigatorio_ids = isset($_POST['obrigatorio']) && is_array($_POST['obrigatorio']) ? $_POST['obrigatorio'] : [];

    if ($ges_id_post > 0) {
        $conn->begin_transaction();
        $conn->query("DELETE FROM matriz_treinamentos_ges WHERE ges_id = $ges_id_post");
        $stmt_ins = $conn->prepare("INSERT INTO matriz_treinamentos_ges (catalogo_id, ges_id, obrigatorio) VALUES (?, ?, ?)");
        $stmt_validade = $conn->prepare("UPDATE matriz_treinamentos_catalogo SET validade_anos = ? WHERE id = ?");
        foreach (($_POST['validade_anos'] ?? []) as $cid_raw => $anos_raw) {
            $cid_validade = (int)$cid_raw;
            $validade = max(1, min(99, (int)$anos_raw));
            if ($cid_validade > 0) {
                $stmt_validade->bind_param('ii', $validade, $cid_validade);
                $stmt_validade->execute();
            }
        }
        foreach ($selected as $cid) {
            $cid = (int)$cid;
            $obrig = in_array($cid, $obrigatorio_ids) ? 1 : 0;
            $stmt_ins->bind_param('iii', $cid, $ges_id_post, $obrig);
            $stmt_ins->execute();
        }
        $stmt_ins->close();
        $stmt_validade->close();
        $conn->commit();
        sincronizarMatrizTreinamentos($conn);
    }
    $redirect = 'treinamentos_previstos.php' . ($ges_id_post > 0 ? "?ges_id=$ges_id_post" : '');
    header("Location: $redirect");
    exit;
}

// Carregar catálogo completo para o modal
$catalogo_all = $conn->query(
    "SELECT id, codigo_nr, nome_treinamento, categoria FROM matriz_treinamentos_catalogo WHERE ativo = 1 ORDER BY categoria, codigo_nr, nome_treinamento"
)->fetch_all(MYSQLI_ASSOC);

// Listar grupos
$grupos = $conn->query("SELECT * FROM setores_grupos WHERE ativo = 1 ORDER BY ges_numero");

$select_treinamentos = $ges_id > 0
    ? 'mtc.*, mtg.obrigatorio, mtg.ges_id'
    : 'mtc.*';
$sql = $ges_id > 0
    ? "SELECT $select_treinamentos
       FROM matriz_treinamentos_catalogo mtc
       INNER JOIN matriz_treinamentos_ges mtg ON mtg.catalogo_id = mtc.id"
    : "SELECT $select_treinamentos
       FROM matriz_treinamentos_catalogo mtc
       WHERE mtc.ativo = 1";
$params = [];
$types = '';
if ($ges_id > 0) {
    $sql .= " WHERE mtg.ges_id = ?";
    $params[] = $ges_id;
    $types .= 'i';
}
$sql .= " ORDER BY mtc.categoria, mtc.codigo_nr, mtc.nome_treinamento";

$stmt = $conn->prepare($sql);
if ($types) $stmt->bind_param($types, ...$params);
$stmt->execute();
$treinamentos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Colaboradores por GES
$colab_por_ges = [];
$r_ges = $conn->query("SELECT g.id AS ges_id, g.nome, g.ges_numero,
    COUNT(DISTINCT cg.colaborador_id) AS total
    FROM setores_grupos g
    LEFT JOIN colaborador_grupo cg ON cg.grupo_id = g.id
    WHERE g.ativo = 1
    GROUP BY g.id ORDER BY g.ges_numero");
while ($rg = $r_ges->fetch_assoc()) {
    $colab_por_ges[$rg['ges_id']] = $rg['total'];
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Treinamentos Previstos por GES | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        :root {
            --ore:#C8A96E; --ore-dk:#A07840; --ore-lt:rgba(200,169,110,0.12);
            --ink:#0D1117; --slate:#1A2233; --steel:#263248; --steel-lt:#2e3d56;
            --mist:#8899AA; --cloud:#CDD5E0; --white:#F0F4F8;
            --border:rgba(200,169,110,0.15);
            --success:#4CAF50; --success-bg:rgba(76,175,80,0.10);
        }
        html { scroll-behavior: smooth; }
        body { font-family:'Barlow',sans-serif; background:var(--ink); color:var(--cloud); min-height:100vh; }
        body::before {
            content:''; position:fixed; inset:0;
            background-image:repeating-linear-gradient(0deg,transparent,transparent 59px,rgba(255,255,255,0.018) 59px,rgba(255,255,255,0.018) 60px),repeating-linear-gradient(90deg,transparent,transparent 59px,rgba(255,255,255,0.018) 59px,rgba(255,255,255,0.018) 60px);
            pointer-events:none; z-index:0;
        }
        .topbar { position:sticky; top:0; z-index:100; background:var(--slate); border-bottom:1px solid var(--border); padding:0 1.5rem; height:56px; display:flex; align-items:center; justify-content:space-between; }
        .topbar-brand { display:flex; align-items:center; gap:0.6rem; text-decoration:none; }
        .topbar-brand .sigm { font-family:'Barlow Condensed',sans-serif; font-size:1.5rem; font-weight:700; color:var(--ore); }
        .topbar-brand .divider-v { width:1px; height:22px; background:var(--border); }
        .topbar-brand .module-name { font-family:'Barlow Condensed',sans-serif; font-size:0.72rem; font-weight:600; letter-spacing:0.16em; text-transform:uppercase; color:var(--mist); }
        .topbar-nav { display:flex; align-items:center; gap:0.4rem; }
        .btn-nav { display:inline-flex; align-items:center; gap:0.35rem; padding:0.35rem 0.8rem; font-family:'Barlow Condensed',sans-serif; font-size:0.8rem; font-weight:600; letter-spacing:0.09em; text-transform:uppercase; text-decoration:none; border-radius:4px; border:1px solid transparent; transition:all 0.2s; cursor:pointer; background:transparent; color:var(--cloud); }
        .btn-nav:hover { background:var(--ore-lt); border-color:var(--border); color:var(--ore); }
        .btn-nav.primary { background:var(--ore); color:var(--ink); border-color:var(--ore); }
        .btn-nav.primary:hover { background:var(--ore-dk); }
        .btn-nav.active { background:var(--ore-lt); border-color:var(--border); color:var(--ore); }

        .ges-tabs { display:flex; gap:0.5rem; padding:1rem 1.5rem; background:var(--slate); border-bottom:1px solid var(--border); overflow-x:auto; }
        .ges-tab { display:inline-flex; align-items:center; gap:0.4rem; padding:0.5rem 1rem; border-radius:6px; font-family:'Barlow Condensed',sans-serif; font-size:0.8rem; font-weight:600; letter-spacing:0.06em; text-transform:uppercase; text-decoration:none; color:var(--mist); border:1px solid transparent; transition:all 0.2s; white-space:nowrap; }
        .ges-tab:hover { background:var(--ore-lt); border-color:var(--border); color:var(--cloud); }
        .ges-tab.active { background:var(--ore); color:var(--ink); border-color:var(--ore); }
        .ges-tab .count { font-size:0.7rem; opacity:0.7; font-weight:400; }

        .cat-badge { display:inline-block; padding:0.15rem 0.45rem; border-radius:3px; font-family:'Barlow Condensed',sans-serif; font-size:0.68rem; font-weight:700; letter-spacing:0.06em; }
        .cat-SSO { background:rgba(200,169,110,0.15); color:var(--ore); }
        .cat-SAUDE { background:rgba(76,175,80,0.12); color:#4CAF50; }
        .cat-AMBIENTAL { background:rgba(91,155,213,0.12); color:#5B9BD5; }
        .cat-OPERACIONAL { background:rgba(224,168,79,0.12); color:#E0A84F; }

        .list-wrap { padding:1.5rem; position:relative; z-index:1; }
        .card-treino { background:var(--slate); border:1px solid var(--border); border-radius:8px; margin-bottom:0.75rem; display:flex; align-items:center; gap:1rem; padding:0.75rem 1rem; transition:all 0.2s; }
        .card-treino:hover { border-color:rgba(200,169,110,0.3); background:rgba(26,34,51,0.8); }
        .card-treino .icon-preview { width:42px; height:42px; flex:0 0 42px; display:flex; align-items:center; justify-content:center; border:1px solid var(--border); border-radius:8px; background:rgba(13,17,23,0.45); color:var(--mist); }
        .card-treino .icon-preview img { width:100%; height:100%; object-fit:contain; padding:4px; }
        .card-treino .code { font-family:'Barlow Condensed',sans-serif; font-weight:700; font-size:0.85rem; color:var(--ore); min-width:70px; }
        .card-treino .name { flex:1; font-size:0.88rem; color:var(--cloud); }
        .card-treino .name small { display:block; font-size:0.72rem; color:var(--mist); margin-top:0.15rem; }
        .card-treino .meta { text-align:right; font-size:0.72rem; color:var(--mist); white-space:nowrap; }
        .card-treino .meta .ch { font-family:'Barlow Condensed',sans-serif; font-weight:600; color:var(--cloud); }
        .card-treino .edit-course { flex-shrink:0; }

        .stats-bar { display:flex; gap:2rem; padding:0.75rem 1.5rem; background:rgba(0,0,0,0.15); border-bottom:1px solid var(--border); font-size:0.82rem; color:var(--mist); }
        .stats-bar strong { color:var(--cloud); font-weight:600; }

        .vazio { text-align:center; padding:4rem 2rem; color:var(--mist); }
        .vazio i { font-size:3rem; opacity:0.3; display:block; margin-bottom:1rem; }

        /* MODAL */
        .modal-backdrop {
            position:fixed; inset:0; background:rgba(13,17,23,0.85); backdrop-filter:blur(6px);
            display:none; align-items:center; justify-content:center; z-index:9999; opacity:0; transition:opacity 0.25s;
            padding:1rem; overflow-y:auto; overscroll-behavior:contain;
        }
        .modal-backdrop.show { display:flex; opacity:1; }
        .modal-box {
            background:var(--slate); border:1px solid var(--border); border-radius:12px;
            width:90%; max-width:960px; max-height:calc(100vh - 2rem); max-height:calc(100dvh - 2rem);
            min-height:0; overflow:hidden; display:flex; flex-direction:column;
            box-shadow:0 10px 30px rgba(0,0,0,0.5); transform:translateY(-20px); transition:transform 0.25s;
        }
        .modal-backdrop.show .modal-box { transform:translateY(0); }
        .modal-box > form { display:flex; flex:1 1 auto; flex-direction:column; min-height:0; overflow:hidden; }
        .modal-header {
            padding:1.2rem 1.6rem; border-bottom:1px solid var(--border);
            display:flex; align-items:center; justify-content:space-between; flex-shrink:0;
        }
        .modal-header h3 { font-family:'Barlow Condensed',sans-serif; font-size:1.2rem; font-weight:700; color:var(--ore); letter-spacing:0.05em; text-transform:uppercase; }
        .modal-close { background:none; border:none; color:var(--mist); font-size:1.8rem; cursor:pointer; line-height:1; transition:color 0.2s; }
        .modal-close:hover { color:var(--danger); }
        .modal-body { padding:1.2rem 1.6rem; min-height:0; overflow-y:auto; overflow-x:hidden; overscroll-behavior:contain; flex:1 1 auto; }
        .modal-footer {
            padding:1rem 1.6rem; border-top:1px solid var(--border);
            display:flex; align-items:center; justify-content:flex-end; gap:0.75rem; flex-shrink:0;
        }
        @media (max-height:700px) {
            .modal-backdrop { align-items:flex-start; }
        }
        @media (max-width:700px) {
            .modal-backdrop { padding:.5rem; }
            .modal-box { width:100%; max-height:calc(100vh - 1rem); max-height:calc(100dvh - 1rem); }
            .modal-header, .modal-body, .modal-footer { padding-left:1rem; padding-right:1rem; }
        }

        .vinculo-table { width:100%; border-collapse:collapse; font-size:0.85rem; }
        .vinculo-table th {
            padding:0.6rem 0.8rem; text-align:left;
            font-family:'Barlow Condensed',sans-serif; font-size:0.7rem; font-weight:700;
            letter-spacing:0.1em; text-transform:uppercase; color:var(--mist);
            border-bottom:1px solid var(--border); background:var(--steel); position:sticky; top:0;
        }
        .vinculo-table td { padding:0.5rem 0.8rem; border-bottom:1px solid rgba(255,255,255,0.04); vertical-align:middle; }
        .vinculo-table tr:hover td { background:rgba(200,169,110,0.04); }
        .vinculo-table .cat-label { font-size:0.68rem; font-weight:600; text-transform:uppercase; letter-spacing:0.06em; }
        .vinculo-table input[type="checkbox"] { width:18px; height:18px; cursor:pointer; accent-color:var(--ore); }
        .modal-select { background:var(--steel); color:var(--cloud); border:1px solid var(--border); border-radius:4px; padding:0.4rem 0.7rem; font-family:'Barlow',sans-serif; font-size:0.9rem; cursor:pointer; min-width:260px; }
        .modal-select:focus { outline:none; border-color:var(--ore); }
        .catalogo-modal-box { max-width:760px; }
        .catalogo-form-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:1rem; }
        .catalogo-field { display:flex; flex-direction:column; gap:.35rem; }
        .catalogo-field.full { grid-column:1 / -1; }
        .catalogo-field label { color:var(--mist); font:600 .7rem 'Barlow Condensed',sans-serif; letter-spacing:.12em; text-transform:uppercase; }
        .catalogo-field input, .catalogo-field select, .catalogo-field textarea { width:100%; padding:.65rem .75rem; color:var(--white); background:var(--steel); border:1px solid var(--border); border-radius:4px; font:400 .88rem 'Barlow',sans-serif; }
        .catalogo-field textarea { min-height:76px; resize:vertical; }
        .catalogo-field input:focus, .catalogo-field select:focus, .catalogo-field textarea:focus { outline:none; border-color:var(--ore); box-shadow:0 0 0 2px var(--ore-lt); }
        .icon-current { display:flex; align-items:center; gap:.6rem; color:var(--mist); font-size:.78rem; }
        .icon-current[hidden] { display:none; }
        .icon-current img { width:42px; height:42px; object-fit:contain; padding:3px; border:1px solid var(--border); border-radius:6px; background:var(--ink); }
        @media (max-width:700px) { .catalogo-form-grid { grid-template-columns:1fr; } .catalogo-field.full { grid-column:auto; } }
        @keyframes spin { from { transform:rotate(0deg); } to { transform:rotate(360deg); } }
        .animate-spin { display:inline-block; animation:spin 1.2s linear infinite; }
    </style>
</head>
<body>

<header class="topbar">
    <a href="index.php" class="topbar-brand">
        <span class="sigm">SIGM</span>
        <span class="divider-v"></span>
        <span class="module-name">Treinamentos Previstos · GES</span>
    </a>
    <nav class="topbar-nav">
        <a href="index.php" class="btn-nav"><i class="bi bi-speedometer2"></i> Dashboard</a>
        <a href="matriz.php" class="btn-nav"><i class="bi bi-table"></i> Matriz</a>
        <a href="matriz_individual.php" class="btn-nav"><i class="bi bi-person-badge"></i> Individual</a>
        <a href="cadastrar.php" class="btn-nav primary"><i class="bi bi-plus-lg"></i> Registrar</a>
        <button type="button" onclick="openCatalogoModal()" class="btn-nav"><i class="bi bi-plus-circle"></i> Novo curso</button>
        <button type="button" onclick="openModal()" class="btn-nav"><i class="bi bi-pencil-square"></i> Gerenciar Vínculos</button>
        <a href="../dashboard.php" class="btn-nav"><i class="bi bi-house"></i></a>
    </nav>
</header>

<div class="ges-tabs" style="position:sticky;top:56px;z-index:99;">
    <a href="treinamentos_previstos.php" class="ges-tab <?= $ges_id === 0 ? 'active' : '' ?>">
        <i class="bi bi-grid-3x3-gap"></i> Todos
    </a>
    <?php $grupos->data_seek(0); while ($g = $grupos->fetch_assoc()): ?>
    <a href="treinamentos_previstos.php?ges_id=<?= $g['id'] ?>" class="ges-tab <?= $ges_id === (int)$g['id'] ? 'active' : '' ?>">
        <span>GES <?= $g['ges_numero'] ?></span>
        <span style="font-weight:400;"><?= htmlspecialchars($g['nome']) ?></span>
        <span class="count">(<?= (int)($colab_por_ges[$g['id']] ?? 0) ?>)</span>
    </a>
    <?php endwhile; ?>
</div>

<?php if ($ges_id > 0): $g_nome = $conn->query("SELECT nome FROM setores_grupos WHERE id = $ges_id")->fetch_assoc(); ?>
<div class="stats-bar">
    <span><i class="bi bi-people"></i> <strong><?= (int)($colab_por_ges[$ges_id] ?? 0) ?></strong> colaboradores neste GES</span>
    <span><i class="bi bi-book"></i> <strong><?= count($treinamentos) ?></strong> treinamentos previstos</span>
</div>
<?php endif; ?>

<div class="list-wrap">
    <?php if (empty($treinamentos)): ?>
    <div class="vazio">
        <i class="bi bi-inbox"></i>
        <p>Nenhum treinamento encontrado para este GES.</p>
        <p style="font-size:0.82rem;margin-top:0.5rem;">
            <?php if ($ges_id === 0): ?>
                <a href="../sql/matriz_treinamentos_ges.sql" style="color:var(--ore)">Execute o SQL de vínculos</a> ou aguarde a população automática.
            <?php else: ?>
                <a href="treinamentos_previstos.php" class="btn-nav" style="display:inline-flex;">Ver todos</a>
            <?php endif; ?>
        </p>
    </div>
    <?php endif; ?>

    <?php
    $cat_atual = '';
    $cat_labels = [
        'SSO' => '⛑ Segurança e Saúde Ocupacional',
        'SAUDE' => '❤️ Programas de Saúde',
        'AMBIENTAL' => '🌱 Meio Ambiente',
        'OPERACIONAL' => '⚙️ Operacional',
    ];
    foreach ($treinamentos as $t):
        if ($t['categoria'] !== $cat_atual):
            $cat_atual = $t['categoria'];
    ?>
    <div style="font-family:'Barlow Condensed',sans-serif; font-size:0.72rem; font-weight:700; letter-spacing:0.14em; text-transform:uppercase; color:var(--mist); padding:1.5rem 0 0.75rem 0; border-top:1px solid var(--border); margin-top:0.5rem;">
        <span class="cat-badge cat-<?= $cat_atual ?>" style="margin-right:0.5rem;"><?= $cat_atual ?></span>
        <?= htmlspecialchars($cat_labels[$cat_atual] ?? $cat_atual) ?>
    </div>
    <?php endif; ?>
    <div class="card-treino">
        <div class="icon-preview">
            <?php if (!empty($t['icone'])): ?>
                <img src="../img/<?= rawurlencode((string) $t['icone']) ?>" alt="Ícone de <?= htmlspecialchars($t['nome_treinamento'], ENT_QUOTES, 'UTF-8') ?>">
            <?php else: ?>
                <i class="bi bi-image" aria-label="Sem ícone cadastrado"></i>
            <?php endif; ?>
        </div>
        <div class="code"><?= htmlspecialchars($t['codigo_nr']) ?></div>
        <div class="name">
            <?= htmlspecialchars($t['nome_treinamento']) ?>
            <small>
                <?= htmlspecialchars($t['objetivo'] ?? '') ?>
                <?php if ($t['meio_captacao'] === 'Externo'): ?>
                    <span style="color:var(--ore);"> · Externo</span>
                <?php endif; ?>
            </small>
        </div>
        <div class="meta">
            <span class="ch"><?= htmlspecialchars(formatarCargaHoraria($t['carga_horaria'] ?? null)) ?></span><br>
            <span><?= htmlspecialchars($t['periodicidade'] ?? '') ?></span>
        </div>
        <button type="button" class="btn-nav edit-course" onclick="editarCurso(this)"
                data-id="<?= (int) $t['id'] ?>"
                data-codigo="<?= htmlspecialchars((string) $t['codigo_nr'], ENT_QUOTES, 'UTF-8') ?>"
                data-nome="<?= htmlspecialchars((string) $t['nome_treinamento'], ENT_QUOTES, 'UTF-8') ?>"
                data-categoria="<?= htmlspecialchars((string) $t['categoria'], ENT_QUOTES, 'UTF-8') ?>"
                data-validade="<?= (int) ($t['validade_anos'] ?? 1) ?>"
                data-programacao="<?= htmlspecialchars((string) ($t['programacao'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                data-meio="<?= htmlspecialchars((string) ($t['meio_captacao'] ?? 'Plus Mineral'), ENT_QUOTES, 'UTF-8') ?>"
                data-objetivo="<?= htmlspecialchars((string) ($t['objetivo'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                data-carga="<?= htmlspecialchars(normalizarCargaHoraria((string)($t['carga_horaria'] ?? '')) ?? '', ENT_QUOTES, 'UTF-8') ?>"
                data-periodicidade="<?= htmlspecialchars((string) ($t['periodicidade'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                data-publico="<?= htmlspecialchars((string) ($t['publico_alvo'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                data-icone="<?= htmlspecialchars((string) ($t['icone'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            <i class="bi bi-pencil-square"></i> Editar
        </button>
    </div>
    <?php endforeach; ?>
</div>

<!-- MODAL NOVO CURSO -->
<div id="modalCatalogo" class="modal-backdrop" onclick="closeCatalogoModal(event)">
    <div class="modal-box catalogo-modal-box" onclick="event.stopPropagation()">
        <div class="modal-header">
            <div>
                <h3><i class="bi bi-mortarboard"></i>&nbsp; <span id="catalogoModalTitle">Novo curso</span></h3>
                <p id="catalogoModalDescription" style="margin-top:.35rem;color:var(--mist);font-size:.78rem;">Cadastre o curso no catálogo global da matriz.</p>
            </div>
            <button type="button" class="modal-close" onclick="closeCatalogoModal()" aria-label="Fechar">&times;</button>
        </div>
        <form method="POST" id="formCatalogo" enctype="multipart/form-data">
            <input type="hidden" name="action" value="save_catalogo">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
            <input type="hidden" name="catalogo_id" id="catalogo_id" value="0">
            <div class="modal-body">
                <div class="catalogo-form-grid">
                    <div class="catalogo-field">
                        <label for="catalogo_codigo">Código / NR *</label>
                        <input id="catalogo_codigo" name="codigo_nr" required maxlength="30" placeholder="Ex.: NR 35">
                    </div>
                    <div class="catalogo-field">
                        <label for="catalogo_categoria">Categoria *</label>
                        <select id="catalogo_categoria" name="categoria">
                            <option value="SSO">SSO</option>
                            <option value="SAUDE">Saúde</option>
                            <option value="AMBIENTAL">Ambiental</option>
                            <option value="OPERACIONAL">Operacional</option>
                        </select>
                    </div>
                    <div class="catalogo-field full">
                        <label for="catalogo_nome">Nome do curso *</label>
                        <input id="catalogo_nome" name="nome_treinamento" required maxlength="200" placeholder="Nome completo do treinamento">
                    </div>
                    <div class="catalogo-field full">
                        <label for="catalogo_programacao">Programação</label>
                        <input id="catalogo_programacao" name="programacao" maxlength="500" placeholder="Programação do treinamento">
                    </div>
                    <div class="catalogo-field">
                        <label for="catalogo_validade">Validade global</label>
                        <select id="catalogo_validade" name="validade_anos">
                            <option value="1">1 ano</option>
                            <option value="2">2 anos</option>
                            <option value="3">3 anos</option>
                            <option value="5">5 anos</option>
                            <option value="99">Sem limite definido</option>
                        </select>
                    </div>
                    <div class="catalogo-field">
                        <label for="catalogo_periodicidade">Periodicidade</label>
                        <input id="catalogo_periodicidade" name="periodicidade" maxlength="100" placeholder="Ex.: Anual">
                    </div>
                    <div class="catalogo-field">
                        <label for="catalogo_carga">Carga horária</label>
                        <input id="catalogo_carga" name="carga_horaria" inputmode="numeric"
                               pattern="[0-9]{1,3}(:[0-5][0-9])?" title="Use HH:MM, por exemplo 02:00."
                               maxlength="6" placeholder="02:00">
                        <small>Formato HH:MM. Exemplo: 2 horas = 02:00.</small>
                    </div>
                    <div class="catalogo-field">
                        <label for="catalogo_meio">Meio de captação</label>
                        <select id="catalogo_meio" name="meio_captacao">
                            <option value="Plus Mineral">Plus Mineral</option>
                            <option value="Externo">Externo</option>
                        </select>
                    </div>
                    <div class="catalogo-field full">
                        <label for="catalogo_publico">Público alvo</label>
                        <input id="catalogo_publico" name="publico_alvo" maxlength="500" placeholder="Colaboradores abrangidos">
                    </div>
                    <div class="catalogo-field full">
                        <label for="catalogo_objetivo">Objetivo</label>
                        <textarea id="catalogo_objetivo" name="objetivo" placeholder="Objetivo e escopo do treinamento"></textarea>
                    </div>
                    <div class="catalogo-field full">
                        <label for="catalogo_icone">Ícone do treinamento</label>
                        <input id="catalogo_icone" name="icone_upload" type="file" accept=".png,.jpg,.jpeg,.gif,.webp,.svg,image/png,image/jpeg,image/gif,image/webp,image/svg+xml">
                        <small style="color:var(--mist);">Opcional. Envie um arquivo para adicionar ou substituir o ícone (máximo 5 MB).</small>
                        <div id="catalogoIconeAtual" class="icon-current" hidden>
                            <img id="catalogoIconePreview" src="" alt="Ícone atual do treinamento">
                            <span>Ícone atual</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" onclick="closeCatalogoModal()" class="btn-nav">Cancelar</button>
                <button type="submit" class="btn-nav primary"><i class="bi bi-check2"></i> <span id="catalogoSubmitLabel">Cadastrar curso</span></button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL GERENCIAR VÍNCULOS -->
<div id="modalVinculos" class="modal-backdrop" onclick="closeModal(event)">
    <div class="modal-box" onclick="event.stopPropagation()">
        <div class="modal-header">
            <h3><i class="bi bi-diagram-3"></i>&nbsp; Gerenciar Treinamentos por GES</h3>
            <button class="modal-close" onclick="closeModal()">&times;</button>
        </div>
        <form method="POST" id="formVinculos">
            <input type="hidden" name="action" value="save_vinculos">
            <div class="modal-body">
                <div style="margin-bottom:1rem; display:flex; align-items:center; gap:1rem;">
                    <label style="font-family:'Barlow Condensed',sans-serif; font-size:0.85rem; font-weight:600; text-transform:uppercase; color:var(--mist);">Selecione o GES:</label>
                    <select name="ges_id" class="modal-select" onchange="carregarVinculos(this.value)">
                        <option value="">— Escolha —</option>
                        <?php $grupos->data_seek(0); while ($g = $grupos->fetch_assoc()): ?>
                        <option value="<?= $g['id'] ?>">GES <?= $g['ges_numero'] ?> — <?= htmlspecialchars($g['nome']) ?></option>
                        <?php endwhile; ?>
                    </select>
                    <span id="loadingVinculos" style="color:var(--mist); display:none;"><i class="bi bi-arrow-clockwise animate-spin"></i> Carregando...</span>
                </div>
                <div id="vinculosContainer" style="border:1px solid var(--border); border-radius:6px; overflow:auto; max-height:50vh;">
                    <p style="text-align:center; padding:3rem; color:var(--mist);">Selecione um GES acima para gerenciar os vínculos.</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" onclick="closeModal()" class="btn-nav" style="border-color:var(--border);">Cancelar</button>
                <button type="submit" class="btn-nav primary"><i class="bi bi-floppy"></i> Salvar Vínculos</button>
            </div>
        </form>
    </div>
</div>

<script>
function openCatalogoModal() {
    const form = document.getElementById('formCatalogo');
    form.reset();
    document.getElementById('catalogo_id').value = '0';
    document.getElementById('catalogoModalTitle').textContent = 'Novo curso';
    document.getElementById('catalogoModalDescription').textContent = 'Cadastre o curso no catálogo global da matriz.';
    document.getElementById('catalogoSubmitLabel').textContent = 'Cadastrar curso';
    document.getElementById('catalogoIconeAtual').hidden = true;
    document.getElementById('modalCatalogo').classList.add('show');
    document.getElementById('catalogo_codigo').focus();
}

function editarCurso(button) {
    const form = document.getElementById('formCatalogo');
    form.reset();
    document.getElementById('catalogo_id').value = button.dataset.id;
    document.getElementById('catalogo_codigo').value = button.dataset.codigo;
    document.getElementById('catalogo_categoria').value = button.dataset.categoria;
    document.getElementById('catalogo_nome').value = button.dataset.nome;
    document.getElementById('catalogo_programacao').value = button.dataset.programacao;
    document.getElementById('catalogo_validade').value = button.dataset.validade;
    document.getElementById('catalogo_periodicidade').value = button.dataset.periodicidade;
    document.getElementById('catalogo_carga').value = button.dataset.carga;
    document.getElementById('catalogo_meio').value = button.dataset.meio;
    document.getElementById('catalogo_publico').value = button.dataset.publico;
    document.getElementById('catalogo_objetivo').value = button.dataset.objetivo;
    document.getElementById('catalogoModalTitle').textContent = 'Editar treinamento';
    document.getElementById('catalogoModalDescription').textContent = 'Atualize os dados e o ícone deste treinamento.';
    document.getElementById('catalogoSubmitLabel').textContent = 'Salvar alterações';

    const preview = document.getElementById('catalogoIconeAtual');
    const icon = button.dataset.icone;
    preview.hidden = !icon;
    if (icon) {
        document.getElementById('catalogoIconePreview').src = '../img/' + encodeURIComponent(icon);
    } else {
        document.getElementById('catalogoIconePreview').removeAttribute('src');
    }

    document.getElementById('modalCatalogo').classList.add('show');
    document.getElementById('catalogo_codigo').focus();
}

function closeCatalogoModal(event) {
    const modal = document.getElementById('modalCatalogo');
    if (!event || event.target === modal || event.target.classList.contains('modal-close')) {
        modal.classList.remove('show');
    }
}

// Carregar vínculos via AJAX
function carregarVinculos(gesId) {
    const container = document.getElementById('vinculosContainer');
    const loading = document.getElementById('loadingVinculos');
    if (!gesId) {
        container.innerHTML = '<p style="text-align:center; padding:3rem; color:var(--mist);">Selecione um GES acima para gerenciar os vínculos.</p>';
        return;
    }
    loading.style.display = 'inline';
    container.innerHTML = '';
    fetch('get_vinculos_ajax.php?ges_id=' + gesId)
        .then(r => r.text())
        .then(html => {
            container.innerHTML = html;
            loading.style.display = 'none';
        })
        .catch(err => {
            container.innerHTML = '<p style="text-align:center; padding:2rem; color:var(--danger);">Erro: ' + err.message + '</p>';
            loading.style.display = 'none';
        });
}

function openModal() { document.getElementById('modalVinculos').classList.add('show'); }
function closeModal(event) {
    const modal = document.getElementById('modalVinculos');
    if (!event || event.target === modal || event.target.classList.contains('modal-close')) {
        modal.classList.remove('show');
    }
}
</script>
</body>
</html>