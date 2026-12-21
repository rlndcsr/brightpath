<?php

namespace App\EmailVerification;

use App\Coach\Support\AccountLock;
use App\Enums\EmailVerificationStatus;
use App\Mail\VerifyEmailAddress;
use App\Models\EmailVerification;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Issues a verification email in three phases (research R5; TC-2, TC-5, PD-A; FR-005, FR-024 to FR-026, FR-044,
 * FR-045). Used by registration (TC-4) and the send endpoint.
 *
 *   1. reserve()  — transaction T1: lock the account row, re-check status and verification, apply the limits, insert a
 *                   "pending" row with the token hash. Commit. The raw token stays in memory only.
 *   2. handOff()  — no transaction, no lock: the allowlisted transport, synchronously, bounded by the SMTP timeout.
 *   3. finalize() — transaction T2: lock the account row, then the reservation row. A pending row becomes "sent" only
 *                   if all six conditions hold; otherwise "failed" with its hash cleared. Never writes users.
 *
 * Lock order everywhere: users, then email_verifications (data-model invariant 7). The three phases are public so the
 * MySQL workers can interleave them across processes. Reservation order (the row id) decides which link is current,
 * never finalization order (TC-2).
 */
final class IssueEmailVerification
{
    public const EXPIRY_MINUTES = 60;

    public const FINALIZE_DEADLINE_SECONDS = 120;

    public function __construct(private readonly VerificationTransport $transport) {}

    public function handle(User $user): VerificationOutcome
    {
        $reserved = $this->reserve($user);
        if ($reserved instanceof VerificationOutcome) {
            return $reserved;
        }

        $accepted = $this->handOff($reserved);

        try {
            return $this->finalize($reserved->userId, $reserved->verificationId, $accepted);
        } catch (Throwable $e) {
            // The row stays pending: never a link, counted only inside its windows, refused by any later finalize
            // after the deadline, pruned after 7 days (research R5 failure windows). Reported as unconfirmed (PD-A).
            Log::error('Verification email finalization failed.', ['user_id' => $reserved->userId, 'exception' => $e::class]);

            return VerificationOutcome::unconfirmed(VerificationLimits::COOLDOWN_SECONDS);
        }
    }

    /**
     * Phase 1 (T1). Returns the reservation, or the outcome that refused it (inactive, already verified, rate limited).
     */
    public function reserve(User $user): PendingVerification|VerificationOutcome
    {
        return DB::transaction(function () use ($user): PendingVerification|VerificationOutcome {
            $account = AccountLock::forUpdate($user);

            if (! $account->isActive()) {
                return VerificationOutcome::inactive();
            }

            if ($account->email_verified_at !== null) {
                return VerificationOutcome::alreadyVerified();
            }

            $now = now();
            $refusal = VerificationLimits::forAccount($account->getKey(), $now);
            if ($refusal !== null) {
                return $refusal;
            }

            $token = VerificationToken::generate();

            $row = new EmailVerification;
            $row->forceFill([
                'user_id' => $account->getKey(),
                'email_hash' => VerificationToken::emailHash((string) $account->email),
                'token_hash' => VerificationToken::hash($token),
                'status' => EmailVerificationStatus::Pending,
                'requested_at' => $now,
                'expires_at' => $now->copy()->addMinutes(self::EXPIRY_MINUTES),
            ])->save();

            $firstName = UserProfile::query()->where('user_id', $account->getKey())->value('first_name');

            return new PendingVerification(
                $account->getKey(),
                $row->getKey(),
                $token,
                (string) $account->email,
                is_string($firstName) ? $firstName : null,
            );
        });
    }

    /**
     * Phase 2. True only when the transport accepted the message. Never throws, never inside a transaction.
     */
    public function handOff(PendingVerification $pending): bool
    {
        return $this->transport->deliver(
            new VerifyEmailAddress($pending->url(), $pending->firstName()),
            $pending->email(),
            $pending->userId,
        );
    }

    /**
     * Phase 3 (T2). A no-op when the row is missing, belongs to another account or is no longer pending.
     */
    public function finalize(int $userId, int $verificationId, bool $accepted): VerificationOutcome
    {
        return DB::transaction(function () use ($userId, $verificationId, $accepted): VerificationOutcome {
            $account = AccountLock::forUpdate($userId);

            $row = EmailVerification::query()
                ->whereKey($verificationId)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            $now = now();

            if ($row === null || $row->status !== EmailVerificationStatus::Pending) {
                // Duplicate or late finalization: report what is recorded, change nothing.
                $retryAfter = VerificationLimits::nextAllowedIn($userId, $now);

                return $row?->status === EmailVerificationStatus::Sent
                    ? VerificationOutcome::sent($retryAfter)
                    : VerificationOutcome::unconfirmed($retryAfter);
            }

            $active = $account->isActive();
            $verified = $account->email_verified_at !== null;
            $sameAddress = is_string($account->email)
                && hash_equals($row->email_hash, VerificationToken::emailHash($account->email));
            $withinDeadline = $now->lessThanOrEqualTo($row->requested_at->copy()->addSeconds(self::FINALIZE_DEADLINE_SECONDS));
            $newerSent = EmailVerification::query()
                ->where('user_id', $userId)
                ->where('id', '>', $row->getKey())
                ->where('status', EmailVerificationStatus::Sent->value)
                ->exists();

            $sent = $accepted && $withinDeadline && ! $newerSent && $active && $sameAddress && ! $verified;

            $row->forceFill($sent
                ? ['status' => EmailVerificationStatus::Sent, 'sent_at' => $now]
                : ['status' => EmailVerificationStatus::Failed, 'token_hash' => null]
            )->save();

            if (! $active) {
                return VerificationOutcome::inactive();
            }

            if ($verified) {
                return VerificationOutcome::alreadyVerified();
            }

            $retryAfter = VerificationLimits::nextAllowedIn($userId, $now);

            return $sent ? VerificationOutcome::sent($retryAfter) : VerificationOutcome::unconfirmed($retryAfter);
        });
    }
}
