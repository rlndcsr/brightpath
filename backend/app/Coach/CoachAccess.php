<?php

namespace App\Coach;

use App\Enums\CoachCapability;
use App\Enums\CoachState;
use App\Enums\ParticipationStatus;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachProfile;
use App\Models\User;
use LogicException;
use UnexpectedValueException;

/**
 * Effective Coach state and the capability matrix (research R6; data-model §7; FR-079).
 *
 * Reads only, never writes. Reads (status, draft, profile, photo, dashboard) resolve the standing with state();
 * writes resolve it twice: once before the lock as a fast failure path, and authoritatively inside the transaction
 * with stateFor() from the freshly locked rows, never from the authentication middleware's User (research R4, M-2).
 *
 * Resolution order: account status, restriction, profile or draft, deactivated, eligibility, participation.
 *
 * Lifecycle denials follow contracts §7 and research R5: restriction (403), then eligibility for Resume and
 * Reactivate (403), then the transition permitted from the committed participation status (409, including a
 * repeat; TD-18). The status_revision check (409) is the action's, between the restriction and eligibility checks.
 */
final class CoachAccess
{
    public function __construct(private readonly CoachEligibility $eligibility) {}

    /**
     * The standing from the current rows, read without locks (a request-time read or fast path only).
     */
    public function state(User $user): CoachStanding
    {
        $profile = CoachProfile::query()->where('user_id', $user->getKey())->first();
        $draft = $profile === null
            ? CoachOnboardingDraft::query()->where('user_id', $user->getKey())->first()
            : null;

        return $this->stateFor($user, $profile, $draft);
    }

    /**
     * The standing from the given rows. Inside transactions: the account row from AccountLock::forUpdate(), and the
     * profile or draft re-read with lockForUpdate() after it.
     */
    public function stateFor(User $user, ?CoachProfile $profile, ?CoachOnboardingDraft $draft = null): CoachStanding
    {
        if (! $user->isActive()) {
            throw CoachException::accountUnavailable();
        }

        foreach ([$profile, $draft] as $row) {
            if ($row !== null && (int) $row->user_id !== (int) $user->getKey()) {
                throw new LogicException('Coach rows must belong to the given account.');
            }
        }

        if ($profile === null) {
            return new CoachStanding(
                $draft === null ? CoachState::None : CoachState::Draft,
                $this->eligibility->isEligible($user),
                null,
                null,
                $draft,
            );
        }

        $eligible = $this->eligibility->isEligible($user, $profile);
        $participation = $profile->participation_status;

        if ($profile->isRestricted()) {
            return new CoachStanding(CoachState::Suspended, $eligible, $participation, $profile, null);
        }

        $state = match ($participation) {
            ParticipationStatus::Deactivated => CoachState::Deactivated,
            ParticipationStatus::Active => $eligible ? CoachState::Active : CoachState::Ineligible,
            ParticipationStatus::Paused => $eligible ? CoachState::Paused : CoachState::Ineligible,
            // Unknown stored value: fail closed with a generic 500 rather than guess a state.
            null => throw new UnexpectedValueException('Unknown Coach participation status.'),
        };

        return new CoachStanding($state, $eligible, $participation, $profile, null);
    }

    public function allows(CoachStanding $standing, CoachCapability $capability): bool
    {
        return $this->denial($standing, $capability) === null;
    }

    /**
     * @throws CoachException the exact contracts §0.4 denial for this cell
     */
    public function require(CoachStanding $standing, CoachCapability $capability): void
    {
        $denial = $this->denial($standing, $capability);

        if ($denial !== null) {
            throw $denial;
        }
    }

