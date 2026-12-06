<?php

declare(strict_types=1);

namespace App\Http\Requests\Goal;

use App\Models\UserCalorieGoal;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateCalorieGoalRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var UserCalorieGoal $goal */
        $goal = $this->route('goal');

        abort_unless($goal->user_id === $this->user()->id, 404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'calorie_target' => ['sometimes', 'integer', 'min:1', 'max:50000'],
            'effective_from' => ['sometimes', 'date_format:Y-m-d'],
            'effective_to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
        ];
    }
}
