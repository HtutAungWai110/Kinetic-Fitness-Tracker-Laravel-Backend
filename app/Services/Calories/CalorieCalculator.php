<?php

declare(strict_types=1);

namespace App\Services\Calories;

/**
 * Deterministic calorie calculator.
 *
 * Default formula:
 *
 *   calories_burned = round(met_value * weight_kg * duration_minutes / 60)
 *
 * Optional BMR mode (config `calories.bmr_mode`, env `CALORIE_BMR_MODE`)
 * replaces `weight_kg` with the Mifflin-St Jeor BMR per hour (bmr / 24), which
 * expresses the same MET multiple against the user's resting rate instead of
 * an assumed 1 kcal/kg/h.
 *
 * Client-supplied calories are authoritative unless `recalculate` is set; the
 * MET value is still resolved and snapshotted when possible.
 */
final class CalorieCalculator
{
    private readonly MetResolver $resolver;

    private readonly bool $bmrMode;

    private readonly float $metMin;

    private readonly float $metMax;

    public function __construct(
        ?MetResolver $resolver = null,
        ?bool $bmrMode = null,
        ?float $metMin = null,
        ?float $metMax = null,
    ) {
        $this->resolver = $resolver ?? new MetResolver;
        $this->bmrMode = $bmrMode ?? (bool) config('calories.bmr_mode', false);
        $this->metMin = $metMin ?? (float) config('calories.met_min', 1.0);
        $this->metMax = $metMax ?? (float) config('calories.met_max', 20.0);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function calculate(
        ActivityDefinition $definition,
        Biometrics $biometrics,
        int $durationMinutes,
        ?string $intensity = null,
        array $metadata = [],
        ?int $authoritativeCalories = null,
        bool $recalculate = false,
        ?bool $bmrMode = null,
    ): CalorieResult {
        $resolution = $this->resolver->resolve($definition, $intensity, $metadata, $durationMinutes);
        $met = $this->clampMet($resolution->metValue);

        if ($authoritativeCalories !== null && ! $recalculate) {
            return new CalorieResult(
                metValue: $met,
                caloriesBurned: max(0, $authoritativeCalories),
                intensity: $resolution->tier->key,
                intensityLabel: $resolution->tier->label,
                metBasis: $resolution->basis,
                calorieSource: 'client',
                formula: null,
            );
        }

        [$calories, $formula] = $this->computeCalories(
            met: $met,
            biometrics: $biometrics,
            durationMinutes: $durationMinutes,
            bmrMode: $bmrMode ?? $this->bmrMode,
        );

        return new CalorieResult(
            metValue: $met,
            caloriesBurned: $calories,
            intensity: $resolution->tier->key,
            intensityLabel: $resolution->tier->label,
            metBasis: $resolution->basis,
            calorieSource: 'computed',
            formula: $formula,
        );
    }

    /**
     * @return array{0: int, 1: string} calories, formula
     */
    private function computeCalories(
        float $met,
        Biometrics $biometrics,
        int $durationMinutes,
        bool $bmrMode,
    ): array {
        if (! $biometrics->hasWeight()) {
            throw new MissingWeightException;
        }

        $hours = max(0, $durationMinutes) / 60;
        $perHour = (float) $biometrics->weightKg;
        $formula = 'met_weight';

        if ($bmrMode) {
            $bmr = $biometrics->bmr();

            if ($bmr !== null && $bmr > 0) {
                $perHour = $bmr / 24;
                $formula = 'met_bmr';
            }
        }

        return [(int) round($met * $perHour * $hours), $formula];
    }

    private function clampMet(float $met): float
    {
        return round(min(max($met, $this->metMin), $this->metMax), 2);
    }
}
