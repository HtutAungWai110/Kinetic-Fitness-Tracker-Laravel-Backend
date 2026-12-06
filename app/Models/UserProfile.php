<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BiologicalSex;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'date_of_birth', 'height', 'height_unit', 'weight', 'biological_sex'])]
final class UserProfile extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_of_birth' => 'immutable_date',
            'height' => 'float',
            'weight' => 'float',
            'biological_sex' => BiologicalSex::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
