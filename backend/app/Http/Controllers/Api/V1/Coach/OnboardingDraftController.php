<?php

namespace App\Http\Controllers\Api\V1\Coach;

use App\Coach\Actions\CreateOnboardingDraft;
use App\Coach\Actions\SaveOnboardingDraft;
use App\Coach\CoachAccess;
use App\Coach\Support\CoachInput;
use App\Enums\CoachCapability;
use App\Http\Controllers\Controller;
use App\Http\Requests\Coach\UpdateOnboardingDraftRequest;
use App\Http\Resources\Coach\OnboardingDraftResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The session owner's onboarding draft (contracts §2.1 to §2.3). Thin: unlocked fast path, validation, the domain
 * action (which decides again from the locked rows), then the §2.1 resource. No route or body parameter selects an
 * account or a draft; there is no route-model binding (research R19, M-5).
 */
class OnboardingDraftController extends Controller
{
    /**
     * GET: 409 with a profile (checked first), 404 without a draft.
     */
    public function show(Request $request, CoachAccess $access): JsonResponse
    {
        $standing = $access->state($request->user());
        $access->require($standing, CoachCapability::ViewDraft);

        return response()->json(['data' => new OnboardingDraftResource($standing->draft)]);
    }

    /**
     * POST: start onboarding. The body must be empty ({}); any key is rejected (422).
     */
    public function store(Request $request, CoachAccess $access, CreateOnboardingDraft $create): JsonResponse
    {
        $access->require($access->state($request->user()), CoachCapability::StartOnboarding);
        CoachInput::envelope($request->request->all(), []);

        $draft = $create->handle($request->user());

        return response()->json([
            'message' => 'Onboarding started.',
            'data' => new OnboardingDraftResource($draft),
        ], 201);
    }

    /**
     * PATCH: save a step, Save and exit, or Continue (advance).
     */
    public function update(UpdateOnboardingDraftRequest $request, SaveOnboardingDraft $save): JsonResponse
    {
        $draft = $save->handle($request->user(), $request->payload());

        return response()->json([
            'message' => 'Draft saved.',
            'data' => new OnboardingDraftResource($draft),
        ]);
    }
}
