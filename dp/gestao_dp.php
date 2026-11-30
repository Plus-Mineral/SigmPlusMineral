<?php
require_once('../auth.php');
checkPageAccess($acesso_dp); 

require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../helpers/saude_helpers.php');

ensureDpHealthDocumentsTable($conn);

function ensureColumnExists($conn, $table, $column, $definition) {
    $tableEsc = $conn->real_escape_string($table);
    $columnEsc = $conn->real_escape_string($column);
    $check = $conn->query("SHOW COLUMNS FROM `{$tableEsc}` LIKE '{$columnEsc}'");
    if ($check && $check->num_rows === 0) {
        $conn->query("ALTER TABLE `{$tableEsc}` ADD COLUMN {$definition}");
    }
}

$cargos_disponiveis = [];
$cargos_result = $conn->query("SELECT nome FROM cargos WHERE ativo = 1 ORDER BY nome");
if ($cargos_result) {
    while ($c = $cargos_result->fetch_assoc()) {
        $cargos_disponiveis[] = $c['nome'];
    }
}

$conn->query("CREATE TABLE IF NOT EXISTS usuarios_cargos_historico (
    id INT NOT NULL AUTO_INCREMENT,
    usuario_id INT NOT NULL,
    cargo_anterior VARCHAR(100) DEFAULT NULL,
    cargo_novo VARCHAR(100) NOT NULL,
    setor_anterior VARCHAR(100) DEFAULT NULL,
    setor_novo VARCHAR(100) DEFAULT NULL,
    data_mudanca DATE NOT NULL,
    observacao VARCHAR(255) DEFAULT NULL,
    data_cadastro TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_usuarios_cargos_historico_usuario (usuario_id),
    CONSTRAINT fk_usuarios_cargos_historico_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
ensureColumnExists($conn, 'usuarios', 'cargo_anterior', '`cargo_anterior` VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL');
ensureColumnExists($conn, 'usuarios', 'data_ultima_mudanca_cargo', '`data_ultima_mudanca_cargo` DATE DEFAULT NULL');
ensureColumnExists($conn, 'usuarios', 'setor_anterior', '`setor_anterior` VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL');
ensureColumnExists($conn, 'usuarios', 'salario', '`salario` DECIMAL(12,2) DEFAULT NULL');

// Tabelas de grupos de setor (GES)
$conn->query("CREATE TABLE IF NOT EXISTS setores_grupos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    ges_numero INT NOT NULL,
    ativo TINYINT(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$conn->query("CREATE TABLE IF NOT EXISTS setores_grupos_cargos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    grupo_id INT NOT NULL,
    cargo_nome VARCHAR(100) NOT NULL,
    FOREIGN KEY (grupo_id) REFERENCES setores_grupos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$conn->query("CREATE TABLE IF NOT EXISTS colaborador_grupo (
    id INT AUTO_INCREMENT PRIMARY KEY,
    colaborador_id INT NOT NULL,
    grupo_id INT NOT NULL,
    data_vinculo TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (colaborador_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    FOREIGN KEY (grupo_id) REFERENCES setores_grupos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// Remover duplicatas (caso existam)
$conn->query("DELETE cg1 FROM colaborador_grupo cg1
    INNER JOIN colaborador_grupo cg2 
    ON cg1.colaborador_id = cg2.colaborador_id AND cg1.id < cg2.id");

// Seed grupos se estiverem vazios
$check = $conn->query("SELECT COUNT(*) AS cnt FROM setores_grupos");
$row = $check->fetch_assoc();
if ((int)$row['cnt'] === 0) {
    $conn->query("INSERT INTO setores_grupos (id, nome, ges_numero) VALUES
        (1, 'Apoio Administrativo', 1),
        (2, 'Gestão', 2),
        (3, 'Apoio Operacional', 3),
        (4, 'Operação', 4),
        (6, 'Apoio Administrativo / Limpeza', 6),
        (7, 'Manutenção Mecânica', 7),
        (8, 'Manutenção Elétrica', 8),
        (9, 'Brigadistas', 9)");

    $cargos_seed = [
        1 => ['Auxiliar Administrativo','Estagiário','Analista de Qualidade','Consultor de Engenharia','Técnico de Mineração','Analista de Suprimentos','Almoxarife','Analista de Facilities','Analista de Sistema','Analista de controle de Produção'],
        2 => ['Coordenador Administrativo','Coordenador de Segurança do Trabalho','Diretor','Gestor do Contrato','Engenheiro Mecânico','Coordenador de Processo','Coordenador Facilities','Coordenador de Planejamento de produção','Coordenador de projetos e implantação','Coordenador de Operações'],
        3 => ['Assistente de Segurança do trabalho','Engenheiro de Segurança do Trabalho','Técnico de Segurança do Trabalho'],
        4 => ['Auxiliar de Produção','Operador de produção','Operador de sala de controle','Líder de Produção'],
        6 => ['Auxiliar de Limpeza'],
        7 => ['Encarregado Mecânica','Mecânico de Manutenção','Técnico Mecânica','Soldador','Lubrificador'],
        8 => ['Encarregado Elétrica','Técnico Eletricista','Auxiliar de Elétrica','Eletricista'],
    ];
    foreach ($cargos_seed as $gid => $cargos) {
        foreach ($cargos as $c) {
            $c_esc = $conn->real_escape_string($c);
            $conn->query("INSERT IGNORE INTO setores_grupos_cargos (grupo_id, cargo_nome) VALUES ($gid, '$c_esc')");
        }
    }
}

// Handler: vincular colaborador(es) a grupo
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['vincular_grupo'])) {
    $grupo_id = (int)($_POST['grupo_id'] ?? 0);
    $colaboradores = $_POST['colaborador_id'] ?? [];
    if (!is_array($colaboradores)) {
        $colaboradores = [$colaboradores];
    }
    if ($grupo_id > 0 && !empty($colaboradores)) {
        foreach ($colaboradores as $cid) {
            $cid = (int)$cid;
            if ($cid > 0) {
                $conn->query("DELETE FROM colaborador_grupo WHERE colaborador_id = $cid");
                $conn->query("INSERT INTO colaborador_grupo (colaborador_id, grupo_id) VALUES ($cid, $grupo_id)");
            }
        }
    }
    header("Location: gestao_dp.php?sucesso=grupo");
    exit;
}

// Handler: remover colaborador de grupo
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['remover_grupo'])) {
    $colaborador_id = (int)($_POST['colaborador_id'] ?? 0);
    $grupo_id = (int)($_POST['grupo_id'] ?? 0);
    if ($colaborador_id > 0 && $grupo_id > 0) {
        $conn->query("DELETE FROM colaborador_grupo WHERE colaborador_id = $colaborador_id AND grupo_id = $grupo_id");
    }
    header("Location: gestao_dp.php?sucesso=grupo_removido");
    exit;
}

// 1. Lógica para CADASTRAR novo colaborador
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['cadastrar_colaborador'])) {
    $matricula = $conn->real_escape_string($_POST['matricula']);
    $nome = $conn->real_escape_string($_POST['nome_completo']);
    $email = $conn->real_escape_string($_POST['email']);
    $funcao = $conn->real_escape_string($_POST['funcao']);
    $setor = $conn->real_escape_string($_POST['setor']); // NOVO
    $turno = $conn->real_escape_string($_POST['turno']);
    $data_con = $conn->real_escape_string($_POST['data_contratacao']);
    $senha = password_hash('123456', PASSWORD_DEFAULT);
    $telefone = $conn->real_escape_string($_POST['telefone']); // NOVO
    $salario = $conn->real_escape_string($_POST['salario'] ?? '0');

    $sql = "INSERT INTO usuarios (matricula, nome_completo, email, telefone, funcao, setor, turno, data_contratacao, senha, status_conta, salario) 
                VALUES ('$matricula', '$nome', '$email', '$telefone', '$funcao', '$setor', '$turno', '$data_con', '$senha', 'Ativo', '$salario')";
    
    if($conn->query($sql)) {
        header("Location: gestao_dp.php?sucesso=cadastro");
        exit;
    }
}

// 2. Lógica para ATUALIZAR colaborador existente
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['alterar_cargo'])) {
    $user_id = (int)($_POST['user_id'] ?? 0);
    $novo_cargo = sanitizeInput($_POST['novo_cargo'] ?? '');
    $data_mudanca = sanitizeInput($_POST['data_mudanca_cargo'] ?? '');
    $observacao = sanitizeInput($_POST['observacao_mudanca_cargo'] ?? '');

    if ($user_id > 0 && in_array($novo_cargo, $cargos_disponiveis, true) && $novo_cargo !== '') {
        $stmt_usuario = $conn->prepare("SELECT funcao, setor FROM usuarios WHERE id = ?");
        $stmt_usuario->bind_param('i', $user_id);
        $stmt_usuario->execute();
        $usuario_atual = $stmt_usuario->get_result()->fetch_assoc();

        if ($usuario_atual) {
            $cargo_anterior = $usuario_atual['funcao'] ?? '';
            $setor_anterior = $usuario_atual['setor'] ?? '';
            $data_mudanca_sql = !empty($data_mudanca) ? validateDate($data_mudanca) : date('Y-m-d');

            if ($cargo_anterior !== $novo_cargo) {
                $stmt_update = $conn->prepare("UPDATE usuarios SET funcao = ?, cargo_anterior = ?, setor_anterior = ?, data_ultima_mudanca_cargo = ? WHERE id = ?");
                $stmt_update->bind_param('ssssi', $novo_cargo, $cargo_anterior, $setor_anterior, $data_mudanca_sql, $user_id);
                $stmt_update->execute();

                $stmt_hist = $conn->prepare("INSERT INTO usuarios_cargos_historico (usuario_id, cargo_anterior, cargo_novo, setor_anterior, setor_novo, data_mudanca, observacao) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt_hist->bind_param('issssss', $user_id, $cargo_anterior, $novo_cargo, $setor_anterior, $setor_anterior, $data_mudanca_sql, $observacao);
                $stmt_hist->execute();
            }
        }
    }

    header("Location: gestao_dp.php?sucesso=alteracao_cargo");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['atualizar_colaborador'])) {
    $user_id   = (int)$_POST['user_id'];
    $matricula = sanitizeInput($_POST['matricula'] ?? '');
    $funcao    = sanitizeInput($_POST['funcao'] ?? '');
    $setor     = sanitizeInput($_POST['setor'] ?? '');
    $turno     = sanitizeInput($_POST['turno'] ?? '');
    $status    = sanitizeInput($_POST['status_conta'] ?? '');
    $data_con  = sanitizeInput($_POST['data_contratacao'] ?? '');
    $data_des  = !empty($_POST['data_desligamento']) ? sanitizeInput($_POST['data_desligamento']) : null;
    $telefone  = sanitizeInput($_POST['telefone'] ?? '');
    $salario   = sanitizeInput($_POST['salario'] ?? null);
    $foto_nome = null;

    if (isset($_FILES['foto_perfil']) && $_FILES['foto_perfil']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['foto_perfil']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
        if (in_array($ext, $allowed)) {
            $foto_nome = "foto_" . $matricula . "_" . time() . "." . $ext;
            $destino = __DIR__ . '/../perfil/img/' . $foto_nome;
            move_uploaded_file($_FILES['foto_perfil']['tmp_name'], $destino);
        }
    }

    $sql = "UPDATE usuarios SET matricula = ?, funcao = ?, setor = ?, turno = ?, telefone = ?, status_conta = ?, data_contratacao = ?, data_desligamento = ?, salario = ?";
    $types = "sssssssss";
    $params = [$matricula, $funcao, $setor, $turno, $telefone, $status, $data_con, $data_des, $salario];

    if ($foto_nome) {
        $sql .= ", foto_perfil = ?";
        $types .= "s";
        $params[] = $foto_nome;
    }

    $sql .= " WHERE id = ?";
    $types .= "i";
    $params[] = $user_id;

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    
    if($stmt->execute()) {
        header("Location: gestao_dp.php?sucesso=update");
        exit;
    }
}

