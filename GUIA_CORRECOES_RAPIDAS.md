# GUIA DE CORREÇÕES RÁPIDAS - SIGM v3.1

> **PRIORIDADE MÁXIMA**: Implementar correções críticas antes do próximo deploy

---

## 🔴 CORREÇÕES CRÍTICAS (Implementar HOJE)

### 1. Criar arquivo config.php seguro

**Arquivo:** `config.php`

```php
<?php
/**
 * SIGM - Configuração Central Segura
 * Protegido contra acesso direto
 */

// Evitar acesso direto ao arquivo
if (basename($_SERVER['PHP_SELF']) == basename(__FILE__)) {
    http_response_code(403);
    die('Acesso Proibido');
}

// ============================================
// 1. CONFIGURAÇÕES DE BANCO DE DADOS
// ============================================
// Usar variáveis de ambiente (criar arquivo .env na raiz)
$db_host = getenv('DB_HOST') ?: 'localhost';
$db_user = getenv('DB_USER') ?: 'root';
$db_pass = getenv('DB_PASS') ?: '';
$db_name = getenv('DB_NAME') ?: 'sigm';
$db_port = getenv('DB_PORT') ?: 3306;

// ============================================
// 2. CONEXÃO COM BD
// ============================================
try {
    $conn = new mysqli($db_host, $db_user, $db_pass, $db_name, $db_port);
    
    // Verificar conexão
    if ($conn->connect_error) {
        throw new Exception("Falha na conexão: " . $conn->connect_error);
    }
    
    // Definir charset
    if (!$conn->set_charset("utf8mb4")) {
        throw new Exception("Erro ao definir charset: " . $conn->error);
    }
    
    // Configurações adicionais
    $conn->query("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
    
} catch (Exception $e) {
    // Log do erro (não expor em produção)
    error_log("Database Error: " . $e->getMessage());
    
    if (getenv('APP_DEBUG')) {
        die("Erro de Banco de Dados: " . $e->getMessage());
    } else {
        die("Erro ao conectar ao banco de dados. Contate o administrador.");
    }
}

// ============================================
// 3. CONFIGURAÇÕES DE APLICAÇÃO
// ============================================
define('DOMAIN', getenv('DOMAIN') ?: 'http://localhost');
define('APP_DEBUG', getenv('APP_DEBUG') ?: false);
define('SESSION_TIMEOUT', 3600); // 1 hora

// ============================================
// 4. CONFIGURAÇÕES DE SEGURANÇA
// ============================================
define('MAX_FILE_SIZE', 5242880); // 5MB
define('ALLOWED_MIME_TYPES', ['image/jpeg', 'image/png', 'image/gif']);
define('ALLOWED_EXTENSIONS', ['jpg', 'jpeg', 'png', 'gif']);

// ============================================
// 5. CONFIGURAÇÕES DE EMAIL
// ============================================
$MAIL_CONFIG = [
    'host' => getenv('MAIL_HOST') ?: 'smtp.seuservidor.com.br',
    'port' => getenv('MAIL_PORT') ?: 587,
    'user' => getenv('MAIL_USER') ?: 'sistema@plusmineral.com.br',
    'password' => getenv('MAIL_PASSWORD') ?: '',
    'secure' => getenv('MAIL_SECURE') ?: 'tls',
];

// ============================================
// 6. FUNÇÕES GLOBAIS SEGURAS
// ============================================

/**
 * Sanitizar entrada do usuário
 */
function sanitizeInput($data) {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

/**
 * Preparar statement de forma segura
 */
function executeQuery($conn, $sql, $types, ...$params) {
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception("Erro ao preparar query: " . $conn->error);
    }
    
    if (!empty($types)) {
        $stmt->bind_param($types, ...$params);
    }
    
    if (!$stmt->execute()) {
        throw new Exception("Erro ao executar query: " . $stmt->error);
    }
    
    return $stmt;
}

/**
 * Gerar token CSRF
 */
function generateCsrfToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validar token CSRF
 */
function validateCsrfToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

?>
```

**Criar também `.env` (não commitar no git):**
```env
DB_HOST=localhost
DB_USER=root
DB_PASS=sua_senha_segura
DB_NAME=sigm
DB_PORT=3306
DOMAIN=http://localhost
APP_DEBUG=false
MAIL_HOST=smtp.seuservidor.com.br
MAIL_PORT=587
MAIL_USER=sistema@plusmineral.com.br
MAIL_PASSWORD=sua_senha_de_email
MAIL_SECURE=tls
```

