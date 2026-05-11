# TASK-BOARD - SIGM v3.1

> **Status:** Em andamento  
> **Data de Criação:** 5 de maio de 2026  
> **Próxima Revisão:** Semanal  

---

## 📋 VISÃO GERAL

Este task-board organiza as correções críticas e melhorias do SIGM baseado nos documentos de revisão (`CHECKLIST_REVISAO.md`, `GUIA_CORRECOES_RAPIDAS.md`, `REVISAO_COMPLETA_WORKSPACE.md`).

**Legenda:**
- [ ] Não iniciado
- [x] Concluído
- [🔄] Em progresso
- [⏸️] Pausado
- [❌] Cancelado/Bloqueado

**Prioridades:**
- 🔴 Crítico (implementar hoje)
- 🟠 Alto (esta semana)
- 🟡 Médio (próximas 2 semanas)
- 🟢 Baixo (finalização)

---

## 🔴 FASE 1: CRÍTICO (Implementar HOJE)

### Segurança Crítica
- [x] **Validar/atualizar `cfg/config.php`**  
  *Agente: security-critical*  
  Arquivo já existe e implementado como bootstrap seguro. Verificar se todas as variáveis de ambiente estão corretas.

- [x] **Completar CSRF em todas as páginas POST**  
  *Agente: security-critical*  
  Implementado tokens CSRF em todos os formulários POST restantes: `checklist_veiculo.php`, `almoxarifado_dashboard.php` (4 formulários), `Compras/facilities.php` (3 formulários), `editar_rdo.php`, `dp/editar_ponto_individual.php`, `editar_registro.php`, `Compras/gestao_facilities.php`. Todos os processamentos POST agora validam CSRF.

- [x] **Remover credenciais hardcoded restantes**  
  *Agente: security-critical*  
  `backup_automatico.php` e `funcoes_email.php` já corrigidos. Verificar outros arquivos.

- [x] **Corrigir SQL Injection em `dp/relatorio_ponto.php`**  
  *Agente: security-critical*  
  Converter queries inseguras para prepared statements.

- [x] **Corrigir SQL Injection em `relatorios/relatorio_executivo.php`**  
  *Agente: security-critical*  
  Usar `bind_param()` em todas as queries.

- [x] **Harden `auth.php`**  
  *Agente: security-critical*  
  Implementar fingerprinting de sessão, timeout e proteção robusta.

### Validação de Entrada
- [x] **Validar entrada em `admin_usuarios.php`**  
  *Agente: security-critical*  
  Sanitização e validação já implementadas.

- [x] **Validar entrada em `almoxarifado/almoxarifado_acoes.php`**  
  *Agente: security-critical*  
  Sanitização e validação já implementadas.

- [x] **Validar entrada em formulários restantes**  
  *Agente: security-critical*  
  Aplicar sanitização em `editar_amostra.php`, `cadastrar_veiculo.php`, `cadastrar_qualidade.php`, `salvar_os.php`.

---

## 🟠 FASE 2: ALTO IMPACTO (Esta Semana)

### Estrutura e Refatoração
- [x] **Centralizar código duplicado em `seguranca/`**  
  *Agente: structure-refactor*  
  Mover lógica comum de `gerar_credencial.php` e `visualizar_credencial.php` para `config/seguranca_config.php`.

- [x] **Criar helpers reutilizáveis**  
  *Agente: structure-refactor*  
  `SecurityHelper.php` já criado. Expandir com QueryBuilder e outros.

- [x] **Separar lógica e views em `dashboard.php`**  
  *Agente: structure-refactor*  
  Refatorar arquivo de 300+ linhas para separar PHP de HTML.

- [x] **Implementar tratamento de erro consistente**  
  *Agente: structure-refactor*  
  Criar handler centralizado e padronizar logs.

### Padrões de Código
- [x] **Padronizar nomenclatura**  
  *Agente: structure-refactor*  
  Escolher snake_case ou camelCase e aplicar consistentemente.

- [x] **Remover código duplicado**  
  *Agente: structure-refactor*  
  Identificar e centralizar funções repetidas.

---

## 🟡 FASE 3: MÉDIO (Próximas 2 Semanas)

