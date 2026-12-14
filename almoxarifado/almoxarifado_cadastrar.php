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

    $sql_produto = "INSERT INTO almoxarifado_produtos (nome, local_setor, unidade_medida, estoque_minimo, codigo_patrimonio) VALUES (?, ?, ?, ?, ?)";
    
    $stmt = $conn->prepare($sql_produto);
    $stmt->bind_param("sssis", $nome, $local_setor, $unidade, $estoque_minimo, $patrimonio);
    
    if ($stmt->execute()) {
        $produto_id = $conn->insert_id;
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
        registrarLog(
            $conn,
            'Cadastrou o item ' . $nome . ' no setor ' . $local_setor,
            'almoxarifado_produtos',
            'Produto #' . $produto_id . '; setor ' . $local_setor . '; estoque mínimo ' . $estoque_minimo
        );
        header("Location: almoxarifado_dashboard.php?sucesso=1");
        exit;
    } else {
        die("Erro ao cadastrar: " . $conn->error);
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Novo Produto | Plus Mineral</title>
    <link rel="icon" type="image/png" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root {
            --ore: #C8A96E;
            --ore-dk: #A07840;
            --ink: #0D1117;
            --slate: #1A2233;
            --steel: #263248;
            --mist: #8899AA;
            --white: #F0F4F8;
            --danger: #D94F4F;
        }

        body {
            background-color: var(--ink);
            color: var(--white);
            font-family: 'Barlow', sans-serif;
            min-height: 100vh;
        }

        .panel-sigma {
            background: var(--slate);
            border: 1px solid var(--steel);
            border-radius: 4px;
            padding: 2rem;
            box-shadow: 0 4px 20px rgba(0,0,0,0.4);
        }

        .panel-title {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 1.6rem;
            color: var(--ore);
            text-transform: uppercase;
            letter-spacing: 1px;
            border-bottom: 2px solid var(--ore);
            padding-bottom: 0.5rem;
            margin-bottom: 2rem;
        }

        .form-label {
            color: var(--mist);
            text-transform: uppercase;
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: 0.5px;
        }

        .form-control, .form-select {
            background-color: rgba(0, 0, 0, 0.2);
            border: 1px solid var(--steel);
            color: var(--white);
            border-radius: 2px;
            padding: 0.6rem 1rem;
        }

        .form-control:focus, .form-select:focus {
            background-color: rgba(0, 0, 0, 0.3);
            border-color: var(--ore);
            color: var(--white);
            box-shadow: 0 0 0 0.25rem rgba(200, 169, 110, 0.1);
        }

        .btn-sigma {
            background: var(--ore);
            color: var(--ink);
            border: none;
            font-family: 'Barlow Condensed', sans-serif;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
            padding: 0.8rem 2rem;
            border-radius: 2px;
            transition: 0.3s;
        }

        .btn-sigma:hover {
            background: var(--ore-dk);
            transform: translateY(-2px);
        }

        .btn-sigma-outline {
            border: 1px solid var(--steel);
            color: var(--mist);
            background: transparent;
            text-transform: uppercase;
            font-family: 'Barlow Condensed', sans-serif;
            padding: 0.8rem 2rem;
        }

        .btn-sigma-outline:hover {
            border-color: var(--ore);
            color: var(--ore);
        }

        .dynamic-container {
            background: rgba(200, 169, 110, 0.05);
            border: 1px dashed var(--ore);
            padding: 1.5rem;
            border-radius: 4px;
            display: none;
        }

        .form-text { color: var(--mist); font-size: 0.7rem; }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
    <div class="container py-5">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="panel-sigma">
                    <h2 class="panel-title">
                        <i class="bi bi-box-seam me-2"></i>Novo Cadastro de Material
                    </h2>

                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                        
                        <div class="row g-4">
                            <div class="col-12">
                                <label class="form-label">Nome Completo do Produto</label>
                                <input type="text" name="nome" class="form-control" placeholder="Ex: BOTINA DE SEGURANÇA COM BIQUEIRA" required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Setor Responsável</label>
                                <select name="local_setor" id="select_setor" class="form-select" required>
                                    <option value="">Selecione o destino...</option>
                                    <option value="Almoxarifado">ALMOXARIFADO</option>
                                    <option value="Segurança do Trabalho">SEGURANÇA DO TRABALHO (EPI)</option>
                                    <option value="Ferramentas">FERRAMENTAS (PATRIMÔNIO)</option>
                                </select>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">Unidade</label>
                                <select name="unidade_medida" class="form-select">
                                    <option value="UN">UNIDADE</option>
                                    <option value="PAR">PAR</option>
                                    <option value="CX">CAIXA</option>
                                    <option value="KG">QUILO</option>
                                </select>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">Estoque Mínimo</label>
                                <input type="number" name="estoque_minimo" class="form-control" value="5" min="0">
                            </div>

                            <div class="col-12" id="container_ca">
                                <div class="dynamic-container">
                                    <label class="form-label text-ore">Certificados de Aprovação (CA)</label>
                                    <input type="text" name="codigo_ca" class="form-control" placeholder="Ex: 15000, 15001">
                                    <div class="form-text">Para múltiplos CAs, separe por vírgula.</div>
                                    <div class="mt-3">
                                        <label class="form-label text-ore">Validade (dias)</label>
                                        <input type="number" name="validade_dias" class="form-control" placeholder="Ex: 180" min="1">
                                        <div class="form-text">Prazo de validade do EPI em dias a partir da data de entrega.</div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12" id="container_patrimonio">
                                <div class="dynamic-container">
                                    <label class="form-label text-ore">Código de Patrimônio / Série</label>
                                    <input type="text" name="codigo_patrimonio" class="form-control" placeholder="Ex: PM-FER-001">
                                </div>
                            </div>

                            <div class="col-12">
                                <label class="form-label">Grade de Tamanhos</label>
                                <input type="text" name="tamanhos" class="form-control" placeholder="Ex: P, M, G ou 38, 40, 42">
                                <div class="form-text">Deixe em branco para itens sem variação (Tamanho Único).</div>
                            </div>

                            <div class="col-12 mt-5 d-flex flex-column flex-md-row gap-3">
                                <button type="submit" class="btn-sigma">
                                    <i class="bi bi-save me-2"></i>Salvar Produto
                                </button>
                                <a href="almoxarifado_dashboard.php" class="btn-sigma-outline text-center">
                                    Voltar
                                </a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
    const selectSetor = document.getElementById('select_setor');
    const containerCA = document.getElementById('container_ca').firstElementChild;
    const containerPatrimonio = document.getElementById('container_patrimonio').firstElementChild;

    selectSetor.addEventListener('change', function() {
        document.getElementById('container_ca').style.display = 'none';
        document.getElementById('container_patrimonio').style.display = 'none';

        if (this.value === 'Segurança do Trabalho') {
            document.getElementById('container_ca').style.display = 'block';
        } else if (this.value === 'Ferramentas') {
            document.getElementById('container_patrimonio').style.display = 'block';
        }
    });
    </script>
</body>
</html>