<?php

namespace App\Coach\Support;

use App\Enums\ActivationBasis;
use App\Enums\CoachActorType;
use App\Enums\CoachLifecycleStatus;
use App\Enums\CoachStatusEvent as StatusEventType;
use App\Enums\RestrictionReasonCategory;
use App\Models\CoachProfile;
use App\Models\CoachStatusEvent;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Appends the private lifecycle record of a committed change (data-model §3.7; FR-085; research R18).
 *
 * Called inside the transaction of the change it records, after the profile was saved, so the event's to_status and
 * participation_status are the profile's new values and the event commits or rolls back with the change. Exactly one
 * event per committed transition; rejected requests write none. Rows are only ever inserted (Eloquent).
 */
final class CoachStatusEvents
{
    public static function record(
        CoachProfile $profile,
        StatusEventType $event,
        ?CoachLifecycleStatus $from,
        CoachActorType $actor,
        ?ActivationBasis $basis = null,
        ?RestrictionReasonCategory $reason = null,
    ): CoachStatusEvent {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Coach status events are written only inside the change they record.');
        }

        $record = new CoachStatusEvent;
        $record->coach_profile_id = $profile->getKey();
        $record->event = $event;
        $record->from_status = $from;
        $record->to_status = $profile->lifecycleStatus();
        $record->participation_status = $profile->participation_status;
        $record->actor_type = $actor;
        $record->activation_basis = $basis;
        $record->reason_category = $reason;
        $record->save();

        return $record;
    }
}
