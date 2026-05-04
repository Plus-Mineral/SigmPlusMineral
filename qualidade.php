<?php
session_start();
require_once(__DIR__ . '/../config.php');

// Segurança
if (!isset($_SESSION['funcao']) || !in_array($_SESSION['funcao'], ['Analista', 'Supervisor'])) {
    header("Location: dashboard.php");
    exit();
}

$msg = "";
// Lógica para atualizar os teores químicos
if (isset($_POST['atualizar_qualidade'])) {
    $id = $_POST['producao_id'];
    $fe_conc = $_POST['concentrado_ferro_perc'];
    $si_conc = $_POST['concentrado_silica_perc'];
    $fe_grosso = $_POST['rejeito_grosso_fe_perc'];
    $fe_fino = $_POST['rejeito_fino_fe_perc'];

    $sql = "UPDATE producao_mineracao SET 
            concentrado_ferro_perc = ?, 
            concentrado_silica_perc = ?, 
            rejeito_grosso_fe_perc = ?, 
            rejeito_fino_fe_perc = ? 
            WHERE id = ?";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ddddi", $fe_conc, $si_conc, $fe_grosso, $fe_fino, $id);
    
    if ($stmt->execute()) {
        $msg = "<div class='alert alert-success'>Análise laboratorial registrada com sucesso!</div>";
    }
}

// Busca amostras pendentes (onde o teor de ferro ainda é nulo)
$sql_amostras = "SELECT id, data_registro, horario_amostragem, turno, concentrado_m3 
                 FROM producao_mineracao 
                 WHERE concentrado_ferro_perc IS NULL 
                 ORDER BY data_registro DESC, horario_amostragem DESC";
$amostras = $conn->query($sql_amostras);
?>

<!DOCTYPE html>
<html lang="pt-pt">
<head>
    <meta charset="UTF-8">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <title>Qualidade - Laboratório</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
</head>
<body class="bg-light">
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="bi bi-microscope"></i> Análise de Qualidade</h2>
        <a href="dashboard.php" class="btn btn-secondary">Voltar</a>
    </div>

    <?= $msg ?>

    <div class="card shadow-sm">
        <div class="card-header bg-dark text-white">Amostras Pendentes</div>
        <div class="card-body">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Data/Hora</th>
                        <th>Turno</th>
                        <th>Vol. Conc. (M³)</th>
                        <th>Ação</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($row = $amostras->fetch_assoc()): ?>
                    <tr>
                        <td><?= date('d/m/Y', strtotime($row['data_registro'])) ?> - <?= $row['horario_amostragem'] ?></td>
                        <td>Turno <?= $row['turno'] ?></td>
                        <td><?= $row['concentrado_m3'] ?> m³/h</td>
                        <td>
                            <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modal<?= $row['id'] ?>">
                                Lançar Resultados
                            </button>
                        </td>
                    </tr>

                    <div class="modal fade" id="modal<?= $row['id'] ?>" tabindex="-1">
                        <div class="modal-dialog">
                            <form method="POST" class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">Amostra #<?= $row['id'] ?> (<?= $row['horario_amostragem'] ?>)</h5>
                                </div>
                                <div class="modal-body">
                                    <input type="hidden" name="producao_id" value="<?= $row['id'] ?>">
                                    <div class="row mb-3">
                                        <div class="col"><label class="form-label">% Ferro</label><input type="number" step="0.01" name="concentrado_ferro_perc" class="form-control" required></div>
                                        <div class="col"><label class="form-label">% Sílica</label><input type="number" step="0.01" name="concentrado_silica_perc" class="form-control" required></div>
                                    </div>
                                    <div class="row">
                                        <div class="col"><label class="form-label">Rejeito Grosso</label><input type="number" step="0.01" name="rejeito_grosso_fe_perc" class="form-control" required></div>
                                        <div class="col"><label class="form-label">Rejeito Fino</label><input type="number" step="0.01" name="rejeito_fino_fe_perc" class="form-control" required></div>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="submit" name="atualizar_qualidade" class="btn btn-success w-100">Guardar Análise</button>
                                </div>
                            </form>
                        </div>
                    </div>
                    <?php endwhile; ?>
                </tbody>
            </table>
            <?php if($amostras->num_rows == 0) echo "<p class='text-center mt-3'>Tudo em dia! Nenhuma amostra pendente.</p>"; ?>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>