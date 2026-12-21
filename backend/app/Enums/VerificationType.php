<?php

namespace App\Enums;

/**
 * The four independent verification types (FR-093 to FR-098; research R12). No column stores a verification
 * status: it is derived and always "not_verified" in Feature 002, so nothing can mark a Coach verified.
 */
enum VerificationType: string
{
    case Identity = 'identity';
    case Credential = 'credential';
    case Mobile = 'mobile';
    case Financial = 'financial';

    public const STATUS = 'not_verified';
}
