<?php
require_once('../auth.php');
checkPageAccess($acesso_dp);
require_once(__DIR__ . '/../cfg/config.php');

$cargo_modelos = array_unique(array_merge(
    $acesso_master,
    $acesso_gerencial,
    $acesso_administrativo,
    $acesso_dp,
    $acesso_qualidade,
    $acesso_supervisao,
    $acesso_seguranca,
    $acesso_lideranca,
    $acesso_operacional,
    $acesso_logistico,
    $acesso_tecnico,
    $acesso_mecanica,
    $acesso_eletrica,
    $acesso_almoxarife,
    $acesso_restrito
));
sort($cargo_modelos, SORT_STRING | SORT_FLAG_CASE);

if (isset($_GET['seed_auth_cargos'])) {
    $stmtSeed = $conn->prepare("INSERT IGNORE INTO rh_cargos_competencias (nome_cargo, requisitos_json) VALUES (?, ?)");
    $default_requisitos = [
        'escolaridade' => ['nivel' => 'Ensino Médio', 'curso' => '', 'tipo' => 'Obrigatório'],
        'cnh' => ['categoria' => '', 'tipo' => 'Desejável'],
        'nrs' => ['lista' => '', 'tipo' => 'Desejável'],
        'cursos_complementares' => []
    ];
    foreach ($cargo_modelos as $cargo_padrao) {
        $requisitos_json = json_encode($default_requisitos, JSON_UNESCAPED_UNICODE);
        $stmtSeed->bind_param('ss', $cargo_padrao, $requisitos_json);
        $stmtSeed->execute();
    }
    header('Location: rh_gestao_cargos.php?imported=1');
    exit();
}

// Processar exclusão se necessário
if (isset($_GET['delete'])) {
    $stmt_del = $conn->prepare("DELETE FROM rh_cargos_competencias WHERE id = ?");
    $stmt_del->bind_param("i", $_GET['delete']);
    $stmt_del->execute();
    header("Location: rh_gestao_cargos.php");
    exit();
}

