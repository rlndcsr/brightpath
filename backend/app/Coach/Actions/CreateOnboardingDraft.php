<?php

namespace App\Coach\Actions;

use App\Coach\CoachAccess;
use App\Coach\CoachException;
use App\Coach\Support\LockedCoach;
use App\Enums\CoachCapability;
use App\Models\CoachOnboardingDraft;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Start onboarding (contracts §2.2; FR-026; FR-109 case 3; plan S3).
 *
 * The only operation that creates a draft. Under the account lock it re-checks, from the locked rows, that the
 * account is active and has neither a profile (409, checked first) nor a draft (409). A unique-constraint race is
 * mapped to the same 409. No event is written: drafts are not lifecycle states.
 */
final class CreateOnboardingDraft
{
    public function __construct(private readonly CoachAccess $access) {}

    public function handle(User $user): CoachOnboardingDraft
    {
        try {
            return DB::transaction(function () use ($user) {
                $locked = LockedCoach::acquire($user);
                $this->access->require($locked->standing($this->access), CoachCapability::StartOnboarding);

                $draft = new CoachOnboardingDraft;
                $draft->user_id = $locked->account->getKey();
                $draft->data = CoachOnboardingDraft::emptyData();
                $draft->save();

                return $draft->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw CoachException::draftExists();
        }
    }
}
