<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Activity;

use App\Models\DailyActivitySummary;
use App\Models\User;
use App\Models\UserCalorieGoal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CalorieCalculationTest extends TestCase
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

    private function userWithProfile(float $weightKg = 70.0, string $dob = '1990-01-01'): User
    {
        $user = User::factory()->create();
        $user->profile()->create([
            'date_of_birth' => $dob,
            'height' => 175,
            'height_unit' => 'cm',
            'weight' => $weightKg,
        ]);

        return $user;
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: float}>
     */
    public static function tierCases(): array
    {
        return [
            'walking low' => ['walking', 'low', 2.8],
            'walking medium' => ['walking', 'medium', 3.5],
            'walking high' => ['walking', 'high', 5.0],
            'running low' => ['running', 'low', 7.0],
            'running medium' => ['running', 'medium', 9.0],
            'running high' => ['running', 'high', 14.5],
            'cycling low' => ['cycling', 'low', 4.0],
            'cycling medium' => ['cycling', 'medium', 6.8],
            'cycling high' => ['cycling', 'high', 12.0],
            'swimming low' => ['swimming', 'low', 5.8],
            'swimming medium' => ['swimming', 'medium', 7.0],
            'swimming high' => ['swimming', 'high', 10.0],
            'strength_training low' => ['strength_training', 'low', 3.5],
            'strength_training medium' => ['strength_training', 'medium', 5.0],
            'strength_training high' => ['strength_training', 'high', 6.0],
            'hiit low' => ['hiit', 'low', 8.0],
            'hiit medium' => ['hiit', 'medium', 9.5],
            'hiit high' => ['hiit', 'high', 12.0],
            'jump_rope low' => ['jump_rope', 'low', 8.8],
            'jump_rope medium' => ['jump_rope', 'medium', 11.8],
            'jump_rope high' => ['jump_rope', 'high', 12.3],
            'rowing low' => ['rowing', 'low', 4.8],
            'rowing medium' => ['rowing', 'medium', 7.0],
            'rowing high' => ['rowing', 'high', 12.0],
            'elliptical low' => ['elliptical', 'low', 5.0],
            'elliptical medium' => ['elliptical', 'medium', 7.0],
            'elliptical high' => ['elliptical', 'high', 9.0],
            'yoga low' => ['yoga', 'low', 2.5],
            'yoga medium' => ['yoga', 'medium', 3.0],
            'yoga high' => ['yoga', 'high', 4.0],
        ];
    }

    #[DataProvider('tierCases')]
    public function test_api_computes_calories_for_every_activity_and_tier(
        string $type,
        string $intensity,
        float $met,
    ): void {
        $user = $this->userWithProfile(weightKg: 70.0);
        $expected = (int) round($met * 70.0 * (45 / 60));

        $response = $this->withHeaders($this->authHeaders($user))->postJson('/api/activities', [
            'activity_date' => '2026-12-05',
            'activity_type' => $type,
            'title' => 'Test',
            'duration_minutes' => 45,
            'intensity' => $intensity,
        ])->assertCreated();

        $response->assertJsonPath('activity.activity_type', $type);
        $response->assertJsonPath('activity.calories_burned', $expected);
        $this->assertSame($met, (float) $response->json('activity.met_value'));
        $response->assertJsonPath('activity.intensity', $this->expectedTier($type, $intensity));
    }

    public function test_speed_is_derived_from_distance_and_duration(): void
    {
        $user = $this->userWithProfile(weightKg: 80.0);

        // 10 km in 60 minutes = 10 km/h => steady running (MET 9.0)
        $response = $this->withHeaders($this->authHeaders($user))->postJson('/api/activities', [
            'activity_date' => '2026-12-05',
            'activity_type' => 'running',
            'title' => 'Derived speed run',
            'duration_minutes' => 60,
            'metadata' => ['distance_km' => 10.0],
        ])->assertCreated();

        $this->assertSame(9.0, (float) $response->json('activity.met_value'));
        $response->assertJsonPath('activity.calories_burned', (int) round(9.0 * 80.0 * 1.0));
        $response->assertJsonPath('activity.intensity', 'steady');
    }

    public function test_pace_is_derived_when_speed_omitted(): void
    {
        $user = $this->userWithProfile(weightKg: 70.0);

        // 4 min/km = 15 km/h => fast sprint (14.5)
        $response = $this->withHeaders($this->authHeaders($user))->postJson('/api/activities', [
            'activity_date' => '2026-12-05',
            'activity_type' => 'running',
            'title' => 'Pace run',
            'duration_minutes' => 30,
            'metadata' => ['avg_pace_min_km' => 4.0],
        ])->assertCreated();

        $this->assertSame(14.5, (float) $response->json('activity.met_value'));
        $response->assertJsonPath('activity.calories_burned', (int) round(14.5 * 70.0 * 0.5));
    }

    public function test_profile_weight_change_does_not_mutate_historical_calories(): void
    {
        $user = $this->userWithProfile(weightKg: 70.0);

        $create = $this->withHeaders($this->authHeaders($user))->postJson('/api/activities', [
            'activity_date' => '2026-12-05',
            'activity_type' => 'running',
            'title' => 'Run',
            'duration_minutes' => 60,
            'intensity' => 'medium',
        ])->assertCreated();

        $id = $create->json('activity.id');
        $originalCalories = $create->json('activity.calories_burned');
        $this->assertSame((int) round(9.0 * 70.0 * 1.0), $originalCalories);

        // Change weight after the workout was logged.
        $user->profile()->update(['weight' => 100.0]);

        $show = $this->withHeaders($this->authHeaders($user))->getJson("/api/activities/{$id}")->assertOk();
        $show->assertJsonPath('activity.calories_burned', $originalCalories);

        $summary = DailyActivitySummary::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame($originalCalories, $summary->total_calories_burned);

        // A title-only patch must not recompute historical calories.
        $this->withHeaders($this->authHeaders($user))->patchJson("/api/activities/{$id}", [
            'title' => 'Renamed run',
        ])->assertOk()->assertJsonPath('activity.calories_burned', $originalCalories);

        $this->assertSame($originalCalories, $summary->fresh()->total_calories_burned);
    }

    public function test_edit_recalculates_when_duration_changes_and_updates_goal_status(): void
    {
        Carbon::setTestNow('2026-12-05 08:00:00');

        $user = $this->userWithProfile(weightKg: 70.0);
        $user->calorieGoals()->create([
            'goal_type' => UserCalorieGoal::TYPE_DEFAULT,
            'calorie_target' => 500,
            'effective_from' => '2026-12-01',
        ]);

        $r = $this->withHeaders($this->authHeaders($user))->postJson('/api/activities', [
            'activity_date' => '2026-12-05',
            'activity_type' => 'cycling',
            'title' => 'Ride',
            'duration_minutes' => 30,
            'intensity' => 'medium', // MET 6.8 => 238 kcal
        ])->assertCreated();

        $id = $r->json('activity.id');
        $summary = DailyActivitySummary::query()->firstOrFail();
        $this->assertSame((int) round(6.8 * 70.0 * 0.5), $summary->total_calories_burned);
        $this->assertFalse($summary->goalEvaluations()->first()->achieved);

        // Increase duration so the server recomputes and crosses the goal.
        $this->withHeaders($this->authHeaders($user))->patchJson("/api/activities/{$id}", [
            'duration_minutes' => 90, // 714 kcal
        ])->assertOk()->assertJsonPath('activity.calories_burned', (int) round(6.8 * 70.0 * 1.5));

        $summary->refresh();
        $this->assertSame((int) round(6.8 * 70.0 * 1.5), $summary->total_calories_burned);
        $this->assertTrue($summary->goalEvaluations()->first()->achieved);
        $this->assertNotNull($summary->goalEvaluations()->first()->achieved_at);

        $achievedAt = $summary->goalEvaluations()->first()->achieved_at;

        // Lower duration below goal: achieved resets.
        $this->withHeaders($this->authHeaders($user))->patchJson("/api/activities/{$id}", [
            'duration_minutes' => 10,
        ])->assertOk();

        $summary->refresh();
        $this->assertFalse($summary->goalEvaluations()->first()->achieved);
        $this->assertNull($summary->goalEvaluations()->first()->achieved_at);
        $this->assertNotEquals($achievedAt, null);
    }

    public function test_delete_recalculates_summary_and_goal_status(): void
    {
        $user = $this->userWithProfile(weightKg: 70.0);
        $user->calorieGoals()->create([
            'goal_type' => UserCalorieGoal::TYPE_DEFAULT,
            'calorie_target' => 300,
            'effective_from' => '2026-12-01',
        ]);
        $headers = $this->authHeaders($user);

        $r1 = $this->withHeaders($headers)->postJson('/api/activities', [
            'activity_date' => '2026-12-05',
            'activity_type' => 'walking',
            'title' => 'Walk',
            'duration_minutes' => 60,
            'intensity' => 'high', // 5.0 * 70 = 350
        ])->assertCreated();
        $r2 = $this->withHeaders($headers)->postJson('/api/activities', [
            'activity_date' => '2026-12-05',
            'activity_type' => 'yoga',
            'title' => 'Yoga',
            'duration_minutes' => 30,
            'intensity' => 'low', // 2.5 * 70 * 0.5 = 88
        ])->assertCreated();

        $summary = DailyActivitySummary::query()->firstOrFail();
        $this->assertSame(438, $summary->total_calories_burned);
        $this->assertTrue($summary->goalEvaluations()->first()->achieved);

        $this->withHeaders($headers)->deleteJson('/api/activities/'.$r1->json('activity.id'))->assertOk();

        $summary->refresh();
        $this->assertSame(88, $summary->total_calories_burned);
        $this->assertFalse($summary->goalEvaluations()->first()->achieved);
        $this->assertNull($summary->goalEvaluations()->first()->achieved_at);
        $this->assertDatabaseMissing('activity_logs', ['id' => $r1->json('activity.id')]);
        $this->assertDatabaseHas('activity_logs', ['id' => $r2->json('activity.id')]);
    }

    public function test_catalog_endpoint_exposes_ten_activities(): void
    {
        $user = User::factory()->create();

        $response = $this->withHeaders($this->authHeaders($user))->getJson('/api/activities/catalog')->assertOk();

        $response->assertJsonCount(10, 'activities');
        $response->assertJsonPath('activities.0.type', 'walking');
        $response->assertJsonStructure([
            'activities' => [['type', 'label', 'met_range', 'default_intensity', 'intensity_aliases', 'tiers', 'metadata_schema']],
            'defaults' => ['formula', 'bmr_mode', 'met_range', 'intensity_aliases', 'calories_burned_override'],
        ]);
    }

    public function test_missing_weight_returns_validation_error_when_server_must_compute(): void
    {
        $user = User::factory()->create(); // no profile / no weight

        $this->withHeaders($this->authHeaders($user))->postJson('/api/activities', [
            'activity_date' => '2026-12-05',
            'activity_type' => 'walking',
            'title' => 'Walk',
            'duration_minutes' => 30,
        ])->assertUnprocessable()->assertJsonValidationErrors(['calories_burned']);
    }

    public function test_client_calories_are_authoritative_without_profile_weight(): void
    {
        $user = User::factory()->create(); // no profile

        $this->withHeaders($this->authHeaders($user))->postJson('/api/activities', [
            'activity_date' => '2026-12-05',
            'activity_type' => 'walking',
            'title' => 'Watch import',
            'duration_minutes' => 30,
            'calories_burned' => 222,
            'intensity' => 'medium',
        ])->assertCreated()
            ->assertJsonPath('activity.calories_burned', 222)
            ->assertJsonPath('activity.met_value', 3.5)
            ->assertJsonPath('activity.intensity', 'moderate');
    }

    private function expectedTier(string $type, string $alias): string
    {
        return match ([$type, $alias]) {
            ['walking', 'low'] => 'casual',
            ['walking', 'medium'] => 'moderate',
            ['walking', 'high'] => 'very_brisk_uphill',
            ['running', 'low'] => 'jogging',
            ['running', 'medium'] => 'steady',
            ['running', 'high'] => 'fast_sprint',
            ['cycling', 'low'] => 'leisure',
            ['cycling', 'medium'] => 'moderate',
            ['cycling', 'high'] => 'racing_high_output',
            ['swimming', 'low'] => 'leisure_laps',
            ['swimming', 'medium'] => 'breaststroke_moderate',
            ['swimming', 'high'] => 'butterfly_vigorous',
            ['strength_training', 'low'] => 'light',
            ['strength_training', 'medium'] => 'moderate',
            ['strength_training', 'high'] => 'vigorous_compound_circuit',
            ['hiit', 'low'] => 'moderate_interval',
            ['hiit', 'medium'] => 'circuit',
            ['hiit', 'high'] => 'tabata_vigorous',
            ['jump_rope', 'low'] => 'slow',
            ['jump_rope', 'medium'] => 'moderate',
            ['jump_rope', 'high'] => 'fast',
            ['rowing', 'low'] => 'light',
            ['rowing', 'medium'] => 'moderate',
            ['rowing', 'high'] => 'vigorous',
            ['elliptical', 'low'] => 'elliptical_moderate',
            ['elliptical', 'medium'] => 'elliptical_vigorous',
            ['elliptical', 'high'] => 'stair_stepper_vigorous',
            ['yoga', 'low'] => 'hatha_restorative',
            ['yoga', 'medium'] => 'pilates',
            ['yoga', 'high'] => 'vinyasa_power',
            default => $alias,
        };
    }
}
