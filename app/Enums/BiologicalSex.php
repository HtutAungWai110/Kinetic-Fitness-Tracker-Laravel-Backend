<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Biological sex as used by the Mifflin-St Jeor BMR equation.
 *
 * The profile column is nullable: the MET-based formula does not need it and
 * only the optional BMR-adjusted calorie mode uses it.
 */
enum BiologicalSex: string
{
    case Male = 'male';
    case Female = 'female';

    /**
     * The constant added to the Mifflin-St Jeor equation for this sex.
     */
    public function bmrOffset(): float
    {
        return match ($this) {
            self::Male => 5.0,
            self::Female => -161.0,
        };
    }
}
