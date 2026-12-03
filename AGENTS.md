# AGENTS.md — fitness-app-laravel

Instructions for AI coding agents working in this repository. Read this file before every task. Rules marked **MANDATORY** are not optional.

---

## 1. Project Snapshot

| Item | Value |
|------|-------|
| Framework | Laravel 13.17 (`laravel/framework ^13.17`) |
| Language | PHP 8.3+ (use 8.3 features: readonly, enums, typed properties) |
| Database | MySQL — `laravel_fitness_db` on `127.0.0.1:3306` |
| Interface | **JSON API only** — consumed by the Android client (no server-rendered UI) |
| Auth | Laravel Sanctum bearer tokens |
| Tests | PHPUnit (`php artisan test`) |
| Formatter | Laravel Pint (PSR-12) |

Required PHP extensions: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `curl`, `zip`, `intl`.
Verify with `php -m`. If a driver extension is missing, enable it in `php.ini` before running Artisan.

### 1.1 Project Scope

This repository is the **PHP/Laravel + MySQL web service** for an NCC Level 5
"Fitness Tracking" Android app (assignment `docs/L5DC_Mobile_App_Development_Assignment_2158_1_QP_55783.pdf`).
The backend must support:

- User **registration and login** (secure, token-based auth)
- Logging **workouts/activities** — at minimum running, cycling, weightlifting
- **Goals** and **progress tracking**
- **Statistics and analytics** per activity, returned to the Android client
- All user data stored in **MySQL**

Full details: [`docs/project-scope.md`](docs/project-scope.md). Treat it as the source of truth
for feature scope; do not invent scope that contradicts it.

---

## 2. Skill Enforcement (MANDATORY)

This project ships agent skills in `.agents/skills/`. Each skill's instructions live at
`.agents/skills/<skill-id>/SKILL.md`, with optional `references/` files.

**Rule:** Before starting any task that matches a skill below, you MUST load that skill with the
`skill` tool (or read its `SKILL.md`) and follow its guidance. Do not write code, migrations,
auth, or security-sensitive changes without loading the matching skill first.

- Load a skill **before** planning or editing.
- If two or more rows match, load **all** matching skills.
- When a skill points to a `references/*.md` file for the topic at hand, read that reference too.
- Skipping a required skill is a rule violation, even if the change looks trivial.
- If a skill cannot be loaded, state why and proceed only with the closest applicable guidance.

### 2.1 Skill Routing Table

| Task area | Required skill | Load when… |
|-----------|----------------|------------|
| Laravel implementation | `laravel-specialist` | Any model, migration, controller, route, API resource, form request, job/queue, event/listener, notification, scheduler, Sanctum auth, Livewire component, Blade view, Eloquent query, or test work |
| Security | `laravel-security` | Auth/authorization, gates/policies, CSRF, XSS, input validation, file uploads, sessions, API tokens, CORS, env/production config, or any security review |
| Package discovery | `laravel-plugin-discovery` | Finding/choosing a package, checking package health or Laravel/PHP compatibility, or adding a new Composer dependency |

### 2.2 Skill Triggers (concrete)

**`laravel-specialist` — always load for application code.** Examples:
- "create a Workout model", "add a migration", "build an API endpoint", "set up a queue job"
- "add Sanctum auth", "write a Livewire component", "optimize this Eloquent query"
- "write tests for this feature", "fix N+1", "add a form request"

**`laravel-security` — always load for anything security-relevant.** Examples:
- "add login/registration", "add roles/permissions", "review this endpoint"
- "validate this upload", "is this safe?", "harden the config for production"
- Any change touching `$fillable`/`$guarded`, raw queries, Blade `{!! !!}`, or `.env`

**`laravel-plugin-discovery` — always load before adding dependencies.** Examples:
- "what package should I use for X?", "is spatie/foo still maintained?"
- "add a package for PDF export", "check Laravel 13 compatibility"

### 2.3 Combined Rules

- Feature that is both implementation and security (e.g. auth, payments, file uploads):
  load **`laravel-specialist` + `laravel-security`**.
- Adding a dependency as part of a feature: load **`laravel-plugin-discovery`** first,
  then the implementation skill.
- Security review of existing code: load **`laravel-security`**; add `laravel-specialist`
  if fixes will be written.

---

## 3. Documentation Enforcement (MANDATORY)

**Rule:** Every task or code change MUST update documentation in `docs/` as part of the
same change. A change without documentation is **incomplete** and must not be reported as done.

### 3.1 What to write, and where

