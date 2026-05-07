<?php
require_once('../auth.php');
checkPageAccess($acesso_qualidade); 
require_once(__DIR__ . '/../cfg/config.php');

$mensagem = "";
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $mensagem = "Requisição inválida. Atualize a página e tente novamente.";
    } else {
        $data = sanitizeInput($_POST['data_amostra']);
        $hora = sanitizeInput($_POST['hora_amostra']);

        // FUNÇÃO PARA LIMPAR E CONVERTER: Transforma "61,12" em 61.12
        function limparValor($valor) {
            $valor = str_replace(',', '.', $valor); // Troca vírgula por ponto
            return (float)filter_var($valor, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
        }

        $fe  = limparValor($_POST['concentrado_fe']);
        $si  = limparValor($_POST['concentrado_si']);
        $ali = limparValor($_POST['alimentacao_fe']);
        $rej = limparValor($_POST['rejeito_fe']);

        // SQL de Inserção
        $sql = "INSERT INTO qualidade (data_amostra, hora_amostra, concentrado_fe, concentrado_si, alimentacao_fe, rejeito_fe) 
                VALUES (?, ?, ?, ?, ?, ?)";
        
        $stmt = $conn->prepare($sql);
        
        // "ssdddd" -> strings para data/hora e doubles para os teores
        $stmt->bind_param("ssdddd", $data, $hora, $fe, $si, $ali, $rej);

    if ($stmt->execute()) {
        $mensagem = "<div class='alert alert-success shadow-sm'>Análise registrada com sucesso! (Teor: $fe%)</div>";
    } else {
        $mensagem = "<div class='alert alert-danger shadow-sm'>Erro ao salvar: " . $conn->error . "</div>";
    }
    }
}
?>


<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lançar Qualidade | Plus Mineral</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root { --plus-dark: #073532; --plus-gold: #b08d57; }
        body { background-color: #f4f7f6; font-family: 'Inter', sans-serif; }
        .card { border-radius: 15px; border: none; overflow: hidden; }
        .bg-plus { background: var(--plus-dark); color: white; }
        .form-label { font-weight: 600; color: var(--plus-dark); font-size: 0.85rem; }
        .input-group-text { background: #fff; border-right: none; }
        .form-control { border-left: none; padding: 12px; }
        .form-control:focus { box-shadow: none; border-color: #dee2e6; }
        .btn-save { background: var(--plus-dark); color: white; border-radius: 10px; padding: 15px; font-weight: bold; transition: 0.3s; }
        .btn-save:hover { background: #0a4d49; color: white; }
    </style>
</head>
<body class="p-2 p-md-4">

<div class="container" style="max-width: 800px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold text-dark mb-0">Nova Análise</h3>
            <p class="text-muted">Inserir dados laboratoriais</p>
        </div>
        <a href="dashboard_qualidade.php" class="btn btn-outline-dark btn-sm"><i class="bi bi-arrow-left"></i> Voltar</a>
    </div>

    <?= $mensagem ?>

    <div class="card shadow-sm">
        <div class="card-header bg-plus p-3 text-center">
            <h6 class="mb-0 text-uppercase fw-bold" style="letter-spacing: 1px;">Formulário de Coleta</h6>
        </div>
        <div class="card-body p-4">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                <div class="row g-3 mb-4">
                    <div class="col-6">
                        <label class="form-label">Data da Amostra</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-calendar-event"></i></span>
                            <input type="date" name="data_amostra" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                    </div>
                    <div class="col-6">
                        <label class="form-label">Hora da Coleta</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-clock"></i></span>
                            <input type="time" name="hora_amostra" class="form-control" value="<?= date('H:i') ?>" required>
                        </div>
                    </div>
                </div>

                <hr class="my-4 text-muted">

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Concentrado - Teor de Fe (%)</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-droplet-fill text-success"></i></span>
                            <input type="text" name="concentrado_fe" class="form-control mask-decimal" placeholder="Ex: 62,50" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Concentrado - Sílica Si (%)</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-gem text-info"></i></span>
                            <input type="text" name="concentrado_si" class="form-control mask-decimal" placeholder="Ex: 1,80" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Alimentação - Teor de Fe (%)</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-funnel-fill text-warning"></i></span>
                            <input type="text" name="alimentacao_fe" class="form-control mask-decimal" placeholder="Ex: 45,20" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Rejeito - Teor de Fe (%)</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-trash3-fill text-danger"></i></span>
                            <input type="text" name="rejeito_fe" class="form-control mask-decimal" placeholder="Ex: 12,10" required>
                        </div>
                    </div>
                </div>

                <div class="mt-5">
                    <button type="submit" class="btn btn-save w-100 shadow-sm">
                        <i class="bi bi-check-lg me-2"></i> FINALIZAR E SALVAR ANÁLISE
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="row mt-4 text-center g-2">
        <div class="col-4">
            <div class="p-2 rounded bg-white shadow-sm border-top border-success border-4">
                <small class="text-muted d-block">Meta Fe</small>
                <strong class="text-success">> 62%</strong>
            </div>
        </div>
        <div class="col-4">
            <div class="p-2 rounded bg-white shadow-sm border-top border-warning border-4">
                <small class="text-muted d-block">Meta Si</small>
                <strong class="text-warning">< 2.0%</strong>
            </div>
        </div>
        <div class="col-4">
            <div class="p-2 rounded bg-white shadow-sm border-top border-danger border-4">
                <small class="text-muted d-block">Perda Max</small>
                <strong class="text-danger">< 15%</strong>
            </div>
        </div>
    </div>
</div>

<script>
   document.querySelectorAll('.mask-decimal').forEach(function(el) {
    el.addEventListener('input', function(e) {
        let value = e.target.value;
        // Permite apenas números e UMA única vírgula
        value = value.replace(/[^0-9,]/g, '');
        const parts = value.split(',');
        if (parts.length > 2) value = parts[0] + ',' + parts.slice(1).join('');
        e.target.value = value;
    });
});
	
</script>

</body>
</html>