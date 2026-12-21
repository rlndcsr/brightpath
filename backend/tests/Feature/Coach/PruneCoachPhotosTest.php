<?php

namespace Tests\Feature\Coach;

use App\Coach\Photos\CoachPhotoDirectory;
use App\Coach\Photos\CoachPhotoStore;
use App\Enums\CoachPhotoState;
use App\Enums\CoachState;
use App\Models\CoachPhoto;
use App\Models\CoachProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Concerns\InteractsWithCoach;
use Tests\Support\PhotoDirectoryFixtures;
use Tests\TestCase;

/**
 * Service-level tests for the coach:photos:prune command (T024, C-1, M-4, quickstart §4).
 *
 * Covers the prune pipeline:
 *   1. --dry-run reports without deleting anything.
 *   2. Real run purges discarded unreferenced rows and their files.
 *   3. Old pending rows (> 1-hour liveness window) are retired under locks and purged.
 *   4. Young pending rows (≤ 1-hour window) and their files are never touched.
 *   5. Orphan files (no row in any state) are removed.
 *   6. Staged and attached rows and files are always left untouched.
 *   7. The marker file (C-1 safety decoy) survives every run.
 *   8. The command refuses and deletes nothing when directory validation fails.
 *
 * Uses the testing-kind photo disk and SQLite (:memory:) with RefreshDatabase.
 * Locking behaviour under concurrent access is covered by the MySQL suite (T044).
 */
