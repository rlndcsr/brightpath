<?php

namespace App\Coach;

use App\Enums\CoachState;
use App\Enums\ParticipationStatus;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachProfile;

/**
 * An account's effective Coach standing, resolved by CoachAccess from the rows it was given (data-model §7).
 *
 * Some matrix cells depend on more than the state: Activate on eligibility in the draft state, Reactivate on
 * eligibility when deactivated, and Pause on the committed participation status when ineligible. So the standing
 * carries the eligibility result and the committed participation status alongside the state.
 *
 * Internal only: the participation status under a restriction must never reach a response (FR-090, TD-14).
 */
final readonly class CoachStanding
{
    public function __construct(
        public CoachState $state,
        public bool $eligible,
        public ?ParticipationStatus $participation,
        public ?CoachProfile $profile,
        public ?CoachOnboardingDraft $draft,
    ) {}
}
