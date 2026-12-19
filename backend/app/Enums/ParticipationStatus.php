<?php

namespace App\Enums;

/**
 * The persisted Coach participation status (data-model §3.3, §5). Changed only by activation and the voluntary
 * transitions, never by eligibility (FR-102) and never by a restriction, which is an overlay (FR-088).
 */
enum ParticipationStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
    case Deactivated = 'deactivated';

    public function lifecycleStatus(): CoachLifecycleStatus
    {
        return CoachLifecycleStatus::from($this->value);
    }
}
