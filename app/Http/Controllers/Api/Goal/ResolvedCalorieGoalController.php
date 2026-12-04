<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Goal;

use App\Http\Controllers\Controller;
use App\Http\Resources\CalorieGoalResource;
use App\Services\CalorieGoalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

final class ResolvedCalorieGoalController extends Controller
{
    public function __construct(private readonly CalorieGoalService $service) {}

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['sometimes', 'date_format:Y-m-d'],
        ]);

        $date = Carbon::parse($validated['date'] ?? now()->toDateString())->startOfDay();
        $goals = $this->service->resolveGoalsForDate($request->user(), $date);

        return response()->json([
            'date' => $date->toDateString(),
            'source_type' => $goals->first()?->goal_type,
            'goals' => CalorieGoalResource::collection($goals),
        ]);
    }
}
