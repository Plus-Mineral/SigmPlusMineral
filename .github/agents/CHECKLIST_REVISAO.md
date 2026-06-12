# CHECKLIST DE REVISÃO - SIGM v3.1

> Status: **Em progresso com as principais correções aplicadas**
> Data: 25 de maio de 2026

---

## 📋 RESUMO RÁPIDO

| Categoria | Total | Concluído | Pendente |
|-----------|-------|-----------|----------|
| Segurança | 9 | 9 | 0 |
| Estrutura | 8 | 6 | 2 |
| Banco de Dados | 5 | 5 | 0 |
| Performance | 2 | 2 | 0 |
| Finalização | 5 | 3 | 2 |

**Status geral:** segurança e banco 100%, estrutura e finalização em andamento.

---

## 🔴 CRÍTICO — TODOS RESOLVIDOS

### Segurança (9/9)
- [x] SQL Injection corrigido com prepared statements.
- [x] relatorios/relatorio_executivo.php convertido.
- [x] dp/editar_ponto_individual.php e dp/gestao_dp.php refatorados.
- [x] Validação de entrada com sanitizeInput e filter_var.
- [x] Credenciais hardcoded removidas para getenv().
- [x] cfg/config.php seguro com Argon2 e headers.
- [x] Sessão endurecida com fingerprinting e timeout.
- [x] Redirect seguro com fallback.
- [x] CSRF em formulários críticos.

---

## 🟠 ALTO — EM PROGRESSO

- [x] CSRF em 30+ formulários POST.
- [x] Proteção de sessão com deteção de hijacking.
- [x] Separação de lógica em dashboard_logic.php.
- [x] ErrorHandler centralizado.
- [ ] Estrutura MVC completa (pendente).
- [ ] Padronização de nomenclatura entre módulos.

---

## 🟡 MÉDIO — TODOS RESOLVIDOS

- [x] N+1 queries resolvido.
- [x] Transações críticas implementadas.
- [x] Índices e migrações planejados.
- [x] Paginação em gerenciar_os.php.
- [x] Queries refatoradas em logic.php.

---

## 🟢 BAIXO — EM PROGRESSO

- [x] README.md criado.
- [x] .env.example disponível.
- [x] UploadHelper centralizado.
- [ ] Strings mágicas convertidas para constantes.
- [ ] Variáveis de sessão organizadas.
- [ ] Testes de segurança / validação em staging.

---

## ✅ REVISÃO DO WORKSPACE

- Arquivos chave confirmados: `cfg/config.php`, `helpers/UploadHelper.php`, `helpers/ErrorHandler.php`, `.env.example`, `.gitignore`.
- O estilo atual está em `css/style.css`; o arquivo `css/theme.css` não foi encontrado.