---

### 2. Criar SecurityHelper.php

**Arquivo:** `helpers/SecurityHelper.php`

```php
<?php
/**
 * SecurityHelper - Funções de segurança centralizadas
 */

class SecurityHelper {
    
    /**
     * Obter IP real do usuário
     */
    public static function getUserIP() {
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            $ip = $_SERVER['HTTP_CLIENT_IP'];
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ip = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0];
        } else {
            $ip = $_SERVER['REMOTE_ADDR'];
        }
        return filter_var($ip, FILTER_VALIDATE_IP) ?: '0.0.0.0';
    }
    
    /**
     * Validar entrada obrigatória
     */
    public static function validateRequired($field, $name) {
        if (empty($field)) {
            throw new InvalidArgumentException("$name é obrigatório");
        }
        return sanitizeInput($field);
    }
    
    /**
     * Validar email
     */
    public static function validateEmail($email) {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException("Email inválido");
        }
        return strtolower($email);
    }
    
    /**
     * Validar data
     */
    public static function validateDate($date, $format = 'Y-m-d') {
        $d = \DateTime::createFromFormat($format, $date);
        return $d && $d->format($format) === $date;
    }
    
    /**
     * Hash de senha seguro
     */
    public static function hashPassword($password) {
        if (strlen($password) < 8) {
            throw new InvalidArgumentException("Senha deve ter mínimo 8 caracteres");
        }
        return password_hash($password, PASSWORD_ARGON2I);
    }
    
    /**
     * Verificar senha
     */
    public static function verifyPassword($password, $hash) {
        return password_verify($password, $hash);
    }
}
?>
```

---

### 3. Converter queries com SQL Injection para Prepared Statements

**ANTES (dp/ponto.php - INSEGURO):**
```php
$sql = "SELECT * FROM registro_ponto WHERE usuario_id = $user_id AND data_registro LIKE '$mes%'";
$result = $conn->query($sql);
```

**DEPOIS (SEGURO):**
```php
$mes_pattern = $mes . '%';
$stmt = $conn->prepare("SELECT * FROM registro_ponto WHERE usuario_id = ? AND data_registro LIKE ?");
$stmt->bind_param("is", $user_id, $mes_pattern);
$stmt->execute();
$result = $stmt->get_result();
```

---

### 4. Adicionar CSRF Protection a todos os forms

**Em cada formulário POST, adicionar:**

```php
<?php
// No controller/processamento
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die('Erro de segurança: token inválido');
    }
    // Processar dados
}
?>

<!-- No HTML do formulário -->
<form method="POST">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
    <!-- outros campos -->
    <button type="submit">Enviar</button>
</form>
```

---

## 🟠 CORREÇÕES DE ALTO IMPACTO (Essa semana)

### 5. Centralizar código duplicado

**ANTES (seguranca/gerar_credencial.php + seguranca/visualizar_credencial.php):**
```php
// Código duplicado em ambos arquivos
$icones_map = [ ... ]; // 300+ linhas
function getCorStatus($data_br) { ... }
```

**DEPOIS - Criar `/config/seguranca_config.php`:**
```php
<?php
define('SEGURANCA_ICONES', [
    "NR 01 - Integração ao Ambiente da Mineração" => "nr01-06-22.png",
    "NR 06 - Equipamentos de Proteção (EPI)" => "nr01-06-22.png",
    // ... resto dos ícones
]);

function getCorStatus($data_br) {
    if (empty($data_br) || $data_br == '___/___/___') return '#ddd';
    $partes = explode('/', $data_br);
    if(count($partes) < 3) return '#ddd';
    
    $data_venc = strtotime($partes[2].'-'.$partes[1].'-'.$partes[0]);
    $hoje = strtotime(date('Y-m-d'));
    $trinta_dias = strtotime('+30 days', $hoje);

    if ($data_venc < $hoje) return '#d00';
    if ($data_venc <= $trinta_dias) return '#ffc107';
    return '#004085';
}
?>
```

**NOS ARQUIVOS - usar:**
```php
<?php
require_once(__DIR__ . '/../../config/seguranca_config.php');

// Usar constante
foreach (SEGURANCA_ICONES as $nome => $icone) { ... }
```

---

### 6. Converter funções para classe QueryBuilder básica

**Arquivo:** `helpers/QueryBuilder.php`

