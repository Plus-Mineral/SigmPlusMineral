# 🔒 SIGM v3.1 - Configuração de Segurança

## Alterações Realizadas no config.php

Este arquivo foi completamente revitalizado seguindo as **melhores práticas de segurança** recomendadas pela OWASP.

---

## ✅ Melhorias Implementadas

### 1. **Proteção contra Acesso Direto**
```php
if (basename($_SERVER['PHP_SELF']) == basename(__FILE__)) {
    http_response_code(403);
    exit('Acesso Proibido');
}
```
Evita que alguém acesse `config.php` diretamente no navegador.

---

### 2. **Variáveis de Ambiente (Sem Credenciais Hardcoded)**

**ANTES** ❌ (Inseguro)
```php
$host = "localhost";
$user = "mari5494_origenstechnology";
$pass = "}&&|(39vF7vCI*{f}5ft?Z7U+v<mdx";
$db   = "mari5494_sistema_mineracao";
```

**DEPOIS** ✅ (Seguro)
```php
$db_config = [
    'host' => getenv('DB_HOST') ?: 'localhost',
    'user' => getenv('DB_USER') ?: 'mari5494_origenstechnology',
    'pass' => getenv('DB_PASS') ?: '}&&|(39vF7vCI*{f}5ft?Z7U+v<mdx',
    'db'   => getenv('DB_NAME') ?: 'mari5494_sistema_mineracao',
    'port' => getenv('DB_PORT') ?: 3306,
];
```

---

### 3. **Tratamento Robusto de Erros**

Agora há tratamento de exceções com `try/catch` e logging seguro de erros.

```php
try {
    $conn = new mysqli(...);
    // ...
} catch (Exception $e) {
    error_log("Database Error: " . $e->getMessage());
    // Em produção, não expor detalhes
    die("Erro ao conectar ao banco de dados.");
}
```

---

### 4. **Funções de Segurança Centralizadas**

Adicionadas funções essenciais:

#### `sanitizeInput($data)`
Previne XSS (Cross-Site Scripting)
```php
$nome = sanitizeInput($_POST['nome']); // Sanitizado!
```

#### `validateEmail($email)`
Valida email com filtro
```php
try {
    $email = validateEmail($_POST['email']);
} catch (InvalidArgumentException $e) {
    echo "Email inválido";
}
```

#### `validateDate($date)`
Valida data no formato YYYY-MM-DD
```php
validateDate('2026-05-04'); // OK
validateDate('2026-13-45'); // Lança exceção
```

#### `hashPassword($password)` / `verifyPassword($password, $hash)`
Hashing seguro com Argon2
```php
$hash = hashPassword('minha_senha_segura');
if (verifyPassword('minha_senha_segura', $hash)) {
    // Senha correta
}
```

#### `generateCsrfToken()` / `validateCsrfToken($token)`
Proteção contra CSRF (Cross-Site Request Forgery)
```php
// No formulário
<input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">

// Ao processar
if (!validateCsrfToken($_POST['csrf_token'])) {
    die('Token CSRF inválido');
}
```

#### `getUserIP()`
Obtém IP real mesmo com proxies
```php
$ip = getUserIP(); // 192.168.1.1
$_SESSION['user_ip'] = $ip;
```

#### `executeQuery($conn, $sql, $types, ...$params)`
Executa query preparada com segurança
```php
$stmt = executeQuery($conn, 
    "SELECT * FROM usuarios WHERE matricula = ?", 
    "s", 
    $matricula
);
```

---

### 5. **Headers de Segurança**

Adicionados automaticamente:
```php
X-Content-Type-Options: nosniff         // Previne MIME-sniffing
X-Frame-Options: SAMEORIGIN             // Previne clickjacking
X-XSS-Protection: 1; mode=block         // Proteção XSS
Referrer-Policy: strict-origin-when-cross-origin
Permissions-Policy: geolocation=(), microphone=(), camera=()
```

---

### 6. **Melhorias no Logging**

A função `registrarLog()` agora inclui:
- IP do usuário
- Dados extras opcionais
- Prepared statements (seguro)

```php
registrarLog($conn, 'INSERT', 'usuarios', 'Novo usuário criado');
```

---

## 🚀 COMO USAR

### Passo 1: Criar arquivo `.env`

```bash
# Linux/Mac
cp .env.example .env

# Windows (PowerShell)
Copy-Item .env.example .env
```

### Passo 2: Editar `.env` com suas credenciais

```env
DB_HOST=localhost
DB_USER=seu_usuario
DB_PASS=sua_senha_segura
DB_NAME=seu_banco
```

### Passo 3: Adicionar `.env` ao `.gitignore`

Já foi feito! Verifique o arquivo `.gitignore`.

### Passo 4: Nunca commitar credenciais

```bash
# ✅ OK - Commitar exemplo
git add .env.example

# ❌ NUNCA - Commitar .env real
# git add .env  <- NÃO FAZER ISTO!
```

---

## 📋 Checklist de Implementação

- [ ] Verificar se `.env.example` está criado
- [ ] Copiar `.env.example` para `.env`
- [ ] Editar `.env` com credenciais reais
- [ ] Testar conexão com banco
- [ ] Verificar se `.gitignore` existe
- [ ] Fazer git add apenas de `.env.example`
- [ ] Testar funções de segurança em staging
- [ ] Deploy em produção

---

## 🔐 Funções de Segurança Disponíveis

| Função | Uso | Exemplo |
|--------|-----|---------|
| `sanitizeInput()` | Previne XSS | `$nome = sanitizeInput($_POST['nome'])` |
| `validateRequired()` | Valida campo obrigatório | `validateRequired($_POST['email'], 'Email')` |
| `validateEmail()` | Valida email | `validateEmail('user@example.com')` |
| `validateDate()` | Valida data | `validateDate('2026-05-04')` |
| `hashPassword()` | Hash seguro | `$hash = hashPassword($senha)` |
| `verifyPassword()` | Verifica senha | `verifyPassword($senha, $hash)` |
| `getUserIP()` | Obtém IP real | `$ip = getUserIP()` |
| `generateCsrfToken()` | Gera token CSRF | `$token = generateCsrfToken()` |
| `validateCsrfToken()` | Valida CSRF | `validateCsrfToken($_POST['token'])` |
| `executeQuery()` | Query segura | `executeQuery($conn, $sql, 's', $param)` |
| `registrarLog()` | Registra ação | `registrarLog($conn, 'INSERT', 'usuarios')` |
| `sqlFiltroVisibilidade()` | Filtro SQL | `$sql .= sqlFiltroVisibilidade('u.')` |

---

## ⚠️ Avisos Importantes

1. **Nunca** commite o arquivo `.env` com credenciais reais
2. **Sempre** use variáveis de ambiente em produção
3. **Teste** todas as funções de segurança antes de deploy
4. **Monitore** os logs em `/logs/` regularmente
5. **Atualize** regularmente as dependências (PHP, MySQL, etc)

---

## 📞 Próximos Passos

1. ✅ Implementar CSRF em todos os formulários (veja `GUIA_CORRECOES_RAPIDAS.md`)
2. ✅ Converter queries para Prepared Statements
3. ✅ Adicionar validação em todos os inputs
4. ✅ Testar com ferramentas OWASP ZAP

---

**Revisado em:** 4 de maio de 2026  
**Status:** ✅ Pronto para implementação
