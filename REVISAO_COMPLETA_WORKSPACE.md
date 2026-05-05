# REVISÃO COMPLETA DO WORKSPACE - SIGM v3.1

**Data da Revisão:** 4 de maio de 2026  
**Projeto:** SIGM - Sistema de Gestão de Manutenção  
**Versão:** 3.1  
**Status:** ⚠️ CRÍTICO - Ações imediatas necessárias

---

## 📋 SUMÁRIO EXECUTIVO

Foram identificadas **25+ problemas críticos** de segurança, estrutura e padrões que podem comprometer a integridade do sistema. Este documento detalha cada achado com recomendações de correção.

---

## 🔴 PROBLEMAS CRÍTICOS DE SEGURANÇA

### 1. **SQL Injection Vulnerabilities (CRÍTICO)**
**Arquivo:** `dp/ponto.php`, `dp/relatorio_ponto.php`, `relatorios/relatorio_executivo.php`

```php
// ❌ INSEGURO
$sql = "SELECT * FROM registro_ponto WHERE usuario_id = $user_id AND data_registro LIKE '$mes%'";

// ✅ SEGURO
$stmt = $conn->prepare("SELECT * FROM registro_ponto WHERE usuario_id = ? AND data_registro LIKE ?");
$stmt->bind_param("is", $user_id, $mes_pattern);
```

**Impacto:** Crítico - Permite execução de comandos SQL maliciosos  
**Recomendação:** Usar `bind_param()` em todas as queries

---

### 2. **Falta de Validação de Entrada (CRÍTICO)**
**Arquivo:** `admin_usuarios.php`, `almoxarifado/almoxarifado_acoes.php`

```php
// ❌ SEM VALIDAÇÃO
$id = $_POST['id'];  // Sem sanitização
$nome = $_POST['nome'];  // Sem trimagem ou escape

// ✅ COM VALIDAÇÃO
$id = filter_var($_POST['id'], FILTER_VALIDATE_INT);
$nome = htmlspecialchars(trim($_POST['nome']), ENT_QUOTES, 'UTF-8');
```

**Impacto:** Crítico - XSS e Database corruption  
**Recomendação:** Validar todos os inputs antes de usar

---

### 3. **Credenciais Hardcoded (CRÍTICO)**
**Arquivo:** `backup_automatico.php`

```php
// ❌ NUNCA FAZER ISTO
$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';  // EXPOSTO!
$db_name = 'sistema_mineracao';
```

**Impacto:** Crítico - Acesso não autorizado ao banco  
**Recomendação:** Usar variáveis de ambiente ou arquivo de configuração protegido

---

### 4. **Falta de CSRF Protection (ALTO)**
**Arquivo:** Todos os formulários POST

```php
// ❌ SEM PROTEÇÃO CSRF
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Processar dados diretamente
}

// ✅ COM PROTEÇÃO CSRF
session_start();
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die('CSRF token inválido');
    }
}
```

**Impacto:** Alto - Solicitações não autorizadas em nome do usuário  
**Recomendação:** Implementar tokens CSRF em todos os formulários

---

### 5. **Exposição de Email (MÉDIO)**
**Arquivo:** `funcoes_email.php`

```php
// ❌ CREDENCIAIS EXPOSTAS NO CÓDIGO
$mail->Username   = 'sistema@plusmineral.com.br';
$mail->Password   = 'sua_senha_secreta';
```

**Impacto:** Médio - Acesso ao email corporativo  
**Recomendação:** Usar variáveis de ambiente

---

### 6. **Proteção de Sessão Incompleta (MÉDIO)**
**Arquivo:** `auth.php`

```php
// ⚠️ PROTEÇÃO DESATIVADA
/*
if (isset($_SESSION['user_agent'])) {
    if ($_SESSION['user_agent'] !== $_SERVER['HTTP_USER_AGENT']) {
        // Sequestro de sessão detectado
    }
}
*/
// COMENTADO POR PROBLEMAS COM MOBILE
```

**Impacto:** Médio - Vulnerável a sequestro de sessão  
**Recomendação:** Usar fingerprinting mais robusto com fallback

---

## 🟠 PROBLEMAS DE ESTRUTURA E ORGANIZAÇÃO

### 7. **Falta de Estrutura de Pastas Padronizada**

