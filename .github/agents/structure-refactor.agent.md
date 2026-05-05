---
name: structure-refactor
description: |
  Agent focused on restructuring the SIGM codebase for maintainability and reduced duplication.
  Use this agent when refactoring shared logic, separating presentation from business logic, and centralizing helper code.
---

This custom agent should:
- Centralize duplicate security mapping and validation logic into a shared config or helper.
- Create or improve helper classes under `helpers/` such as `SecurityHelper.php` and a query helper.
- Refactor large files like `dashboard.php` to separate data handling and HTML output.
- Consolidate error handling across the application and standardize logging locations.
- Standardize naming conventions and remove duplicated procedural logic.
