<?php
require_once('../auth.php');
checkPageAccess($acesso_dp); 

require_once(__DIR__ . '/../cfg/config.php');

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

// Seed cargos se vazio
$check_cargos = $conn->query("SELECT COUNT(*) AS cnt FROM cargos");
$row_cargos = $check_cargos->fetch_assoc();
if ((int)$row_cargos['cnt'] === 0) {
    $defaults = [
        ['Developer',1,1,1,1,1,1,1,1,1,1,1,1,1,1,0,1],
        ['Analista de Sistemas',1,1,1,1,1,1,1,1,1,1,1,0,0,1,0,1],
        ['Diretor',0,1,1,0,1,1,0,1,1,1,0,0,0,0,0,1],
        ['Gestor de Contrato',0,1,1,0,1,1,0,1,1,1,0,0,0,0,0,1],
        ['Consultor de Engenharia',0,1,0,0,1,1,0,1,1,1,1,0,0,0,0,0],
        ['Engenheiro Mecânico',0,1,0,0,0,0,0,0,0,1,1,0,0,0,0,0],
        ['Engenheiro de Segurança do Trabalho',0,1,0,0,0,0,1,0,0,1,1,0,0,1,0,1],
        ['Cordenador Administrativo',0,1,1,1,1,1,1,1,1,1,1,0,0,1,0,1],
        ['Supervisor de Produção',0,1,0,0,1,1,0,1,1,1,1,0,0,0,0,0],
        ['Cordenador de Facilities',0,1,1,0,0,1,0,1,1,1,1,0,0,1,0,1],
        ['Cordenador de Planejamento de Produção',0,1,1,0,0,1,0,1,1,1,1,0,0,1,0,1],
        ['Cordenador de Processos',0,1,1,0,0,1,0,1,1,1,1,0,0,1,0,1],
        ['Analista de Facilities',0,0,1,0,0,0,0,0,0,1,0,0,0,0,0,0],
        ['Auxiliar Administrativo',0,0,0,1,0,0,0,0,0,0,0,0,0,1,0,0],
        ['Analista de Qualidade',0,0,0,0,1,1,0,0,1,1,1,0,0,0,0,0],
        ['Líder de Produção',0,0,0,0,0,0,0,1,1,1,0,0,0,0,0,0],
        ['Controlador de Sala',0,0,0,0,0,0,0,0,1,1,0,0,0,0,0,0],
        ['Operador de Produção',0,0,0,0,0,0,0,0,1,1,0,0,0,0,0,0],
        ['Almoxarife',0,0,0,0,0,0,0,0,0,1,0,0,0,1,0,0],
        ['Técnico Mecânico',0,0,0,0,0,0,0,0,0,1,0,1,0,0,0,0],
        ['Mêcanico',0,0,0,0,0,0,0,0,0,0,0,1,0,0,0,0],
        ['Eletricista',0,0,0,0,0,0,0,0,0,1,0,0,1,0,0,0],
        ['Técnico Eletricista',0,0,0,0,0,0,0,0,0,0,0,1,1,0,0,0],
        ['Terceiros',0,0,0,0,0,0,0,0,0,0,0,0,0,0,1,0],
        ['Assistente de Segurança do trabalho',0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0],
        ['Coordenador Administrativo',0,1,1,1,1,1,1,1,1,1,1,0,0,1,0,1],
        ['Coordenador Facilities',0,1,1,0,0,1,0,1,1,1,1,0,0,1,0,1],
        ['Coordenador de Planejamento de produção',0,1,1,0,0,1,0,1,1,1,1,0,0,1,0,1],
        ['Coordenador de Processo',0,1,1,0,0,1,0,1,1,1,1,0,0,1,0,1],
        ['Gestor do Contrato',0,1,1,0,1,1,0,1,1,1,0,0,0,0,0,1],
        ['Analista de Sistema',1,1,1,1,1,1,1,1,1,1,1,0,0,1,0,1],
        ['Coordenador de Segurança do Trabalho',0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0],
        ['Coordenador de projetos e implantação',0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0],
        ['Coordenador de Operações',0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0],
        ['Técnico de Segurança do Trabalho',0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0],
        ['Estagiário',0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0],
        ['Técnico de Mineração',0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0],
        ['Analista de Suprimentos',0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0],
        ['Analista de controle de Produção',0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0],
        ['Auxiliar de Produção',0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0],
        ['Operador de sala de controle',0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0],
        ['Auxiliar de Limpeza',0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0],
        ['Encarregado Mecânica',0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0],
        ['Mecânico de Manutenção',0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0],
        ['Soldador',0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0],
        ['Lubrificador',0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0],
        ['Encarregado Elétrica',0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0],
        ['Auxiliar de Elétrica',0,0,0,0,0,0,0,0,0,0,0,0,0,0,0,0],
    ];
    $stmt = $conn->prepare("INSERT IGNORE INTO cargos (nome, acesso_master, acesso_gerencial, acesso_administrativo, acesso_dp, acesso_qualidade, acesso_supervisao, acesso_seguranca, acesso_lideranca, acesso_operacional, acesso_logistico, acesso_tecnico, acesso_mecanica, acesso_eletrica, acesso_almoxarife, acesso_restrito, acesso_treinamentos) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    foreach ($defaults as $d) {
        $stmt->bind_param('siiiiiiiiiiiiiiii', $d[0], $d[1], $d[2], $d[3], $d[4], $d[5], $d[6], $d[7], $d[8], $d[9], $d[10], $d[11], $d[12], $d[13], $d[14], $d[15], $d[16]);
        $stmt->execute();
    }
    // Re-carregar cargos_disponiveis
    $cargos_disponiveis = [];
    $cargos_result = $conn->query("SELECT nome FROM cargos WHERE ativo = 1 ORDER BY nome");
    if ($cargos_result) {
        while ($c = $cargos_result->fetch_assoc()) {
            $cargos_disponiveis[] = $c['nome'];
        }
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
    sg.nome AS grupo_nome,
    sg.id AS grupo_id,
    sg.ges_numero AS grupo_ges
    FROM usuarios u
    LEFT JOIN colaborador_grupo cg ON cg.colaborador_id = u.id
    LEFT JOIN setores_grupos sg ON sg.id = cg.grupo_id
    WHERE 1=1 " . sqlFiltroVisibilidade('u') . " 
    ORDER BY u.status_conta ASC, u.nome_completo ASC";

$usuarios = $conn->query($sql_listagem);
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
            --plus-dark: #073532; 
            --plus-gold: #b08d57; 
            --plus-light: #f4f7f6;
        }
        body { background-color: var(--plus-light); font-family: 'Inter', sans-serif; color: #333; }
        .page-header { background: #fff; border-bottom: 2px solid var(--plus-gold); padding: 1.5rem 0; margin-bottom: 2rem; }
        .card-custom { border: none; border-radius: 15px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); }
        .table thead { background-color: #f8f9fa; border-bottom: 2px solid #eee; }
        .table th { font-size: 0.75rem; letter-spacing: 0.5px; color: var(--plus-dark); }
        .badge-turno { padding: 5px 12px; border-radius: 6px; font-weight: 700; font-size: 0.7rem; text-transform: uppercase; }
        .turno-A { background: #e3f2fd; color: #0d47a1; }
        .turno-B { background: #f1f8e9; color: #33691e; }
        .turno-C { background: #fff3e0; color: #e65100; }
        .turno-D { background: #f3e5f5; color: #4a148c; }
        .turno-Administrativo { background: #eceff1; color: #455a64; }
        .btn-plus { background-color: var(--plus-dark); color: white; border: none; transition: 0.3s; }
        .btn-plus:hover { background-color: #0a4d49; color: white; transform: translateY(-1px); }
        .modal-content { border-radius: 20px; border: none; }
        .modal-header-plus { background: var(--plus-dark); color: #fff; border-radius: 20px 20px 0 0; }
        .form-label { font-weight: 600; font-size: 0.85rem; color: var(--plus-dark); }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body class="pb-5">

<header class="page-header shadow-sm">
    <div class="container d-flex justify-content-between align-items-center">
        <div>
            <h3 class="fw-bold mb-0 text-dark">Gestão de <span style="color: var(--plus-gold);">Recursos Humanos</span></h3>
            <p class="text-muted small mb-0"><i class="bi bi-shield-check"></i> Controle de acesso e histórico de colaboradores</p>
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-plus rounded-pill px-4 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalCadastro">
                <i class="bi bi-person-plus-fill me-2"></i> Novo Colaborador
            </button>
            <button class="btn btn-outline-plus rounded-pill px-4 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalGrupos" style="border-color: var(--plus-gold); color: var(--plus-gold);">
                <i class="bi bi-diagram-3 me-2"></i> Grupos (GES)
            </button>
            <a href="../dp/rh_analise_ia.php" class="btn btn-plus rounded-pill px-4 shadow-sm text-decoration-none">
                <i class="bi bi-robot me-2"></i> Triagem com IA
            </a>
            <a href="aprd/index.php" class="btn btn-plus rounded-pill px-4 shadow-sm text-decoration-none">
                <i class="bi bi-shield-check me-2"></i> Análise APRD
            </a>
            <a href="rh_ranking.php" class="btn btn-plus rounded-pill px-4 shadow-sm text-decoration-none">
                <i class="bi bi-robot me-2"></i> Currículos analizados
            </a>
            
            <a href="../dashboard.php" class="btn btn-outline-secondary rounded-pill px-3">Voltar</a>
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

    <div class="card card-custom overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr class="text-secondary">
                        <th class="ps-4 py-3">COLABORADOR / MATRÍCULA</th>
                        <th>FUNÇÃO / CARGO</th>
                        <th class="text-center">TURNO</th>
                        <th>CONTRATAÇÃO</th>
                        <th>EXPERIÊNCIA (90D)</th>
                        <th>STATUS</th>
                        <th>GRUPO (GES)</th>
                        <th class="text-center pe-4">AÇÕES</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($u = $usuarios->fetch_assoc()): ?>
                    <tr>
                        <td class="ps-4">
                            <div class="d-flex align-items-center">
                                <div class="me-3" style="width: 40px; height: 40px; border-radius: 4px; overflow: hidden; border: 1px solid var(--plus-gold); flex-shrink:0;">
                                    <img src="<?= !empty($u['foto_perfil']) ? '../perfil/img/'.$u['foto_perfil'] : 'https://via.placeholder.com/40x40?text=+' ?>" style="width:100%;height:100%;object-fit:cover;" alt="Foto">
                                </div>
                                <div>
                                    <div class="fw-bold text-dark mb-0"><?= $u['nome_completo'] ?></div>
                                    <span class="text-muted" style="font-size: 0.75rem;">Matrícula: <strong><?= $u['matricula'] ?: '---' ?></strong></span>
                                </div>
                            </div>
                        </td>
                        <td><span class="text-secondary fw-semibold" style="font-size: 0.8rem;"><?= $u['funcao'] ?></span></td>
                        <td class="text-center">
                            <?php if(!empty($u['turno'])): ?>
                                <span class="badge-turno turno-<?= $u['turno'] ?> shadow-sm"><?= $u['turno'] ?></span>
                            <?php else: ?>
                                <span class="text-muted small">---</span>
                            <?php endif; ?>
                        </td>
                        <td style="font-size: 0.85rem;">
    <i class="bi bi-calendar-event me-1 text-muted"></i>
    <?= (!empty($u['data_contratacao'])) ? date('d/m/Y', strtotime($u['data_contratacao'])) : '---' ?>
</td>
                        <td>
                            <?php if($u['data_contratacao']): ?>
                                <div class="d-flex align-items-center justify-content-between">
                                    <div>
                                        <?php if($u['experiencia_tratada'] == 1): ?>
                                            <span class="badge bg-success bg-opacity-10 text-success rounded-pill px-3 border border-success border-opacity-25">
                                                <i class="bi bi-patch-check-fill me-1"></i> Efetivado
                                            </span>
                                        <?php else: ?>
                                            <small class="d-block <?= $u['dias_restantes'] < 0 ? 'text-danger' : 'text-warning' ?> fw-bold">
                                                <?= $u['dias_restantes'] < 0 ? 'Vencido' : 'Faltam '.$u['dias_restantes'].'d' ?>
                                            </small>
                                            <?php if(!empty($u['fim_experiencia'])): ?>
    <span class="text-muted" style="font-size: 0.65rem;">
        Até: <?= date('d/m/Y', strtotime($u['fim_experiencia'] ?? '')) ?>
    </span>
<?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                    <?php if($u['experiencia_tratada'] == 0 && $acesso_dp): ?>
                                        <a href="gestao_dp.php?efetivar_id=<?= $u['id'] ?>" class="btn btn-sm btn-outline-success border-0 ms-2 p-1" onclick="return confirm('Confirmar efetivação?')">
                                            <i class="bi bi-check-circle-fill fs-5"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <span class="text-muted small">---</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge rounded-pill <?= $u['status_conta'] == 'Ativo' ? 'bg-success' : 'bg-danger' ?> bg-opacity-10 text-<?= $u['status_conta'] == 'Ativo' ? 'success' : 'danger' ?> px-3 border <?= $u['status_conta'] == 'Ativo' ? 'border-success' : 'border-danger' ?> border-opacity-25">
                                <?= $u['status_conta'] ?>
                            </span>
                        </td>
                        <td>
                            <?php if (!empty($u['grupo_nome'])): ?>
                                <span class="badge bg-info bg-opacity-10 text-info-emphasis rounded-pill px-3 border border-info border-opacity-25" style="font-size:0.7rem;">
                                    GES <?= $u['grupo_ges'] ?> - <?= htmlspecialchars($u['grupo_nome']) ?>
                                </span>
                            <?php else: ?>
                                <span class="text-muted small">---</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center pe-4" style="min-width:130px;">
                            <button class="btn btn-sm btn-white border shadow-sm px-2 rounded-pill" onclick='abrirModalPromocao(<?= json_encode($u) ?>)' title="Promover">
                                <i class="bi bi-arrow-up-circle text-warning"></i>
                            </button>
                            <button class="btn btn-sm btn-white border shadow-sm px-2 rounded-pill" onclick='abrirModal(<?= json_encode($u) ?>)' title="Editar">
                                <i class="bi bi-pencil-square text-dark"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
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
