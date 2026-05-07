<?php
/**
 * SIGM MASTER - GERADOR DE LICENÇAS DINÂMICO v3.2
 * 1 Versão: Nome do Cliente + Domínio + Data + Randomizador
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . '/../cfg/config.php');

$secret_key = env('LICENSE_SECRET_KEY', 'SIGM_MASTER_ULTRA_SECRET_KEY');
$secret_iv  = env('LICENSE_SECRET_IV', 'SIGM_IV_VECTOR_123');

function gerarTokenLicenca($cliente, $dominio, $expiracao, $key, $iv) {
    $dados_array = [
        'c' => trim($cliente),
        'd' => trim($dominio),
        'e' => $expiracao,
        'r' => uniqid('', true),
    ];

    $json_dados = json_encode($dados_array);
    $metodo = 'AES-256-CBC';
    $hash_key = hash('sha256', $key);
    $hash_iv = substr(hash('sha256', $iv), 0, 16);

    $encrypted = openssl_encrypt($json_dados, $metodo, $hash_key, 0, $hash_iv);
    return base64_encode($encrypted);
}

$token_gerado = '';
$cliente_nome = '';
$cliente_dominio = '';
$data_validade = date('Y-12-31');
$mensagem = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $mensagem = "<div class='alert alert-danger'>❌ Requisição inválida. Atualize a página e tente novamente.</div>";
    } else {
        $cliente_nome = sanitizeInput($_POST['cliente'] ?? '');
        $cliente_dominio = sanitizeInput($_POST['dominio'] ?? '');
        $data_validade = sanitizeInput($_POST['validade'] ?? date('Y-12-31'));

        $dominio_valido = filter_var('http://' . preg_replace('#^https?://#i', '', $cliente_dominio), FILTER_VALIDATE_URL);

        if (empty($cliente_nome) || empty($cliente_dominio)) {
            $mensagem = "<div class='alert alert-danger'>❌ Cliente e domínio são obrigatórios.</div>";
        } elseif (!$dominio_valido) {
            $mensagem = "<div class='alert alert-danger'>❌ Domínio inválido.</div>";
        } else {
            $token_gerado = gerarTokenLicenca($cliente_nome, $cliente_dominio, $data_validade, $secret_key, $secret_iv);
            $mensagem = "<div class='alert alert-success'>✅ Licença gerada com sucesso.</div>";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>SIGM | Gerador de Licença v3.2</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        body { background: #f1f5f9; padding-top: 50px; color: #334155; }
        .card-generator { border: none; border-radius: 20px; box-shadow: 0 15px 35px rgba(0,0,0,0.1); }
        .token-box { background: #0f172a; color: #38bdf8; padding: 20px; border-radius: 12px; font-family: 'Courier New', monospace; word-break: break-all; cursor: pointer; border: 1px solid #1e293b; transition: all 0.3s; }
        .token-box:hover { border-color: #38bdf8; box-shadow: 0 0 15px rgba(56, 189, 248, 0.2); }
        .label-custom { font-size: 0.7rem; font-weight: 800; text-transform: uppercase; color: #64748b; letter-spacing: 1px; }
    </style>
</head>
<body>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="card card-generator p-4 p-md-5">
                <div class="text-center mb-4">
                    <h3 class="fw-bold mb-1">Gerador SIGM</h3>
                    <p class="text-muted small">Licenciamento Origens Technology</p>
                </div>

                <?= $mensagem ?>
                
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                    <div class="mb-3">
                        <label class="label-custom mb-1">Nome do Cliente / Empresa</label>
                        <input type="text" name="cliente" class="form-control bg-light border-0" value="<?= htmlspecialchars($cliente_nome) ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="label-custom mb-1">Domínio Autorizado</label>
                        <input type="text" name="dominio" class="form-control bg-light border-0" value="<?= htmlspecialchars($cliente_dominio) ?>" required>
                    </div>
                    
                    <div class="mb-4">
                        <label class="label-custom mb-1">Data de Expiração</label>
                        <input type="date" name="validade" class="form-control bg-light border-0" value="<?= $data_validade ?>" required>
                    </div>
                    
                    <button type="submit" class="btn btn-primary w-100 shadow-sm">GERAR LICENÇA MESTRE</button>
                </form>

                <?php if ($token_gerado): ?>
                    <div class="mt-5">
                        <label class="label-custom mb-2 text-primary">Token de Acesso:</label>
                        <div class="token-box" id="tokenArea" onclick="copyToClipboard()"><?= $token_gerado ?></div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
function copyToClipboard() {
    const text = document.getElementById('tokenArea').innerText;
    navigator.clipboard.writeText(text).then(() => {
        alert("Licença copiada com sucesso!");
    });
}
</script>
</body>
</html>