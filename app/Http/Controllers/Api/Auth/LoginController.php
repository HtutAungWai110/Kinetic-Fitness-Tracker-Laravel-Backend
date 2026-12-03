<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;

final class LoginController extends Controller
{
    public function __invoke(LoginRequest $request): JsonResponse
    {
        $user = $request->authenticate();

        if (! $user->hasVerifiedEmail()) {
            return response()->json([
                'message' => 'Your email address is not verified. Check your inbox or request a new verification link.',
                'code' => 'email_not_verified',
            ], 403);
        }

        $token = $user->createToken('android-app')->plainTextToken;

        return response()->json([
            'user' => new UserResource($user),
            'token' => $token,
        ]);
    }
}
