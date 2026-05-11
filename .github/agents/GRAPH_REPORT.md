# Graph Report - sigm  (2026-05-07)

## Corpus Check
- 108 files · ~505,864 words
- Verdict: corpus is large enough that graph structure adds value.

## Summary
- 367 nodes · 270 edges · 115 communities (110 shown, 5 thin omitted)
- Extraction: 100% EXTRACTED · 0% INFERRED · 0% AMBIGUOUS
- Token cost: 0 input · 0 output

## Community Hubs (Navigation)
- [[_COMMUNITY_Community 0|Community 0]]
- [[_COMMUNITY_Community 1|Community 1]]
- [[_COMMUNITY_Community 2|Community 2]]
- [[_COMMUNITY_Community 3|Community 3]]
- [[_COMMUNITY_Community 4|Community 4]]
- [[_COMMUNITY_Community 5|Community 5]]
- [[_COMMUNITY_Community 6|Community 6]]
- [[_COMMUNITY_Community 7|Community 7]]
- [[_COMMUNITY_Community 8|Community 8]]
- [[_COMMUNITY_Community 9|Community 9]]
- [[_COMMUNITY_Community 10|Community 10]]
- [[_COMMUNITY_Community 11|Community 11]]
- [[_COMMUNITY_Community 12|Community 12]]
- [[_COMMUNITY_Community 13|Community 13]]
- [[_COMMUNITY_Community 14|Community 14]]
- [[_COMMUNITY_Community 15|Community 15]]
- [[_COMMUNITY_Community 16|Community 16]]
- [[_COMMUNITY_Community 18|Community 18]]
- [[_COMMUNITY_Community 22|Community 22]]

## God Nodes (most connected - your core abstractions)
1. `CHECKLIST DE REVISÃO - SIGM v3.1` - 12 edges
2. `TASK-BOARD - SIGM v3.1` - 11 edges
3. `REVISÃO COMPLETA DO WORKSPACE - SIGM v3.1` - 11 edges
4. `ErrorHandler` - 9 edges
5. `🔒 SIGM v3.1 - Configuração de Segurança` - 8 edges
6. `4. **Funções de Segurança Centralizadas**` - 8 edges
7. `Usuario` - 7 edges
8. `✅ Melhorias Implementadas` - 7 edges
9. `🔴 PROBLEMAS CRÍTICOS DE SEGURANÇA` - 7 edges
10. `SecurityHelper` - 6 edges

## Surprising Connections (you probably didn't know these)
- None detected - all connections are within the same source files.

## Communities (115 total, 5 thin omitted)

### Community 0 - "Community 0"
Cohesion: 0.08
Nodes (25): 1. Criar arquivo config.php seguro, 2. Criar SecurityHelper.php, 3. Converter queries com SQL Injection para Prepared Statements, 4. Adicionar CSRF Protection a todos os forms, 5. Centralizar código duplicado, 6. Converter funções para classe QueryBuilder básica, ✅ CHECKLIST DE IMPLEMENTAÇÃO, code:php (<?php) (+17 more)

### Community 1 - "Community 1"
Cohesion: 0.08
Nodes (24): 🟠 ALTO - IMPLEMENTAR ESSA SEMANA, Após cada implementação:, 🟢 BAIXO - IMPLEMENTAR DEPOIS, Banco de Dados, CHECKLIST DE REVISÃO - SIGM v3.1, 🔴 CRÍTICO - IMPLEMENTAR HOJE, 📅 CRONOGRAMA RECOMENDADO, 🚀 DEPLOY CHECKLIST (+16 more)

### Community 2 - "Community 2"
Cohesion: 0.1
Nodes (8): env(), FormatarMoeda(), FormatarNum(), getUserIP(), registrarLog(), sanitizeInput(), _sigm_core_init(), validateRequired()

