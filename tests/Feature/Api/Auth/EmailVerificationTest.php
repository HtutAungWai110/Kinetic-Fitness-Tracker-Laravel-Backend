<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Auth;

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

final class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_verify_their_email_with_the_emailed_token(): void
    {
        [$user, $token] = $this->registerAndCaptureToken();

        $this->getJson("/api/email/verify/{$token}")
            ->assertOk()
            ->assertJsonPath('message', 'Email verified. You can now log in.')
            ->assertJsonPath('user.email_verified', true);

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertDatabaseCount('email_verification_tokens', 0);
    }

    public function test_an_expired_token_is_rejected(): void
    {
        [, $token] = $this->registerAndCaptureToken();

        $this->travel(61)->minutes();

        $this->getJson("/api/email/verify/{$token}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('token');

        $this->assertDatabaseCount('email_verification_tokens', 0);
    }

    public function test_an_unknown_token_is_rejected(): void
    {
        $this->getJson('/api/email/verify/not-a-real-token')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('token');
    }

    public function test_a_token_can_only_be_used_once(): void
    {
        [, $token] = $this->registerAndCaptureToken();

        $this->getJson("/api/email/verify/{$token}")->assertOk();
        $this->getJson("/api/email/verify/{$token}")->assertUnprocessable();
    }

    public function test_unverified_users_cannot_log_in(): void
    {
        $user = User::factory()->unverified()->create(['password' => 'Password123']);

        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'Password123',
        ])
            ->assertForbidden()
            ->assertJsonPath('code', 'email_not_verified');
    }

    public function test_users_can_log_in_after_verifying_their_email(): void
    {
        [$user, $token] = $this->registerAndCaptureToken();

        $this->getJson("/api/email/verify/{$token}")->assertOk();

        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'Password123',
        ])
            ->assertOk()
            ->assertJsonStructure(['user', 'token'])
            ->assertJsonPath('user.email_verified', true);
    }

    public function test_resending_issues_a_new_token_and_revokes_the_old_one(): void
    {
        [$user, $oldToken] = $this->registerAndCaptureToken();

        $this->postJson('/api/email/resend', ['email' => $user->email])
            ->assertOk()
            ->assertJsonPath(
                'message',
                'If that email address is registered, a new verification link has been sent.',
            );

        $this->assertDatabaseCount('email_verification_tokens', 1);

        $this->getJson("/api/email/verify/{$oldToken}")->assertUnprocessable();

        $newToken = $this->latestTokenFor($user);
        $this->getJson("/api/email/verify/{$newToken}")->assertOk();
    }

    public function test_resend_does_not_reveal_whether_an_email_exists(): void
    {
        Notification::fake();

        $this->postJson('/api/email/resend', ['email' => 'nobody@example.com'])
            ->assertOk()
            ->assertJsonPath(
                'message',
                'If that email address is registered, a new verification link has been sent.',
            );

        Notification::assertNothingSent();
    }

    public function test_resend_does_nothing_for_an_already_verified_user(): void
    {
        $user = User::factory()->create();
        Notification::fake();

        $this->postJson('/api/email/resend', ['email' => $user->email])->assertOk();

        Notification::assertNothingSent();
        $this->assertDatabaseCount('email_verification_tokens', 0);
    }

    /**
     * @return array{0: User, 1: string}
     */
    private function registerAndCaptureToken(string $email = 'verify@example.com'): array
    {
        Notification::fake();

        $this->postJson('/api/auth/register', [
            'name' => 'Verify Me',
            'email' => $email,
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ])->assertCreated();

        $user = User::query()->where('email', $email)->firstOrFail();

        return [$user, $this->latestTokenFor($user)];
    }

    private function latestTokenFor(User $user): string
    {
        $notification = Notification::sent($user, VerifyEmailNotification::class)->last();

        $this->assertNotNull($notification, 'No verification notification was sent to the user.');

        $url = (string) $notification->toMail($user)->actionUrl;

        return basename((string) parse_url($url, PHP_URL_PATH));
    }
}
