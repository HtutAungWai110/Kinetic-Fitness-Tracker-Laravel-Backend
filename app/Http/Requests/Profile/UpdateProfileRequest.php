<?php

declare(strict_types=1);

namespace App\Http\Requests\Profile;

use App\Enums\BiologicalSex;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateProfileRequest extends FormRequest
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
        $unit = (string) $this->input('height_unit', $this->user()?->profile?->height_unit ?? 'cm');

        [$minHeight, $maxHeight] = $unit === 'in' ? [12, 120] : [30, 300];

        $earliestBirthDate = now()->subYears(120)->toDateString();

        return [
            'date_of_birth' => [
                'bail',
                'sometimes',
                'date_format:Y-m-d',
                'before_or_equal:today',
                "after_or_equal:{$earliestBirthDate}",
            ],
            'height' => ['numeric', "between:{$minHeight},{$maxHeight}", 'required_with:height_unit'],
            'height_unit' => ['string', Rule::in(['cm', 'in']), 'required_with:height'],
            'weight' => ['sometimes', 'numeric', 'between:1,500'],
            'biological_sex' => ['sometimes', 'nullable', Rule::enum(BiologicalSex::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date_of_birth.date_format' => 'The date of birth must be in YYYY-MM-DD format.',
            'date_of_birth.before_or_equal' => 'The date of birth cannot be in the future.',
            'date_of_birth.after_or_equal' => 'The date of birth must be within the last 120 years.',
            'height.between' => 'The height must be between :min and :max for the selected unit.',
            'height_unit.required_with' => 'The height unit is required when height is provided.',
            'height.required_with' => 'The height is required when a height unit is provided.',
        ];
    }
}
