<?php

declare(strict_types=1);

namespace App\Rules;

use App\Services\Calories\ActivityDefinition;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Validates that `activity_logs.metadata` only contains keys the activity's
 * catalog entry declares.
 *
 * `rulesFor()` produces the per-key type/range rules so clients get precise
 * field errors such as `metadata.avg_speed_kmh`; `validate()` rejects unknown
 * keys, which would otherwise be silently ignored by the MET resolver.
 */
final class ActivityMetadata implements ValidationRule
{
    public function __construct(private readonly ActivityDefinition $definition) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rulesFor(ActivityDefinition $definition): array
    {
        $rules = [];

        foreach ($definition->metadata as $field) {
            $attribute = "metadata.{$field->key}";

            $rules[$attribute] = match ($field->type) {
                'integer' => ['nullable', 'integer', "between:{$field->min},{$field->max}"],
                'number' => ['nullable', 'numeric', "between:{$field->min},{$field->max}"],
                'boolean' => ['nullable', 'boolean'],
                default => array_merge(
                    ['nullable', 'string'],
                    $field->allowed === null ? [] : [Rule::in($field->allowed)],
                ),
            };
        }

        return $rules;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || ! is_array($value)) {
            return;
        }

        foreach (array_keys($value) as $key) {
            if (! is_string($key) || str_contains($key, '.')) {
                $fail("The {$attribute} field contains an invalid metadata key.");

                return;
            }

            if ($this->definition->metadataField($key) === null) {
                $fail("The {$attribute}.{$key} field is not supported for {$this->definition->type->value} activities.");

                return;
            }
        }
    }
}