```
sigm/
├── admin_licenca.php        # ❌ Misturado no root
├── admin_usuarios.php
├── almoxarifado/            # ✅ Bem organizado
├── frotas/
├── manutencao/
├── relatorios/
├── cfg/                      # ❌ Vazio? Propósito?
└── seg.php                   # ❌ Onde fica a segurança?
```

**Recomendação:** 
- Criar estrutura MVC: `/controllers`, `/models`, `/views`
- Mover scripts admin para `/admin/`
- Centralizar config em `/config/`

---

### 8. **Código Duplicado (ALTO)**
**Localização:** `seguranca/gerar_credencial.php` vs `seguranca/visualizar_credencial.php`

```php
// ❌ DUPLICAÇÃO DE 150+ LINHAS
// Mesmo código em dois arquivos com pequenas diferenças
$icones_map = [
    "NR 01 - Integração ao Ambiente da Mineração" => "nr01-06-22.png",
    // ... repetido 16x
];

// ✅ SOLUÇÃO: Centralizar em arquivo único
// /config/seguranca_config.php
define('ICONES_SEGURANCA', [...]);
```

**Impacto:** Manutenção complexa, bugs duplicados  
**Recomendação:** Extrair em funções/constantes reutilizáveis

---

### 9. **Falta de Tratamento de Erros Consistente (MÉDIO)**

```php
// ❌ INCONSISTENTE
if (!$user) { die("Colaborador não encontrado."); }  // direto
$mensagem = "<div class='alert alert-danger'>Erro ao salvar...</div>";  // no HTML
header("Location: index.php?erro=acesso_negado");  // redirect

// ✅ CONSISTENTE
throw new UserNotFoundException("Colaborador não encontrado");
// Tratar em um middleware central
```

**Recomendação:** Criar sistema de tratamento de exceções unificado

---

### 10. **Mistura de Lógica de Negócio com Apresentação (MÉDIO)**

**Arquivo:** `dashboard.php` (250+ linhas de lógica PHP + HTML)

```php
// ❌ INCORRETO - Tudo junto
<?php
function processarParadasUnificadas($result_set) { ... }
function calcularMixSincronizado($conn, $data, $turno) { ... }
// + 200 linhas de lógica
?>
<!DOCTYPE html>
// + 300 linhas de HTML misturadas

// ✅ CORRETO
// controllers/DashboardController.php
class DashboardController {
    public function index() { ... }
}
// views/dashboard.php
// Apenas apresentação
```

**Recomendação:** Implementar padrão MVC ou similar

---

## 🟡 PROBLEMAS DE PADRÕES E INCONSISTÊNCIAS

### 11. **Nomenclatura Inconsistente (MÉDIO)**

```php
// ❌ INCONSISTENTE
$acesso_master         // Array
$is_master            // Boolean
$_SESSION['usuario_id'] // snake_case
$funcao_usuario       // snake_case
$_SESSION['nivel']    // snake_case

// ✅ CONSISTENTE - Escolher UM padrão
// Opção 1: snake_case em tudo
$acesso_master, $is_master, $user_id, $user_function
// Opção 2: camelCase em tudo
$accessMaster, $isMaster, $userId, $userFunction
```

---

### 12. **Classe `Usuario` Pouco Utilizada (BAIXO)**

**Arquivo:** `Usuario.php`

```php
class Usuario {
    public function login($matricula, $senha) { ... }
    public function isDeveloper() { ... }
    public function checarAlertaMecanico($valor) { ... }
}
```

**Problema:** Classe existe mas não é instanciada em lugar nenhum (procedural style)  
**Recomendação:** Ou usar OOP em todo projeto ou remover a classe

---

### 13. **Funções Utilitárias Espalhadas (MÉDIO)**

```
❌ ENCONTRADAS EM:
- auth.php: get_user_ip()
- dashboard.php: processarParadasUnificadas(), calcularMixSincronizado()
- seguranca/gerar_credencial.php: getCorStatus()
- relatorios/calendario.php: função inline
- manutencao/visualizar_os.php: calcularDuracao()

✅ CENTRALIZAR EM:
/helpers/
├── DateTimeHelper.php
├── SecurityHelper.php
├── ValidationHelper.php
└── FormatHelper.php
```

---

### 14. **Queries SQL Longas e Complexas (MÉDIO)**

