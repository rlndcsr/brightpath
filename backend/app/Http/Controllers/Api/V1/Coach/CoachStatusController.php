<?php

namespace App\Http\Controllers\Api\V1\Coach;

use App\Coach\CoachAccess;
use App\Http\Controllers\Controller;
use App\Http\Resources\Coach\CoachStatusResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/coach (contracts §1): the session owner's Coach state, workspace entry and capabilities. Answers in
 * every Coach state, because it is the workspace-entry endpoint (FR-073). No parameter selects an account.
 */
class CoachStatusController extends Controller
{
    public function __invoke(Request $request, CoachAccess $access): JsonResponse
    {
        return response()->json([
            'data' => new CoachStatusResource($access->state($request->user())),
        ]);
    }
}
