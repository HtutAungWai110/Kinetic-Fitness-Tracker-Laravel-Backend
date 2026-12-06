<?php

declare(strict_types=1);

namespace App\Http\Requests\Routine;

use App\Enums\ActivityType;
use App\Models\UserRoutineItem;
use App\Rules\ActivityMetadata;
use App\Services\Calories\ActivityCatalog;
use App\Services\Calories\ActivityDefinition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateRoutineItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var UserRoutineItem $routine */
        $routine = $this->route('routine');

        abort_unless($routine->user_id === $this->user()->id, 404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $definition = $this->definition();

        $rules = [
            'day_of_week' => ['sometimes', 'integer', 'between:0,6'],
            'activity_type' => ['sometimes', Rule::enum(ActivityType::class)],
            'title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'duration_minutes' => ['sometimes', 'integer', 'min:0', 'max:1440'],
            'intensity' => ['sometimes', 'nullable', 'string', 'max:32'],
            'calories_burned' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:50000'],
            'metadata' => ['sometimes', 'nullable', 'array'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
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

        if (! is_string($value)) {
            $routine = $this->route('routine');
            $value = $routine instanceof UserRoutineItem ? $routine->activity_type : null;
        }

        $activityType = is_string($value) ? ActivityType::tryFrom($value) : null;

        return $activityType === null
            ? null
            : app(ActivityCatalog::class)->definition($activityType);
    }
}