```php
<?php
class QueryBuilder {
    private $conn;
    private $query = '';
    private $params = [];
    private $types = '';
    
    public function __construct($connection) {
        $this->conn = $connection;
    }
    
    public function select($fields = '*') {
        $this->query = "SELECT $fields ";
        return $this;
    }
    
    public function from($table) {
        $this->query .= "FROM $table ";
        return $this;
    }
    
    public function where($condition, $value, $type) {
        $this->query .= "WHERE $condition ";
        $this->params[] = $value;
        $this->types .= $type;
        return $this;
    }
    
    public function execute() {
        $stmt = $this->conn->prepare($this->query);
        if (!empty($this->params)) {
            $stmt->bind_param($this->types, ...$this->params);
        }
        $stmt->execute();
        return $stmt->get_result();
    }
}
?>
```

---

## 🟡 MELHORIAS DE PERFORMANCE (Próximas 2 semanas)

### 7. Otimizar Query N+1 em manutencao/gerenciar_os.php

**ANTES (LENTO - 1 + N queries):**
```php
$res_monitor = $conn->query("SELECT * FROM manutencao_ordens_servico...");
while($row = $res_monitor->fetch_assoc()) {
    $os_id = $row['id'];
    $sql_equipe = "SELECT ... FROM manutencao_os_equipe WHERE os_id = $os_id";
    $res_equipe = $conn->query($sql_equipe); // QUERIES REPETIDAS!
}
```

**DEPOIS (RÁPIDO - 1 query):**
```php
$sql = "SELECT o.*, 
               GROUP_CONCAT(u.nome_completo SEPARATOR ', ') as equipe_nomes,
               COUNT(m.id) as total_materiais
        FROM manutencao_ordens_servico o
        LEFT JOIN manutencao_os_equipe e ON o.id = e.os_id
        LEFT JOIN usuarios u ON e.usuario_id = u.id
        LEFT JOIN manutencao_os_materiais m ON o.id = m.os_id
        GROUP BY o.id
        ORDER BY o.data_inicio DESC";

$stmt = $conn->prepare($sql);
$stmt->execute();
$res_monitor = $stmt->get_result();
```

---

### 8. Adicionar Índices ao Banco de Dados

**Execute no MySQL:**
```sql
-- Índices críticos
CREATE INDEX idx_usuarios_matricula ON usuarios(matricula);
CREATE INDEX idx_registro_ponto_usuario ON registro_ponto(usuario_id, data_registro);
CREATE INDEX idx_seguranca_trein_matricula ON seguranca_treinamentos(matricula);
CREATE INDEX idx_manutencao_os_data ON manutencao_ordens_servico(data_inicio);
CREATE INDEX idx_rdo_data ON rdo_mineracao(data_rdo, turno);
CREATE INDEX idx_qualidade_data ON qualidade(data_amostra);

-- Verificar índices existentes
SHOW INDEXES FROM usuarios;
SHOW INDEXES FROM registro_ponto;
```

---

## ✅ CHECKLIST DE IMPLEMENTAÇÃO

### Semana 1
- [ ] Criar `config.php` com variáveis de ambiente
- [ ] Criar `.env` (adicionar ao .gitignore)
- [ ] Criar `helpers/SecurityHelper.php`
- [ ] Testar conexão com BD
- [ ] Remover credenciais de `backup_automatico.php`

### Semana 2
- [ ] Converter queries de `dp/ponto.php` para Prepared Statements
- [ ] Adicionar CSRF tokens a todos os forms
- [ ] Centralizar código duplicado de segurança
- [ ] Criar `helpers/QueryBuilder.php`
- [ ] Testar segurança com ferramentas OWASP

### Semana 3
- [ ] Otimizar query N+1 em `manutencao/gerenciar_os.php`
- [ ] Adicionar índices ao BD
- [ ] Implementar paginação em `admin_usuarios.php`
- [ ] Criar documentação README.md

### Semana 4
- [ ] Fazer review final de código
- [ ] Testes de segurança
- [ ] Deploy em staging
- [ ] Deploy em produção

---

## 🔗 REFERÊNCIAS RECOMENDADAS

- [OWASP Top 10](https://owasp.org/www-project-top-ten/)
- [PHP Security](https://www.php.net/manual/en/security.php)
- [MySQL Prepared Statements](https://www.php.net/manual/en/mysqli.quickstart.prepared-statements.php)
- [PSR-12 PHP Coding Standards](https://www.php-fig.org/psr/psr-12/)

---

**Próximos passos:** Começar com as correções críticas desta semana. Após completar, revisar novamente o código para garantir conformidade.
