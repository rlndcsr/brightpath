<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\EmailVerification\IssueEmailVerification;
use App\EmailVerification\VerificationOutcome;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * POST /api/v1/auth/register (local development only; US4, FR-040 to FR-053).
 *
 * Creates the account and its profile atomically, then signs the new user in without Remember Me. Feature 003 then
 * requests the first verification email and reports its outcome in meta.verification_email (contracts §3).
 */
class RegisterController extends Controller
{
    public function __invoke(RegisterRequest $request, IssueEmailVerification $issue): JsonResponse
    {
        $data = $request->validated();

        try {
            $user = DB::transaction(function () use ($data): User {
                $user = User::create([
                    'email' => $data['email'],
                    'password' => $data['password'],
                ]);

                $user->profile()->create([
                    'first_name' => $data['first_name'],
                    'last_name' => $data['last_name'],
                ]);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // A concurrent registration won the race after validation: same outcome as a known duplicate,
            // and no database detail reaches the client (OD-3).
            throw ValidationException::withMessages([
                'email' => [RegisterRequest::DUPLICATE_EMAIL_MESSAGE],
            ]);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        // Feature 003 (TC-4, research R19): only after the account committed and the session exists. A delivery
        // problem never rolls back the account, never ends the session and is never a registration failure.
        $outcome = null;
        try {
            $outcome = $issue->handle($user);
        } catch (Throwable $e) {
            Log::warning('Verification email could not be requested at registration.', [
                'user_id' => $user->getKey(),
                'exception' => $e::class,
            ]);
        }

        return response()->json([
            'message' => 'Your account has been created.',
            'data' => new UserResource($user->load('profile')),
            'meta' => ['verification_email' => self::verificationMeta($outcome)],
        ], JsonResponse::HTTP_CREATED);
    }

    /**
     * meta.verification_email (contracts §3). "unavailable" means nothing could be recorded (or the outcome was not one
     * a new account can have); the user requests again from the dashboard, subject to the limits.
     *
     * @return array<string, int|string>
     */
    public static function verificationMeta(?VerificationOutcome $outcome): array
    {
        return match ($outcome?->status) {
            VerificationOutcome::SENT => [
                'delivery' => 'sent',
                'expires_in_minutes' => IssueEmailVerification::EXPIRY_MINUTES,
                'retry_after' => (int) $outcome->retryAfter,
            ],
            VerificationOutcome::UNCONFIRMED => ['delivery' => 'unconfirmed', 'retry_after' => (int) $outcome->retryAfter],
            VerificationOutcome::RATE_LIMITED => ['delivery' => 'rate_limited', 'retry_after' => (int) $outcome->retryAfter],
            default => ['delivery' => 'unavailable'],
        };
    }
}
