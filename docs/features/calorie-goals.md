# Feature: Calorie Goals, Daily Summaries & Activity Tracking

Implements the calorie-burn goal + daily activity tracking system for the Kinetic
Android app. Adapted to this projectΓÇÖs conventions (Laravel 13, MySQL, bigint IDs,
Sanctum, `/api` prefix).

## Goal rules (`user_calorie_goals`)

Goal types and precedence for a local calendar date `D`:

1. **`specific_date`** (highest) ΓÇö one-off target for a date (`specific_date = D`)
2. **`weekday`** ΓÇö recurring target by weekday (`0 = Sunday ... 6 = Saturday`, Carbon `dayOfWeek`)
3. **`default`** (lowest) ΓÇö everyday baseline

Rules:
- Multiple goals per scope/day are allowed (tiered milestones, e.g. 3000/5000/6000).
- Rules use `effective_from` / `effective_to` (nullable) date ranges; history is preserved by
  ending old rules instead of overwriting them.
- Validation enforces the valid `goal_type` / `day_of_week` / `specific_date` combination.

### Endpoints

| Method | Path | Description |
|---|---|---|
| GET | `/api/goals` | List goal rules |
| GET | `/api/goals/resolved?date=YYYY-MM-DD` | Active resolved goals for a date |
| POST | `/api/goals` | Create goal rule(s) (weekday supports `day_of_weeks[]`) |
| GET | `/api/goals/{id}` | Show a goal rule |
| PUT/PATCH | `/api/goals/{id}` | Update a goal rule |
| DELETE | `/api/goals/{id}` | Delete a goal rule |

Create example:

```json
{ "goal_type": "weekday", "day_of_week": 1, "calorie_target": 1800, "effective_from": "2026-12-01" }
```

Resolved response:

```json
{ "date": "2026-12-04", "source_type": "specific_date", "goals": [ { "id": 3, "goal_type": "specific_date", "calorie_target": 1500, "...": "..." } ] }
```

When a goal is created for *today* and todayΓÇÖs summary exists and is not finalized, the
service attaches a new evaluation snapshot for that goal (if it belongs to todayΓÇÖs resolved
set) and evaluates it immediately.

When a goal is updated for *today* and today's summary exists and is not finalized, the service updates the existing evaluation snapshot row for that goal (no duplicate row), then recomputes achieved/achieved_at from the current total.

## Daily summaries & goal snapshots

- `daily_activity_summaries` ΓÇö one row per `(user_id, activity_date)` (local calendar date).
  Stores `total_calories_burned` (recomputed from activity logs) and `is_finalized`.
- `daily_goal_evaluations` ΓÇö frozen snapshots per summary. One row per
  `(daily_summary_id, target_calories_snapshot)`. Stores `goal_rule_id`, `goal_source_type`,
  `achieved`, `achieved_at`.
- Snapshots are seeded when a dayΓÇÖs summary is first initialized (or when a new today-goal is
  attached). Existing snapshots are not re-seeded, so changing future goals does not mutate
  past days.
- `achieved_at` is set the first time `total_calories_burned >= target_calories_snapshot`; it
  is reset to `null` if edits/deletes drop the total below the target.
- If a summary is `is_finalized = true`, evaluation snapshots are not mutated.

## Activity logs (`activity_logs`)

Endpoints:

| Method | Path | Description |
|---|---|---|
| GET | `/api/activities?date=YYYY-MM-DD` | List activity logs (optional date filter) |
| POST | `/api/activities` | Log an activity |
| GET | `/api/activities/{id}` | Show an activity |
| PUT/PATCH | `/api/activities/{id}` | Update an activity |
| DELETE | `/api/activities/{id}` | Delete an activity |

Create example:

```json
{
  "activity_date": "2026-12-04",
  "activity_type": "running",
  "title": "Morning run",
  "duration_minutes": 30,
  "calories_burned": 320,
  "metadata": { "distance_km": 5.2 },
  "started_at": "2026-12-04T07:00:00Z",
  "ended_at": "2026-12-04T07:30:00Z"
}
```

Transactional mutation (create/update/delete):
1. Ensure `(user_id, activity_date)` summary exists; seed goal snapshots if not initialized.
2. Insert/update/delete the `activity_logs` row.
3. Recompute `total_calories_burned = SUM(calories_burned)` from `activity_logs` (no drift).
4. Re-evaluate `achieved` / `achieved_at` for all evaluation rows (unless finalized).

## Analytics

`GET /api/analytics/daily?start_date=YYYY-MM-DD&end_date=YYYY-MM-DD` (max 90 days)

Returns per-day objects ordered by `activity_date ASC`:

```json
{
  "activity_date": "2026-12-01",
  "total_calories_burned": 600,
  "goals": [
    { "id": 10, "target_calories": 500, "source_type": "default", "achieved": true, "achieved_at": "..." }
  ],
  "activities": [
    { "id": 1, "activity_type": "running", "title": "Run", "duration_minutes": 30, "calories_burned": 600, "metadata": null, "started_at": "..." }
  ]
}
```

- Uses eager-loaded relations (no Cartesian product join).
- Days with no summary are still returned with `total_calories_burned: 0` and resolved goal
  targets marked `achieved: false`.

## Data model

Migrations:
- `2026_12_04_161500_create_user_calorie_goals_table.php`
- `2026_12_04_161501_create_daily_activity_summaries_table.php`
- `2026_12_04_161502_create_daily_goal_evaluations_table.php`
- `2026_12_04_161503_create_activity_logs_table.php`

Key constraints:
- `daily_activity_summaries` unique `(user_id, activity_date)`
- `daily_goal_evaluations` unique `(daily_summary_id, target_calories_snapshot)`
- `daily_goal_evaluations.goal_rule_id` -> `user_calorie_goals.id` `ON DELETE SET NULL`
- `activity_logs.daily_summary_id` / `daily_goal_evaluations.daily_summary_id` cascade on summary delete

## Security / ownership

- All endpoints behind `auth:sanctum`.
- Queries scoped to the authenticated user; foreign IDs return `404`.
- `user_id` is set server-side; mass assignment whitelisted via `#[Fillable]`.

## Tests

- `tests/Feature/Api/Goal/CalorieGoalTest.php` ΓÇö create/validate/resolve precedence, tiered goals
- `tests/Feature/Api/Activity/ActivityLogTest.php` ΓÇö transactional logging, recompute, goal-change isolation, multi-goal achieved_at, ownership
- `tests/Feature/Api/Analytics/DailyAnalyticsTest.php` ΓÇö range output, zero-activity days, validation

## Follow-ups

- Add end-of-day finalization job/command (`is_finalized=true`).
- Add explicit goal update/end-date endpoint if the Android client needs it.
- Add DB-level CHECK constraints for goal_type/day_of_week/specific_date combinations if desired (currently enforced in validation/service).
- Consider row locking for high-concurrency summary creation.
