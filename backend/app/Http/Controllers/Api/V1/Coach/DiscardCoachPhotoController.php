<?php

namespace App\Http\Controllers\Api\V1\Coach;

use App\Coach\CoachAccess;
use App\Coach\CoachException;
use App\Coach\Photos\CoachPhotoStore;
use App\Coach\Support\CoachInput;
use App\Enums\CoachPhotoState;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/v1/coach/photos/{photo}/discard (contracts §5.3): cancel the owner's staged upload. In the contracts §0.3
 * order: the capability fast path (403), the owner-scoped existence fast path (404), the empty body (422), then the
 * locked transaction in CoachPhotoStore (403, 404 or 409 from the locked rows). No route-model binding.
 */
class DiscardCoachPhotoController extends Controller
{
    public function __invoke(Request $request, string $photo, CoachAccess $access, CoachPhotoStore $store): JsonResponse
    {
        $user = $request->user();
        $store->requirePhotoCapability($access->state($user));

        $store->findOwned($user, $photo, [CoachPhotoState::Staged, CoachPhotoState::Attached])
            ?? throw CoachException::photoNotFound();

        CoachInput::envelope($request->request->all(), []);

        $store->discardStaged($user, $photo);

        return response()->json(['message' => 'Photo removed.']);
    }
}
