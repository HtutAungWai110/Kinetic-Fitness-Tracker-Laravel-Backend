<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Activity;

use App\Http\Controllers\Controller;
use App\Services\Calories\ActivityCatalog;
use Illuminate\Http\JsonResponse;

/**
 * Returns the supported activities, tiers, MET values, and metadata schemas so
 * the Android client can build activity forms without hardcoding the catalog.
 */
final class ActivityCatalogController extends Controller
{
    public function __construct(private readonly ActivityCatalog $catalog) {}

    public function __invoke(): JsonResponse
    {
        return response()->json([
            'activities' => $this->catalog->toArray(),
            'defaults' => [
                'formula' => 'calories_burned = round(met_value * weight_kg * duration_minutes / 60)',
                'bmr_mode' => (bool) config('calories.bmr_mode', false),
                'met_range' => [
                    'min' => (float) config('calories.met_min', 1.0),
                    'max' => (float) config('calories.met_max', 20.0),
                ],
                'intensity_aliases' => ['low', 'medium', 'high'],
                'calories_burned_override' => 'Send calories_burned to make a device/watch value authoritative, or recalculate=true to force a server value.',
            ],
        ]);
    }
}
