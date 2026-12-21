<?php

namespace App\Coach\Support;

use App\Coach\CoachAccess;
use App\Coach\CoachStanding;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachProfile;
use App\Models\User;

/**
 * The freshly locked Coach rows of one account, read in the fixed lock order (research R4): the users row first
 * (AccountLock), then the profile, or the draft when there is no profile. Photo rows are locked after these, by
 * CoachPhotoReferences or CoachPhotoStore.
 *
 * Inside a transaction these rows, never the authentication middleware's User, decide every precondition (M-2).
 */
final readonly class LockedCoach
{
    private function __construct(
        public User $account,
        public ?CoachProfile $profile,
        public ?CoachOnboardingDraft $draft,
    ) {}

    /**
     * Must run inside a transaction (AccountLock refuses otherwise).
     */
    public static function acquire(User|int $account): self
    {
        $locked = AccountLock::forUpdate($account);

        $profile = CoachProfile::query()->where('user_id', $locked->getKey())->lockForUpdate()->first();
        $draft = $profile === null
            ? CoachOnboardingDraft::query()->where('user_id', $locked->getKey())->lockForUpdate()->first()
            : null;

        return new self($locked, $profile, $draft);
    }

    /**
     * The effective state from these locked rows (throws the account-unavailable 403 for an account that is not
     * active).
     */
    public function standing(CoachAccess $access): CoachStanding
    {
        return $access->stateFor($this->account, $this->profile, $this->draft);
    }
}
