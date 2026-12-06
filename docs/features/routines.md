# Feature: Personalized weekday routine shortcuts

Lets a user save a weekly routine plan (personalization) so common activities can be logged as shortcuts.

## Data model

`user_routine_items`
- `user_id` (FK users, cascade)
- `day_of_week` (0=Sunday .. 6=Saturday, matches Carbon / existing goal convention)
- `activity_type` (one of the 10 catalog types)
- `title` (nullable label shown in UI)
- `duration_minutes`, `intensity`, `metadata` (same shape as activity logs)
- `calories_burned` (nullable preset; null means compute on log)
- `sort_order` (display order within a day)

## Endpoints (auth:sanctum)

- `GET /api/routines?day_of_week=1` - list items (flat, ordered by day/sort/id)
- `POST /api/routines` - create item
- `GET /api/routines/{id}` - show
- `PUT/PATCH /api/routines/{id}` - update
- `DELETE /api/routines/{id}` - delete
- `POST /api/routines/{id}/log` - create a real `activity_log` from the preset

`/log` body: `{ "activity_date": "YYYY-MM-DD", "started_at"?: "...", "ended_at"?: "..." }`.
The date defaults to today. Logging uses `CalorieGoalService` so calories/summary/goal
evaluation are computed in the same transaction as normal activity creation.

## Notes

- Ownership enforced (404 for foreign ids).
- Metadata/intensity validated against the activity catalog.
- No UI implemented; Android client can render weekdays and POST `/log` when a routine is completed.
