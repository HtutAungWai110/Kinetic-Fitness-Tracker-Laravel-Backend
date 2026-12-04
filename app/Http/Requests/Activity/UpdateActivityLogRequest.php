<?php

declare(strict_types=1);

namespace App\Http\Requests\Activity;

use App\Models\ActivityLog;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateActivityLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var ActivityLog $activity */
        $activity = $this->route('activity');

        abort_unless($activity->user_id === $this->user()->id, 404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'activity_date' => ['sometimes', 'date_format:Y-m-d'],
            'activity_type' => ['sometimes', 'string', 'max:50'],
            'title' => ['sometimes', 'string', 'max:255'],
            'duration_minutes' => ['sometimes', 'integer', 'min:0', 'max:1440'],
            'calories_burned' => ['sometimes', 'integer', 'min:0', 'max:50000'],
            'metadata' => ['sometimes', 'nullable', 'array'],
            'started_at' => ['sometimes', 'nullable', 'date'],
            'ended_at' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
