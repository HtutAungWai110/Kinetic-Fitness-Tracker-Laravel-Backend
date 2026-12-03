<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmailVerificationToken;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class EmailVerificationService
{
    /**
     * Issue a fresh one-time token and email it to the user.
     *
     * Any earlier token is revoked so only the newest link works.
     */
    public function send(User $user): void
    {
        if ($user->hasVerifiedEmail()) {
            return;
        }

        $user->verificationTokens()->delete();

        $plainTextToken = Str::random(64);

        $user->verificationTokens()->create([
            'token_hash' => $this->hash($plainTextToken),
            'expires_at' => now()->addMinutes($this->expiresInMinutes()),
        ]);

        $user->notify(new VerifyEmailNotification($plainTextToken));
    }

    /**
     * Mark the user's email as verified if the token is valid and unexpired.
     *
     * @throws ValidationException
     */
    public function verify(string $plainTextToken): User
    {
        $record = EmailVerificationToken::query()
            ->with('user')
            ->where('token_hash', $this->hash($plainTextToken))
            ->first();

        if ($record === null) {
            throw ValidationException::withMessages([
                'token' => 'This verification link is invalid or has already been used.',
            ]);
        }

        if ($record->isExpired()) {
            $record->delete();

            throw ValidationException::withMessages([
                'token' => 'This verification link has expired. Request a new one.',
            ]);
        }

        $user = $record->user;

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        $user->verificationTokens()->delete();

        return $user;
    }

    private function hash(string $plainTextToken): string
    {
        return hash('sha256', $plainTextToken);
    }

    private function expiresInMinutes(): int
    {
        return max(1, (int) config('auth.verification.expire', 60));
    }
}
