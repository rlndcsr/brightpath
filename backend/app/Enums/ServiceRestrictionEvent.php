<?php

namespace App\Enums;

/** Private restriction records of one service (Feature 004 FR-043). */
enum ServiceRestrictionEvent: string
{
    case Restricted = 'restricted';
    case ExplanationChanged = 'explanation_changed';
    case Lifted = 'lifted';
}
