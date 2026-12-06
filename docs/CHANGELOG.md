# Changelog / Development Log

Every task or code change MUST add an entry here (newest first). Copy the template.

## Template

```md
## YYYY-MM-DD — <short title>

**Type:** feature | fix | refactor | chore | docs
**Skill(s) used:** laravel-specialist | laravel-security | laravel-plugin-discovery | none
**Summary:** What changed and why.
**Files:**
- `path/to/file` — what changed
**Validation:** commands run and results (migrate:status, route:list, tests, pint)
**Follow-ups:** known gaps or next steps (or "none")
```

---

## 2026-12-06 - Update goal without duplicating today's evaluation

**Type:** fix
**Skill(s) used:** laravel-specialist, laravel-security
**Summary:** Added PATCH/PUT /api/goals/{goal} to update calorie goal rules. When the updated goal applies to today's non-finalized daily summary, the service updates the existing daily_goal_evaluation snapshot row (matched by goal_rule_id/old target) instead of creating a duplicate row, then recomputes achieved/achieved_at from the current total.
**Files:**
- pp/Http/Controllers/Api/Goal/CalorieGoalController.php - update action
- pp/Http/Requests/Goal/UpdateCalorieGoalRequest.php - validation
- pp/Services/CalorieGoalService.php - updateGoal + syncUpdatedGoalToToday
- outes/api.php - goals update route
- 	ests/Feature/Api/Goal/CalorieGoalTest.php - regression coverage
- docs/api.md, docs/features/calorie-goals.md, docs/CHANGELOG.md
**Validation:**
- php artisan test --filter=CalorieGoalTest - 5 passed
- ./vendor/bin/pint --test - pending
**Follow-ups:** existing duplicate evaluation rows created before this fix need one-off cleanup if present

---
## 2026-12-05 - Personalized weekday routine shortcuts

**Type:** feature
**Skill(s) used:** laravel-specialist, laravel-security
**Summary:** Added a personalization table for weekly routine plans. Users can save
per-weekday activity shortcuts (e.g. Monday: running + cycling + swimming) with
activity type, title, duration, intensity, metadata, optional calorie preset, and
sort order. Shortcuts can be logged as real activities in one request, reusing the
calorie engine and transactional daily summary/goal recomputation.
**Files:**
- `database/migrations/2026_12_05_065531_create_user_routine_items_table.php`
- `app/Models/UserRoutineItem.php`, `app/Models/User.php` (routineItems relation)
- `app/Http/Controllers/Api/Routine/RoutineItemController.php`
- `app/Http/Requests/Routine/StoreRoutineItemRequest.php`, `UpdateRoutineItemRequest.php`, `LogRoutineItemRequest.php`
- `app/Http/Resources/UserRoutineItemResource.php`
- `routes/api.php` - `/api/routines` CRUD + `/api/routines/{routine}/log`
- `tests/Feature/Api/Routine/RoutineItemTest.php`
- `docs/api.md`, `docs/README.md`, `docs/features/routines.md`, `README.md`
**Validation:**
- `php artisan test --filter=RoutineItemTest` - 3 passed
- `php artisan route:list --path=api --except-vendor` - routines routes present
**Follow-ups:** run `php artisan migrate` on MySQL; consider a bulk "replace day plan" endpoint for the Android UI.

## 2026-12-05 - Calorie calculation engine and activity catalog

