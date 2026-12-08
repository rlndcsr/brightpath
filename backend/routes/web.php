<?php

use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Controllers\CsrfCookieController;

Route::get('/', function () {
    return view('welcome');
});

// Initializes the XSRF-TOKEN cookie for the SPA (contracts/auth-api.md §1). Registered here instead of by
// Sanctum (config sanctum.routes = false) so that it is rate limited.
Route::get('/sanctum/csrf-cookie', [CsrfCookieController::class, 'show'])
    ->middleware('throttle:csrf')
    ->name('sanctum.csrf-cookie');
