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
