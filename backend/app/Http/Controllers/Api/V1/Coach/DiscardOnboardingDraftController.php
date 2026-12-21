<?php

namespace App\Http\Controllers\Api\V1\Coach;

use App\Coach\Actions\DiscardOnboardingDraft;
use App\Http\Controllers\Controller;
use App\Http\Requests\Coach\DiscardOnboardingDraftRequest;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/v1/coach/onboarding-draft/discard (contracts §2.4; FR-036). The action deletes the draft and retires its
 * photo and every staged photo of the account; their files are purged after commit.
 */
class DiscardOnboardingDraftController extends Controller
{
    public function __invoke(DiscardOnboardingDraftRequest $request, DiscardOnboardingDraft $discard): JsonResponse
    {
        $discard->handle($request->user(), $request->payload());

        return response()->json(['message' => 'Draft discarded.']);
    }
}
