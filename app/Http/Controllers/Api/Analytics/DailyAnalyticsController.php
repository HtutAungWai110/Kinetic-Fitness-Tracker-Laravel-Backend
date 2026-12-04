<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Analytics;

use App\Http\Controllers\Controller;
use App\Http\Resources\DailyGoalEvaluationResource;
use App\Models\DailyActivitySummary;
use App\Services\CalorieGoalService;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

final class DailyAnalyticsController extends Controller
{
    public function __construct(private readonly CalorieGoalService $service) {}

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);

        $start = Carbon::parse($validated['start_date'])->startOfDay();
        $end = Carbon::parse($validated['end_date'])->startOfDay();

        if ($start->diffInDays($end) > 90) {
            return response()->json([
                'message' => 'The date range may not exceed 90 days.',
                'errors' => ['end_date' => ['The date range may not exceed 90 days.']],
            ], 422);
        }

        $summaries = DailyActivitySummary::query()
            ->where('user_id', $request->user()->id)
            ->whereDate('activity_date', '>=', $start->toDateString())
            ->whereDate('activity_date', '<=', $end->toDateString())
            ->with([
                'goalEvaluations' => fn ($q) => $q->orderBy('target_calories_snapshot'),
                'activityLogs' => fn ($q) => $q->orderBy('started_at')->orderBy('id'),
            ])
            ->get()
            ->keyBy(fn (DailyActivitySummary $summary) => $summary->activity_date->toDateString());

        $days = [];
        foreach (CarbonPeriod::create($start, $end) as $date) {
            $key = $date->toDateString();
            $summary = $summaries->get($key);

            if ($summary !== null) {
                $days[] = [
                    'activity_date' => $key,
                    'total_calories_burned' => $summary->total_calories_burned,
                    'goals' => DailyGoalEvaluationResource::collection($summary->goalEvaluations)->resolve(),
                    'activities' => $summary->activityLogs->map(fn ($log) => [
                        'id' => $log->id,
                        'activity_type' => $log->activity_type,
                        'title' => $log->title,
                        'duration_minutes' => $log->duration_minutes,
                        'calories_burned' => $log->calories_burned,
                        'metadata' => $log->metadata,
                        'started_at' => $log->started_at?->toISOString(),
                    ])->values()->all(),
                ];

                continue;
            }

            $resolved = $this->service->resolveGoalsForDate($request->user(), Carbon::parse($key));

            $days[] = [
                'activity_date' => $key,
                'total_calories_burned' => 0,
                'goals' => $resolved->map(fn ($goal) => [
                    'id' => null,
                    'target_calories' => $goal->calorie_target,
                    'source_type' => $goal->goal_type,
                    'achieved' => false,
                    'achieved_at' => null,
                ])->values()->all(),
                'activities' => [],
            ];
        }

        return response()->json([
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'days' => $days,
        ]);
    }
}
