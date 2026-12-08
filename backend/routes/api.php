<?php

use App\Http\Controllers\Api\V1\Auth\CurrentUserController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use Illuminate\Support\Facades\Route;

/*
| Authentication API (Feature 001, Increment 2; contracts/auth-api.md). These are the only API routes.
|
| Every route also runs the "api" group: PreventResponseCaching (outermost) and Sanctum's
| EnsureFrontendRequestsAreStateful (cookies, session, CSRF). remember.current runs before
| authentication and throttling through the middleware priority list (bootstrap/app.php).
*/

Route::prefix('v1/auth')->middleware(['auth.no-store', 'remember.current'])->group(function () {
    Route::post('register', RegisterController::class)
        ->middleware(['throttle:register', 'guest.api']);

    Route::post('login', LoginController::class)
        ->middleware(['throttle:login', 'guest.api']);

    Route::get('me', CurrentUserController::class)
        ->middleware(['auth:sanctum', 'account.active', 'throttle:auth-me']);

    // Sign Out needs an authenticated session, not an active account: a restricted account must always be able
    // to end its own authentication (FR-061). LogoutController revokes everything either way.
    Route::post('logout', LogoutController::class)
        ->middleware(['auth:sanctum', 'throttle:logout']);
});
