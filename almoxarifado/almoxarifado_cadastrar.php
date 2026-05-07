<?php
require_once('../auth.php'); 
require_once(__DIR__ . '/../cfg/config.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        exit('Requisição inválida. Atualize a página e tente novamente.');
    }

    $nome = sanitizeInput($_POST['nome'] ?? '');
    $local_setor = sanitizeInput($_POST['local_setor'] ?? 'Almoxarifado');
    $unidade = sanitizeInput($_POST['unidade_medida'] ?? 'UN');
    $estoque_minimo = filter_var($_POST['estoque_minimo'] ?? 0, FILTER_VALIDATE_INT);
    if ($estoque_minimo === false || $estoque_minimo < 0) {
        $estoque_minimo = 0;
    }

    $patrimonio = !empty($_POST['codigo_patrimonio']) ? sanitizeInput($_POST['codigo_patrimonio']) : 'N/A';
    $cas_raw = !empty($_POST['codigo_ca']) ? sanitizeInput($_POST['codigo_ca']) : 'N/A';
    $cas_array = array_filter(array_map('trim', explode(',', $cas_raw)));

    $tamanhos_raw = !empty($_POST['tamanhos']) ? sanitizeInput($_POST['tamanhos']) : 'Único';
    $tamanhos_array = array_filter(array_map('trim', explode(',', $tamanhos_raw)));

    // 1. Inserir Produto (Removido codigo_produto da query manual)
    $sql_produto = "INSERT INTO almoxarifado_produtos 
                    (nome, local_setor, unidade_medida, estoque_minimo, codigo_patrimonio) 
                    VALUES (?, ?, ?, ?, ?)";
    
    $stmt = $conn->prepare($sql_produto);
    // Tipos ajustados para "sssis"
    $stmt->bind_param("sssis", $nome, $local_setor, $unidade, $estoque_minimo, $patrimonio);
    
    if ($stmt->execute()) {
        // Pega o ID que o banco acabou de gerar automaticamente
        $produto_id = $conn->insert_id;
        
        // 2. Inserir Grade
        $sql_grade = "INSERT IGNORE INTO almoxarifado_estoque (produto_id, tamanho, codigo_ca, quantidade) VALUES (?, ?, ?, 0)";
        $stmt_g = $conn->prepare($sql_grade);

        foreach ($cas_array as $ca) {
            foreach ($tamanhos_array as $tam) {
                if (!empty($tam) && !empty($ca)) {
                    $stmt_g->bind_param("iss", $produto_id, $tam, $ca);
                    $stmt_g->execute();
                }
            }
        }
        
        header("Location: almoxarifado_dashboard.php?sucesso=1");
        exit;
    } else {
        echo "Erro: " . $conn->error;
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Novo Produto | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        .card { border-radius: 12px; }
        .card-header { border-radius: 12px 12px 0 0 !important; }
        #container_ca, #container_patrimonio { display: none; }
    </style>
</head>
<body class="bg-light">
    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="card shadow-sm border-0 mb-5">
                    <div class="card-header bg-dark text-white p-3">
                        <h5 class="mb-0"><i class="bi bi-box-seam me-2"></i>Cadastrar Item no Estoque</h5>
                    </div>
                    <div class="card-body p-4">
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                            <div class="row g-3">
                                <div class="col-md-12">
                                    <label class="form-label fw-bold small">Nome do Produto</label>
                                    <input type="text" name="nome" class="form-control form-control-lg" placeholder="Ex: Luva Anticorte" required>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label fw-bold small">Setor Responsável</label>
                                    <select name="local_setor" id="select_setor" class="form-select" required>
                                        <option value="">Selecione...</option>
                                        <option value="Almoxarifado">Almoxarifado</option>
                                        <option value="Segurança do Trabalho">Segurança do Trabalho (EPI)</option>
                                        <option value="Ferramentas">Ferramentas (Patrimônio)</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold small">Unidade de Medida</label>
                                    <select name="unidade_medida" class="form-select">
                                        <option value="UN">Unidade (UN)</option>
                                        <option value="PAR">Par (PR)</option>
                                        <option value="CX">Caixa (CX)</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold small text-danger">Mínimo para Alerta</label>
                                    <input type="number" name="estoque_minimo" class="form-control border-danger" value="5" min="0">
                                </div>

                                <div class="col-12" id="container_ca">
                                    <div class="p-3 border rounded bg-white shadow-sm border-primary">
                                        <label class="form-label fw-bold text-primary"><i class="bi bi-shield-check me-1"></i>Certificados de Aprovação (CA)</label>
                                        <input type="text" name="codigo_ca" class="form-control" placeholder="Ex: 15000, 15001">
                                        <div class="form-text">Separe por vírgula se houver vários.</div>
                                    </div>
                                </div>

                                <div class="col-12" id="container_patrimonio">
                                    <div class="p-3 border rounded bg-white shadow-sm border-primary">
                                        <label class="form-label fw-bold text-primary"><i class="bi bi-tag me-1"></i>Código de Patrimônio</label>
                                        <input type="text" name="codigo_patrimonio" class="form-control" placeholder="Ex: PM-FUR-001">
                                    </div>
                                </div>

                                <div class="col-12">
                                    <div class="p-3 border rounded bg-white shadow-sm">
                                        <label class="form-label fw-bold"><i class="bi bi-rulers me-1"></i>Grade de Tamanhos</label>
                                        <input type="text" name="tamanhos" class="form-control" placeholder="Ex: P, M, G ou 38, 40">
                                        <div class="form-text">Deixe vazio para "Tamanho Único".</div>
                                    </div>
                                </div>

                                <div class="col-12 mt-4 d-flex gap-2">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                    <button type="submit" class="btn btn-success px-5 fw-bold py-2">
                                        <i class="bi bi-check-lg me-1"></i> FINALIZAR CADASTRO
                                    </button>
                                    <a href="almoxarifado_dashboard.php" class="btn btn-outline-secondary px-4 py-2">Cancelar</a>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
    const selectSetor = document.getElementById('select_setor');
    const containerCA = document.getElementById('container_ca');
    const containerPatrimonio = document.getElementById('container_patrimonio');

    selectSetor.addEventListener('change', function() {
        containerCA.style.display = 'none';
        containerPatrimonio.style.display = 'none';

        if (this.value === 'Segurança do Trabalho') {
            containerCA.style.display = 'block';
        } else if (this.value === 'Ferramentas') {
            containerPatrimonio.style.display = 'block';
        }
    });
    </script>
</body>
</html>
