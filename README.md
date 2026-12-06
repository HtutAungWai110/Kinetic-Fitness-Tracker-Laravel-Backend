# Kinetic — Fitness Tracker API

JSON backend for the **Kinetic** Android fitness-tracking app. Built with
**Laravel 13**, **PHP 8.3+**, **MySQL**, and **Laravel Sanctum**.

The service handles registration, login, Google sign-in, email verification, and the
user data the mobile client needs. It is **API-only**: it returns JSON, serves no Blade
views, and uses no cookie/session login. The Android app is built separately.

> This repo is the PHP/Laravel + MySQL web service for the NCC Level 5 Mobile App
> Development assignment. Assignment scope and deliverables are in
> [`docs/project-scope.md`](docs/project-scope.md).

---

## Features

- **Email + password auth** — register, log in, log out, fetch the current user.
- **Google Sign-In** — the Android app sends a Google ID token; the API verifies it and
  issues a Sanctum token. No browser redirect or OAuth callback.
- **Email verification** — registration sends a one-time link. Tokens are stored only as
  SHA-256 hashes, expire after 60 minutes (configurable), and are single-use.
- **Body profile** - users record date of birth, height (cm or inches), and weight (kg);
  age is derived from the date of birth.
- **Calorie goals & activity tracking** - default/weekday/specific-date calorie targets (with
  precedence and history), activity logs, daily summaries, and goal-achievement snapshots.
- **Bearer-token API** - stateless auth with Sanctum personal access tokens.
- **Rate limiting** — throttled login, registration, verification, and resend endpoints.
- **Agent tooling** — a local MCP server (`php artisan mcp:serve`) lets coding agents
  inspect routes, schema, logs, and run tests.
- **Tests + formatting** — PHPUnit feature/unit tests and Laravel Pint (PSR-12).

## Tech stack

| Layer | Technology |
|-------|------------|
| Framework | Laravel 13.45 |
| Language | PHP 8.3+ |
| Database | MySQL (`laravel_fitness_db`) |
| Auth | Laravel Sanctum bearer tokens |
| Mail | Gmail SMTP (`smtp.gmail.com:587`, STARTTLS) |
| Tests | PHPUnit 12 |
| Formatter | Laravel Pint |

---

## Getting started

### Requirements

- PHP **8.3+** with `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `curl`, `zip`, `intl`
- Composer 2
- MySQL 8 (or MariaDB)
- A Gmail account with an [App Password](https://myaccount.google.com/apppasswords)
  (only needed to send real verification emails)

Verify PHP extensions with `php -m`.

### 1. Install

```sh
composer install
cp .env.example .env        # Windows PowerShell: Copy-Item .env.example .env
php artisan key:generate
```

### 2. Create the database

```sql
CREATE DATABASE laravel_fitness_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
```

Set these in `.env`:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=laravel_fitness_db
DB_USERNAME=root
DB_PASSWORD=
```

### 3. Configure the API URL and mail

```dotenv
APP_NAME=Kinetic
APP_URL=http://localhost:8000

MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_SCHEME=null

# Gmail account used to send verification mail.
ADMIN_EMAIL=you@gmail.com
GOOGLE_APP_PASSWORD=your-16-character-app-password

EMAIL_VERIFICATION_EXPIRE=60
```

`MAIL_USERNAME`, `MAIL_PASSWORD`, and `MAIL_FROM_ADDRESS` fall back to `ADMIN_EMAIL` /
`GOOGLE_APP_PASSWORD` in [`config/mail.php`](config/mail.php), so the credentials only
need to be defined once. Gmail requires the From address to be the authenticated account.

### 4. Configure Google Sign-In

Create an OAuth **Web application** client in the Google Cloud Console and put its ID in
`.env`:

```dotenv
GOOGLE_CLIENT_ID=000000000000-xxxxxxxxxxxxxxxx.apps.googleusercontent.com
```

The Android app must request its ID token with this **same Web client ID** as
`serverClientId` / `requestIdToken(...)`. The backend checks the token's `aud` claim
against `GOOGLE_CLIENT_ID`; a mismatch returns `422`.

`GOOGLE_CLIENT_SECRET` and `GOOGLE_REDIRECT_URI` are **not** required for the native
ID-token flow.

### 5. Migrate and run

```sh
php artisan migrate
php artisan serve
```

API base URL: <http://127.0.0.1:8000/api>

After changing `.env`, run `php artisan config:clear`.

### 6. Connecting from Android

