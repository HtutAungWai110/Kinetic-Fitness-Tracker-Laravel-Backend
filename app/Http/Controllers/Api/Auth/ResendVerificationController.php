<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResendVerificationRequest;
use App\Models\User;
use App\Services\EmailVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

final class ResendVerificationController extends Controller
{
    public function __invoke(ResendVerificationRequest $request, EmailVerificationService $service): JsonResponse
    {
        $user = User::query()
            ->where('email', Str::lower($request->string('email')->toString()))
            ->first();

        if ($user !== null) {
            $service->send($user);
        }

        // Same response whether or not the address exists: no account enumeration.
        return response()->json([
            'message' => 'If that email address is registered, a new verification link has been sent.',
        ]);
    }
}
