<?php

namespace App\Models;

use App\Coach\Support\FailClosedEnum;
use App\Enums\CoachActorType;
use App\Enums\RestrictionReasonCategory;
use App\Enums\ServiceRestrictionEvent as EventType;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * The private, append-only restriction record of one service, with the evidence taken when it was restricted
 * (Feature 004 data-model §2; FR-043, FR-065, SPR-005, SPR-010).
 *
 * Written only by ServiceRestrictionService. No endpoint reads it, everything is hidden, and the model refuses every
 * update and delete.
 */
#[Hidden(['id', 'coach_service_id', 'event', 'actor_type', 'reason_category', 'coach_explanation', 'evidence',
    'created_at'])]
class CoachServiceRestrictionEvent extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Service restriction events are append-only.');
        });

        static::deleting(function () {
            throw new LogicException('Service restriction events are append-only.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event' => FailClosedEnum::class.':'.EventType::class,
            'actor_type' => FailClosedEnum::class.':'.CoachActorType::class,
            'reason_category' => FailClosedEnum::class.':'.RestrictionReasonCategory::class,
            'evidence' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<CoachService, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(CoachService::class, 'coach_service_id');
    }
}
