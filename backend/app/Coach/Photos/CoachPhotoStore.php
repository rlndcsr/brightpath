<?php

namespace App\Coach\Photos;

use App\Coach\CoachAccess;
use App\Coach\CoachException;
use App\Coach\CoachStanding;
use App\Coach\Support\AccountLock;
use App\Enums\CoachCapability;
use App\Enums\CoachPhotoState;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachPhoto;
use App\Models\CoachProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The only component that reads from and writes to the coach_photos disk (R10).
 *
 * Three-phase pipeline: reserve (locked transaction) → exclusive write → finalize (locked transaction).
 * The account lock (users row, lockForUpdate) is always first inside every transaction (R4, M-2).
 *
 * Three sources of DB::afterCommit() purges exist: (1) finalize() discards superseded staged photos; (2) finalize()
 * discards its own reservation when the authorization re-check under the locks refuses (the refusal is thrown after
 * the discard commits); (3) CoachPhotoReferences::retire() discards photos released by domain actions. All go through
 * purgePhoto(), the only deletion path for a tracked file. In Laravel 13 these callbacks DO run under RefreshDatabase: the testing
 * DatabaseTransactionsManager ignores the wrapping test transaction and fires the callbacks when the action's own
 * transaction commits (afterCommitCallbacksShouldBeExecuted() is true at level 1).
 */
final class CoachPhotoStore
{
    /** Bounded retries of the purge transaction after a deadlock or lock-wait timeout (see purgePhoto()). */
    private const PURGE_ATTEMPTS = 3;

    /** An uppercase ULID, the only photo identifier a client ever sees. */
    private const PUBLIC_ID_PATTERN = '/^[0-9A-HJKMNP-TV-Z]{26}$/';

    public function __construct(
        private readonly CoachAccess $access,
        private readonly CoachPhotoDirectory $directory,
    ) {}

    /**
     * Run the full reserve → write → finalize pipeline and return the new staged photo.
     *
     * @throws CoachException (403) when the user lacks the photo-management capability.
     * @throws \RuntimeException when directory validation or the write to disk fails.
     */
    public function store(User $user, string $bytes, string $mime, int $width, int $height): CoachPhoto
    {
        $publicId = (string) Str::ulid();
        $extension = $this->extensionForMime($mime);
        $filename = "{$publicId}.{$extension}";

        $reservation = $this->reserve($user, $publicId, $filename, $mime, $width, $height);

        // Validate the directory and write the file with an exclusive create (C-1, R10).
        // fopen('x') ensures an existing file is never overwritten.
        try {
            $this->directory->assertSafe();
            $fullPath = $this->directory->path($filename);
            $fh = @fopen($fullPath, 'x');
            if ($fh === false) {
                throw new \RuntimeException("Failed to create coach photo file '{$filename}'.");
            }
            $written = fwrite($fh, $bytes);
            fclose($fh);
            if ($written === false) {
                @unlink($fullPath);
                throw new \RuntimeException("Failed to write coach photo '{$filename}'.");
            }
        } catch (\RuntimeException $e) {
            $this->discardReservation($reservation);
            throw $e;
        }

        return $this->finalize($user, $reservation, $written);
    }

