# CHECKLIST DE REVISÃO - SIGM v3.1

> Status: **🔴 CRÍTICO** - 25+ problemas identificados  
> Data: 4 de maio de 2026

---

## 📋 RESUMO RÁPIDO

| Categoria | Crítico | Alto | Médio | Baixo | Total |
|-----------|---------|------|-------|-------|-------|
| Segurança | 6 | 2 | 1 | 0 | **9** |
| Estrutura | 0 | 3 | 3 | 2 | **8** |
| Banco de Dados | 1 | 1 | 3 | 0 | **5** |
| Performance | 0 | 0 | 2 | 0 | **2** |
| Padrões | 0 | 0 | 1 | 1 | **2** |

**TOTAL: 25+ Problemas**

---

## 🔴 CRÍTICO - IMPLEMENTAR HOJE

### Segurança

- [ ] **SQL Injection em dp/ponto.php** 
  - Arquivo: `dp/ponto.php`, `dp/relatorio_ponto.php`
  - Ação: Converter para prepared statements
  - Prioridade: 🔴 CRÍTICO

- [ ] **SQL Injection em relatorios/relatorio_executivo.php**
  - Arquivo: `relatorios/relatorio_executivo.php`
  - Ação: Usar bind_param()
  - Prioridade: 🔴 CRÍTICO

- [ ] **Falta de Validação de Entrada**
  - Arquivo: `admin_usuarios.php`, `almoxarifado/almoxarifado_acoes.php`
  - Ação: Validar todos os $_POST
  - Prioridade: 🔴 CRÍTICO

- [ ] **Credenciais Hardcoded**
  - Arquivo: `backup_automatico.php`, `funcoes_email.php`
  - Ação: Usar variáveis de ambiente
  - Prioridade: 🔴 CRÍTICO

- [ ] **Arquivo config.php Inexistente**
  - Arquivo: Raiz do projeto
  - Ação: Criar config.php seguro
  - Prioridade: 🔴 CRÍTICO

- [ ] **Exposição de Email Corporate**
  - Arquivo: `funcoes_email.php`
  - Ação: Usar getenv() para credenciais
  - Prioridade: 🔴 CRÍTICO

### Estrutura

- [ ] **Código Duplicado em Segurança**
  - Arquivo: `seguranca/gerar_credencial.php` vs `seguranca/visualizar_credencial.php`
  - Ação: Centralizar em arquivo de config
  - Prioridade: 🔴 CRÍTICO

---

## 🟠 ALTO - IMPLEMENTAR ESSA SEMANA

### Segurança

- [ ] **Falta de CSRF Protection**
  - Arquivos: Todos com POST
  - Ação: Adicionar tokens CSRF
  - Impacto: Alto
  - Esforço: 4-6 horas

- [ ] **Proteção de Sessão Desativada**
  - Arquivo: `auth.php`
  - Ação: Implementar fingerprinting robusto
  - Impacto: Alto
  - Esforço: 2-3 horas

### Estrutura

- [ ] **Mistura Lógica + Apresentação**
  - Arquivo: `dashboard.php` (300+ linhas)
  - Ação: Separar controllers e views
  - Impacto: Alto
  - Esforço: 6-8 horas

- [ ] **Tratamento de Erros Inconsistente**
  - Arquivos: Vários
  - Ação: Criar handler centralizado
  - Impacto: Alto
  - Esforço: 4-5 horas

- [ ] **Falta de Estrutura MVC**
  - Arquivo: Projeto inteiro
  - Ação: Implementar pastas /controllers, /models, /views
  - Impacto: Alto
  - Esforço: 16-20 horas

---

## 🟡 MÉDIO - IMPLEMENTAR PRÓXIMAS 2 SEMANAS

### Banco de Dados

- [ ] **Query N+1 Problem em Manutenção**
  - Arquivo: `manutencao/gerenciar_os.php`
  - Ação: Usar JOIN com GROUP_CONCAT
  - Impacto: Médio
  - Esforço: 2-3 horas

- [ ] **Falta de Transações**
  - Arquivos: `almoxarifado/almoxarifado_acoes.php`, `manutencao/atualizar_os_completa.php`
  - Ação: Implementar begin_transaction/commit/rollback
  - Impacto: Médio
  - Esforço: 3-4 horas

- [ ] **Índices de Performance**
  - Arquivo: Banco de dados
  - Ação: CREATE INDEX nas colunas chave
  - Impacto: Médio
  - Esforço: 1-2 horas