$cargos = $conn->query("SELECT * FROM rh_cargos_competencias ORDER BY nome_cargo ASC");
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Plus Mineral | Gestão de Cargos</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root { --plus-primary: #004d4d; --plus-bg: #f4f7f6; }
        body { background-color: var(--plus-bg); font-family: 'Inter', sans-serif; }
        .card-cargo { border: none; border-radius: 15px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        .btn-plus { background-color: var(--plus-primary); color: white; border-radius: 50px; }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h2 class="fw-bold text-dark mb-1">Matriz de <span class="text-primary">Competências</span></h2>
        <p class="text-muted mb-0">Defina os requisitos que a IA deve cobrar dos candidatos.</p>
    </div>
    
    <div class="d-flex gap-2">
        <a href="gestao_dp.php" class="btn btn-outline-secondary rounded-pill px-3 d-flex align-items-center">
            <i class="bi bi-arrow-left me-2"></i> Voltar
        </a>

        <a href="?seed_auth_cargos=1" class="btn btn-outline-success rounded-pill px-4 d-flex align-items-center">
            <i class="bi bi-download me-2"></i> Importar cargos padrão
        </a>

        <button class="btn btn-primary rounded-pill px-4 d-flex align-items-center" data-bs-toggle="modal" data-bs-target="#modalCargo">
            <i class="bi bi-plus-lg me-2"></i> Novo Cargo
        </button>
    </div>
</div>

<?php if (isset($_GET['imported'])): ?>
<div class="container px-5">
    <div class="alert alert-success rounded-4 shadow-sm mt-4" role="alert">
        <strong>Cargos padrão importados com sucesso.</strong> Atualize a página para ver a matriz completa.
    </div>
</div>
<?php endif; ?>

    <div class="card card-cargo p-4 shadow-sm border-0">
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead class="table-light">
                <tr>
                    <th>Nome do Cargo</th>
                    <th>Escolaridade & CNH</th>
                    <th>Cursos & NRs</th>
                    <th class="text-end">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php while($c = $cargos->fetch_assoc()): 
                    // Decodifica os requisitos para exibir na tabela
                    $req = json_decode($c['requisitos_json'], true);
                ?>
                <tr>
                    <td>
                        <div class="fw-bold text-dark"><?php echo $c['nome_cargo']; ?></div>
                        <small class="text-primary">ID: #<?php echo $c['id']; ?></small>
                    </td>
                    <td>
                        <span class="badge bg-light text-dark border"><?php echo $req['escolaridade']['nivel']; ?></span><br>
                        <small class="text-muted">CNH: <?php echo $req['cnh']['categoria'] ?: 'N/A'; ?></small>
                    </td>
                    <td>
                        <?php if(!empty($req['nrs']['lista'])): ?>
                            <span class="badge bg-info-subtle text-info border border-info-subtle">
                                <i class="bi bi-shield-check"></i> <?php echo $req['nrs']['lista']; ?>
                            </span>
                        <?php endif; ?>
                        <div class="small text-muted">
                            <?php echo count($req['cursos_complementares']); ?> curso(s) cadastrado(s)
                        </div>
                    </td>
                    <td class="text-end">
                        <div class="btn-group">
                            <button type="button" 
                                    class="btn btn-sm btn-outline-primary" 
                                    onclick='editarCargo(<?php echo json_encode($c); ?>)'>
                                <i class="bi bi-pencil-square"></i> Editar
                            </button>
                            
                            <a href="?delete=<?php echo $c['id']; ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Excluir este cargo?')">
                                <i class="bi bi-trash"></i>
                            </a>
                        </div>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="modalCargo" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form action="processar_cargo.php" method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Configurar Requisitos do Cargo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="card border-0 bg-light mb-4">
                    <div class="card-body">
                        <label class="form-label fw-bold">Nome do Cargo</label>
                        <input type="text" list="cargoDatalist" name="nome_cargo" class="form-control" required>
                        <datalist id="cargoDatalist">
                            <?php foreach ($cargo_modelos as $modelo): ?>
                                <option value="<?php echo htmlspecialchars($modelo, ENT_QUOTES, 'UTF-8'); ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                        <div class="form-text">Selecione um cargo existente ou digite outro cargo autorizado.</div>
                    </div>
                </div>

                <div class="card border-0 bg-light mb-4">
                    <div class="card-header bg-white border-0">
                        <h6 class="mb-0 fw-bold">Escolaridade</h6>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <label class="form-label">Nível</label>
                                <select name="escolaridade" id="escolaridade" class="form-select" onchange="toggleCurso()">
                                    <option value="Ensino Fundamental">Ensino Fundamental</option>
                                    <option value="Ensino Médio">Ensino Médio</option>
                                    <option value="Técnico">Técnico</option>
                                    <option value="Superior">Ensino Superior</option>
                                </select>
                            </div>
                            <div class="col-md-6" id="divCurso" style="display:none;">
                                <label class="form-label">Curso Específico</label>
                                <input type="text" name="curso_superior" class="form-control" placeholder="Ex: Engenharia Civil">
                            </div>
                        </div>
                        <div class="mt-3">
                            <label class="form-label">Prioridade</label>
                            <select name="escolaridade_tipo" class="form-select">
                                <option value="Obrigatório">Obrigatório</option>
                                <option value="Desejável">Desejável</option>
                                <option value="N/A">N/A</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="card border-0 bg-light mb-4">
                    <div class="card-header bg-white border-0">
                        <h6 class="mb-0 fw-bold">CNH</h6>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <label class="form-label">Categoria</label>
                                <input type="text" name="cnh_cat" class="form-control" placeholder="Ex: B, D, E">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Prioridade</label>
                                <select name="cnh_tipo" class="form-select">
                                    <option value="Obrigatório">Obrigatório</option>
                                    <option value="Desejável">Desejável</option>
                                    <option value="N/A">N/A</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card border-0 bg-light mb-4">
                    <div class="card-header bg-white border-0">
                        <h6 class="mb-0 fw-bold">NRs</h6>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <label class="form-label">Normas</label>
                                <input type="text" name="nrs" class="form-control" placeholder="Ex: NR-10, NR-35">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Prioridade</label>
                                <select name="nrs_tipo" class="form-select">
                                    <option value="Obrigatório">Obrigatório</option>
                                    <option value="Desejável">Desejável</option>
                                    <option value="N/A">N/A</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card border-0 bg-light">
                    <div class="card-header bg-white border-0 d-flex justify-content-between align-items-center">
                        <h6 class="mb-0 fw-bold">Cursos Complementares</h6>
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="addCurso()">
                            <i class="bi bi-plus-circle"></i> Adicionar
                        </button>
                    </div>
                    <div class="card-body">
                        <div id="containerCursos">
                            <div class="row g-2 mb-2 curso-item">
                                <div class="col-md-8">
                                    <input type="text" name="cursos_extras[]" class="form-control" placeholder="Ex: Operador de Empilhadeira">
                                </div>
                                <div class="col-md-3">
                                    <select name="cursos_tipo[]" class="form-select">
                                        <option value="Obrigatório">Obrigatório</option>
                                        <option value="Desejável">Desejável</option>
                                    </select>
                                </div>
                                <div class="col-md-1">
                                    <button type="button" class="btn btn-outline-danger w-100" onclick="removeCurso(this)">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary w-100 rounded-pill">Salvar Matriz do Cargo</button>
            </div>
        </form>
    </div>
</div>

<script>
    function toggleCurso() {
        const esc = document.getElementById('escolaridade').value;
        document.getElementById('divCurso').style.display = (esc === 'Superior') ? 'block' : 'none';
    }

    function addCurso() {
        const container = document.getElementById('containerCursos');
        const div = document.createElement('div');
        div.className = 'row g-2 mb-2 curso-item';
        div.innerHTML = `
            <div class="col-md-8">
                <input type="text" name="cursos_extras[]" class="form-control" placeholder="Outro curso...">
            </div>
            <div class="col-md-3">
                <select name="cursos_tipo[]" class="form-select">
                    <option value="Obrigatório">Obrigatório</option>
                    <option value="Desejável">Desejável</option>
                </select>
            </div>
            <div class="col-md-1">
                <button type="button" class="btn btn-outline-danger w-100" onclick="removeCurso(this)"><i class="bi bi-trash"></i></button>
            </div>
        `;
        container.appendChild(div);
    }

    function removeCurso(btn) {
        const items = document.querySelectorAll('.curso-item');
        if (items.length > 1) {
            btn.closest('.curso-item').remove();
        } else {
            alert("Pelo menos um campo de curso deve ser mantido.");
        }
    }
</script>
<script>
    function editarCargo(dados) {
    // 1. Muda o título do modal e o campo de ação (caso queira usar o mesmo modal para criar/editar)
    const modal = new bootstrap.Modal(document.getElementById('modalCargo'));
    const form = document.querySelector('#modalCargo form');
    
    // Adiciona um campo oculto para o ID (necessário para o UPDATE no SQL)
    let inputId = form.querySelector('input[name="id_cargo"]');
    if (!inputId) {
        inputId = document.createElement('input');
        inputId.type = 'hidden';
        inputId.name = 'id_cargo';
        form.appendChild(inputId);
    }
    inputId.value = dados.id;

    const r = JSON.parse(dados.requisitos_json);

    // 2. Preenche campos simples
    form.querySelector('input[name="nome_cargo"]').value = dados.nome_cargo;
    form.querySelector('select[name="escolaridade"]').value = r.escolaridade.nivel;
    form.querySelector('input[name="curso_superior"]').value = r.escolaridade.curso;
    form.querySelector('select[name="escolaridade_tipo"]').value = r.escolaridade.tipo;
    
    form.querySelector('input[name="cnh_cat"]').value = r.cnh.categoria;
    form.querySelector('select[name="cnh_tipo"]').value = r.cnh.tipo;
    
    form.querySelector('input[name="nrs"]').value = r.nrs.lista;
    form.querySelector('select[name="nrs_tipo"]').value = r.nrs.tipo;

    // 3. Gerencia os Cursos Complementares
    const container = document.getElementById('containerCursos');
    container.innerHTML = ''; // Limpa os campos atuais

    if (r.cursos_complementares && r.cursos_complementares.length > 0) {
        r.cursos_complementares.forEach(curso => {
            const div = document.createElement('div');
            div.className = 'row g-2 mb-2 curso-item';
            div.innerHTML = `
                <div class="col-md-8">
                    <input type="text" name="cursos_extras[]" class="form-control" value="${curso.nome}">
                </div>
                <div class="col-md-3">
                    <select name="cursos_tipo[]" class="form-select">
                        <option value="Obrigatório" ${curso.tipo === 'Obrigatório' ? 'selected' : ''}>Obrigatório</option>
                        <option value="Desejável" ${curso.tipo === 'Desejável' ? 'selected' : ''}>Desejável</option>
                    </select>
                </div>
                <div class="col-md-1">
                    <button type="button" class="btn btn-outline-danger w-100" onclick="removeCurso(this)"><i class="bi bi-trash"></i></button>
                </div>
            `;
            container.appendChild(div);
        });
    } else {
        addCurso(); // Adiciona um campo vazio se não houver cursos
    }

    toggleCurso(); // Ajusta visibilidade do campo "Qual curso?"
    modal.show();
}
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
