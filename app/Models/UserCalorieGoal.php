<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'goal_type',
    'day_of_week',
    'specific_date',
    'calorie_target',
    'effective_from',
    'effective_to',
])]
final class UserCalorieGoal extends Model
{
    use HasFactory;

    public const TYPE_DEFAULT = 'default';

    public const TYPE_WEEKDAY = 'weekday';

    public const TYPE_SPECIFIC_DATE = 'specific_date';

    /**
     * @return list<string>
     */
    public static function types(): array
    {
        return [self::TYPE_DEFAULT, self::TYPE_WEEKDAY, self::TYPE_SPECIFIC_DATE];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
            'specific_date' => 'immutable_date',
            'calorie_target' => 'integer',
            'effective_from' => 'immutable_date',
            'effective_to' => 'immutable_date',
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
     * @return HasMany<DailyGoalEvaluation, $this>
     */
    public function evaluations(): HasMany
    {
        return $this->hasMany(DailyGoalEvaluation::class, 'goal_rule_id');
    }
}
