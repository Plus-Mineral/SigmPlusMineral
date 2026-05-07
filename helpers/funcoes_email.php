<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/../vendor/autoload.php'; // Certifique-se de ter o PHPMailer via Composer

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