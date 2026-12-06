<?php

declare(strict_types=1);

namespace App\Http\Requests\Routine;

use App\Models\UserRoutineItem;
use Illuminate\Foundation\Http\FormRequest;

final class LogRoutineItemRequest extends FormRequest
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
        return [
            'activity_date' => ['sometimes', 'date_format:Y-m-d'],
            'started_at' => ['sometimes', 'nullable', 'date'],
            'ended_at' => ['sometimes', 'nullable', 'date', 'after_or_equal:started_at'],
        ];
    }
}
