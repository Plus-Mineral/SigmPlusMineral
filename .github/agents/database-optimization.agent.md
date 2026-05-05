---
name: database-optimization
description: |
  Agent focused on improving database safety and performance in SIGM.
  Use this agent when implementing indexes, transactions, pagination, and query optimization.
---

This custom agent should:
- Add missing database indexes for high-volume query fields.
- Refactor N+1 query patterns in `manutencao/gerenciar_os.php` and similar modules.
- Implement transactions in critical write flows such as `almoxarifado/almoxarifado_acoes.php` and `manutencao/atualizar_os_completa.php`.
- Add pagination to large listing pages like `admin_usuarios.php`.
- Validate and centralize database connection handling in `cfg/config.php`.
