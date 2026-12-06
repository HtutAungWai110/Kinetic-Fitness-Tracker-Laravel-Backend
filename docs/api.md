# API Reference

JSON API for the Android fitness-tracking client. This backend serves **no HTML** and
uses **no sessions**; authenticated requests send a Sanctum bearer token.

## Conventions

- Base path: `/api`
- Format: JSON
- Auth: `Authorization: Bearer <token>` (Laravel Sanctum)
- Validation errors: `422` with `{ "message": "...", "errors": { "field": ["..."] } }`
- Unauthenticated: `401`
- Unverified email: `403` with `code: "email_not_verified"`

## Endpoints

| Method | Path | Auth | Description |
|--------|------|------|-------------|
| POST | `/api/auth/register` | â€” | Register with email + password (sends a verification email) |
| POST | `/api/auth/login` | â€” | Log in with email + password |
| POST | `/api/auth/google` | â€” | Exchange a Google ID token for an API token |
| GET | `/api/auth/user` | Bearer | Current user (includes `profile`) |
| POST | `/api/auth/logout` | Bearer | Revoke the current token |
| GET | `/api/profile` | Bearer | Date of birth, height, and weight |
| PUT/PATCH | `/api/profile` | Bearer | Create or update the profile |
| GET | `/api/goals` | Bearer | List calorie goal rules |
| GET | `/api/goals/resolved?date=YYYY-MM-DD` | Bearer | Active goal(s) for a date (precedence resolved) |
| POST | `/api/goals` | Bearer | Create goal rule(s) |
| GET | `/api/goals/{id}` | Bearer | Show a goal rule |
| PUT/PATCH | `/api/goals/{id}` | Bearer | Update a goal rule (today's evaluation row is updated, not duplicated) |
| DELETE | `/api/goals/{id}` | Bearer | Delete a goal rule |
| GET | `/api/activities` | Bearer | List activity logs (`?date=YYYY-MM-DD`) |
| POST | `/api/activities` | Bearer | Log an activity (recomputes daily summary) |
| GET | `/api/activities/{id}` | Bearer | Show an activity log |
| PUT/PATCH | `/api/activities/{id}` | Bearer | Update an activity log (recomputes) |
| DELETE | `/api/activities/{id}` | Bearer | Delete an activity log (recomputes) |
| GET | `/api/analytics/daily?start_date=YYYY-MM-DD&end_date=YYYY-MM-DD` | Bearer | Daily breakdown with goals/activities |
| GET | `/api/email/verify/{token}` | â€” | Verify an email address |
| POST | `/api/email/resend` | â€” | Resend the verification link |

### Auth payloads

**Register**

```json
{ "name": "Test User", "email": "test@example.com", "password": "Password123", "password_confirmation": "Password123" }
```

`201 Created` â€” no API token until the email is verified:

```json
{
  "message": "Account created. Check your email to verify your address.",
  "user": { "id": 1, "name": "Test User", "email": "test@example.com", "avatar": null, "email_verified": false, "profile": null }
}
```

**Login**

```json
{ "email": "test@example.com", "password": "Password123" }
```

Unverified account:

```json
{
  "message": "Your email address is not verified. Check your inbox or request a new verification link.",
  "code": "email_not_verified"
}
```

**Google**

```json
{ "id_token": "<google-id-token>" }
```

**Token response** (login/google)

```json
{
  "user": { "id": 1, "name": "Test User", "email": "test@example.com", "avatar": null, "email_verified": true, "profile": { "date_of_birth": "1995-06-15", "age": 31, "height": 175.5, "height_unit": "cm", "weight": 72.4 } },
  "token": "1|plain-text-sanctum-token"
}
```

**Current user**

```json
{ "user": { "id": 1, "name": "Test User", "email": "test@example.com", "avatar": null, "email_verified": true, "profile": { "date_of_birth": "1995-06-15", "age": 31, "height": 175.5, "height_unit": "cm", "weight": 72.4 } } }
```

`profile` is `null` until the user records their details.

**Logout**

```json
{ "message": "Logged out." }
```

### Profile payloads

**Get** â€” `GET /api/profile`:

```json
{ "profile": { "date_of_birth": "1995-06-15", "age": 31, "height": 175.5, "height_unit": "cm", "weight": 72.4 } }
```

No profile yet:

```json
{ "profile": null }
```

**Create / update** â€” `PUT` or `PATCH /api/profile`. All fields are optional on update;
`height` and `height_unit` must be sent together.

```json
{ "date_of_birth": "1995-06-15", "height": 175.5, "height_unit": "cm", "weight": 72.4 }
```

```json
{ "date_of_birth": "1995-06-15", "height": 69.1, "height_unit": "in", "weight": 72.4 }
```

`201 Created` when the profile is first created, `200 OK` when it is updated. The response
is the same `{ "profile": { ... } }` shape. `age` is returned read-only and is calculated
from `date_of_birth`.

| Field | Rules |
|-------|-------|
| `date_of_birth` | `YYYY-MM-DD`; not in the future; within the last 120 years |
| `height` | number; 30â€“300 when `height_unit` is `cm`, 12â€“120 when `in` |
| `height_unit` | `cm` or `in` |
| `weight` | number, 1â€“500 (kilograms) |
| `age` | read-only, derived from `date_of_birth` |

Detailed behaviour: [`features/profile.md`](features/profile.md).

### Calorie goal payloads

**Create** â€” `POST /api/goals` (single or bulk weekday via `day_of_weeks`):

```json
{ "goal_type": "default", "calorie_target": 2000, "effective_from": "2026-12-01" }
{ "goal_type": "weekday", "day_of_week": 1, "calorie_target": 1800, "effective_from": "2026-12-01" }
{ "goal_type": "specific_date", "specific_date": "2026-12-25", "calorie_target": 2500, "effective_from": "2026-12-01" }
```

`201 Created`: `{ "goal": { "id": 1, "goal_type": "default", "day_of_week": null, "specific_date": null, "calorie_target": 2000, "effective_from": "2026-12-01", "effective_to": null, "created_at": "...", "updated_at": "..." } }`

**Resolved** â€” `GET /api/goals/resolved?date=2026-12-04`:

```json
{ "date": "2026-12-04", "source_type": "specific_date", "goals": [ { "id": 3, "goal_type": "specific_date", "calorie_target": 1500, "...": "..." } ] }
```

Precedence: `specific_date` > `weekday` > `default`. Multiple goals per scope are allowed (tiered milestones). `effective_from`/`effective_to` preserve history.

| Field | Rules |
|-------|-------|
| `goal_type` | required; `default`, `weekday`, or `specific_date` |
| `day_of_week` | required for `weekday`; `0` (Sun) â€“ `6` (Sat); prohibited otherwise |
| `specific_date` | required for `specific_date`; `YYYY-MM-DD`; prohibited otherwise |
| `calorie_target` | required integer, `1..50000` |
| `effective_from` | optional `YYYY-MM-DD` (defaults to today) |
| `effective_to` | optional `YYYY-MM-DD`, >= `effective_from` |

### Activity log payloads

**Create** â€” `POST /api/activities`:

```json
{
  "activity_date": "2026-12-04",
  "activity_type": "running",
  "title": "Morning run",
  "duration_minutes": 30,
  "intensity": "steady",
  "metadata": { "distance_km": 5.2 },
  "started_at": "2026-12-04T07:00:00Z",
  "ended_at": "2026-12-04T07:30:00Z"
}
```

- `activity_type` must be one of the 10 catalog types (`GET /api/activities/catalog`).
- `calories_burned` is optional. When omitted (or `recalculate: true`), the server computes it from the user profile weight, `duration_minutes`, `activity_type`, `intensity` (or metadata-derived tier), and optional metadata.
- When `calories_burned` is provided and `recalculate` is not `true`, the client value is authoritative (wearable/import case) but `met_value`/`intensity` are still resolved and snapshotted when inferable.
- A weight-bearing profile is required for server computation; otherwise send `calories_burned` explicitly. The server returns a `422` on `calories_burned` when it cannot compute.

`201 Created`:

```json
{
  "activity": {
    "id": 1,
    "daily_summary_id": 1,
    "activity_date": "2026-12-04",
    "activity_type": "running",
    "title": "Morning run",
    "duration_minutes": 30,
    "calories_burned": 315,
    "met_value": 9.0,
    "intensity": "steady",
    "metadata": { "distance_km": 5.2 },
    "started_at": "2026-12-04T07:00:00.000000Z",
    "ended_at": "2026-12-04T07:30:00.000000Z",
    "created_at": "...",
    "updated_at": "..."
  }
}
```

`PATCH /api/activities/{id}` accepts the same fields (`sometimes`). Recalculation runs when an input that affects calories changes (`activity_type`, `duration_minutes`, `intensity`, `metadata`, or `recalculate: true`). A title-only edit does not rewrite historical calories.

`DELETE /api/activities/{id}` returns `{ "message": "Activity log deleted." }`.

Mutations run in a DB transaction: log write + `daily_activity_summaries.total_calories_burned` (`SUM(calories_burned)`) + `daily_goal_evaluations.achieved/achieved_at` recomputation.

### Activity catalog

**List supported activities** â€” `GET /api/activities/catalog` (Bearer token):

Returns the 10 supported activity types, intensity tiers (with MET values and metadata thresholds), and the metadata schema for client forms. Also returns the default formula and clamp range (`met_min`/`met_max`, default 1.0â€“20.0). BMR-adjusted mode is off by default (`CALORIE_BMR_MODE=false`).

### Routine (personalized weekday plan)

Personalized weekly routine shortcuts. Each item belongs to a weekday (`day_of_week` 0=Sun..6=Sat) and stores the activity preset (type, title, duration, intensity, metadata, optional calories override, sort order).

| Method | Path | Description |
|---|---|---|
| GET | `/api/routines?day_of_week=` | List routine items (optionally filtered by weekday) |
| POST | `/api/routines` | Create a routine item |
| GET | `/api/routines/{id}` | Show one item |
| PUT/PATCH | `/api/routines/{id}` | Update one item |
| DELETE | `/api/routines/{id}` | Delete one item |
| POST | `/api/routines/{id}/log` | Log this shortcut as a real activity (uses calorie engine) |

**Create** â€” `POST /api/routines`:

```json
{
  "day_of_week": 1,
  "activity_type": "running",
  "title": "Monday run",
  "duration_minutes": 30,
  "intensity": "medium",
  "metadata": { "distance_km": 5 },
  "sort_order": 1
}
```

`201 Created`: `{ "routine_item": { "id": 1, "day_of_week": 1, "activity_type": "running", "title": "Monday run", "duration_minutes": 30, "intensity": "medium", "calories_burned": null, "metadata": {"distance_km":5}, "sort_order": 1, "created_at": "...", "updated_at": "..." } }`

**Log shortcut** â€” `POST /api/routines/{id}/log` body `{ "activity_date": "2026-12-07" }` (date optional, defaults to today). Creates an `activity_log` from the preset, computes calories via the same engine/transaction/goal recomputation, and returns `{ "activity": { ... }, "routine_item": { ... } }`.

### Analytics payload

**Daily breakdown** â€” `GET /api/analytics/daily?start_date=2026-12-01&end_date=2026-12-07` (max 90 days):

```json
{
  "start_date": "2026-12-01",
  "end_date": "2026-12-07",
  "days": [
    {
      "activity_date": "2026-12-01",
      "total_calories_burned": 600,
      "goals": [
        { "id": 10, "target_calories": 500, "source_type": "default", "achieved": true, "achieved_at": "2026-12-01T08:00:00.000000Z" }
      ],
      "activities": [
        { "id": 1, "activity_type": "running", "title": "Run", "duration_minutes": 30, "calories_burned": 600, "metadata": null, "started_at": "2026-12-01T07:00:00.000000Z" }
      ]
    }
  ]
}
```

Days with no summary return `total_calories_burned: 0` and resolved goal targets (unachieved).

Detailed behaviour: [`features/calorie-goals.md`](features/calorie-goals.md).

### Email verification payloads

**Verify** â€” `GET /api/email/verify/{token}` (the URL in the email):

```json
{
  "message": "Email verified. You can now log in.",
  "user": { "id": 1, "name": "Test User", "email": "test@example.com", "avatar": null, "email_verified": true }
}
```

Invalid, expired, or already-used token â†’ `422` with `errors.token`.

**Resend**

```json
{ "email": "test@example.com" }
```

```json
{ "message": "If that email address is registered, a new verification link has been sent." }
```

Detailed behaviour and security notes: [`features/auth.md`](features/auth.md),
[`features/profile.md`](features/profile.md),
[`features/calorie-goals.md`](features/calorie-goals.md), and
[`features/email-verification.md`](features/email-verification.md).