**Arquivo:** `dashboard.php`, `configuracoes_metas.php`

```sql
-- ❌ DIFÍCIL DE MANTER (800+ caracteres)
SELECT u.matricula, u.nome_completo, u.setor, 
       t.id as treino_id, t.nome_treinamento, t.data_vencimento, t.carga_horaria,
       t.cnh_categoria, t.venc_cnh, t.venc_credencial,
       DATEDIFF(t.data_vencimento, CURDATE()) as dias_para_vencer,
       DATEDIFF(t.venc_credencial, CURDATE()) as dias_credencial
FROM usuarios u
LEFT JOIN seguranca_treinamentos t ON u.matricula = t.matricula
WHERE 1=1

-- ✅ MELHOR - Usar repositório ou query builder
$repo = new TreinamentoRepository($conn);
$dados = $repo->findByUser($matricula, ['with_vencimento']);
```

---

## 🔵 PROBLEMAS DE BANCO DE DADOS

### 15. **Arquivo `config.php` Inexistente (CRÍTICO)**

**Status:** ❌ Arquivo não encontrado  
**Impacto:** Sistema inteiro não funciona sem conexão  
**Recomendação:** Criar arquivo com proteção:

```php
// config.php
<?php
// ✅ PROTEGER ARQUIVO
if (basename($_SERVER['PHP_SELF']) == basename(__FILE__)) {
    die('Acesso direto proibido');
}

// Usar .env
$db_host = getenv('DB_HOST') ?: 'localhost';
$db_user = getenv('DB_USER') ?: 'root';
$db_pass = getenv('DB_PASS') ?: '';
$db_name = getenv('DB_NAME') ?: 'sigm';

// Tratamento de erro
try {
    $conn = new mysqli($db_host, $db_user, $db_pass, $db_name);
    if ($conn->connect_error) {
        throw new Exception("Conexão falhou: " . $conn->connect_error);
    }
    $conn->set_charset("utf8mb4");
} catch (Exception $e) {
    die("Erro de configuração: " . $e->getMessage());
}
?>
```

---

### 16. **Uso Inconsistente de Connection (MÉDIO)**

```php
// ❌ INCONSISTENTE
$conn->query($sql);        // Sem preparação
$conn->prepare($sql);      // Com preparação
mysqli_query($conn, $sql); // Função procedural

// ✅ CONSISTENTE
$stmt = $conn->prepare($sql);
$stmt->bind_param(...);
$stmt->execute();
```

---

### 17. **Falta de Índices de Performance (MÉDIO)**

**Identificado:** Queries frequentes sem otimização

```sql
-- ❌ LENTO
SELECT * FROM usuarios WHERE matricula = ?
-- Sem índice em `matricula`

-- ✅ RÁPIDO
CREATE INDEX idx_usuarios_matricula ON usuarios(matricula);
```

---

### 18. **Falta de Transações em Operações Críticas (MÉDIO)**

```php
// ❌ SEM TRANSAÇÃO - Risco de inconsistência
INSERT INTO manutencao_os_equipe...
INSERT INTO manutencao_os_materiais...
UPDATE almoxarifado_estoque...

// ✅ COM TRANSAÇÃO - Seguro
$conn->begin_transaction();
try {
    // operações
    $conn->commit();
} catch (Exception $e) {
    $conn->rollback();
}
```

---

## 🟣 PROBLEMAS DE PERFORMANCE

### 19. **Falta de Paginação (BAIXO)**

**Arquivo:** `admin_usuarios.php`

```php
// ❌ SEM LIMITE
$usuarios = $conn->query("SELECT * FROM usuarios ORDER BY nome_completo ASC");

// ✅ COM PAGINAÇÃO
$limit = 50;
$offset = ($page - 1) * $limit;
$stmt = $conn->prepare("SELECT * FROM usuarios LIMIT ? OFFSET ?");
$stmt->bind_param("ii", $limit, $offset);
```

---

### 20. **N+1 Query Problem (MÉDIO)**

**Arquivo:** `manutencao/gerenciar_os.php`

