<?php

namespace App\Enums;

/**
 * Kinds of private lifecycle record (data-model §3.7; FR-085). Eligibility changes are not events.
 */
enum CoachStatusEvent: string
{
    case Activated = 'activated';
    case Paused = 'paused';
    case Resumed = 'resumed';
    case Deactivated = 'deactivated';
    case Reactivated = 'reactivated';
    case Restricted = 'restricted';
    case RestrictionLifted = 'restriction_lifted';
}
