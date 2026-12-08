<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

/**
 * POST /api/v1/auth/login (US5; FR-054 to FR-058; research R19 to R21).
 *
 * Wrong password and unknown email produce the identical 401. Credential checking runs inside the
 * framework's timebox (SessionGuard::validate), which pads failed attempts to a fixed minimum duration;
 * the residual timing difference is measured and reported, not assumed away (R32).
 */
class LoginController extends Controller
{
    /** Failed attempts allowed per (normalized email, IP) per minute before 429 (FR-067). */
    private const MAX_FAILURES = 5;

    private const FAILURE_DECAY_SECONDS = 60;

    public function __invoke(LoginRequest $request): JsonResponse
    {
        $email = $request->validated('email');
        $failureKey = 'login-failures:'.sha1($email).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($failureKey, self::MAX_FAILURES)) {
            $seconds = RateLimiter::availableIn($failureKey);

            return response()->json(
                ['message' => "Too many sign-in attempts. Try again in {$seconds} seconds."],
                JsonResponse::HTTP_TOO_MANY_REQUESTS,
                ['Retry-After' => $seconds],
            );
        }

        $guard = Auth::guard('web');

        if (! $guard->validate(['email' => $email, 'password' => $request->validated('password')])) {
            RateLimiter::hit($failureKey, self::FAILURE_DECAY_SECONDS);

            return response()->json(['message' => 'The email or password is incorrect.'], JsonResponse::HTTP_UNAUTHORIZED);
        }

        /** @var User $user */
        $user = $guard->getLastAttempted();

        if (! $user->isActive()) {
            return response()->json(['message' => "This account can't be used to sign in right now."], JsonResponse::HTTP_FORBIDDEN);
        }

        $remember = $request->boolean('remember');

        if ($remember) {
            $user->prepareRememberedLogin();
        }

        $guard->login($user, $remember);
        $request->session()->regenerate();
        RateLimiter::clear($failureKey);

        return response()->json([
            'message' => "You're signed in.",
            'data' => new UserResource($user->load('profile')),
        ]);
    }
}
