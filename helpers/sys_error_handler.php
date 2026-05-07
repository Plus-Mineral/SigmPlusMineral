<?php
// sys_error_handler.php - Tela de Bloqueio Fatal
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SIGM MASTER | Erro de Integridade</title>
    <style>
        body { background: #0f172a; color: #f8fafc; font-family: 'Segoe UI', sans-serif; height: 100vh; margin: 0; display: flex; align-items: center; justify-content: center; }
        .error-card { background: #1e293b; padding: 40px; border-radius: 24px; text-align: center; max-width: 500px; border: 1px solid #334155; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.5); }
        .icon { font-size: 64px; color: #ef4444; margin-bottom: 20px; }
        h1 { font-size: 24px; margin-bottom: 10px; color: #fff; }
        p { color: #94a3b8; line-height: 1.6; margin-bottom: 30px; }
        .btn-support { background: #3b82f6; color: white; text-decoration: none; padding: 12px 24px; border-radius: 12px; font-weight: bold; transition: 0.3s; }
        .btn-support:hover { background: #2563eb; }
        .footer { margin-top: 30px; font-size: 11px; color: #475569; text-transform: uppercase; letter-spacing: 1px; }
    </style>
</head>
<body>
    <div class="error-card">
        <div class="icon">⚠️</div>
        <h1>Acesso Interrompido</h1>
        <p>Detectamos uma falha na validação da sua licença ou tentativa de modificação nos arquivos de núcleo do sistema <strong>SIGM MASTER 3.1</strong>.</p>
        
        <a href="admin/admin_licenca.php" class="btn-support">Gerenciar Licença</a>
        
        <div class="footer">
            Desenvolvido por Origens Technology &copy; 2026
        </div>
    </div>
</body>
</html>