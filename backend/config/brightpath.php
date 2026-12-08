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

];
