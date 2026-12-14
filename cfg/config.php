<?php
/**
 * SIGM v3.1 - Configuração Central Segura
 * Protegido contra acesso direto e credenciais expostas
 * 
 * ⚠️ IMPORTANTE: Usar arquivo .env para credenciais
 * Nunca commitar credenciais reais no git
 */

/**
 * Carregar variáveis de ambiente a partir de arquivos .env válidos.
 * Procura no diretório do config.php e em diretórios relacionados,
 * garantindo compatibilidade com a estrutura atual do projeto.
 */
function loadDotEnv(array $paths = []) {
    foreach ($paths as $path) {
        if (!is_readable($path)) {
            continue;
        }

        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || strpos($line, '#') === 0) {
                continue;
            }

            [$name, $value] = array_map('trim', explode('=', $line, 2) + [null, null]);
            if ($name === null || $value === null) {
                continue;
            }

            $value = trim($value, "\"'");
            if (getenv($name) === false) {
                putenv("$name=$value");
                $_ENV[$name] = $value;
                $_SERVER[$name] = $value;
            }
        }
    }
}

loadDotEnv([
    __DIR__ . '/.env',
    __DIR__ . '/sigm/.env',
    __DIR__ . '/../.env',
]);

require_once(__DIR__ . '/../helpers/SecurityHelper.php');

function env(string $key, $default = null) {
    $value = getenv($key);
    return $value !== false ? $value : $default;
}

// ============================================
// 1. PROTEÇÃO CONTRA ACESSO DIRETO
// ============================================
if (basename($_SERVER['PHP_SELF']) == basename(__FILE__)) {
    http_response_code(403);
    exit('Acesso Proibido');
}

// ============================================
// 2. CONFIGURAÇÕES DE BANCO DE DADOS
// ============================================
// Usar variáveis de ambiente (arquivo .env)
// Se não tiver .env, usar valores padrão (APENAS para desenvolvimento)

$db_config = [
    'host' => env('DB_HOST'),
    'user' => env('DB_USER'),
    'pass' => env('DB_PASS'),
    'db'   => env('DB_NAME'),
    'port' => env('DB_PORT'),
];

