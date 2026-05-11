<?php
require_once('../auth.php');
require_once(__DIR__ . '/../cfg/config.php');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $erro = 'Requisição inválida. Atualize a página e tente novamente.';
    } else {
        $veiculo_id = filter_var($_POST['veiculo_id'] ?? 0, FILTER_VALIDATE_INT);
        $data = !empty($_POST['data']) ? validateDate($_POST['data']) : date('Y-m-d');
        $km = filter_var($_POST['km'] ?? 0, FILTER_VALIDATE_INT);
        $litros = filter_var($_POST['litros'] ?? 0, FILTER_VALIDATE_FLOAT);
        $valor = filter_var($_POST['valor'] ?? 0, FILTER_VALIDATE_FLOAT);
        $posto = sanitizeInput($_POST['posto'] ?? '');
        $tipo = sanitizeInput($_POST['tipo'] ?? '');
        $usuario = $_SESSION['usuario_id'];

        // 1. Insere o abastecimento
        $sql = "INSERT INTO consumo_combustivel (veiculo_id, data_abastecimento, km_odometro, litros, valor_total, posto_combustivel, tipo_combustivel, operador_id) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("isiddssi", $veiculo_id, $data, $km, $litros, $valor, $posto, $tipo, $usuario);

        if ($stmt->execute()) {
            // 2. Atualiza o KM atual na tabela frota_alugada automaticamente
            $upd = $conn->prepare("UPDATE frota_alugada SET km_atual = ? WHERE id = ?");
            $upd->bind_param("ii", $km, $veiculo_id);
            $upd->execute();
            
            $sucesso = "Abastecimento registrado e KM do veículo atualizado!";
        } else {
            $erro = 'Erro ao registrar abastecimento. Verifique os dados e tente novamente.';
        }
    }
}

$veiculos = $conn->query("SELECT id, placa, modelo FROM frota_alugada WHERE status_veiculo != 'Vencido/Devolvido'");
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Lançar Combustível | SIGM</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5">
    <div class="card shadow-sm mx-auto" style="max-width: 600px;">
        <div class="card-header bg-dark text-white">
            <h5 class="mb-0">Registro de Abastecimento</h5>
			
        </div>
		<a href="dashboard.php" class="btn btn-light border btn-sm rounded-pill px-3">
                <i class="bi bi-arrow-left me-1"></i> Painel
            </a>
        <div class="card-body">
            <?php if(isset($sucesso)) echo "<div class='alert alert-success'>$sucesso</div>"; ?>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                <div class="mb-3">
                    <label class="form-label">Veículo</label>
                    <select name="veiculo_id" class="form-select" required>
                        <?php while($v = $veiculos->fetch_assoc()): ?>
                            <option value="<?= $v['id'] ?>"><?= $v['placa'] ?> - <?= $v['modelo'] ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Data</label>
                        <input type="date" name="data" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">KM no Painel</label>
                        <input type="number" name="km" class="form-control" required>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Litros</label>
                        <input type="number" step="0.01" name="litros" class="form-control" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Valor Total (R$)</label>
                        <input type="number" step="0.01" name="valor" class="form-control" required>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Tipo de Combustível</label>
                    <select name="tipo" class="form-select">
                        <option value="Diesel">Diesel</option>
                        <option value="Gasolina">Gasolina</option>
                        <option value="Etanol">Etanol</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-success w-100 fw-bold">Salvar Abastecimento</button>
            </form>
        </div>
    </div>
</div>
</body>
</html>