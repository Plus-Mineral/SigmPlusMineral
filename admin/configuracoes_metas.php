<?php
/**
 * SIGM MASTER - CONFIGURAÇÃO DE METAS E PREÇOS
 * Correção: Compatibilidade com ENUM e estrutura de tipos
 */
require_once(__DIR__ . '/../auth.php');
require_once(__DIR__ . '/../cfg/config.php');
checkPageAccess($acesso_gerencial);

$mensagem = "";

// 1. PROCESSAR ATUALIZAÇÃO
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $mensagem = "Requisição inválida. Atualize a página e tente novamente.";
    } else {
        // Processar Metas de Volume (dia, semana, mes)
        if (isset($_POST['metas_vol']) && is_array($_POST['metas_vol'])) {
            foreach ($_POST['metas_vol'] as $tipo => $valor) {
                $tipo = sanitizeInput($tipo);
                $valor = floatval($valor);

                // CORREÇÃO: O VALUES() deve referenciar o nome da coluna correto (valor_m3)
                $stmt = $conn->prepare("INSERT INTO metas_producao (tipo, valor_m3) VALUES (?, ?) 
                                      ON DUPLICATE KEY UPDATE valor_m3 = VALUES(valor_m3)");
                $stmt->bind_param("sd", $tipo, $valor);
                $stmt->execute();
            }
        }

        // Processar Preços por m³ (high, std, low)
        if (isset($_POST['precos']) && is_array($_POST['precos'])) {
            foreach ($_POST['precos'] as $tipo => $valor) {
                $tipo = sanitizeInput($tipo);
                $valor = floatval($valor);

                // CORREÇÃO: Para evitar o erro de "default value", 
                // primeiro verificamos se o registro existe ou usamos um INSERT que contemple valor_m3.
                // A melhor abordagem aqui, já que são configurações fixas, é o UPDATE direto ou 
                // garantir que valor_m3 receba 0 caso seja um insert novo.
                $stmt = $conn->prepare("INSERT INTO metas_producao (tipo, preco_m3, valor_m3) VALUES (?, ?, 0) 
                                      ON DUPLICATE KEY UPDATE preco_m3 = VALUES(preco_m3)");
                $stmt->bind_param("sd", $tipo, $valor);
                $stmt->execute();
            }
        }
        
        $mensagem = "Configurações sincronizadas com o banco de dados!";
    }
}

// 2. BUSCAR DADOS ATUAIS
$metas_db = $conn->query("SELECT * FROM metas_producao");
$config = [];
while($row = $metas_db->fetch_assoc()) {
    $config[$row['tipo']] = [
        'vol' => $row['valor_m3'],
        'preco' => $row['preco_m3']
    ];
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configurar Metas | SIGM</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        body { background-color: #f4f7f6; font-family: 'Inter', sans-serif; }
        .card-meta { border: none; border-radius: 15px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
        .form-label { font-size: 0.75rem; letter-spacing: 0.5px; }
    </style>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-7">
            <div class="d-flex align-items-center mb-4">
                <a href="dashboard.php" class="btn btn-light border-0 shadow-sm me-3"><i class="bi bi-arrow-left"></i></a>
                <h4 class="fw-bold mb-0">Configuração de Performance</h4>
            </div>

            <?php if ($mensagem): ?>
                <div class="alert alert-success border-0 shadow-sm mb-4">
                    <i class="bi bi-check-circle-fill me-2"></i><?= $mensagem ?>
                </div>
            <?php endif; ?>

            <div class="card card-meta p-4">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                    <div class="mb-4">
                        <h6 class="fw-bold text-primary mb-3"><i class="bi bi-graph-up-arrow me-2"></i>Metas de Produção (m³)</h6>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label fw-bold text-uppercase text-muted">Diária</label>
                                <input type="number" step="0.01" name="metas_vol[dia]" class="form-control" value="<?= $config['dia']['vol'] ?? 0 ?>" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold text-uppercase text-muted">Semanal</label>
                                <input type="number" step="0.01" name="metas_vol[semana]" class="form-control" value="<?= $config['semana']['vol'] ?? 0 ?>" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold text-uppercase text-muted">Mensal</label>
                                <input type="number" step="0.01" name="metas_vol[mes]" class="form-control" value="<?= $config['mes']['vol'] ?? 0 ?>" required>
                            </div>
                        </div>
                    </div>

                    <hr class="my-4 opacity-25">

                    <div class="mb-4">
                        <h6 class="fw-bold text-success mb-3"><i class="bi bi-currency-dollar me-2"></i>Valores de Venda (R$ / m³)</h6>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label fw-bold text-uppercase text-muted">High Grade</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light">R$</span>
                                    <input type="number" step="0.01" name="precos[high]" class="form-control" value="<?= $config['high']['preco'] ?? 0 ?>">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold text-uppercase text-muted">Standard</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light">R$</span>
                                    <input type="number" step="0.01" name="precos[std]" class="form-control" value="<?= $config['std']['preco'] ?? 0 ?>">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold text-uppercase text-muted">Low Grade</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light">R$</span>
                                    <input type="number" step="0.01" name="precos[low]" class="form-control" value="<?= $config['low']['preco'] ?? 0 ?>">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="d-grid mt-5">
                        <button type="submit" class="btn btn-primary py-3 fw-bold shadow-sm">
                            <i class="bi bi-save2 me-2"></i>SALVAR CONFIGURAÇÕES
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

</body>
</html>