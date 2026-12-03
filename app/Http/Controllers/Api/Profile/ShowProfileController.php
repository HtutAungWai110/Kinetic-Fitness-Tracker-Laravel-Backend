<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Profile;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserProfileResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ShowProfileController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $profile = $request->user()->profile;

        return response()->json([
            'profile' => $profile !== null ? new UserProfileResource($profile) : null,
        ]);
    }
}
