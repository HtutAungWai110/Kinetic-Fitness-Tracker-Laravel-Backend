<?php

declare(strict_types=1);

namespace App\Http\Requests\Goal;

use App\Models\UserCalorieGoal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreCalorieGoalRequest extends FormRequest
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
        $type = (string) $this->input('goal_type');

        return [
            'goal_type' => ['required', 'string', Rule::in(UserCalorieGoal::types())],
            'day_of_week' => [
                Rule::requiredIf($type === UserCalorieGoal::TYPE_WEEKDAY && ! $this->has('day_of_weeks')),
                'nullable',
                'integer',
                'between:0,6',
                Rule::prohibitedIf($type !== UserCalorieGoal::TYPE_WEEKDAY),
            ],
            'day_of_weeks' => [
                Rule::requiredIf($type === UserCalorieGoal::TYPE_WEEKDAY && ! $this->has('day_of_week')),
                'nullable',
                'array',
                Rule::prohibitedIf($type !== UserCalorieGoal::TYPE_WEEKDAY),
            ],
            'day_of_weeks.*' => ['integer', 'between:0,6', 'distinct'],
            'specific_date' => [
                Rule::requiredIf($type === UserCalorieGoal::TYPE_SPECIFIC_DATE),
                'nullable',
                'date_format:Y-m-d',
                Rule::prohibitedIf($type !== UserCalorieGoal::TYPE_SPECIFIC_DATE),
            ],
            'calorie_target' => ['required', 'integer', 'min:1', 'max:50000'],
            'effective_from' => ['sometimes', 'date_format:Y-m-d'],
            'effective_to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
        ];
    }
}
