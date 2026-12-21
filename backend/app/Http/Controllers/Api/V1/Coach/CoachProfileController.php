<?php

namespace App\Http\Controllers\Api\V1\Coach;

use App\Coach\Actions\UpdateCoachProfile;
use App\Coach\CoachAccess;
use App\Enums\CoachCapability;
use App\Http\Controllers\Controller;
use App\Http\Requests\Coach\UpdateCoachProfileRequest;
use App\Http\Resources\Coach\CoachProfileResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The session owner's professional profile (contracts §4.1, §4.2). Thin: unlocked fast path, validation, the domain
 * action (which decides again from the locked rows), then the §4.1 resource. No route or body parameter selects an
 * account; there is no route-model binding (research R19, M-5).
 */
class CoachProfileController extends Controller
{
    /**
     * GET: any state with a profile (404 otherwise); read-only for Deactivated, Suspended and ineligible Coaches.
     */
    public function show(Request $request, CoachAccess $access): JsonResponse
    {
        $standing = $access->state($request->user());
        $access->require($standing, CoachCapability::ViewProfile);

        return response()->json(['data' => new CoachProfileResource($standing)]);
    }

    /**
     * PATCH: save from the editing modal.
     */
    public function update(UpdateCoachProfileRequest $request, UpdateCoachProfile $save, CoachAccess $access): JsonResponse
    {
        $save->handle($request->user(), $request->payload());

        return response()->json([
            'message' => 'Profile saved.',
            'data' => new CoachProfileResource($access->state($request->user())),
        ]);
    }
}
