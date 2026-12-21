<?php

namespace Tests\Feature\Coach;

use App\Coach\Actions\DiscardOnboardingDraft;
use App\Coach\Actions\UpdateCoachProfile;
use App\Coach\CoachException;
use App\Coach\Photos\CoachPhotoDirectory;
use App\Coach\Photos\CoachPhotoStore;
use App\Enums\CoachPhotoState;
use App\Enums\CoachState;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachPhoto;
use App\Models\CoachProfile;
use App\Models\User;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithCoach;
use Tests\Support\CoachImageFixtures;
use Tests\Support\PhotoDirectoryFixtures;
use Tests\TestCase;

/**
 * The bounded retry of CoachPhotoStore::purgePhoto() (PURGE_ATTEMPTS = 3), exercised through Laravel's real
 * DB::transaction() retry loop with controlled error injection.
 *
 * DatabaseMigrations (in-memory SQLite) instead of RefreshDatabase: Laravel retries a transaction only at level 1 and
 * throws DeadlockException at a nested level, so the purge must not run inside a wrapping test transaction. The
 * database identity is checked before any migration runs.
 *
 * Errors are injected with DB::beforeExecuting(), so the targeted statement never runs: like a real deadlock victim,
 * the attempt fails at that statement and Laravel rolls the transaction back. The injected errors are QueryExceptions
 * carrying MySQL's deadlock text (retryable) or a generic I/O error (not retryable), classified by Laravel's own
 * concurrency-error detector.
 *
 * The account-first lock order of the purge (research R4) is checked here too: inside the purge's transaction the
 * owner's account row is locked before the photo row, and every caller runs the purge outside any transaction of its
 * own, so no caller holds a Coach lock when the purge takes the account lock. SQLite ignores FOR UPDATE, so these
 * tests prove the statement order and transaction nesting only; the blocking itself is proven by the MySQL worker
 * scenarios (PhotoConcurrencyTest).
 */
class CoachPhotoPurgeRetryTest extends TestCase
{
    use DatabaseMigrations, InteractsWithCoach, PhotoDirectoryFixtures;

    private const DEADLOCK = 'SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction';

    private const IO_ERROR = 'SQLSTATE[HY000]: General error: 10 disk I/O error';

    private CoachPhotoDirectory $directory;

    private CoachPhotoStore $store;

    private int $attempts = 0;