// ============================================
// 3. CONEXÃO COM BD COM TRATAMENTO ROBUSTO
// ============================================
try {
    $conn = new mysqli(
        $db_config['host'],
        $db_config['user'],
        $db_config['pass'],
        $db_config['db'],
        $db_config['port']
    );
    
    // Verificar erro de conexão
    if ($conn->connect_error) {
        throw new Exception("Falha na conexão: " . $conn->connect_error);
    }
    
    // Definir charset UTF-8 (importante para caracteres especiais)
    if (!$conn->set_charset("utf8mb4")) {
        throw new Exception("Erro ao definir charset: " . $conn->error);
    }
    
    // Configurar timezone
    $conn->query("SET time_zone = '-03:00'");
    
    // Modo SQL para melhor validação
    $conn->query("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
    
} catch (Exception $e) {
    // Log do erro (não expor em produção)
    error_log("Database Error: " . $e->getMessage());
    
    // Verificar se está em desenvolvimento
    $is_debug = filter_var(env('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOL);
    
    if ($is_debug) {
        die("<div style='background:#fca5a5;color:#991b1b;padding:20px;margin:10px;border-radius:5px;'>
            <strong>Erro de Conexão:</strong> " . htmlspecialchars($e->getMessage()) . "
            </div>");
    } else {
        die("<div style='background:#fca5a5;color:#991b1b;padding:20px;margin:10px;border-radius:5px;'>
            <strong>Erro:</strong> Falha ao conectar ao banco de dados. Contate o administrador.
            </div>");
    }
}



// ============================================
// 4. VALIDAÇÃO DE LICENÇA
// ============================================

function _sigm_core_init($token, $key = null, $iv = null) {
    if (empty($token)) {
        return 'CHAVE_VAZIA';
    }

    try {
        $key = $key ?? env('LICENSE_SECRET_KEY', 'SIGM_MASTER_ULTRA_SECRET_KEY');
        $iv = $iv ?? env('LICENSE_SECRET_IV', 'SIGM_IV_VECTOR_123');

        $hash_key = hash('sha256', $key);
        $hash_iv = substr(hash('sha256', $iv), 0, 16);
        
        $decrypted = openssl_decrypt(base64_decode($token), 'AES-256-CBC', $hash_key, 0, $hash_iv);
        $dados = json_decode($decrypted, true);

        if (!$dados || !is_array($dados)) {
            return 'TOKEN_INVALIDO';
        }

        // Validação de Domínio (permitir localhost para desenvolvimento)
        $dominio_atual = parse_url(env('DOMAIN', ($_SERVER['HTTPS'] ?? 'off') !== 'off' ? 'https://' . $_SERVER['HTTP_HOST'] : 'http://' . $_SERVER['HTTP_HOST']), PHP_URL_HOST) ?: $_SERVER['SERVER_NAME'];
        $dominio_licenca = parse_url($dados['d'], PHP_URL_HOST) ?: $dados['d'];

        if ($dominio_atual !== $dominio_licenca && $dominio_atual !== 'localhost') {
            return 'DOMINIO_NAO_AUTORIZADO';
        }

        // Validação de Expiração
        if (strtotime(date('Y-m-d')) > strtotime($dados['e'])) {
            return 'LICENCA_EXPIRADA';
        }

        return true; 
    } catch (Exception $e) {
        error_log("License validation error: " . $e->getMessage());
        return 'ERRO_FATAL';
    }
}

// Buscar licença do banco
try {
    $sql_lic = "SELECT chave_licenca FROM configuracoes_sistema LIMIT 1";
    $res_lic = $conn->query($sql_lic);
    $licenca_no_banco = ($res_lic && $res_lic->num_rows > 0) ? $res_lic->fetch_assoc()['chave_licenca'] : '';
} catch (Exception $e) {
    error_log("License fetch error: " . $e->getMessage());
    $licenca_no_banco = '';
}

// Definir se página é exceção (não bloquear)
$is_admin_page = (basename($_SERVER['PHP_SELF']) == 'admin_licenca.php' || 
                  basename($_SERVER['PHP_SELF']) == 'gerar_licenca.php');

// Executar validação
$status_licenca = _sigm_core_init($licenca_no_banco);

// Verificação de Bloqueio
if ($status_licenca !== true && !$is_admin_page) {
    header('Content-Type: text/html; charset=utf-8');
    
    $msg = "O núcleo do sistema não pôde ser validado.";
    if ($status_licenca == 'LICENCA_EXPIRADA') {
        $msg = "Sua licença expirou. Entre em contato com a Origens Technology.";
    } elseif ($status_licenca == 'DOMINIO_NAO_AUTORIZADO') {
        $msg = "Este domínio não está autorizado para esta licença.";
    } elseif ($status_licenca == 'TOKEN_INVALIDO' || $status_licenca == 'CHAVE_VAZIA') {
        $msg = "A chave de licença no banco de dados está corrompida ou é inválida.";
    }

    die("<div style='background:#0f172a;color:#fff;padding:50px;text-align:center;font-family:sans-serif;height:100vh;display:flex;flex-direction:column;justify-content:center;align-items:center;'>
            <h2 style='color:#ef4444;'>⚠️ BLOQUEIO DE SEGURANÇA</h2>
            <p style='color:#94a3b8;max-width:500px;'>" . htmlspecialchars($msg) . "</p>
            <br>
            <a href='admin_licenca.php' style='background:#2563eb;color:#fff;padding:12px 25px;text-decoration:none;border-radius:8px;font-weight:bold;'>Inserir Nova Licença</a>
         </div>");
}

// ============================================
// 5. FUNÇÕES DE SEGURANÇA CENTRALIZADAS
// ============================================

/**
 * Sanitizar entrada do usuário contra XSS
 */
function sanitizeInput($data) {
    if (is_array($data)) {
        return array_map('sanitizeInput', $data);
    }
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

/**
 * Validar entrada obrigatória
 */
function validateRequired($field, $name = 'Campo') {
    if (empty($field)) {
        throw new InvalidArgumentException("$name é obrigatório");
    }
    return sanitizeInput($field);
}

/**
 * Validar email
 */
function validateEmail($email) {
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException("Email inválido: " . htmlspecialchars($email));
    }
    return $email;
}

/**
 * Validar data no formato YYYY-MM-DD
 */
function validateDate($date, $format = 'Y-m-d') {
    $d = DateTime::createFromFormat($format, $date);
    if (!$d || $d->format($format) !== $date) {
        throw new InvalidArgumentException("Data inválida: $date");
    }
    return $date;
}

/**
 * Hash de senha seguro (Argon2)
 */
function hashPassword($password) {
    if (strlen($password) < 8) {
        throw new InvalidArgumentException("Senha deve ter mínimo 8 caracteres");
    }
    return password_hash($password, PASSWORD_ARGON2I, ['memory_cost' => 65536, 'time_cost' => 4, 'threads' => 1]);
}

/**
 * Verificar senha
 */
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

/**
 * Obter IP real do usuário
 */
function getUserIP() {
    if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
        $ip = $_SERVER['HTTP_CLIENT_IP'];
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ip = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0];
    } else {
        $ip = $_SERVER['REMOTE_ADDR'];
    }
    $ip = filter_var(trim($ip), FILTER_VALIDATE_IP);
    return $ip ?: '0.0.0.0';
}

/**
 * Gerar token CSRF
 */
function generateCsrfToken() {
  return SecurityHelper::generateCsrfToken();
}

/**
 * Validar token CSRF (use com hash_equals para proteção contra timing attack)
 */
function validateCsrfToken($token) {
    return SecurityHelper::validateCsrfToken($token);
}

/**
 * Executar query preparada com segurança
 */
function executeQuery($conn, $sql, $types = '', ...$params) {
    try {
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Erro ao preparar query: " . $conn->error);
        }
        
        if (!empty($types) && !empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        
        if (!$stmt->execute()) {
            throw new Exception("Erro ao executar query: " . $stmt->error);
        }
        
        return $stmt;
    } catch (Exception $e) {
        error_log("Query Error: " . $e->getMessage() . " | SQL: " . $sql);
        throw $e;
    }
}

/**
 * Validar horário no formato H:i ou H:i:s e normalizar para H:i:s.
 */
function validateTime(string $time): string {
    $time = trim($time);
    foreach (['H:i:s', 'H:i'] as $format) {
        $d = DateTime::createFromFormat($format, $time);
        if ($d && $d->format($format) === $time) {
            return $d->format('H:i:s');
        }
    }
    throw new InvalidArgumentException("Horário inválido: $time");
}

/**
 * Converte string numérica brasileira para float seguro.
 */
function parseBrazilianDecimal(string $valor): float {
    $valor = trim($valor);
    if ($valor === '') {
        throw new InvalidArgumentException('Valor numérico vazio.');
    }
    $limpo = str_replace(['.', ' '], '', $valor);
    $limpo = str_replace(',', '.', $limpo);
    if (!is_numeric($limpo)) {
        throw new InvalidArgumentException("Valor decimal inválido: $valor");
    }
    return (float) $limpo;
}

/**
 * Upload de arquivo seguro com validação de extensão e tamanho.
 */
function safeUploadFile(array $file, array $allowedExtensions, int $maxSizeBytes, string $uploadDir): array {
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Erro no upload de arquivo: ' . $file['error']);
    }

    if ($file['size'] > $maxSizeBytes) {
        throw new RuntimeException('Arquivo muito grande. Tamanho máximo permitido: ' . ($maxSizeBytes / 1024 / 1024) . ' MB');
    }

    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, $allowedExtensions, true)) {
        throw new RuntimeException('Extensão de arquivo não permitida: ' . htmlspecialchars($extension));
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extension;
    $targetDir = rtrim($uploadDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true)) {
        throw new RuntimeException('Falha ao criar diretório de upload.');
    }

    $destination = $targetDir . $filename;
    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new RuntimeException('Falha ao mover arquivo enviado.');
    }

    return [
        'path' => $destination,
        'filename' => $filename,
    ];
}