| Change | Required documentation |
|--------|------------------------|
| Any task or change | Add an entry to `docs/CHANGELOG.md` (newest first) using its template |
| New or changed feature | Add/update `docs/features/<feature>.md` |
| New or changed API endpoint | Update `docs/api.md` |
| Architectural decision | Add an ADR under `docs/decisions/` (context → decision → consequences) |
| Schema / migration change | Document the model and tables in the relevant feature doc |
| Config or `.env` change | Document required variables by name in the feature doc |

### 3.2 CHANGELOG entry format

Each entry records: date, title, type, skill(s) used, summary, files touched,
validation run, and follow-ups. Copy the template at the top of `docs/CHANGELOG.md`.

### 3.3 Documentation rules

- Write documentation **as part of** the change, never "later".
- Keep it accurate; update any stale docs you touch.
- Use Markdown and link related files with relative paths.
- Never put secrets in docs — refer to `.env` variables by name only.
- The docs index is [`docs/README.md`](docs/README.md).

---

## 4. Working Rules

### 4.1 Before you code
1. Load the required skill(s) per the routing table.
2. Inspect the existing code and follow its structure, naming, and patterns.
3. Do not delete or overwrite unfamiliar files without investigating them first.

### 4.2 While you code
- **This is an API-only backend.** Return JSON (API resources); never add Blade views,
  session login, or `@vite`. All endpoints live under `/api`.
- Declare `strict_types=1` in new PHP files.
- Type-hint all parameters and return types.
- Use Eloquent relationships and eager-load with `::with()` to avoid N+1.
- Never use raw queries with unescaped input (SQL injection).
- Never use `$guarded = []`; whitelist `$fillable`.
- Hide sensitive attributes with `$hidden`; cast booleans/dates/enums.
- Put business logic in services/actions, not controllers.
- Validate all user input with Form Requests.
- Queue long-running work; never silently swallow job failures.
- Do not hardcode configuration; use `config()`/`.env`.

### 4.3 Validation checkpoints
Run the relevant checks before declaring work complete:

| Stage | Command | Expected |
|-------|---------|----------|
| After migrations | `php artisan migrate:status` | All show `Ran` |
| After routing | `php artisan route:list` | Routes present with correct verbs |
| After queue work | `php artisan queue:work --once` | Processes without error |
| After implementation | `php artisan test` | 0 failures |
| Before finishing | `./vendor/bin/pint --test` | No style violations |

---

## 5. Environment & Commands

```sh
php -v                      # confirm PHP 8.3+
composer install            # install dependencies
php artisan migrate          # run migrations
php artisan serve            # local API server
php artisan test             # run test suite
./vendor/bin/pint            # format code
php artisan mcp:serve        # headless MCP server for coding agents (stdio)
```

- `.env` holds local secrets and **must never be committed**.
- The app uses `SESSION_DRIVER=database`, so the `sessions` table must exist
  (`php artisan migrate`).
- Never commit `.env`, generated keys, or credentials.

---

## 5.1 MCP Server (agent tooling)

`php artisan mcp:serve` starts the headless MCP server documented in
[`docs/mcp-server.md`](docs/mcp-server.md). Coding agents registered through OpenCode call it
over stdio.

- **stdout is the protocol.** Never `echo`, `dump()`, or write banners from MCP tools; PHP
  warnings are redirected to stderr. Use `--debug` for stderr diagnostics.
- Tools are read-only by default (`AbstractTool` annotations). Anything that writes, calls the
  network, or shells out must override `annotations()` and say so in its description.
- Every tool result must pass through `Text::output()` so credentials are redacted and output
  is bounded.
- New tools go in `app/Mcp/Tools/`, are registered in `App\Mcp\ToolRegistry::withDefaults()`,
  get a test in `tests/Feature/Mcp/McpServerTest.php`, and are added to the table in
  `docs/mcp-server.md`.
- `http_request` is limited to `MCP_BASE_URL` (default `http://127.0.0.1:8000`) and rejects
  absolute URLs. Do not widen it to arbitrary hosts.
- The server runs with the local user's privileges; it is a developer tool, not an endpoint.
  Do not expose it over the network.

---

## 6. Skill Reference

| Skill | Path | Focus |
|-------|------|-------|
| `laravel-specialist` | `.agents/skills/laravel-specialist/SKILL.md` | Laravel 13, Eloquent, APIs, queues, Livewire, testing |
| `laravel-security` | `.agents/skills/laravel-security/SKILL.md` | Auth, authorization, CSRF/XSS, validation, API security, deployment |
| `laravel-plugin-discovery` | `.agents/skills/laravel-plugin-discovery/SKILL.md` | Find and vet Laravel packages via LaraPlugins.io MCP |

The installed skill set is tracked in `skills-lock.json`. Keep skills in sync with that file;
do not hand-edit locked hashes.
