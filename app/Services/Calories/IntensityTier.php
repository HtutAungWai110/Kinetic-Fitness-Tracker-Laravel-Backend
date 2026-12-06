<?php

declare(strict_types=1);

namespace App\Services\Calories;

/**
 * One intensity tier of an activity, with the MET value it contributes.
 *
 * `conditions` is a list of alternative threshold sets. A tier matches when any
 * one set matches, and a set matches when every `metric => minimum` pair is
 * present in the derived metrics and meets its minimum. Tiers without
 * conditions are fallbacks and never match automatically.
 */
final readonly class IntensityTier
{
    /**
     * @param  list<array<string, float>>  $conditions
     */
    public function __construct(
        public string $key,
        public string $label,
        public float $met,
        public array $conditions = [],
    ) {}

    /**
     * @param  array<string, float>  $metrics
     */
    public function matches(array $metrics): bool
    {
        if ($this->conditions === []) {
            return false;
        }

        foreach ($this->conditions as $condition) {
            $matched = true;

            foreach ($condition as $metric => $minimum) {
                if (! array_key_exists($metric, $metrics) || $metrics[$metric] < $minimum) {
                    $matched = false;

                    break;
                }
            }

            if ($matched) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'met' => $this->met,
            'conditions' => $this->conditions,
        ];
    }
}
