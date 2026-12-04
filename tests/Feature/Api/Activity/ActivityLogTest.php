<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Activity;

use App\Models\DailyActivitySummary;
use App\Models\User;
use App\Models\UserCalorieGoal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class ActivityLogTest extends TestCase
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

    public function test_logging_activity_creates_summary_seeds_evaluations_and_recomputes_total(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        $user->calorieGoals()->create([
            'goal_type' => UserCalorieGoal::TYPE_DEFAULT,
            'calorie_target' => 500,
            'effective_from' => '2026-12-01',
        ]);

        $this->withHeaders($headers)->postJson('/api/activities', [
            'activity_date' => '2026-12-04',
            'activity_type' => 'running',
            'title' => 'Morning run',
            'duration_minutes' => 30,
            'calories_burned' => 300,
            'started_at' => '2026-12-04T07:00:00Z',
        ])->assertCreated()->assertJsonPath('activity.calories_burned', 300);

        $summary = DailyActivitySummary::query()->where('user_id', $user->id)->whereDate('activity_date', '2026-12-04')->firstOrFail();
        $this->assertSame(300, $summary->total_calories_burned);
        $this->assertCount(1, $summary->goalEvaluations);
        $this->assertFalse($summary->goalEvaluations->first()->achieved);

        $this->withHeaders($headers)->postJson('/api/activities', [
            'activity_date' => '2026-12-04',
            'activity_type' => 'cycling',
            'title' => 'Evening ride',
            'duration_minutes' => 20,
            'calories_burned' => 250,
        ])->assertCreated();

        $summary->refresh();
        $this->assertSame(550, $summary->total_calories_burned);
        $this->assertTrue($summary->goalEvaluations()->first()->achieved);
        $this->assertNotNull($summary->goalEvaluations()->first()->achieved_at);
    }

    public function test_goal_change_is_isolated_to_future_days_not_historical_snapshots(): void
    {
        Carbon::setTestNow('2026-12-03 12:00:00');

        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        // Yesterday's goal was 3000.
        $goal = $user->calorieGoals()->create([
            'goal_type' => UserCalorieGoal::TYPE_DEFAULT,
            'calorie_target' => 3000,
            'effective_from' => '2026-12-01',
        ]);

        // Log activity yesterday that hits 3000.
        $this->withHeaders($headers)->postJson('/api/activities', [
            'activity_date' => '2026-12-03',
            'activity_type' => 'running',
            'title' => 'Long run',
            'duration_minutes' => 120,
            'calories_burned' => 3000,
        ])->assertCreated();

        $yesterday = DailyActivitySummary::query()
            ->where('user_id', $user->id)
            ->whereDate('activity_date', '2026-12-03')
            ->firstOrFail();

        $this->assertSame(3000, $yesterday->total_calories_burned);
        $this->assertTrue($yesterday->goalEvaluations()->first()->achieved);
        $this->assertSame(3000, $yesterday->goalEvaluations()->first()->target_calories_snapshot);

        // "Raise" goal to 5000 for today onward (preserve history by ending old rule).
        Carbon::setTestNow('2026-12-04 08:00:00');
        $goal->update(['effective_to' => '2026-12-03']);
        $user->calorieGoals()->create([
            'goal_type' => UserCalorieGoal::TYPE_DEFAULT,
            'calorie_target' => 5000,
            'effective_from' => '2026-12-04',
        ]);

        // Log activity today - only 3000 burned.
        $this->withHeaders($headers)->postJson('/api/activities', [
            'activity_date' => '2026-12-04',
            'activity_type' => 'running',
            'title' => 'Run',
            'duration_minutes' => 120,
            'calories_burned' => 3000,
        ])->assertCreated();

        $today = DailyActivitySummary::query()
            ->where('user_id', $user->id)
            ->whereDate('activity_date', '2026-12-04')
            ->firstOrFail();

        // Today uses new 5000 snapshot and is not achieved.
        $this->assertSame(3000, $today->total_calories_burned);
        $this->assertSame(5000, $today->goalEvaluations()->first()->target_calories_snapshot);
        $this->assertFalse($today->goalEvaluations()->first()->achieved);

        // Yesterday remains unchanged.
        $yesterday->refresh();
        $yesterdayEval = $yesterday->goalEvaluations()->first();
        $this->assertSame(3000, $yesterday->total_calories_burned);
        $this->assertSame(3000, $yesterdayEval->target_calories_snapshot);
        $this->assertTrue($yesterdayEval->achieved);
    }

    public function test_multi_goal_evaluation_and_achieved_at_updates_when_activities_change(): void
    {
        Carbon::setTestNow('2026-12-04 08:00:00');

        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        foreach ([3000, 5000, 6000] as $target) {
            $user->calorieGoals()->create([
                'goal_type' => UserCalorieGoal::TYPE_DEFAULT,
                'calorie_target' => $target,
                'effective_from' => '2026-12-01',
            ]);
        }

        $r1 = $this->withHeaders($headers)->postJson('/api/activities', [
            'activity_date' => '2026-12-04',
            'activity_type' => 'running',
            'title' => 'Run 1',
            'duration_minutes' => 60,
            'calories_burned' => 3200,
        ])->assertCreated();
        $log1Id = $r1->json('activity.id');

        $summary = DailyActivitySummary::query()->where('user_id', $user->id)->whereDate('activity_date', '2026-12-04')->firstOrFail();
        $evals = $summary->goalEvaluations()->orderBy('target_calories_snapshot')->get();
        $this->assertCount(3, $evals);
        $this->assertTrue($evals[0]->achieved);  // 3000
        $this->assertFalse($evals[1]->achieved); // 5000
        $this->assertFalse($evals[2]->achieved); // 6000
        $this->assertNotNull($evals[0]->achieved_at);
        $this->assertNull($evals[1]->achieved_at);

        $firstAchievedAt = $evals[0]->achieved_at->toISOString();

        // Add more activity to cross 5000.
        Carbon::setTestNow('2026-12-04 09:00:00');
        $r2 = $this->withHeaders($headers)->postJson('/api/activities', [
            'activity_date' => '2026-12-04',
            'activity_type' => 'cycling',
            'title' => 'Ride',
            'duration_minutes' => 60,
            'calories_burned' => 2000,
        ])->assertCreated();
        $log2Id = $r2->json('activity.id');

        $evals = $summary->fresh()->goalEvaluations()->orderBy('target_calories_snapshot')->get();
        $this->assertTrue($evals[0]->achieved);
        $this->assertTrue($evals[1]->achieved);
        $this->assertFalse($evals[2]->achieved);
        $this->assertSame($firstAchievedAt, $evals[0]->achieved_at->toISOString()); // preserved
        $this->assertNotNull($evals[1]->achieved_at);

        // Delete the second activity -> drops below 5000.
        $this->withHeaders($headers)->deleteJson("/api/activities/{$log2Id}")->assertOk();

        $evals = $summary->fresh()->goalEvaluations()->orderBy('target_calories_snapshot')->get();
        $this->assertTrue($evals[0]->achieved);
        $this->assertFalse($evals[1]->achieved); // reset
        $this->assertNull($evals[1]->achieved_at);
        $this->assertFalse($evals[2]->achieved);

        // Delete first activity too -> drops below 3000.
        $this->withHeaders($headers)->deleteJson("/api/activities/{$log1Id}")->assertOk();
        $evals = $summary->fresh()->goalEvaluations()->orderBy('target_calories_snapshot')->get();
        $this->assertFalse($evals[0]->achieved);
        $this->assertNull($evals[0]->achieved_at);
        $this->assertSame(0, $summary->fresh()->total_calories_burned);
    }

    public function test_patch_activity_recomputes_totals(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        $user->calorieGoals()->create([
            'goal_type' => UserCalorieGoal::TYPE_DEFAULT,
            'calorie_target' => 500,
            'effective_from' => '2026-12-01',
        ]);

        $r = $this->withHeaders($headers)->postJson('/api/activities', [
            'activity_date' => '2026-12-04',
            'activity_type' => 'running',
            'title' => 'Run',
            'duration_minutes' => 30,
            'calories_burned' => 100,
        ])->assertCreated();

        $id = $r->json('activity.id');
        $this->withHeaders($headers)->patchJson("/api/activities/{$id}", [
            'calories_burned' => 600,
        ])->assertOk()->assertJsonPath('activity.calories_burned', 600);

        $summary = DailyActivitySummary::query()->firstOrFail();
        $this->assertSame(600, $summary->total_calories_burned);
        $this->assertTrue($summary->goalEvaluations()->first()->achieved);
    }

    public function test_user_cannot_modify_another_users_activity(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $log = $this->withHeaders($this->authHeaders($owner))->postJson('/api/activities', [
            'activity_date' => '2026-12-04',
            'activity_type' => 'running',
            'title' => 'Run',
            'duration_minutes' => 30,
            'calories_burned' => 100,
        ])->json('activity.id');

        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->authHeaders($intruder))
            ->patchJson("/api/activities/{$log}", ['calories_burned' => 999])
            ->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->authHeaders($intruder))
            ->deleteJson("/api/activities/{$log}")
            ->assertNotFound();

        $this->assertDatabaseHas('activity_logs', ['id' => $log, 'calories_burned' => 100]);
    }
}