    /**
     * Delete the file and row for a discarded, unreferenced photo. Idempotent if the row is already gone.
     *
     * Runs in its own transaction and follows the account-first lock order (R4): the owner's account row, then the
     * photo row. Every Coach write that can reference a photo (attach, activation, draft changes) holds the same
     * account lock, so the state and reference checks below cannot change until the purge commits, and the implicit
     * foreign-key locks of its DELETE cannot form a cycle with an attach. Callers must hold no Coach lock: every
     * caller runs it after its own transaction has committed (DB::afterCommit(), the prune command). The transaction
     * is still retried a bounded number of times on a deadlock or lock-wait timeout. File deletion failure rolls back
     * the transaction; the discarded row stays as the retry record.
     *
     * @throws \LogicException when the photo is not discarded, or is still referenced.
     * @throws \RuntimeException when directory validation or file deletion fails.
     */
    public function purgePhoto(CoachPhoto $photo): void
    {
        if ($photo->state !== CoachPhotoState::Discarded) {
            throw new \LogicException(
                "Cannot purge photo {$photo->public_id}: state must be discarded."
            );
        }

        // Validate the directory before the transaction (C-1, R10 step 4).
        $this->directory->assertSafe();

        // Account-first (R4): the owner's account row, then the photo row. Without the account lock, the DELETE's RESTRICT
        // foreign-key checks (shared locks on the photo_id indexes of coach_profiles and coach_onboarding_drafts) could
        // form a deadlock cycle with an attach that holds the profile row and waits for this photo row. The bounded
        // retry stays as a safeguard against transient lock errors; each attempt repeats every lock and check. If every
        // attempt fails, the discarded row stays as the recovery record (M-4).
        DB::transaction(function () use ($photo): void {
            // Identify the owner from the committed row (unlocked read), never from the caller's possibly stale model.
            $ownerId = CoachPhoto::query()->whereKey($photo->getKey())->value('user_id');

            if ($ownerId === null) {
                return; // Already purged (or the owner's account was deleted, cascading the row); idempotent.
            }

            try {
                AccountLock::forUpdate((int) $ownerId);
            } catch (CoachException) {
                // The account row is gone. Its photo rows cascade with it; anything left is kept as the record.
                if (CoachPhoto::query()->whereKey($photo->getKey())->exists()) {
                    throw new \RuntimeException("Cannot purge photo {$photo->public_id}: its owner could not be locked.");
                }

                return;
            }

            // Then the photo row, re-read under the account lock.
            $fresh = CoachPhoto::query()
                ->whereKey($photo->getKey())
                ->lockForUpdate()
                ->first();

            if ($fresh === null) {
                return; // Concurrent purge already removed it; idempotent.
            }

            // Ownership revalidated under the locks: the locked account must be the photo's owner.
            if ((int) $fresh->user_id !== (int) $ownerId) {
                throw new \LogicException("Cannot purge photo {$photo->public_id}: its owner changed.");
            }

            if ($fresh->state !== CoachPhotoState::Discarded) {
                throw new \LogicException(
                    "Cannot purge photo {$photo->public_id}: state must be discarded."
                );
            }

            if (CoachProfile::query()->where('photo_id', $fresh->getKey())->exists()) {
                throw new \LogicException(
                    "Cannot purge photo {$photo->public_id}: referenced by a coach profile."
                );
            }

            if (CoachOnboardingDraft::query()->where('photo_id', $fresh->getKey())->exists()) {
                throw new \LogicException(
                    "Cannot purge photo {$photo->public_id}: referenced by an onboarding draft."
                );
            }

            // File-level checks immediately before deletion (C-1, R10 step 5): generated name, directly in the
            // canonical root, a regular file and not a link or junction. Confirmed absence counts as success. Any
            // failure throws, the transaction rolls back and the discarded row stays as the retry record (M-4).
            try {
                $this->directory->deleteFile($fresh->path);
            } catch (\InvalidArgumentException $e) {
                throw new \RuntimeException(
                    "Cannot purge photo {$photo->public_id}: invalid path.",
                    previous: $e,
                );
            } catch (\RuntimeException $e) {
                throw new \RuntimeException(
                    "Cannot purge photo {$photo->public_id}: the file could not be deleted safely.",
                    previous: $e,
                );
            }

            // Only after confirmed deletion or confirmed absence: delete the row (R10 step 6).
            $fresh->delete();
        }, self::PURGE_ATTEMPTS);
    }

    // ─── Owner-only lookup, retrieval and cancellation (contracts §5.2, §5.3) ─

    /**
     * The account's own photo with this public ID in one of the given states, by an owner-scoped query (no model
     * binding, findOrFail() or firstOrFail(); research R19, M-5). Malformed IDs never reach the database. The exact
     * comparison also guards against case-insensitive collations.
     *
     * @param  list<CoachPhotoState>  $states
     */
    public function findOwned(User $user, string $publicId, array $states): ?CoachPhoto
    {
        if (preg_match(self::PUBLIC_ID_PATTERN, $publicId) !== 1) {
            return null;
        }

        $photo = CoachPhoto::query()
            ->where('user_id', $user->getKey())
            ->where('public_id', $publicId)
            ->whereIn('state', array_map(fn (CoachPhotoState $state) => $state->value, $states))
            ->first();

        return $photo !== null && $photo->public_id === $publicId && in_array($photo->state, $states, true) ? $photo : null;
    }

    /**
     * The stored bytes of a photo, read through the directory's file-level checks. A missing or unsafe file gives
     * null (the route answers the generic 404) and is logged with the public ID only.
     */
    public function contents(CoachPhoto $photo): ?string
    {
        try {
            $bytes = $this->directory->readFile((string) $photo->path);
        } catch (\Throwable) {
            $bytes = null;
        }

        if ($bytes === null) {
            Log::warning('Coach photo file missing.', ['photo' => $photo->public_id]);
        }

        return $bytes;
    }

