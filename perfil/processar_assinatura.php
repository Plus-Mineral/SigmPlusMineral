<?php

session_start();
require_once(__DIR__ . '/../cfg/config.php');

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_SESSION['usuario_id'])) {
    $mov_id = $_POST['movimentacao_id'];
    $pin_digitado = $_POST['pin_assinatura'];
    $usuario_id = $_SESSION['usuario_id'];

    // 1. Busca o PIN hash do usuário
    $stmt = $conn->prepare("SELECT senha_assinatura FROM usuarios WHERE id = ?");
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    // 2. Valida o PIN
    if ($user && password_verify($pin_digitado, $user['senha_assinatura'])) {
        $data_assinatura = date('Y-m-d H:i:s');
        $ip_usuario = $_SERVER['REMOTE_ADDR'];
        $status = 'assinado';

        // 3. Atualiza a movimentação específica (O item individual)
        $upd = $conn->prepare("UPDATE almoxarifado_movimentacao 
                               SET status_assinatura = ?, 
                                   data_assinatura_usuario = ?, 
                                   ip_assinatura = ? 
                               WHERE id = ?");
        $upd->bind_param("sssi", $status, $data_assinatura, $ip_usuario, $mov_id);
        
        if ($upd->execute()) {
			// Sucesso: Redireciona com mensagem amigável
			
			// Prepara dados para o e-mail
    /*$info_email = [
        'nome_produto' => $nome_epi, // Você precisaria buscar o nome do produto antes
        'ca' => $ca_epi,
        'data_assinatura' => $data_hora,
        'ip' => $ip,
        'hash' => $hash_assinatura
    ];
    
    $user_email = [
        'nome' => $_SESSION['nome'],
        'email' => $user['email'] // E-mail buscado no banco
    ];

    enviarComprovanteEPI($info_email, $user_email);*/
            header("Location: assinatura_epi.php?msg=sucesso_assinatura");
        } else {
            die("Erro ao assinar item.");
        }
    } else {
        header("Location: assinatura_epi.php?msg=pin_incorreto");
    }
}