<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Profile;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class ProfileTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function authHeaders(User $user): array
    {
        $token = $user->createToken('android-app')->plainTextToken;

        return ['Authorization' => "Bearer {$token}"];
    }

    public function test_profile_endpoints_require_authentication(): void
    {
        $this->getJson('/api/profile')->assertUnauthorized();

        $this->putJson('/api/profile', ['date_of_birth' => '1995-06-15'])->assertUnauthorized();
    }

    public function test_get_returns_null_before_a_profile_is_created(): void
    {
        $user = User::factory()->create();

        $this->withHeaders($this->authHeaders($user))
            ->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('profile', null);
    }

    public function test_a_user_can_create_a_profile_with_centimetres(): void
    {
        $user = User::factory()->create();
        $dateOfBirth = now()->subYears(29)->toDateString();

        $this->withHeaders($this->authHeaders($user))
            ->putJson('/api/profile', [
                'date_of_birth' => $dateOfBirth,
                'height' => 175.5,
                'height_unit' => 'cm',
                'weight' => 72.4,
            ])
            ->assertCreated()
            ->assertJsonPath('profile.date_of_birth', $dateOfBirth)
            ->assertJsonPath('profile.age', 29)
            ->assertJsonPath('profile.height', 175.5)
            ->assertJsonPath('profile.height_unit', 'cm')
            ->assertJsonPath('profile.weight', 72.4);

        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $user->id,
            'height_unit' => 'cm',
        ]);

        $this->assertSame($dateOfBirth, $user->fresh()->profile->date_of_birth->toDateString());
    }

    public function test_a_user_can_update_their_profile_using_inches(): void
    {
        $user = User::factory()->create();
        $user->profile()->create([
            'date_of_birth' => '1990-05-20',
            'height' => 175.5,
            'height_unit' => 'cm',
            'weight' => 72.4,
        ]);

        $this->withHeaders($this->authHeaders($user))
            ->patchJson('/api/profile', [
                'height' => 69.1,
                'height_unit' => 'in',
            ])
            ->assertOk()
            ->assertJsonPath('profile.height', 69.1)
            ->assertJsonPath('profile.height_unit', 'in')
            ->assertJsonPath('profile.date_of_birth', '1990-05-20')
            ->assertJsonPath('profile.weight', 72.4);
    }

    public function test_updating_does_not_create_a_second_profile(): void
    {
        $user = User::factory()->create();
        $user->profile()->create([
            'date_of_birth' => '1990-05-20',
            'height' => 175.5,
            'height_unit' => 'cm',
            'weight' => 72.4,
        ]);

        $this->withHeaders($this->authHeaders($user))
            ->putJson('/api/profile', ['weight' => 70])
            ->assertOk();

        $this->assertDatabaseCount('user_profiles', 1);
        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $user->id,
            'weight' => 70,
        ]);
    }

    public function test_get_returns_the_stored_profile(): void
    {
        $user = User::factory()->create();
        $user->profile()->create([
            'date_of_birth' => '1990-05-20',
            'height' => 180,
            'height_unit' => 'cm',
            'weight' => 81.5,
        ]);

        $this->withHeaders($this->authHeaders($user))
            ->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('profile.date_of_birth', '1990-05-20')
            ->assertJsonPath('profile.age', Carbon::parse('1990-05-20')->age)
            ->assertJsonPath('profile.height', 180)
            ->assertJsonPath('profile.height_unit', 'cm')
            ->assertJsonPath('profile.weight', 81.5);
    }

    public function test_the_user_payload_includes_the_profile(): void
    {
        $user = User::factory()->create();
        $user->profile()->create([
            'date_of_birth' => '1995-06-15',
            'height' => 165,
            'height_unit' => 'cm',
            'weight' => 60,
        ]);

        $this->withHeaders($this->authHeaders($user))
            ->getJson('/api/auth/user')
            ->assertOk()
            ->assertJsonPath('user.profile.date_of_birth', '1995-06-15')
            ->assertJsonPath('user.profile.age', Carbon::parse('1995-06-15')->age)
            ->assertJsonPath('user.profile.height_unit', 'cm');
    }

    public function test_the_age_is_derived_from_the_date_of_birth(): void
    {
        $user = User::factory()->create();
        $user->profile()->create([
            'date_of_birth' => '2000-01-01',
            'height' => 170,
            'height_unit' => 'cm',
            'weight' => 60,
        ]);

        $this->travelTo('2026-12-03 12:00:00');
        $this->withHeaders($this->authHeaders($user))
            ->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('profile.age', 26);

        $this->travelTo('2027-01-01 12:00:00');
        $this->withHeaders($this->authHeaders($user))
            ->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('profile.age', 27);
    }

    public function test_height_is_validated_against_the_selected_unit(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        $this->withHeaders($headers)
            ->putJson('/api/profile', ['height' => 200, 'height_unit' => 'in'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('height');

        $this->withHeaders($headers)
            ->putJson('/api/profile', ['height' => 20, 'height_unit' => 'cm'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('height');
    }

    public function test_height_and_height_unit_must_be_sent_together(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        $this->withHeaders($headers)
            ->putJson('/api/profile', ['height' => 180])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('height_unit');

        $this->withHeaders($headers)
            ->putJson('/api/profile', ['height_unit' => 'cm'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('height');
    }

    public function test_date_of_birth_weight_and_height_unit_are_validated(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeaders($user);

        $this->withHeaders($headers)
            ->putJson('/api/profile', ['date_of_birth' => now()->addDay()->toDateString()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date_of_birth');

        $this->withHeaders($headers)
            ->putJson('/api/profile', ['date_of_birth' => now()->subYears(121)->toDateString()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date_of_birth');

        $this->withHeaders($headers)
            ->putJson('/api/profile', ['date_of_birth' => '15/06/1995'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date_of_birth');

        $this->withHeaders($headers)
            ->putJson('/api/profile', ['weight' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('weight');

        $this->withHeaders($headers)
            ->putJson('/api/profile', ['height' => 180, 'height_unit' => 'ft'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('height_unit');
    }
}
