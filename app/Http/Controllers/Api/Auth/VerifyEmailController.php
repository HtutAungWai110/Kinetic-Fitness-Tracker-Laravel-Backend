<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Services\EmailVerificationService;
use Illuminate\Http\JsonResponse;

final class VerifyEmailController extends Controller
{
    public function __invoke(string $token, EmailVerificationService $service): JsonResponse
    {
        $user = $service->verify($token);

        return response()->json([
            'message' => 'Email verified. You can now log in.',
            'user' => new UserResource($user),
        ]);
    }
}
