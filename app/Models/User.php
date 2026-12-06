<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\EmailVerificationService;
use Database\Factories\UserFactory;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'google_id', 'avatar'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, MustVerifyEmailTrait, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * @return HasOne<UserProfile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(UserProfile::class);
    }

    /**
     * @return HasMany<UserCalorieGoal, $this>
     */
    public function calorieGoals(): HasMany
    {
        return $this->hasMany(UserCalorieGoal::class);
    }

    /**
     * @return HasMany<DailyActivitySummary, $this>
     */
    public function dailyActivitySummaries(): HasMany
    {
        return $this->hasMany(DailyActivitySummary::class);
    }

    /**
     * @return HasMany<ActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    /**
     * @return HasMany<UserRoutineItem, $this>
     */
    public function routineItems(): HasMany
    {
        return $this->hasMany(UserRoutineItem::class);
    }

    /**
     * @return HasMany<EmailVerificationToken, $this>
     */
    public function verificationTokens(): HasMany
    {
        return $this->hasMany(EmailVerificationToken::class);
    }

    public function sendEmailVerificationNotification(): void
    {
        app(EmailVerificationService::class)->send($this);
    }
}
