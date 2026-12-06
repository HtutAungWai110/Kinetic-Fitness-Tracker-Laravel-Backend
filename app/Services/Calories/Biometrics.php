<?php

declare(strict_types=1);

namespace App\Services\Calories;

use App\Enums\BiologicalSex;

/**
 * The biometric inputs the calorie engine can use.
 *
 * Only `weightKg` is required for the default MET formula. Height, age, and sex
 * are optional and only feed the Mifflin-St Jeor BMR mode.
 */
final readonly class Biometrics
{
    /**
     * Midpoint of the male (+5) and female (-161) Mifflin-St Jeor offsets, used
     * when the profile has no biological sex so BMR mode stays deterministic.
     */
    private const NEUTRAL_BMR_OFFSET = -78.0;

    public function __construct(
        public ?float $weightKg = null,
        public ?float $heightCm = null,
        public ?int $age = null,
        public ?BiologicalSex $sex = null,
    ) {}

    public function hasWeight(): bool
    {
        return $this->weightKg !== null && $this->weightKg > 0;
    }

    /**
     * Mifflin-St Jeor basal metabolic rate in kcal/day, or null when the
     * required height and age are missing.
     */
    public function bmr(): ?float
    {
        $weight = $this->weightKg;
        $height = $this->heightCm;
        $age = $this->age;

        if ($weight === null || $weight <= 0 || $height === null || $height <= 0 || $age === null || $age < 0) {
            return null;
        }

        $offset = $this->sex?->bmrOffset() ?? self::NEUTRAL_BMR_OFFSET;

        return (10 * $weight) + (6.25 * $height) - (5 * $age) + $offset;
    }
}