    /**
     * The denial for a matrix cell, or null when the capability is granted.
     */
    public function denial(CoachStanding $standing, CoachCapability $capability): ?CoachException
    {
        $state = $standing->state;

        return match ($capability) {
            CoachCapability::StartOnboarding => match ($state) {
                CoachState::None => null,
                CoachState::Draft => CoachException::draftExists(),
                default => CoachException::profileExists(),
            },

            CoachCapability::ViewDraft,
            CoachCapability::SaveDraft,
            CoachCapability::ManageDraftPhoto,
            CoachCapability::DiscardDraft => $this->draftDenial($state),

            CoachCapability::Activate => $this->draftDenial($state)
                ?? ($standing->eligible ? null : CoachException::activationUnavailable()),

            CoachCapability::ViewDashboard,
            CoachCapability::ViewCompleteness,
            CoachCapability::ViewChecklist,
            CoachCapability::ViewVerification => match ($state) {
                CoachState::None, CoachState::Draft => CoachException::noProfile(),
                CoachState::Active, CoachState::Paused => null,
                default => CoachException::capabilityDenied(),
            },

            CoachCapability::ViewProfile => $state->hasProfile() ? null : CoachException::noProfile(),

            // In the draft state only the draft's own photo is reachable; the owner-scoped lookup enforces that.
            CoachCapability::ViewPhoto => $state === CoachState::None ? CoachException::photoNotFound() : null,

            CoachCapability::ViewStatus => null,

            CoachCapability::EditProfile,
            CoachCapability::ManageProfilePhoto => in_array($state, [CoachState::Active, CoachState::Paused], true)
                ? null
                : CoachException::capabilityDenied(),

            CoachCapability::Pause,
            CoachCapability::Deactivate,
            CoachCapability::Resume,
            CoachCapability::Reactivate => $this->lifecycleDenial($standing, $capability),

            // Feature 004 FR-006. Lifecycle rules and service restrictions apply after these cells.
            CoachCapability::ViewServices => $state->hasProfile() ? null : CoachException::noProfile(),

            CoachCapability::ManageServices => match ($state) {
                CoachState::None, CoachState::Draft => CoachException::noProfile(),
                CoachState::Active, CoachState::Paused => null,
                default => CoachException::capabilityDenied(),
            },

            CoachCapability::PublishServices => match ($state) {
                CoachState::None, CoachState::Draft => CoachException::noProfile(),
                CoachState::Active => null,
                CoachState::Paused => CoachException::publishingWhilePaused(),
                default => CoachException::capabilityDenied(),
            },
        };
    }

    /**
     * The capability flags of GET /coach (contracts §0.6), computed from the matrix.
     *
     * @return array<string, bool>
     */
    public function capabilities(CoachStanding $standing): array
    {
        $allows = fn (CoachCapability $capability) => $this->allows($standing, $capability);

        return [
            'start_onboarding' => $allows(CoachCapability::StartOnboarding),
            'edit_draft' => $allows(CoachCapability::SaveDraft),
            'activate' => $allows(CoachCapability::Activate),
            'view_dashboard' => $allows(CoachCapability::ViewDashboard),
            'view_profile' => $allows(CoachCapability::ViewProfile),
            'edit_profile' => $allows(CoachCapability::EditProfile),
            'manage_photo' => $allows(CoachCapability::ManageDraftPhoto) || $allows(CoachCapability::ManageProfilePhoto),
            'pause' => $allows(CoachCapability::Pause),
            'resume' => $allows(CoachCapability::Resume),
            'deactivate' => $allows(CoachCapability::Deactivate),
            'reactivate' => $allows(CoachCapability::Reactivate),
            'view_services' => $allows(CoachCapability::ViewServices),
            'manage_services' => $allows(CoachCapability::ManageServices),
            'publish_services' => $allows(CoachCapability::PublishServices),
        ];
    }

    /**
     * Discovery, booking and other transactional capabilities do not exist in Feature 002 (FR-083).
     */
    public function eligibleForFutureDiscovery(CoachStanding $standing): bool
    {
        return false;
    }

    private function draftDenial(CoachState $state): ?CoachException
    {
        return match ($state) {
            CoachState::Draft => null,
            CoachState::None => CoachException::noDraft(),
            default => CoachException::profileExists(),
        };
    }

    private function lifecycleDenial(CoachStanding $standing, CoachCapability $capability): ?CoachException
    {
        if (! $standing->state->hasProfile() || $standing->state === CoachState::Suspended) {
            return CoachException::capabilityDenied();
        }

        if ($capability->requiresEligibility() && ! $standing->eligible) {
            return CoachException::capabilityDenied();
        }

        $from = $standing->participation;

        $permitted = match ($capability) {
            CoachCapability::Pause => $from === ParticipationStatus::Active,
            CoachCapability::Resume => $from === ParticipationStatus::Paused,
            CoachCapability::Deactivate => $from === ParticipationStatus::Active || $from === ParticipationStatus::Paused,
            CoachCapability::Reactivate => $from === ParticipationStatus::Deactivated,
        };

        return $permitted ? null : CoachException::transitionNotPermitted();
    }
}
