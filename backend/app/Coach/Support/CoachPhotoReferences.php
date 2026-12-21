<?php

namespace App\Coach\Support;

use App\Coach\CoachException;
use App\Coach\Photos\CoachPhotoStore;
use App\Enums\CoachPhotoState;
use App\Models\CoachPhoto;
use App\Models\User;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;
use Throwable;

/**
 * Photo reference changes made by the domain actions inside their account-locked transaction (research R10,
 * "Attachment, replacement and removal"; data-model §9).
 *
 * - Attach: the photo is loaded by public ID and the locked account's user ID, locked, and must be staged; it
 *   becomes attached. Anything else is 409 "This photo can't be used. Upload it again." and changes nothing.
 * - Discard and retire: the photo row is locked and set discarded (terminal); its purge is scheduled after commit
 *   through CoachPhotoStore, the only component that touches the photo directory. A purge that cannot complete is
 *   logged with the public ID only and left to the prune command; the discarded row is the recovery record.
 *
 * Photo rows are locked after the account and the profile or draft (research R4). Writes are Eloquent saves only.
 */
final class CoachPhotoReferences
{
    private const ULID_PATTERN = '/^[0-9A-HJKMNP-TV-Z]{26}$/';

    /**
     * The store, and through it the photo directory, is resolved only when a purge runs. The directory refuses
     * environments without an approved location (production until UD-8), and that refusal belongs to operations that
     * touch files, not to every action that can change a photo reference (research R10, C-1).
     */
    public function __construct(private readonly Container $container) {}

    /**
     * @throws CoachException 409 when the ID is not a staged photo of this account
     */
    public function attachStaged(User $lockedAccount, string $publicId): CoachPhoto
    {
        $this->assertInTransaction();

        $photo = preg_match(self::ULID_PATTERN, $publicId) === 1
            ? CoachPhoto::query()
                ->where('user_id', $lockedAccount->getKey())
                ->where('public_id', $publicId)
                ->lockForUpdate()
                ->first()
            : null;

        // The exact comparison also guards against case-insensitive collations.
        if ($photo === null || $photo->public_id !== $publicId || $photo->state !== CoachPhotoState::Staged) {
            throw CoachException::photoUnusable();
        }

        $this->moveTo($photo, CoachPhotoState::Attached);

        return $photo;
    }

    /**
     * Set the photo discarded (if it is not already) and purge it after commit.
     */
    public function discard(?int $photoId): void
    {
        $this->assertInTransaction();

        if ($photoId === null) {
            return;
        }

        $photo = CoachPhoto::query()->whereKey($photoId)->lockForUpdate()->first();

        if ($photo !== null && $photo->state !== CoachPhotoState::Discarded) {
            $this->retire($photo);
        }
    }

    /**
     * Retire every staged photo of the account (B-1): called by every successful draft save, profile save,
     * activation and draft discard, after the photo that the same save attaches has become attached.
     */
    public function retireStaged(User $lockedAccount): void
    {
        $this->assertInTransaction();

        CoachPhoto::query()
            ->where('user_id', $lockedAccount->getKey())
            ->where('state', CoachPhotoState::Staged->value)
            ->lockForUpdate()
            ->get()
            ->each(fn (CoachPhoto $photo) => $this->retire($photo));
    }

    private function retire(CoachPhoto $photo): void
    {
        $this->moveTo($photo, CoachPhotoState::Discarded);

        DB::afterCommit(function () use ($photo) {
            try {
                $this->container->make(CoachPhotoStore::class)->purgePhoto($photo);
            } catch (Throwable) {
                // Includes a refused photo directory: the discarded row stays as the recovery record (M-4).
                Log::warning('Coach photo purge deferred.', ['photo' => $photo->public_id]);
            }
        });
    }

    private function moveTo(CoachPhoto $photo, CoachPhotoState $state): void
    {
        $photo->state = $state;
        $photo->state_changed_at = now();
        $photo->save();
    }

    private function assertInTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Coach photo references change only inside the account-locked transaction.');
        }
    }
}