### Padrões

- [ ] **Nomenclatura Inconsistente**
  - Arquivo: Projeto inteiro
  - Ação: Escolher snake_case ou camelCase
  - Impacto: Médio
  - Esforço: 4-6 horas

- [ ] **Classe Usuario Pouco Utilizada**
  - Arquivo: `Usuario.php`
  - Ação: Implementar OOP em todo projeto OU remover
  - Impacto: Médio
  - Esforço: 8-10 horas

### Performance

- [ ] **Falta de Paginação**
  - Arquivo: `admin_usuarios.php`
  - Ação: Implementar paginação com LIMIT/OFFSET
  - Impacto: Médio
  - Esforço: 1-2 horas

- [ ] **Queries Longas e Complexas**
  - Arquivo: `dashboard.php`, `configuracoes_metas.php`
  - Ação: Refatorar e comentar
  - Impacto: Médio
  - Esforço: 3-4 horas

---

## 🟢 BAIXO - IMPLEMENTAR DEPOIS

- [ ] **Documentação Faltando**
  - Ação: Criar README.md e comentários
  - Impacto: Baixo
  - Esforço: 4-6 horas

- [ ] **Logs de Erro Espalhados**
  - Ação: Centralizar em /logs/
  - Impacto: Baixo
  - Esforço: 1-2 horas

- [ ] **Strings Mágicas**
  - Ação: Converter para constantes
  - Impacto: Baixo
  - Esforço: 2-3 horas

- [ ] **Variáveis Globais de Sessão**
  - Ação: Organizar em array único
  - Impacto: Baixo
  - Esforço: 1-2 horas

- [ ] **Funções Utilitárias Espalhadas**
  - Ação: Centralizar em /helpers/
  - Impacto: Baixo
  - Esforço: 2-3 horas

---

## 📊 ESFORÇO ESTIMADO

| Prioridade | Quantidade | Horas Estimadas |
|-----------|-----------|-----------------|
| 🔴 Crítico | 7 | **12-16 horas** |
| 🟠 Alto | 5 | **20-26 horas** |
| 🟡 Médio | 8 | **28-36 horas** |
| 🟢 Baixo | 5 | **10-14 horas** |
| **TOTAL** | **25** | **70-92 horas** |

---

## 📅 CRONOGRAMA RECOMENDADO

### **Semana 1 (12-16 horas)**
- ✅ Implementar TODAS as correções críticas

### **Semana 2 (20-26 horas)**
- ✅ Implementar TODAS as correções de alto impacto

### **Semana 3-4 (28-36 horas)**
- ✅ Implementar correções de médio impacto
- ✅ Testes integrados

### **Semana 5 (10-14 horas)**
- ✅ Implementar melhorias baixas
- ✅ Documentação final
- ✅ Revisão de segurança final

**Total de tempo:** 2-3 semanas (70-92 horas)

---

## 🧪 VALIDAÇÃO

### Após cada implementação:

- [ ] Testar com ferramentas OWASP ZAP
- [ ] Verificar com SonarQube ou similar
- [ ] Fazer code review
- [ ] Testar em staging
- [ ] Testar com dados reais
- [ ] Verificar logs de erro

---

## 🚀 DEPLOY CHECKLIST

Antes de enviar para produção:

- [ ] Todas as correções críticas implementadas ✅
- [ ] Testes de segurança passaram ✅
- [ ] Testes de performance OK ✅
- [ ] Backup do banco feito ✅
- [ ] Plano de rollback pronto ✅
- [ ] Documentação atualizada ✅
- [ ] Code review aprovado ✅
- [ ] Staging validado ✅

---

## 📞 PRÓXIMOS PASSOS

1. **Hoje:** Ler `REVISAO_COMPLETA_WORKSPACE.md` (5 min)
2. **Hoje:** Ler `GUIA_CORRECOES_RAPIDAS.md` (10 min)
3. **Amanhã:** Começar com correções críticas de segurança
4. **Esta semana:** Completar todas as correções críticas
5. **Próxima semana:** Começar correções de alto impacto

---

## 📝 NOTAS

- Este é um workspace **operacional mas inseguro**
- Priorizar segurança sobre novas features
- Considerar refatoração completa em longo prazo
- Implementar CI/CD para evitar futuros problemas

---

**Revisado por:** GitHub Copilot  
**Data:** 4 de maio de 2026  
**Status:** Pronto para implementação