    /**
     * Cancel a staged upload (contracts §5.3), in one transaction in the fixed lock order: the account, the profile
     * or draft (the capability re-checked from those locked rows, 403), then the photo. Only the account's own staged
     * photo is discarded; an attached photo gives 409 (a draft or profile save with photo_id null removes it), and
     * anything else 404. The file is purged after commit.
     *
     * @throws CoachException
     */
    public function discardStaged(User $user, string $publicId): void
    {
        DB::transaction(function () use ($user, $publicId): void {
            $lockedUser = AccountLock::forUpdate($user);
            $this->requirePhotoCapability($this->resolveStanding($lockedUser));

            $photo = preg_match(self::PUBLIC_ID_PATTERN, $publicId) === 1
                ? CoachPhoto::query()
                    ->where('user_id', $lockedUser->getKey())
                    ->where('public_id', $publicId)
                    ->lockForUpdate()
                    ->first()
                : null;

            if ($photo === null || $photo->public_id !== $publicId
                || ! in_array($photo->state, [CoachPhotoState::Staged, CoachPhotoState::Attached], true)) {
                throw CoachException::photoNotFound();
            }

            if ($photo->state === CoachPhotoState::Attached) {
                throw CoachException::photoUnusable();
            }

            $photo->state = CoachPhotoState::Discarded;
            $photo->state_changed_at = now();
            $photo->save();

            $this->purgeAfterCommit($photo);
        });
    }

    // ─── Reserve ──────────────────────────────────────────────────────────────

    private function reserve(
        User $user,
        string $publicId,
        string $filename,
        string $mime,
        int $width,
        int $height,
    ): CoachPhoto {
        return DB::transaction(function () use ($user, $publicId, $filename, $mime, $width, $height): CoachPhoto {
            $lockedUser = AccountLock::forUpdate($user);
            $standing = $this->resolveStanding($lockedUser);
            $this->requirePhotoCapability($standing);

            // Retire any in-flight pending reservations for this user (Eloquent, not query builder; R8).
            CoachPhoto::query()
                ->where('user_id', $lockedUser->getKey())
                ->where('state', CoachPhotoState::Pending->value)
                ->lockForUpdate()
                ->each(function (CoachPhoto $old): void {
                    $old->state = CoachPhotoState::Discarded;
                    $old->state_changed_at = now();
                    $old->save();
                });

            $reservation = new CoachPhoto;
            $reservation->user_id = $lockedUser->getKey();
            $reservation->public_id = $publicId;
            $reservation->state = CoachPhotoState::Pending;
            $reservation->path = $filename;
            $reservation->mime = $mime;
            $reservation->width = $width;
            $reservation->height = $height;
            $reservation->size_bytes = 0;
            $reservation->state_changed_at = now();
            $reservation->save();

            return $reservation;
        });
    }

    // ─── Write failure recovery ────────────────────────────────────────────────

    /**
     * Best-effort: set the reservation to Discarded in a short transaction.
     * If this transaction fails, the pending row stays as the recovery record (R10).
     */
    private function discardReservation(CoachPhoto $reservation): void
    {
        try {
            DB::transaction(function () use ($reservation): void {
                $fresh = CoachPhoto::query()
                    ->whereKey($reservation->getKey())
                    ->where('state', CoachPhotoState::Pending->value)
                    ->lockForUpdate()
                    ->first();

                if ($fresh !== null) {
                    $fresh->state = CoachPhotoState::Discarded;
                    $fresh->state_changed_at = now();
                    $fresh->save();
                }
            });
        } catch (\Throwable) {
            // Best-effort: if the discard transaction fails, the pending row is the recovery record.
        }
    }

    // ─── Finalize ─────────────────────────────────────────────────────────────

