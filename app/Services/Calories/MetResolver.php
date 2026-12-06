<?php

declare(strict_types=1);

namespace App\Services\Calories;

/**
 * Derives comparable metrics from free-form activity metadata and resolves the
 * MET tier for an activity.
 *
 * Speed precedence: explicit `avg_speed_kmh`, then `avg_pace_min_km`, then
 * `distance_km` / `distance_m` divided by the duration. Skips per minute fall
 * back to `jumps_count / duration`. Ranks translate string metadata (stroke,
 * yoga style, strength effort) into numeric thresholds the tiers can match.
 */
final class MetResolver
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function resolve(
        ActivityDefinition $definition,
        ?string $intensity,
        array $metadata,
        int $durationMinutes,
    ): MetResolution {
        $metrics = $this->metrics($metadata, $durationMinutes);

        $requested = $intensity;
        if ($requested === null || trim($requested) === '') {
            $requested = is_string($metadata['intensity'] ?? null) ? $metadata['intensity'] : null;
        }

        if ($requested !== null && trim($requested) !== '') {
            $tier = $definition->tierForIntensity($requested);
            if ($tier !== null) {
                return new MetResolution($tier, $tier->met, 'intensity', $metrics);
            }
        }

        // Highest tier first, so the strongest satisfied threshold wins.
        foreach (array_reverse($definition->tiers) as $tier) {
            if ($tier->matches($metrics)) {
                return new MetResolution($tier, $tier->met, 'metadata', $metrics);
            }
        }

        $fallback = $definition->fallbackTier();

        return new MetResolution($fallback, $fallback->met, 'default', $metrics);
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, float>
     */
    private function metrics(array $metadata, int $durationMinutes): array
    {
        $metrics = [];
        $duration = max(0, $durationMinutes);

        $speed = $this->number($metadata, 'avg_speed_kmh');
        if ($speed === null) {
            $pace = $this->number($metadata, 'avg_pace_min_km');
            if ($pace !== null && $pace > 0) {
                $speed = 60 / $pace;
            }
        }
        if ($speed === null && $duration > 0) {
            $distanceKm = $this->number($metadata, 'distance_km');
            if ($distanceKm !== null && $distanceKm > 0) {
                $speed = $distanceKm / ($duration / 60);
            }
        }
        if ($speed === null && $duration > 0) {
            $distanceM = $this->number($metadata, 'distance_m');
            if ($distanceM !== null && $distanceM > 0) {
                $speed = ($distanceM / 1000) / ($duration / 60);
            }
        }
        if ($speed !== null && $speed > 0) {
            $metrics['speed_kmh'] = $speed;
            $metrics['pace_min_per_km'] = 60 / $speed;
        }

        $this->put($metrics, 'watts', $metadata, 'avg_watts');
        $this->put($metrics, 'incline_pct', $metadata, 'incline_pct');
        $this->put($metrics, 'elevation_gain_m', $metadata, 'elevation_gain_m');
        $this->put($metrics, 'steps_per_min', $metadata, 'steps_per_min');
        $this->put($metrics, 'resistance_level', $metadata, 'resistance_level');
        $this->put($metrics, 'floors_climbed', $metadata, 'floors_climbed');
        $this->put($metrics, 'volume_kg', $metadata, 'total_volume_kg');
        $this->put($metrics, 'rounds', $metadata, 'rounds');
        $this->put($metrics, 'sets', $metadata, 'total_sets');
        $this->put($metrics, 'strokes_per_min', $metadata, 'strokes_per_min');
        $this->put($metrics, 'laps', $metadata, 'laps');

        $skips = $this->number($metadata, 'skips_per_min');
        if ($skips === null && $duration > 0) {
            $jumps = $this->number($metadata, 'jumps_count');
            if ($jumps !== null && $jumps > 0) {
                $skips = $jumps / $duration;
            }
        }
        if ($skips !== null) {
            $metrics['skips_per_min'] = $skips;
        }

        $work = $this->number($metadata, 'work_seconds');
        $rest = $this->number($metadata, 'rest_seconds');
        if ($work !== null) {
            $total = $work + ($rest ?? 0);
            if ($total > 0) {
                $metrics['work_ratio'] = $work / $total;
            }
        }

        $strokeRank = match (strtolower((string) ($metadata['stroke_type'] ?? ''))) {
            'butterfly' => 4.0,
            'freestyle' => 3.0,
            'backstroke' => 2.5,
            'breaststroke' => 2.0,
            'mixed' => 1.5,
            default => null,
        };
        if ($strokeRank !== null) {
            $metrics['stroke_rank'] = $strokeRank;
        }

        $styleRank = match (strtolower((string) ($metadata['style'] ?? ''))) {
            'vinyasa', 'power', 'ashtanga' => 3.0,
            'pilates' => 2.0,
            'hatha', 'restorative', 'yin' => 1.0,
            default => null,
        };
        if ($styleRank !== null) {
            $metrics['style_rank'] = $styleRank;
        }

        $effortRank = match (strtolower((string) ($metadata['intensity'] ?? ''))) {
            'vigorous' => 3.0,
            'moderate' => 2.0,
            'light' => 1.0,
            default => null,
        };
        if ($effortRank !== null) {
            $metrics['effort_rank'] = $effortRank;
        }

        return $metrics;
    }

    /**
     * @param  array<string, float>  $metrics
     * @param  array<string, mixed>  $metadata
     */
    private function put(array &$metrics, string $metric, array $metadata, string $key): void
    {
        $value = $this->number($metadata, $key);

        if ($value !== null) {
            $metrics[$metric] = $value;
        }
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function number(array $metadata, string $key): ?float
    {
        $value = $metadata[$key] ?? null;

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        return is_numeric($value) ? (float) $value : null;
    }
}
