<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

if (!class_exists(PHPMailer::class)) {
    foreach (['Exception.php', 'OAuthTokenProvider.php', 'SMTP.php', 'PHPMailer.php'] as $nome_arquivo_email) {
        $caminho_arquivo_email = __DIR__ . '/PHPMailer/' . $nome_arquivo_email;
        if (!is_file($caminho_arquivo_email)) {
            throw new RuntimeException('Bibliotecas de e-mail ausentes. Publique a pasta helpers/PHPMailer junto com o sistema.');
        }
        require_once $caminho_arquivo_email;
    }
}
if (!class_exists(PHPMailer::class)) {
    throw new RuntimeException('Não foi possível carregar o PHPMailer.');
}

function enviarComprovanteEPI($dados_epi, $dados_usuario) {
    $mail = new PHPMailer(true);

    try {
        // Configurações do Servidor (Exemplo Gmail/Outlook)
        $mail->isSMTP();
        $mail->Host       = getenv('MAIL_HOST') ?: 'smtp.seuservidor.com.br';
        $mail->SMTPAuth   = true;
        $mail->Username   = getenv('MAIL_USER') ?: 'sistema@plusmineral.com.br';
        $mail->Password   = getenv('MAIL_PASSWORD') ?: 'sua_senha_secreta';
        $mail->SMTPSecure = getenv('MAIL_SECURE') === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = (int)(getenv('MAIL_PORT') ?: 587);

        // Destinatários
        $mail->setFrom('sistema@plusmineral.com.br', 'Sistema Plus Mineral');
        $mail->addAddress($dados_usuario['email']); // E-mail do colaborador
        $mail->addCC('sesmt@plusmineral.com.br');   // Cópia para o SESMT

        // Conteúdo
        $mail->isHTML(true);
        $mail->Subject = "Comprovante de Entrega de EPI - " . $dados_epi['nome_produto'];
        
        $body = "
            <div style='font-family: Arial; padding: 20px; border: 1px solid #ddd;'>
                <h2>Comprovante de Assinatura Digital</h2>
                <p>Olá, <strong>{$dados_usuario['nome']}</strong>.</p>
                <p>Confirmamos que você assinou digitalmente o recebimento do seguinte EPI:</p>
                <hr>
                <p><strong>Equipamento:</strong> {$dados_epi['nome_produto']}<br>
                <strong>CA:</strong> {$dados_epi['ca']}<br>
                <strong>Data/Hora:</strong> {$dados_epi['data_assinatura']}<br>
                <strong>IP de Origem:</strong> {$dados_epi['ip']}</p>
                <p style='background: #f4f4f4; padding: 10px; font-family: monospace;'>
                    <strong>Hash de Autenticação:</strong><br>{$dados_epi['hash']}
                </p>
                <hr>
                <small>Este e-mail serve como comprovante legal de recebimento conforme NR-06.</small>
            </div>
        ";

        $mail->Body = $body;
        $mail->send();
        return true;
    } catch (Exception $e) {
        return false;
    }
}