// ============================================
// 6. FUNÇÕES DE FORMATAÇÃO
// ============================================

/**
 * Formata números para o padrão brasileiro com tratamento de NULL
 * Ex: 1250.5 -> 1.250,50
 */
function FormatarNum($valor, $decimais = 2) {
    $num = is_numeric($valor) ? floatval($valor) : 0;
    return number_format($num, $decimais, ',', '.');
}

/**
 * Formata valores monetários (R$)
 * Ex: 1250.5 -> R$ 1.250,50
 */
function FormatarMoeda($valor) {
    return 'R$ ' . FormatarNum($valor, 2);
}

/**
 * Converte data do banco (2026-02-26) para o Brasil (26/02/2026)
 * Também aceita DATETIME (2026-02-26 10:00:00)
 */
function FormatarData($data) {
    if (empty($data) || $data === '0000-00-00') return "--/--/----";
    return date('d/m/Y', strtotime($data));
}

/**
 * Converte data e hora para o padrão brasileiro
 * Ex: 26/02/2026 10:44
 */
function FormatarDataHora($data) {
    if (empty($data) || $data === '0000-00-00 00:00:00') return "--/--/---- --:--";
    return date('d/m/Y H:i', strtotime($data));
}

/**
 * Retorna apenas a hora formatada
 * Ex: 10:44
 */
