<?php
// Inicia sessão antes de tudo
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . '/../cfg/config.php');
require_once(__DIR__ . '/../auth.php');



$mensagem = "";
<?php

require_once(__DIR__ . '/cfg/config.php');



$mensagem = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nova_licenca'])) {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $mensagem = "<div class='alert alert-danger'>❌ Requisição inválida. Atualize a página e tente novamente.</div>";
    } else {
        $nova_chave = sanitizeInput(trim($_POST['nova_licenca']));
        
        // Chama a função ofuscada que está no config.php
        $teste = _sigm_core_init($nova_chave);
    
    if ($teste === true) {
        // 1. Verifica se já existe algum registro na tabela
        $check = $conn->query("SELECT id FROM configuracoes_sistema LIMIT 1");
        
        if ($check && $check->num_rows > 0) {
            // Se existe, faz UPDATE
            $stmt = $conn->prepare("UPDATE configuracoes_sistema SET chave_licenca = ? WHERE id > 0");
        } else {
            // Se a tabela estiver vazia, faz INSERT
            $stmt = $conn->prepare("INSERT INTO configuracoes_sistema (chave_licenca) VALUES (?)");
        }

        if ($stmt) {
            $stmt->bind_param("s", $nova_chave);
            if ($stmt->execute()) {
                $mensagem = "<div class='alert alert-success'>✅ Licença gravada com sucesso! <a href='index.php' class='btn btn-sm btn-success'>Acessar Dashboard</a></div>";
            } else {
                $mensagem = "<div class='alert alert-danger'>❌ Erro ao gravar no banco: " . $stmt->error . "</div>";
            }
            $stmt->close();
        } else {
            $mensagem = "<div class='alert alert-danger'>❌ Erro na preparação do SQL: " . $conn->error . "</div>";
        }
    } else {
        $mensagem = "<div class='alert alert-danger'>❌ Esta chave é inválida para este domínio ou está expirada. Erro: <b>" . htmlspecialchars($teste, ENT_QUOTES, 'UTF-8') . "</b></div>";
    }
    }
}

// Busca a licença atual para exibir no campo
$res = $conn->query("SELECT chave_licenca FROM configuracoes_sistema LIMIT 1");
$licenca_no_banco = ($res && $res->num_rows > 0) ? $res->fetch_assoc()['chave_licenca'] : "";
$csrfToken = generateCsrfToken();
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>SIGM | Gestão de Licença</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f8fafc; }
        .card-licenca { border: none; border-radius: 15px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
        .token-display { font-family: monospace; font-size: 12px; background: #f1f5f9; padding: 10px; border-radius: 5px; word-break: break-all; color: #475569; }
    </style>
</head>
<body>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card card-licenca p-4">
                <h4 class="fw-bold mb-4"><i class="bi bi-shield-lock"></i> Configurações de Licenciamento</h4>
                
                <?= $mensagem ?>

                <div class="mb-4">
                    <label class="form-label fw-bold text-muted small uppercase">Licença Ativa no Sistema</label>
                    <div class="token-display">
                        <?= htmlspecialchars($licenca_no_banco, ENT_QUOTES, 'UTF-8') ?: "Nenhuma licença encontrada." ?>
                    </div>
                </div>

                <hr>

                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Inserir Nova Chave de Licença</label>
                        <textarea name="nova_licenca" class="form-control" rows="4" placeholder="Cole aqui o código gerado pelo seu Gerador Offline..." required></textarea>
                        <div class="form-text">Certifique-se de que o domínio e a data de validade estão corretos antes de salvar.</div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center">
                        <a href="index.php" class="btn btn-light">Voltar ao Painel</a>
                        <button type="submit" class="btn btn-primary px-4">Atualizar Licença</button>
                    </div>
                </form>
            </div>
            
            <div class="text-center mt-4 text-muted small">
                SIGM MASTER 3.1 &copy; 2026 - Origens Technology
            </div>
        </div>
    </div>
</div>

</body>
</html>
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nova_licenca'])) {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $mensagem = "<div class='alert alert-danger'>❌ Requisição inválida. Atualize a página e tente novamente.</div>";
    } else {
        $nova_chave = sanitizeInput(trim($_POST['nova_licenca']));
        
        // Chama a função ofuscada que está no config.php
        $teste = _sigm_core_init($nova_chave);
    
    if ($teste === true) {
        // 1. Verifica se já existe algum registro na tabela
        $check = $conn->query("SELECT id FROM configuracoes_sistema LIMIT 1");
        
        if ($check && $check->num_rows > 0) {
            // Se existe, faz UPDATE
            $stmt = $conn->prepare("UPDATE configuracoes_sistema SET chave_licenca = ? WHERE id > 0");
        } else {
            // Se a tabela estiver vazia, faz INSERT
            $stmt = $conn->prepare("INSERT INTO configuracoes_sistema (chave_licenca) VALUES (?)");
        }

        if ($stmt) {
            $stmt->bind_param("s", $nova_chave);
            if ($stmt->execute()) {
                $mensagem = "<div class='alert alert-success'>✅ Licença gravada com sucesso! <a href='index.php' class='btn btn-sm btn-success'>Acessar Dashboard</a></div>";
            } else {
                $mensagem = "<div class='alert alert-danger'>❌ Erro ao gravar no banco: " . $stmt->error . "</div>";
            }
            $stmt->close();
        } else {
            $mensagem = "<div class='alert alert-danger'>❌ Erro na preparação do SQL: " . $conn->error . "</div>";
        }
    } else {
        $mensagem = "<div class='alert alert-danger'>❌ Esta chave é inválida para este domínio ou está expirada. Erro: <b>" . htmlspecialchars($teste, ENT_QUOTES, 'UTF-8') . "</b></div>";
    }
    }
}

// Busca a licença atual para exibir no campo
$res = $conn->query("SELECT chave_licenca FROM configuracoes_sistema LIMIT 1");
$licenca_no_banco = ($res && $res->num_rows > 0) ? $res->fetch_assoc()['chave_licenca'] : "";
$csrfToken = generateCsrfToken();
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>SIGM | Gestão de Licença</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f8fafc; }
        .card-licenca { border: none; border-radius: 15px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
        .token-display { font-family: monospace; font-size: 12px; background: #f1f5f9; padding: 10px; border-radius: 5px; word-break: break-all; color: #475569; }
    </style>
</head>
<body>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card card-licenca p-4">
                <h4 class="fw-bold mb-4"><i class="bi bi-shield-lock"></i> Configurações de Licenciamento</h4>
                
                <?= $mensagem ?>

                <div class="mb-4">
                    <label class="form-label fw-bold text-muted small uppercase">Licença Ativa no Sistema</label>
                    <div class="token-display">
                        <?= htmlspecialchars($licenca_no_banco, ENT_QUOTES, 'UTF-8') ?: "Nenhuma licença encontrada." ?>
                    </div>
                </div>

                <hr>

                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Inserir Nova Chave de Licença</label>
                        <textarea name="nova_licenca" class="form-control" rows="4" placeholder="Cole aqui o código gerado pelo seu Gerador Offline..." required></textarea>
                        <div class="form-text">Certifique-se de que o domínio e a data de validade estão corretos antes de salvar.</div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center">
                        <a href="index.php" class="btn btn-light">Voltar ao Painel</a>
                        <button type="submit" class="btn btn-primary px-4">Atualizar Licença</button>
                    </div>
                </form>
            </div>
            
            <div class="text-center mt-4 text-muted small">
                SIGM MASTER 3.1 &copy; 2026 - Origens Technology
            </div>
        </div>
    </div>
</div>

</body>
</html>