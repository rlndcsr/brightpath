<?php

namespace App\Http\Resources\Coach;

use App\Coach\CoachAccess;
use App\Coach\CoachStanding;
use App\Coach\Support\CoachRules;
use App\Enums\CoachState;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * GET /api/v1/coach: state, workspace entry and capabilities (contracts §1; FR-073, FR-075, FR-087).
 *
 * An explicit allowlist. Never serialized: IDs, timestamps, the activation basis, eligibility reasons or
 * configuration (TD-14), or anything about a restriction. A Suspended Coach receives only the generic explanation:
 * no underlying participation status and no status_revision (FR-090, CR-1). lifecycle_status is null for none
 * and draft, because a lifecycle status exists only once a profile exists (M-14).
 *
 * @property CoachStanding $resource
 */
class CoachStatusResource extends JsonResource
{
    public const SUSPENDED_EXPLANATION = 'Your Coach participation is restricted. Some Coach features are unavailable.';

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $standing = $this->resource;
        $state = $standing->state;

        $data = [
            'state' => $state->value,
            'entry' => match ($state) {
                CoachState::None => 'introduction',
                CoachState::Draft => 'onboarding',
                CoachState::Active, CoachState::Paused => 'dashboard',
                CoachState::Deactivated, CoachState::Suspended, CoachState::Ineligible => 'profile',
            },
            'lifecycle_status' => $state->hasProfile() ? $standing->profile->lifecycleStatus()?->value : null,
        ];

        if ($state === CoachState::Suspended) {
            $data['status_explanation'] = self::SUSPENDED_EXPLANATION;
        } elseif ($state->hasProfile()) {
            $data['status_revision'] = $standing->profile->status_revision;
        }

        $data['draft'] = $state === CoachState::Draft
            ? ['resume_step' => CoachRules::resumeStep((int) $standing->draft->current_step, (array) $standing->draft->data)]
            : null;

        $data['activation'] = $state->hasProfile() ? null : ['available' => $standing->eligible];

        $data['capabilities'] = app(CoachAccess::class)->capabilities($standing);

        return $data;
    }
}