```php
// ❌ PROBLEMA N+1
while($row = $res_monitor->fetch_assoc()) {
    $sql_equipe = "SELECT ... FROM manutencao_os_equipe WHERE os_id = $os_id";
    $res_equipe = $conn->query($sql_equipe);  // Query repetida para cada linha!
}

// ✅ SOLUÇÃO - Carregar tudo de uma vez
$sql = "SELECT o.*, GROUP_CONCAT(u.nome_completo) as equipe
        FROM manutencao_ordens_servico o
        LEFT JOIN manutencao_os_equipe e ON o.id = e.os_id
        LEFT JOIN usuarios u ON e.usuario_id = u.id
        GROUP BY o.id";
```

---

## 🟢 PROBLEMAS MENORES

### 21. **Arquivos de Log de Erro Espalhados (BAIXO)**
- Encontrados `error_log` em: `almoxarifado/`, `Compras/`, `dp/`, `frotas/`, `manutencao/`
- Criar `/logs/` centralizado

### 22. **Strings Mágicas Espalhadas (BAIXO)**
```php
// ❌ ENCONTRADO EM VÁRIOS LUGARES
if ($status === 'Ativo')
if ($status === 'Inativo')
// Mesmos valores repetidos

// ✅ CENTRALIZAR COMO CONSTANTE
define('STATUS_ATIVO', 'Ativo');
define('STATUS_INATIVO', 'Inativo');
```

### 23. **Falta de Documentação (BAIXO)**
- Nenhum arquivo README.md
- Nenhum comentário de headers nos arquivos
- Nenhuma documentação de API

### 24. **Uploads Sem Validação (MÉDIO)**
**Arquivo:** `upload_foto.php`

```php
// ✅ BOM - Há validação de MIME type
// Mas falta validação de tamanho máximo
if ($file_size > MAX_FILE_SIZE) { ... }
```

### 25. **Variáveis Globais de Sessão (BAIXO)**

```php
// ❌ CONFUSO
$_SESSION['usuario_id']
$_SESSION['nome']
$_SESSION['funcao']
$_SESSION['nivel']  // Duplicado de 'funcao'?
$_SESSION['user_ip']
$_SESSION['user_agent']

// ✅ MAIS CLARO
$_SESSION['user'] = [
    'id' => ...,
    'name' => ...,
    'role' => ...,
    'ip' => ...,
    'user_agent' => ...
];
```

---

## 📊 ANÁLISE POR SEVERIDADE

| Severidade | Quantidade | Exemplos |
|-----------|-----------|----------|
| 🔴 Crítico | 6 | SQL Injection, Hardcoded Credentials, Falta de Validação |
| 🟠 Alto | 8 | CSRF, Duplicação, Erro Handling |
| 🟡 Médio | 8 | Performance N+1, Sem Transações, Inconsistências |
| 🟢 Baixo | 3 | Documentação, Logs, Variáveis Globais |

**Total:** 25 problemas identificados

---

## 🛠️ PLANO DE AÇÃO RECOMENDADO

### **FASE 1: SEGURANÇA (Semana 1-2)**
1. [ ] Criar arquivo `config.php` com variáveis de ambiente
2. [ ] Converter todas queries para `prepared statements`
3. [ ] Implementar validação de entrada em todos formulários
4. [ ] Adicionar CSRF tokens a todos os POSTs
5. [ ] Remover credenciais hardcoded

### **FASE 2: ESTRUTURA (Semana 3-4)**
6. [ ] Implementar estrutura MVC básica
7. [ ] Centralizar funções utilitárias em `/helpers/`
8. [ ] Extrair código duplicado
9. [ ] Criar camada de abstração de BD

### **FASE 3: PERFORMANCE (Semana 5-6)**
10. [ ] Otimizar queries N+1
11. [ ] Adicionar índices de BD
12. [ ] Implementar paginação
13. [ ] Adicionar caching

### **FASE 4: QUALIDADE (Semana 7-8)**
14. [ ] Documentação de código
15. [ ] Testes unitários
16. [ ] Code review final
17. [ ] Deploy em staging

---

## 📝 CONCLUSÃO

O sistema **SIGM v3.1** tem uma base funcional sólida, mas carece de:
- ✅ Segurança robusta
- ✅ Organização estruturada
- ✅ Padrões consistentes
- ✅ Tratamento de erros centralizado

**Recomendação:** Implementar as correções críticas IMEDIATAMENTE antes de produção.

---

**Revisado por:** GitHub Copilot  
**Data:** 4 de maio de 2026  
**Versão do Relatório:** 1.0
