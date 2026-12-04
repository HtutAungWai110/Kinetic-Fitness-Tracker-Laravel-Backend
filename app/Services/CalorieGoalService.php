<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\DailyActivitySummary;
use App\Models\DailyGoalEvaluation;
use App\Models\User;
use App\Models\UserCalorieGoal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class CalorieGoalService
{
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

            $log = new ActivityLog($data);
            $log->user_id = $user->id;
            $log->daily_summary_id = $summary->id;
            $log->activity_date = $date->toDateString();
            $log->save();

            $this->recomputeSummary($summary);

            return $log->fresh(['dailySummary.goalEvaluations']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateActivity(ActivityLog $log, array $data): ActivityLog
    {
        return DB::transaction(function () use ($log, $data): ActivityLog {
            $oldSummary = $log->dailySummary;
            $newDate = Carbon::parse((string) ($data['activity_date'] ?? $log->activity_date->toDateString()))->startOfDay();
            $user = $log->user;

            $newSummary = $oldSummary->activity_date->toDateString() === $newDate->toDateString()
                ? $oldSummary
                : $this->ensureSummaryForDate($user, $newDate);

            $log->fill($data);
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
