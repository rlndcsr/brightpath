<?php

namespace App\Enums;

/**
 * How a Coach profile was activated (FR-085, FR-104; research R8). Written once at activation and never
 * changed. "production" is unreachable in Feature 002: the production eligibility path is never satisfied.
 */
enum ActivationBasis: string
{
    case Development = 'development';
    case Production = 'production';
}