function FormatarHora($hora) {
    if (empty($hora)) return "--:--";
    return date('H:i', strtotime($hora));
}

// ============================================
// 7. FUNÇÕES DE LOGGING
// ============================================

/**
 * Registrar ação no log do sistema com prepared statement
 */
function registrarLog($conn, $acao, $tabela_afetada = '', $dados_extra = '') {
    try {
        $user_id = (int)($_SESSION['usuario_id'] ?? $_SESSION['id'] ?? 0);
        $matricula = trim((string)($_SESSION['matricula'] ?? ''));
        $nome = trim((string)($_SESSION['nome'] ?? ''));

        if ($user_id > 0 && ($matricula === '' || $nome === '')) {
            $stmt_usuario = $conn->prepare("SELECT matricula, nome_completo FROM usuarios WHERE id = ?");
            if (!$stmt_usuario) {
                throw new Exception("Erro ao preparar consulta do usuário: " . $conn->error);
            }
            $stmt_usuario->bind_param("i", $user_id);
            if (!$stmt_usuario->execute()) {
                throw new Exception("Erro ao consultar usuário: " . $stmt_usuario->error);
            }
            $usuario = $stmt_usuario->get_result()->fetch_assoc();
            $stmt_usuario->close();

            if ($usuario) {
                $matricula = $matricula !== '' ? $matricula : (string)$usuario['matricula'];
                $nome = $nome !== '' ? $nome : (string)$usuario['nome_completo'];
                $_SESSION['matricula'] = $matricula;
                $_SESSION['nome'] = $nome;
            }
        }

        $ip_usuario = getUserIP();
        $acao = mb_substr(trim((string)$acao), 0, 2000, 'UTF-8');
        $tabela_afetada = mb_substr(trim((string)$tabela_afetada), 0, 100, 'UTF-8');
        $dados_extra = mb_substr(trim(strip_tags((string)$dados_extra)), 0, 2000, 'UTF-8');
        $usuario_id = $user_id > 0 ? $user_id : null;
        $matricula = $matricula !== '' ? $matricula : null;
        $nome = $nome !== '' ? $nome : null;

        $stmt = $conn->prepare(
            "INSERT INTO logs_sistema (usuario_id, matricula, nome_usuario, acao, tabela_afetada, ip_usuario, dados_extra)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        if (!$stmt) {
            throw new Exception("Erro ao preparar log: " . $conn->error);
        }

        $stmt->bind_param("issssss", $usuario_id, $matricula, $nome, $acao, $tabela_afetada, $ip_usuario, $dados_extra);
        if (!$stmt->execute()) {
            throw new Exception("Erro ao executar log: " . $stmt->error);
        }

        $stmt->close();
        $GLOBALS['SIGM_AUDIT_EXPLICIT_LOGGED'] = true;
        return true;
    } catch (Exception $e) {
        error_log("Falha ao registrar log: " . $e->getMessage());
        return false;
    }
}

