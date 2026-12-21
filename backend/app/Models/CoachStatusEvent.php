<?php

namespace App\Models;

use App\Coach\Support\FailClosedEnum;
use App\Enums\ActivationBasis;
use App\Enums\CoachActorType;
use App\Enums\CoachLifecycleStatus;
use App\Enums\CoachStatusEvent as StatusEventType;
use App\Enums\ParticipationStatus;
use App\Enums\RestrictionReasonCategory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * The private, append-only lifecycle record (data-model §3.7; FR-085, FR-090; research R18).
 *
 * Written only inside the transaction of the change it records. The model refuses every update and delete;
 * no endpoint reads or writes it. Everything is hidden: no event or reason is ever serialized, and
 * reason_category is confidential.
 */
#[Hidden(['id', 'coach_profile_id', 'event', 'from_status', 'to_status', 'participation_status', 'actor_type',
    'activation_basis', 'reason_category', 'created_at'])]
class CoachStatusEvent extends Model
{
    /** The event time; there is no updated_at column. */
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Coach status events are append-only.');
        });

        static::deleting(function () {
            throw new LogicException('Coach status events are append-only.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event' => FailClosedEnum::class.':'.StatusEventType::class,
            'from_status' => FailClosedEnum::class.':'.CoachLifecycleStatus::class,
            'to_status' => FailClosedEnum::class.':'.CoachLifecycleStatus::class,
            'participation_status' => FailClosedEnum::class.':'.ParticipationStatus::class,
            'actor_type' => FailClosedEnum::class.':'.CoachActorType::class,
            'activation_basis' => FailClosedEnum::class.':'.ActivationBasis::class,
            'reason_category' => FailClosedEnum::class.':'.RestrictionReasonCategory::class,
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<CoachProfile, $this>
     */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(CoachProfile::class, 'coach_profile_id');
    }
}
