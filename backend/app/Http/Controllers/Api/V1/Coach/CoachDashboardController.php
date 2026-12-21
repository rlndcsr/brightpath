<?php

namespace App\Http\Controllers\Api\V1\Coach;

use App\Coach\CoachAccess;
use App\Enums\CoachCapability;
use App\Http\Controllers\Controller;
use App\Http\Resources\Coach\CoachDashboardResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/coach/dashboard (contracts §6): ViewDashboard (Active or Paused with eligibility) from the session
 * owner's own profile only. Read-only, so no lock is taken.
 */
class CoachDashboardController extends Controller
{
    public function __invoke(Request $request, CoachAccess $access): JsonResponse
    {
        $standing = $access->state($request->user());
        $access->require($standing, CoachCapability::ViewDashboard);

        return response()->json(['data' => new CoachDashboardResource($standing)]);
    }
}
