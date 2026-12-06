<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Routine;

use App\Http\Controllers\Controller;
use App\Http\Requests\Routine\LogRoutineItemRequest;
use App\Http\Requests\Routine\StoreRoutineItemRequest;
use App\Http\Requests\Routine\UpdateRoutineItemRequest;
use App\Http\Resources\ActivityLogResource;
use App\Http\Resources\UserRoutineItemResource;
use App\Models\UserRoutineItem;
use App\Services\CalorieGoalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

final class RoutineItemController extends Controller
{
    public function __construct(private readonly CalorieGoalService $service) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'day_of_week' => ['sometimes', 'integer', 'between:0,6'],
        ]);

        $items = $request->user()
            ->routineItems()
            ->when(
                array_key_exists('day_of_week', $validated),
                fn ($query) => $query->where('day_of_week', (int) $validated['day_of_week']),
            )
            ->orderBy('day_of_week')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json([
            'routine_items' => UserRoutineItemResource::collection($items),
        ]);
    }

    public function store(StoreRoutineItemRequest $request): JsonResponse
    {
        $item = new UserRoutineItem($request->validated());
        $request->user()->routineItems()->save($item);

        return response()->json([
            'routine_item' => new UserRoutineItemResource($item),
        ], 201);
    }

    public function show(Request $request, UserRoutineItem $routine): JsonResponse
    {
        $this->authorizeOwnership($request, $routine);

        return response()->json([
            'routine_item' => new UserRoutineItemResource($routine),
        ]);
    }

    public function update(UpdateRoutineItemRequest $request, UserRoutineItem $routine): JsonResponse
    {
        $this->authorizeOwnership($request, $routine);

        $routine->fill($request->validated());
        $routine->save();

        return response()->json([
            'routine_item' => new UserRoutineItemResource($routine->fresh()),
        ]);
    }

    public function destroy(Request $request, UserRoutineItem $routine): JsonResponse
    {
        $this->authorizeOwnership($request, $routine);

        $routine->delete();

        return response()->json([
            'message' => 'Routine item deleted.',
        ]);
    }

    /**
     * Log this routine item as a real activity for the given date (defaults to today).
     * Uses the calorie engine and the same transactional summary/goal recomputation.
     */
    public function log(LogRoutineItemRequest $request, UserRoutineItem $routine): JsonResponse
    {
        $this->authorizeOwnership($request, $routine);

        $data = $request->validated();
        $date = Carbon::parse((string) ($data['activity_date'] ?? now()->toDateString()))->toDateString();

        $log = $this->service->createActivity($request->user(), [
            'activity_date' => $date,
            'activity_type' => $routine->activity_type,
            'title' => $routine->title ?: ucfirst(str_replace('_', ' ', $routine->activity_type)),
            'duration_minutes' => $routine->duration_minutes,
            'intensity' => $routine->intensity,
            'calories_burned' => $routine->calories_burned,
            'metadata' => $routine->metadata,
            'started_at' => $data['started_at'] ?? null,
            'ended_at' => $data['ended_at'] ?? null,
            'recalculate' => $routine->calories_burned === null,
        ]);

        return response()->json([
            'activity' => new ActivityLogResource($log),
            'routine_item' => new UserRoutineItemResource($routine),
        ], 201);
    }

    private function authorizeOwnership(Request $request, UserRoutineItem $routine): void
    {
        abort_unless($routine->user_id === $request->user()->id, 404);
    }
}
