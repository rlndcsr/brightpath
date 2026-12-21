<?php

namespace Tests\Feature\Coach;

use App\Coach\CoachException;
use App\Coach\Photos\CoachPhotoDirectory;
use App\Coach\Photos\CoachPhotoStore;
use App\Coach\Support\AccountLock;
use App\Coach\Support\CoachPhotoReferences;
use App\Enums\CoachPhotoState;
use App\Enums\CoachState;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachPhoto;
use App\Models\CoachProfile;
use App\Models\User;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithCoach;
use Tests\Support\CoachImageFixtures;
use Tests\Support\PhotoDirectoryFixtures;
use Tests\TestCase;

/**
 * Service-level tests for CoachPhotoStore (TR-009, FR-053 to FR-063, B-1, M-3, M-4, R10, S4/S6).
 *
 * Tests the full reserve → exclusive write → finalize pipeline and the purge helper.
 *
 * Uses the testing-sqlite photo directory (storage/framework/testing/disks/coach_photos) and
 * SQLite (:memory:) with RefreshDatabase.
 *
 * Note on afterCommit:
 *   In Laravel 13, DB::afterCommit() callbacks DO run under RefreshDatabase: the testing transaction manager ignores
 *   the wrapping test transaction and runs them when the store's own transaction commits. The after-commit purges
 *   (a superseded staged photo, and a reservation discarded by a failed authorization re-check at finalize) therefore
 *   run in these tests, and their results (row and file removed, or the discarded row kept as the recovery record)
 *   are asserted here. purgePhoto() runs nested inside the test transaction here, so its bounded retry is not
 *   exercised; CoachPhotoPurgeRetryTest covers the retry without a wrapping transaction.
 *
 * Note on capability loss between reservation and finalization (section 6):
 *   Covered here only, single-process: the loss (account suspension or Coach restriction) is committed right after
 *   the reservation commits. The MySQL concurrency suite does not cover it; its suspension scenario
 *   (RestrictionConcurrencyTest) refuses the upload at reservation, before any file is written.
 *
 * Note on late finalize and supersession (409 when the reservation is no longer pending at finalize):
 *   Late finalize after the prune retired the reservation (T022) is covered here, single-process: the retirement is
 *   committed right after the reservation commits and before the file is written, either by the real prune command
 *   (which then also purges the row) or as the state the prune's first pass commits when its purge is deferred. No
 *   MySQL worker scenario covers it. Supersession by a newer upload is covered here sequentially (section 2) and under
 *   real concurrency by PhotoConcurrencyTest::test_upload_finalize_against_a_newer_upload, which accepts both the
 *   interleaved outcome (409) and the sequential one. The prune command's own rules are in PruneCoachPhotosTest.
 */
class CoachPhotoStoreTest extends TestCase
{
    use InteractsWithCoach, PhotoDirectoryFixtures, RefreshDatabase;

    private CoachPhotoDirectory $directory;

    private CoachPhotoStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->wipeDisk();
        $this->directory = CoachPhotoDirectory::forEnvironment();
        $this->directory->assertSafe();

