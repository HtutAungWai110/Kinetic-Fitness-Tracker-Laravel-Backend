<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Routine;

use App\Models\User;
use App\Models\UserRoutineItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class RoutineItemTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function authHeaders(User $user): array
    {
        $token = $user->createToken('android-app')->plainTextToken;

        return ['Authorization' => "Bearer {$token}"];
    }

    public function test_user_can_crud_weekday_routine_items(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        $create = $this->withHeaders($headers)->postJson('/api/routines', [
            'day_of_week' => 1,
            'activity_type' => 'running',
            'title' => 'Monday run',
            'duration_minutes' => 30,
            'intensity' => 'medium',
            'metadata' => ['distance_km' => 5],
            'sort_order' => 1,
        ])->assertCreated();

        $id = $create->json('routine_item.id');
        $create->assertJsonPath('routine_item.day_of_week', 1);
        $create->assertJsonPath('routine_item.activity_type', 'running');
        $create->assertJsonPath('routine_item.title', 'Monday run');

        $this->withHeaders($headers)->postJson('/api/routines', [
            'day_of_week' => 1,
            'activity_type' => 'cycling',
            'title' => 'Monday ride',
            'duration_minutes' => 45,
            'intensity' => 'low',
            'sort_order' => 2,
        ])->assertCreated();

        $this->withHeaders($headers)->getJson('/api/routines?day_of_week=1')
            ->assertOk()
            ->assertJsonCount(2, 'routine_items')
            ->assertJsonPath('routine_items.0.title', 'Monday run')
            ->assertJsonPath('routine_items.1.title', 'Monday ride');

        $this->withHeaders($headers)->patchJson("/api/routines/{$id}", [
            'title' => 'Easy Monday run',
            'duration_minutes' => 25,
        ])->assertOk()
            ->assertJsonPath('routine_item.title', 'Easy Monday run')
            ->assertJsonPath('routine_item.duration_minutes', 25);

        $this->withHeaders($headers)->deleteJson("/api/routines/{$id}")
            ->assertOk()
            ->assertJsonPath('message', 'Routine item deleted.');

        $this->assertDatabaseMissing('user_routine_items', ['id' => $id]);
    }

    public function test_routine_item_can_be_logged_as_activity_shortcut(): void
    {
        $user = User::factory()->create();
        $user->profile()->create([
            'date_of_birth' => '1990-01-01',
            'height' => 175,
            'height_unit' => 'cm',
            'weight' => 70,
        ]);

        $item = UserRoutineItem::query()->create([
            'user_id' => $user->id,
            'day_of_week' => 1,
            'activity_type' => 'running',
            'title' => 'Monday run',
            'duration_minutes' => 60,
            'intensity' => 'medium',
            'metadata' => null,
            'sort_order' => 0,
        ]);

        $response = $this->withHeaders($this->authHeaders($user))->postJson("/api/routines/{$item->id}/log", [
            'activity_date' => '2026-12-07',
        ])->assertCreated();

        $response->assertJsonPath('activity.activity_type', 'running');
        $response->assertJsonPath('activity.title', 'Monday run');
        $response->assertJsonPath('activity.duration_minutes', 60);
        $response->assertJsonPath('activity.calories_burned', (int) round(9.0 * 70.0 * 1.0));
        $response->assertJsonPath('activity.intensity', 'steady');
        $response->assertJsonPath('routine_item.id', $item->id);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'activity_type' => 'running',
            'title' => 'Monday run',
        ]);
    }

    public function test_user_cannot_access_another_users_routine_item(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $item = UserRoutineItem::query()->create([
            'user_id' => $owner->id,
            'day_of_week' => 2,
            'activity_type' => 'cycling',
            'title' => 'Ride',
            'duration_minutes' => 30,
            'sort_order' => 0,
        ]);

        $this->withHeaders($this->authHeaders($intruder))
            ->patchJson("/api/routines/{$item->id}", ['title' => 'Stolen'])
            ->assertNotFound();

        $this->assertDatabaseHas('user_routine_items', ['id' => $item->id, 'title' => 'Ride']);
    }
}
