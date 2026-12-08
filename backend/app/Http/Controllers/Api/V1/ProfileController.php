<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\ProfileResource;
use App\Models\UserProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET and PATCH /api/v1/profile (Increment 3; contracts/profile-api.md). Always the session user's own profile:
 * no route or body parameter can select another one (BR-7, FR-082, FR-083).
 */
class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => new ProfileResource($this->ownProfile($request))]);
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $profile = $this->ownProfile($request);
        $profile->fill($request->validated())->save();

        return response()->json([
            'message' => 'Profile updated.',
            'data' => new ProfileResource($profile),
        ]);
    }

    /**
     * Every account has exactly one profile (BR-1). A missing row is reported, never created implicitly.
     */
    private function ownProfile(Request $request): UserProfile
    {
        $user = $request->user();
        $profile = $user->profile;

        abort_if($profile === null, 404, 'Profile not found.');

        return $profile->setRelation('user', $user);
    }
}