// 3. Lógica para EFETIVAR colaborador
if (isset($_GET['efetivar_id']) && $acesso_dp) {
    $id_efetivar = (int)$_GET['efetivar_id'];
    $sql = "UPDATE usuarios SET experiencia_tratada = 1 WHERE id = $id_efetivar";
    if($conn->query($sql)) {
        header("Location: gestao_dp.php?sucesso=efetivado");
        exit;
    }
}

// Query atualizada com o filtro de visibilidade
$sql_listagem = "SELECT u.*, 
    DATE_ADD(u.data_contratacao, INTERVAL 90 DAY) as fim_experiencia,
    DATEDIFF(DATE_ADD(u.data_contratacao, INTERVAL 90 DAY), CURDATE()) as dias_restantes,
    (SELECT DATE_ADD(d.data_documento, INTERVAL 1 YEAR)
        FROM dp_documentos_saude d
        WHERE d.colaborador_id = u.id AND d.tipo = 'ASO'
        ORDER BY d.data_documento DESC, d.id DESC LIMIT 1) AS aso_validade,
    (SELECT COUNT(DISTINCT d.vacina)
        FROM dp_documentos_saude d
        WHERE d.colaborador_id = u.id AND d.tipo = 'VACINA') AS vacinas_registradas,
    sg.nome AS grupo_nome,
    sg.id AS grupo_id,
    sg.ges_numero AS grupo_ges
    FROM usuarios u
    LEFT JOIN colaborador_grupo cg ON cg.colaborador_id = u.id
    LEFT JOIN setores_grupos sg ON sg.id = cg.grupo_id
    WHERE 1=1 " . sqlFiltroVisibilidade('u') . " 
    ORDER BY u.status_conta ASC, u.nome_completo ASC";

