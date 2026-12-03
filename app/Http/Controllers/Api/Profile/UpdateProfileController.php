<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\UserProfileResource;
use App\Models\UserProfile;
use Illuminate\Http\JsonResponse;

final class UpdateProfileController extends Controller
{
    public function __invoke(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $profile = $user->profile;
        $created = $profile === null;

        $profile ??= new UserProfile;
        $profile->fill($request->validated());
        $user->profile()->save($profile);

        return response()->json([
            'profile' => new UserProfileResource($profile),
        ], $created ? 201 : 200);
    }
}
