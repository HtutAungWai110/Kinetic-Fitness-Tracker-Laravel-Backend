<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Analytics;

use App\Models\User;
use App\Models\UserCalorieGoal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DailyAnalyticsTest extends TestCase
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

    public function test_daily_analytics_returns_range_with_goals_and_activities(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        $user->calorieGoals()->create([
            'goal_type' => UserCalorieGoal::TYPE_DEFAULT,
            'calorie_target' => 500,
            'effective_from' => '2026-12-01',
        ]);

        $this->withHeaders($headers)->postJson('/api/activities', [
            'activity_date' => '2026-12-02',
            'activity_type' => 'running',
            'title' => 'Run',
            'duration_minutes' => 30,
            'calories_burned' => 600,
            'started_at' => '2026-12-02T07:00:00Z',
        ])->assertCreated();

        $response = $this->withHeaders($headers)
            ->getJson('/api/analytics/daily?start_date=2026-12-01&end_date=2026-12-03')
            ->assertOk()
            ->assertJsonPath('start_date', '2026-12-01')
            ->assertJsonPath('end_date', '2026-12-03')
            ->assertJsonCount(3, 'days');

        $days = $response->json('days');

        // 2026-12-01: no activity, but goal exists (resolved on-the-fly)
        $this->assertSame('2026-12-01', $days[0]['activity_date']);
        $this->assertSame(0, $days[0]['total_calories_burned']);
        $this->assertCount(1, $days[0]['goals']);
        $this->assertFalse($days[0]['goals'][0]['achieved']);
        $this->assertSame(500, $days[0]['goals'][0]['target_calories']);
        $this->assertSame([], $days[0]['activities']);

        // 2026-12-02: activity logged, goal achieved
        $this->assertSame('2026-12-02', $days[1]['activity_date']);
        $this->assertSame(600, $days[1]['total_calories_burned']);
        $this->assertTrue($days[1]['goals'][0]['achieved']);
        $this->assertCount(1, $days[1]['activities']);
        $this->assertSame('running', $days[1]['activities'][0]['activity_type']);

        // 2026-12-03: no activity
        $this->assertSame('2026-12-03', $days[2]['activity_date']);
        $this->assertSame(0, $days[2]['total_calories_burned']);
    }

    public function test_daily_analytics_validates_range(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        $this->withHeaders($headers)
            ->getJson('/api/analytics/daily?start_date=2026-12-03&end_date=2026-12-01')
            ->assertUnprocessable();

        $this->withHeaders($headers)
            ->getJson('/api/analytics/daily')
            ->assertUnprocessable();
    }
}
