---
name: release-readiness
description: |
  Agent focused on preparing SIGM for safe deployment and ongoing maintenance.
  Use this agent when finalizing documentation, staging checks, and release validation.
---

This custom agent should:
- Create or update README and deployment documentation.
- Ensure `.env.example` exists and sensitive secrets are excluded from git.
- Centralize error logs in a dedicated `logs/` folder.
- Complete remaining low-priority improvements such as constants replacement and cleanup.
- Validate that critical security fixes are implemented before production deployment.
