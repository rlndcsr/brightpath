<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\EmailVerification\IssueEmailVerification;
use App\EmailVerification\VerificationOutcome;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/v1/auth/email-verification (Feature 003; contracts §1, research R5, R7, PD-A).
 *
 * Sends a verification email to the signed-in account's own address. The request body is ignored: nothing in it can
 * name an account or an address (FR-013). "Sent" means accepted by the mail server, never delivered (FR-026).
 */
class SendEmailVerificationController extends Controller
{
    public function __invoke(Request $request, IssueEmailVerification $issue): JsonResponse
    {
        $outcome = $issue->handle($request->user());

        return match ($outcome->status) {
            VerificationOutcome::SENT => response()->json([
                'message' => "We've sent a verification link to your email address. It expires in 60 minutes.",
                'data' => [
                    'delivery' => 'sent',
                    'expires_in_minutes' => IssueEmailVerification::EXPIRY_MINUTES,
                    'retry_after' => $outcome->retryAfter,
                ],
            ]),
            VerificationOutcome::ALREADY_VERIFIED => response()->json([
                'message' => 'Your email address is already verified.',
                'code' => 'already_verified',
            ], 409),
            VerificationOutcome::INACTIVE => response()->json(['message' => "This account can't be used right now."], 403),
            VerificationOutcome::RATE_LIMITED => $this->rateLimited($outcome),
            default => $this->unconfirmed($outcome),
        };
    }

    private function rateLimited(VerificationOutcome $outcome): JsonResponse
    {
        $seconds = max(1, (int) $outcome->retryAfter);

        $message = $outcome->reason === VerificationOutcome::HOURLY_LIMIT
            ? "You've requested several emails. You can request another in ".(int) ceil($seconds / 60).' minutes.'
            : "You can request another email in {$seconds} seconds.";

        return response()->json(
            ['message' => $message, 'reason' => $outcome->reason, 'retry_after' => $seconds],
            429,
            ['Retry-After' => (string) $seconds],
        );
    }

    private function unconfirmed(VerificationOutcome $outcome): JsonResponse
    {
        $seconds = max(1, (int) $outcome->retryAfter);

        return response()->json([
            'message' => "We couldn't confirm that your verification email was sent. If it doesn't arrive, you can request another in {$seconds} seconds.",
            'data' => ['delivery' => 'unconfirmed', 'retry_after' => $seconds],
        ], 503, ['Retry-After' => (string) $seconds]);
    }
}
