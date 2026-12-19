<?php

namespace App\Enums;

/**
 * The effective Coach state of an active account (research R6, data-model §7). Derived on every request in
 * the order: restriction, profile or draft, deactivation, eligibility, participation. "ineligible" means
 * Active or Paused without current eligibility; the persisted status is unchanged (FR-102, FR-103).
 */
enum CoachState: string
{
    case None = 'none';
    case Draft = 'draft';
    case Active = 'active';
    case Paused = 'paused';
    case Deactivated = 'deactivated';
    case Suspended = 'suspended';
    case Ineligible = 'ineligible';

    public function hasProfile(): bool
    {
        return $this !== self::None && $this !== self::Draft;
    }
}