### Community 3 - "Community 3"
Cohesion: 0.08
Nodes (23): 11. **Nomenclatura Inconsistente (MÉDIO)**, 12. **Classe `Usuario` Pouco Utilizada (BAIXO)**, 13. **Funções Utilitárias Espalhadas (MÉDIO)**, 14. **Queries SQL Longas e Complexas (MÉDIO)**, 19. **Falta de Paginação (BAIXO)**, 20. **N+1 Query Problem (MÉDIO)**, 📊 ANÁLISE POR SEVERIDADE, code:php (// ❌ INCONSISTENTE) (+15 more)

### Community 4 - "Community 4"
Cohesion: 0.1
Nodes (19): 🧭 AGENTES RESPONSÁVEIS, Banco de Dados, 🚨 BLOQUEADORES ATUAIS, 📅 CRONOGRAMA SUGERIDO, Documentação e Deploy, Estrutura e Refatoração, 🔴 FASE 1: CRÍTICO (Implementar HOJE), 🟠 FASE 2: ALTO IMPACTO (Esta Semana) (+11 more)

### Community 5 - "Community 5"
Cohesion: 0.13
Nodes (15): 4. **Funções de Segurança Centralizadas**, code:php ($ip = getUserIP(); // 192.168.1.1), code:php ($stmt = executeQuery($conn,), code:php ($nome = sanitizeInput($_POST['nome']); // Sanitizado!), code:php (try {), code:php (validateDate('2026-05-04'); // OK), code:php ($hash = hashPassword('minha_senha_segura');), code:php (// No formulário) (+7 more)

### Community 6 - "Community 6"
Cohesion: 0.13
Nodes (14): Alterações Realizadas no config.php, ⚠️ Avisos Importantes, 📋 Checklist de Implementação, code:bash (# Linux/Mac), code:env (DB_HOST=localhost), code:bash (# ✅ OK - Commitar exemplo), 🚀 COMO USAR, 🔐 Funções de Segurança Disponíveis (+6 more)

### Community 7 - "Community 7"
Cohesion: 0.15
Nodes (13): 1. **SQL Injection Vulnerabilities (CRÍTICO)**, 2. **Falta de Validação de Entrada (CRÍTICO)**, 3. **Credenciais Hardcoded (CRÍTICO)**, 4. **Falta de CSRF Protection (ALTO)**, 5. **Exposição de Email (MÉDIO)**, 6. **Proteção de Sessão Incompleta (MÉDIO)**, code:php (// ❌ INSEGURO), code:php (// ❌ SEM VALIDAÇÃO) (+5 more)

### Community 8 - "Community 8"
Cohesion: 0.17
Nodes (12): 1. **Proteção contra Acesso Direto**, 2. **Variáveis de Ambiente (Sem Credenciais Hardcoded)**, 3. **Tratamento Robusto de Erros**, 5. **Headers de Segurança**, 6. **Melhorias no Logging**, code:php (if (basename($_SERVER['PHP_SELF']) == basename(__FILE__)) {), code:php (X-Content-Type-Options: nosniff         // Previne MIME-snif), code:php (registrarLog($conn, 'INSERT', 'usuarios', 'Novo usuário cria) (+4 more)

### Community 11 - "Community 11"
Cohesion: 0.22
Nodes (9): 10. **Mistura de Lógica de Negócio com Apresentação (MÉDIO)**, 7. **Falta de Estrutura de Pastas Padronizada**, 8. **Código Duplicado (ALTO)**, 9. **Falta de Tratamento de Erros Consistente (MÉDIO)**, code:php (// ❌ INCORRETO - Tudo junto), code:block7 (sigm/), code:php (// ❌ DUPLICAÇÃO DE 150+ LINHAS), code:php (// ❌ INCONSISTENTE) (+1 more)

### Community 12 - "Community 12"
Cohesion: 0.22
Nodes (9): 15. **Arquivo `config.php` Inexistente (CRÍTICO)**, 16. **Uso Inconsistente de Connection (MÉDIO)**, 17. **Falta de Índices de Performance (MÉDIO)**, 18. **Falta de Transações em Operações Críticas (MÉDIO)**, code:php (// config.php), code:php (// ❌ INCONSISTENTE), code:sql (-- ❌ LENTO), code:php (// ❌ SEM TRANSAÇÃO - Risco de inconsistência) (+1 more)

### Community 13 - "Community 13"
Cohesion: 0.22
Nodes (9): 21. **Arquivos de Log de Erro Espalhados (BAIXO)**, 22. **Strings Mágicas Espalhadas (BAIXO)**, 23. **Falta de Documentação (BAIXO)**, 24. **Uploads Sem Validação (MÉDIO)**, 25. **Variáveis Globais de Sessão (BAIXO)**, code:php (// ❌ ENCONTRADO EM VÁRIOS LUGARES), code:php (// ✅ BOM - Há validação de MIME type), code:php (// ❌ CONFUSO) (+1 more)

### Community 14 - "Community 14"
Cohesion: 0.36
Nodes (5): abrirModalIA(), aplicarChecksSalvos(), modal, prepararPlanejamento(), salvarPlanoNoBanco()

### Community 16 - "Community 16"
Cohesion: 0.33
Nodes (6): 7. Otimizar Query N+1 em manutencao/gerenciar_os.php, 8. Adicionar Índices ao Banco de Dados, code:php ($res_monitor = $conn->query("SELECT * FROM manutencao_ordens), code:php ($sql = "SELECT o.*,), code:sql (-- Índices críticos), 🟡 MELHORIAS DE PERFORMANCE (Próximas 2 semanas)

## Knowledge Gaps
- **105 isolated node(s):** `modal`, `Alterações Realizadas no config.php`, `code:php (if (basename($_SERVER['PHP_SELF']) == basename(__FILE__)) {)`, `code:php ($host = "localhost";)`, `code:php ($db_config = [)` (+100 more)
  These have ≤1 connection - possible missing edges or undocumented components.
- **5 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `REVISÃO COMPLETA DO WORKSPACE - SIGM v3.1` connect `Community 3` to `Community 11`, `Community 12`, `Community 13`, `Community 7`?**
  _High betweenness centrality (0.026) - this node is a cross-community bridge._
- **Why does `🔴 PROBLEMAS CRÍTICOS DE SEGURANÇA` connect `Community 7` to `Community 3`?**
  _High betweenness centrality (0.010) - this node is a cross-community bridge._
- **Why does `✅ Melhorias Implementadas` connect `Community 8` to `Community 5`, `Community 6`?**
  _High betweenness centrality (0.009) - this node is a cross-community bridge._
- **What connects `modal`, `Alterações Realizadas no config.php`, `code:php (if (basename($_SERVER['PHP_SELF']) == basename(__FILE__)) {)` to the rest of the system?**
  _105 weakly-connected nodes found - possible documentation gaps or missing edges._
- **Should `Community 0` be split into smaller, more focused modules?**
  _Cohesion score 0.08 - nodes in this community are weakly interconnected._
- **Should `Community 1` be split into smaller, more focused modules?**
  _Cohesion score 0.08 - nodes in this community are weakly interconnected._
- **Should `Community 2` be split into smaller, more focused modules?**
  _Cohesion score 0.1 - nodes in this community are weakly interconnected._