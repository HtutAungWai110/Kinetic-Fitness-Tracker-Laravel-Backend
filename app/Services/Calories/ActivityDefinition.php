<?php

declare(strict_types=1);

namespace App\Services\Calories;

use App\Enums\ActivityType;
use InvalidArgumentException;

/**
 * Immutable description of one supported activity: its tiers and metadata.
 */
final readonly class ActivityDefinition
{
    /**
     * @param  list<IntensityTier>  $tiers  Ordered lowest to highest intensity.
     * @param  list<MetadataField>  $metadata
     */
    public function __construct(
        public ActivityType $type,
        public string $label,
        public array $tiers,
        public array $metadata,
    ) {
        if ($tiers === []) {
            throw new InvalidArgumentException("Activity {$type->value} must define at least one intensity tier.");
        }
    }

    /**
     * The lowest tier, used when neither an intensity nor a matching metadata
     * threshold is available.
     */
    public function fallbackTier(): IntensityTier
    {
        return $this->tiers[0];
    }

    public function tier(string $key): ?IntensityTier
    {
        foreach ($this->tiers as $tier) {
            if ($tier->key === $key) {
                return $tier;
            }
        }

        return null;
    }

    /**
     * Resolve an explicit intensity: a tier key or the generic low/medium/high
     * alias used by clients that do not model the activity's own tiers.
     */
    public function tierForIntensity(string $intensity): ?IntensityTier
    {
        $normalized = strtolower(trim($intensity));

        $tier = $this->tier($normalized);
        if ($tier !== null) {
            return $tier;
        }

        $aliases = $this->aliases();

        return array_key_exists($normalized, $aliases)
            ? $this->tiers[$aliases[$normalized]]
            : null;
    }

    /**
     * @return array<string, int> alias => tier index
     */
    public function aliases(): array
    {
        $last = count($this->tiers) - 1;

        return [
            'low' => 0,
            'medium' => intdiv($last, 2),
            'high' => $last,
        ];
    }

    /**
     * @return list<string>
     */
    public function intensityKeys(): array
    {
        return array_merge(
            array_map(static fn (IntensityTier $tier): string => $tier->key, $this->tiers),
            array_keys($this->aliases()),
        );
    }

    public function metadataField(string $key): ?MetadataField
    {
        foreach ($this->metadata as $field) {
            if ($field->key === $key) {
                return $field;
            }
        }

        return null;
    }

    public function metMin(): float
    {
        return min(array_map(static fn (IntensityTier $tier): float => $tier->met, $this->tiers));
    }

    public function metMax(): float
    {
        return max(array_map(static fn (IntensityTier $tier): float => $tier->met, $this->tiers));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'label' => $this->label,
            'met_range' => ['min' => $this->metMin(), 'max' => $this->metMax()],
            'default_intensity' => $this->fallbackTier()->key,
            'intensity_aliases' => array_keys($this->aliases()),
            'tiers' => array_map(
                static fn (IntensityTier $tier): array => $tier->toArray(),
                $this->tiers,
            ),
            'metadata_schema' => array_map(
                static fn (MetadataField $field): array => $field->toArray(),
                $this->metadata,
            ),
        ];
    }
}