class PruneCoachPhotosTest extends TestCase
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

    private function wipeDisk(): void
    {
        $this->emptyPhotoRootKeepingMarker(storage_path('framework/testing/disks/coach_photos'));
    }

    private function writeFile(string $filename): void
    {
        file_put_contents($this->directory->path($filename), str_repeat('x', 100));
    }

    private function insertPhoto(
        int $userId,
        string $publicId,
        CoachPhotoState $state,
        ?\DateTimeInterface $stateChangedAt = null,
    ): CoachPhoto {
        $filename = "{$publicId}.jpg";
        $id = DB::table('coach_photos')->insertGetId([
            'public_id' => $publicId,
            'user_id' => $userId,
            'state' => $state->value,
            'path' => $filename,
            'mime' => 'image/jpeg',
            'width' => 400,
            'height' => 400,
            'size_bytes' => 100,
            'state_changed_at' => $stateChangedAt ?? now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return CoachPhoto::query()->whereKey($id)->first();
    }

    // ─── 1. --dry-run ─────────────────────────────────────────────────────────

    public function test_dry_run_does_not_delete_discarded_row_or_file(): void
    {
        $user = $this->makeCoachAccount();
        $photo = $this->insertPhoto($user->getKey(), '01JGEABC1234567890ABCDEFMJ', CoachPhotoState::Discarded, now()->subHours(2));
        $this->writeFile($photo->path);

        $this->artisan('coach:photos:prune', ['--dry-run' => true])
            ->assertExitCode(0);

        $this->assertNotNull(CoachPhoto::query()->whereKey($photo->getKey())->first(), 'Dry run must not delete rows.');
        $this->assertTrue(file_exists($this->directory->path($photo->path)), 'Dry run must not delete files.');
    }

    public function test_dry_run_does_not_retire_old_pending_row(): void
    {
        $user = $this->makeCoachAccount();
        $photo = $this->insertPhoto($user->getKey(), '01JGEABC1234567890ABCDEFMJ', CoachPhotoState::Pending, now()->subHours(2));

        $this->artisan('coach:photos:prune', ['--dry-run' => true])
            ->assertExitCode(0);

        $this->assertSame(
            CoachPhotoState::Pending,
            CoachPhoto::query()->whereKey($photo->getKey())->first()->state,
            'Dry run must not retire old pending rows.'
        );
    }

    public function test_dry_run_does_not_delete_orphan_file(): void
    {
        $filename = '01JGEABC1234567890ABCDEFMJ.jpg';
        $this->writeFile($filename);

        $this->artisan('coach:photos:prune', ['--dry-run' => true])
            ->assertExitCode(0);

        $this->assertTrue(file_exists($this->directory->path($filename)), 'Dry run must not delete orphan files.');
    }

    // ─── 2. Real run: discarded unreferenced ───────────────────────────────────

    public function test_real_run_purges_discarded_unreferenced_row_and_file(): void
    {
        $user = $this->makeCoachAccount();
        $photo = $this->insertPhoto($user->getKey(), '01JGEABC1234567890ABCDEFMJ', CoachPhotoState::Discarded, now()->subHours(2));
        $this->writeFile($photo->path);

        $this->artisan('coach:photos:prune')->assertExitCode(0);

        $this->assertNull(CoachPhoto::query()->whereKey($photo->getKey())->first(), 'Discarded unreferenced row must be deleted.');
        $this->assertFalse(file_exists($this->directory->path($photo->path)), 'Discarded photo file must be deleted.');
    }

    public function test_real_run_skips_discarded_row_referenced_by_profile(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $profile = CoachProfile::query()->where('user_id', $user->getKey())->first();

        $photo = $this->insertPhoto($user->getKey(), '01JGEABC1234567890ABCDEFMJ', CoachPhotoState::Discarded, now()->subHours(2));
        $profile->forceFill(['photo_id' => $photo->getKey()])->save();

        $this->artisan('coach:photos:prune')->assertExitCode(0);

        $this->assertNotNull(CoachPhoto::query()->whereKey($photo->getKey())->first(), 'Discarded row referenced by a profile must not be deleted.');
    }

    // ─── 3. Real run: old pending retirement ──────────────────────────────────

    public function test_real_run_retires_old_pending_row_and_purges_it(): void
    {
        $user = $this->makeCoachAccount();
        $photo = $this->insertPhoto($user->getKey(), '01JGEABC1234567890ABCDEFMJ', CoachPhotoState::Pending, now()->subHours(2));
        $this->writeFile($photo->path);

        $this->artisan('coach:photos:prune')->assertExitCode(0);

        $this->assertNull(CoachPhoto::query()->whereKey($photo->getKey())->first(), 'Old pending row must be deleted after retirement.');
        $this->assertFalse(file_exists($this->directory->path($photo->path)), 'Old pending photo file must be deleted.');
    }

    // ─── 4. Liveness window: young pending left alone ────────────────────────

    public function test_real_run_leaves_young_pending_row_and_file_untouched(): void
    {
        $user = $this->makeCoachAccount();
        $photo = $this->insertPhoto($user->getKey(), '01JGEABC1234567890ABCDEFMJ', CoachPhotoState::Pending, now()->subMinutes(30));
        $this->writeFile($photo->path);

        $this->artisan('coach:photos:prune')->assertExitCode(0);

        $this->assertSame(
            CoachPhotoState::Pending,
            CoachPhoto::query()->whereKey($photo->getKey())->first()->state,
            'Pending rows within the 1-hour liveness window must not be retired.'
        );
        $this->assertTrue(file_exists($this->directory->path($photo->path)), 'In-progress pending file must not be deleted.');
    }

    // ─── 5. Orphan files ──────────────────────────────────────────────────────

    public function test_real_run_removes_orphan_file_with_no_db_row(): void
    {
        $filename = '01JGEABC1234567890ABCDEFMJ.jpg';
        $this->writeFile($filename);

        $this->artisan('coach:photos:prune')->assertExitCode(0);

        $this->assertFalse(file_exists($this->directory->path($filename)), 'Orphan file (no DB row in any state) must be deleted.');
    }

    public function test_real_run_does_not_remove_file_associated_with_staged_row(): void
    {
        $user = $this->makeCoachAccount();
        $photo = $this->insertPhoto($user->getKey(), '01JGEABC1234567890ABCDEFMJ', CoachPhotoState::Staged, now()->subHours(2));
        $this->writeFile($photo->path);

        $this->artisan('coach:photos:prune')->assertExitCode(0);

        $this->assertTrue(file_exists($this->directory->path($photo->path)), 'File of a staged photo must not be deleted as an orphan.');
    }

    // ─── 6. Staged and attached rows always untouched ─────────────────────────

    public function test_real_run_leaves_staged_row_and_file_untouched(): void
    {
        $user = $this->makeCoachAccount();
        $photo = $this->insertPhoto($user->getKey(), '01JGEABC1234567890ABCDEFMJ', CoachPhotoState::Staged, now()->subHours(2));
        $this->writeFile($photo->path);

        $this->artisan('coach:photos:prune')->assertExitCode(0);

        $this->assertSame(CoachPhotoState::Staged, CoachPhoto::query()->whereKey($photo->getKey())->first()->state, 'Staged rows must never be pruned.');
        $this->assertTrue(file_exists($this->directory->path($photo->path)), 'Staged photo file must not be deleted.');
    }

    public function test_real_run_leaves_attached_row_and_file_untouched(): void
    {
        $user = $this->makeCoachAccount();
        $photo = $this->insertPhoto($user->getKey(), '01JGEABC1234567890ABCDEFMJ', CoachPhotoState::Attached, now()->subHours(2));
        $this->writeFile($photo->path);

        $this->artisan('coach:photos:prune')->assertExitCode(0);

        $this->assertSame(CoachPhotoState::Attached, CoachPhoto::query()->whereKey($photo->getKey())->first()->state, 'Attached rows must never be pruned.');
        $this->assertTrue(file_exists($this->directory->path($photo->path)), 'Attached photo file must not be deleted.');
    }

    // ─── 7. Decoys survive ────────────────────────────────────────────────────

    public function test_marker_file_survives_real_run(): void
    {
        $markerPath = $this->directory->root.DIRECTORY_SEPARATOR.CoachPhotoDirectory::MARKER_NAME;
        $this->assertTrue(file_exists($markerPath), 'Marker must exist before the run.');

        $this->artisan('coach:photos:prune')->assertExitCode(0);

        $this->assertTrue(file_exists($markerPath), 'Marker file must survive the prune run.');
    }

    // ─── 8. Directory safety guard ───────────────────────────────────────────

    public function test_command_refuses_and_deletes_nothing_when_directory_validation_fails(): void
    {
        $user = $this->makeCoachAccount();
        $photo = $this->insertPhoto($user->getKey(), '01JGEABC1234567890ABCDEFMJ', CoachPhotoState::Discarded, now()->subHours(2));
        $this->writeFile($photo->path);

        // Inject a directory whose assertSafe() will fail (root does not match the expected
        // testing-kind location, so assertRootMatchesKind() throws).
        $badDir = CoachPhotoDirectory::forTest(
            storage_path('framework/testing/disks/coach_photos_prune_bad'),
        );
        $this->app->instance(CoachPhotoDirectory::class, $badDir);

        $this->artisan('coach:photos:prune')->assertFailed();

        // The discarded row and its file must be untouched.
        $this->assertNotNull(CoachPhoto::query()->whereKey($photo->getKey())->first(), 'Validation failure must leave rows untouched.');
        $this->assertTrue(file_exists($this->directory->path($photo->path)), 'Validation failure must leave files untouched.');
    }

    // ─── 9. Orphan sweep: file-level and database checks right before deletion (B4) ─

    public function test_orphan_sweep_never_deletes_unsafe_entries_with_matching_names(): void
    {
        $dirEntry = $this->directory->path('01JGEABC1234567890ABCDEFMJ.jpg');
        mkdir($dirEntry);
        file_put_contents($dirEntry.DIRECTORY_SEPARATOR.'inner.jpg', 'inner');
        $this->writeFile('01JGEABC1234567890ABCDEFMM.jpg'); // a genuine orphan
        file_put_contents($this->directory->root.DIRECTORY_SEPARATOR.'decoy.txt', 'decoy');

        $junctionCreated = false;
        $outside = $this->makeOutsideDirectory();
        file_put_contents($outside.DIRECTORY_SEPARATOR.'keep.jpg', 'outside');
        $junction = $this->directory->path('01JGEABC1234567890ABCDEFMK.jpg');
        if (PHP_OS_FAMILY === 'Windows') {
            exec(sprintf('mklink /J "%s" "%s" 2>NUL', $junction, $outside), $out, $rc);
            $junctionCreated = $rc === 0 && CoachPhotoDirectory::isLinkOrReparsePoint($junction);
        }

        $this->artisan('coach:photos:prune')->assertExitCode(0);

        $this->assertFileDoesNotExist($this->directory->path('01JGEABC1234567890ABCDEFMM.jpg'), 'A safe orphan is removed.');
        $this->assertFileExists($dirEntry.DIRECTORY_SEPARATOR.'inner.jpg', 'A matching-name directory survives intact.');
        $this->assertFileExists($this->directory->root.DIRECTORY_SEPARATOR.'decoy.txt');
        $this->assertFileExists($this->directory->root.DIRECTORY_SEPARATOR.CoachPhotoDirectory::MARKER_NAME);
        if ($junctionCreated) {
            $this->assertTrue(CoachPhotoDirectory::isLinkOrReparsePoint($junction), 'A matching-name junction survives.');
            $this->assertFileExists($outside.DIRECTORY_SEPARATOR.'keep.jpg', 'The junction target survives.');
        } else {
            $this->markTestIncomplete('UNTESTED: junction case (creation not permitted); directory case verified.');
        }
    }

    public function test_orphan_sweep_continues_after_a_failed_deletion(): void
    {
        $stuck = $this->directory->path('01JGEABC1234567890ABCDEFMJ.jpg');
        $this->writeFile('01JGEABC1234567890ABCDEFMJ.jpg');
        $this->writeFile('01JGEABC1234567890ABCDEFMK.jpg');
        $this->makeUndeletableOrSkip($stuck);
        Log::spy();

        try {
            $this->artisan('coach:photos:prune')->assertExitCode(0);
            $this->assertFileExists($stuck, 'An undeletable orphan stays in place.');
            $this->assertFileDoesNotExist($this->directory->path('01JGEABC1234567890ABCDEFMK.jpg'));
            Log::shouldHaveReceived('warning')->withArgs(
                fn (string $message, array $context) => $context === ['file' => '01JGEABC1234567890ABCDEFMJ.jpg']
            )->once();
        } finally {
            $this->restoreDeletable($stuck);
        }
    }

    public function test_orphan_sweep_rechecks_the_database_per_file_right_before_deletion(): void
    {
        $user = $this->makeCoachAccount();
        $names = ['01JGEABC1234567890ABCDEFMJ.jpg', '01JGEABC1234567890ABCDEFMK.jpg', '01JGEABC1234567890ABCDEFMM.jpg'];
        foreach ($names as $name) {
            $this->writeFile($name);
        }

        // Simulate rows that appear after the listing: when the sweep checks its first file, rows are inserted for
        // the others. A sweep that decided from a snapshot taken before the loop would delete all three files.
        $inserted = false;
        DB::listen(function ($query) use (&$inserted, $names, $user): void {
            if ($inserted || ! str_contains($query->sql, 'coach_photos') || ! str_contains($query->sql, 'exists')) {
                return;
            }
            $inserted = true;
            $checked = $query->bindings[0] ?? null;
            foreach ($names as $name) {
                if ($name !== $checked) {
                    $this->insertPhoto($user->getKey(), substr($name, 0, 26), CoachPhotoState::Staged);
                }
            }
        });

        $this->artisan('coach:photos:prune')->assertExitCode(0);

        $this->assertTrue($inserted, 'The per-file database check ran.');
        $surviving = array_values(array_filter($names, fn ($n) => file_exists($this->directory->path($n))));
        $this->assertCount(2, $surviving, 'Only the file checked before the rows appeared is deleted.');
        foreach ($surviving as $name) {
            $this->assertTrue(CoachPhoto::query()->where('path', $name)->exists(), 'Every surviving file has a row.');
        }
    }
}
