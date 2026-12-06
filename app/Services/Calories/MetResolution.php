<?php

declare(strict_types=1);

namespace App\Services\Calories;

/**
 * The tier chosen for one activity log, with the MET it contributes and the
 * metrics that were derivable from the request metadata.
 */
final readonly class MetResolution
{
    /**
     * @param  array<string, float>  $metrics
     */
    public function __construct(
        public IntensityTier $tier,
        public float $metValue,
        public string $basis,
        public array $metrics = [],
    ) {}
}
