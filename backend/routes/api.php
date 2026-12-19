<?php

use App\Http\Controllers\Api\V1\Auth\CurrentUserController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\Coach\CoachStatusController;
use App\Http\Controllers\Api\V1\ProfileController;
use Illuminate\Support\Facades\Route;

/*
| Authentication API (Feature 001, Increment 2; contracts/auth-api.md) and the personal profile API (Increment 3,
| below), followed by the Coach workspace API (Feature 002).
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

/*
| Personal profile (Feature 001, Increment 3; contracts/profile-api.md). The session user's own profile only.
*/
Route::prefix('v1/profile')
    ->middleware(['auth.no-store', 'remember.current', 'auth:sanctum', 'account.active'])
    ->group(function () {
        Route::get('', [ProfileController::class, 'show'])->middleware('throttle:profile-read');
        Route::patch('', [ProfileController::class, 'update'])->middleware('throttle:profile-update');
    });

/*
| Coach workspace (Feature 002; contracts/coach-api.md). The session user's own Coach data only: no route-model
| binding, findOrFail() or firstOrFail() (research R19, M-5). Each route adds its named per-user throttle (§0.5)
| after the Feature 001 chain; account status is checked before any Coach logic.
*/
Route::prefix('v1/coach')
    ->middleware(['auth.no-store', 'remember.current', 'auth:sanctum', 'account.active'])
    ->group(function () {
        Route::get('', CoachStatusController::class)->middleware('throttle:coach-read');
    });
