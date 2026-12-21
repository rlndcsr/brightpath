<?php

namespace App\Enums;

/**
 * Internal reason category of an administrative restriction (FR-085, FR-088). Confidential: stored only on
 * restriction events and never serialized or shown to the Coach (FR-090).
 */
enum RestrictionReasonCategory: string
{
    case Safety = 'safety';
    case Security = 'security';
    case Fraud = 'fraud';
    case Eligibility = 'eligibility';
    case Policy = 'policy';
}
