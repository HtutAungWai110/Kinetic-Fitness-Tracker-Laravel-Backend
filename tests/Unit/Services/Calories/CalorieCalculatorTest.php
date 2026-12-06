<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Calories;

use App\Enums\ActivityType;
use App\Services\Calories\ActivityCatalog;
use App\Services\Calories\Biometrics;
use App\Services\Calories\CalorieCalculator;
use App\Services\Calories\MissingWeightException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CalorieCalculatorTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2: int, 3: float, 4: array<string, mixed>}>
     */
    public static function tierCases(): array
    {
        return [
            'walking low' => ['walking', 'low', 60, 2.8, []],
            'walking medium' => ['walking', 'medium', 60, 3.5, []],
            'walking high' => ['walking', 'high', 60, 5.0, []],
            'running low' => ['running', 'low', 60, 7.0, []],
            'running medium' => ['running', 'medium', 60, 9.0, []],
            'running high' => ['running', 'high', 60, 14.5, []],
            'cycling low' => ['cycling', 'low', 60, 4.0, []],
            'cycling medium' => ['cycling', 'medium', 60, 6.8, []],
            'cycling high' => ['cycling', 'high', 60, 12.0, []],
            'swimming low' => ['swimming', 'low', 60, 5.8, []],
            'swimming medium' => ['swimming', 'medium', 60, 7.0, []],
            'swimming high' => ['swimming', 'high', 60, 10.0, []],
            'strength_training low' => ['strength_training', 'low', 60, 3.5, []],
            'strength_training medium' => ['strength_training', 'medium', 60, 5.0, []],
            'strength_training high' => ['strength_training', 'high', 60, 6.0, []],
            'hiit low' => ['hiit', 'low', 60, 8.0, []],
            'hiit medium' => ['hiit', 'medium', 60, 9.5, []],
            'hiit high' => ['hiit', 'high', 60, 12.0, []],
            'jump_rope low' => ['jump_rope', 'low', 60, 8.8, []],
            'jump_rope medium' => ['jump_rope', 'medium', 60, 11.8, []],
            'jump_rope high' => ['jump_rope', 'high', 60, 12.3, []],
            'rowing low' => ['rowing', 'low', 60, 4.8, []],
            'rowing medium' => ['rowing', 'medium', 60, 7.0, []],
            'rowing high' => ['rowing', 'high', 60, 12.0, []],
            'elliptical low' => ['elliptical', 'low', 60, 5.0, []],
            'elliptical medium' => ['elliptical', 'medium', 60, 7.0, []],
            'elliptical high' => ['elliptical', 'high', 60, 9.0, []],
            'yoga low' => ['yoga', 'low', 60, 2.5, []],
            'yoga medium' => ['yoga', 'medium', 60, 3.0, []],
            'yoga high' => ['yoga', 'high', 60, 4.0, []],
        ];
    }

    #[DataProvider('tierCases')]
    public function test_all_ten_activities_resolve_low_medium_high(
        string $type,
        string $intensity,
        int $durationMinutes,
        float $expectedMet,
        array $metadata,
    ): void {
        $catalog = new ActivityCatalog;
        $calculator = new CalorieCalculator(bmrMode: false, metMin: 1.0, metMax: 20.0);
        $definition = $catalog->definition(ActivityType::from($type));

        $result = $calculator->calculate(
            definition: $definition,
            biometrics: new Biometrics(weightKg: 70.0),
            durationMinutes: $durationMinutes,
            intensity: $intensity,
            metadata: $metadata,
        );

        $this->assertSame($expectedMet, $result->metValue);
        $this->assertSame((int) round($expectedMet * 70 * ($durationMinutes / 60)), $result->caloriesBurned);
        $this->assertSame('computed', $result->calorieSource);
        $this->assertSame('met_weight', $result->formula);
    }

    public function test_running_speed_is_derived_from_distance_and_duration(): void
    {
        $catalog = new ActivityCatalog;
        $calculator = new CalorieCalculator(bmrMode: false);

        // 10 km in 60 min => 10 km/h => steady tier (9.0)
        $result = $calculator->calculate(
            definition: $catalog->definition(ActivityType::Running),
            biometrics: new Biometrics(weightKg: 80.0),
            durationMinutes: 60,
            intensity: null,
            metadata: ['distance_km' => 10.0],
        );

        $this->assertSame('metadata', $result->metBasis);
        $this->assertSame(9.0, $result->metValue);
        $this->assertSame((int) round(9.0 * 80.0 * 1.0), $result->caloriesBurned);
    }

    public function test_running_pace_derives_speed_when_speed_is_omitted(): void
    {
        $catalog = new ActivityCatalog;
        $calculator = new CalorieCalculator(bmrMode: false);

        // 4:00 min/km => 15 km/h => fast sprint tier (14.5)
        $result = $calculator->calculate(
            definition: $catalog->definition(ActivityType::Running),
            biometrics: new Biometrics(weightKg: 70.0),
            durationMinutes: 30,
            intensity: null,
            metadata: ['avg_pace_min_km' => 4.0],
        );

        $this->assertSame(14.5, $result->metValue);
        $this->assertSame((int) round(14.5 * 70.0 * 0.5), $result->caloriesBurned);
    }

    public function test_explicit_client_calories_remain_authoritative_but_met_is_recorded(): void
    {
        $catalog = new ActivityCatalog;
        $calculator = new CalorieCalculator(bmrMode: false);

        $result = $calculator->calculate(
            definition: $catalog->definition(ActivityType::Cycling),
            biometrics: new Biometrics(weightKg: 70.0),
            durationMinutes: 45,
            intensity: 'moderate',
            metadata: [],
            authoritativeCalories: 999,
            recalculate: false,
        );

        $this->assertSame(999, $result->caloriesBurned);
        $this->assertSame('client', $result->calorieSource);
        $this->assertSame(6.8, $result->metValue);
        $this->assertNull($result->formula);
    }

    public function test_recalculate_overrides_client_calories(): void
    {
        $catalog = new ActivityCatalog;
        $calculator = new CalorieCalculator(bmrMode: false);

        $result = $calculator->calculate(
            definition: $catalog->definition(ActivityType::Cycling),
            biometrics: new Biometrics(weightKg: 70.0),
            durationMinutes: 45,
            intensity: 'moderate',
            metadata: [],
            authoritativeCalories: 999,
            recalculate: true,
        );

        $this->assertSame((int) round(6.8 * 70.0 * 0.75), $result->caloriesBurned);
        $this->assertSame('computed', $result->calorieSource);
    }

    public function test_computation_requires_weight(): void
    {
        $catalog = new ActivityCatalog;
        $calculator = new CalorieCalculator(bmrMode: false);

        $this->expectException(MissingWeightException::class);

        $calculator->calculate(
            definition: $catalog->definition(ActivityType::Walking),
            biometrics: new Biometrics(weightKg: null),
            durationMinutes: 30,
            intensity: 'low',
        );
    }

    public function test_met_is_clamped_to_safe_range(): void
    {
        $catalog = new ActivityCatalog;
        $calculator = new CalorieCalculator(bmrMode: false, metMin: 1.0, metMax: 10.0);

        $result = $calculator->calculate(
            definition: $catalog->definition(ActivityType::Running),
            biometrics: new Biometrics(weightKg: 70.0),
            durationMinutes: 60,
            intensity: 'fast_sprint', // 14.5, should clamp to 10.0
        );

        $this->assertSame(10.0, $result->metValue);
        $this->assertSame((int) round(10.0 * 70.0 * 1.0), $result->caloriesBurned);
    }
}
