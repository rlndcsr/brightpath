<?php

namespace App\Enums;

/**
 * The photo state machine (data-model §3.1; research R10): pending → staged → attached → discarded.
 * "discarded" is terminal; the row is the recoverable pending-deletion marker.
 */
enum CoachPhotoState: string
{
    case Pending = 'pending';
    case Staged = 'staged';
    case Attached = 'attached';
    case Discarded = 'discarded';

    /** Only staged and attached photos can ever be returned to their owner (contracts §5.2). */
    public function isRetrievable(): bool
    {
        return $this === self::Staged || $this === self::Attached;
    }
}