        $this->store = app(CoachPhotoStore::class);
    }

    protected function tearDown(): void
    {
        $this->wipeDisk();
        parent::tearDown();
    }

    /** Remove every entry from the SQLite suite's root, keeping only the marker file (never follows a junction). */
    private function wipeDisk(): void
    {
        $this->emptyPhotoRootKeepingMarker(storage_path('framework/testing/disks/coach_photos'));
    }

    private function imageBytes(string $mime = 'image/jpeg'): string
    {
        return match ($mime) {
            'image/jpeg' => CoachImageFixtures::jpegBaseline(640, 640),
            'image/png' => CoachImageFixtures::pngPalette(640, 640),
            'image/webp' => CoachImageFixtures::webpLossy(640, 640),
            default => CoachImageFixtures::jpegBaseline(640, 640),
        };
    }

    // ─── 1. Happy path: reserve → write → finalize ────────────────────────────

    public function test_store_returns_staged_photo_for_draft_user(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $bytes = $this->imageBytes('image/jpeg');

        $photo = $this->store->store($user, $bytes, 'image/jpeg', 640, 640);

        $this->assertInstanceOf(CoachPhoto::class, $photo);
        $this->assertSame(CoachPhotoState::Staged, $photo->state);
        $this->assertSame('image/jpeg', $photo->mime);
        $this->assertSame(640, $photo->width);
        $this->assertSame(640, $photo->height);
        $this->assertSame((int) $user->getKey(), (int) $photo->user_id);
        $this->assertNotEmpty($photo->public_id, 'public_id must be set.');
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $photo->public_id);
    }

    public function test_store_returns_staged_photo_for_active_profile_user(): void
    {
        $user = $this->makeCoach(CoachState::Active);

        $photo = $this->store->store($user, $this->imageBytes(), 'image/jpeg', 640, 640);

        $this->assertSame(CoachPhotoState::Staged, $photo->state);
    }

    public function test_store_returns_staged_photo_for_paused_profile_user(): void
    {
        $user = $this->makeCoach(CoachState::Paused);

        $photo = $this->store->store($user, $this->imageBytes(), 'image/jpeg', 640, 640);

        $this->assertSame(CoachPhotoState::Staged, $photo->state);
    }

    public function test_store_writes_exactly_one_file_to_the_photo_directory(): void
    {
        $user = $this->makeCoach(CoachState::Draft);

        $this->store->store($user, $this->imageBytes(), 'image/jpeg', 640, 640);

        $files = $this->directory->listMatchingFiles();
        $this->assertCount(1, $files, 'Exactly one photo file must exist in the testing disk.');
    }

    public function test_store_records_size_bytes_matching_the_written_file(): void
    {
        $user = $this->makeCoach(CoachState::Draft);

        $photo = $this->store->store($user, $this->imageBytes(), 'image/jpeg', 640, 640);

        $this->assertGreaterThan(0, $photo->size_bytes);

        $files = $this->directory->listMatchingFiles();
        $this->assertCount(1, $files);
        $this->assertSame((int) filesize($this->directory->path($files[0])), $photo->size_bytes, 'size_bytes must equal the actual file size.');
    }

    public function test_store_path_matches_public_id(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $bytes = $this->imageBytes('image/jpeg');

        $photo = $this->store->store($user, $bytes, 'image/jpeg', 640, 640);

        // The file name must be derived from the public_id.
        $this->assertStringStartsWith($photo->public_id.'.', $photo->path);
        $this->assertTrue(
            file_exists($this->directory->path($photo->path)),
            "The file at path '{$photo->path}' must exist on the testing disk."
        );
    }

    public function test_store_records_png_mime_correctly(): void
    {
        $user = $this->makeCoach(CoachState::Draft);

        $photo = $this->store->store($user, $this->imageBytes('image/png'), 'image/png', 640, 640);

        $this->assertSame('image/png', $photo->mime);
        $this->assertStringEndsWith('.png', $photo->path);
    }

    public function test_store_sets_state_changed_at_to_now(): void
    {
        $user = $this->makeCoach(CoachState::Draft);

        $before = now()->subSecond();
        $photo = $this->store->store($user, $this->imageBytes(), 'image/jpeg', 640, 640);
        $after = now()->addSecond();

        $this->assertTrue(
            $photo->state_changed_at->between($before, $after),
            'state_changed_at must be set at the time of finalization.'
        );
    }

    // ─── 2. Retirement of previous upload states ──────────────────────────────

    public function test_pending_photo_is_retired_when_new_upload_starts(): void
    {
        $user = $this->makeCoach(CoachState::Draft);

        // Insert a pending row directly (simulating an in-progress upload whose reserve already ran).
        $pendingId = DB::table('coach_photos')->insertGetId([
            'public_id' => '01JGEABC1234567890ABCDEFMJ',
            'user_id' => $user->getKey(),
            'state' => 'pending',
            'path' => '01JGEABC1234567890ABCDEFMJ.jpg',
            'mime' => 'image/jpeg',
            'width' => 400,
            'height' => 400,
            'size_bytes' => 20480,
            'state_changed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->store->store($user, $this->imageBytes(), 'image/jpeg', 640, 640);

        $pending = CoachPhoto::query()->whereKey($pendingId)->first();
        $this->assertSame(
            CoachPhotoState::Discarded,
            $pending->state,
            'The in-progress pending row must be retired (set to discarded) during reserve.'
        );
    }

    public function test_staged_photo_is_retired_and_purged_when_new_upload_finalizes(): void
    {
        $user = $this->makeCoach(CoachState::Draft);

        $first = $this->store->store($user, $this->imageBytes(), 'image/jpeg', 640, 640);
        $firstFile = $this->photoFile($first);
        $this->assertFileExists($firstFile);

        $second = $this->store->store($user, $this->imageBytes(), 'image/jpeg', 640, 640);

        // Discarded in finalize(), then purged after commit through purgePhoto() (Laravel 13 runs afterCommit
        // callbacks under RefreshDatabase once the action's own transaction commits).
        $this->assertNull(CoachPhoto::query()->whereKey($first->getKey())->first(),
            'The superseded staged photo must be discarded and purged after commit.');
        $this->assertFileDoesNotExist($firstFile);
        $this->assertFileExists($this->photoFile($second));
        $this->assertSame(CoachPhotoState::Staged, $second->fresh()->state);
    }

    public function test_at_most_one_staged_photo_per_account_after_multiple_uploads(): void
    {
        $user = $this->makeCoach(CoachState::Draft);

        $this->store->store($user, $this->imageBytes(), 'image/jpeg', 640, 640);
        $this->store->store($user, $this->imageBytes(), 'image/jpeg', 640, 640);
        $this->store->store($user, $this->imageBytes(), 'image/jpeg', 640, 640);

        $staged = CoachPhoto::query()
            ->where('user_id', $user->getKey())
            ->where('state', CoachPhotoState::Staged->value)
            ->count();

        $this->assertSame(1, $staged, 'At most one staged photo per account must exist after multiple uploads.');
    }

    public function test_different_users_staged_photos_are_independent(): void
    {
        $userA = $this->makeCoach(CoachState::Draft, ['email' => 'a@example.com']);
        $userB = $this->makeCoach(CoachState::Draft, ['email' => 'b@example.com']);

        $photoA = $this->store->store($userA, $this->imageBytes(), 'image/jpeg', 640, 640);
        $photoB = $this->store->store($userB, $this->imageBytes(), 'image/jpeg', 640, 640);

        $this->assertSame(CoachPhotoState::Staged, CoachPhoto::query()->whereKey($photoA->getKey())->first()->state);
        $this->assertSame(CoachPhotoState::Staged, CoachPhoto::query()->whereKey($photoB->getKey())->first()->state);
    }

    // ─── 3. Capability checks ─────────────────────────────────────────────────

    public function test_capability_denied_when_user_has_no_coach_state(): void
    {
        $user = $this->makeCoachAccount();

        $this->expectException(CoachException::class);
        $this->expectExceptionCode(403);

        $this->store->store($user, $this->imageBytes(), 'image/jpeg', 640, 640);
    }

    public function test_capability_denied_when_profile_is_suspended(): void
    {
        $user = $this->makeCoach(CoachState::Suspended);

        $this->expectException(CoachException::class);
        $this->expectExceptionCode(403);

        $this->store->store($user, $this->imageBytes(), 'image/jpeg', 640, 640);
    }

    public function test_capability_denied_when_profile_is_deactivated(): void
    {
        $user = $this->makeCoach(CoachState::Deactivated);

        $this->expectException(CoachException::class);
        $this->expectExceptionCode(403);

        $this->store->store($user, $this->imageBytes(), 'image/jpeg', 640, 640);
    }

    public function test_capability_denied_when_profile_ineligible(): void
    {
        $user = $this->makeCoach(CoachState::Ineligible);

        $this->expectException(CoachException::class);
        $this->expectExceptionCode(403);

        $this->store->store($user, $this->imageBytes(), 'image/jpeg', 640, 640);
    }

    // ─── 4. Write failure leaves previous photos unchanged ────────────────────

    public function test_write_failure_discards_pending_reservation_and_leaves_previous_staged_unchanged(): void
    {
        $user = $this->makeCoach(CoachState::Draft);

        // Upload the first photo (creates a staged photo).
        $firstStaged = $this->store->store($user, $this->imageBytes(), 'image/jpeg', 640, 640);
        $this->assertSame(CoachPhotoState::Staged, $firstStaged->state);

        // Create a CoachPhotoStore wired to a directory that cannot write files.
        // The store accepts a directory override for testing (injected via constructor argument).
        $unwritableDir = $this->makeUnwritableDirectory();

        try {
            $storeWithBadDir = app(CoachPhotoStore::class, ['directory' => $unwritableDir]);
            $storeWithBadDir->store($user, $this->imageBytes(), 'image/jpeg', 640, 640);
            $this->fail('Expected a RuntimeException for write failure.');
        } catch (\RuntimeException) {
            // The reservation made in the reserve step must be discarded.
            $pendingRows = CoachPhoto::query()
                ->where('user_id', $user->getKey())
                ->where('state', CoachPhotoState::Pending->value)
                ->count();

            $this->assertSame(0, $pendingRows, 'The failed reservation must be discarded, not left as pending.');

            // The previous staged photo must be unchanged.
            $this->assertSame(
                CoachPhotoState::Staged,
                CoachPhoto::query()->whereKey($firstStaged->getKey())->first()->state,
                'The previous staged photo must be unchanged after a write failure.'
            );
        }
    }

    // ─── 5. purgePhoto(): purge order and safety rules ────────────────────────

    public function test_purge_deletes_file_and_row_for_discarded_unreferenced_photo(): void
    {
        $user = $this->makeCoachAccount();

        $filename = '01JGEABC1234567890ABCDEFMJ.jpg';
        file_put_contents($this->directory->path($filename), $this->imageBytes());

        $photo = CoachPhoto::forceCreate([
            'user_id' => $user->getKey(),
            'state' => CoachPhotoState::Discarded->value,
            'path' => $filename,
            'mime' => 'image/jpeg',
            'width' => 400,
            'height' => 400,
            'size_bytes' => 20480,
            'state_changed_at' => now(),
        ]);

        $this->store->purgePhoto($photo);

        $this->assertNull(
            CoachPhoto::query()->whereKey($photo->getKey())->first(),
            'The photo row must be deleted by purgePhoto().'
        );
        $this->assertFalse(
            file_exists($this->directory->path($filename)),
            'The photo file must be deleted by purgePhoto().'
        );
    }

    public function test_purge_absent_file_is_treated_as_safe_absence(): void
    {
        $user = $this->makeCoachAccount();

        // No file on disk — absent file must not throw.
        $photo = CoachPhoto::forceCreate([
            'user_id' => $user->getKey(),
            'state' => CoachPhotoState::Discarded->value,
            'path' => '01JGEABC1234567890ABCDEFMJ.jpg',
            'mime' => 'image/jpeg',
            'width' => 400,
            'height' => 400,
            'size_bytes' => 20480,
            'state_changed_at' => now(),
        ]);

        $this->store->purgePhoto($photo);

        $this->assertNull(CoachPhoto::query()->whereKey($photo->getKey())->first(), 'Row must be deleted even if the file was absent.');
    }

    public function test_purge_refuses_staged_photo(): void
    {
        $user = $this->makeCoachAccount();
        $photo = CoachPhoto::forceCreate([
            'user_id' => $user->getKey(),
            'state' => CoachPhotoState::Staged->value,
            'path' => '01JGEABC1234567890ABCDEFMJ.jpg',
            'mime' => 'image/jpeg',
            'width' => 400,
            'height' => 400,
            'size_bytes' => 20480,
            'state_changed_at' => now(),
        ]);

        $this->expectException(\LogicException::class);

        $this->store->purgePhoto($photo);
    }

    public function test_purge_refuses_attached_photo(): void
    {
        $user = $this->makeCoachAccount();
        $photo = CoachPhoto::forceCreate([
            'user_id' => $user->getKey(),
            'state' => CoachPhotoState::Attached->value,
            'path' => '01JGEABC1234567890ABCDEFMJ.jpg',
            'mime' => 'image/jpeg',
            'width' => 400,
            'height' => 400,
            'size_bytes' => 20480,
            'state_changed_at' => now(),
        ]);

        $this->expectException(\LogicException::class);

        $this->store->purgePhoto($photo);
    }

    public function test_purge_refuses_pending_photo(): void
    {
        $user = $this->makeCoachAccount();
        $photo = CoachPhoto::forceCreate([
            'user_id' => $user->getKey(),
            'state' => CoachPhotoState::Pending->value,
            'path' => '01JGEABC1234567890ABCDEFMJ.jpg',
            'mime' => 'image/jpeg',
            'width' => 400,
            'height' => 400,
            'size_bytes' => 20480,
            'state_changed_at' => now(),
        ]);

        $this->expectException(\LogicException::class);

        $this->store->purgePhoto($photo);
    }

    public function test_purge_refuses_photo_referenced_by_coach_profile(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $profile = CoachProfile::query()->where('user_id', $user->getKey())->first();

        // Attach a photo to the profile by creating a discarded row (the RESTRICT FK on photo_id still holds).
        $photo = CoachPhoto::forceCreate([
            'user_id' => $user->getKey(),
            'state' => CoachPhotoState::Discarded->value,
            'path' => '01JGEABC1234567890ABCDEFMJ.jpg',
            'mime' => 'image/jpeg',
            'width' => 400,
            'height' => 400,
            'size_bytes' => 20480,
            'state_changed_at' => now(),
        ]);

        // Wire the profile's photo_id to this photo.
        $profile->forceFill(['photo_id' => $photo->getKey()])->save();

        // purgePhoto must refuse because the photo is referenced by coach_profiles.photo_id.
        $this->expectException(\LogicException::class);

        $this->store->purgePhoto($photo);
    }

    public function test_purge_refuses_photo_referenced_by_draft(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $draft = CoachOnboardingDraft::query()->where('user_id', $user->getKey())->first();

        $photo = CoachPhoto::forceCreate([
            'user_id' => $user->getKey(),
            'state' => CoachPhotoState::Discarded->value,
            'path' => '01JGEABC1234567890ABCDEFMJ.jpg',
            'mime' => 'image/jpeg',
            'width' => 400,
            'height' => 400,
            'size_bytes' => 20480,
            'state_changed_at' => now(),
        ]);

        $draft->forceFill(['photo_id' => $photo->getKey()])->save();

        // purgePhoto must refuse because the photo is referenced by coach_onboarding_drafts.photo_id.
        $this->expectException(\LogicException::class);

        $this->store->purgePhoto($photo);
    }

    public function test_purge_is_idempotent_for_already_deleted_row(): void
    {
        // If the row was already deleted (by a concurrent prune, for example), purgePhoto must not throw.
        $user = $this->makeCoachAccount();
        $photo = CoachPhoto::forceCreate([
            'user_id' => $user->getKey(),
            'state' => CoachPhotoState::Discarded->value,
            'path' => '01JGEABC1234567890ABCDEFMJ.jpg',
            'mime' => 'image/jpeg',
            'width' => 400,
            'height' => 400,
            'size_bytes' => 20480,
            'state_changed_at' => now(),
        ]);

        // Delete the row directly to simulate a concurrent purge.
        $this->assertSame(1, DB::table('coach_photos')->where('id', $photo->getKey())->delete());

        // A second purge on the now-missing row must not throw.
        $this->store->purgePhoto($photo);

        $this->assertTrue(true, 'purgePhoto() on an already-deleted row must be a no-op.');
    }

    public function test_purge_preserves_discarded_row_as_retry_record_when_path_is_invalid(): void
    {
        $user = $this->makeCoachAccount();

        // Create a discarded photo with an invalid path (does not match the ULID filename pattern).
        // purgePhoto() must throw RuntimeException after rolling back the transaction; the row
        // must be preserved so the next prune run can retry (R10, M-4).
        $photo = CoachPhoto::forceCreate([
            'user_id' => $user->getKey(),
            'state' => CoachPhotoState::Discarded->value,
            'path' => 'invalid_path.txt',
            'mime' => 'image/jpeg',
            'width' => 400,
            'height' => 400,
            'size_bytes' => 100,
            'state_changed_at' => now(),
        ]);

        $threw = false;
        try {
            $this->store->purgePhoto($photo);
        } catch (\RuntimeException) {
            $threw = true;
        }

        $this->assertTrue($threw, 'purgePhoto() must throw RuntimeException for an invalid path.');
        $this->assertNotNull(
            CoachPhoto::query()->whereKey($photo->getKey())->first(),
            'Discarded row must be preserved as retry record when the file path is invalid.',
        );
    }

    public function test_purge_refuses_and_preserves_row_when_directory_validation_fails(): void
    {
        $user = $this->makeCoachAccount();

        $photo = CoachPhoto::forceCreate([
            'user_id' => $user->getKey(),
            'state' => CoachPhotoState::Discarded->value,
            'path' => '01JGEABC1234567890ABCDEFMJ.jpg',
            'mime' => 'image/jpeg',
            'width' => 400,
            'height' => 400,
            'size_bytes' => 20480,
            'state_changed_at' => now(),
        ]);

        // Wire the store to a directory that cannot pass assertSafe() (nonexistent root, no marker).
        $storeWithBadDir = app(CoachPhotoStore::class, ['directory' => $this->makeUnwritableDirectory()]);

        $threw = false;
        try {
            $storeWithBadDir->purgePhoto($photo);
        } catch (\RuntimeException) {
            $threw = true;
        }

        $this->assertTrue($threw, 'purgePhoto() must throw RuntimeException when directory validation fails.');
        $this->assertNotNull(
            CoachPhoto::query()->whereKey($photo->getKey())->first(),
            'Discarded row must be preserved as retry record when directory validation fails.',
        );
    }

    // ─── 5b. File-level checks immediately before deletion (B4, R10 step 5) ─────

    private function discardedPhotoAt(string $filename): CoachPhoto
    {
        return CoachPhoto::forceCreate([
            'user_id' => $this->makeCoachAccount()->getKey(),
            'state' => CoachPhotoState::Discarded->value,
            'path' => $filename,
            'mime' => 'image/jpeg',
            'width' => 400,
            'height' => 400,
            'size_bytes' => 100,
            'state_changed_at' => now(),
        ]);
    }

    public function test_purge_failed_deletion_keeps_the_discarded_row_and_a_retry_converges(): void
    {
        $filename = '01JGEABC1234567890ABCDEFMJ.jpg';
        $file = $this->directory->path($filename);
        file_put_contents($file, $this->imageBytes());
        $photo = $this->discardedPhotoAt($filename);
        $this->makeUndeletableOrSkip($file);

        try {
            $this->store->purgePhoto($photo);
            $this->fail('A failed deletion must throw.');
        } catch (\RuntimeException) {
            // expected
        } finally {
            $this->restoreDeletable($file);
        }

        $this->assertSame(CoachPhotoState::Discarded, $photo->fresh()->state, 'The discarded row is the retry record.');
        $this->assertFileExists($file);

        // Retry after the cause is removed: file and row are both gone.
        $this->store->purgePhoto($photo->fresh());
        $this->assertNull($photo->fresh());
        $this->assertFileDoesNotExist($file);
    }

    public function test_purge_refuses_a_directory_at_the_photo_path_and_keeps_the_row(): void
    {
        $filename = '01JGEABC1234567890ABCDEFMJ.jpg';
        $dir = $this->directory->path($filename);
        mkdir($dir);
        file_put_contents($dir.DIRECTORY_SEPARATOR.'inner.jpg', 'inner');
        $photo = $this->discardedPhotoAt($filename);

        try {
            $this->store->purgePhoto($photo);
            $this->fail('A directory at the photo path must be refused.');
        } catch (\RuntimeException) {
            // expected
        }

        $this->assertSame(CoachPhotoState::Discarded, $photo->fresh()->state);
        $this->assertFileExists($dir.DIRECTORY_SEPARATOR.'inner.jpg', 'Nothing inside the directory is deleted.');
    }

    public function test_purge_refuses_a_junction_at_the_photo_path_and_keeps_the_row(): void
    {
        $filename = '01JGEABC1234567890ABCDEFMJ.jpg';
        $outside = $this->makeOutsideDirectory();
        file_put_contents($outside.DIRECTORY_SEPARATOR.'keep.jpg', 'outside');
        $link = $this->directory->path($filename);
        $this->makeJunctionOrSkip($link, $outside);
        $photo = $this->discardedPhotoAt($filename);

        try {
            $this->store->purgePhoto($photo);
            $this->fail('A junction at the photo path must be refused.');
        } catch (\RuntimeException) {
            // expected
        }

        $this->assertSame(CoachPhotoState::Discarded, $photo->fresh()->state);
        $this->assertTrue(CoachPhotoDirectory::isLinkOrReparsePoint($link), 'The junction is never removed by a purge.');
        $this->assertFileExists($outside.DIRECTORY_SEPARATOR.'keep.jpg', 'The junction target is untouched.');
    }

    public function test_purge_refuses_a_symlink_at_the_photo_path_and_keeps_the_row(): void
    {
        $filename = '01JGEABC1234567890ABCDEFMJ.jpg';
        $outside = $this->makeOutsideDirectory().DIRECTORY_SEPARATOR.'keep.jpg';
        file_put_contents($outside, 'outside');
        $link = $this->directory->path($filename);
        $this->makeSymlinkOrSkip($outside, $link);
        $photo = $this->discardedPhotoAt($filename);

        try {
            $this->store->purgePhoto($photo);
            $this->fail('A symlink at the photo path must be refused.');
        } catch (\RuntimeException) {
            // expected
        }

        $this->assertSame(CoachPhotoState::Discarded, $photo->fresh()->state);
        $this->assertFileExists($outside);
    }

    // ─── 6. discarded is terminal ─────────────────────────────────────────────

    public function test_discarded_state_persists_after_subsequent_upload_by_same_user(): void
    {
        $user = $this->makeCoach(CoachState::Draft);

        $first = $this->store->store($user, $this->imageBytes(), 'image/jpeg', 640, 640);

        // Make the superseded photo's purge impossible: its file is replaced by a directory of the same name, which
        // the file-level checks refuse. The discarded row must stay as the recovery record.
        $firstFile = $this->photoFile($first);
        unlink($firstFile);
        mkdir($firstFile);
        try {
            $this->store->store($user, $this->imageBytes(), 'image/jpeg', 640, 640);
            $this->assertSame(CoachPhotoState::Discarded, $first->fresh()->state,
                'A purge refused by the file-level checks keeps the discarded row.');
            $this->assertDirectoryExists($firstFile, 'A directory is never deleted.');

            // A third upload must not change the terminal state back.
            $this->store->store($user, $this->imageBytes(), 'image/jpeg', 640, 640);
            $this->assertSame(CoachPhotoState::Discarded, $first->fresh()->state,
                'discarded is a terminal state; a subsequent upload must not change it.');
            $this->assertSame(1, CoachPhoto::query()->where('user_id', $user->id)
                ->where('state', CoachPhotoState::Staged->value)->count());
        } finally {
            @rmdir($firstFile);
        }
    }

    // ─── 6. Capability lost between reservation and finalization (US5 scenario 10, R10) ──────

    /**
     * @return array<string, array{\Closure(User): void, string}>
     */
    public static function capabilityLosses(): array
    {
        return [
            'account suspended' => [
                fn ($user) => DB::table('users')->where('id', $user->getKey())->update(['status' => 'suspended']),
                CoachException::accountUnavailable()->getMessage(),
            ],
            'coach restricted' => [
                fn ($user) => DB::table('coach_profiles')->where('user_id', $user->getKey())->update(['restricted_at' => now()]),
                CoachException::capabilityDenied()->getMessage(),
            ],
        ];
    }

    /**
     * Apply $loss once, right after the reservation's transaction commits and before the file is written and
     * finalized: the capability is lost between reservation and finalization. Returns a holder for the reservation.
     */
    private function loseCapabilityAfterReservation(User $user, \Closure $loss): \ArrayObject
    {
        $seen = new \ArrayObject;
        Event::listen(TransactionCommitted::class, function () use ($user, $loss, $seen): void {
            if (isset($seen['reservation'])) {
                return;
            }
            $seen['reservation'] = CoachPhoto::query()->where('user_id', $user->getKey())
                ->where('state', CoachPhotoState::Pending->value)->sole();
            $loss($user);
            Assert::assertFalse(
                DB::table('users')->where('id', $user->getKey())->value('status') === 'active'
                && DB::table('coach_profiles')->where('user_id', $user->getKey())->whereNull('restricted_at')->exists(),
                'The capability loss must have been applied.',
            );
        });
        CoachPhoto::updating(function (CoachPhoto $photo) use ($seen): void {
            if ($photo->state === CoachPhotoState::Discarded && ! isset($seen['file_at_discard'])) {
                $seen['file_at_discard'] = is_file($this->directory->path($photo->path));
            }
        });

        return $seen;
    }

    /** A photo row of $state with a real file in the testing root. */
    private function photoWithFile(User $user, CoachPhotoState $state): CoachPhoto
    {
        $photo = CoachPhoto::factory()->for($user)->state(['state' => $state])->create();
        file_put_contents($this->directory->path($photo->path), $this->imageBytes());

        return $photo;
    }

    #[DataProvider('capabilityLosses')]
    public function test_capability_lost_before_finalize_returns_403_discards_and_purges_only_the_reservation(
        \Closure $loss,
        string $message,
    ): void {
        $user = $this->makeCoach(CoachState::Active);
        $attached = $this->photoWithFile($user, CoachPhotoState::Attached);
        CoachProfile::query()->where('user_id', $user->id)->update(['photo_id' => $attached->id]);
        $staged = $this->photoWithFile($user, CoachPhotoState::Staged);
        $other = $this->makeCoach(CoachState::Draft);
        $othersStaged = $this->photoWithFile($other, CoachPhotoState::Staged);
        $before = $this->directory->listMatchingFiles();
        $seen = $this->loseCapabilityAfterReservation($user, $loss);

        try {
            $this->store->store($user, $this->imageBytes(), 'image/jpeg', 640, 640);
            $this->fail('Finalize must refuse an account that lost the photo capability.');
        } catch (CoachException $e) {
            $this->assertSame(403, $e->getCode());
            $this->assertSame($message, $e->getMessage());
        }

        // The reservation was discarded under the locks, the discard committed, and the after-commit purge removed
        // the row and its file.
        $reservation = $seen['reservation'];
        $this->assertTrue($seen['file_at_discard'] ?? false, 'The reservation file existed when finalize discarded it.');
        $this->assertNull($reservation->fresh(), 'The discarded reservation was purged after commit.');
        $this->assertFileDoesNotExist($this->directory->path($reservation->path));
        $this->assertSame(0, CoachPhoto::query()->where('state', CoachPhotoState::Pending->value)->count());

        // Nothing else changed.
        $this->assertSame($before, $this->directory->listMatchingFiles());
        $this->assertSame(CoachPhotoState::Attached, $attached->fresh()->state);
        $this->assertSame($attached->id, CoachProfile::query()->where('user_id', $user->id)->value('photo_id'));
        $this->assertSame(CoachPhotoState::Staged, $staged->fresh()->state);
        $this->assertSame(CoachPhotoState::Staged, $othersStaged->fresh()->state);
        $this->assertSame(3, CoachPhoto::query()->count());
    }

    #[DataProvider('capabilityLosses')]
    public function test_capability_loss_cleanup_failure_keeps_a_discarded_recovery_record_that_cannot_be_attached(
        \Closure $loss,
        string $message,
    ): void {
        Log::spy();
        $user = $this->makeCoach(CoachState::Active);
        $seen = $this->loseCapabilityAfterReservation($user, $loss);
        $file = null;

        // When finalize discards the reservation, make its file undeletable so the after-commit purge fails.
        CoachPhoto::updating(function (CoachPhoto $photo) use (&$file): void {
            if ($photo->state === CoachPhotoState::Discarded && $file === null) {
                $file = $this->directory->path($photo->path);
                $this->makeUndeletableOrSkip($file);
            }
        });

        try {
            $this->store->store($user, $this->imageBytes(), 'image/jpeg', 640, 640);
            $this->fail('Finalize must refuse an account that lost the photo capability.');
        } catch (CoachException $e) {
            $this->assertSame(403, $e->getCode());
            $this->assertSame($message, $e->getMessage());
        } finally {
            if ($file !== null) {
                $this->restoreDeletable($file);
            }
        }

        $reservation = $seen['reservation']->fresh();
        $this->assertNotNull($reservation, 'A failed purge keeps the row as the recovery record.');
        $this->assertSame(CoachPhotoState::Discarded, $reservation->state, 'The discarded state survived the commit.');
        $this->assertFileExists($file);
        Log::shouldHaveReceived('warning')->with('Coach photo purge deferred.', ['photo' => $reservation->public_id])->once();

        // No stale operation can attach (or resurrect) the discarded reservation.
        // Restore the capability first, so only the photo's state can refuse the attach.
        DB::table('users')->where('id', $user->id)->update(['status' => 'active']);
        DB::table('coach_profiles')->where('user_id', $user->id)->update(['restricted_at' => null]);
        try {
            DB::transaction(fn () => app(CoachPhotoReferences::class)
                ->attachStaged(AccountLock::forUpdate($user), $reservation->public_id));
            $this->fail('A discarded photo must never be attached.');
        } catch (CoachException $e) {
            $this->assertSame(409, $e->getCode());
        }
        $this->assertSame(CoachPhotoState::Discarded, $reservation->fresh()->state);
        $this->assertNull(CoachProfile::query()->where('user_id', $user->id)->value('photo_id'));

        // The recovery record converges through the prune command.
        $this->artisan('coach:photos:prune')->assertSuccessful();
        $this->assertNull($reservation->fresh());
        $this->assertFileDoesNotExist($file);
    }

    // ─── 7. Late finalize after the prune retired the reservation (T022, R10) ──

    /**
     * @return array<string, array{bool}>
     */
    public static function lateFinalizeRetirements(): array
    {
        return [
            'retired and purged by the prune command before the write' => [true],
            'retired by the prune, its purge deferred' => [false],
        ];
    }

    #[DataProvider('lateFinalizeRetirements')]
    public function test_late_finalize_after_the_prune_retired_the_reservation_returns_409_and_converges(
        bool $purgedBeforeWrite,
    ): void {
        // Unrelated photos and references that must survive unchanged: the uploader's attached (profile) and staged
        // photos, and another account's staged photo and draft-attached photo.
        $user = $this->makeCoach(CoachState::Active);
        $attached = $this->photoWithFile($user, CoachPhotoState::Attached);
        CoachProfile::query()->where('user_id', $user->id)->update(['photo_id' => $attached->id]);
        $staged = $this->photoWithFile($user, CoachPhotoState::Staged);
        $other = $this->makeCoach(CoachState::Draft);
        $othersStaged = $this->photoWithFile($other, CoachPhotoState::Staged);
        $othersAttached = $this->photoWithFile($other, CoachPhotoState::Attached);
        CoachOnboardingDraft::query()->where('user_id', $other->id)->update(['photo_id' => $othersAttached->id]);
        $profileBefore = CoachProfile::query()->where('user_id', $user->id)->sole()->only(['photo_id', 'revision']);
        $filesBefore = $this->directory->listMatchingFiles();

        // Right after the reservation commits, and before the file is written, the prune retires the reservation.
        $seen = new \ArrayObject;
        Event::listen(TransactionCommitted::class, function () use ($user, $purgedBeforeWrite, $seen): void {
            if (isset($seen['reservation'])) {
                return;
            }
            $reservation = CoachPhoto::query()->where('user_id', $user->id)
                ->where('state', CoachPhotoState::Pending->value)->sole();
            $seen['reservation'] = $reservation;

            if ($purgedBeforeWrite) {
                // Past the liveness window: the real prune retires the row under the locks and purges it (no file yet).
                DB::table('coach_photos')->where('id', $reservation->id)->update(['state_changed_at' => now()->subHours(2)]);
                $seen['prune_exit'] = Artisan::call('coach:photos:prune');
                Assert::assertNull($reservation->fresh(), 'The prune retired and purged the reservation.');
            } else {
                // The state the prune's first pass commits when its purge is deferred: discarded, row kept.
                $reservation->state = CoachPhotoState::Discarded;
                $reservation->state_changed_at = now();
                $reservation->save();
                Assert::assertSame(CoachPhotoState::Discarded, $reservation->fresh()->state);
            }
            Assert::assertFileDoesNotExist($this->directory->path($reservation->path), 'Retired before the write.');
        });

        try {
            $this->store->store($user, $this->imageBytes(), 'image/jpeg', 640, 640);
            $this->fail('A finalize after the reservation was retired must be refused.');
        } catch (CoachException $e) {
            $this->assertSame(409, $e->getCode());
            $this->assertSame(CoachException::photoUnusable()->getMessage(), $e->getMessage());
        }

        $this->assertTrue(isset($seen['reservation']), 'The retirement ran between reservation and finalize.');
        if ($purgedBeforeWrite) {
            $this->assertSame(0, $seen['prune_exit']);
        }
        $reservation = $seen['reservation'];
        $lateFile = $this->directory->path($reservation->path);

        // The late write completed, but finalize staged and attached nothing.
        $this->assertFileExists($lateFile, 'The late write completed after the retirement.');
        if ($purgedBeforeWrite) {
            $this->assertNull($reservation->fresh(), 'No row: the late file is an orphan.');
        } else {
            $this->assertSame(CoachPhotoState::Discarded, $reservation->fresh()->state, 'Discarded is terminal.');
        }
        $this->assertSame(0, CoachPhoto::query()->where('state', CoachPhotoState::Pending->value)->count());
        $this->assertSame([$staged->id], CoachPhoto::query()->where('user_id', $user->id)
            ->where('state', CoachPhotoState::Staged->value)->pluck('id')->all());
        $this->assertSame([$attached->id], CoachPhoto::query()->where('user_id', $user->id)
            ->where('state', CoachPhotoState::Attached->value)->pluck('id')->all());
        $this->assertSame($profileBefore, CoachProfile::query()->where('user_id', $user->id)->sole()->only(['photo_id', 'revision']));

        // The existing recovery mechanism converges: the prune purges the discarded row and its file, or sweeps the
        // orphan file.
        $this->artisan('coach:photos:prune')->assertSuccessful();
        $this->assertNull($reservation->fresh());
        $this->assertFileDoesNotExist($lateFile);
        $this->assertEqualsCanonicalizing($filesBefore, $this->directory->listMatchingFiles());

        // Unrelated photos and references unchanged.
        $this->assertSame(CoachPhotoState::Attached, $attached->fresh()->state);
        $this->assertSame(CoachPhotoState::Staged, $staged->fresh()->state);
        $this->assertSame(CoachPhotoState::Staged, $othersStaged->fresh()->state);
        $this->assertSame(CoachPhotoState::Attached, $othersAttached->fresh()->state);
        $this->assertSame($attached->id, CoachProfile::query()->where('user_id', $user->id)->value('photo_id'));
        $this->assertSame($othersAttached->id, CoachOnboardingDraft::query()->where('user_id', $other->id)->value('photo_id'));
        $this->assertSame(4, CoachPhoto::query()->count());
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Return a CoachPhotoDirectory pointing to a path that cannot be written to.
     * Used to trigger the write-failure path in the store.
     * The root path has deeply nested non-existent parents so file_put_contents() fails.
     */
    private function makeUnwritableDirectory(): CoachPhotoDirectory
    {
        return CoachPhotoDirectory::forTest(
            storage_path('framework/testing/disks/coach_photos_unwritable/deeply/nested/nonexistent'),
        );
    }
}
