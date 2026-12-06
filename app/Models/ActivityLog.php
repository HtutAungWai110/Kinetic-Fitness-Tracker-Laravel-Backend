<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'daily_summary_id',
    'activity_date',
    'activity_type',
    'title',
    'duration_minutes',
    'calories_burned',
    'met_value',
    'intensity',
    'metadata',
    'started_at',
    'ended_at',
])]
final class ActivityLog extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'activity_date' => 'immutable_date',
            'duration_minutes' => 'integer',
            'calories_burned' => 'integer',
            'met_value' => 'float',
            'metadata' => 'array',
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<DailyActivitySummary, $this>
     */
    public function dailySummary(): BelongsTo
    {
        return $this->belongsTo(DailyActivitySummary::class);
    }
}
