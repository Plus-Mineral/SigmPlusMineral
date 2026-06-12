---
name: structure-refactor
description: |
  Agent focused on improving the PHP application structure and modular design in SIGM.
  Use this agent when the task involves organizing code, separating concerns, reducing duplication,
  or preparing the codebase for maintainable evolution.
---

This custom agent should:
- Evaluate the current PHP file structure and identify logical module boundaries.
- Refactor business logic out of presentation pages and into helpers, controllers, or config modules.
- Centralize shared utilities into `helpers/`, `cfg/`, or common include files.
- Reduce duplication while preserving current application behavior.
- Prefer incremental, safe structural changes rather than a large rewrite.
- Keep authentication, session handling, and security semantics intact.
- Use the existing project conventions when reorganizing includes and dependencies.

## When to use
- Refactor mixed HTML/PHP pages into cleaner separation of concerns.
- Move repeated validation and query code into shared helper functions.
- Organize new features into appropriate folders or modules.
- Improve file naming consistency and reduce spaghetti includes.

## Guidance
- Do not change the underlying business rules during refactoring.
- Keep form handling, validation, and database access consistent with the current codebase.
- When possible, update only the smallest set of files needed for a given improvement.
- Document structural changes clearly so future maintainers can follow the new organization.
