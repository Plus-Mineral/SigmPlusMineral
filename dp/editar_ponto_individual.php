<?php
require_once('../auth.php');
checkPageAccess($acesso_dp); 
require_once(__DIR__ . '/../cfg/config.php');

$user_id = (int)$_GET['id'];
$mes_ref = isset($_GET['mes']) ? $_GET['mes'] : date('Y-m');

// Busca dados do funcionário
$funcionario = $conn->query("SELECT * FROM usuarios WHERE id = $user_id")->fetch_assoc();

// Lógica para Salvar Alterações
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['salvar_ponto'])) {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        exit('Requisição inválida. Atualize a página e tente novamente.');
    }
    
    foreach ($_POST['ponto'] as $data => $campos) {
        $e1 = !empty($campos['e1']) ? "'".$campos['e1']."'" : "NULL";
        $s1 = !empty($campos['s1']) ? "'".$campos['s1']."'" : "NULL";
        $s2 = !empty($campos['s2']) ? "'".$campos['s2']."'" : "NULL";
        $ajuste = (float)$campos['ajuste'];

        // Verifica se já existe registro para o dia, se não, cria
        $check = $conn->query("SELECT id FROM registro_ponto WHERE usuario_id = $user_id AND data_registro = '$data'");
        
        if ($check->num_rows > 0) {
            $sql = "UPDATE registro_ponto SET 
                    entrada_1 = $e1, saida_1 = $s1, saida_2 = $s2, 
                    ajuste_manual = $ajuste, editado_por_id = {$_SESSION['user_id']}
                    WHERE usuario_id = $user_id AND data_registro = '$data'";
        } else {
            $sql = "INSERT INTO registro_ponto (usuario_id, data_registro, entrada_1, saida_1, saida_2, ajuste_manual, editado_por_id) 
                    VALUES ($user_id, '$data', $e1, $s1, $s2, $ajuste, {$_SESSION['user_id']})";
        }
        $conn->query($sql);
    }
    header("Location: editar_ponto_individual.php?id=$user_id&mes=$mes_ref&sucesso=1");
    exit;
}

// Gerar dias do mês para a tabela
$quantidade_dias = cal_days_in_month(CAL_GREGORIAN, date('m', strtotime($mes_ref)), date('Y', strtotime($mes_ref)));
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Ajuste de Ponto - <?= $funcionario['nome_completo'] ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root { --plus-dark: #073532; --plus-gold: #b08d57; }
        body { background-color: #f8f9fa; }
        .table-ponto input { border: 1px solid #ddd; border-radius: 4px; padding: 2px 5px; font-size: 0.9rem; width: 100%; }
        .fds { background-color: #fff4f4 !important; } /* Cor para finais de semana */
        .header-info { background: white; border-left: 5px solid var(--plus-gold); padding: 15px; margin-bottom: 20px; border-radius: 8px; }
    </style>
</head>
<body class="pb-5">

<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h4 class="fw-bold text-dark"><i class="bi bi-person-badge me-2"></i>Ajuste Individual de Ponto</h4>
        <a href="ponto.php?mes=<?= $mes_ref ?>" class="btn btn-outline-secondary rounded-pill px-4">Voltar</a>
    </div>

    <div class="header-info shadow-sm">
        <div class="row">
            <div class="col-md-4"><strong>Colaborador:</strong> <?= $funcionario['nome_completo'] ?></div>
            <div class="col-md-3"><strong>Matrícula:</strong> <?= $funcionario['matricula'] ?></div>
            <div class="col-md-3"><strong>Mês:</strong> <?= date('m/Y', strtotime($mes_ref)) ?></div>
            <div class="col-md-2 text-end text-danger small">* 1h de intervalo automático</div>
        </div>
    </div>

    <?php if(isset($_GET['sucesso'])): ?>
        <div class="alert alert-success border-0 shadow-sm"><i class="bi bi-check-circle me-2"></i> Alterações salvas com sucesso!</div>
    <?php endif; ?>

    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
        <div class="card border-0 shadow-sm overflow-hidden" style="border-radius: 15px;">
            <table class="table table-hover align-middle mb-0 table-ponto">
                <thead class="table-dark">
                    <tr>
                        <th width="120">Data</th>
                        <th>Entrada</th>
                        <th>Saída (Intervalo)</th>
                        <th class="text-muted small">Retorno (Auto)</th>
                        <th>Saída Final</th>
                        <th class="bg-primary text-white">Diferença (H.E/Ajuste)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    for ($dia = 1; $dia <= $quantidade_dias; $dia++): 
                        $data_loop = $mes_ref . "-" . str_pad($dia, 2, '0', STR_PAD_LEFT);
                        $dia_semana = date('w', strtotime($data_loop));
                        $is_fds = ($dia_semana == 0 || $dia_semana == 6);
                        
                        // Busca se já existe batida no banco
                        $p = $conn->query("SELECT * FROM registro_ponto WHERE usuario_id = $user_id AND data_registro = '$data_loop'")->fetch_assoc();
                    ?>
                    <tr class="<?= $is_fds ? 'fds' : '' ?>">
                        <td class="fw-bold small"><?= date('d/m/Y', strtotime($data_loop)) ?></td>
                        <td><input type="time" name="ponto[<?= $data_loop ?>][e1]" value="<?= $p['entrada_1'] ?? '' ?>"></td>
                        <td><input type="time" name="ponto[<?= $data_loop ?>][s1]" value="<?= $p['saida_1'] ?? '' ?>"></td>
                        <td class="text-center">
                            <span class="badge bg-light text-dark border">
                                <i class="bi bi-clock-history me-1"></i> +1:00h
                            </span>
                        </td>
                        <td><input type="time" name="ponto[<?= $data_loop ?>][s2]" value="<?= $p['saida_2'] ?? '' ?>"></td>
                        <td class="bg-primary bg-opacity-10">
                            <input type="number" step="0.01" name="ponto[<?= $data_loop ?>][ajuste]" 
                                   class="fw-bold text-primary" value="<?= $p['ajuste_manual'] ?? '0.00' ?>">
                        </td>
                    </tr>
                    <?php endfor; ?>
                </tbody>
            </table>
        </div>

        <div class="mt-4 d-grid">
            <button type="submit" name="salvar_ponto" class="btn btn-success btn-lg shadow rounded-pill">
                <i class="bi bi-save2 me-2"></i> SALVAR TODAS AS ALTERAÇÕES DO MÊS
            </button>
        </div>
    </form>
</div>

</body>
</html>
