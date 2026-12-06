<?php

declare(strict_types=1);

namespace App\Http\Requests\Activity;

use App\Enums\ActivityType;
use App\Rules\ActivityMetadata;
use App\Services\Calories\ActivityCatalog;
use App\Services\Calories\ActivityDefinition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreActivityLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $definition = $this->definition();

        $rules = [
            'activity_date' => ['required', 'date_format:Y-m-d'],
            'activity_type' => ['required', Rule::enum(ActivityType::class)],
            'title' => ['required', 'string', 'max:255'],
            'duration_minutes' => ['required', 'integer', 'min:0', 'max:1440'],
            'calories_burned' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:50000'],
            'intensity' => ['sometimes', 'nullable', 'string', 'max:32'],
            'metadata' => ['sometimes', 'nullable', 'array'],
            'started_at' => ['sometimes', 'nullable', 'date'],
            'ended_at' => ['sometimes', 'nullable', 'date', 'after_or_equal:started_at'],
            'recalculate' => ['sometimes', 'boolean'],
        ];

        if ($definition !== null) {
            $rules['intensity'][] = Rule::in($definition->intensityKeys());
            $rules['metadata'][] = new ActivityMetadata($definition);
            $rules = array_merge($rules, ActivityMetadata::rulesFor($definition));
        }

        return $rules;
    }

    private function definition(): ?ActivityDefinition
    {
        $value = $this->input('activity_type');
        $activityType = is_string($value) ? ActivityType::tryFrom($value) : null;

        return $activityType === null
            ? null
            : app(ActivityCatalog::class)->definition($activityType);
    }
}
