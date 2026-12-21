<?php

namespace App\Enums;

/**
 * How a Coach profile was activated (FR-085, FR-104; research R8). Written once at activation and never
 * changed. "production" is unreachable in Features 002 and 003: the production eligibility path is never satisfied.
 * "development" is the fictional-account pathway; "local_standard" (Feature 003 FR-050, research R14) is the local
 * standard activation pathway of a locally verified account. Neither local basis is ever production-eligible.
 */
enum ActivationBasis: string
{
    case Development = 'development';
    case Production = 'production';
    case LocalStandard = 'local_standard';
}