$usuarios = $conn->query($sql_listagem);
$lista_usuarios = [];
$total_ativos = 0;
$total_asos_vencidos = 0;
$total_vacinas_pendentes = 0;
while ($usuario = $usuarios->fetch_assoc()) {
    $lista_usuarios[] = $usuario;
    $total_ativos += $usuario['status_conta'] === 'Ativo' ? 1 : 0;
    $total_asos_vencidos += !empty($usuario['aso_validade']) && $usuario['aso_validade'] < date('Y-m-d') ? 1 : 0;
    $total_vacinas_pendentes += (int)$usuario['vacinas_registradas'] < count(dpMandatoryVaccines()) ? 1 : 0;
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Departamento Pessoal | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root { 
            --plus-dark: #1A2233;
            --plus-gold: #C8A96E;
            --plus-light: #111827;
        }
        body { background-color: var(--plus-light); font-family: 'Barlow', sans-serif; color: var(--cloud); }
        .page-header { background: var(--plus-dark); border-bottom: 1px solid rgba(200,169,110,.25); padding: 1.25rem 0; color: var(--white); }
        .page-header, body > .container { position: relative; z-index: 1; }
        .dp-summary, .dp-filter-panel, .employee-card { background: var(--slate); border: 1px solid rgba(200,169,110,.14); color: var(--cloud); }
        .dp-summary { border-radius: var(--radius-lg); padding: 1rem 1.25rem; height: 100%; }
        .dp-summary-value { color: var(--white); font: 700 1.6rem 'Barlow Condensed', sans-serif; }
        .dp-summary-label { color: var(--mist); font-size: .72rem; letter-spacing: .08em; text-transform: uppercase; }
        
        .dp-filter-panel {
  border-radius: var(--radius-lg);
  padding: 1rem;
}

/* Labels do filtro, caso existam */
.dp-filter-panel label,
.dp-filter-panel .form-label {
  color: #e5e7eb;
}

/* Campos de texto e select */
.dp-filter-panel .form-control,
.dp-filter-panel .form-select {
  background-color: #111827;
  border-color: var(--steel);
  color: #f9fafb; /* Branco/cinza bem claro para alta legibilidade */
}

/* Placeholder ("Buscar por nome, matrícula, função ou setor") */
.dp-filter-panel .form-control::placeholder {
  color: #9ca3af; /* Cinza claro legível sobre fundo #111827 */
  opacity: 1; /* Necessário no Firefox para não reduzir a opacidade */
}

/* Opções dentro do <select> (especialmente em navegadores baseados em Chromium/Windows) */
.dp-filter-panel .form-select option {
  background-color: #111827;
  color: #f9fafb;
}
        
        .employee-card { border-radius: var(--radius-lg); overflow: hidden; height: 100%; transition: border-color .2s, transform .2s; }
        .employee-card:hover { border-color: rgba(200,169,110,.5); transform: translateY(-2px); }
        .employee-avatar { width: 48px; height: 48px; border-radius: 50%; object-fit: cover; background: var(--ore-lt); color: var(--ore); display:flex; align-items:center; justify-content:center; font-weight:700; flex-shrink:0; }
        .employee-name { color: var(--white); font-weight: 700; line-height: 1.2; }
        .employee-meta, .employee-detail-label { color: var(--mist); font-size: .76rem; }
        .employee-detail-value { color: var(--cloud); font-size: .86rem; font-weight: 600; }
        .employee-divider { border-color: rgba(200,169,110,.12); }
        .employee-card .btn { font-size: .78rem; }
        .dp-empty { color: var(--mist); }
        .badge-turno { padding: 5px 12px; border-radius: 6px; font-weight: 700; font-size: 0.7rem; text-transform: uppercase; }
        .turno-A, .turno-B, .turno-C, .turno-D, .turno-Administrativo { background: rgba(200,169,110,.12); color: var(--ore); }
        .btn-plus { background-color: var(--plus-gold); color: #111827; border: none; transition: 0.2s; }
        .btn-plus:hover { background-color: #ddc18d; color: #111827; }
        .modal-content { border-radius: 20px; border: none; }
        .modal-header-plus { background: var(--plus-dark); color: #fff; border-radius: 20px 20px 0 0; }
        .form-label { font-weight: 600; font-size: 0.85rem; color: var(--plus-dark); }
        @media (max-width: 767.98px) { .page-header .container { align-items: flex-start !important; flex-direction: column; } }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body class="pb-5">

<header class="page-header shadow-sm">
    <div class="container d-flex justify-content-between align-items-center">
        <div>
            <h1 class="page-title fw-bold mb-0">Gestão de <span>Recursos Humanos</span></h1>
            <p class="page-sub mb-0"><i class="bi bi-shield-check"></i> Cadastro, acompanhamento e documentos de colaboradores</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <button class="btn btn-plus rounded-pill px-3 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalCadastro">
                <i class="bi bi-person-plus-fill me-2"></i> Novo Colaborador
            </button>
            <button class="btn btn-outline-warning rounded-pill px-3 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalGrupos">
                <i class="bi bi-diagram-3 me-2"></i> Grupos (GES)
            </button>
            <a href="../dashboard.php" class="btn btn-outline-light rounded-pill px-3">Voltar</a>
        </div>
    </div>
</header>

<div class="container">
    <?php if(isset($_GET['sucesso'])): ?>
    <div class="alert alert-success alert-dismissible fade show rounded-4 shadow-sm border-0" role="alert">
        <i class="bi bi-check-circle-fill me-2"></i> 
        <strong>Sucesso!</strong> As informações foram processadas corretamente.
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3"><div class="dp-summary"><div class="dp-summary-value"><?= count($lista_usuarios) ?></div><div class="dp-summary-label">Colaboradores</div></div></div>
        <div class="col-6 col-lg-3"><div class="dp-summary"><div class="dp-summary-value"><?= $total_ativos ?></div><div class="dp-summary-label">Ativos</div></div></div>
        <div class="col-6 col-lg-3"><div class="dp-summary"><div class="dp-summary-value"><?= $total_asos_vencidos ?></div><div class="dp-summary-label">ASO vencido</div></div></div>
        <div class="col-6 col-lg-3"><div class="dp-summary"><div class="dp-summary-value"><?= $total_vacinas_pendentes ?></div><div class="dp-summary-label">Com vacinas pendentes</div></div></div>
    </div>

    <div class="dp-filter-panel mb-3">
        <div class="row g-2">
            <div class="col-md-9">
                <label for="filtroColaborador" class="visually-hidden">Buscar colaborador</label>
                <input type="search" id="filtroColaborador" class="form-control" placeholder="Buscar por nome, matrícula, função ou setor">
            </div>
            <div class="col-md-3">
                <label for="filtroStatus" class="visually-hidden">Filtrar status</label>
                <select id="filtroStatus" class="form-select">
                    <option value="">Todos os status</option>
                    <option value="Ativo">Ativos</option>
                    <option value="Inativo">Inativos</option>
                </select>
            </div>
        </div>
    </div>

    <div class="row g-3" id="listaColaboradores">
        <?php foreach ($lista_usuarios as $u):
            $nome_esc = htmlspecialchars($u['nome_completo'] ?? '', ENT_QUOTES, 'UTF-8');
            $matricula_esc = htmlspecialchars($u['matricula'] ?: '---', ENT_QUOTES, 'UTF-8');
            $funcao_esc = htmlspecialchars($u['funcao'] ?? '---', ENT_QUOTES, 'UTF-8');
            $setor_esc = htmlspecialchars($u['setor'] ?? '---', ENT_QUOTES, 'UTF-8');
            $search_esc = htmlspecialchars(($u['nome_completo'] ?? '') . ' ' . ($u['matricula'] ?? '') . ' ' . ($u['funcao'] ?? '') . ' ' . ($u['setor'] ?? ''), ENT_QUOTES, 'UTF-8');
            $status_ativo = ($u['status_conta'] ?? '') === 'Ativo';
            $aso_vencido = !empty($u['aso_validade']) && $u['aso_validade'] < date('Y-m-d');
            $aso_proximo = !empty($u['aso_validade']) && !$aso_vencido && $u['aso_validade'] <= date('Y-m-d', strtotime('+30 days'));
            $aso_status = empty($u['aso_validade']) ? 'Pendente' : ($aso_vencido ? 'Vencido' : ($aso_proximo ? 'Vence em breve' : 'Em dia'));
            $aso_badge = empty($u['aso_validade']) || $aso_proximo ? 'warning' : ($aso_vencido ? 'danger' : 'success');
            $dados_usuario = htmlspecialchars(json_encode($u, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8');
        ?>
        <div class="col-md-6 col-xl-4 employee-item" data-search="<?= $search_esc ?>" data-status="<?= $status_ativo ? 'Ativo' : 'Inativo' ?>">
            <article class="employee-card p-3">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <?php if (!empty($u['foto_perfil'])): ?>
                        <img class="employee-avatar" src="<?= htmlspecialchars('../perfil/img/' . $u['foto_perfil'], ENT_QUOTES, 'UTF-8') ?>" alt="Foto de <?= $nome_esc ?>">
                    <?php else: ?>
                        <div class="employee-avatar"><i class="bi bi-person-fill fs-4"></i></div>
                    <?php endif; ?>
                    <div class="min-w-0 flex-grow-1">
                        <div class="employee-name text-truncate"><?= $nome_esc ?></div>
                        <div class="employee-meta">Matrícula: <?= $matricula_esc ?></div>
                    </div>
                    
                </div>
                <span class="badge text-bg-<?= $status_ativo ? 'success' : 'secondary' ?>"><?= htmlspecialchars($u['status_conta'] ?? '---', ENT_QUOTES, 'UTF-8') ?></span>
                <div class="employee-detail-value mb-1"><?= $funcao_esc ?></div>
                <div class="employee-meta"><?= $setor_esc ?></div>
                <hr class="employee-divider my-3">
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <div class="employee-detail-label">Turno</div>
                        <div class="employee-detail-value"><?= htmlspecialchars($u['turno'] ?: '---', ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                    <div class="col-6">
                        <div class="employee-detail-label">Admissão</div>
                        <div class="employee-detail-value"><?= !empty($u['data_contratacao']) ? date('d/m/Y', strtotime($u['data_contratacao'])) : '---' ?></div>
                    </div>
                    <div class="col-6">
                        <div class="employee-detail-label">Experiência</div>
                        <?php if ((int)($u['experiencia_tratada'] ?? 0) === 1): ?>
                            <div class="employee-detail-value text-success">Efetivado</div>
                        <?php elseif (!empty($u['data_contratacao'])): ?>
                            <div class="employee-detail-value <?= (int)$u['dias_restantes'] < 0 ? 'text-danger' : 'text-warning' ?>">
                                <?= (int)$u['dias_restantes'] < 0 ? 'Prazo encerrado' : 'Faltam ' . (int)$u['dias_restantes'] . ' dias' ?>
                            </div>
                        <?php else: ?><div class="employee-detail-value">---</div><?php endif; ?>
                    </div>
                    <div class="col-6">
                        <div class="employee-detail-label">Grupo GES</div>
                        <div class="employee-detail-value"><?= !empty($u['grupo_nome']) ? 'GES ' . (int)$u['grupo_ges'] . ' · ' . htmlspecialchars($u['grupo_nome'], ENT_QUOTES, 'UTF-8') : 'Não vinculado' ?></div>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <span class="badge text-bg-<?= $aso_badge ?>"><i class="bi bi-file-earmark-medical me-1"></i>ASO: <?= $aso_status ?></span>
                    <span class="badge text-bg-<?= (int)$u['vacinas_registradas'] === count(dpMandatoryVaccines()) ? 'success' : 'warning' ?>">
                        <i class="bi bi-shield-plus me-1"></i>Vacinas: <?= (int)$u['vacinas_registradas'] ?>/<?= count(dpMandatoryVaccines()) ?>
                    </span>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="documentos_saude.php?id=<?= (int)$u['id'] ?>" class="btn btn-sm btn-outline-warning flex-grow-1">
                        <i class="bi bi-file-medical me-1"></i> ASO e vacinas
                    </a>
                    <button type="button" class="btn btn-sm btn-outline-light js-promote" data-user="<?= $dados_usuario ?>" title="Promover / alterar cargo">
                        <i class="bi bi-arrow-up-circle"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-light js-edit" data-user="<?= $dados_usuario ?>" title="Editar colaborador">
                        <i class="bi bi-pencil-square"></i>
                    </button>
                    <?php if ((int)($u['experiencia_tratada'] ?? 0) === 0 && $acesso_dp): ?>
                        <a href="gestao_dp.php?efetivar_id=<?= (int)$u['id'] ?>" class="btn btn-sm btn-outline-success" onclick="return confirm('Confirmar efetivação de <?= htmlspecialchars($u['nome_completo'], ENT_QUOTES, 'UTF-8') ?>?')" title="Efetivar colaborador">
                            <i class="bi bi-check-circle"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </article>
        </div>
        <?php endforeach; ?>
    </div>
    <div class="dp-empty text-center py-5" id="semResultados" <?= $lista_usuarios ? 'hidden' : '' ?>>Nenhum colaborador encontrado.</div>
</div>

<div class="modal fade" id="modalCadastro" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content overflow-hidden shadow-lg border-0" method="POST">
            <div class="modal-header modal-header-plus">
                <h5 class="fw-bold mb-0"><i class="bi bi-person-plus me-2"></i>Cadastrar Colaborador</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 bg-light">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Matrícula</label>
                        <input type="text" name="matricula" class="form-control" placeholder="0000" required>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label">Nome Completo</label>
                        <input type="text" name="nome_completo" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">E-mail Corporativo</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                    <div class="col-md-6">
    <label class="form-label">Telefone / WhatsApp</label>
    <input type="text" name="telefone" class="form-control" placeholder="(00) 00000-0000" required>
</div>
                    <div class="col-md-6">
    <label class="form-label">Salário (R$)</label>
    <input type="number" step="0.01" min="0" name="salario" class="form-control" placeholder="0.00" required>
</div>
					<div class="col-md-6">
    <label class="form-label">Setor / Departamento</label>
    <select name="setor" class="form-select" required>
        <option value="">Selecione...</option>
        <option value="GESTÃO/ GES - 02">GESTÃO/ GES - 02</option>
		<option value="Apoio Administrativo/ GES  01">Apoio Administrativo/ GES  01</option>
        <option value="Apoio Administrativo/ GES - 02">Apoio Administrativo/ GES - 02 </option>
        <option value="Operação/ GES - 05">Operação/ GES - 05 </option>
        <option value="Manutenção / GES 09">Manutenção / GES 09</option>
        <option value="Manutenção / GES 10">Manutenção / GES 10</option>
        <option value="Apoio Operacional / GES - 04">Apoio Operacional / GES - 04 </option>
    </select>
</div>
                    <div class="col-md-6">
                        <label class="form-label">Data de Contratação</label>
                        <input type="date" name="data_contratacao" class="form-control" required>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label">Função / Cargo</label>
                        <select name="funcao" class="form-select border-gold shadow-sm" required>
                            <option value="">Selecione...</option>
                            <?php foreach ($cargos_disponiveis as $cargo): ?>
                                <option value="<?= htmlspecialchars($cargo) ?>"><?= htmlspecialchars($cargo) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Turno</label>
                        <select name="turno" class="form-select" required>
                            <option value="A">Turno A</option>
                            <option value="B">Turno B</option>
                            <option value="C">Turno C</option>
                            <option value="D">Turno D</option>
                            <option value="Administrativo">Administrativo</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 p-4">
                <button type="submit" name="cadastrar_colaborador" class="btn btn-plus btn-lg w-100 rounded-pill shadow">FINALIZAR CADASTRO</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalEdicao" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content shadow-lg border-0" method="POST" enctype="multipart/form-data">
            <div class="modal-header border-0 pb-0">
                <h5 class="fw-bold"><i class="bi bi-sliders me-2 text-gold" style="color: var(--plus-gold);"></i>Ajustar Colaborador</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <input type="hidden" name="user_id" id="edit_id">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">MATRÍCULA</label>
                        <input type="text" name="matricula" id="edit_matricula" class="form-control">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label">NOME</label>
                        <input type="text" id="edit_nome" class="form-control bg-light" readonly>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label">FOTO DO PERFIL</label>
                        <div class="d-flex align-items-center gap-3">
                            <img id="edit_foto_preview" src="https://via.placeholder.com/60x80?text=3x4" style="width:60px;height:80px;object-fit:cover;border:2px solid var(--plus-gold);border-radius:4px;">
                            <input type="file" name="foto_perfil" class="form-control" accept="image/*">
                        </div>
                    </div>
                    <div class="col-md-8">
    <label class="form-label">TELEFONE / WHATSAPP</label>
    <input type="text" name="telefone" id="edit_telefone" class="form-control" placeholder="(00) 00000-0000">
</div>
                    <div class="col-md-4">
    <label class="form-label">Salário (R$)</label>
    <input type="number" step="0.01" min="0" name="salario" id="edit_salario" class="form-control" placeholder="0.00">
</div>
                    <div class="col-md-12">
                        <label class="form-label">FUNÇÃO / CARGO</label>
                        <select name="funcao" id="edit_funcao" class="form-select border-gold shadow-sm" required>
                            <?php foreach ($cargos_disponiveis as $cargo): ?>
                                <option value="<?= htmlspecialchars($cargo) ?>"><?= htmlspecialchars($cargo) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
					<div class="col-md-12">
    <label class="form-label">SETOR</label>
    <select name="setor" id="edit_setor" class="form-select">
        <option value="GESTÃO/ GES - 02">GESTÃO/ GES - 02</option>
		<option value="Apoio Administrativo/ GES  01">Apoio Administrativo/ GES  01</option>
        <option value="Apoio Administrativo/ GES - 02">Apoio Administrativo/ GES - 02 </option>
        <option value="Operação/ GES - 05">Operação/ GES - 05 </option>
        <option value="Manutenção / GES 09">Manutenção / GES 09</option>
        <option value="Manutenção / GES 10">Manutenção / GES 10</option>
        <option value="Apoio Operacional / GES - 04">Apoio Operacional / GES - 04 </option>
    </select>
</div>
                    <div class="col-md-6">
                        <label class="form-label">TURNO</label>
                        <select name="turno" id="edit_turno" class="form-select">
                            <option value="A">Turno A</option><option value="B">Turno B</option><option value="C">Turno C</option><option value="D">Turno D</option><option value="Administrativo">Administrativo</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">STATUS</label>
                        <select name="status_conta" id="edit_status" class="form-select">
                            <option value="Ativo">Ativo</option>
                            <option value="Inativo">Inativo</option>
                        </select>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label">DATA DE CONTRATAÇÃO</label>
                        <input type="date" name="data_contratacao" id="edit_data_con" class="form-control">
                    </div>
                    <div class="col-md-12">
                        <label class="form-label text-danger">DATA DE DESLIGAMENTO</label>
                        <input type="date" name="data_desligamento" id="edit_data_des" class="form-control border-danger">
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0 p-4">
                <button type="submit" name="atualizar_colaborador" class="btn btn-plus btn-lg w-100 rounded-pill shadow">ATUALIZAR DADOS</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL PROMOÇÃO DE CARGO (independente) -->
<div class="modal fade" id="modalPromocao" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content shadow-lg border-0" method="POST">
            <div class="modal-header modal-header-plus">
                <h5 class="fw-bold mb-0"><i class="bi bi-arrow-up-circle me-2"></i>Promoção / Mudança de Cargo</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <input type="hidden" name="user_id" id="promo_id">
                <div class="row g-3">
                    <div class="col-md-12">
                        <label class="form-label">COLABORADOR</label>
                        <input type="text" id="promo_nome" class="form-control bg-light" readonly>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label">CARGO ATUAL</label>
                        <input type="text" id="promo_cargo_atual" class="form-control bg-light" readonly>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label">NOVO CARGO</label>
                        <select name="novo_cargo" id="promo_novo_cargo" class="form-select border-gold shadow-sm" required>
                            <option value="">Selecione o novo cargo...</option>
                            <?php foreach ($cargos_disponiveis as $cargo): ?>
                                <option value="<?= htmlspecialchars($cargo) ?>"><?= htmlspecialchars($cargo) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">DATA DA MUDANÇA</label>
                        <input type="date" name="data_mudanca_cargo" id="promo_data" class="form-control" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-12">
                        <label class="form-label">OBSERVAÇÃO</label>
                        <input type="text" name="observacao_mudanca_cargo" class="form-control" placeholder="Ex.: Promoção, alteração de função / setor">
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 p-4">
                <button type="submit" name="alterar_cargo" class="btn btn-warning btn-lg w-100 rounded-pill shadow">REGISTRAR PROMOÇÃO</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL GERENCIAR GRUPOS DE SETOR (GES) -->
<style>
    .grupos-tabs .nav-link { color: var(--plus-dark); border: none; border-bottom: 3px solid transparent; font-weight: 600; font-size: 0.85rem; padding: 0.75rem 1rem; transition: 0.2s; }
    .grupos-tabs .nav-link:hover { border-bottom-color: var(--plus-gold); color: var(--plus-dark); }
    .grupos-tabs .nav-link.active { border-bottom-color: var(--plus-gold); color: var(--plus-dark); background: none; }
    .grupos-cargo-badge { background: #e8f5e9; color: #2e7d32; font-size: 0.7rem; padding: 3px 10px; border-radius: 12px; border: 1px solid #c8e6c9; }
    .grupos-table th { font-size: 0.7rem; letter-spacing: 0.5px; color: var(--plus-dark); border-bottom: 2px solid #eee; }
    .grupos-table td { font-size: 0.85rem; vertical-align: middle; }
</style>
<div class="modal fade" id="modalGrupos" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow border-0" style="border-radius:16px;">
            <div class="modal-header modal-header-plus" style="border-radius:16px 16px 0 0;">
                <h5 class="fw-bold mb-0"><i class="bi bi-diagram-3 me-2"></i>Grupos de Setor (GES)</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 bg-light">
                <?php
                $grupos = $conn->query("SELECT * FROM setores_grupos WHERE ativo = 1 ORDER BY ges_numero");
                ?>
                <ul class="nav grupos-tabs mb-4" id="gruposTabs" role="tablist">
                    <?php while ($g = $grupos->fetch_assoc()): ?>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link <?= $g['ges_numero'] == 1 ? 'active' : '' ?>" id="tab-<?= $g['id'] ?>" data-bs-toggle="tab" data-bs-target="#panel-<?= $g['id'] ?>" type="button" role="tab">
                                <span class="badge bg-secondary bg-opacity-10 text-secondary me-1">GES <?= $g['ges_numero'] ?></span> <?= htmlspecialchars($g['nome']) ?>
                            </button>
                        </li>
                    <?php endwhile; ?>
                    <?php $grupos->data_seek(0); ?>
                </ul>
                <div class="tab-content" id="gruposTabContent">
                    <?php while ($g = $grupos->fetch_assoc()):
                        $gid = $g['id'];
                        $cargos_grupo = $conn->query("SELECT cargo_nome FROM setores_grupos_cargos WHERE grupo_id = $gid ORDER BY cargo_nome");
                        $membros = $conn->query("SELECT u.id, u.nome_completo, u.matricula, u.funcao FROM colaborador_grupo cg JOIN usuarios u ON u.id = cg.colaborador_id WHERE cg.grupo_id = $gid ORDER BY u.nome_completo");
                    ?>
                    <div class="tab-pane fade <?= $g['ges_numero'] == 1 ? 'show active' : '' ?>" id="panel-<?= $gid ?>" role="tabpanel">
                        <div class="row g-4">
                            <div class="col-md-5">
                                <div class="card border-0 shadow-sm h-100" style="border-radius:12px;">
                                    <div class="card-header bg-white border-bottom-0 pt-3 pb-0">
                                        <h6 class="fw-bold mb-0" style="font-size:0.8rem; letter-spacing:0.5px; color:var(--plus-dark);">
                                            <i class="bi bi-briefcase me-1" style="color:var(--plus-gold);"></i> CARGOS DO GRUPO
                                        </h6>
                                    </div>
                                    <div class="card-body">
                                        <?php if ($cargos_grupo->num_rows > 0): ?>
                                            <div class="d-flex flex-wrap gap-1">
                                                <?php while ($c = $cargos_grupo->fetch_assoc()): ?>
                                                    <span class="grupos-cargo-badge"><?= htmlspecialchars($c['cargo_nome']) ?></span>
                                                <?php endwhile; ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted small">Nenhum cargo definido</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="card-footer bg-white border-top-0 pt-0">
                                        <hr class="my-2">
                                        <form method="POST">
                                            <input type="hidden" name="grupo_id" value="<?= $gid ?>">
                                            <div class="d-flex gap-2 align-items-start">
                                                <select name="colaborador_id[]" multiple class="form-select form-select-sm" required style="border-radius:8px; min-height:90px;" size="4">
                                                    <?php
                                                    $todos = $conn->query("SELECT id, nome_completo, matricula FROM usuarios WHERE status_conta = 'Ativo' AND id NOT IN (SELECT colaborador_id FROM colaborador_grupo) ORDER BY nome_completo");
                                                    if ($todos && $todos->num_rows > 0):
                                                        while ($t = $todos->fetch_assoc()):
                                                    ?>
                                                    <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['nome_completo']) ?> (<?= htmlspecialchars($t['matricula']) ?>)</option>
                                                    <?php
                                                        endwhile;
                                                    else:
                                                    ?>
                                                    <option value="" disabled>--- Nenhum disponível ---</option>
                                                    <?php endif; ?>
                                                </select>
                                                <button type="submit" name="vincular_grupo" class="btn btn-plus btn-sm rounded-pill px-3 mt-1" style="min-width:38px;" title="Vincular selecionados">+</button>
                                            </div>
                                            <div class="form-text mt-1"><small class="text-muted">Segure Ctrl para selecionar múltiplos. Colaboradores já vinculados a outro GES não aparecem.</small></div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-7">
                                <div class="card border-0 shadow-sm" style="border-radius:12px;">
                                    <div class="card-header bg-white border-bottom-0 pt-3 pb-0 d-flex justify-content-between align-items-center">
                                        <h6 class="fw-bold mb-0" style="font-size:0.8rem; letter-spacing:0.5px; color:var(--plus-dark);">
                                            <i class="bi bi-people me-1" style="color:var(--plus-gold);"></i> MEMBROS
                                        </h6>
                                        <span class="badge rounded-pill px-3" style="background:var(--plus-dark);"><?= $membros->num_rows ?></span>
                                    </div>
                                    <div class="card-body p-0">
                                        <?php if ($membros->num_rows > 0): ?>
                                            <table class="table grupos-table table-hover mb-0">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th class="ps-3">NOME</th>
                                                        <th>MATRÍCULA</th>
                                                        <th>FUNÇÃO</th>
                                                        <th class="text-center pe-3" style="width:50px;"></th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php while ($m = $membros->fetch_assoc()): ?>
                                                    <tr>
                                                        <td class="ps-3 fw-semibold"><?= htmlspecialchars($m['nome_completo']) ?></td>
                                                        <td><span class="text-muted"><?= htmlspecialchars($m['matricula']) ?></span></td>
                                                        <td><span class="small text-secondary"><?= htmlspecialchars($m['funcao']) ?></span></td>
                                                        <td class="text-center pe-3">
                                                            <form method="POST" onsubmit="return confirm('Remover <?= htmlspecialchars($m['nome_completo'], ENT_QUOTES) ?> do grupo?')">
                                                                <input type="hidden" name="colaborador_id" value="<?= $m['id'] ?>">
                                                                <input type="hidden" name="grupo_id" value="<?= $gid ?>">
                                                                <button type="submit" name="remover_grupo" class="btn btn-sm btn-outline-danger border-0 p-1"><i class="bi bi-x-circle"></i></button>
                                                            </form>
                                                        </td>
                                                    </tr>
                                                    <?php endwhile; ?>
                                                </tbody>
                                            </table>
                                        <?php else: ?>
                                            <div class="text-center text-muted small py-4">Nenhum colaborador vinculado a este grupo</div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function abrirModal(dados) {
    document.getElementById('edit_id').value = dados.id;
    document.getElementById('edit_matricula').value = dados.matricula;
    document.getElementById('edit_nome').value = dados.nome_completo;
    document.getElementById('edit_telefone').value = dados.telefone || '';
    document.getElementById('edit_funcao').value = dados.funcao;
    document.getElementById('edit_setor').value = dados.setor;
    document.getElementById('edit_turno').value = dados.turno;
    document.getElementById('edit_status').value = dados.status_conta;
    document.getElementById('edit_data_con').value = dados.data_contratacao;
    document.getElementById('edit_data_des').value = dados.data_desligamento || '';
    var preview = document.getElementById('edit_foto_preview');
    if (dados.foto_perfil) {
        preview.src = '../perfil/img/' + dados.foto_perfil;
    } else {
        preview.src = 'https://via.placeholder.com/60x80?text=3x4';
    }
    document.getElementById('edit_salario').value = dados.salario || '';
    new bootstrap.Modal(document.getElementById('modalEdicao')).show();
}

function abrirModalPromocao(dados) {
    document.getElementById('promo_id').value = dados.id;
    document.getElementById('promo_nome').value = dados.nome_completo;
    document.getElementById('promo_cargo_atual').value = dados.funcao || '---';
    document.getElementById('promo_novo_cargo').value = '';
    document.getElementById('promo_data').value = new Date().toISOString().split('T')[0];
    new bootstrap.Modal(document.getElementById('modalPromocao')).show();
}

document.querySelectorAll('.js-edit').forEach(button => {
    button.addEventListener('click', () => abrirModal(JSON.parse(button.dataset.user)));
});
document.querySelectorAll('.js-promote').forEach(button => {
    button.addEventListener('click', () => abrirModalPromocao(JSON.parse(button.dataset.user)));
});

const filtroColaborador = document.getElementById('filtroColaborador');
const filtroStatus = document.getElementById('filtroStatus');
const itensColaborador = Array.from(document.querySelectorAll('.employee-item'));
const semResultados = document.getElementById('semResultados');

function filtrarColaboradores() {
    const busca = filtroColaborador.value.trim().toLocaleLowerCase('pt-BR');
    const status = filtroStatus.value;
    let visiveis = 0;
    itensColaborador.forEach(item => {
        const correspondeBusca = item.dataset.search.toLocaleLowerCase('pt-BR').includes(busca);
        const correspondeStatus = status === '' || item.dataset.status === status;
        item.hidden = !correspondeBusca || !correspondeStatus;
        if (!item.hidden) visiveis++;
    });
    semResultados.hidden = visiveis > 0;
}

filtroColaborador.addEventListener('input', filtrarColaboradores);
filtroStatus.addEventListener('change', filtrarColaboradores);
</script>
<script>
    document.querySelectorAll('input[name="telefone"], #edit_telefone').forEach(input => {
    input.addEventListener('input', e => {
        let x = e.target.value.replace(/\D/g, '').match(/(\d{0,2})(\d{0,5})(\d{0,4})/);
        e.target.value = !x[2] ? x[1] : '(' + x[1] + ') ' + x[2] + (x[3] ? '-' + x[3] : '');
    });
});
</script>
</body>
</html>
