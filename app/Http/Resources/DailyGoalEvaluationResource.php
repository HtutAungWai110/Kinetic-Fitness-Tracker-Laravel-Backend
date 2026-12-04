<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class DailyGoalEvaluationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'target_calories' => $this->target_calories_snapshot,
            'source_type' => $this->goal_source_type,
            'achieved' => (bool) $this->achieved,
            'achieved_at' => $this->achieved_at?->toISOString(),
        ];
    }
}
