<?php
require_once('../auth.php');
checkPageAccess($acesso_dp); 

require_once(__DIR__ . '/../cfg/config.php');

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
$sql_listagem = "SELECT *, 
    DATE_ADD(data_contratacao, INTERVAL 90 DAY) as fim_experiencia,
    DATEDIFF(DATE_ADD(data_contratacao, INTERVAL 90 DAY), CURDATE()) as dias_restantes
    FROM usuarios 
    WHERE 1=1 " . sqlFiltroVisibilidade() . " 
    ORDER BY status_conta ASC, nome_completo ASC";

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
            <a href="../dp/rh_analise_ia.php" class="btn btn-plus rounded-pill px-4 shadow-sm text-decoration-none">
                <i class="bi bi-robot me-2"></i> Triagem com IA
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
                        <td class="text-center pe-4">
                            <button class="btn btn-sm btn-white border shadow-sm px-3 rounded-pill" onclick='abrirModal(<?= json_encode($u) ?>)'>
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
                            <optgroup label="Gestão e Estratégia">
                                <option value="Diretor">Diretor</option>
                                <option value="Gestor de Contrato">Gestor de Contrato</option>
                                <option value="Consultor de Engenharia">Consultor de Engenharia</option>
                            </optgroup>
                            <optgroup label="Engenharia e Segurança">
                                <option value="Engenheiro Mecânico">Engenheiro Mecânico</option>
                                <option value="Engenheiro de Segurança do Trabalho">Engenheiro de Segurança do Trabalho</option>
                                <option value="Analista de Qualidade">Analista de Qualidade</option>
                            </optgroup>
                            <optgroup label="Administrativo e Facilities">
                                <option value="Cordenador Administrativo">Cordenador Administrativo</option>
                                <option value="Analista de Facilities">Analista de Facilities</option>
                                <option value="Analista de Sistemas">Analista de Sistemas</option>
                                <option value="Auxiliar Administrativo">Auxiliar Administrativo</option>
                                <option value="Almoxarife">Almoxarife</option>
                            </optgroup>
                            <optgroup label="Operação e Liderança">
                                <option value="Supervisor de Produção">Supervisor de Produção</option>
                                <option value="Líder de Produção">Líder de Produção</option>
                                <option value="Controlador de Sala">Controlador de Sala</option>
                                <option value="Operador de Produção">Operador de Produção</option>
                            </optgroup>
                            <optgroup label="Manutenção e Técnico">
                                <option value="Técnico Mecânico">Técnico Mecânico</option>
                                <option value="Mêcanico">Mêcanico</option>
                                <option value="Eletricista">Eletricista</option>
                            </optgroup>
                            <option value="Terceiros">Terceiros</option>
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
                             <optgroup label="Gestão e Estratégia">
                                <option value="Diretor">Diretor</option>
                                <option value="Gestor de Contrato">Gestor de Contrato</option>
                                <option value="Consultor de Engenharia">Consultor de Engenharia</option>
                            </optgroup>
                            <optgroup label="Engenharia e Segurança">
                                <option value="Engenheiro Mecânico">Engenheiro Mecânico</option>
                                <option value="Engenheiro de Segurança do Trabalho">Engenheiro de Segurança do Trabalho</option>
                                <option value="Analista de Qualidade">Analista de Qualidade</option>
                            </optgroup>
                            <optgroup label="Administrativo e Facilities">
                                <option value="Cordenador Administrativo">Cordenador Administrativo</option>
                                <option value="Analista de Facilities">Analista de Facilities</option>
                                <option value="Analista de Sistemas">Analista de Sistemas</option>
                                <option value="Auxiliar Administrativo">Auxiliar Administrativo</option>
                                <option value="Almoxarife">Almoxarife</option>
                            </optgroup>
                            <optgroup label="Operação e Liderança">
                                <option value="Supervisor de Produção">Supervisor de Produção</option>
                                <option value="Líder de Produção">Líder de Produção</option>
                                <option value="Controlador de Sala">Controlador de Sala</option>
                                <option value="Operador de Produção">Operador de Produção</option>
                            </optgroup>
                            <optgroup label="Manutenção e Técnico">
                                <option value="Técnico Mecânico">Técnico Mecânico</option>
                                <option value="Mêcanico">Mêcanico</option>
                                <option value="Eletricista">Eletricista</option>
                            </optgroup>
                            <option value="Terceiros">Terceiros</option>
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
