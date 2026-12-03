<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\GoogleLoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\GoogleTokenVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class GoogleController extends Controller
{
    public function __invoke(GoogleLoginRequest $request, GoogleTokenVerifier $verifier): JsonResponse
    {
        $payload = $verifier->verify($request->string('id_token')->toString());

        $googleId = (string) $payload['sub'];
        $email = (string) $payload['email'];

        $user = User::query()->where('google_id', $googleId)->first()
            ?? User::query()->where('email', $email)->first();

        if ($user !== null) {
            if ($user->google_id !== null && $user->google_id !== $googleId) {
                throw ValidationException::withMessages([
                    'id_token' => 'This email is already linked to another Google account.',
                ]);
            }

            $user->forceFill([
                'google_id' => $googleId,
                'avatar' => $payload['picture'] ?? $user->avatar,
            ])->save();
        } else {
            $user = User::create([
                'name' => $payload['name'] ?? Str::before($email, '@'),
                'email' => $email,
                'password' => Str::random(64),
                'google_id' => $googleId,
                'avatar' => $payload['picture'] ?? null,
            ]);

            $user->forceFill(['email_verified_at' => now()])->save();
        }

        $token = $user->createToken('android-app')->plainTextToken;

        return response()->json([
            'user' => new UserResource($user),
            'token' => $token,
        ]);
    }
}
