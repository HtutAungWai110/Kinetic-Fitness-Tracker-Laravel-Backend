<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | BMR-adjusted calories
    |--------------------------------------------------------------------------
    |
    | When enabled, the calculator replaces the default 1 kcal/kg/hour MET
    | assumption with the Mifflin-St Jeor basal metabolic rate (bmr / 24).
    | Height, age, and biological sex come from the user profile; the mode
    | silently falls back to the weight formula when they are unavailable.
    |
    */

    'bmr_mode' => (bool) env('CALORIE_BMR_MODE', false),

    /*
    |--------------------------------------------------------------------------
    | MET clamp
    |--------------------------------------------------------------------------
    |
    | Resolved MET values are clamped into this range before the calorie
    | formula runs, so bad metadata can never produce a negative or absurd
    | calorie figure.
    |
    */

    'met_min' => (float) env('CALORIE_MET_MIN', 1.0),

    'met_max' => (float) env('CALORIE_MET_MAX', 20.0),

];
