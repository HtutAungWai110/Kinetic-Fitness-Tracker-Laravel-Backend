<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

final class GoogleTokenVerifier
{
    /**
     * Verify a Google ID token from the Android client and return its claims.
     *
     * Google's tokeninfo endpoint validates the signature and expiry server-side.
     * We then check the audience and issuer so a token minted for another app
     * cannot be replayed against this API.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function verify(string $idToken): array
    {
        try {
            $response = Http::timeout(10)->acceptJson()->get(
                'https://oauth2.googleapis.com/tokeninfo',
                ['id_token' => $idToken],
            );
        } catch (ConnectionException $e) {
            report($e);

            abort(503, 'Unable to verify the Google token right now. Please try again.');
        }

        if ($response->failed()) {
            throw ValidationException::withMessages([
                'id_token' => 'The Google token is invalid or has expired.',
            ]);
        }

        $payload = $response->json();

        $expectedAudience = (string) config('services.google.client_id');

        if ($expectedAudience === '' || ! hash_equals($expectedAudience, (string) ($payload['aud'] ?? ''))) {
            throw ValidationException::withMessages([
                'id_token' => 'The Google token was issued for a different application.',
            ]);
        }

        if (! in_array($payload['iss'] ?? null, ['accounts.google.com', 'https://accounts.google.com'], true)) {
            throw ValidationException::withMessages([
                'id_token' => 'The Google token has an invalid issuer.',
            ]);
        }

        if (! filter_var($payload['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            throw ValidationException::withMessages([
                'id_token' => 'Google has not verified this email address.',
            ]);
        }

        if (empty($payload['sub']) || empty($payload['email'])) {
            throw ValidationException::withMessages([
                'id_token' => 'The Google token is missing required claims.',
            ]);
        }

        return $payload;
    }
}
