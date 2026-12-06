# Activity Logging Inputs - Implementation Plan (for Laravel agent)

## Context (Android -> API)

The Android app now logs activities through `POST /api/activities` and collects **actual trainer-relevant inputs** per activity (not just duration + intensity). The app converts units client-side before sending:

- distance: mi -> km (`distance_km`)
- speed: mph -> km/h (`avg_speed_kmh`)
- weight: lb -> kg (used to compute `total_volume_kg`)

Calories are still estimated server-side by the existing calorie engine (MET x weight_kg x duration / 60, clamped) when `calories_burned` is omitted. The app sends `intensity` as the effort tier/fallback where appropriate.

## Submission error (found/fixed on dev machine)

"Something went wrong" on submit was a backend 500 caused by pending migrations (missing `activity_logs.met_value` / `intensity` / related columns). Fixed locally by running:

```bash
php artisan migrate --force
```

Migrations applied: `2026_12_05_000001_add_calculation_fields_to_activity_logs_table`, `2026_12_05_000002_add_biological_sex_to_user_profiles_table`, `2026_12_05_065531_create_user_routine_items_table`.

**Action for Laravel agent:** ensure these migrations are deployed in the target environment.

## Payloads Android now sends (metadata)

All requests include: `activity_date` (YYYY-MM-DD), `activity_type`, `title`, `duration_minutes`, `intensity` (low|medium|high), and activity-specific `metadata`.

| Activity | Actual inputs collected (Android) | Metadata keys sent |
|---|---|---|
| Walking / Running / Cycling | distance (km or mi), avg speed (km/h or mph, optional) | `distance_km`, `avg_speed_kmh` (speed omitted when blank; engine may derive speed from distance+duration) |
| Swimming | laps, pool length (m), stroke | `laps`, `pool_length_m`, `stroke_type` (`freestyle|breaststroke|backstroke|butterfly|mixed`) |
| Strength training | sets, reps per set, weight per rep (kg or lb) | `total_sets`, `total_reps` (sets*reps), `total_volume_kg` (sets*reps*kg), `intensity` (`light|moderate|vigorous` effort hint) |
| HIIT | rounds, work sec, rest sec | `rounds`, `work_seconds`, `rest_seconds` |
| Jump rope | total jumps | `jumps_count` |
| Rowing | distance (m), stroke rate | `distance_m`, `strokes_per_min` |
| Elliptical | resistance level, steps/min | `resistance_level`, `steps_per_min` |
| Yoga | style | `style` (`hatha|vinyasa|power|yin`) |

## Backend gaps / decisions to confirm

1. **Strength-training calories (trainer accuracy):** Android now sends real lifting inputs (`total_sets`, `total_reps`, `total_volume_kg`) plus effort `intensity`. The catalog already contains volume/sets thresholds for strength tiers; confirm `MetResolver` uses these metadata values (and the effort hint) as intended so calories reflect actual work, not only a generic tier. If needed, adjust resolver/tier rules so volume/sets can raise/lower MET deterministically.
2. **Unit aliases (optional):** Android converts units, so not required. If you want to accept native units too, consider accepting aliases like `distance_mi`, `avg_speed_mph`, `weight_lb` / per-rep weight fields and normalizing server-side.
3. **Metadata validation:** confirm `StoreActivityLogRequest` / `ActivityMetadata` rule accepts the keys above for each activity type (they match `ActivityCatalog` metadata). Rejecting unknown keys is fine as long as these pass.
4. **Strength per-set detail (optional future):** current payload sends totals (sets, reps, total_volume_kg). If you later want per-exercise/per-set breakdown, that needs a schema/metadata shape change; not required now.
5. **Profile weight required:** calorie computation fails when the user has no profile weight (`MissingWeightException` -> 422). Android now surfaces the validation message; ensure the message is clear ("weight is required to calculate calories" / profile incomplete).
6. **Tests:** add/confirm feature tests for activity creation with the metadata payloads above (walking/running/cycling with distance+speed, swimming laps/pool/stroke, strength sets/reps/volume, HIIT intervals, jump count, rowing distance/strokes, elliptical resistance/steps, yoga style) and that calories/MET snapshot are computed.

## Android-side status (already implemented)

- Fixed mangled `strings.xml` format strings that crashed the log screen.
- Fixed minSdk-safe date usage (`GoalDates.today()` instead of `java.time`).
- Improved 422 error mapping to surface real field messages.
- Reworked log-activity UI/state/viewmodel to collect the real inputs above and send metadata.
- Build/tests pass: `:app:compileDebugKotlin` and `test` BUILD SUCCESSFUL.

No backend code was changed by the Android agent.
