<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'daily_summary_id',
    'goal_rule_id',
    'target_calories_snapshot',
    'goal_source_type',
    'achieved',
    'achieved_at',
])]
final class DailyGoalEvaluation extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'target_calories_snapshot' => 'integer',
            'achieved' => 'boolean',
            'achieved_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<DailyActivitySummary, $this>
     */
    public function dailySummary(): BelongsTo
    {
        return $this->belongsTo(DailyActivitySummary::class);
    }

    /**
     * @return BelongsTo<UserCalorieGoal, $this>
     */
    public function goalRule(): BelongsTo
    {
        return $this->belongsTo(UserCalorieGoal::class, 'goal_rule_id');
    }
}
