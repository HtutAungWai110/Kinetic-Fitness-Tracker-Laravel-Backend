<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ActivityType;
use App\Models\ActivityLog;
use App\Models\DailyActivitySummary;
use App\Models\DailyGoalEvaluation;
use App\Models\User;
use App\Models\UserCalorieGoal;
use App\Services\Calories\ActivityCatalog;
use App\Services\Calories\CalorieCalculator;
use App\Services\Calories\MissingWeightException;
use App\Services\Calories\UserBiometricsProvider;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CalorieGoalService
{
    public function __construct(
        private readonly ActivityCatalog $catalog,
        private readonly CalorieCalculator $calculator,
        private readonly UserBiometricsProvider $biometrics,
    ) {}

    /**
     * @return Collection<int, UserCalorieGoal>
     */
    public function resolveGoalsForDate(User $user, Carbon $date): Collection
    {
        $day = $date->toDateString();
        $dayOfWeek = (int) $date->dayOfWeek; // 0=Sun..6=Sat

        $base = $user->calorieGoals()
            ->whereDate('effective_from', '<=', $day)
            ->where(function ($query) use ($day): void {
                $query->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $day);
            });

        $specific = (clone $base)
            ->where('goal_type', UserCalorieGoal::TYPE_SPECIFIC_DATE)
            ->whereDate('specific_date', $day)
            ->orderBy('calorie_target')
            ->get();

        if ($specific->isNotEmpty()) {
            return $specific;
        }

        $weekday = (clone $base)
            ->where('goal_type', UserCalorieGoal::TYPE_WEEKDAY)
            ->where('day_of_week', $dayOfWeek)
            ->orderBy('calorie_target')
            ->get();

        if ($weekday->isNotEmpty()) {
            return $weekday;
        }

        return (clone $base)
            ->where('goal_type', UserCalorieGoal::TYPE_DEFAULT)
            ->orderBy('calorie_target')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createGoal(User $user, array $data): UserCalorieGoal
    {
        return DB::transaction(function () use ($user, $data): UserCalorieGoal {
            $goal = new UserCalorieGoal($data);
            $user->calorieGoals()->save($goal);

            $this->attachGoalToTodayIfApplicable($user, $goal);

            return $goal;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateGoal(UserCalorieGoal $goal, array $data, ?Carbon $today = null): UserCalorieGoal
    {
        return DB::transaction(function () use ($goal, $data, $today): UserCalorieGoal {
            $today ??= now();
            $oldTarget = (int) $goal->calorie_target;
            $oldGoalType = (string) $goal->goal_type;

            $goal->fill($data);
            $goal->save();

            $this->syncUpdatedGoalToToday($goal, $oldTarget, $oldGoalType, $today);

            return $goal->fresh();
        });
    }

    public function attachGoalToTodayIfApplicable(User $user, UserCalorieGoal $goal, ?Carbon $today = null): void
    {
        $today ??= now();
        $todayDate = $today->toDateString();

        if (! $this->goalAppliesToDate($goal, $today)) {
            return;
        }

        $summary = DailyActivitySummary::query()
            ->where('user_id', $user->id)
            ->whereDate('activity_date', $todayDate)
            ->first();

        if ($summary === null || $summary->is_finalized) {
            return;
        }

        // Only attach if this goal belongs to the currently resolved source for today.
        $resolved = $this->resolveGoalsForDate($user, $today);
        $resolvedIds = $resolved->pluck('id')->all();

        if (! in_array($goal->id, $resolvedIds, true)) {
            return;
        }

        $existing = $summary->goalEvaluations()
            ->where('target_calories_snapshot', $goal->calorie_target)
            ->exists();

        if ($existing) {
            return;
        }

        $evaluation = new DailyGoalEvaluation([
            'goal_rule_id' => $goal->id,
            'target_calories_snapshot' => $goal->calorie_target,
            'goal_source_type' => $goal->goal_type,
            'achieved' => false,
            'achieved_at' => null,
        ]);
        $summary->goalEvaluations()->save($evaluation);

        $this->recomputeSummary($summary->fresh());
    }

    private function syncUpdatedGoalToToday(UserCalorieGoal $goal, int $oldTarget, string $oldGoalType, Carbon $today): void
    {
        if (! $this->goalAppliesToDate($goal, $today)) {
            return;
        }

        $summary = DailyActivitySummary::query()
            ->where('user_id', $goal->user_id)
            ->whereDate('activity_date', $today->toDateString())
            ->first();

        if ($summary === null || $summary->is_finalized) {
            return;
        }

        $evaluation = $summary->goalEvaluations()
            ->where('goal_rule_id', $goal->id)
            ->first();

        if ($evaluation === null) {
            $evaluation = $summary->goalEvaluations()
                ->where('target_calories_snapshot', $oldTarget)
                ->where('goal_source_type', $oldGoalType)
                ->first();
        }

        if ($evaluation === null) {
            $this->attachGoalToTodayIfApplicable($goal->user, $goal, $today);

            return;
        }

        $newTarget = (int) $goal->calorie_target;

        if ((int) $evaluation->target_calories_snapshot === $newTarget) {
            $evaluation->forceFill([
                'goal_rule_id' => $goal->id,
                'goal_source_type' => $goal->goal_type,
            ])->save();
            $this->recomputeSummary($summary->fresh());

            return;
        }

        $conflicting = $summary->goalEvaluations()
            ->where('target_calories_snapshot', $newTarget)
            ->where('id', '!=', $evaluation->id)
            ->first();

        if ($conflicting !== null) {
            $conflicting->forceFill([
                'goal_rule_id' => $goal->id,
                'goal_source_type' => $goal->goal_type,
            ])->save();
            $evaluation->delete();
            $this->recomputeSummary($summary->fresh());

            return;
        }

        $evaluation->forceFill([
            'goal_rule_id' => $goal->id,
            'target_calories_snapshot' => $newTarget,
            'goal_source_type' => $goal->goal_type,
        ])->save();

        $this->recomputeSummary($summary->fresh());
    }

    public function goalAppliesToDate(UserCalorieGoal $goal, Carbon $date): bool
    {
        $day = $date->toDateString();

        if ($goal->effective_from->toDateString() > $day) {
            return false;
        }

        if ($goal->effective_to !== null && $goal->effective_to->toDateString() < $day) {
            return false;
        }

        return match ($goal->goal_type) {
            UserCalorieGoal::TYPE_DEFAULT => true,
            UserCalorieGoal::TYPE_WEEKDAY => (int) $goal->day_of_week === (int) $date->dayOfWeek,
            UserCalorieGoal::TYPE_SPECIFIC_DATE => $goal->specific_date?->toDateString() === $day,
            default => false,
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createActivity(User $user, array $data): ActivityLog
    {
        return DB::transaction(function () use ($user, $data): ActivityLog {
            $date = Carbon::parse((string) $data['activity_date'])->startOfDay();
            $summary = $this->ensureSummaryForDate($user, $date);

            $log = new ActivityLog(Arr::except($data, ['recalculate']));
            $log->user_id = $user->id;
            $log->daily_summary_id = $summary->id;
            $log->activity_date = $date->toDateString();
            $this->applyCalorieCalculation($user, $log, $data);
            $log->save();

            $this->recomputeSummary($summary);

            return $log->fresh(['dailySummary.goalEvaluations']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateActivity(User $user, ActivityLog $log, array $data): ActivityLog
    {
        return DB::transaction(function () use ($user, $log, $data): ActivityLog {
            $oldSummary = $log->dailySummary;
            $newDate = Carbon::parse((string) ($data['activity_date'] ?? $log->activity_date->toDateString()))->startOfDay();

            $newSummary = $oldSummary->activity_date->toDateString() === $newDate->toDateString()
                ? $oldSummary
                : $this->ensureSummaryForDate($user, $newDate);

            $log->fill(Arr::except($data, ['recalculate']));
            $this->applyCalorieCalculation($user, $log, $data);
            $log->activity_date = $newDate->toDateString();
            $log->daily_summary_id = $newSummary->id;
            $log->save();

            $this->recomputeSummary($oldSummary->fresh());
            if ($newSummary->id !== $oldSummary->id) {
                $this->recomputeSummary($newSummary->fresh());
            }

            return $log->fresh(['dailySummary.goalEvaluations']);
        });
    }

    public function deleteActivity(ActivityLog $log): void
    {
        DB::transaction(function () use ($log): void {
            $summary = $log->dailySummary;
            $log->delete();
            $this->recomputeSummary($summary->fresh());
        });
    }

    /**
     * Resolve and snapshot the MET value, intensity tier, and calorie figure.
     *
     * The log is recalculated on create and whenever an input that feeds the
     * formula changes. A title-only edit leaves the snapshot untouched, so a
     * later profile weight change can never rewrite past workouts. Client
     * calories stay authoritative unless `recalculate` is requested.
     *
     * @param  array<string, mixed>  $data
     */
    private function applyCalorieCalculation(User $user, ActivityLog $log, array $data): void
    {
        $recalculate = (bool) ($data['recalculate'] ?? false);

        $inputsChanged = $recalculate
            || array_key_exists('activity_type', $data)
            || array_key_exists('duration_minutes', $data)
            || array_key_exists('intensity', $data)
            || array_key_exists('metadata', $data);

        if (! $inputsChanged) {
            return;
        }

        $type = ActivityType::tryFrom((string) $log->activity_type);

        if ($type === null) {
            throw ValidationException::withMessages([
                'activity_type' => 'The selected activity type is not supported.',
            ]);
        }

        $typeChanged = array_key_exists('activity_type', $data)
            && $data['activity_type'] !== $log->getOriginal('activity_type');

        $intensity = array_key_exists('intensity', $data)
            ? $data['intensity']
            : ($typeChanged ? null : $log->intensity);

        try {
            $result = $this->calculator->calculate(
                definition: $this->catalog->definition($type),
                biometrics: $this->biometrics->forUser($user),
                durationMinutes: (int) $log->duration_minutes,
                intensity: is_string($intensity) ? $intensity : null,
                metadata: is_array($log->metadata) ? $log->metadata : [],
                authoritativeCalories: is_numeric($data['calories_burned'] ?? null)
                    ? (int) $data['calories_burned']
                    : null,
                recalculate: $recalculate,
            );
        } catch (MissingWeightException) {
            throw ValidationException::withMessages([
                'calories_burned' => 'Add your body weight to your profile, or send calories_burned explicitly.',
            ]);
        }

        $log->met_value = $result->metValue;
        $log->intensity = $result->intensity;
        $log->calories_burned = $result->caloriesBurned;
    }

    public function ensureSummaryForDate(User $user, Carbon $date): DailyActivitySummary
    {
        $summary = DailyActivitySummary::query()
            ->where('user_id', $user->id)
            ->whereDate('activity_date', $date->toDateString())
            ->first();

        if ($summary === null) {
            $summary = DailyActivitySummary::query()->create([
                'user_id' => $user->id,
                'activity_date' => $date->toDateString(),
                'total_calories_burned' => 0,
                'is_finalized' => false,
            ]);
        }

        if (! $summary->is_finalized && ! $summary->goalEvaluations()->exists()) {
            $this->seedGoalEvaluations($user, $summary, $date);
        }

        return $summary->fresh();
    }

    public function seedGoalEvaluations(User $user, DailyActivitySummary $summary, Carbon $date): void
    {
        $goals = $this->resolveGoalsForDate($user, $date);

        foreach ($goals as $goal) {
            $summary->goalEvaluations()->firstOrCreate(
                ['target_calories_snapshot' => $goal->calorie_target],
                [
                    'goal_rule_id' => $goal->id,
                    'goal_source_type' => $goal->goal_type,
                    'achieved' => false,
                    'achieved_at' => null,
                ],
            );
        }

        $this->recomputeSummary($summary->fresh());
    }

    public function recomputeSummary(DailyActivitySummary $summary): void
    {
        $total = (int) $summary->activityLogs()->sum('calories_burned');

        $summary->forceFill(['total_calories_burned' => $total])->save();

        if ($summary->is_finalized) {
            return;
        }

        $evaluations = $summary->goalEvaluations()->get();
        $now = now();

        foreach ($evaluations as $evaluation) {
            $achieved = $total >= $evaluation->target_calories_snapshot;
            $achievedAt = $evaluation->achieved_at;

            if ($achieved && $achievedAt === null) {
                $achievedAt = $now;
            }

            if (! $achieved) {
                $achievedAt = null;
            }

            if ($evaluation->achieved !== $achieved || $evaluation->achieved_at?->toDateTimeString() !== $achievedAt?->toDateTimeString()) {
                $evaluation->forceFill([
                    'achieved' => $achieved,
                    'achieved_at' => $achievedAt,
                ])->save();
            }
        }
    }
}
