<?php

namespace App\EmailVerification;

use App\Models\EmailVerification;
use App\Models\User;

/**
 * The single verified-with-evidence check (PD-D, research R14, SPR-011).
 *
 * True only when the account's stored email_verified_at is set AND one of its rows was consumed for the hash of its
 * current stored email. A manual email_verified_at without a consumed row, or a consumed row of a former address, is
 * not evidence. Reads the stored values, never a possibly stale in-memory model. Application-level integrity only:
 * unrestricted database write access could forge both values.
 */
final class EmailVerificationEvidence
{
    public static function holds(User $user): bool
    {
        $stored = User::query()->whereKey($user->getKey())->first(['id', 'email', 'email_verified_at']);

        if ($stored === null || $stored->email_verified_at === null || ! is_string($stored->email)) {
            return false;
        }

        return EmailVerification::query()
            ->where('user_id', $stored->getKey())
            ->whereNotNull('consumed_at')
            ->where('email_hash', VerificationToken::emailHash($stored->email))
            ->exists();
    }
}
