<?php

namespace App\Coach;

use App\Coach\Support\CoachStatusEvents;
use App\Coach\Support\LockedCoach;
use App\Enums\CoachActorType;
use App\Enums\CoachLifecycleStatus;
use App\Enums\CoachStatusEvent;
use App\Enums\RestrictionReasonCategory;
use App\Models\CoachProfile;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The administrative restriction foundation (research R18; FR-088, FR-089, FR-107; OD-2).
 *
 * A restriction is an overlay on the profile (restricted_at): participation_status is preserved underneath and
 * restored on lift; lifting never reactivates, and eligibility is evaluated again for capabilities on the next
 * request. Each change takes the account lock first, then the profile row (the order of every Coach write, so
 * voluntary actions and restriction changes serialize), increments status_revision and writes one event with the
 * confidential reason category, in the same transaction.
 *
 * In Feature 002 it is called only by PHPUnit tests, the concurrency workers and the guarded browser-test seeder.
 * No route, controller, Artisan command, policy or operator role reaches it (TR-028), and it is not an authorization
 * mechanism: future operator authorization belongs to a future specification (PR2-10).
 */
final class CoachRestrictionService
{
    public function apply(CoachProfile $profile, RestrictionReasonCategory $reason, CoachActorType $actor): CoachProfile
    {
        $this->assertNotOwner($actor);

        return DB::transaction(function () use ($profile, $reason, $actor) {
            $locked = $this->lockedProfile($profile);

            if ($locked->isRestricted()) {
                throw CoachException::transitionNotPermitted();
            }

            $from = $locked->lifecycleStatus();
            $locked->restricted_at = now();
            $locked->status_revision = $locked->status_revision + 1;
            $locked->save();

            CoachStatusEvents::record($locked, CoachStatusEvent::Restricted, $from, $actor, reason: $reason);

            return $locked->refresh();
        });
    }

    public function lift(CoachProfile $profile, CoachActorType $actor, ?RestrictionReasonCategory $reason = null): CoachProfile
    {
        $this->assertNotOwner($actor);

        return DB::transaction(function () use ($profile, $reason, $actor) {
            $locked = $this->lockedProfile($profile);

            if (! $locked->isRestricted()) {
                throw CoachException::transitionNotPermitted();
            }

            $locked->restricted_at = null;
            $locked->status_revision = $locked->status_revision + 1;
            $locked->save();

            CoachStatusEvents::record($locked, CoachStatusEvent::RestrictionLifted, CoachLifecycleStatus::Suspended,
                $actor, reason: $reason);

            return $locked->refresh();
        });
    }

    /**
     * The profile re-read under the account lock; the given instance only identifies it.
     */
    private function lockedProfile(CoachProfile $profile): CoachProfile
    {
        $locked = LockedCoach::acquire((int) $profile->user_id)->profile;

        if ($locked === null || $locked->getKey() !== $profile->getKey()) {
            throw CoachException::noProfile();
        }

        return $locked;
    }

    private function assertNotOwner(CoachActorType $actor): void
    {
        if ($actor === CoachActorType::Owner) {
            throw new LogicException('A restriction is never applied or lifted by the profile owner.');
        }
    }
}