function registrarAuditoriaRequisicao($conn): void {
    $script = $_SERVER['SCRIPT_FILENAME'] ?? '';
    $diretorio = $script !== '' ? basename(dirname($script)) : '';
    $modulos = [
        'almoxarifado', 'dp', 'frotas', 'manutencao', 'perfil', 'producao',
        'qualidade', 'rdo', 'RelatorioDiario', 'relatorios', 'seguranca', 'treinamentos',
    ];

    if (!in_array($diretorio, $modulos, true)
        || (empty($_SESSION['usuario_id']) && empty($_SESSION['id']))
        || !empty($GLOBALS['SIGM_AUDIT_EXPLICIT_LOGGED'])) {
        return;
    }

    $arquivo = basename($script);
    $metodo = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $status = http_response_code();
    $status = is_int($status) && $status >= 100 ? $status : 200;
    $descricao = '';

    $mapaArquivos = [
        'lancar_rdo.php' => 'Abriu o formulário de lançamento de RDO',
        'listar_rdos.php' => 'Consultou a lista de RDOs',
        'dashboard_bicos_pato.php' => 'Consultou o mapa de bicos do equipamento',
        'editar_rdo.php' => 'Abriu o formulário de edição de RDO',
        'ver_rdo.php' => 'Consultou um RDO',
        'configuracao_equipamento.php' => 'Consultou ou alterou os parâmetros de equipamento',
        'processar_rdo.php' => 'Lançou um RDO',
        'atualizar_rdo.php' => 'Atualizou um RDO',

        'checklist_veiculo.php' => 'Abriu o formulário de checklist de um veículo',
        'salvar_checklist.php' => 'Registrou um checklist de veículo',
        'historico_vistorias.php' => 'Consultou o histórico de vistorias de veículos',
        'frota.php' => 'Consultou o painel da frota',
        'cadastrar_veiculo.php' => 'Cadastrou ou consultou veículos',
        'liberar_veiculo.php' => 'Liberou um veículo',

        'index.php' => $diretorio === 'RelatorioDiario'
            ? 'Consultou o Relatório Diário'
            : 'Acessou uma página do módulo',
        'relatorio_performance.php' => 'Consultou o Relatório de Performance',
        'relatorio_executivo.php' => 'Consultou o Relatório Executivo',
        'relatorio_apresentacao.php' => 'Consultou a apresentação de relatórios',
        'relatorio_ssma.php' => 'Consultou o relatório SSMA',
        'relatorio_ssma_apresentacao.php' => 'Consultou a apresentação SSMA',

        'solicitar_servico.php' => 'Solicitou ou consultou um serviço de manutenção',
        'gerenciar_os.php' => 'Consultou a gestão de ordens de serviço',
        'salvar_os.php' => 'Criou uma ordem de serviço',
        'atualizar_os.php' => 'Atualizou uma ordem de serviço',
        'atualizar_os_completa.php' => 'Editou uma ordem de serviço',
        'atualizar_status_os.php' => 'Alterou o status de uma ordem de serviço',
        'cancelar_ss.php' => 'Cancelou uma solicitação de serviço',
        'passagem' => 'Registrou uma passagem de turno',

        'almoxarifado_dashboard.php' => 'Consultou o painel do almoxarifado',
        'almoxarifado_historico.php' => 'Consultou o histórico do almoxarifado',
        'almoxarifado_movimentar.php' => 'Registrou uma movimentação no almoxarifado',
        'almoxarifado_cadastrar.php' => 'Cadastrou ou consultou itens do almoxarifado',
        'dar_baixa_ferramenta.php' => 'Deu baixa em ferramenta',
        'excluir_historico.php' => 'Excluiu movimentação do histórico',
        'salvar_editar_historico.php' => 'Editou ou devolveu uma movimentação',

        'dashboard_qualidade.php' => 'Consultou o painel de qualidade',
        'cadastrar_qualidade.php' => 'Cadastrou uma amostra de qualidade',
        'editar_amostra.php' => 'Editou uma amostra de qualidade',
        'excluir_amostra.php' => 'Excluiu uma amostra de qualidade',
        'listar_amostras.php' => 'Consultou amostras de qualidade',

        'producao.php' => $metodo === 'POST' ? 'Registrou dados de produção' : 'Consultou a produção',
        'ponto.php' => 'Consultou o ponto',
        'editar_ponto_individual.php' => 'Editou o ponto de um colaborador',
        'escala.php' => 'Consultou a escala',
        'ajax_salvar_escala.php' => 'Atualizou uma escala',
        'gestao_dp.php' => 'Consultou a gestão de DP',
        'processar_cargo.php' => 'Processou um cargo',
        'rh_gestao_cargos.php' => 'Gerenciou cargos',

        'perfil.php' => 'Consultou ou atualizou o perfil',
        'processar_assinatura.php' => 'Registrou uma assinatura',
        'assinatura_epi.php' => 'Consultou assinaturas de EPIs',

        'seguranca_dashboard.php' => 'Consultou o painel de segurança',
        'processar_epi_inspecao.php' => 'Processou inspeção de EPI',
        'processar_epi_validade.php' => 'Atualizou validade de EPI',
        'processar_treinamento.php' => 'Registrou um treinamento',
        'cartao_bloqueio.php' => 'Consultou o cartão de bloqueio',
        'importar_hht.php' => 'Importou dados de HHT',

        'matriz.php' => 'Consultou a matriz de treinamentos',
        'matriz_individual.php' => 'Consultou a matriz individual',
        'cadastrar.php' => 'Cadastrou um treinamento',
        'editar.php' => 'Editou um treinamento',
        'excluir.php' => 'Excluiu um treinamento',
        'exportar.php' => 'Exportou dados de treinamentos',
    ];

    $descricao = $mapaArquivos[$arquivo] ?? 'Acessou ' . $diretorio;

    if (str_contains($arquivo, 'passagem') && str_contains($arquivo, 'turno')) {
        $descricao = $metodo === 'POST'
            ? 'Registrou uma passagem de turno'
            : 'Consultou a passagem de turno';
    }

    if (isset($_GET['id']) && is_numeric($_GET['id'])) {
        if (in_array($arquivo, ['editar_rdo.php', 'ver_rdo.php'], true)) {
            $descricao .= ' #' . (int)$_GET['id'];
        }
    }

    if ($arquivo === 'checklist_veiculo.php') {
        $veiculoId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        $tipo = strtolower((string)($_GET['tipo'] ?? 'inspecao'));
        if ($veiculoId) {
            $stmtVeiculo = $conn->prepare("SELECT prefixo FROM frota_alugada WHERE id = ?");
            if ($stmtVeiculo) {
                $stmtVeiculo->bind_param('i', $veiculoId);
                $stmtVeiculo->execute();
                $veiculo = $stmtVeiculo->get_result()->fetch_assoc();
                $stmtVeiculo->close();
                if ($veiculo) {
                    $rotuloTipo = match ($tipo) {
                        'saida' => 'retirada',
                        'baixa' => 'devolução',
                        default => 'inspeção',
                    };
                    $descricao = "Abriu o checklist de {$rotuloTipo} do veículo {$veiculo['prefixo']}";
                }
            }
        }
    }

    if ($diretorio === 'rdo' && $arquivo === 'processar_rdo.php' && $metodo === 'POST') {
        $dataRdo = is_string($_POST['data_rdo'] ?? null) ? trim($_POST['data_rdo']) : '';
        $turnoRdo = is_string($_POST['turno'] ?? null) ? trim($_POST['turno']) : '';
        $detalhes = [];
        if ($dataRdo !== '') $detalhes[] = "data {$dataRdo}";
        if ($turnoRdo !== '') $detalhes[] = "turno {$turnoRdo}";
        $descricao = 'Lançou um RDO';
        if ($detalhes) $descricao .= ' (' . implode(', ', $detalhes) . ')';
    }

    if ($arquivo === 'atualizar_rdo.php' && $metodo === 'POST') {
        $rdoId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        $descricao = $rdoId ? 'Atualizou o RDO #' . (int)$rdoId : 'Atualizou um RDO';
    }

    if ($diretorio === 'RelatorioDiario' && $arquivo === 'index.php') {
        $dataRelatorio = is_string($_POST['data'] ?? ($_GET['data'] ?? null))
            ? trim((string)($_POST['data'] ?? ($_GET['data'] ?? '')))
            : '';
        $descricao = $metodo === 'POST'
            ? 'Salvou o Relatório Diário'
            : 'Consultou o Relatório Diário';
        if ($dataRelatorio !== '') $descricao .= ' de ' . $dataRelatorio;
    }

    registrarLog(
        $conn,
        $descricao,
        $diretorio,
        "Recurso acessado: {$arquivo}; resposta HTTP {$status}"
    );
}

