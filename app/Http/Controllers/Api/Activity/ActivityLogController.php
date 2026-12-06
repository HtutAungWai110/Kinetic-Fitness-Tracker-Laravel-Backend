<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Activity;

use App\Http\Controllers\Controller;
use App\Http\Requests\Activity\StoreActivityLogRequest;
use App\Http\Requests\Activity\UpdateActivityLogRequest;
use App\Http\Resources\ActivityLogResource;
use App\Models\ActivityLog;
use App\Services\CalorieGoalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ActivityLogController extends Controller
{
    public function __construct(private readonly CalorieGoalService $service) {}

    public function index(Request $request): JsonResponse
    {
        $logs = $request->user()
            ->activityLogs()
            ->when($request->query('date'), fn ($q, $date) => $q->whereDate('activity_date', $date))
            ->orderByDesc('activity_date')
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return response()->json([
            'activities' => ActivityLogResource::collection($logs),
        ]);
    }

    public function store(StoreActivityLogRequest $request): JsonResponse
    {
        $log = $this->service->createActivity($request->user(), $request->validated());

        return response()->json([
            'activity' => new ActivityLogResource($log),
        ], 201);
    }

    public function show(Request $request, ActivityLog $activity): JsonResponse
    {
        $this->authorizeOwnership($request, $activity);

        return response()->json([
            'activity' => new ActivityLogResource($activity),
        ]);
    }

    public function update(UpdateActivityLogRequest $request, ActivityLog $activity): JsonResponse
    {
        $this->authorizeOwnership($request, $activity);

        $log = $this->service->updateActivity($request->user(), $activity, $request->validated());

        return response()->json([
            'activity' => new ActivityLogResource($log),
        ]);
    }

    public function destroy(Request $request, ActivityLog $activity): JsonResponse
    {
        $this->authorizeOwnership($request, $activity);

        $this->service->deleteActivity($activity);

        return response()->json([
            'message' => 'Activity log deleted.',
        ]);
    }

    private function authorizeOwnership(Request $request, ActivityLog $activity): void
    {
        abort_unless($activity->user_id === $request->user()->id, 404);
    }
}
