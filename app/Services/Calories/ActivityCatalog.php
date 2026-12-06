<?php

declare(strict_types=1);

namespace App\Services\Calories;

use App\Enums\ActivityType;
use InvalidArgumentException;

/**
 * Central, immutable activity catalog: ten activities, their intensity tiers,
 * MET values, and the metadata keys clients may send.
 *
 * Every tier is ordered lowest to highest. Thresholds are applied against
 * metrics derived by {@see MetResolver} (speed, pace, watts, work ratio, ...),
 * so edits to the catalog are the only place MET behaviour changes.
 */
final class ActivityCatalog
{
    /** @var array<string, ActivityDefinition> */
    private array $definitions;

    public function __construct()
    {
        $this->definitions = $this->build();
    }

    public function definition(ActivityType $type): ActivityDefinition
    {
        return $this->definitions[$type->value]
            ?? throw new InvalidArgumentException("No activity definition registered for {$type->value}.");
    }

    /**
     * @return list<ActivityDefinition>
     */
    public function all(): array
    {
        return array_values($this->definitions);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function toArray(): array
    {
        return array_map(
            static fn (ActivityDefinition $definition): array => $definition->toArray(),
            $this->all(),
        );
    }

    /**
     * @return array<string, ActivityDefinition>
     */
    private function build(): array
    {
        $definitions = [];

        $definitions[ActivityType::Walking->value] = new ActivityDefinition(
            type: ActivityType::Walking,
            label: 'Walking',
            tiers: [
                new IntensityTier('casual', 'Casual', 2.8),
                new IntensityTier('moderate', 'Moderate', 3.5, [['speed_kmh' => 4.0]]),
                new IntensityTier('brisk', 'Brisk', 4.3, [['speed_kmh' => 5.5]]),
                new IntensityTier('very_brisk_uphill', 'Very brisk / uphill', 5.0, [
                    ['speed_kmh' => 6.5],
                    ['incline_pct' => 1.0],
                ]),
            ],
            metadata: [
                MetadataField::number('distance_km', 'Distance', 'km', 0, 500),
                MetadataField::number('avg_speed_kmh', 'Average speed', 'km/h', 0, 30),
                MetadataField::number('incline_pct', 'Incline', '%', 0, 50),
                MetadataField::integer('steps', 'Steps', 'steps', 0, 200000),
                MetadataField::number('steps_per_min', 'Steps per minute', 'steps/min', 0, 300),
            ],
        );

        $definitions[ActivityType::Running->value] = new ActivityDefinition(
            type: ActivityType::Running,
            label: 'Running',
            tiers: [
                new IntensityTier('jogging', 'Jogging', 7.0),
                new IntensityTier('steady', 'Steady', 9.0, [['speed_kmh' => 8.5]]),
                new IntensityTier('tempo', 'Tempo', 11.0, [['speed_kmh' => 10.5]]),
                new IntensityTier('fast_sprint', 'Fast / sprint', 14.5, [['speed_kmh' => 14.0]]),
            ],
            metadata: [
                MetadataField::number('distance_km', 'Distance', 'km', 0, 500),
                MetadataField::number('avg_speed_kmh', 'Average speed', 'km/h', 0, 45),
                MetadataField::number('avg_pace_min_km', 'Average pace', 'min/km', 0, 60),
                MetadataField::number('elevation_gain_m', 'Elevation gain', 'm', 0, 10000),
            ],
        );

        $definitions[ActivityType::Cycling->value] = new ActivityDefinition(
            type: ActivityType::Cycling,
            label: 'Cycling',
            tiers: [
                new IntensityTier('leisure', 'Leisure', 4.0),
                new IntensityTier('moderate', 'Moderate', 6.8, [
                    ['speed_kmh' => 16.0],
                    ['watts' => 150.0],
                ]),
                new IntensityTier('vigorous', 'Vigorous', 10.0, [
                    ['speed_kmh' => 22.0],
                    ['watts' => 200.0],
                ]),
                new IntensityTier('racing_high_output', 'Racing / high output', 12.0, [
                    ['speed_kmh' => 25.1],
                    ['watts' => 250.0],
                ]),
            ],
            metadata: [
                MetadataField::number('distance_km', 'Distance', 'km', 0, 1000),
                MetadataField::number('avg_speed_kmh', 'Average speed', 'km/h', 0, 120),
                MetadataField::boolean('is_indoor', 'Indoor trainer'),
                MetadataField::number('avg_watts', 'Average power', 'W', 0, 2000),
            ],
        );

        $definitions[ActivityType::Swimming->value] = new ActivityDefinition(
            type: ActivityType::Swimming,
            label: 'Swimming',
            tiers: [
                new IntensityTier('leisure_laps', 'Leisure laps', 5.8),
                new IntensityTier('breaststroke_moderate', 'Breaststroke', 7.0, [['stroke_rank' => 2.0]]),
                new IntensityTier('freestyle_vigorous', 'Freestyle', 8.3, [['stroke_rank' => 3.0]]),
                new IntensityTier('butterfly_vigorous', 'Butterfly', 10.0, [['stroke_rank' => 4.0]]),
            ],
            metadata: [
                MetadataField::integer('laps', 'Laps', 'laps', 0, 2000),
                MetadataField::number('pool_length_m', 'Pool length', 'm', 0, 100),
                MetadataField::choice('stroke_type', 'Stroke', [
                    'freestyle',
                    'backstroke',
                    'breaststroke',
                    'butterfly',
                    'mixed',
                ]),
            ],
        );

        $definitions[ActivityType::StrengthTraining->value] = new ActivityDefinition(
            type: ActivityType::StrengthTraining,
            label: 'Strength training',
            tiers: [
                new IntensityTier('light', 'Light', 3.5),
                new IntensityTier('moderate', 'Moderate', 5.0, [
                    ['effort_rank' => 2.0],
                    ['volume_kg' => 1000.0],
                    ['sets' => 5.0],
                ]),
                new IntensityTier('vigorous_compound_circuit', 'Vigorous / circuit', 6.0, [
                    ['effort_rank' => 3.0],
                    ['volume_kg' => 5000.0],
                ]),
            ],
            metadata: [
                MetadataField::integer('total_sets', 'Total sets', 'sets', 0, 500),
                MetadataField::integer('total_reps', 'Total reps', 'reps', 0, 10000),
                MetadataField::number('total_volume_kg', 'Total volume', 'kg', 0, 500000),
                MetadataField::choice('intensity', 'Effort', ['light', 'moderate', 'vigorous']),
            ],
        );

        $definitions[ActivityType::Hiit->value] = new ActivityDefinition(
            type: ActivityType::Hiit,
            label: 'HIIT',
            tiers: [
                new IntensityTier('moderate_interval', 'Moderate interval', 8.0),
                new IntensityTier('circuit', 'Circuit', 9.5, [
                    ['work_ratio' => 0.5],
                    ['rounds' => 5.0],
                ]),
                new IntensityTier('tabata_vigorous', 'Tabata / vigorous', 12.0, [
                    ['work_ratio' => 0.66],
                    ['rounds' => 8.0],
                ]),
            ],
            metadata: [
                MetadataField::integer('work_seconds', 'Work per round', 's', 0, 7200),
                MetadataField::integer('rest_seconds', 'Rest per round', 's', 0, 7200),
                MetadataField::integer('rounds', 'Rounds', 'rounds', 0, 500),
            ],
        );

        $definitions[ActivityType::JumpRope->value] = new ActivityDefinition(
            type: ActivityType::JumpRope,
            label: 'Jump rope',
            tiers: [
                new IntensityTier('slow', 'Slow', 8.8),
                new IntensityTier('moderate', 'Moderate', 11.8, [['skips_per_min' => 100.0]]),
                new IntensityTier('fast', 'Fast', 12.3, [['skips_per_min' => 120.1]]),
            ],
            metadata: [
                MetadataField::integer('jumps_count', 'Total jumps', 'jumps', 0, 200000),
                MetadataField::number('skips_per_min', 'Skips per minute', 'skips/min', 0, 500),
            ],
        );

        $definitions[ActivityType::Rowing->value] = new ActivityDefinition(
            type: ActivityType::Rowing,
            label: 'Rowing',
            tiers: [
                new IntensityTier('light', 'Light', 4.8),
                new IntensityTier('moderate', 'Moderate', 7.0, [
                    ['watts' => 100.0],
                    ['strokes_per_min' => 22.0],
                ]),
                new IntensityTier('vigorous', 'Vigorous', 12.0, [['watts' => 200.1]]),
            ],
            metadata: [
                MetadataField::number('distance_m', 'Distance', 'm', 0, 200000),
                MetadataField::number('avg_watts', 'Average power', 'W', 0, 3000),
                MetadataField::number('strokes_per_min', 'Stroke rate', 'spm', 0, 80),
            ],
        );

        $definitions[ActivityType::Elliptical->value] = new ActivityDefinition(
            type: ActivityType::Elliptical,
            label: 'Elliptical / stair stepper',
            tiers: [
                new IntensityTier('elliptical_moderate', 'Elliptical - moderate', 5.0),
                new IntensityTier('elliptical_vigorous', 'Elliptical - vigorous', 7.0, [
                    ['resistance_level' => 6.0],
                    ['steps_per_min' => 140.0],
                    ['floors_climbed' => 10.0],
                ]),
                new IntensityTier('stair_stepper_vigorous', 'Stair stepper - vigorous', 9.0, [
                    ['resistance_level' => 9.0],
                    ['floors_climbed' => 30.0],
                ]),
            ],
            metadata: [
                MetadataField::integer('floors_climbed', 'Floors climbed', 'floors', 0, 2000),
                MetadataField::number('resistance_level', 'Resistance level', 'level', 0, 30),
                MetadataField::number('steps_per_min', 'Steps per minute', 'steps/min', 0, 400),
            ],
        );

        $definitions[ActivityType::Yoga->value] = new ActivityDefinition(
            type: ActivityType::Yoga,
            label: 'Yoga / pilates',
            tiers: [
                new IntensityTier('hatha_restorative', 'Hatha / restorative', 2.5),
                new IntensityTier('pilates', 'Pilates', 3.0, [['style_rank' => 2.0]]),
                new IntensityTier('vinyasa_power', 'Vinyasa / power', 4.0, [['style_rank' => 3.0]]),
            ],
            metadata: [
                MetadataField::choice('style', 'Style', [
                    'hatha',
                    'restorative',
                    'yin',
                    'pilates',
                    'vinyasa',
                    'power',
                    'ashtanga',
                ]),
            ],
        );

        return $definitions;
    }
}
