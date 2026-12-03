# Feature: User Profile (date of birth, height, weight)

Each account can store the physical details the fitness app uses for BMI, calorie, and
progress calculations: **date of birth**, **height** (in centimetres or inches), and
**weight** (in kilograms).

The data lives in a separate `user_profiles` table with a one-to-one relationship to
`users`, rather than adding columns to `users`. That keeps authentication fields and
optional body metrics apart, and leaves room for more profile fields later.

Date of birth is stored instead of an age so the value does not go stale. The API returns
a read-only `age` computed from it.

## Endpoints

| Method | Path | Auth | Description |
|--------|------|------|-------------|
| GET | `/api/profile` | Bearer | Return the authenticated user's profile |
| PUT/PATCH | `/api/profile` | Bearer | Create or update the profile |

The profile is always scoped to the authenticated user — there is no user ID in the path,
so one account cannot read or modify another account's data.

### GET `/api/profile`

```json
{
  "profile": {
    "date_of_birth": "1995-06-15",
    "age": 31,
    "height": 175.5,
    "height_unit": "cm",
    "weight": 72.4
  }
}
```

If the user has not recorded anything yet:

```json
{ "profile": null }
```

`age` is derived from `date_of_birth` on every response and cannot be written.

### PUT/PATCH `/api/profile`

`PUT` and `PATCH` accept the same partial body; only the fields present are changed.

```json
{
  "date_of_birth": "1995-06-15",
  "height": 175.5,
  "height_unit": "cm",
  "weight": 72.4
}
```

```json
{
  "date_of_birth": "1995-06-15",
  "height": 69.1,
  "height_unit": "in",
  "weight": 72.4
}
```

- `201 Created` the first time a profile is saved.
- `200 OK` on later updates.
- Response body is the same `{ "profile": { ... } }` shape as `GET`.

`height` and `height_unit` must be sent together. Sending one without the other returns
`422` — a stored height is meaningless if its unit can change independently.

## Validation

| Field | Rules |
|-------|-------|
| `date_of_birth` | `YYYY-MM-DD`, not in the future, not more than 120 years ago |
| `height` | numeric; `30–300` when the unit is `cm`, `12–120` when `in` |
| `height_unit` | `cm` or `in` |
| `weight` | numeric, 1–500 (kilograms) |

`PUT`/`PATCH` use `sometimes` rules, so an update may contain only `weight`, for example.
An empty body is accepted and simply returns the current profile.

## Data model

Migration: `2026_12_03_000001_create_user_profiles_table`.
Model: `App\Models\UserProfile`.

| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint PK | |
| `user_id` | bigint FK → `users.id` | Unique; `cascadeOnDelete` (one profile per user) |
| `date_of_birth` | date | Nullable |
| `height` | decimal(5,2) | Nullable; value in the unit below |
| `height_unit` | enum(`cm`,`in`) | Default `cm` |
| `weight` | decimal(5,2) | Nullable; kilograms |
| `created_at` / `updated_at` | timestamps | |

`App\Models\User` exposes `profile(): HasOne`. The profile is also embedded in the user
payload returned by `/api/auth/user`, `/api/auth/login`, `/api/auth/google`, and
`/api/auth/register` (as `null` when absent), so the Android app can render the profile
screen without a second request on relaunch.

## Design notes

- **Date of birth is the source of truth.** Age is computed when the resource is serialized
  (`$profile->date_of_birth->age`), so it stays correct over time. It is returned for
  convenience but is not accepted on input.
- **Height keeps its unit.** The API stores the number and the unit the user chose. This
  avoids surprising rounding when someone enters inches. The trade-off is that clients
  should send `height` and `height_unit` together, which validation enforces.
- **Weight is always kilograms.** No weight unit is stored; convert pounds on the client
  before sending.
- **Mass assignment is whitelisted** via `#[Fillable]` on `UserProfile`; `user_id` is set
  from the authenticated user, never from the request body.

## Tests

`tests/Feature/Api/Profile/ProfileTest.php`:

- Both endpoints require authentication.
- `GET` returns `null` before a profile exists and the stored values afterwards.
- A profile can be created with centimetres and updated with inches.
- A second update edits the same row (one profile per user).
- `age` is derived from `date_of_birth` and advances when the date passes.
- Height is range-checked against the selected unit.
- Height and height unit must be sent together.
- Date of birth, weight, and height unit reject out-of-range/invalid values.
- `/api/auth/user` includes the profile.

Run: `php artisan test --filter=Profile`.

## Follow-ups

- Add a weight unit (`kg`/`lb`) if the Android screen offers one.
- Add height/weight history if the app needs progress charts.
