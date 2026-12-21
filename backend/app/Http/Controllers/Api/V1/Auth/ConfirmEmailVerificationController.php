<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\EmailVerification\ConfirmEmailVerification;
use App\EmailVerification\VerificationOutcome;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ConfirmEmailVerificationRequest;
use App\Http\Resources\UserResource;
use App\Providers\AppServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\RateLimiter;

/**
 * POST /api/v1/auth/email-verification/confirm (Feature 003; contracts §2, research R6, SC-1 Option A).
 *
 * After the route chain (no-store, remembered-login check, authentication, active account, 30/min throttle): the
 * failed-attempt limit (10 failed outcomes per 15 minutes per user), then the confirmation. Every "invalid" answer is
 * the same constant body; "invalid" and "expired" each count once toward the failed-attempt limit.
 */
class ConfirmEmailVerificationController extends Controller
{
    public const INVALID_MESSAGE = "This verification link may be invalid, expired, or associated with a different account. Make sure you're signed in to the account that requested the verification email, or request a new link.";

    public const EXPIRED_MESSAGE = 'This verification link has expired. Request a new email to continue.';

    public function __invoke(ConfirmEmailVerificationRequest $request, ConfirmEmailVerification $confirm): JsonResponse
    {
        $limit = $this->failureLimit($request);

        if (RateLimiter::tooManyAttempts($limit->key, $limit->maxAttempts)) {
            return AppServiceProvider::tooManyVerificationAttempts(RateLimiter::availableIn($limit->key));
        }

        $outcome = $confirm->handle($request->user(), $request->verificationToken());

        return match ($outcome->status) {
            VerificationOutcome::VERIFIED => $this->verified('Your email address is verified.', $outcome),
            VerificationOutcome::ALREADY_VERIFIED => $this->verified('Your email address is already verified.', $outcome),
            VerificationOutcome::INACTIVE => response()->json(['message' => "This account can't be used right now."], 403),
            VerificationOutcome::EXPIRED => $this->failed($limit, self::EXPIRED_MESSAGE, 'expired'),
            default => $this->failed($limit, self::INVALID_MESSAGE, 'invalid'),
        };
    }

    private function failureLimit(ConfirmEmailVerificationRequest $request): Limit
    {
        $limit = RateLimiter::limiter(AppServiceProvider::VERIFICATION_CONFIRM_FAILURES)($request);

        return $limit instanceof Limit ? $limit : $limit[0];
    }

    private function verified(string $message, VerificationOutcome $outcome): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'data' => [
                'status' => $outcome->status,
                'user' => new UserResource($outcome->user->load('profile')),
            ],
        ]);
    }

    private function failed(Limit $limit, string $message, string $code): JsonResponse
    {
        RateLimiter::hit($limit->key, $limit->decaySeconds);

        return response()->json(['message' => $message, 'code' => $code], 422);
    }
}