**Type:** feature
**Skill(s) used:** laravel-specialist, laravel-security
**Summary:** Added a deterministic calorie-burn engine and a 10-activity catalog
(walking, running, cycling, swimming, strength_training, hiit, jump_rope, rowing,
elliptical, yoga) with low/medium/high intensity tiers, metadata-driven MET
resolution (speed/pace derived from distance + duration, watts, stroke, steps,
work/rest ratio, yoga style), and a safe MET clamp (1.0–20.0). Default formula:
`calories_burned = round(met_value * weight_kg * duration_minutes / 60)`. Optional
Mifflin-St Jeor BMR-adjusted mode is available behind `CALORIE_BMR_MODE=false`.
`snapshotted `met_value` and `intensity` on `activity_logs` so later profile weight
changes do not mutate history. `POST/PATCH /api/activities` compute server-side when
`calories_burned` is omitted or `recalculate: true`; explicit client calories remain
authoritative but MET is still recorded. Log write + daily summary rollup (`SUM`) +
goal evaluation recomputation run in one DB transaction. Added `GET /api/activities/catalog`
for client forms. Added nullable `biological_sex` to `user_profiles` for future BMR mode.
**Files:**
- `app/Enums/ActivityType.php`, `app/Enums/BiologicalSex.php` - activity/sex enums
- `app/Services/Calories/*` - catalog, MET resolver, calculator, biometrics, result/value objects
- `app/Services/CalorieGoalService.php` - transactional compute + recompute on create/update/delete
- `app/Http/Controllers/Api/Activity/ActivityCatalogController.php` - catalog endpoint
- `app/Http/Controllers/Api/Activity/ActivityLogController.php` - passes user into update
- `app/Http/Requests/Activity/StoreActivityLogRequest.php`, `UpdateActivityLogRequest.php` - enum + metadata validation
- `app/Rules/ActivityMetadata.php` - per-activity metadata schema validation
- `app/Models/ActivityLog.php`, `app/Models/UserProfile.php` - fillable/casts
- `app/Http/Resources/ActivityLogResource.php`, `UserProfileResource.php` - expose met/intensity/sex
- `database/migrations/2026_12_05_000001_add_calculation_fields_to_activity_logs_table.php`
- `database/migrations/2026_12_05_000002_add_biological_sex_to_user_profiles_table.php`
- `routes/api.php`, `config/calories.php`, `app/Providers/AppServiceProvider.php`
- `tests/Unit/Services/Calories/CalorieCalculatorTest.php` - 10 activities x low/medium/high + derivation/clamp
- `tests/Feature/Api/Activity/CalorieCalculationTest.php` - API compute, derived speed/pace, weight immutability, edit/delete recompute, catalog
- `docs/api.md`, `docs/features/calorie-goals.md`, `docs/CHANGELOG.md`
**Validation:**
- `php -l` on changed PHP files - no syntax errors
- `php artisan route:list --path=api --except-vendor` - 21 routes incl. `GET api/activities/catalog`
- `php artisan test --testsuite=Unit --filter=CalorieCalculatorTest` - 36 passed
- `php artisan test --filter=CalorieCalculationTest` - 38 passed
- `php artisan test` - 138 passed, 720 assertions
- `./vendor/bin/pint --test` - not run (see follow-ups)
**Follow-ups:** run `./vendor/bin/pint --test` and `php artisan migrate` in a MySQL env; add a real BMR-mode feature/integration test when product picks the default; consider persisting `calorie_source`/formula metadata if auditability is needed.

## 2026-12-04 - Calorie goals, daily summaries, activity logs, analytics

**Type:** feature
**Skill(s) used:** laravel-specialist, laravel-security
**Summary:** Implemented a flexible calorie-burn goal and daily activity tracking system
(MySQL/Laravel adaptation of the requested spec). Goal rules support `default`, `weekday`
(`0=Sun..6=Sat`), and `specific_date` scopes with `effective_from/effective_to` history,
multiple tiered targets per scope, and precedence `specific_date > weekday > default`.
Activity log mutations run in DB transactions: ensure/create the day summary, seed goal
snapshots once, insert/update/delete the log, recompute `total_calories_burned` via `SUM`,
and re-evaluate `achieved`/`achieved_at` (reset when dropping below target). Daily
analytics returns an inclusive date range with goals/activities (no cartesian join).
**Files:**
- `database/migrations/2026_12_04_161500_create_user_calorie_goals_table.php`
- `database/migrations/2026_12_04_161501_create_daily_activity_summaries_table.php`
- `database/migrations/2026_12_04_161502_create_daily_goal_evaluations_table.php`
- `database/migrations/2026_12_04_161503_create_activity_logs_table.php`
- `app/Models/UserCalorieGoal.php`, `DailyActivitySummary.php`, `DailyGoalEvaluation.php`, `ActivityLog.php`
- `app/Services/CalorieGoalService.php` - resolution, seeding, transactional recompute
- `app/Http/Controllers/Api/Goal/*`, `Activity/ActivityLogController.php`, `Analytics/DailyAnalyticsController.php`
- `app/Http/Requests/Goal/StoreCalorieGoalRequest.php`, `Activity/*Request.php`
- `app/Http/Resources/*` for goals/activities/evaluations
- `routes/api.php` - `/api/goals*`, `/api/activities*`, `/api/analytics/daily`
- `tests/Feature/Api/Goal/CalorieGoalTest.php`
- `tests/Feature/Api/Activity/ActivityLogTest.php`
- `tests/Feature/Api/Analytics/DailyAnalyticsTest.php`
- `docs/features/calorie-goals.md`, `docs/api.md`, `docs/README.md`, `README.md`
**Validation:**
- `php artisan migrate --force` - 4 new migrations DONE (MySQL)
- `php artisan route:list --path=api --except-vendor` - 20 routes (goals/activities/analytics present)
- `php artisan test --filter=CalorieGoalTest` - 4 passed
- `php artisan test --filter=ActivityLogTest` - 5 passed
- `php artisan test --filter=DailyAnalyticsTest` - 2 passed
- `php artisan test` - 64 passed, 374 assertions
- `./vendor/bin/pint --test` - passed
**Follow-ups:** end-of-day finalization job; goal update/end-date API endpoint; optional DB CHECK constraints; row locking for high-concurrency summary creation.

(removed — superseded by the entry above)

---

## 2026-12-03 - Store date of birth instead of age

**Type:** feature
**Skill(s) used:** laravel-specialist, laravel-security
**Summary:** Replaced the profile's static `age` column with `date_of_birth` so the value
does not go stale. The API accepts `date_of_birth` as `YYYY-MM-DD`, rejects future dates and
dates older than 120 years, and returns a read-only `age` computed from it in every profile
response (including the `user` payload from the auth endpoints). Because the profile
migration was added earlier the same day, had no rows, and had not been released, it was
rolled back and the column replaced in place rather than adding a follow-up migration.

**Files:**
- `database/migrations/2026_12_03_000001_create_user_profiles_table.php` — `date` column
- `app/Models/UserProfile.php` — fillable and `immutable_date` cast
- `app/Http/Requests/Profile/UpdateProfileRequest.php` — date format/range validation
- `app/Http/Resources/UserProfileResource.php` — `date_of_birth` plus derived `age`
- `tests/Feature/Api/Profile/ProfileTest.php` — DOB payloads and an age-rollover test
- `docs/features/profile.md`, `docs/api.md`, `README.md`, `docs/README.md`

**Validation:**
- `php artisan migrate:rollback --step=1` then `php artisan migrate --force` — table rebuilt
  with `date_of_birth` (no rows existed)
- `php artisan test` — 53 passed, 270 assertions
- `./vendor/bin/pint` — passed
- Live smoke test: create with DOB → `201` with derived `age`; `GET` → `200`; future
  and malformed dates → `422`

**Follow-ups:** none specific to this change; the existing profile follow-ups (weight unit,
measurement history) still apply.


**Type:** feature
**Skill(s) used:** laravel-specialist, laravel-security
**Summary:** Added a one-to-one `user_profiles` table so authenticated users can record
age, height with an explicit unit (centimetres or inches), and weight in kilograms. New
`GET` and `PUT/PATCH /api/profile` endpoints create or update the profile; the same data is
embedded in the `user` payload returned by the auth endpoints. Height and its unit must be
sent together, and height is range-checked against the selected unit (30–300 cm or
12–120 in). Kept the profile in its own table rather than widening `users`, and whitelisted
mass assignment through `#[Fillable]`.

**Files:**
- `database/migrations/2026_12_03_000001_create_user_profiles_table.php` — unique
  `user_id`, nullable `age`/`height`/`weight`, `height_unit` enum
- `app/Models/UserProfile.php` — casts and `user()` relationship
- `app/Models/User.php` — `profile(): HasOne`
- `app/Http/Requests/Profile/UpdateProfileRequest.php` — partial-update validation
- `app/Http/Resources/UserProfileResource.php` — API shape
- `app/Http/Controllers/Api/Profile/{ShowProfileController,UpdateProfileController}.php`
- `routes/api.php` — `GET /api/profile`, `PUT|PATCH /api/profile` under `auth:sanctum`
- `app/Http/Resources/UserResource.php` — embeds `profile` (null when absent)
- `tests/Feature/Api/Profile/ProfileTest.php` — 10 tests
- `docs/features/profile.md`, `docs/api.md`, `docs/features/auth.md`, `docs/README.md`,
  `README.md`

**Validation:**
- `php artisan migrate --force` — `user_profiles` created (MySQL)
- `php artisan route:list --path=api --except-vendor` — 9 routes (2 new)
- `php artisan test` — 52 passed, 256 assertions
- `./vendor/bin/pint` — clean after one auto-fix (`new UserProfile`)

**Follow-ups:** store `date_of_birth` instead of a static age; add a weight unit if the
Android UI offers pounds; add height/weight history for charts.


**Type:** docs
**Skill(s) used:** none (documentation and example configuration only)
**Summary:** Replaced the stock Laravel README with a project README covering the Kinetic
API: features, tech stack, setup (MySQL, Gmail SMTP, Google client ID), Android base URLs
for the emulator and physical devices, the full endpoint table, the register → verify →
login flow, token persistence on relaunch, testing/Pint commands, MCP tooling, and links to
the docs. Also changed `.env.example` from the SQLite skeleton default to the MySQL
database this project actually uses, so a fresh clone can follow the README without editing
the connection block.

**Files:**
- `README.md` — rewritten for the Kinetic backend
- `.env.example` — `DB_CONNECTION=mysql` with `laravel_fitness_db` defaults
- `docs/CHANGELOG.md` — this entry

**Validation:**
- `php artisan test` — 42 passed, 209 assertions
- `./vendor/bin/pint --test` — passed
- `php artisan route:list --path=api --except-vendor` — 7 routes

**Follow-ups:** add the workout, goal, and statistics endpoints described in
`docs/project-scope.md`; document them in `docs/api.md` as they land.


**Type:** feature
**Skill(s) used:** none (no Laravel application code, routes, models, or migrations changed)
**Summary:** Added a headless Model Context Protocol server so an AI coding agent (OpenCode)
can inspect this project without pasting terminal output. It speaks JSON-RPC 2.0 over
stdin/stdout, exposes seven tools (`project_info`, `routes`, `db_schema`, `migrations`,
`log_tail`, `http_request`, `run_tests`), redacts credentials from every result, and caps
output size. Tools are read-only by default; only `http_request` and `run_tests` mutate
anything (network call, test run). The server is never routed and never listens on a port.

**Files:**
- `app/Mcp/Tool.php` — tool contract (name, description, schema, annotations, call)
- `app/Mcp/JsonRpcServer.php` — protocol loop, `initialize`/`tools/list`/`tools/call`/`ping`
- `app/Mcp/ToolRegistry.php` — default tool set
- `app/Mcp/Support/{Redactor,Text,SchemaRows}.php` — credential scrubbing, bounded output, schema row mapping
- `app/Mcp/Tools/{AbstractTool,ProjectInfoTool,RoutesTool,DatabaseSchemaTool,MigrationsTool,LogTailTool,HttpRequestTool,RunTestsTool}.php`
- `app/Console/Commands/McpServeCommand.php` — `php artisan mcp:serve [--debug]`
- `config/mcp.php` — `base_url`, `test_timeout`
- `tests/Feature/Mcp/McpServerTest.php`, `tests/Unit/Mcp/{RedactorTest,SchemaRowsTest}.php`
- `opencode.jsonc` — registers the `laravel` server (`type: local`, `cwd: .`, `protocol: legacy`)
- `docs/mcp-server.md`, `docs/README.md`, `AGENTS.md` (§5.1), `.env.example`

**Validation:**
- `php artisan test` — 42 passed, 209 assertions
- `php artisan test --filter=Mcp` — 17 passed, 102 assertions
- `./vendor/bin/pint --test` — passed
- End-to-end: `type input.jsonl | php artisan mcp:serve` returns the handshake, the tool list,
  `project_info`, and a filtered `routes` payload with an empty stderr
- Live MySQL: `db_schema` lists 11 tables and the `users` columns. This exposed a real bug —
  MySQL returns `information_schema` columns in upper case unless every expression is aliased,
  so `table_name` arrived as `TABLE_NAME` and the tool threw. Queries now alias every column,
  and `SchemaRows::groupColumns()` is covered by a unit test.
- OpenCode: `opencode mcp list` shows `laravel connected`; `project_info` and `routes` were
  called successfully through the agent before the schema fix (restart the server to pick up
  changes; a running stdio server holds the class it booted with).

**Follow-ups:** none. `http_request` is limited to `MCP_BASE_URL`; add tools (e.g. `queue_status`)
behind the same read-only default when the emulator work needs them.

---

## 2026-12-02 — Email verification on registration (Gmail SMTP)

**Type:** feature
**Skill(s) used:** laravel-specialist, laravel-security
**Summary:** Email/password accounts must now verify their address before they can log in.
Registration creates a one-time token, stores only its SHA-256 hash, and emails a
verification link. Added public verify and resend endpoints, configured Laravel's mailer
for Gmail SMTP using the existing `ADMIN_EMAIL` / `GOOGLE_APP_PASSWORD` variables, and
gated login on `email_verified_at`. Google sign-in accounts remain pre-verified.

**Files:**
- `config/mail.php` — SMTP username/password/from fall back to `ADMIN_EMAIL` / `GOOGLE_APP_PASSWORD`
- `config/auth.php` — `verification.expire` (`EMAIL_VERIFICATION_EXPIRE`, default 60 min)
- `.env` / `.env.example` — Gmail SMTP host/port, credential fallbacks, expiry
- `database/migrations/2026_12_02_000002_create_email_verification_tokens_table.php`
- `app/Models/EmailVerificationToken.php` — token record (hashed token, expiry)
- `app/Models/User.php` — `MustVerifyEmail`, `verificationTokens()`, custom notification hook
- `app/Services/EmailVerificationService.php` — issue/revoke/verify tokens
- `app/Notifications/VerifyEmailNotification.php` — verification email
- `app/Http/Controllers/Api/Auth/{RegisterController,LoginController,VerifyEmailController,ResendVerificationController}.php`
- `app/Http/Requests/Auth/ResendVerificationRequest.php`
- `routes/api.php` — `GET /api/email/verify/{token}`, `POST /api/email/resend`
- `tests/Feature/Api/Auth/{RegistrationTest,EmailVerificationTest}.php`
- `docs/features/email-verification.md`, `docs/features/auth.md`, `docs/api.md`, `docs/README.md`

**Validation:**
- `php artisan migrate --force` — `email_verification_tokens` created
- `php artisan route:list --path=api` — 7 routes (2 new)
- `php artisan test` — 25 passed, 107 assertions
- `./vendor/bin/pint --test` — passed
- Live Gmail SMTP: test email delivered; verification mail renders (action URL built from `APP_URL`)

**Follow-ups:** password reset, optional reminder email; consider an interstitial page if
link scanners consume tokens.

---

## 2026-12-02 — Harden Google verification and document Postman testing

**Type:** fix
**Skill(s) used:** laravel-specialist, laravel-security
**Summary:** A live check against Google showed the endpoint returned a raw `500` when the
outbound HTTPS call failed (missing CA bundle on this machine). `GoogleTokenVerifier` now
catches `ConnectionException` and returns a clean `503`, and a regression test covers it.
Added a Postman walkthrough for `POST /api/auth/google` (how to mint a real Google ID
token, request shape, and common error responses).

**Files:**
- `app/Services/GoogleTokenVerifier.php` — catch connection failures, return `503`
- `tests/Feature/Api/Auth/GoogleAuthTest.php` — Google-outage test
- `docs/features/auth.md` — Postman testing section, CA-bundle note, test list

**Validation:**
- `php artisan test` — 15 passed, 56 assertions
- `./vendor/bin/pint --test` — passed
- Live: bogus ID token → `422 {"errors":{"id_token":["The Google token is invalid or has expired."]}}`

**Follow-ups:** none. Environment note (not in the repo): `curl.cainfo`/`openssl.cafile`
point at `cacert.pem` so PHP can verify Google's TLS certificate.

---

## 2026-12-02 — Refactor auth to API-only (Sanctum + Google ID token)

**Type:** refactor
**Skill(s) used:** laravel-specialist, laravel-security
**Summary:** Removed the incorrect Blade/session frontend and converted authentication to a
stateless JSON API for the Android client. Added Laravel Sanctum personal access tokens.
Google sign-in now verifies a Google **ID token** sent by the Android app instead of a
browser redirect. This supersedes the web-session auth entry below.

**Files:**
- `composer.json` / `composer.lock` — added `laravel/sanctum`, removed `laravel/socialite`
- `bootstrap/app.php` — registered `routes/api.php`
- `routes/api.php` — register, login, Google, user, logout endpoints
- `routes/web.php` — JSON status root only (no views)
- `app/Models/User.php` — added `HasApiTokens`
- `app/Http/Controllers/Api/Auth/*` — invokable API controllers
- `app/Http/Requests/Auth/LoginRequest.php` — credential check without sessions
- `app/Http/Requests/Auth/GoogleLoginRequest.php` — `id_token` validation
- `app/Services/GoogleTokenVerifier.php` — tokeninfo verification (aud/iss/verified email)
- `app/Http/Resources/UserResource.php`
- `database/migrations/*_create_personal_access_tokens_table.php`
- `tests/Feature/Api/Auth/*` — API auth tests
- Removed: Blade views, web auth controllers, session-auth tests
- Docs: `docs/features/auth.md`, `docs/api.md`, `docs/architecture.md`

**Validation:**
- `php artisan migrate --force` — `personal_access_tokens` created
- `php artisan route:list --path=api` — 5 routes
- `php artisan test` — 14 passed, 55 assertions
- `./vendor/bin/pint --test` — passed

**Follow-ups:** password reset, email verification, token expiry policy.

---

## 2026-12-02 — Email/password and Google authentication (superseded)

> Superseded by the API-only refactor above. Kept for history.

**Type:** feature
**Skill(s) used:** laravel-specialist, laravel-security, laravel-plugin-discovery
**Summary:** Added session-based email/password registration and login, plus Google OAuth
via Laravel Socialite. Users can register, log in, log out, and continue with Google.
Google accounts are linked by `google_id` or verified email.

**Files:**
- `composer.json` / `composer.lock` — added `laravel/socialite` (^5.33)
- `config/services.php` — added `google` credentials block
- `.env.example` — added `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`
- `database/migrations/2026_12_02_000001_add_google_id_to_users_table.php` — `google_id`, `avatar`
- `app/Models/User.php` — `google_id`, `avatar` fillable
- `app/Http/Requests/Auth/{RegisterRequest,LoginRequest}.php` — validation + rate limiting
- `app/Http/Controllers/Auth/{RegisteredUserController,AuthenticatedSessionController,GoogleController}.php`
- `routes/web.php` — auth, Google, dashboard, logout routes
- `resources/views/{layouts/app,auth/login,auth/register,dashboard,welcome}.blade.php`
- `tests/Feature/Auth/{RegistrationTest,AuthenticationTest,GoogleAuthTest}.php`
- `tests/TestCase.php` — disable Vite in tests
- `docs/features/auth.md` — feature documentation

**Validation:**
- `php artisan migrate --force` — `add_google_id_to_users_table` ran
- `php artisan route:list` — 12 routes, auth + Google present
- `php artisan test` — 15 passed, 48 assertions
- `./vendor/bin/pint --test` — passed

**Follow-ups:** API tokens (Sanctum) for the Android client; password reset; email verification.

---

## 2026-12-02 — Project bootstrap: environment, migrations, agent rules

**Type:** chore / docs
**Skill(s) used:** none (setup)
**Summary:** Fixed the MySQL PDO driver so the app can connect, enabled the PHP
extensions Laravel requires, ran the initial migrations, and added project
documentation and agent rules.

**Files:**
- `php.ini` (scoop PHP) — enabled `pdo_mysql`, `mysqli`, `mbstring`, `curl`, `zip`,
  `intl`; disabled broken `pdo_firebird`
- `database/migrations/*` — ran `php artisan migrate` (users, sessions, cache, jobs)
- `AGENTS.md` — added project scope and mandatory skill + documentation rules
- `docs/` — added `README.md`, `project-scope.md`, `CHANGELOG.md`

**Validation:**
- `php artisan db:show` — MySQL 8.0.39 connected, `laravel_fitness_db`
- `php artisan tinker` — `DB::table('sessions')->count()` succeeded

**Follow-ups:** Build the fitness API (auth, activities, goals, analytics) for the Android client.
