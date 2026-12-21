<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Development Registration
    |--------------------------------------------------------------------------
    |
    | Account registration is available only when the application environment
    | is "local" AND this flag is true (D-AUTH.5, FR-052). It defaults to false
    | so committed configuration never enables registration.
    |
    */

    'dev_registration' => (bool) env('BRIGHTPATH_DEV_REGISTRATION', false),

    /*
    |--------------------------------------------------------------------------
    | Development Coach Activation (Feature 002)
    |--------------------------------------------------------------------------
    |
    | Coach activation has no production path yet (FR-008, FR-104). The temporary
    | development exception applies only when ALL of these hold: the environment is
    | exactly "local", this flag is true, the account is active, and its email is in
    | the allowlist below AND on a reserved fictional domain (the domain list is a
    | code constant in App\Coach\CoachEligibility, never configuration).
    |
    | Both default to disabled and empty, so committed configuration never enables
    | activation and never names an account (FR-009 to FR-011, SPR-009).
    |
    */

    'dev_coach_activation' => (bool) env('BRIGHTPATH_DEV_COACH_ACTIVATION', false),

    // Comma-separated, case-insensitive email allowlist. Empty by default.
    'dev_coach_accounts' => env('BRIGHTPATH_DEV_COACH_ACCOUNTS', ''),

    /*
    |--------------------------------------------------------------------------
    | Local Standard Coach Activation (Feature 003)
    |--------------------------------------------------------------------------
    |
    | The temporary safeguard of the standard activation pathway (FR-046, FR-048;
    | research R14): an active account with current-email verification evidence
    | may activate its Coach profile only when the environment is exactly "local"
    | AND this setting is true. It is separate from the fictional-account flag
    | above, designates no account, verifies no email and never affects
    | production eligibility. Defaults to false.
    |
    | Strict (owner-approved remediation, 2026-12-22): only the explicit boolean
    | literal true (Laravel's env() turns "true" or "(true)", in any letter case,
    | into boolean true) enables it. A missing, false, empty or malformed value
    | ("1", "yes", "on", "off", "enabled", a padded " true") fails
    | closed, unlike a (bool) cast, which would turn any non-empty string on.
    |
    */

    'local_standard_coach_activation' => env('BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION', false) === true,

    /*
    |--------------------------------------------------------------------------
    | Frontend URL (Feature 003)
    |--------------------------------------------------------------------------
    |
    | Base of the verification link {frontend_url}/verify-email#token=... (research
    | R3): the first origin of FRONTEND_URL, which CORS already uses, without a
    | trailing slash.
    |
    */

    'frontend_url' => rtrim(trim(explode(',', (string) env('FRONTEND_URL', 'http://localhost:3000'))[0]), '/'),

];
