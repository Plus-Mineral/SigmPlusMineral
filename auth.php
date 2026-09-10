<?php
/**
 * SISTEMA PLUS MINERAL - NÚCLEO DE SEGURANÇA E ACL
 * Proteção com redirecionamento seguro para evitar páginas quebradas
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . '/cfg/config.php');

/**
 * Redireciona com fallback seguro — se headers já foram enviados,
 * usa JavaScript para evitar página quebrada.
 */
function redirecionarSeguro(string $url): void {
    if (!headers_sent()) {
        header("Location: $url");
    } else {
        echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><script>window.location.href=' . json_encode($url) . ';</script><noscript><meta http-equiv="refresh" content="0;url=' . htmlspecialchars($url) . '"></noscript></head><body></body></html>';
    }
    exit;
}

// 1. TIMEOUT DE SESSÃO — verificado ANTES de qualquer validação CSRF
//    para evitar que POSTs com token expirado retornem erro 400
$session_timeout = SESSION_TIMEOUT; // definido em config.php
if (isset($_SESSION['usuario_id']) && isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $session_timeout) {
    error_log("Session expired for user ID: " . $_SESSION['usuario_id'] . " from IP: " . getUserIP());
    session_unset();
    session_destroy();
    session_start();
    $_SESSION['timeout_redirect'] = true;
    redirecionarSeguro("index.php?erro=sessao_expirada");
}
$_SESSION['last_activity'] = time();

// 2. CSRF — validado APENAS se sessão estiver ativa (após timeout check)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && array_key_exists('csrf_token', $_POST)) {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        error_log('CSRF validation failed for ' . ($_SERVER['REQUEST_URI'] ?? 'unknown'));
        http_response_code(400);
        echo '<!DOCTYPE html><html lang="pt-br"><head><meta charset="UTF-8"><title>Requisição Inválida</title><meta http-equiv="refresh" content="3;url=index.php"><style>body{background:#0D1117;color:#CDD5E0;font-family:sans-serif;display:flex;align-items:center;justify-content:center;height:100vh;text-align:center;padding:2rem;}</style></head><body><div><h1 style="color:#C8A96E;">Sessão expirada</h1><p>Sua sessão expirou. Você será redirecionado para o login em 3 segundos.</p><a href="index.php" style="color:#C8A96E;">Ir para o login agora</a></div></body></html>';
        exit('Requisição inválida. Atualize a página.');
    }
}

if (!isset($_SESSION['user_ip'])) {
    $_SESSION['user_ip'] = getUserIP();
}

// 3. VERIFICAÇÃO DE LOGIN E INTEGRIDADE
if (!isset($_SESSION['usuario_id']) || empty($_SESSION['usuario_id'])) {
    session_unset();
    session_destroy();
    redirecionarSeguro("index.php?erro=sessao_invalida");
}

// 4. PROTEÇÃO CONTRA SEQUESTRO DE SESSÃO (FINGERPRINTING ROBUSTO)
$current_fingerprint = hash('sha256', $_SESSION['user_ip'] . $_SERVER['HTTP_USER_AGENT'] . session_id());
$stored_fingerprint = $_SESSION['session_fingerprint'] ?? null;

if ($stored_fingerprint === null) {
    $_SESSION['session_fingerprint'] = $current_fingerprint;
    $_SESSION['session_start'] = time();
} elseif ($current_fingerprint !== $stored_fingerprint) {
    error_log("Session hijacking detected for user ID: " . $_SESSION['usuario_id'] . " from IP: " . getUserIP());
    session_unset();
    session_destroy();
    redirecionarSeguro("index.php?erro=seguranca_violada");
}

