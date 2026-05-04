<?php
// Inicia a sessão para ter acesso aos dados atuais
session_start();

// Limpa todas as variáveis de sessão
$_SESSION = array();

// Se desejar destruir completamente a sessão, apague também o cookie de sessão.
// Isso é importante para segurança total do navegador.
if (ini_get("session_use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Por fim, destrói a sessão no servidor
session_destroy();

// Redireciona o usuário para a página de login com uma mensagem de confirmação
header("Location: index.php?msg=saiu_com_sucesso");
exit();
?>