| Client | Base URL | Server command |
|--------|----------|----------------|
| Emulator | `http://10.0.2.2:8000/api` | `php artisan serve` |
| Physical device (same Wi-Fi) | `http://<PC-LAN-IP>:8000/api` | `php artisan serve --host=0.0.0.0 --port=8000` |

`10.0.2.2` is the Android emulator's alias for the host machine; `localhost` inside the
emulator points at the emulator itself. For a physical device, allow TCP port 8000 through
Windows Firewall and enable cleartext HTTP for development in the Android app
(`usesCleartextTraffic` or a `network_security_config.xml`).

---

## API reference

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `POST` | `/api/auth/register` | — | Create an account and send a verification email |
| `POST` | `/api/auth/login` | — | Log in with email + password |
| `POST` | `/api/auth/google` | — | Exchange a Google ID token for an API token |
| `GET` | `/api/auth/user` | Bearer | Return the authenticated user (use on app relaunch) |
| `POST` | `/api/auth/logout` | Bearer | Revoke the current token |
| `GET` | `/api/profile` | Bearer | Return date of birth, height, and weight |
| `PUT/PATCH` | `/api/profile` | Bearer | Create or update the profile |
| `GET/POST` | `/api/goals` | Bearer | List/create calorie goal rules |
| `GET` | `/api/goals/resolved?date=YYYY-MM-DD` | Bearer | Active goal(s) for a date |
| `GET` | `/api/activities/catalog` | Bearer | Activity catalog (10 types, MET tiers, metadata schema) |
| `GET/POST` | `/api/activities` | Bearer | List/log activities (`?date=` filter; server computes calories) |
| `PATCH/DELETE` | `/api/activities/{id}` | Bearer | Update/delete an activity (recomputes day) |
| `GET/POST` | `/api/routines` | Bearer | List/create personalized weekday routine shortcuts |
| `PATCH/DELETE` | `/api/routines/{id}` | Bearer | Update/delete a routine shortcut |
| `POST` | `/api/routines/{id}/log` | Bearer | Log a routine shortcut as an activity |
| `GET` | `/api/analytics/daily?start_date=&end_date=` | Bearer | Daily calories/goals/activities breakdown |
| `GET` | `/api/email/verify/{token}` | - | Consume the emailed verification token |
| `POST` | `/api/email/resend` | — | Send a new verification link |

Full request/response shapes: [`docs/api.md`](docs/api.md).

### Auth flow

```text
POST /api/auth/register           → 201 { message, user }   (no token yet)
  ↓ user opens the emailed link
GET  /api/email/verify/{token}    → 200 { message, user }
  ↓
POST /api/auth/login              → 200 { user, token }
```

Unverified login returns:

```json
{
  "message": "Your email address is not verified. Check your inbox or request a new verification link.",
  "code": "email_not_verified"
}
```

### Using the token

Every protected request sends the Sanctum token:

```http
GET /api/auth/user
Authorization: Bearer 1|plain-text-token
Accept: application/json
```

- `200` → token is valid; restore the logged-in state.
- `401` → token is missing, invalid, or revoked; clear it and show the login screen.

The API is **stateless**. The Android app must persist the token securely
(EncryptedSharedPreferences or Keystore-backed DataStore) and send it after a restart.
There is no session cookie and no refresh endpoint.

### Body profile

Users record date of birth, height, and weight after registering:

```http
PUT /api/profile
Authorization: Bearer 1|plain-text-token
Content-Type: application/json
Accept: application/json

{ "date_of_birth": "1995-06-15", "height": 175.5, "height_unit": "cm", "weight": 72.4 }
```

```json
{ "profile": { "date_of_birth": "1995-06-15", "age": 31, "height": 175.5, "height_unit": "cm", "weight": 72.4 } }
```

- `GET /api/profile` returns `{ "profile": null }` until something is saved.
- `PATCH` accepts partial updates; `height` and `height_unit` go together.
- `date_of_birth` is `YYYY-MM-DD` and cannot be in the future; `age` is derived and read-only.
- Height is `30–300` cm or `12–120` in; weight is kilograms (`1–500`).
- The profile is also embedded in the `user` object returned by the auth endpoints.

### Quick check with curl

```sh
curl -X POST http://127.0.0.1:8000/api/auth/register \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d "{\"name\":\"Test User\",\"email\":\"test@example.com\",\"password\":\"Password123\",\"password_confirmation\":\"Password123\"}"
```

---

## Email verification

- Tokens live in `email_verification_tokens` (`user_id`, `token_hash`, `expires_at`).
- Only the **SHA-256 hash** is stored; the plaintext exists only inside the emailed link.
- Tokens are single-use and are deleted when used, replaced, or expired.
- A resend revokes the previous link.
- `POST /api/email/resend` always returns the same message, so it cannot be used to
  discover registered addresses.