// 4. DEFINIÇÃO DAS REGRAS DE ACESSO — carregadas do banco de dados (fallback hardcoded)
$conn->query("CREATE TABLE IF NOT EXISTS cargos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL UNIQUE,
    ativo TINYINT(1) DEFAULT 1,
    acesso_master TINYINT(1) DEFAULT 0,
    acesso_gerencial TINYINT(1) DEFAULT 0,
    acesso_administrativo TINYINT(1) DEFAULT 0,
    acesso_dp TINYINT(1) DEFAULT 0,
    acesso_qualidade TINYINT(1) DEFAULT 0,
    acesso_supervisao TINYINT(1) DEFAULT 0,
    acesso_seguranca TINYINT(1) DEFAULT 0,
    acesso_lideranca TINYINT(1) DEFAULT 0,
    acesso_operacional TINYINT(1) DEFAULT 0,
    acesso_logistico TINYINT(1) DEFAULT 0,
    acesso_tecnico TINYINT(1) DEFAULT 0,
    acesso_mecanica TINYINT(1) DEFAULT 0,
    acesso_eletrica TINYINT(1) DEFAULT 0,
    acesso_almoxarife TINYINT(1) DEFAULT 0,
    acesso_restrito TINYINT(1) DEFAULT 0,
    acesso_treinamentos TINYINT(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$acesso_master         = [];
$acesso_gerencial      = [];
$acesso_administrativo = [];
$acesso_dp             = [];
$acesso_qualidade      = [];
$acesso_supervisao     = [];
$acesso_seguranca     = [];
$acesso_lideranca      = [];
$acesso_operacional    = [];
$acesso_logistico      = [];
$acesso_tecnico        = [];
$acesso_mecanica        = [];
$acesso_eletrica        = [];
$acesso_almoxarife        = [];
$acesso_restrito       = [];
$acesso_treinamentos   = [];

$cargos_data = $conn->query("SELECT nome, acesso_master, acesso_gerencial, acesso_administrativo, acesso_dp, acesso_qualidade, acesso_supervisao, acesso_seguranca, acesso_lideranca, acesso_operacional, acesso_logistico, acesso_tecnico, acesso_mecanica, acesso_eletrica, acesso_almoxarife, acesso_restrito, acesso_treinamentos FROM cargos WHERE ativo = 1");
if ($cargos_data && $cargos_data->num_rows > 0) {
    while ($c = $cargos_data->fetch_assoc()) {
        if ($c['acesso_master'])         $acesso_master[]         = $c['nome'];
        if ($c['acesso_gerencial'])      $acesso_gerencial[]      = $c['nome'];
        if ($c['acesso_administrativo']) $acesso_administrativo[] = $c['nome'];
        if ($c['acesso_dp'])             $acesso_dp[]             = $c['nome'];
        if ($c['acesso_qualidade'])      $acesso_qualidade[]      = $c['nome'];
        if ($c['acesso_supervisao'])     $acesso_supervisao[]     = $c['nome'];
        if ($c['acesso_seguranca'])      $acesso_seguranca[]      = $c['nome'];
        if ($c['acesso_lideranca'])      $acesso_lideranca[]      = $c['nome'];
        if ($c['acesso_operacional'])    $acesso_operacional[]    = $c['nome'];
        if ($c['acesso_logistico'])      $acesso_logistico[]      = $c['nome'];
        if ($c['acesso_tecnico'])        $acesso_tecnico[]        = $c['nome'];
        if ($c['acesso_mecanica'])       $acesso_mecanica[]       = $c['nome'];
        if ($c['acesso_eletrica'])       $acesso_eletrica[]       = $c['nome'];
        if ($c['acesso_almoxarife'])     $acesso_almoxarife[]     = $c['nome'];
        if ($c['acesso_restrito'])       $acesso_restrito[]       = $c['nome'];
        if ($c['acesso_treinamentos'])   $acesso_treinamentos[]   = $c['nome'];
    }
} else {
    // Fallback hardcoded (tabela vazia ou inexistente)
    $acesso_master         = ['Developer', 'Analista de Sistemas'];
    $acesso_gerencial      = ['Developer', 'Diretor', 'Gestor de Contrato', 'Consultor de Engenharia', 'Engenheiro Mecânico', 'Engenheiro de Segurança do Trabalho', 'Cordenador Administrativo', 'Supervisor de Produção', 'Analista de Sistemas', 'Cordenador de Facilities', 'Cordenador de Planejamento de Produção', 'Cordenador de Processos'];
    $acesso_administrativo = ['Developer', 'Diretor', 'Gestor de Contrato', 'Cordenador Administrativo', 'Analista de Facilities', 'Analista de Sistemas', 'Cordenador de Facilities', 'Cordenador de Planejamento de Produção', 'Cordenador de Processos'];
    $acesso_dp             = ['Developer', 'Cordenador Administrativo', 'Auxiliar Administrativo', 'Analista de Sistemas'];
    $acesso_qualidade      = ['Developer', 'Diretor', 'Gestor de Contrato', 'Consultor de Engenharia', 'Supervisor de Produção', 'Analista de Qualidade', 'Cordenador Administrativo', 'Analista de Sistemas'];
    $acesso_supervisao     = ['Developer', 'Diretor', 'Gestor de Contrato', 'Consultor de Engenharia', 'Supervisor de Produção', 'Cordenador Administrativo', 'Analista de Sistemas', 'Cordenador de Facilities', 'Cordenador de Planejamento de Produção', 'Cordenador de Processos'];
    $acesso_seguranca      = ['Developer', 'Cordenador Administrativo', 'Engenheiro de Segurança do Trabalho', 'Analista de Sistemas'];
    $acesso_lideranca      = ['Developer', 'Analista de Sistemas', 'Diretor', 'Cordenador Administrativo', 'Gestor de Contrato', 'Consultor de Engenharia', 'Supervisor de Produção', 'Líder de Produção', 'Cordenador de Facilities', 'Cordenador de Planejamento de Produção', 'Cordenador de Processos'];
    $acesso_operacional    = ['Developer', 'Analista de Sistemas', 'Diretor', 'Cordenador Administrativo', 'Gestor de Contrato', 'Consultor de Engenharia', 'Supervisor de Produção', 'Analista de Qualidade', 'Líder de Produção', 'Controlador de Sala', 'Operador de Produção', 'Cordenador de Facilities', 'Cordenador de Planejamento de Produção', 'Cordenador de Processos'];
    $acesso_logistico      = ['Developer', 'Analista de Sistemas', 'Diretor', 'Gestor de Contrato', 'Cordenador Administrativo', 'Consultor de Engenharia', 'Engenheiro de Segurança do Trabalho', 'Engenheiro Mecânico', 'Analista de Facilities', 'Analista de Qualidade', 'Supervisor de Produção', 'Líder de Produção', 'Almoxarife', 'Técnico Mecânico', 'Mêcanico', 'Eletricista', 'Controlador de Sala', 'Operador de Produção', 'Cordenador de Facilities', 'Cordenador de Planejamento de Produção', 'Cordenador de Processos'];
    $acesso_tecnico        = ['Developer', 'Analista de Sistemas', 'Cordenador Administrativo', 'Consultor de Engenharia', 'Engenheiro Mecânico', 'Engenheiro de Segurança do Trabalho', 'Analista de Qualidade', 'Supervisor de Produção', 'Cordenador de Facilities', 'Cordenador de Planejamento de Produção', 'Cordenador de Processos'];
    $acesso_mecanica       = ['Developer', 'Técnico Eletricista', 'Técnico Mecânico', 'Mêcanico'];
    $acesso_eletrica       = ['Developer', 'Técnico Eletricista', 'Eletricista'];
    $acesso_almoxarife     = ['Developer', 'Analista de Sistemas', 'Cordenador Administrativo', 'Almoxarife', 'Auxiliar Administrativo', 'Engenheiro de Segurança do Trabalho', 'Cordenador de Facilities', 'Cordenador de Planejamento de Produção', 'Cordenador de Processos'];
    $acesso_restrito       = ['Terceiros'];
    $acesso_treinamentos   = ['Developer', 'Analista de Sistemas', 'Engenheiro de Segurança do Trabalho', 'Cordenador Administrativo', 'Cordenador de Facilities', 'Cordenador de Planejamento de Produção', 'Cordenador de Processos', 'Gestor de Contrato', 'Diretor'];
}

// 4. MAPEAMENTO DE VARIÁVEIS BOOLEANAS (USO EM DASHBOARDS E ELEMENTOS DE UI)
// Captura a função de forma segura
$funcao_atual = isset($_SESSION['funcao']) ? trim((string)$_SESSION['funcao']) : 'Restrito';

$is_master      = is_array($acesso_master) ? in_array($funcao_atual, $acesso_master, true) : false;
$is_gerente     = is_array($acesso_gerencial) ? in_array($funcao_atual, $acesso_gerencial, true) : false;
$is_admin       = is_array($acesso_administrativo) ? in_array($funcao_atual, $acesso_administrativo, true) : false;
$is_dp          = is_array($acesso_dp) ? in_array($funcao_atual, $acesso_dp, true) : false;
$is_qualidade   = is_array($acesso_qualidade) ? in_array($funcao_atual, $acesso_qualidade, true) : false;
$is_supervisor  = is_array($acesso_supervisao) ? in_array($funcao_atual, $acesso_supervisao, true) : false;
$is_seguranca   = is_array($acesso_seguranca) ? in_array($funcao_atual, $acesso_seguranca, true) : false;
$is_lider       = is_array($acesso_lideranca) ? in_array($funcao_atual, $acesso_lideranca, true) : false;
$is_operacional = is_array($acesso_operacional) ? in_array($funcao_atual, $acesso_operacional, true) : false;
$is_logistico   = is_array($acesso_logistico) ? in_array($funcao_atual, $acesso_logistico, true) : false;
$is_tecnico     = is_array($acesso_tecnico) ? in_array($funcao_atual, $acesso_tecnico, true) : false;
$is_mecanica    = is_array($acesso_mecanica) ? in_array($funcao_atual, $acesso_mecanica, true) : false;
$is_eletrica    = is_array($acesso_eletrica) ? in_array($funcao_atual, $acesso_eletrica, true) : false;
$is_almoxarife  = is_array($acesso_almoxarife) ? in_array($funcao_atual, $acesso_almoxarife, true) : false;
$is_restrito    = is_array($acesso_restrito) ? in_array($funcao_atual, $acesso_restrito, true) : false;
$is_treinamentos = is_array($acesso_treinamentos) ? in_array($funcao_atual, $acesso_treinamentos, true) : false;

/**
 * 5. FUNÇÃO DE VALIDAÇÃO DE ACESSO A PÁGINAS
 */
function checkPageAccess($grupo_autorizado) {
    // Acessa a função da sessão de forma segura
    $funcao_usuario = isset($_SESSION['funcao']) ? trim((string)$_SESSION['funcao']) : 'Restrito';
    $permissoes = is_array($grupo_autorizado) ? $grupo_autorizado : [];

    if (!in_array($funcao_usuario, $permissoes, true)) {
        // Log de tentativa de acesso (opcional)
        error_log('Acesso negado para funcao: ' . $funcao_usuario . ' em ' . ($_SERVER['REQUEST_URI'] ?? 'unknown'));
        header("Location: dashboard.php?erro=acesso_negado");
        exit();
    }
}
?>