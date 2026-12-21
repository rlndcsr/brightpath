<?php

namespace App\Http\Controllers\Api\V1\Coach;

use App\Coach\Actions\ActivateCoach;
use App\Coach\CoachAccess;
use App\Http\Controllers\Controller;
use App\Http\Requests\Coach\ActivateCoachRequest;
use App\Http\Resources\Coach\CoachStatusResource;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/coach/onboarding-draft/activate (contracts §3). One atomic, duplicate-safe activation (plan S1): the
 * Active profile is created, the draft consumed, and the response carries the §1 status for the new state. The
 * wording never implies verification, publication or booking eligibility (FR-041); the basis is never returned.
 */
class ActivateCoachController extends Controller
{
    public function __invoke(ActivateCoachRequest $request, ActivateCoach $activate, CoachAccess $access): JsonResponse
    {
        $activate->handle($request->user(), $request->payload());

        return response()->json([
            'message' => 'Your Coach profile is set up.',
            'data' => new CoachStatusResource($access->state($request->user()->fresh())),
        ], 201);
    }
}
