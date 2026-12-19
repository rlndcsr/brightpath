<?php

namespace App\Console\Commands\Coach;

use App\Coach\Photos\CoachPhotoDirectory;
use App\Coach\Photos\CoachPhotoStore;
use App\Coach\Support\AccountLock;
use App\Enums\CoachPhotoState;
use App\Models\CoachPhoto;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Prune the coach photo directory and table (C-1 liveness, M-4 recoverable deletion).
 *
 * Three independent passes per run:
 *   1. Retire and purge abandoned pending uploads (liveness window: 1 hour).
 *   2. Purge discarded rows that are no longer referenced by a profile or draft.
 *   3. Remove orphan files — files on disk with no matching row in any state, re-checked per file.
 *
 * --dry-run reports what would be done without making any changes.
 *
 * Re-validates the directory at the start of every run. Any validation failure
 * is a hard stop; no rows or files are modified.
 */
final class PruneCoachPhotos extends Command
{
    protected $signature = 'coach:photos:prune
                            {--dry-run : Report what would be pruned without making any changes}';

    protected $description = 'Prune discarded coach photos, retired abandoned uploads, and orphan files.';

    // Dependencies resolved at run time (not at Artisan registration), so the command can be
    // registered in production without triggering CoachPhotoDirectory::forEnvironment() (UD-8).
    private CoachPhotoStore $store;

    private CoachPhotoDirectory $directory;

    public function handle(CoachPhotoStore $store, CoachPhotoDirectory $directory): int
    {
        $this->store = $store;
        $this->directory = $directory;

        try {
            $this->directory->assertSafe();
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        $this->retireAndPurgeOldPending($dryRun);
        $this->purgeDiscarded($dryRun);
        $this->removeOrphanFiles($dryRun);

        return self::SUCCESS;
    }

    // ─── Pass 1: Retire and purge stale pending uploads ───────────────────────

    private function retireAndPurgeOldPending(bool $dryRun): void
    {
        $staleAt = now()->subHour();

        $old = CoachPhoto::query()
            ->where('state', CoachPhotoState::Pending->value)
            ->where('state_changed_at', '<', $staleAt)
            ->get();

        foreach ($old as $photo) {
            if ($dryRun) {
                $this->line("[dry-run] Would retire and purge pending: {$photo->public_id}");

                continue;
            }

            $this->attemptRetireAndPurge($photo, $staleAt);
        }
    }

    private function attemptRetireAndPurge(CoachPhoto $photo, \DateTimeInterface $staleAt): void
    {
        $retired = DB::transaction(function () use ($photo, $staleAt): ?CoachPhoto {
            AccountLock::forUpdate($photo->user_id);

            // Re-read under lock: a concurrent store() may have finalized this row between
            // the initial query and now, or another prune worker may have already retired it.
            $fresh = CoachPhoto::query()
                ->whereKey($photo->getKey())
                ->where('state', CoachPhotoState::Pending->value)
                ->where('state_changed_at', '<', $staleAt)
                ->lockForUpdate()
                ->first();

            if ($fresh === null) {
                return null;
            }

            // Eloquent, not query builder (R8).
            $fresh->state = CoachPhotoState::Discarded;
            $fresh->state_changed_at = now();
            $fresh->save();

            return $fresh;
        });

        if ($retired === null) {
            return;
        }

        // Re-fetch to get the committed Discarded state before calling purgePhoto().
        $discarded = CoachPhoto::query()->whereKey($retired->getKey())->first();
        if ($discarded === null) {
            return;
        }

        try {
            $this->store->purgePhoto($discarded);
        } catch (\LogicException) {
            // Referenced by a profile or draft: skip; pass 2 will retry after the reference is released.
        } catch (\RuntimeException) {
            Log::warning('Coach photo purge deferred.', ['photo' => $discarded->public_id]);
        }
    }

    // ─── Pass 2: Purge unreferenced discarded rows ────────────────────────────

    private function purgeDiscarded(bool $dryRun): void
    {
        $discarded = CoachPhoto::query()
            ->where('state', CoachPhotoState::Discarded->value)
            ->get();

        foreach ($discarded as $photo) {
            if ($dryRun) {
                $this->line("[dry-run] Would purge discarded: {$photo->public_id}");

                continue;
            }

            try {
                $this->store->purgePhoto($photo);
            } catch (\LogicException) {
                // Referenced: leave in place for the next run.
            } catch (\RuntimeException) {
                Log::warning('Coach photo purge deferred.', ['photo' => $photo->public_id]);
            }
        }
    }

    // ─── Pass 3: Remove orphan files ──────────────────────────────────────────

    private function removeOrphanFiles(bool $dryRun): void
    {
        // Re-validate the root at the start of the sweep batch (R10 step 7).
        try {
            $this->directory->assertSafe();
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return;
        }

        foreach ($this->directory->listMatchingFiles() as $filename) {
            // Database condition re-checked per file, right before deletion: no row in any state. The store
            // reserves the row before it creates the file, so a file without a row at this point is an orphan.
            if (CoachPhoto::query()->where('path', $filename)->exists()) {
                continue;
            }

            if ($dryRun) {
                $this->line("[dry-run] Would delete orphan file: {$filename}");

                continue;
            }

            try {
                // File-level checks run inside deleteFile(), immediately before unlink() (R10 step 5).
                $this->directory->deleteFile($filename);
            } catch (\RuntimeException|\InvalidArgumentException) {
                // Unsafe or undeletable entry (for example replaced by a link after listing): left in place.
                Log::warning('Coach photo orphan sweep skipped an entry.', ['file' => $filename]);
            }
        }
    }
}