- Google-created accounts are pre-verified (`email_verified_at` is set).

Details, Gmail setup, and security notes:
[`docs/features/email-verification.md`](docs/features/email-verification.md).

---

## Project structure

```text
app/
  Http/Controllers/Api/Auth/       Register, login, Google, logout, user, email verification
  Http/Controllers/Api/Profile/    Show and update the body profile
  Http/Controllers/Api/Goal/       Calorie goal rules + resolved endpoint
  Http/Controllers/Api/Activity/    Activity log CRUD (transactional)
  Http/Controllers/Api/Analytics/   Daily analytics breakdown
  Http/Requests/                   Form request validation (auth, profile, goals, activities)
  Http/Resources/                  JSON resources
  Models/                          User, UserProfile, UserCalorieGoal, DailyActivitySummary, DailyGoalEvaluation, ActivityLog, EmailVerificationToken
  Services/                        Google token verification, email verification, calorie goal/activity service
  Notifications/                   Verification email
  Mcp/                             Local MCP server for coding agents
config/                            auth, mail, mcp, services
database/migrations/               users, profiles, goals, daily summaries/evaluations, activity logs, tokens
routes/api.php                     All API endpoints
tests/Feature/Api/Auth/            Auth + email verification tests
tests/Feature/Api/Profile/         Profile tests
tests/Feature/Api/Goal/            Calorie goal rule tests
tests/Feature/Api/Activity/        Activity log + snapshot tests
tests/Feature/Api/Analytics/       Daily analytics tests
tests/Feature/Mcp/                 MCP server tests
docs/                              API, feature, architecture docs
```

---

## Testing and code style

```sh
php artisan test                 # full suite (SQLite in-memory)
php artisan test --filter=Auth   # auth feature tests only
php artisan test --filter=Mcp    # MCP server tests
./vendor/bin/pint                # format
./vendor/bin/pint --test         # check style only
```

Tests use SQLite in memory and the `array` mail driver, so they do not touch MySQL or
send email ([`phpunit.xml`](phpunit.xml)).

Other useful checks:

```sh
php artisan migrate:status
php artisan route:list --path=api --except-vendor
```

---

## Agent tooling (MCP)

The repo ships a local Model Context Protocol server so coding agents can inspect the
project without copying terminal output:

```sh
php artisan mcp:serve            # JSON-RPC over stdin/stdout
php artisan mcp:serve --debug    # diagnostics on stderr
```

Tools: `project_info`, `routes`, `db_schema`, `migrations`, `log_tail`, `http_request`,
and `run_tests`. Credentials are redacted from results and output is bounded. The server
is a developer tool only — it never listens on a port and must not be exposed.

Configuration and OpenCode setup: [`docs/mcp-server.md`](docs/mcp-server.md).

---

## Documentation

| Document | Contents |
|----------|----------|
| [`docs/api.md`](docs/api.md) | Endpoint reference and payloads |
| [`docs/features/auth.md`](docs/features/auth.md) | Email/password, Google, token auth |
| [`docs/features/profile.md`](docs/features/profile.md) | Date of birth, height (cm/in), and weight |
| [`docs/features/calorie-goals.md`](docs/features/calorie-goals.md) | Calorie goals, daily summaries, activity logs, analytics |
| [`docs/features/email-verification.md`](docs/features/email-verification.md) | Verification flow, schema, Gmail setup |
| [`docs/architecture.md`](docs/architecture.md) | Architecture overview |
| [`docs/mcp-server.md`](docs/mcp-server.md) | MCP server for coding agents |
| [`docs/project-scope.md`](docs/project-scope.md) | Assignment scope |
| [`docs/CHANGELOG.md`](docs/CHANGELOG.md) | Development log |
| [`AGENTS.md`](AGENTS.md) | Rules for AI coding agents |

---

## Security notes

- Passwords are hashed with Laravel's `hashed` cast; `password` and `remember_token` are
  never serialized.
- Auth is stateless bearer tokens; logout revokes the current token.
- Verification tokens are hashed at rest and single-use.
- Login, register, verify, and resend endpoints are rate limited.
- Google ID tokens are checked for signature/expiry, audience, issuer, and verified email.
- `.env` is ignored by git. Never commit real credentials, app passwords, or `APP_KEY`.

---

## License

Academic coursework project. Laravel itself is open-source software licensed under the
[MIT license](https://opensource.org/licenses/MIT).
