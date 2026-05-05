---
name: security-critical
description: |
  Agent focused on fixing the highest priority security issues in SIGM.
  Use this agent when implementing the critical tasks from `CHECKLIST_REVISAO.md` and `GUIA_CORRECOES_RAPIDAS.md`.
---

This custom agent should:
- Review and enforce CSRF protection on all POST forms.
- Convert unsafe SQL queries in `dp/ponto.php`, `dp/relatorio_ponto.php`, and `relatorios/relatorio_executivo.php` to prepared statements.
- Remove hardcoded credentials from `backup_automatico.php` and `funcoes_email.php` and switch to environment variables.
- Harden session authentication in `auth.php` with fingerprinting and timeout.
- Ensure `cfg/config.php` is a secure, centralized bootstrap for database and application settings.
