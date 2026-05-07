<?php
session_start();
require_once(__DIR__ . '/cfg/config.php');

// Se o usuário já estiver logado, manda direto para o Dashboard
if (isset($_SESSION['usuario_id'])) {
    header("Location: dashboard.php");
    exit();
}

$erro = "";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $erro = "Requisição inválida. Por favor, atualize a página e tente novamente.";
    } else {
        $matricula = sanitizeInput($_POST['matricula'] ?? '');
        $senha = $_POST['senha'] ?? '';

        // Buscamos o usuário e sua função específica para o controle de acesso (ACL)
        $stmt = $conn->prepare("SELECT id, nome_completo, senha, funcao, status_conta FROM usuarios WHERE matricula = ?");
        $stmt->bind_param("s", $matricula);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($user = $result->fetch_assoc()) {
            // 1. Verifica se a conta está ativa
            if ($user['status_conta'] == 'Inativo') {
                $erro = "Esta conta foi desativada. Procure o RH ou Gerência.";
            } 
            // 2. Verifica a senha usando o hash do banco
            elseif (password_verify($senha, $user['senha'])) {
                session_regenerate_id(true);

                // PREENCHIMENTO DA SESSÃO
                $_SESSION['usuario_id'] = $user['id'];
                $_SESSION['nome'] = $user['nome_completo'];
                $_SESSION['funcao'] = $user['funcao']; // Ex: 'Engenheiro', 'Mecânico', etc.
                
                // ADICIONE ESTA LINHA ABAIXO PARA COMPATIBILIDADE:
                $_SESSION['nivel'] = $user['funcao'];

                header("Location: dashboard.php");
                exit();
            } else {
                $erro = "Matrícula ou senha incorretos.";
            }
        } else {
            $erro = "Usuário não encontrado em nossa base de dados.";
        }
    }
}

$csrfToken = generateCsrfToken();
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | SIGM - Sistema Integrado de Mineração</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f4f7f6; height: 100vh; display: flex; align-items: center; }
        .login-card { border-radius: 15px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.1); }
        .btn-primary { background: #004a99; border: none; }
        .btn-primary:hover { background: #003366; }
        .logo-area { text-align: center; margin-bottom: 20px; }
    </style>
</head>
<body>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-5 col-lg-4">
            <div class="card login-card p-4">
                <div class="logo-area">
                    <h3 class="fw-bold text-primary">SIGM</h3>
                    <p class="text-muted small text-uppercase">Gestão de Mineração e Planta</p>
                </div>

                <?php if($erro): ?>
                    <div class="alert alert-danger p-2 small text-center"><?= htmlspecialchars($erro) ?></div>
                <?php endif; ?>

                <?php if(isset($_GET['msg'])): ?>
                    <div class="alert alert-success p-2 small text-center"><?= htmlspecialchars($_GET['msg']) ?></div>
                <?php endif; ?>

                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Matrícula</label>
                        <input type="text" name="matricula" class="form-control" placeholder="Digite sua matrícula" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Senha</label>
                        <input type="password" name="senha" class="form-control" placeholder="••••••••" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 py-2 fw-bold">Entrar no Sistema</button>
                </form>

            </div>
            <p class="text-center text-muted mt-4 small">&copy; 2026 SIGM v2.0 - Developer Edition</p>
        </div>
    </div>
</div>

</body>
</html>