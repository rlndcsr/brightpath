<?php

namespace App\Enums;

/**
 * Account access status (data-model.md User.status, OD-2).
 *
 * "Active" means only that the account may sign in and use the dashboard. It does not mean verified,
 * eligible, or approved as a Coach. Stored values outside this enum fail closed (see User::isActive()).
 */
enum AccountStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';

    public function grantsAccess(): bool
    {
        return $this === self::Active;
    }
}
