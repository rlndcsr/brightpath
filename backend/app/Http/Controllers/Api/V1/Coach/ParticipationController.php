<?php

namespace App\Http\Controllers\Api\V1\Coach;

use App\Coach\Actions\ChangeParticipation;
use App\Coach\CoachAccess;
use App\Http\Controllers\Controller;
use App\Http\Requests\Coach\ChangeParticipationRequest;
use App\Http\Resources\Coach\CoachStatusResource;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/coach/participation/{pause,resume,deactivate,reactivate} (contracts §7). The session owner's own
 * profile only; ChangeParticipation decides every precondition from the freshly locked rows. The 200 body is the §1
 * status with the new status_revision.
 */
class ParticipationController extends Controller
{
    public function pause(ChangeParticipationRequest $request, ChangeParticipation $change, CoachAccess $access): JsonResponse
    {
        return $this->respond($request, $change, $access, 'Coach participation paused.');
    }

    public function resume(ChangeParticipationRequest $request, ChangeParticipation $change, CoachAccess $access): JsonResponse
    {
        return $this->respond($request, $change, $access, 'Coach participation resumed.');
    }

    public function deactivate(ChangeParticipationRequest $request, ChangeParticipation $change, CoachAccess $access): JsonResponse
    {
        return $this->respond($request, $change, $access, 'Coach profile deactivated.');
    }

    public function reactivate(ChangeParticipationRequest $request, ChangeParticipation $change, CoachAccess $access): JsonResponse
    {
        return $this->respond($request, $change, $access, 'Coach profile reactivated.');
    }

    private function respond(ChangeParticipationRequest $request, ChangeParticipation $change, CoachAccess $access, string $message): JsonResponse
    {
        $change->handle($request->user(), $request->action(), $request->payload());

        return response()->json([
            'message' => $message,
            'data' => new CoachStatusResource($access->state($request->user()->fresh())),
        ]);
    }
}
