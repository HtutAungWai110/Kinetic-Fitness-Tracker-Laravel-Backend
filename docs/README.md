# Documentation

All project documentation lives in this folder. **Every task or code change must update
documentation** — see the mandatory rule in [`../AGENTS.md`](../AGENTS.md).

## Index

| File | Purpose |
|------|---------|
| [`project-scope.md`](project-scope.md) | Scope derived from the NCC assignment brief |
| [`CHANGELOG.md`](CHANGELOG.md) | Running log of every task/change (required) |
| [`architecture.md`](architecture.md) | System architecture and design decisions |
| [`api.md`](api.md) | API endpoint reference |
| [`mcp-server.md`](mcp-server.md) | Headless MCP server exposed to the coding agent |
| [`features/`](features/) | One document per feature |
| [`features/auth.md`](features/auth.md) | Email/password + Google authentication |
| [`features/profile.md`](features/profile.md) | Date of birth, height, and weight profile |
| [`features/calorie-goals.md`](features/calorie-goals.md) | Calorie goals, daily summaries, activity logs, analytics |
| [`features/routines.md`](features/routines.md) | Personalized weekday routine shortcuts |
| [`features/email-verification.md`](features/email-verification.md) | Email verification tokens, mail setup |

## Rules

1. **Every change gets a CHANGELOG entry** — date, summary, files touched, rationale.
2. **Every feature gets a feature doc** under `docs/features/<feature>.md` covering purpose,
   data model, endpoints, and usage.
3. **Every API change updates `docs/api.md`.**
4. **Every architectural decision gets a short ADR** under `docs/decisions/`
   (context → decision → consequences).
5. Documentation is written in Markdown and kept in the same change as the code.
