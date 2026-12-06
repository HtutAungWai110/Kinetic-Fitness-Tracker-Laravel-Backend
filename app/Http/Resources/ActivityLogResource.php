<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ActivityLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'daily_summary_id' => $this->daily_summary_id,
            'activity_date' => $this->activity_date?->toDateString(),
            'activity_type' => $this->activity_type,
            'title' => $this->title,
            'duration_minutes' => $this->duration_minutes,
            'calories_burned' => $this->calories_burned,
            'met_value' => $this->met_value,
            'intensity' => $this->intensity,
            'metadata' => $this->metadata,
            'started_at' => $this->started_at?->toISOString(),
            'ended_at' => $this->ended_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
