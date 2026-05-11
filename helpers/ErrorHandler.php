<?php
/**
 * ErrorHandler.php - Tratamento de Erros Centralizado para SIGM
 * Padroniza logs e tratamento de erros em toda a aplicação
 */

class ErrorHandler {
    private static $logFile = __DIR__ . '/../logs/error_log.txt';
    private static $initialized = false;

    /**
     * Inicializa o handler de erros
     */
    public static function init() {
        if (self::$initialized) return;

        // Criar diretório de logs se não existir
        $logDir = dirname(self::$logFile);
        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }

        // Registrar handlers
        set_error_handler([self::class, 'handleError']);
        set_exception_handler([self::class, 'handleException']);
        register_shutdown_function([self::class, 'handleShutdown']);

        self::$initialized = true;
    }

    /**
     * Handler para erros PHP
     */
    public static function handleError($errno, $errstr, $errfile, $errline) {
        $errorTypes = [
            E_ERROR => 'E_ERROR',
            E_WARNING => 'E_WARNING',
            E_PARSE => 'E_PARSE',
            E_NOTICE => 'E_NOTICE',
            E_CORE_ERROR => 'E_CORE_ERROR',
            E_CORE_WARNING => 'E_CORE_WARNING',
            E_COMPILE_ERROR => 'E_COMPILE_ERROR',
            E_COMPILE_WARNING => 'E_COMPILE_WARNING',
            E_USER_ERROR => 'E_USER_ERROR',
            E_USER_WARNING => 'E_USER_WARNING',
            E_USER_NOTICE => 'E_USER_NOTICE',
            E_STRICT => 'E_STRICT',
            E_RECOVERABLE_ERROR => 'E_RECOVERABLE_ERROR',
            E_DEPRECATED => 'E_DEPRECATED',
            E_USER_DEPRECATED => 'E_USER_DEPRECATED',
        ];

        $errorType = $errorTypes[$errno] ?? 'UNKNOWN';

        $message = sprintf(
            "[%s] %s: %s in %s on line %d",
            date('Y-m-d H:i:s'),
            $errorType,
            $errstr,
            $errfile,
            $errline
        );

        self::logError($message);

        // Para erros críticos, mostrar página de erro
        if ($errno === E_ERROR || $errno === E_PARSE || $errno === E_CORE_ERROR || $errno === E_COMPILE_ERROR) {
            self::showErrorPage($message);
        }

        // Não executar o handler interno do PHP
        return true;
    }

    /**
     * Handler para exceções não capturadas
     */
    public static function handleException($exception) {
        $message = sprintf(
            "[%s] Uncaught Exception: %s in %s on line %d\nStack trace:\n%s",
            date('Y-m-d H:i:s'),
            $exception->getMessage(),
            $exception->getFile(),
            $exception->getLine(),
            $exception->getTraceAsString()
        );

        self::logError($message);
        self::showErrorPage($message);
    }

    /**
     * Handler para shutdown (erros fatais)
     */
    public static function handleShutdown() {
        $error = error_get_last();
        if ($error !== null) {
            $message = sprintf(
                "[%s] Fatal Error: %s in %s on line %d",
                date('Y-m-d H:i:s'),
                $error['message'],
                $error['file'],
                $error['line']
            );

            self::logError($message);
            self::showErrorPage($message);
        }
    }

    /**
     * Log de erro padronizado
     */
    private static function logError($message) {
        $logEntry = $message . "\n" . str_repeat('-', 80) . "\n";

        // Adicionar informações do usuário se disponível
        if (session_status() === PHP_SESSION_ACTIVE) {
            $user = $_SESSION['nome'] ?? 'Unknown';
            $logEntry .= "User: $user\n";
        }

        $logEntry .= "IP: " . ($_SERVER['REMOTE_ADDR'] ?? 'Unknown') . "\n";
        $logEntry .= "URI: " . ($_SERVER['REQUEST_URI'] ?? 'Unknown') . "\n";
        $logEntry .= str_repeat('-', 80) . "\n\n";

        file_put_contents(self::$logFile, $logEntry, FILE_APPEND | LOCK_EX);
    }

    /**
     * Mostrar página de erro amigável
     */
    private static function showErrorPage($errorMessage) {
        if (!headers_sent()) {
            http_response_code(500);
        }

        // Página de erro simples
        echo '<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Erro no Sistema</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f5f5f5; color: #333; text-align: center; padding: 50px; }
        .error-container { max-width: 600px; margin: 0 auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 0 10px rgba(0,0,0,0.1); }
        h1 { color: #d9534f; }
        p { font-size: 16px; }
        .btn { display: inline-block; padding: 10px 20px; background: #5bc0de; color: white; text-decoration: none; border-radius: 5px; }
    </style>
</head>
<body>
    <div class="error-container">
        <h1>Ops! Algo deu errado</h1>
        <p>Ocorreu um erro inesperado no sistema. Nossa equipe foi notificada e está trabalhando para resolver o problema.</p>
        <p><a href="../dashboard.php" class="btn">Voltar ao Dashboard</a></p>
    </div>
</body>
</html>';
        exit;
    }

   /**
 * Log personalizado para ações do usuário (Auditoria)
 */
public static function logAction($action, $details = '') {
    $message = sprintf(
        "[%s] [%s] %s - %s" . PHP_EOL,
        date('Y-m-d H:i:s'),
        $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
        strtoupper($action),
        $details
    );
    file_put_contents(self::$logFile, $message, FILE_APPEND);
}

    /**
     * Log de segurança
     */
    public static function logSecurity($event, $details = '') {
        $message = sprintf(
            "[%s] SECURITY: %s - %s",
            date('Y-m-d H:i:s'),
            $event,
            $details
        );

        self::logError($message);
    }
}
?>