<?php

declare(strict_types=1);

namespace App\Services\Calories;

/**
 * The outcome of one calorie calculation, ready to snapshot on an activity log.
 */
final readonly class CalorieResult
{
    /**
     * @param  string  $metBasis  `intensity`, `metadata`, or `default` — how the tier was chosen.
     * @param  string  $calorieSource  `computed` or `client` — who supplied the calorie figure.
     * @param  string|null  $formula  `met_weight`, `met_bmr`, or null when client calories were used.
     */
    public function __construct(
        public float $metValue,
        public int $caloriesBurned,
        public string $intensity,
        public string $intensityLabel,
        public string $metBasis,
        public string $calorieSource,
        public ?string $formula,
    ) {}
}
