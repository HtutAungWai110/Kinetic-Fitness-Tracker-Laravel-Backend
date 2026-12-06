<?php

declare(strict_types=1);

namespace App\Services\Calories;

use App\Models\User;

/**
 * Maps a user's stored profile onto the engine's {@see Biometrics} value object.
 *
 * Height is normalised to centimetres (the profile allows `cm` or `in`) and age
 * is derived from `date_of_birth`, so a saved birth date never goes stale.
 */
final class UserBiometricsProvider
{
    public function forUser(User $user): Biometrics
    {
        $profile = $user->profile;

        if ($profile === null) {
            return new Biometrics;
        }

        $heightCm = $profile->height === null
            ? null
            : ($profile->height_unit === 'in' ? $profile->height * 2.54 : $profile->height);

        return new Biometrics(
            weightKg: $profile->weight === null ? null : (float) $profile->weight,
            heightCm: $heightCm === null ? null : (float) $heightCm,
            age: $profile->date_of_birth?->age,
            sex: $profile->biological_sex,
        );
    }
}
