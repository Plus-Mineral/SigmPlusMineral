<?php
/**
 * SISTEMA PLUS MINERAL - NÚCLEO DE SEGURANÇA E ACL
 * Reorganizado para máxima proteção sem alterar as chaves das arrays.
 */

if (session_status() === PHP_SESSION_NONE) {
    // Configurações de Cookie de Sessão para maior segurança (Apenas via HTTP e impede JS)
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => $_SERVER['HTTP_HOST'],
        'secure' => true,     // Ativar se usar HTTPS
        'httponly' => true,   // Impede que scripts JS acessem o ID da sessão
        'samesite' => 'Lax'
    ]);
    session_start();
}
// Captura o IP real, mesmo atrás de proxies ou balanceadores de carga
function get_user_ip() {
    if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
        $ip = $_SERVER['HTTP_CLIENT_IP'];
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        // Pega o primeiro IP da lista (caso haja múltiplos proxies)
        $ip = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0];
    } else {
        $ip = $_SERVER['REMOTE_ADDR'];
    }
    return filter_var($ip, FILTER_VALIDATE_IP) ?: '0.0.0.0';
}

// Armazena na sessão para uso posterior (auditoria de assinatura)
$_SESSION['user_ip'] = get_user_ip();

// 1. VERIFICAÇÃO DE LOGIN E INTEGRIDADE
if (!isset($_SESSION['usuario_id']) || empty($_SESSION['usuario_id'])) {
    session_unset();
    session_destroy();
    header("Location: index.php?erro=sessao_invalida");
    exit();
}

/* * 2. PROTEÇÃO CONTRA SEQUESTRO DE SESSÃO 
 * DESATIVADO PARA MOBILE: O User Agent do celular muda ao abrir a câmera/galeria 
 * em alguns modelos, o que causava o logout inesperado.
 */
/*
if (isset($_SESSION['user_agent'])) {
    if ($_SESSION['user_agent'] !== $_SERVER['HTTP_USER_AGENT']) {
        session_unset();
        session_destroy();
        header("Location: index.php?erro=seguranca_violada");
        exit();
    }
} else {
    $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'];
}
*/

// 3. DEFINIÇÃO DAS REGRAS DE ACESSO (MANTIDAS CONFORME SOLICITADO)
$acesso_master         = ['Developer', 'Analista de Sistemas'];
$acesso_gerencial      = ['Developer', 'Diretor', 'Gestor de Contrato', 'Consultor de Engenharia', 'Engenheiro Mecânico', 'Engenheiro de Segurança do Trabalho', 'Cordenador Administrativo', 'Supervisor de Produção', 'Analista de Sistemas'];
$acesso_administrativo = ['Developer', 'Diretor', 'Gestor de Contrato', 'Cordenador Administrativo', 'Analista de Facilities', 'Analista de Sistemas'];
$acesso_dp             = ['Developer', 'Cordenador Administrativo', 'Auxiliar Administrativo', 'Analista de Sistemas'];
$acesso_qualidade      = ['Developer', 'Diretor', 'Gestor de Contrato', 'Consultor de Engenharia', 'Supervisor de Produção','Analista de Qualidade', 'Cordenador Administrativo', 'Analista de Sistemas'];
$acesso_supervisao     = ['Developer', 'Diretor', 'Gestor de Contrato', 'Consultor de Engenharia', 'Supervisor de Produção', 'Cordenador Administrativo', 'Analista de Sistemas'];
$acesso_seguranca     = ['Developer', 'Cordenador Administrativo', 'Engenheiro de Segurança do Trabalho', 'Analista de Sistemas'];
$acesso_lideranca      = ['Developer', 'Analista de Sistemas', 'Diretor', 'Cordenador Administrativo', 'Gestor de Contrato', 'Consultor de Engenharia', 'Supervisor de Produção', 'Líder de Produção'];
$acesso_operacional    = ['Developer', 'Analista de Sistemas', 'Diretor', 'Cordenador Administrativo', 'Gestor de Contrato', 'Consultor de Engenharia', 'Supervisor de Produção', 'Analista de Qualidade', 'Líder de Produção', 'Controlador de Sala', 'Operador de Produção'];
$acesso_logistico      = ['Developer', 'Analista de Sistemas', 'Diretor', 'Gestor de Contrato', 'Cordenador Administrativo', 'Consultor de Engenharia', 'Engenheiro de Segurança do Trabalho', 'Engenheiro Mecânico', 'Analista de Facilities', 'Analista de Qualidade', 'Supervisor de Produção', 'Líder de Produção','Almoxarife', 'Técnico Mecânico', 'Mêcanico', 'Eletricista', 'Controlador de Sala', 'Operador de Produção'];
$acesso_tecnico        = ['Developer', 'Analista de Sistemas', 'Cordenador Administrativo','Consultor de Engenharia', 'Engenheiro Mecânico', 'Engenheiro de Segurança do Trabalho','Analista de Qualidade', 'Supervisor de Produção'];
$acesso_mecanica        = ['Developer', 'Técnico Mecânico', 'Mêcanico'];
$acesso_eletrica        = ['Developer', 'Eletricista'];
$acesso_almoxarife        = ['Developer', 'Analista de Sistemas', 'Cordenador Administrativo', 'Almoxarife', 'Engenheiro de Segurança do Trabalho'];
$acesso_restrito       = ['Terceiros'];

// 4. MAPEAMENTO DE VARIÁVEIS BOOLEANAS (USO EM DASHBOARDS E ELEMENTOS DE UI)
// Captura a função de forma segura
$funcao_atual = isset($_SESSION['funcao']) ? $_SESSION['funcao'] : 'Restrito';

$is_master      = in_array($funcao_atual, $acesso_master);
$is_gerente     = in_array($funcao_atual, $acesso_gerencial);
$is_admin       = in_array($funcao_atual, $acesso_administrativo);
$is_dp          = in_array($funcao_atual, $acesso_dp); 
$is_qualidade   = in_array($funcao_atual, $acesso_qualidade);
$is_supervisor  = in_array($funcao_atual, $acesso_supervisao);
$is_seguranca  = in_array($funcao_atual, $acesso_seguranca);
$is_lider       = in_array($funcao_atual, $acesso_lideranca);
$is_operacional = in_array($funcao_atual, $acesso_operacional);
$is_logistico   = in_array($funcao_atual, $acesso_logistico);
$is_tecnico     = in_array($funcao_atual, $acesso_tecnico);
$is_mecanica     = in_array($funcao_atual, $acesso_mecanica);
$is_eletrica     = in_array($funcao_atual,$acesso_eletrica);
$is_almoxarife     = in_array($funcao_atual, $acesso_almoxarife);
$is_restrito    = in_array($funcao_atual, $acesso_restrito);

/**
 * 5. FUNÇÃO DE VALIDAÇÃO DE ACESSO A PÁGINAS
 */
function checkPageAccess($grupo_autorizado) {
    // Acessa a função da sessão de forma segura
    $funcao_usuario = isset($_SESSION['funcao']) ? $_SESSION['funcao'] : 'Restrito';
    
    if (!in_array($funcao_usuario, $grupo_autorizado)) {
        // Log de tentativa de acesso (opcional)
        header("Location: dashboard.php?erro=acesso_negado");
        exit();
    }
}
?>