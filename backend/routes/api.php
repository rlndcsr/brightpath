<?php

use App\Http\Controllers\Api\V1\Auth\ConfirmEmailVerificationController;
use App\Http\Controllers\Api\V1\Auth\CurrentUserController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\Auth\SendEmailVerificationController;
use App\Http\Controllers\Api\V1\Coach\ActivateCoachController;
use App\Http\Controllers\Api\V1\Coach\CoachDashboardController;
use App\Http\Controllers\Api\V1\Coach\CoachPhotoController;
use App\Http\Controllers\Api\V1\Coach\CoachProfileController;
use App\Http\Controllers\Api\V1\Coach\CoachServiceController;
use App\Http\Controllers\Api\V1\Coach\CoachStatusController;
use App\Http\Controllers\Api\V1\Coach\DiscardCoachPhotoController;
use App\Http\Controllers\Api\V1\Coach\DiscardOnboardingDraftController;
use App\Http\Controllers\Api\V1\Coach\OnboardingDraftController;
use App\Http\Controllers\Api\V1\Coach\ParticipationController;
use App\Http\Controllers\Api\V1\Coach\ServiceLocationController;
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
| Email verification (Feature 003; specs/003-email-verification/contracts/verification-api.md). The session user's own
| verification only: no route parameter or body field can name an account or address. Same chain as the profile and
| Coach routes, each with its named per-user throttle.
*/
Route::prefix('v1/auth/email-verification')
    ->middleware(['auth.no-store', 'remember.current', 'auth:sanctum', 'account.active'])
    ->group(function () {
        Route::post('', SendEmailVerificationController::class)->middleware('throttle:email-verification-send');
        Route::post('confirm', ConfirmEmailVerificationController::class)->middleware('throttle:email-verification-confirm');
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

        // Onboarding draft (contracts §2).
        Route::get('onboarding-draft', [OnboardingDraftController::class, 'show'])->middleware('throttle:coach-read');
        Route::post('onboarding-draft', [OnboardingDraftController::class, 'store'])->middleware('throttle:coach-write');
        Route::patch('onboarding-draft', [OnboardingDraftController::class, 'update'])->middleware('throttle:coach-write');
        Route::post('onboarding-draft/discard', DiscardOnboardingDraftController::class)->middleware('throttle:coach-write');

        // Initial activation (contracts §3).
        Route::post('onboarding-draft/activate', ActivateCoachController::class)->middleware('throttle:coach-activate');

        // Professional profile (contracts §4) and Dashboard (contracts §6).
        Route::get('profile', [CoachProfileController::class, 'show'])->middleware('throttle:coach-read');
        Route::patch('profile', [CoachProfileController::class, 'update'])->middleware('throttle:coach-write');
        Route::get('dashboard', CoachDashboardController::class)->middleware('throttle:coach-read');

        // Lifecycle actions (contracts §7). The capability is derived from the action method, never from the body.
        foreach (['pause', 'resume', 'deactivate', 'reactivate'] as $action) {
            Route::post("participation/{$action}", [ParticipationController::class, $action])->middleware('throttle:coach-lifecycle');
        }

        // Professional photo (contracts §5). {photo} is an opaque ULID resolved by an owner-scoped query, never bound.
        Route::post('photos', [CoachPhotoController::class, 'store'])->middleware('throttle:coach-photo-upload');
        Route::get('photos/{photo}', [CoachPhotoController::class, 'show'])->middleware('throttle:coach-photo-read');
        Route::post('photos/{photo}/discard', DiscardCoachPhotoController::class)->middleware('throttle:coach-write');

        // Services (Feature 004; contracts/services-api.md). {service} is a public ID resolved by an owner-scoped query.
        Route::get('service-locations', ServiceLocationController::class)->middleware('throttle:coach-service-read');
        Route::get('services', [CoachServiceController::class, 'index'])->middleware('throttle:coach-service-read');
        Route::post('services', [CoachServiceController::class, 'store'])->middleware('throttle:coach-service-write');
        Route::get('services/{service}', [CoachServiceController::class, 'show'])->middleware('throttle:coach-service-read');
        Route::patch('services/{service}', [CoachServiceController::class, 'update'])->middleware('throttle:coach-service-write');
        foreach (['publish', 'unpublish', 'archive'] as $action) {
            Route::post("services/{service}/{$action}", [CoachServiceController::class, $action])->middleware('throttle:coach-service-write');
        }
    });
