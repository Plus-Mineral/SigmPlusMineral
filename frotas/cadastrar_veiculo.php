<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

// SEGURANÇA: Apenas ADM, Developer e Gestão Administrativa
if (!in_array($_SESSION['funcao'], ['Developer', 'Gestor de Contrato', 'Cordenador Administrativo', 'Analista de Facilities', 'Analista de Sistemas'])) {
    header("Location: dashboard.php?erro=acesso_negado");
    exit();
}

$mensagem = "";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $mensagem = "<div class='alert alert-danger shadow-sm border-0'><i class='bi bi-lock-fill me-2'></i>Requisição inválida. Atualize a página e tente novamente.</div>";
    } else {
        $placa          = strtoupper(sanitizeInput($_POST['placa'] ?? ''));
        $prefixo        = sanitizeInput($_POST['prefixo'] ?? '');
        $modelo         = sanitizeInput($_POST['modelo'] ?? '');
        $locadora       = sanitizeInput($_POST['locadora'] ?? '');
        $km_atual       = filter_var($_POST['km_atual'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['default' => 0]]);
        $vencimento     = !empty($_POST['vencimento']) ? validateDate($_POST['vencimento']) : null;
        $data_itaminas  = !empty($_POST['data_vistoria_itaminas']) ? validateDate($_POST['data_vistoria_itaminas']) : null;
        $venc_itaminas  = !empty($_POST['vencimento_vistoria_itaminas']) ? validateDate($_POST['vencimento_vistoria_itaminas']) : null;

    $sql = "INSERT INTO frota_alugada 
            (placa, prefixo, modelo, locadora, km_atual, vencimento_contrato, data_vistoria_itaminas, vencimento_vistoria_itaminas) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ssssisss", $placa, $prefixo, $modelo, $locadora, $km_atual, $vencimento, $data_itaminas, $venc_itaminas);

    if ($stmt->execute()) {
                  $mensagem = "<div class='alert alert-success shadow-sm border-0'><i class='bi bi-check-circle-fill me-2'></i>Veículo <strong>" . htmlspecialchars($placa, ENT_QUOTES, 'UTF-8') . "</strong> registrado com sucesso!</div>";
    } else {
        $mensagem = "<div class='alert alert-danger shadow-sm border-0'><i class='bi bi-exclamation-triangle-fill me-2'></i>Erro: Placa já cadastrada ou falha na conexão com o banco.</div>";
    }
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cadastro Frota Alugada | SIGM</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root { --plus-dark: #073532; --plus-gold: #b08d57; }
        body { background: #f4f7f6; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .form-card { border-radius: 15px; border: none; }
        .section-title { 
            font-size: 0.85rem; 
            color: var(--plus-gold); 
            font-weight: bold; 
            text-transform: uppercase; 
            margin-bottom: 20px; 
            border-bottom: 1px solid #e0e0e0; 
            padding-bottom: 5px;
            letter-spacing: 1px;
        }
        .btn-plus { background-color: var(--plus-dark); color: white; }
        .btn-plus:hover { background-color: #0a4d49; color: white; }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-9">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h3 class="fw-bold mb-0"><i class="bi bi-truck text-dark me-2"></i>Novo Veículo Alugado</h3>
                    <p class="text-muted small">Preencha os dados abaixo para integrar o veículo à frota.</p>
                </div>
                <a href="frota.php" class="btn btn-outline-secondary btn-sm shadow-sm">
                    <i class="bi bi-arrow-left me-1"></i> Voltar à Lista
                </a>
            </div>

            <?= $mensagem ?>

            <div class="card form-card shadow-sm p-4">
                <form method="POST">
                    
                     <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                    
                    <div class="section-title">Informações Técnicas do Veículo</div>
                    <div class="row g-3 mb-4">
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Placa</label>
                            <input type="text" name="placa" class="form-control" placeholder="ABC-1234" required maxlength="8" style="text-transform: uppercase;">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Prefixo Interno</label>
                            <input type="text" name="prefixo" class="form-control" placeholder="Ex: LOC-01">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">Modelo/Ano</label>
                            <input type="text" name="modelo" class="form-control" placeholder="Ex: Hilux 2024" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-bold">KM Inicial</label>
                            <input type="number" name="km_atual" class="form-control" value="0" required>
                        </div>
                    </div>

                    <div class="section-title">Dados da Locação</div>
                    <div class="row g-3 mb-4">
                        <div class="col-md-7">
                            <label class="form-label small fw-bold">Empresa Locadora</label>
                            <input type="text" name="locadora" class="form-control" placeholder="Ex: Localiza, Movida, Unidas..." required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-bold">Vencimento do Contrato</label>
                            <input type="date" name="vencimento" class="form-control" required>
                        </div>
                    </div>

                    <div class="section-title text-primary">Controle de Vistoria Itaminas</div>
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Data da Última Vistoria</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light"><i class="bi bi-calendar-check"></i></span>
                                <input type="date" name="data_vistoria_itaminas" class="form-control">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Data de Vencimento da Vistoria</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-danger"><i class="bi bi-calendar-x"></i></span>
                                <input type="date" name="vencimento_vistoria_itaminas" class="form-control">
                            </div>
                        </div>
                    </div>

                    <hr class="my-4 opacity-25">

                    <div class="d-flex justify-content-end">
                        <button type="reset" class="btn btn-light me-2 px-4">Limpar</button>
                        <button type="submit" class="btn btn-plus px-5 fw-bold shadow-sm">
                            <i class="bi bi-check-circle me-2"></i> Finalizar Cadastro
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>