<?php

namespace App\Coach\Support;

use App\Coach\CoachException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The account lock: always the first lock of every Coach write (research R4).
 *
 * Fixed lock order: users, then coach_profiles or coach_onboarding_drafts, then coach_photos. No operation acquires
 * them explicitly in another order. The photo purge follows it too: CoachPhotoStore::purgePhoto() locks the photo
 * owner's account row before the photo row, because on MySQL its DELETE also takes implicit locks (the RESTRICT
 * foreign-key checks on the referencing photo_id indexes) that could otherwise form a cycle with an attach of the same
 * photo (research R4, resolved 2026-12-18). It keeps a bounded retry as a safeguard. A purge must never be called
 * while the caller holds a Coach lock or is inside a transaction; it runs after commit or from the prune command. Any
 * future operation that changes account status or a restriction must take this lock first, so those changes
 * serialize with Coach writes.
 *
 * The returned row is a fresh instance read under the lock. It, never the authentication middleware's User, is the
 * authoritative source for status and email inside the transaction (M-2).
 */
final class AccountLock
{
    public static function forUpdate(User|int $account): User
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('The account lock must be taken inside a transaction.');
        }

        $id = $account instanceof User ? $account->getKey() : $account;

        $locked = User::query()->whereKey($id)->lockForUpdate()->first();

        if (! $locked instanceof User) {
            throw CoachException::accountUnavailable();
        }

        return $locked;
    }
}