### Banco de Dados
- [ ] **Adicionar índices de performance**  
  *Agente: database-optimization*  
  CREATE INDEX em colunas chave: `usuarios(matricula)`, `registro_ponto(usuario_id)`, etc.

- [ ] **Implementar transações em operações críticas**  
  *Agente: database-optimization*  
  Adicionar begin_transaction/commit em `almoxarifado/almoxarifado_acoes.php` e `manutencao/atualizar_os_completa.php`.

- [ ] **Otimizar N+1 queries em `manutencao/gerenciar_os.php`**  
  *Agente: database-optimization*  
  Usar JOIN com GROUP_CONCAT para carregar dados relacionados.

- [ ] **Adicionar paginação em `admin_usuarios.php`**  
  *Agente: database-optimization*  
  Implementar LIMIT/OFFSET para listagens grandes.

### Performance
- [ ] **Refatorar queries longas em `dashboard.php`**  
  *Agente: database-optimization*  
  Quebrar e otimizar queries complexas.

- [ ] **Implementar cache para dados estáticos**  
  *Agente: database-optimization*  
  Cache de configurações e dados pouco alterados.

---

## 🟢 FASE 4: FINALIZAÇÃO

### Documentação e Deploy
- [ ] **Criar/atualizar README.md**  
  *Agente: release-readiness*  
  Documentar instalação, configuração e uso.

- [x] **Garantir `.env.example` completo**  
  *Agente: release-readiness*  
  Arquivo já existe. Verificar se todas as variáveis estão incluídas.

- [ ] **Centralizar logs em `logs/`**  
  *Agente: release-readiness*  
  Mover `error_log` espalhados para pasta dedicada.

- [ ] **Substituir strings mágicas por constantes**  
  *Agente: release-readiness*  
  Definir constantes para status, tipos, etc.

### Validação Final
- [ ] **Testes de segurança com OWASP ZAP**  
  *Agente: release-readiness*  
  Executar scans de vulnerabilidades.

- [ ] **Revisão de código final**  
  *Agente: release-readiness*  
  Code review antes do deploy.

- [ ] **Testes em staging**  
  *Agente: release-readiness*  
  Validar em ambiente de teste.

- [ ] **Checklist de deploy**  
  *Agente: release-readiness*  
  Verificar backup, rollback e monitoramento.

---

## 📊 MÉTRICAS DE PROGRESSO

| Fase | Tarefas Totais | Concluídas | Em Progresso | Restantes |
|------|----------------|------------|--------------|-----------|
| 🔴 Crítico | 9 | 8 | 0 | 1 |
| 🟠 Alto | 6 | 6 | 0 | 0 |
| 🟡 Médio | 6 | 0 | 0 | 6 |
| 🟢 Baixo | 8 | 1 | 0 | 7 |
| **TOTAL** | **29** | **15** | **0** | **14** |

**Progresso Geral:** 52% concluído

---

## 🧭 AGENTES RESPONSÁVEIS

- **security-critical**: Correções de segurança crítica (CSRF, SQL Injection, credenciais)
- **structure-refactor**: Refatoração de código, redução de duplicação, padrões
- **database-optimization**: Performance DB, índices, transações, paginação
- **release-readiness**: Documentação, deploy, validação final

---

## 📅 CRONOGRAMA SUGERIDO

- **Semana 1:** Completar Fase 1 (Crítico)
- **Semana 2:** Completar Fase 2 (Alto)
- **Semana 3-4:** Completar Fase 3 (Médio)
- **Semana 5:** Finalizar Fase 4 e deploy

---

## 🚨 BLOQUEADORES ATUAIS

- Nenhum bloqueador identificado no momento.

---

## 📝 NOTAS E COMENTÁRIOS

- Priorizar segurança sobre novas features.
- Testar cada correção em ambiente de desenvolvimento.
- Documentar mudanças no código.
- Revisar semanalmente este task-board.

---

**Última Atualização:** 5 de maio de 2026  
**Responsável:** GitHub Copilot</content>
<parameter name="filePath">c:\Users\Almoxarifado\OneDrive - PLUS PARTICIPACOES S.A\Área de Trabalho\sigm\TASK-BOARD.md