<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\EmailVerificationService;
use Illuminate\Http\JsonResponse;

final class RegisterController extends Controller
{
    public function __invoke(RegisterRequest $request, EmailVerificationService $service): JsonResponse
    {
        $user = User::create($request->validated());

        $service->send($user);

        return response()->json([
            'message' => 'Account created. Check your email to verify your address.',
            'user' => new UserResource($user),
        ], 201);
    }
}
