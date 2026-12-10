<?php
session_start();
require_once(__DIR__ . '/cfg/config.php');
require_once(__DIR__ . '/helpers/ErrorHandler.php');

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

        $stmt = $conn->prepare("SELECT id, matricula, nome_completo, senha, funcao, status_conta, tentativas_erradas, bloqueado_ate, status_bloqueio FROM usuarios WHERE matricula = ?");
        $stmt->bind_param("s", $matricula);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($user = $result->fetch_assoc()) {
            $agora = new DateTime();
            $tentativas_atuais = (int)($user['tentativas_erradas'] ?? 0);

            if ($user['status_bloqueio'] === 'administrativo' || $user['status_conta'] === 'Inativo') {
                $erro = "Conta bloqueada permanentemente. Procure o RH ou Gerência.";
                ErrorHandler::logAction("LOGIN_BLOCK_PERMANENT", "Usuário: {$matricula}");
            } elseif ($user['bloqueado_ate'] && new DateTime($user['bloqueado_ate']) > $agora) {
                $bloqueio_fim = new DateTime($user['bloqueado_ate']);
                $intervalo = $agora->diff($bloqueio_fim);
                $tempo_msg = $intervalo->i > 0 ? $intervalo->i . " min" : $intervalo->s . " seg";
                $erro = "Muitas tentativas. Tente novamente em aproximadamente $tempo_msg.";
                ErrorHandler::logAction("LOGIN_BLOCK_TEMPORARY", "Usuário: {$matricula} em espera.");
            } else {
                if (password_verify($senha, $user['senha'])) {
                    $stmt_reset = $conn->prepare("UPDATE usuarios SET tentativas_erradas = 0, bloqueado_ate = NULL, status_bloqueio = 'ativo' WHERE id = ?");
                    $stmt_reset->bind_param("i", $user['id']);
                    $stmt_reset->execute();

                    session_regenerate_id(true);
                    $_SESSION['usuario_id'] = $user['id'];
                    $_SESSION['matricula'] = $user['matricula'];
                    $_SESSION['nome'] = $user['nome_completo'];
                    $_SESSION['funcao'] = $user['funcao'];
                    $_SESSION['nivel'] = $user['funcao'];

                    ErrorHandler::logAction("LOGIN_SUCCESS", "Usuário: {$matricula}");
                    header("Location: dashboard.php");
                    exit();
                } else {
                    $novas_tentativas = $tentativas_atuais + 1;
                    $novo_bloqueio = null;
                    $novo_status = 'ativo';

                    if ($novas_tentativas == 3) {
                        $novo_bloqueio = date('Y-m-d H:i:s', strtotime('+5 minutes'));
                        $novo_status = 'temporario';
                        $erro = "3 tentativas erradas. Acesso bloqueado por 5 minutos.";
                    } elseif ($novas_tentativas == 4) {
                        $novo_bloqueio = date('Y-m-d H:i:s', strtotime('+30 minutes'));
                        $novo_status = 'temporario';
                        $erro = "Falha persistente. Acesso bloqueado por 30 minutos.";
                    } elseif ($novas_tentativas >= 5) {
                        $novo_status = 'administrativo';
                        $erro = "Conta bloqueada por segurança. Somente um administrador pode desbloquear.";
                    } else {
                        $erro = "Matrícula ou senha incorretos. Tentativa $novas_tentativas de 3.";
                    }

                    $up = $conn->prepare("UPDATE usuarios SET tentativas_erradas = ?, bloqueado_ate = ?, status_bloqueio = ? WHERE id = ?");
                    $up->bind_param("issi", $novas_tentativas, $novo_bloqueio, $novo_status, $user['id']);
                    $up->execute();

                    ErrorHandler::logAction("LOGIN_FAIL", "Matrícula: $matricula | Tentativa: $novas_tentativas | Status: $novo_status");
                }
            }
        } else {
            $erro = "Dados de acesso inválidos.";
            ErrorHandler::logAction("LOGIN_NOT_FOUND", "Tentativa com matrícula inexistente: $matricula");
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
    <title>Acesso | SIGM — Sistema Integrado de Mineração</title>
    <link rel="icon" type="image/png" sizes="32x32" href="../img/Plusmineral.png">
    <link rel="stylesheet" href="css/style.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@300;400;500;600&family=Barlow+Condensed:wght@600;700&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --ore:    #C8A96E;
            --ore-dk: #A07840;
            --ink:    #0D1117;
            --slate:  #1A2233;
            --steel:  #263248;
            --mist:   #8899AA;
            --cloud:  #CDD5E0;
            --white:  #F0F4F8;
            --danger: #D94F4F;
            --danger-bg: rgba(217, 79, 79, 0.08);
            --success: #4CAF50;
        }

        body {
            font-family: 'Barlow', sans-serif;
            background-color: var(--ink);
            min-height: 100vh;
            display: flex;
            overflow: hidden;
            position: relative;
        }

        /* --- Background pattern --- */
        body::before {
            content: '';
            position: fixed;
            inset: 0;
            background-image:
                repeating-linear-gradient(0deg, transparent, transparent 59px, rgba(255,255,255,0.02) 59px, rgba(255,255,255,0.02) 60px),
                repeating-linear-gradient(90deg, transparent, transparent 59px, rgba(255,255,255,0.02) 59px, rgba(255,255,255,0.02) 60px);
            pointer-events: none;
            z-index: 0;
        }

        /* --- Left decorative panel --- */
        .panel-left {
            flex: 1;
            display: flex;
            flex-direction: column;
            justify-content: flex-end;
            padding: 4rem;
            position: relative;
            z-index: 1;
            background: linear-gradient(135deg, rgba(200,169,110,0.04) 0%, transparent 60%);
        }

        .panel-left::after {
            content: '';
            position: absolute;
            right: 0; top: 10%; bottom: 10%;
            width: 1px;
            background: linear-gradient(to bottom, transparent, rgba(200,169,110,0.3), transparent);
        }

        .brand-mark {
            margin-bottom: 2rem;
        }

        .brand-mark .sigm-label {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 5rem;
            font-weight: 700;
            color: var(--ore);
            letter-spacing: -0.02em;
            line-height: 1;
            display: block;
        }

        .brand-mark .brand-sub {
            font-size: 0.75rem;
            font-weight: 500;
            color: var(--mist);
            letter-spacing: 0.2em;
            text-transform: uppercase;
            margin-top: 0.5rem;
            display: block;
        }

        .tagline {
            font-size: 1.5rem;
            font-weight: 300;
            color: var(--cloud);
            line-height: 1.5;
            max-width: 360px;
            margin-bottom: 3rem;
        }

        .tagline strong {
            font-weight: 600;
            color: var(--white);
        }

        .stats-row {
            display: flex;
            gap: 2.5rem;
        }

        .stat {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
        }

        .stat-value {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 1.75rem;
            font-weight: 700;
            color: var(--ore);
            letter-spacing: -0.01em;
        }

        .stat-label {
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 0.15em;
            color: var(--mist);
        }

        .footer-note {
            margin-top: 4rem;
            font-size: 0.7rem;
            color: rgba(136,153,170,0.5);
            letter-spacing: 0.05em;
        }

        /* --- Right login panel --- */
        .panel-right {
            width: 420px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem;
            position: relative;
            z-index: 1;
            background: var(--slate);
        }

        .login-box {
            width: 100%;
        }

        .login-header {
            margin-bottom: 2.5rem;
        }

        .login-header h2 {
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--white);
            letter-spacing: 0.05em;
            text-transform: uppercase;
        }

        .login-header p {
            font-size: 0.82rem;
            color: var(--mist);
            margin-top: 0.35rem;
        }

        .divider {
            width: 36px;
            height: 2px;
            background: var(--ore);
            margin: 0.75rem 0;
        }

        /* --- Form --- */
        .field-group {
            margin-bottom: 1.25rem;
        }

        label {
            display: block;
            font-size: 0.7rem;
            font-weight: 600;
            letter-spacing: 0.15em;
            text-transform: uppercase;
            color: var(--mist);
            margin-bottom: 0.5rem;
        }

        input[type="text"],
        input[type="password"] {
            width: 100%;
            background: var(--steel);
            border: 1px solid rgba(200,169,110,0.15);
            border-radius: 4px;
            padding: 0.75rem 1rem;
            font-family: 'Barlow', sans-serif;
            font-size: 0.95rem;
            color: var(--white);
            outline: none;
            transition: border-color 0.2s, background 0.2s;
        }

        input[type="text"]::placeholder,
        input[type="password"]::placeholder {
            color: rgba(136,153,170,0.4);
        }

        input[type="text"]:focus,
        input[type="password"]:focus {
            border-color: var(--ore);
            background: rgba(200,169,110,0.04);
        }

        .btn-login {
            width: 100%;
            padding: 0.85rem 1rem;
            background: var(--ore);
            color: var(--ink);
            font-family: 'Barlow Condensed', sans-serif;
            font-size: 1rem;
            font-weight: 700;
            letter-spacing: 0.15em;
            text-transform: uppercase;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            transition: background 0.2s, transform 0.1s;
            margin-top: 0.5rem;
        }

        .btn-login:hover {
            background: var(--ore-dk);
        }

        .btn-login:active {
            transform: scale(0.99);
        }

        /* --- Alerts --- */
        .alert {
            border-radius: 4px;
            padding: 0.75rem 1rem;
            font-size: 0.82rem;
            margin-bottom: 1.5rem;
            line-height: 1.5;
        }

        .alert-danger {
            background: var(--danger-bg);
            border: 1px solid rgba(217,79,79,0.25);
            color: #F4A0A0;
        }

        .alert-danger::before {
            content: '⚠ ';
        }

        .alert-success {
            background: rgba(76,175,80,0.08);
            border: 1px solid rgba(76,175,80,0.25);
            color: #8FD493;
        }

        /* --- Security badge --- */
        .security-footer {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-top: 2rem;
            padding-top: 1.5rem;
            border-top: 1px solid rgba(200,169,110,0.1);
        }

        .security-footer svg {
            flex-shrink: 0;
            opacity: 0.4;
        }

        .security-footer span {
            font-size: 0.68rem;
            color: var(--mist);
            opacity: 0.6;
            letter-spacing: 0.04em;
            line-height: 1.5;
        }

        /* --- Responsive --- */
        @media (max-width: 768px) {
            .panel-left { display: none; }
            .panel-right { width: 100%; }
        }

        /* --- Entrance animation --- */
        @keyframes slideUp {
            from { opacity: 0; transform: translateY(16px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        .login-box {
            animation: slideUp 0.5s ease both;
        }

        .panel-left .brand-mark {
            animation: slideUp 0.6s 0.1s ease both;
        }

        .panel-left .tagline {
            animation: slideUp 0.6s 0.2s ease both;
        }

        .panel-left .stats-row {
            animation: slideUp 0.6s 0.3s ease both;
        }
    </style>
</head>
<body class="login-page">

    <!-- Left decorative panel -->
    <div class="panel-left">
        <div class="brand-mark">
            <span class="sigm-label">SIGM</span>
            <span class="brand-sub">Sistema Integrado de Gestão de Mineração</span>
        </div>

        <p class="tagline">
            Controle total da operação,<br>
            <strong>do subsolo à planta.</strong>
        </p>

        <div class="stats-row">
            <div class="stat">
                <span class="stat-value">v2.0</span>
                <span class="stat-label">Versão atual</span>
            </div>
            <div class="stat">
                <span class="stat-value">24/7</span>
                <span class="stat-label">Monitoramento</span>
            </div>
            <div class="stat">
                <span class="stat-value">ISO</span>
                <span class="stat-label">Conformidade</span>
            </div>
        </div>

        <p class="footer-note">&copy; 2026 Plusmineral · Todos os direitos reservados</p>
    </div>

    <!-- Right login panel -->
    <div class="panel-right">
        <div class="login-box">

            <div class="login-header">
                <h2>Acesso ao sistema</h2>
                <div class="divider"></div>
                <p>Use sua matrícula e senha corporativa</p>
            </div>

            <?php if ($erro): ?>
                <div class="alert alert-danger"><?= htmlspecialchars($erro) ?></div>
            <?php endif; ?>

            <?php if (isset($_GET['msg'])): ?>
                <div class="alert alert-success"><?= htmlspecialchars($_GET['msg']) ?></div>
            <?php endif; ?>

            <form method="POST" autocomplete="off" novalidate>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">

                <div class="field-group">
                    <label for="matricula">Matrícula</label>
                    <input
                        type="text"
                        id="matricula"
                        name="matricula"
                        placeholder="Ex: 00123"
                        required
                        autocomplete="username"
                    >
                </div>

                <div class="field-group">
                    <label for="senha">Senha</label>
                    <input
                        type="password"
                        id="senha"
                        name="senha"
                        placeholder="••••••••"
                        required
                        autocomplete="current-password"
                    >
                </div>

                <button type="submit" class="btn-login">Entrar no sistema</button>
            </form>

            <div class="security-footer">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" color="#C8A96E">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                </svg>
                <span>Conexão protegida por CSRF token · Sessão com regeneração automática de ID · Bloqueio progressivo por tentativas</span>
            </div>

        </div>
    </div>

</body>
</html>