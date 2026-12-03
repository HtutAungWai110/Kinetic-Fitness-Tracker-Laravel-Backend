<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Auth;

use App\Models\EmailVerificationToken;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

final class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_can_register_and_are_asked_to_verify_their_email(): void
    {
        Notification::fake();

        $response = $this->postJson('/api/auth/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ]);

        $response->assertCreated()
            ->assertJsonPath('user.email', 'test@example.com')
            ->assertJsonPath('user.email_verified', false)
            ->assertJsonStructure(['message', 'user' => ['id', 'name', 'email', 'avatar', 'email_verified']])
            ->assertJsonMissingPath('token');

        $user = User::query()->where('email', 'test@example.com')->firstOrFail();

        $this->assertNull($user->email_verified_at);
        $this->assertDatabaseHas('users', ['email' => 'test@example.com']);
        $this->assertDatabaseCount('email_verification_tokens', 1);

        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_registration_requires_a_confirmed_strong_password(): void
    {
        Notification::fake();

        $response = $this->postJson('/api/auth/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'weak',
            'password_confirmation' => 'different',
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
        $this->assertDatabaseCount('email_verification_tokens', 0);
        Notification::assertNothingSent();
    }

    public function test_email_must_be_unique(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->postJson('/api/auth/register', [
            'name' => 'Test User',
            'email' => 'taken@example.com',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_registration_stores_only_a_hash_of_the_verification_token(): void
    {
        Notification::fake();

        $this->postJson('/api/auth/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ])->assertCreated();

        $record = EmailVerificationToken::query()->sole();

        $this->assertSame(64, strlen($record->token_hash));
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $record->token_hash);
    }
}
