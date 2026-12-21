<?php

namespace App\Enums;

/**
 * Actor category of a lifecycle record (FR-085). No administrator identity is stored.
 */
enum CoachActorType: string
{
    case Owner = 'owner';
    case Administrator = 'administrator';
    case System = 'system';
}
