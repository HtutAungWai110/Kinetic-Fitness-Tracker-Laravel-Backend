<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Goal;

use App\Models\DailyActivitySummary;
use App\Models\User;
use App\Models\UserCalorieGoal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class CalorieGoalTest extends TestCase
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

    public function test_user_can_create_default_weekday_and_specific_date_goals(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        $this->withHeaders($headers)->postJson('/api/goals', [
            'goal_type' => 'default',
            'calorie_target' => 2000,
            'effective_from' => '2026-12-01',
        ])->assertCreated()->assertJsonPath('goal.goal_type', 'default');

        $this->withHeaders($headers)->postJson('/api/goals', [
            'goal_type' => 'weekday',
            'day_of_week' => 1,
            'calorie_target' => 1800,
            'effective_from' => '2026-12-01',
        ])->assertCreated()->assertJsonPath('goal.day_of_week', 1);

        $this->withHeaders($headers)->postJson('/api/goals', [
            'goal_type' => 'specific_date',
            'specific_date' => '2026-12-25',
            'calorie_target' => 2500,
            'effective_from' => '2026-12-01',
        ])->assertCreated()->assertJsonPath('goal.specific_date', '2026-12-25');

        $this->assertDatabaseCount('user_calorie_goals', 3);
    }

    public function test_goal_resolution_uses_specific_date_over_weekday_over_default(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        $user->calorieGoals()->create([
            'goal_type' => 'default',
            'calorie_target' => 2000,
            'effective_from' => '2026-12-01',
        ]);
        $user->calorieGoals()->create([
            'goal_type' => 'weekday',
            'day_of_week' => 5, // Friday
            'calorie_target' => 1800,
            'effective_from' => '2026-12-01',
        ]);
        $user->calorieGoals()->create([
            'goal_type' => 'specific_date',
            'specific_date' => '2026-12-04',
            'calorie_target' => 1500,
            'effective_from' => '2026-12-01',
        ]);

        // 2026-12-04 is Friday -> specific_date wins
        $this->withHeaders($headers)
            ->getJson('/api/goals/resolved?date=2026-12-04')
            ->assertOk()
            ->assertJsonPath('source_type', 'specific_date')
            ->assertJsonCount(1, 'goals')
            ->assertJsonPath('goals.0.calorie_target', 1500);

        // 2026-12-11 is Friday, no specific date -> weekday wins
        $this->withHeaders($headers)
            ->getJson('/api/goals/resolved?date=2026-12-11')
            ->assertOk()
            ->assertJsonPath('source_type', 'weekday')
            ->assertJsonPath('goals.0.calorie_target', 1800);

        // 2026-12-05 is Saturday -> default wins
        $this->withHeaders($headers)
            ->getJson('/api/goals/resolved?date=2026-12-05')
            ->assertOk()
            ->assertJsonPath('source_type', 'default')
            ->assertJsonPath('goals.0.calorie_target', 2000);
    }

    public function test_multiple_tiered_goals_can_exist_for_same_scope(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        foreach ([3000, 5000, 6000] as $target) {
            $this->withHeaders($headers)->postJson('/api/goals', [
                'goal_type' => 'default',
                'calorie_target' => $target,
                'effective_from' => '2026-12-01',
            ])->assertCreated();
        }

        $this->withHeaders($headers)
            ->getJson('/api/goals/resolved?date=2026-12-04')
            ->assertOk()
            ->assertJsonCount(3, 'goals')
            ->assertJsonPath('goals.0.calorie_target', 3000)
            ->assertJsonPath('goals.1.calorie_target', 5000)
            ->assertJsonPath('goals.2.calorie_target', 6000);
    }

    public function test_goal_validation(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        $this->withHeaders($headers)->postJson('/api/goals', [
            'goal_type' => 'weekday',
            'calorie_target' => 2000,
            'effective_from' => '2026-12-01',
        ])->assertUnprocessable()->assertJsonValidationErrors('day_of_week');

        $this->withHeaders($headers)->postJson('/api/goals', [
            'goal_type' => 'specific_date',
            'calorie_target' => 2000,
            'effective_from' => '2026-12-01',
        ])->assertUnprocessable()->assertJsonValidationErrors('specific_date');

        $this->withHeaders($headers)->postJson('/api/goals', [
            'goal_type' => 'default',
            'calorie_target' => 0,
            'effective_from' => '2026-12-01',
        ])->assertUnprocessable()->assertJsonValidationErrors('calorie_target');
    }

    public function test_updating_todays_goal_updates_existing_evaluation_row(): void
    {
        Carbon::setTestNow('2026-12-06 09:00:00');

        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        $goal = $user->calorieGoals()->create([
            'goal_type' => UserCalorieGoal::TYPE_DEFAULT,
            'calorie_target' => 1200,
            'effective_from' => '2026-12-01',
        ]);

        $summary = DailyActivitySummary::query()->create([
            'user_id' => $user->id,
            'activity_date' => '2026-12-06',
            'total_calories_burned' => 1250,
            'is_finalized' => false,
        ]);
        $summary->activityLogs()->create([
            'user_id' => $user->id,
            'activity_date' => '2026-12-06',
            'activity_type' => 'walking',
            'title' => 'Walk',
            'duration_minutes' => 60,
            'calories_burned' => 1250,
        ]);
        $evaluation = $summary->goalEvaluations()->create([
            'goal_rule_id' => $goal->id,
            'target_calories_snapshot' => 1200,
            'goal_source_type' => $goal->goal_type,
            'achieved' => true,
            'achieved_at' => now(),
        ]);

        $this->withHeaders($headers)->patchJson("/api/goals/{$goal->id}", [
            'calorie_target' => 1300,
        ])->assertOk()->assertJsonPath('goal.calorie_target', 1300);

        $this->assertDatabaseCount('daily_goal_evaluations', 1);
        $evaluation->refresh();
        $this->assertSame(1300, $evaluation->target_calories_snapshot);
        $this->assertFalse($evaluation->achieved);
        $this->assertNull($evaluation->achieved_at);

        $this->withHeaders($headers)->patchJson("/api/goals/{$goal->id}", [
            'calorie_target' => 1100,
        ])->assertOk()->assertJsonPath('goal.calorie_target', 1100);

        $this->assertDatabaseCount('daily_goal_evaluations', 1);
        $evaluation->refresh();
        $this->assertSame(1100, $evaluation->target_calories_snapshot);
        $this->assertTrue($evaluation->achieved);
        $this->assertNotNull($evaluation->achieved_at);
    }
}