    private function finalize(User $user, CoachPhoto $reservation, int $sizeBytes): CoachPhoto
    {
        // An authorization refusal found under the locks is thrown only after the transaction commits, so the
        // reservation's discarded state survives (throwing inside the closure would roll it back and leave the pending
        // row and its file behind).
        $denial = null;

        try {
            $staged = DB::transaction(function () use ($user, $reservation, $sizeBytes, &$denial): ?CoachPhoto {
                $lockedUser = AccountLock::forUpdate($user);

                // Authorization re-check under the locks (US5 scenario 10). resolveStanding() takes the profile or draft
                // lock before it can refuse an unavailable account, so the lock order (users, profile or draft,
                // photos) holds whichever way the check ends.
                $refusal = null;
                try {
                    $this->requirePhotoCapability($this->resolveStanding($lockedUser));
                } catch (CoachException $e) {
                    $refusal = $e;
                }

                $pending = CoachPhoto::query()
                    ->whereKey($reservation->getKey())
                    ->where('state', CoachPhotoState::Pending->value)
                    ->lockForUpdate()
                    ->first();

                if ($pending === null) {
                    // Superseded or discarded; the orphan file is swept by the prune command. An authorization
                    // refusal still takes precedence over the conflict.
                    throw $refusal ?? CoachException::photoUnusable();
                }

                if ($refusal !== null) {
                    // Discard the pending row in this same transaction (R10), let it commit, and purge the file after
                    // commit through purgePhoto(). Nothing else is changed: the account's other photos (attached,
                    // staged) are left as they are. The refusal is thrown once the transaction has committed.
                    $pending->state = CoachPhotoState::Discarded;
                    $pending->state_changed_at = now();
                    $pending->save();
                    $this->purgeAfterCommit($pending);
                    $denial = $refusal;

                    return null;
                }

                $now = now();

                $oldStaged = CoachPhoto::query()
                    ->where('user_id', $lockedUser->getKey())
                    ->where('state', CoachPhotoState::Staged->value)
                    ->get();

                $pending->state = CoachPhotoState::Staged;
                $pending->size_bytes = $sizeBytes;
                $pending->state_changed_at = $now;
                $pending->save();

                foreach ($oldStaged as $old) {
                    $old->state = CoachPhotoState::Discarded;
                    $old->state_changed_at = $now;
                    $old->save();

                    $this->purgeAfterCommit($old);
                }

                return CoachPhoto::query()->whereKey($pending->getKey())->first();
            });
        } catch (CoachException $e) {
            // Thrown inside the transaction (the account row is gone, or the reservation is no longer pending):
            // nothing was changed by this finalize.
            throw $e;
        } catch (\Throwable $e) {
            // A database error rolled back the transaction; pending row is the recovery record.
            // Best-effort: attempt to discard it now.
            $this->discardReservation($reservation);
            throw $e;
        }

        if ($denial !== null) {
            throw $denial;
        }

        return $staged;
    }

    /**
     * Purge a photo discarded in the current transaction once it commits, only through purgePhoto() (state, references,
     * directory and file checks). A purge that cannot complete leaves the discarded row as the recovery record for the
     * prune command. Must be called inside a transaction.
     */
    private function purgeAfterCommit(CoachPhoto $photo): void
    {
        DB::afterCommit(function () use ($photo): void {
            try {
                $this->purgePhoto($photo);
            } catch (\Throwable) {
                Log::warning('Coach photo purge deferred.', ['photo' => $photo->public_id]);
            }
        });
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function resolveStanding(User $lockedUser): CoachStanding
    {
        $profile = CoachProfile::query()
            ->where('user_id', $lockedUser->getKey())
            ->lockForUpdate()
            ->first();

        $draft = $profile === null
            ? CoachOnboardingDraft::query()
                ->where('user_id', $lockedUser->getKey())
                ->lockForUpdate()
                ->first()
            : null;

        return $this->access->stateFor($lockedUser, $profile, $draft);
    }

    /**
     * Photo management (contracts §5.1, §5.3): ManageDraftPhoto (draft) or ManageProfilePhoto (Active or Paused with
     * eligibility). Every other state gets the generic 403, never a cause. Public for the unlocked fast path of the
     * upload and discard routes; reserve, finalize and discardStaged() repeat it from the locked rows.
     *
     * @throws CoachException
     */
    public function requirePhotoCapability(CoachStanding $standing): void
    {
        $draftDenial = $this->access->denial($standing, CoachCapability::ManageDraftPhoto);
        $profileDenial = $this->access->denial($standing, CoachCapability::ManageProfilePhoto);

        if ($draftDenial === null || $profileDenial === null) {
            return;
        }

        // Both denied. The profile denial is always a 403 for all photo-incapable states.
        throw $profileDenial ?? CoachException::capabilityDenied();
    }

    private function extensionForMime(string $mime): string
    {
        return match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => throw new \InvalidArgumentException("Unsupported MIME type: {$mime}"),
        };
    }
}