// ============================================
// 8. FUNÇÕES DE CONTROLE DE ACESSO
// ============================================

/**
 * Retorna a cláusula SQL para filtrar usuários fantasmas/ocultos
 * @param string $prefix Prefixo da tabela (ex: 'u.')
 * @param bool $incluir_and Se deve incluir o 'AND' no início
 */
function sqlFiltroVisibilidade($prefix = '', $incluir_and = true) {
    // Defina aqui o ID ou Matrícula do Developer que deve ver TUDO
    $id_developer = 02; 
    
    // Se o usuário logado for o Developer, ele vê todos (filtro vazio)
    if (isset($_SESSION['usuario_id']) && $_SESSION['usuario_id'] == $id_developer) {
        return "";
    }
    
    // Para os outros, aplica o filtro de visibilidade
    $prefix_dot = $prefix ? rtrim($prefix, '.') . '.' : "";
    $clausula = " {$prefix_dot}visibilidade = 'visivel' ";
    
    return $incluir_and ? " AND " . $clausula : " WHERE " . $clausula;
}

// ============================================
// 9. CONFIGURAÇÕES DE SEGURANÇA ADICIONAIS
// ============================================

// Definir timeout de sessão (1 hora = 3600 segundos)
define('SESSION_TIMEOUT', 3600);

// Armazenar IP do usuário na sessão (para auditoria)
if (session_status() === PHP_SESSION_NONE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => $_SERVER['HTTP_HOST'] ?? '',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
if (!isset($_SESSION['user_ip'])) {
    $_SESSION['user_ip'] = getUserIP();
}

register_shutdown_function(function () use ($conn): void {
    registrarAuditoriaRequisicao($conn);
});

// Headers de segurança (prevenir XSS e clickjacking)
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-XSS-Protection: 1; mode=block');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=(self)');
}

// ============================================
// 10. INICIALIZAÇÃO DO HANDLER DE ERROS
// ============================================
require_once(__DIR__ . '/../helpers/ErrorHandler.php');
ErrorHandler::init();

?>