function enviarCobrancaPendencia(array $dados) {
    $host = getenv('MAIL_HOST');
    $usuario = getenv('MAIL_USER');
    $senha = getenv('MAIL_PASSWORD');
    $porta = filter_var(getenv('MAIL_PORT'), FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 65535]
    ]);
    $seguranca = strtolower((string)getenv('MAIL_SECURE'));
    $destinatario = filter_var($dados['email'] ?? '', FILTER_VALIDATE_EMAIL);

    if (is_string($host) && (stripos($host, 'imap.') === 0 || (int)$porta === 993)) {
        throw new RuntimeException('A configuração atual é IMAP, usada para receber e-mails. Para enviar pelo Titan, use smtp.titan.email, porta 465 e SSL.');
    }

    if (!$host || !filter_var($usuario, FILTER_VALIDATE_EMAIL) || !$senha || !$porta || !$destinatario || !in_array($seguranca, ['tls', 'ssl'], true)) {
        throw new RuntimeException('As configurações SMTP estão incompletas ou o endereço de e-mail é inválido.');
    }

    $mail = null;
    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $host;
        $mail->SMTPAuth = true;
        $mail->Username = $usuario;
        $mail->Password = $senha;
        $mail->SMTPSecure = $seguranca === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = $porta;
        $mail->CharSet = 'UTF-8';
        $mail->setFrom($usuario, 'Sistema Plus Mineral');
        $mail->addAddress($destinatario, (string)($dados['nome'] ?? ''));
        $mail->isHTML(true);

        $escape = function ($value) {
            return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        };
        $nome = $escape($dados['nome'] ?? '');
        $produto = $escape($dados['produto'] ?? '');
        $matricula = $escape($dados['matricula'] ?? '');
        $quantidade = $escape($dados['quantidade'] ?? '');
        $data = $escape($dados['data'] ?? '');
        $dias = (int)($dados['dias'] ?? 0);

        $mail->Subject = 'Pendência de assinatura de retirada - SIGM';
        $mail->Body = "
            <div style=\"font-family:Arial,sans-serif;color:#263238;line-height:1.6;max-width:640px;margin:auto\">
                <div style=\"background:#073532;color:#fff;padding:20px 24px;border-bottom:4px solid #b08d57\">
                    <h2 style=\"margin:0;font-size:20px\">Lembrete de assinatura</h2>
                    <p style=\"margin:6px 0 0;color:#e7eceb\">Sistema Integrado de Gestão Mineral</p>
                </div>
                <div style=\"padding:24px;border:1px solid #e5e9e7;border-top:0\">
                    <p>Olá, <strong>{$nome}</strong>.</p>
                    <p>Identificamos uma retirada de material que ainda aguarda sua assinatura digital:</p>
                    <table style=\"width:100%;border-collapse:collapse;margin:18px 0\">
                        <tr><td style=\"padding:8px;border-bottom:1px solid #eee\"><strong>Material</strong></td><td style=\"padding:8px;border-bottom:1px solid #eee\">{$produto}</td></tr>
                        <tr><td style=\"padding:8px;border-bottom:1px solid #eee\"><strong>Quantidade</strong></td><td style=\"padding:8px;border-bottom:1px solid #eee\">{$quantidade}</td></tr>
                        <tr><td style=\"padding:8px;border-bottom:1px solid #eee\"><strong>Data da retirada</strong></td><td style=\"padding:8px;border-bottom:1px solid #eee\">{$data}</td></tr>
                        <tr><td style=\"padding:8px\"><strong>Matrícula</strong></td><td style=\"padding:8px\">{$matricula}</td></tr>
                        <tr><td style=\"padding:8px;border-bottom:1px solid #eee\"><strong>Site: https://www.sigmplusmineral.com.br/</td></tr>
                    </table>
                    <p>Esta retirada está pendente há <strong>{$dias} dias</strong>. Por favor, acesse o SIGM e conclua a assinatura.</p>
                    <p style=\"font-size:12px;color:#667\">Mensagem automática. Em caso de dúvida, procure o almoxarifado.</p>
                </div>
            </div>
        ";
        $mail->AltBody = "Olá, " . ($dados['nome'] ?? '') . ". A retirada de "
            . ($dados['produto'] ?? '') . " (" . ($dados['quantidade'] ?? '') . " un), em "
            . ($dados['data'] ?? '') . ", aguarda assinatura há {$dias} dias. Matrícula: {$matricula}.";

        $mail->send();
    } catch (Exception $e) {
        $detalhe_erro = $mail instanceof PHPMailer ? $mail->ErrorInfo : 'Falha ao inicializar o cliente SMTP.';
        error_log('Falha ao enviar cobrança de pendência por e-mail: ' . $detalhe_erro);
        throw new RuntimeException('Não foi possível enviar o e-mail. Verifique a configuração SMTP e tente novamente.', 0, $e);
    }
}
