<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.google.client_id' => 'test-client-id']);
    }

    public function test_new_users_can_sign_in_with_a_google_id_token(): void
    {
        $this->fakeGoogleToken();

        $response = $this->postJson('/api/auth/google', ['id_token' => 'fake-token']);

        $response->assertOk()
            ->assertJsonPath('user.email', 'google@example.com')
            ->assertJsonStructure(['user', 'token']);

        $user = User::query()->where('email', 'google@example.com')->firstOrFail();
        $this->assertSame('google-123', $user->google_id);
        $this->assertNotNull($user->email_verified_at);

        $token = (string) $response->json('token');
        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/auth/user')
            ->assertOk()
            ->assertJsonPath('user.email', 'google@example.com');
    }

    public function test_existing_users_are_linked_to_google(): void
    {
        $user = User::factory()->create([
            'email' => 'existing@example.com',
            'google_id' => null,
        ]);

        $this->fakeGoogleToken([
            'sub' => 'google-999',
            'email' => 'existing@example.com',
        ]);

        $this->postJson('/api/auth/google', ['id_token' => 'fake-token'])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);

        $this->assertSame('google-999', $user->fresh()->google_id);
    }

    public function test_a_token_for_another_audience_is_rejected(): void
    {
        $this->fakeGoogleToken(['aud' => 'some-other-client']);

        $this->postJson('/api/auth/google', ['id_token' => 'fake-token'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('id_token');

        $this->assertDatabaseMissing('users', ['email' => 'google@example.com']);
    }

    public function test_an_unverified_google_email_is_rejected(): void
    {
        $this->fakeGoogleToken(['email_verified' => 'false']);

        $this->postJson('/api/auth/google', ['id_token' => 'fake-token'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('id_token');
    }

    public function test_an_invalid_google_token_is_rejected(): void
    {
        Http::fake([
            '*tokeninfo*' => Http::response(['error' => 'invalid_token'], 400),
        ]);

        $this->postJson('/api/auth/google', ['id_token' => 'bad-token'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('id_token');
    }

    public function test_a_google_outage_returns_service_unavailable(): void
    {
        Http::fake(fn () => throw new ConnectionException('Connection timed out'));

        $this->postJson('/api/auth/google', ['id_token' => 'fake-token'])
            ->assertStatus(503);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function fakeGoogleToken(array $overrides = []): void
    {
        $payload = array_merge([
            'iss' => 'https://accounts.google.com',
            'aud' => 'test-client-id',
            'sub' => 'google-123',
            'email' => 'google@example.com',
            'email_verified' => 'true',
            'name' => 'Google User',
            'picture' => 'https://example.com/avatar.png',
            'exp' => now()->addHour()->timestamp,
        ], $overrides);

        Http::fake([
            '*tokeninfo*' => Http::response($payload),
        ]);
    }
}