    /** Fail closed before migrate:fresh unless the connection is the in-memory SQLite test database. */
    protected function beforeRefreshingDatabase(): void
    {
        $default = config('database.default');
        $database = config("database.connections.{$default}.database");

        if ($default !== 'sqlite' || $database !== ':memory:') {
            $this->fail('CoachPhotoPurgeRetryTest runs only against in-memory SQLite.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->pinTestingPhotoDirectory();
        $this->emptyPhotoRootKeepingMarker(storage_path('framework/testing/disks/coach_photos'));
        $this->directory = CoachPhotoDirectory::forEnvironment();
        $this->directory->assertSafe();
        $this->store = app(CoachPhotoStore::class);

        Event::listen(TransactionBeginning::class, function (): void {
            $this->attempts++;
        });
    }

    protected function tearDown(): void
    {
        $this->emptyPhotoRootKeepingMarker(storage_path('framework/testing/disks/coach_photos'));
        parent::tearDown();
    }

    // ─── Fixtures and injection ───────────────────────────────────────────────

    private function discardedPhotoWithFile(): CoachPhoto
    {
        $photo = CoachPhoto::factory()->for($this->makeCoachAccount())->discarded()->create();
        file_put_contents($this->directory->path($photo->path), CoachImageFixtures::jpegBaseline(640, 640));

        return $photo;
    }

    private function file(CoachPhoto $photo): string
    {
        return $this->directory->path($photo->path);
    }

    /**
     * Fail the purge's photo-row lock (attempt start) or its row DELETE (after the file is deleted) with $message,
     * the first $times times. Returns the number of injected failures so far.
     */
    private function inject(string $statement, string $message, int $times): \ArrayObject
    {
        $count = new \ArrayObject(['injected' => 0]);

        DB::beforeExecuting(function (string $sql, array $bindings) use ($statement, $message, $times, $count): void {
            $isLock = str_starts_with($sql, 'select * from "coach_photos" where "coach_photos"."id" = ?');
            $isDelete = str_starts_with($sql, 'delete from "coach_photos"');

            if ((($statement === 'lock' && $isLock) || ($statement === 'delete' && $isDelete)) && $count['injected'] < $times) {
                $count['injected']++;

                throw new QueryException('sqlite', $sql, $bindings, new PDOException($message));
            }
        });

        return $count;
    }

    private function purge(CoachPhoto $photo): void
    {
        $this->assertSame(0, DB::transactionLevel(), 'The purge must start outside any transaction to be retried.');
        $this->attempts = 0;
        $this->store->purgePhoto($photo);
    }

    // ─── Retry ────────────────────────────────────────────────────────────────

    public function test_a_transient_deadlock_is_retried_and_the_purge_completes(): void
    {
        $photo = $this->discardedPhotoWithFile();
        $count = $this->inject('lock', self::DEADLOCK, 1);

        $this->purge($photo);

        $this->assertSame(1, $count['injected']);
        $this->assertSame(2, $this->attempts, 'One failed attempt, then one successful retry.');
        $this->assertNull($photo->fresh(), 'The row is deleted by the retry.');
        $this->assertFileDoesNotExist($this->file($photo));
    }

    public function test_a_non_retryable_error_is_not_retried_and_keeps_the_record_and_file(): void
    {
        $photo = $this->discardedPhotoWithFile();
        $count = $this->inject('lock', self::IO_ERROR, 3);

        try {
            $this->purge($photo);
            $this->fail('A non-retryable error must propagate.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('disk I/O error', $e->getMessage());
        }

        $this->assertSame(1, $count['injected']);
        $this->assertSame(1, $this->attempts, 'A non-concurrency error is never retried.');
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(CoachPhotoState::Discarded, $photo->fresh()->state);
        $this->assertFileExists($this->file($photo));
    }

    public function test_exhausted_retries_preserve_the_discarded_recovery_record(): void
    {
        $photo = $this->discardedPhotoWithFile();
        $count = $this->inject('lock', self::DEADLOCK, 99);

        try {
            $this->purge($photo);
            $this->fail('A deadlock on every attempt must propagate after the last attempt.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Deadlock found', $e->getMessage());
        }

        $this->assertSame(3, $count['injected']);
        $this->assertSame(3, $this->attempts, 'Exactly PURGE_ATTEMPTS attempts, no more.');
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(CoachPhotoState::Discarded, $photo->fresh()->state, 'The discarded row is the recovery record.');
        $this->assertFileExists($this->file($photo));
    }

    // ─── Recovery after the file was removed in a rolled-back attempt ─────────

    public function test_a_retry_completes_when_a_rolled_back_attempt_already_removed_the_file(): void
    {
        $photo = $this->discardedPhotoWithFile();
        $fileAtFailure = null;
        DB::beforeExecuting(function (string $sql) use ($photo, &$fileAtFailure): void {
            if ($fileAtFailure === null && str_starts_with($sql, 'delete from "coach_photos"')) {
                $fileAtFailure = is_file($this->file($photo));
            }
        });
        $count = $this->inject('delete', self::DEADLOCK, 1);

        $this->purge($photo);

        $this->assertFalse($fileAtFailure, 'Attempt 1 had deleted the file before its row DELETE failed.');
        $this->assertSame(1, $count['injected']);
        $this->assertSame(2, $this->attempts);
        $this->assertNull($photo->fresh(), 'The retry treats the confirmed absence as success and deletes the row.');
        $this->assertFileDoesNotExist($this->file($photo));
    }

    public function test_exhausted_retries_after_the_file_was_removed_keep_a_record_that_a_later_purge_converges(): void
    {
        $photo = $this->discardedPhotoWithFile();
        $count = $this->inject('delete', self::DEADLOCK, 3);

        try {
            $this->purge($photo);
            $this->fail('A deadlock on every row DELETE must propagate after the last attempt.');
        } catch (QueryException) {
            // expected
        }

        $this->assertSame(3, $count['injected']);
        $this->assertSame(3, $this->attempts);
        $this->assertSame(CoachPhotoState::Discarded, $photo->fresh()->state, 'The row survives as the recovery record.');
        $this->assertFileDoesNotExist($this->file($photo));

        // The injector is spent: a later purge (as the prune command would run) converges.
        $this->purge($photo->fresh());
        $this->assertSame(1, $this->attempts);
        $this->assertNull($photo->fresh());
    }

    // ─── The state and reference checks run again on every attempt ────────────

    /**
     * @return array<string, array{\Closure(CoachPhoto, CoachPhotoPurgeRetryTest): void, string}>
     */
    public static function changesBetweenAttempts(): array
    {
        return [
            'state changed back to attached' => [
                fn (CoachPhoto $photo) => DB::table('coach_photos')->where('id', $photo->id)
                    ->update(['state' => CoachPhotoState::Attached->value]),
                'state must be discarded',
            ],
            'now referenced by a profile' => [
                fn (CoachPhoto $photo) => CoachProfile::factory()->for($photo->user)->create(['photo_id' => $photo->id]),
                'referenced by a coach profile',
            ],
            'now referenced by a draft' => [
                fn (CoachPhoto $photo) => CoachOnboardingDraft::factory()->for($photo->user)->create(['photo_id' => $photo->id]),
                'referenced by an onboarding draft',
            ],
        ];
    }

    #[DataProvider('changesBetweenAttempts')]
    public function test_the_state_and_reference_checks_are_repeated_on_the_retry(\Closure $change, string $refusal): void
    {
        $photo = $this->discardedPhotoWithFile();
        $this->inject('lock', self::DEADLOCK, 1);

        // Between attempt 1's rollback and attempt 2, another transaction changes the photo (committed at level 0).
        $changed = false;
        Event::listen(TransactionRolledBack::class, function () use ($photo, $change, &$changed): void {
            if (! $changed && DB::transactionLevel() === 0) {
                $changed = true;
                $change($photo);
            }
        });

        try {
            $this->purge($photo);
            $this->fail('The retry must refuse a photo that is no longer purgeable.');
        } catch (\LogicException $e) {
            $this->assertStringContainsString($refusal, $e->getMessage());
        }

        $this->assertTrue($changed);
        $this->assertSame(2, $this->attempts, 'The refusal comes from the retry, and a LogicException is not retried.');
        $this->assertNotNull($photo->fresh(), 'The row is never deleted.');
        $this->assertFileExists($this->file($photo), 'The file is never deleted.');
    }

    // ─── Account-first lock order (R4) and purge callers ──────────────────────

    /** Record every statement and transaction start, with the transaction level at that moment. */
    private function recordStatements(): \ArrayObject
    {
        $log = new \ArrayObject;
        Event::listen(TransactionBeginning::class, function () use ($log): void {
            $log[] = ['begin', DB::transactionLevel()];
        });
        DB::beforeExecuting(function (string $sql) use ($log): void {
            $log[] = [$sql, DB::transactionLevel()];
        });

        return $log;
    }

    /**
     * Assert that every photo-row DELETE in $log ran in a purge transaction that is the outermost transaction (the
     * caller holds none, so no Coach lock) and that locked the owner's account row before the photo row. Returns the
     * number of purge transactions found.
     */
    private function assertEveryPurgeIsAccountFirst(\ArrayObject $log): int
    {
        $purges = 0;
        $segment = [];
        foreach ($log as [$statement, $level]) {
            if ($statement === 'begin') {
                $segment = [];

                continue;
            }
            $segment[] = $statement;
            if (! str_starts_with($statement, 'delete from "coach_photos"')) {
                continue;
            }

            $purges++;
            $this->assertSame(1, $level, 'The purge runs outside any caller transaction (no caller lock is held).');
            $account = $this->firstIndex($segment, 'select * from "users" where "users"."id" = ?');
            $photo = $this->firstIndex($segment, 'select * from "coach_photos" where "coach_photos"."id" = ?');
            $this->assertNotNull($account, 'The purge locks the owner account row.');
            $this->assertNotNull($photo, 'The purge locks the photo row.');
            $this->assertLessThan($photo, $account, 'The account row is locked before the photo row.');
            foreach (array_slice($segment, 0, $account) as $before) {
                $this->assertStringStartsWith('select "user_id" from "coach_photos"', $before,
                    'Only the unlocked owner lookup precedes the account lock.');
            }
        }

        return $purges;
    }

    private function firstIndex(array $statements, string $prefix): ?int
    {
        foreach ($statements as $i => $statement) {
            if (str_starts_with($statement, $prefix)) {
                return $i;
            }
        }

        return null;
    }

    private function photoWithFile(User $user, CoachPhotoState $state, array $attributes = []): CoachPhoto
    {
        $photo = CoachPhoto::factory()->for($user)->create(['state' => $state] + $attributes);
        file_put_contents($this->directory->path($photo->path), CoachImageFixtures::jpegBaseline(640, 640));

        return $photo;
    }

    public function test_the_purge_locks_the_owner_account_before_the_photo_row(): void
    {
        $photo = $this->discardedPhotoWithFile();
        $log = $this->recordStatements();

        $this->purge($photo);

        $this->assertSame(1, $this->assertEveryPurgeIsAccountFirst($log));
        $this->assertNull($photo->fresh());
        $this->assertFileDoesNotExist($this->file($photo));
    }

    public function test_every_retry_attempt_takes_the_account_lock_again(): void
    {
        $photo = $this->discardedPhotoWithFile();
        $this->inject('lock', self::DEADLOCK, 1);
        $accountLocks = 0;
        DB::beforeExecuting(function (string $sql) use (&$accountLocks): void {
            if (str_starts_with($sql, 'select * from "users" where "users"."id" = ?')) {
                $accountLocks++;
            }
        });

        $this->purge($photo);

        $this->assertSame(2, $this->attempts);
        $this->assertSame(2, $accountLocks, 'Each attempt locks the account row before the photo row.');
        $this->assertNull($photo->fresh());
    }

    public function test_a_photo_whose_owner_was_deleted_is_already_gone_and_the_purge_is_a_no_op(): void
    {
        $photo = $this->discardedPhotoWithFile();
        DB::table('users')->where('id', $photo->user_id)->delete(); // cascades to the photo row

        $this->purge($photo);

        $this->assertSame(1, $this->attempts);
        $this->assertNull($photo->fresh());
        $this->assertFileExists($this->file($photo), 'Only the prune orphan sweep removes an untracked file.');
    }

    public function test_finalize_purges_a_superseded_staged_photo_account_first_after_commit(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $first = $this->store->store($user, CoachImageFixtures::jpegBaseline(640, 640), 'image/jpeg', 640, 640);
        $log = $this->recordStatements();

        $this->store->store($user, CoachImageFixtures::jpegBaseline(640, 640), 'image/jpeg', 640, 640);

        $this->assertSame(1, $this->assertEveryPurgeIsAccountFirst($log));
        $this->assertNull($first->fresh());
        $this->assertFileDoesNotExist($this->file($first));
    }

    public function test_finalize_purges_a_refused_reservation_account_first_after_commit(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $lost = false;
        Event::listen(TransactionCommitted::class, function () use ($user, &$lost): void {
            if (! $lost) {
                $lost = true;
                DB::table('coach_profiles')->where('user_id', $user->id)->update(['restricted_at' => now()]);
            }
        });
        $log = $this->recordStatements();

        try {
            $this->store->store($user, CoachImageFixtures::jpegBaseline(640, 640), 'image/jpeg', 640, 640);
            $this->fail('Finalize must refuse a restricted Coach.');
        } catch (CoachException $e) {
            $this->assertSame(403, $e->getCode());
        }

        $this->assertSame(1, $this->assertEveryPurgeIsAccountFirst($log));
        $this->assertSame(0, CoachPhoto::query()->count());
        $this->assertSame([], $this->directory->listMatchingFiles());
    }

    public function test_a_replaced_profile_photo_is_purged_account_first_after_commit(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $old = $this->photoWithFile($user, CoachPhotoState::Attached);
        CoachProfile::query()->where('user_id', $user->id)->update(['photo_id' => $old->id]);
        $new = $this->photoWithFile($user, CoachPhotoState::Staged);
        $profile = CoachProfile::query()->where('user_id', $user->id)->sole();
        $log = $this->recordStatements();

        app(UpdateCoachProfile::class)->handle($user, ['revision' => $profile->revision, 'photo_id' => $new->public_id]);

        $this->assertSame(1, $this->assertEveryPurgeIsAccountFirst($log));
        $this->assertNull($old->fresh());
        $this->assertFileDoesNotExist($this->file($old));
        $this->assertSame(CoachPhotoState::Attached, $new->fresh()->state);
        $this->assertSame($new->id, $profile->fresh()->photo_id);
    }

    public function test_a_discarded_drafts_photo_is_purged_account_first_after_commit(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $draft = CoachOnboardingDraft::query()->where('user_id', $user->id)->sole();
        $photo = $this->photoWithFile($user, CoachPhotoState::Attached);
        $draft->forceFill(['photo_id' => $photo->id])->save();
        $log = $this->recordStatements();

        app(DiscardOnboardingDraft::class)->handle($user, ['draft_id' => $draft->public_id, 'revision' => $draft->fresh()->revision]);

        $this->assertSame(1, $this->assertEveryPurgeIsAccountFirst($log));
        $this->assertNull($photo->fresh());
        $this->assertFileDoesNotExist($this->file($photo));
    }

    public function test_the_prune_command_purges_account_first_outside_its_own_transactions(): void
    {
        $user = $this->makeCoachAccount();
        $stale = $this->photoWithFile($user, CoachPhotoState::Pending, ['state_changed_at' => now()->subHours(2)]);
        $discarded = $this->photoWithFile($this->makeCoachAccount(), CoachPhotoState::Discarded);
        $log = $this->recordStatements();

        $this->artisan('coach:photos:prune')->assertSuccessful();

        $this->assertSame(2, $this->assertEveryPurgeIsAccountFirst($log), 'Pass 1 (stale pending) and pass 2 (discarded).');
        $this->assertNull($stale->fresh());
        $this->assertNull($discarded->fresh());
        $this->assertSame([], $this->directory->listMatchingFiles());
    }
}
