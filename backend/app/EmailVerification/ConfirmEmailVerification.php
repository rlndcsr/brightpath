<?php

namespace App\EmailVerification;

use App\Coach\Support\AccountLock;
use App\Enums\EmailVerificationStatus;
use App\Models\EmailVerification;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Confirms a verification link for the signed-in account (research R6; SC-1 Option A; FR-002, FR-003, FR-007,
 * FR-020 to FR-022; SPR-001 to SPR-003).
 *
 * One transaction (T3): lock the session user's row, then answer in this order:
 *   1. not active → inactive;
 *   2. already verified → already_verified (the token is not inspected);
 *   3. malformed, or no row of THIS account with this hash → invalid (another account's row is never read or locked);
 *   4. not sent, consumed, superseded by a higher-id sent row, or bound to another address → invalid;
 *   5. now ≥ expires_at → expired (only ever about the caller's own current link);
 *   6. set users.email_verified_at and consume the row → verified.
 * Every invalid case is the same outcome, so the response cannot distinguish them. Lock order: users, then
 * email_verifications. Concurrent confirmations serialize on the account lock; the second sees step 2.
 */
final class ConfirmEmailVerification
{
    public function handle(User $user, #[\SensitiveParameter] ?string $token): VerificationOutcome
    {
        return DB::transaction(function () use ($user, $token): VerificationOutcome {
            $account = AccountLock::forUpdate($user);

            if (! $account->isActive()) {
                return VerificationOutcome::inactive();
            }

            if ($account->email_verified_at !== null) {
                return VerificationOutcome::alreadyVerified($account);
            }

            if (! VerificationToken::isWellFormed($token)) {
                return VerificationOutcome::invalid();
            }

            // Find the id with a plain (non-locking) read, then lock only this account's row by primary key and check
            // it again. A locking read through the token_hash index would lock another account's row, or an index gap,
            // before the user_id condition rejected it (T022 finding; R6).
            $hash = VerificationToken::hash($token);
            $id = EmailVerification::query()
                ->where('user_id', $account->getKey())
                ->where('token_hash', $hash)
                ->value('id');

            $row = $id === null ? null : EmailVerification::query()
                ->whereKey($id)
                ->where('user_id', $account->getKey())
                ->where('token_hash', $hash)
                ->lockForUpdate()
                ->first();

            if ($row === null
                || $row->status !== EmailVerificationStatus::Sent
                || $row->consumed_at !== null
                || ! is_string($account->email)
                || ! hash_equals($row->email_hash, VerificationToken::emailHash($account->email))
                || $this->isSuperseded($row)) {
                return VerificationOutcome::invalid();
            }

            $now = now();

            if ($now->greaterThanOrEqualTo($row->expires_at)) {
                return VerificationOutcome::expired();
            }

            // The only writer of users.email_verified_at (SPR-006); never mass assignable.
            $account->forceFill(['email_verified_at' => $now])->save();
            $row->forceFill(['consumed_at' => $now, 'token_hash' => null])->save();

            return VerificationOutcome::verified($account);
        });
    }

    private function isSuperseded(EmailVerification $row): bool
    {
        return EmailVerification::query()
            ->where('user_id', $row->user_id)
            ->where('id', '>', $row->getKey())
            ->where('status', EmailVerificationStatus::Sent->value)
            ->exists();
    }
}
