<?php

namespace App\Enums;

/**
 * The lifecycle status shown to a Coach (FR-079, data-model §5): Suspended while a restriction applies,
 * otherwise the participation status. Derived, never stored on the profile. Losing eligibility is not a
 * lifecycle status (FR-102).
 */
enum CoachLifecycleStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
    case Deactivated = 'deactivated';
    case Suspended = 'suspended';
}
