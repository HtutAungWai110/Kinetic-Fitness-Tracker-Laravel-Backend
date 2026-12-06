<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Goal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Goal\StoreCalorieGoalRequest;
use App\Http\Requests\Goal\UpdateCalorieGoalRequest;
use App\Http\Resources\CalorieGoalResource;
use App\Models\UserCalorieGoal;
use App\Services\CalorieGoalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CalorieGoalController extends Controller
{
    public function __construct(private readonly CalorieGoalService $service) {}

    public function index(Request $request): JsonResponse
    {
        $goals = $request->user()
            ->calorieGoals()
            ->orderByRaw("CASE goal_type WHEN 'default' THEN 1 WHEN 'weekday' THEN 2 WHEN 'specific_date' THEN 3 ELSE 4 END")
            ->orderBy('day_of_week')
            ->orderBy('specific_date')
            ->orderBy('calorie_target')
            ->get();

        return response()->json([
            'goals' => CalorieGoalResource::collection($goals),
        ]);
    }

    public function store(StoreCalorieGoalRequest $request): JsonResponse
    {
        $data = $request->validated();
        $type = $data['goal_type'];
        $effectiveFrom = $data['effective_from'] ?? now()->toDateString();
        $effectiveTo = $data['effective_to'] ?? null;

        $dayOfWeeks = [];
        if ($type === UserCalorieGoal::TYPE_WEEKDAY) {
            $dayOfWeeks = isset($data['day_of_weeks']) ? array_values($data['day_of_weeks']) : [(int) $data['day_of_week']];
        } else {
            $dayOfWeeks = [null];
        }

        $created = [];
        foreach ($dayOfWeeks as $dayOfWeek) {
            $payload = [
                'goal_type' => $type,
                'day_of_week' => $dayOfWeek,
                'specific_date' => $data['specific_date'] ?? null,
                'calorie_target' => (int) $data['calorie_target'],
                'effective_from' => $effectiveFrom,
                'effective_to' => $effectiveTo,
            ];

            $created[] = $this->service->createGoal($request->user(), $payload);
        }

        if (count($created) === 1) {
            return response()->json([
                'goal' => new CalorieGoalResource($created[0]),
            ], 201);
        }

        return response()->json([
            'goals' => CalorieGoalResource::collection(collect($created)),
        ], 201);
    }

    public function show(Request $request, UserCalorieGoal $goal): JsonResponse
    {
        $this->authorizeOwnership($request, $goal);

        return response()->json([
            'goal' => new CalorieGoalResource($goal),
        ]);
    }

    public function update(UpdateCalorieGoalRequest $request, UserCalorieGoal $goal): JsonResponse
    {
        $this->authorizeOwnership($request, $goal);

        $updated = $this->service->updateGoal($goal, $request->validated());

        return response()->json([
            'goal' => new CalorieGoalResource($updated),
        ]);
    }

    public function destroy(Request $request, UserCalorieGoal $goal): JsonResponse
    {
        $this->authorizeOwnership($request, $goal);

        $goal->delete();

        return response()->json([
            'message' => 'Calorie goal deleted.',
        ]);
    }

    private function authorizeOwnership(Request $request, UserCalorieGoal $goal): void
    {
        abort_unless($goal->user_id === $request->user()->id, 404);
    }
}
