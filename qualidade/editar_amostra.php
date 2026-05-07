<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// 1. BUSCA OS DADOS ATUAIS DA AMOSTRA
$sql = "SELECT * FROM qualidade WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $id);
$stmt->execute();
$amostra = $stmt->get_result()->fetch_assoc();

if (!$amostra) {
    header("Location: listar_amostras.php?msg=notfound");
    exit;
}

// 2. PROCESSA A ATUALIZAÇÃO
$mensagem = "";
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $mensagem = "Requisição inválida. Atualize a página e tente novamente.";
    } else {
        $data_amostra = sanitizeInput($_POST['data_amostra']);
        $hora_amostra = sanitizeInput($_POST['hora_amostra']);
        $concentrado_fe = filter_var($_POST['concentrado_fe'], FILTER_VALIDATE_FLOAT);
        $concentrado_si = filter_var($_POST['concentrado_si'], FILTER_VALIDATE_FLOAT);
        $alimentacao_fe = filter_var($_POST['alimentacao_fe'], FILTER_VALIDATE_FLOAT);
        $rejeito_fe = filter_var($_POST['rejeito_fe'], FILTER_VALIDATE_FLOAT);

        if ($concentrado_fe !== false && $concentrado_si !== false && $alimentacao_fe !== false && $rejeito_fe !== false) {
            $sql_update = "UPDATE qualidade SET 
                            data_amostra = ?,
                    hora_amostra = ?, 
                    concentrado_fe = ?, 
                    concentrado_si = ?, 
                    alimentacao_fe = ?, 
                    rejeito_fe = ? 
                   WHERE id = ?";
    
    $stmt_up = $conn->prepare($sql_update);
    $stmt_up->bind_param("ssddddi", $data_amostra, $hora_amostra, $concentrado_fe, $concentrado_si, $alimentacao_fe, $rejeito_fe, $id);

    if ($stmt_up->execute()) {
        header("Location: listar_amostras.php?msg=success");
        exit;
    } else {
        $mensagem = "<div class='alert alert-danger'>Erro ao atualizar: " . $conn->error . "</div>";
    }
        } else {
            $mensagem = "<div class='alert alert-danger'>Dados inválidos. Verifique os valores numéricos.</div>";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Editar Análise | Plus Mineral</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root { --plus-green: #073532; --plus-gold: #b08d57; --plus-light: #f4f7f6; }
        body { background-color: var(--plus-light); font-family: 'Segoe UI', sans-serif; }
        .card-plus { border: none; border-radius: 15px; box-shadow: 0 10px 30px rgba(0,0,0,0.1); }
        .card-header-plus { background: var(--plus-green); color: white; border-radius: 15px 15px 0 0 !important; padding: 20px; }
        .btn-save { background: var(--plus-green); color: white; border: none; padding: 12px 30px; border-radius: 50px; font-weight: bold; }
        .btn-save:hover { background: #0a4a46; color: white; transform: translateY(-2px); transition: 0.3s; }
        .form-label { font-weight: 600; color: var(--plus-green); font-size: 0.9rem; }
        .input-plus { border-radius: 8px; border: 1px solid #ddd; padding: 10px; }
        .input-plus:focus { border-color: var(--plus-gold); box-shadow: 0 0 0 0.25 mil rem rgba(176, 141, 87, 0.25); }
    </style>
</head>
<body class="p-4">

<div class="container">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            
            <?= $mensagem ?>

            <div class="card card-plus">
                <div class="card-header card-header-plus d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="bi bi-pencil-square me-2"></i>Editar Análise Laboratorial</h5>
                    <span class="badge bg-white text-dark">ID: #<?= $id ?></span>
                </div>
                <div class="card-body p-4">
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Data da Amostra</label>
                                <input type="date" name="data_amostra" class="form-control input-plus" value="<?= $amostra['data_amostra'] ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Hora da Coleta</label>
                                <input type="time" name="hora_amostra" class="form-control input-plus" value="<?= $amostra['hora_amostra'] ?>" required>
                            </div>

                            <hr class="my-4 text-muted">

                            <div class="col-md-6">
                                <label class="form-label">Teor Concentrado Fe (%)</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light"><i class="bi bi-moisture"></i></span>
                                    <input type="number" step="0.01" name="concentrado_fe" class="form-control input-plus" value="<?= $amostra['concentrado_fe'] ?>" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Sílica Si (%)</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light"><i class="bi bi-dust"></i></span>
                                    <input type="number" step="0.01" name="concentrado_si" class="form-control input-plus" value="<?= $amostra['concentrado_si'] ?>" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Alimentação Fe (%)</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light"><i class="bi bi-truck"></i></span>
                                    <input type="number" step="0.01" name="alimentacao_fe" class="form-control input-plus" value="<?= $amostra['alimentacao_fe'] ?>" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Perda no Rejeito Fe (%)</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light text-danger"><i class="bi bi-trash"></i></span>
                                    <input type="number" step="0.01" name="rejeito_fe" class="form-control input-plus" value="<?= $amostra['rejeito_fe'] ?>" required>
                                </div>
                            </div>

                            <div class="col-12 mt-5 d-flex justify-content-between">
                                <a href="listar_amostras.php" class="btn btn-light rounded-pill px-4 fw-bold">Cancelar</a>
                                <button type="submit" class="btn btn-save shadow">SALVAR ALTERAÇÕES</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="text-center mt-4 text-muted small">
                <p><i class="bi bi-info-circle me-1"></i> Alterar estes dados afetará imediatamente o cálculo do Mix de Qualidade do dia.</p>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>