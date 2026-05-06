<?php
/**
 * SISTEMA PLUS MINERAL - NÚCLEO DE SEGURANÇA E ACL
 * Reorganizado para máxima proteção sem alterar as chaves das arrays.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . '/cfg/config.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && array_key_exists('csrf_token', $_POST)) {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        error_log('CSRF validation failed for ' . ($_SERVER['REQUEST_URI'] ?? 'unknown'));
        http_response_code(400);
        exit('Requisição inválida. Por favor, recarregue a página e tente novamente.');
    }
}

if (!isset($_SESSION['user_ip'])) {
    $_SESSION['user_ip'] = getUserIP();
}

// 1. VERIFICAÇÃO DE LOGIN E INTEGRIDADE
if (!isset($_SESSION['usuario_id']) || empty($_SESSION['usuario_id'])) {
    session_unset();
    session_destroy();
    header("Location: index.php?erro=sessao_invalida");
    exit();
}

// 2. PROTEÇÃO CONTRA SEQUESTRO DE SESSÃO (FINGERPRINTING ROBUSTO)
// Usa combinação de IP, User-Agent e timestamp para detectar mudanças suspeitas
$current_fingerprint = hash('sha256', $_SESSION['user_ip'] . $_SERVER['HTTP_USER_AGENT'] . session_id());
$stored_fingerprint = $_SESSION['session_fingerprint'] ?? null;

if ($stored_fingerprint === null) {
    // Primeira visita - armazena fingerprint
    $_SESSION['session_fingerprint'] = $current_fingerprint;
    $_SESSION['session_start'] = time();
} elseif ($current_fingerprint !== $stored_fingerprint) {
    // Fingerprint mudou - possível sequestro
    error_log("Session hijacking detected for user ID: " . $_SESSION['usuario_id'] . " from IP: " . getUserIP());
    session_unset();
    session_destroy();
    header("Location: index.php?erro=seguranca_violada");
    exit();
}

// 3. TIMEOUT DE SESSÃO (1 hora)
$session_timeout = SESSION_TIMEOUT; // definido em config.php
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $session_timeout) {
    session_unset();
    session_destroy();
    header("Location: index.php?erro=sessao_expirada");
    exit();
}
$_SESSION['last_activity'] = time();

// 4. DEFINIÇÃO DAS REGRAS DE ACESSO (MANTIDAS CONFORME SOLICITADO)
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