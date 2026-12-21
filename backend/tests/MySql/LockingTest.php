<?php

namespace Tests\MySql;

use App\Coach\Actions\ActivateCoach;
use App\Coach\Actions\ChangeParticipation;
use App\Coach\Actions\CreateOnboardingDraft;
use App\Coach\Actions\DiscardOnboardingDraft;
use App\Coach\Actions\SaveOnboardingDraft;
use App\Coach\Actions\UpdateCoachProfile;
use App\Coach\CoachRestrictionService;
use App\Coach\Photos\CoachPhotoStore;
use App\Enums\CoachActorType;
use App\Enums\CoachCapability;
use App\Enums\CoachState;
use App\Enums\RestrictionReasonCategory;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachProfile;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithCoach;
use Tests\Support\CoachImageFixtures;

/**
 * Single-process supplementary locking tests for Coach writes (T043, B-2).
 *
 * These tests verify InnoDB-level locking behavior using two independent PDO
 * connections within a single PHP process. They complement the multi-process
 * concurrency tests in T044 (ActivationConcurrencyTest, etc.) by confirming:
 *
 *   1. All coach tables use the InnoDB engine (row-level locking and MVCC).
 *   2. Uncommitted writes are not visible to a concurrent reader (REPEATABLE READ).
 *   3. A held row lock on a user blocks a competing write on the same row.
 *   4. INSERT → ROLLBACK leaves the coach tables in their prior state.
 *   5. The user row lock + UNIQUE(user_id) guard together prevent duplicate
 *      coach_profile creation under concurrent access.
 *
 * The second PDO connection reads BRIGHTPATH_TEST_DB_PASSWORD from $_SERVER
 * (the same source as MySqlIsolationGuard). The password is used only to open
 * the connection and is never logged or included in exception messages.
 *
 * MySqlTestCase::setUp() calls migrate:fresh before every test.
 */
class LockingTest extends MySqlTestCase
{
    use InteractsWithCoach;

    private ?\PDO $secondPdo = null;

    protected function tearDown(): void
    {
        // Roll back any open transaction on the second connection and release its locks.
        if ($this->secondPdo !== null) {
            try {
                $this->secondPdo->rollBack();
            } catch (\Throwable) {
            }

            $this->secondPdo = null;
        }

        // Roll back any open transaction on the primary (Laravel) connection.
        try {
            DB::rollBack();
        } catch (\Throwable) {
        }

        parent::tearDown();
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function openSecondConnection(): \PDO
    {
        $password = (string) ($_SERVER['BRIGHTPATH_TEST_DB_PASSWORD'] ?? '');

        try {
            $pdo = new \PDO(
                'mysql:host=127.0.0.1;port=3306;dbname=brightpath_test;charset=utf8mb4',
                'brightpath_test',
                $password,
                [
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                    \PDO::ATTR_TIMEOUT => 5,
                    \PDO::ATTR_PERSISTENT => false,
                ],
            );
        } catch (\PDOException) {
            throw new \RuntimeException(
                'LockingTest: cannot open second connection to brightpath_test.'
            );
        }

        // Short lock-wait timeout so contention tests fail fast rather than hanging.
        $pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');

        return $pdo;
    }

    private function insertUser(string $email = 'test@example.com'): int
    {
        return DB::table('users')->insertGetId([
            'email' => $email,
            'password' => '$2y$04$usesomesillystringfore7hnbdA3FKunEXAMPLEKEYXXXXXXXXXXXXXXXXXX',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function insertPhoto(int $userId): int
    {
        return DB::table('coach_photos')->insertGetId([
            'public_id' => '01JGEABC1234567890ABCDEFMJ',
            'user_id' => $userId,
            'state' => 'staged',
            'path' => 'coach/01JGEABC1234567890ABCDEFMJ.jpg',
            'mime' => 'image/jpeg',
            'width' => 400,
            'height' => 400,
            'size_bytes' => 20480,
            'state_changed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // ─── InnoDB engine ────────────────────────────────────────────────────────

    public function test_all_coach_tables_use_innodb_engine(): void
    {
        $coachTables = [
            'coach_photos',
            'coach_profiles',
            'coach_onboarding_drafts',
            'coach_profile_languages',
            'coach_profile_learning_areas',
            'coach_profile_skills',
            'coach_status_events',
        ];

        foreach ($coachTables as $table) {
            $row = DB::selectOne(
                'SELECT ENGINE FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                [$table],
            );

            $this->assertNotNull($row, "Table {$table} not found in information_schema.");
            $this->assertSame(
                'InnoDB',
                $row->ENGINE,
                "Table {$table} must use InnoDB for row-level locking."
            );
        }
    }

    // ─── Transaction isolation (REPEATABLE READ) ──────────────────────────────

    public function test_uncommitted_coach_photo_not_visible_to_second_connection(): void
    {
        $userId = $this->insertUser();
        $this->secondPdo = $this->openSecondConnection();

        // Connection A (Laravel DB): begin transaction and insert a coach photo (not committed).
        DB::beginTransaction();

        DB::table('coach_photos')->insert([
            'public_id' => '01JGEABC1234567890ABCDEFMJ',
            'user_id' => $userId,
            'state' => 'staged',
            'path' => 'coach/photo.jpg',
            'mime' => 'image/jpeg',
            'width' => 400,
            'height' => 400,
            'size_bytes' => 20480,
            'state_changed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Connection B (second PDO): must not see the uncommitted row.
        $countBeforeCommit = (int) $this->secondPdo
            ->query('SELECT COUNT(*) FROM coach_photos')
            ->fetchColumn();

        $this->assertSame(0, $countBeforeCommit, 'Uncommitted coach_photo must not be visible to a second connection.');

        // Connection A: commit.
        DB::commit();

        // Connection B: now sees the row.
        $countAfterCommit = (int) $this->secondPdo
            ->query('SELECT COUNT(*) FROM coach_photos')
            ->fetchColumn();

        $this->assertSame(1, $countAfterCommit, 'Committed coach_photo must be visible to a second connection.');
    }

    public function test_uncommitted_coach_profile_not_visible_to_second_connection(): void
    {
        $userId = $this->insertUser();
        $this->secondPdo = $this->openSecondConnection();

        DB::beginTransaction();

        DB::table('coach_profiles')->insert([
            'user_id' => $userId,
            'headline' => 'Tutor',
            'introduction' => 'I teach.',
            'participation_status' => 'active',
            'activation_basis' => 'development',
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $countBefore = (int) $this->secondPdo
            ->query('SELECT COUNT(*) FROM coach_profiles')
            ->fetchColumn();

        $this->assertSame(0, $countBefore, 'Uncommitted coach_profile must not be visible to a second connection.');

        DB::rollBack();

        $countAfterRollback = (int) $this->secondPdo
            ->query('SELECT COUNT(*) FROM coach_profiles')
            ->fetchColumn();

        $this->assertSame(0, $countAfterRollback, 'Rolled-back coach_profile must not appear after rollback.');
    }

    // ─── Row lock contention ──────────────────────────────────────────────────

    public function test_user_row_lock_blocks_second_connection(): void
    {
        $userId = $this->insertUser();
        $this->secondPdo = $this->openSecondConnection();

        // Connection A: begin transaction and lock the user row.
        DB::beginTransaction();
        DB::table('users')->where('id', $userId)->lockForUpdate()->first();

        // Connection B: attempt to lock the same row with NOWAIT.
        // MySQL 8.0+ returns ER_LOCK_NOWAIT (3572) immediately if the row is already locked.
        $blocked = false;

        try {
            $this->secondPdo->beginTransaction();
            $this->secondPdo->prepare(
                'SELECT id FROM users WHERE id = ? FOR UPDATE NOWAIT'
            )->execute([$userId]);
        } catch (\PDOException $e) {
            // Only ER_LOCK_NOWAIT (3572) proves the row was locked; any other error is a test failure (M1).
            $this->assertSame(3572, (int) ($e->errorInfo[1] ?? 0),
                'Expected ER_LOCK_NOWAIT (3572); got SQLSTATE '.($e->errorInfo[0] ?? '?').' error '.($e->errorInfo[1] ?? '?'));
            $blocked = true;

            try {
                $this->secondPdo->rollBack();
            } catch (\Throwable) {
            }
        }

        $this->assertTrue($blocked, 'Second connection must be blocked from locking a user row held by connection A.');

        // Connection A: release the lock by committing.
        DB::commit();

        // Connection B: can now lock the row.
        try {
            $this->secondPdo->beginTransaction();
            $stmt = $this->secondPdo->prepare(
                'SELECT id FROM users WHERE id = ? FOR UPDATE'
            );
            $stmt->execute([$userId]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            $this->secondPdo->commit();

            $this->assertSame($userId, (int) $row['id'], 'Second connection must acquire the lock after connection A releases it.');
        } catch (\PDOException $e) {
            $this->fail('Second connection failed to lock user row after connection A released it: '.$e->getMessage());
        }
    }

    // ─── Transaction atomicity ────────────────────────────────────────────────

    public function test_coach_photo_insert_rollback_leaves_no_row(): void
    {
        $userId = $this->insertUser();

        DB::beginTransaction();
        $this->insertPhoto($userId);
        $this->assertSame(1, DB::table('coach_photos')->count());

        DB::rollBack();

        $this->assertSame(0, DB::table('coach_photos')->count(), 'Rolled-back coach_photo insert must leave no row.');
    }

    public function test_coach_profile_insert_rollback_leaves_no_row(): void
    {
        $userId = $this->insertUser();

        DB::beginTransaction();

        DB::table('coach_profiles')->insert([
            'user_id' => $userId,
            'headline' => 'Tutor',
            'introduction' => 'I teach.',
            'participation_status' => 'active',
            'activation_basis' => 'development',
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::rollBack();

        $this->assertSame(0, DB::table('coach_profiles')->count(), 'Rolled-back coach_profile insert must leave no row.');
    }

    public function test_coach_onboarding_draft_insert_rollback_leaves_no_row(): void
    {
        $userId = $this->insertUser();

        DB::beginTransaction();

        DB::table('coach_onboarding_drafts')->insert([
            'public_id' => '01JGEABC1234567890ABCDEFMJ',
            'user_id' => $userId,
            'current_step' => 1,
            'data' => json_encode(['schema_version' => 1]),
            'schema_version' => 1,
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::rollBack();

        $this->assertSame(0, DB::table('coach_onboarding_drafts')->count(), 'Rolled-back draft insert must leave no row.');
    }

    // ─── Lock + UNIQUE guard against duplicate coach_profile activation ───────

    public function test_user_lock_acquired_before_profile_creation(): void
    {
        $userId = $this->insertUser();
        $this->secondPdo = $this->openSecondConnection();

        // Simulate a coach activation attempt: connection A acquires the user row lock.
        DB::beginTransaction();
        $user = DB::table('users')->where('id', $userId)->lockForUpdate()->first();
        $this->assertNotNull($user, 'User row must be lockable before profile creation.');

        // While connection A holds the lock, connection B must not be able to lock the same row.
        $blocked = false;

        try {
            $this->secondPdo->beginTransaction();
            $this->secondPdo->prepare(
                'SELECT id FROM users WHERE id = ? FOR UPDATE NOWAIT'
            )->execute([$userId]);
        } catch (\PDOException $e) {
            $this->assertSame(3572, (int) ($e->errorInfo[1] ?? 0), 'Expected ER_LOCK_NOWAIT (3572).');
            $blocked = true;

            try {
                $this->secondPdo->rollBack();
            } catch (\Throwable) {
            }
        }

        $this->assertTrue($blocked, 'Second activation attempt must be blocked while the first holds the user lock.');

        // Connection A creates the profile and commits.
        DB::table('coach_profiles')->insert([
            'user_id' => $userId,
            'headline' => 'Tutor',
            'introduction' => 'I teach.',
            'participation_status' => 'active',
            'activation_basis' => 'development',
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::commit();

        // Connection B now retries. The UNIQUE(user_id) constraint on coach_profiles rejects the duplicate.
        try {
            $this->secondPdo->beginTransaction();
            $this->secondPdo->prepare(
                'SELECT id FROM users WHERE id = ? FOR UPDATE'
            )->execute([$userId]);

            $this->secondPdo->prepare(
                'INSERT INTO coach_profiles
                 (user_id, headline, introduction, participation_status, activation_basis, activated_at, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, NOW(), NOW(), NOW())'
            )->execute([$userId, 'Duplicate', 'Duplicate attempt.', 'active', 'development']);

            $this->secondPdo->commit();
            $this->fail('Second activation must be rejected by UNIQUE(user_id) on coach_profiles.');
        } catch (\PDOException $e) {
            $this->assertSame(1062, (int) ($e->errorInfo[1] ?? 0), 'Expected ER_DUP_ENTRY (1062) from UNIQUE(user_id).');
            try {
                $this->secondPdo->rollBack();
            } catch (\Throwable) {
            }

            // Only one coach_profile must exist.
            $this->assertSame(1, DB::table('coach_profiles')->count(), 'Exactly one coach_profile must exist after duplicate attempt.');
        }
    }

    // ─── Every Coach write takes the account lock first (supplementary, quickstart §3) ─

    /**
     * While a second connection holds the account row lock, each Coach write on the primary connection must time
     * out with ER_LOCK_WAIT_TIMEOUT (1205): it waited on the account lock. Nothing is committed.
     */
    public function test_every_coach_write_waits_on_the_account_lock(): void
    {
        $writes = [
            'create draft' => fn () => [$this->coachUser(CoachState::None),
                fn ($u) => app(CreateOnboardingDraft::class)->handle($u)],
            'save draft' => fn () => [$u = $this->coachUser(CoachState::Draft),
                fn ($u) => app(SaveOnboardingDraft::class)->handle($u, $this->draftInput($u) + ['step' => 1, 'fields' => ['headline' => 'Laravel coach']])],
            'discard draft' => fn () => [$u = $this->coachUser(CoachState::Draft),
                fn ($u) => app(DiscardOnboardingDraft::class)->handle($u, $this->draftInput($u))],
            'activate' => fn () => [$u = $this->completeDraftUser(),
                fn ($u) => app(ActivateCoach::class)->handle($u, $this->draftInput($u))],
            'update profile' => fn () => [$u = $this->coachUser(CoachState::Active),
                fn ($u) => app(UpdateCoachProfile::class)->handle($u, ['revision' => $this->profileOf($u)->revision, 'fields' => ['headline' => 'Laravel coach']])],
            'pause' => fn () => [$u = $this->coachUser(CoachState::Active),
                fn ($u) => app(ChangeParticipation::class)->handle($u, CoachCapability::Pause, ['status_revision' => $this->profileOf($u)->status_revision])],
            'resume' => fn () => [$u = $this->coachUser(CoachState::Paused),
                fn ($u) => app(ChangeParticipation::class)->handle($u, CoachCapability::Resume, ['status_revision' => $this->profileOf($u)->status_revision])],
            'deactivate' => fn () => [$u = $this->coachUser(CoachState::Active),
                fn ($u) => app(ChangeParticipation::class)->handle($u, CoachCapability::Deactivate, [])],
            'reactivate' => fn () => [$u = $this->coachUser(CoachState::Deactivated),
                fn ($u) => app(ChangeParticipation::class)->handle($u, CoachCapability::Reactivate, ['status_revision' => $this->profileOf($u)->status_revision])],
            'apply restriction' => fn () => [$u = $this->coachUser(CoachState::Active),
                fn ($u) => app(CoachRestrictionService::class)->apply($this->profileOf($u), RestrictionReasonCategory::Policy, CoachActorType::Administrator)],
            'lift restriction' => fn () => [$u = $this->coachUser(CoachState::Suspended),
                fn ($u) => app(CoachRestrictionService::class)->lift($this->profileOf($u), CoachActorType::Administrator)],
            'upload photo' => fn () => [$u = $this->coachUser(CoachState::Active),
                fn ($u) => app(CoachPhotoStore::class)->store($u, CoachImageFixtures::jpegBaseline(), 'image/jpeg', 640, 640)],
        ];

        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
        foreach ($writes as $name => $make) {
            [$user, $write] = $make();
            $before = $this->snapshot($user->id);
            $this->secondPdo = $this->openSecondConnection();
            $this->secondPdo->beginTransaction();
            $this->secondPdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE')->execute([$user->id]);

            try {
                $write($user->fresh());
                $this->fail("{$name}: the write must wait on the held account lock.");
            } catch (QueryException $e) {
                $this->assertSame(1205, (int) ($e->errorInfo[1] ?? 0), "{$name}: expected ER_LOCK_WAIT_TIMEOUT (1205).");
            } finally {
                $this->secondPdo->rollBack();
                $this->secondPdo = null;
            }
            $this->assertSame($before, $this->snapshot($user->id), "{$name}: nothing is committed.");
        }
    }

    private function coachUser(CoachState $state): User
    {
        $this->enableCoachActivationForMySql();
        $user = $this->makeCoach($state);
        $this->allowlistForCoachActivation($user->email);

        return $user;
    }

    private function completeDraftUser(): User
    {
        $this->enableCoachActivationForMySql();
        $user = $this->makeCompleteDraft();

        return $user;
    }

    private function enableCoachActivationForMySql(): void
    {
        // Pins the MySQL suite's photo root before the environment switch (InteractsWithCoach).
        $this->pinTestingPhotoDirectory();
        $this->app['env'] = 'local';
        config(['brightpath.dev_coach_activation' => true]);
    }

    private function draftInput(User $user): array
    {
        $draft = CoachOnboardingDraft::query()->where('user_id', $user->id)->sole();

        return ['draft_id' => $draft->public_id, 'revision' => $draft->revision];
    }

    private function profileOf(User $user): CoachProfile
    {
        return CoachProfile::query()->where('user_id', $user->id)->sole();
    }

    private function snapshot(int $userId): string
    {
        return json_encode([
            DB::table('coach_onboarding_drafts')->where('user_id', $userId)->get(['revision', 'data'])->all(),
            DB::table('coach_profiles')->where('user_id', $userId)->get(['revision', 'status_revision', 'participation_status', 'restricted_at'])->all(),
            DB::table('coach_photos')->where('user_id', $userId)->count(),
            DB::table('coach_status_events')->count(),
        ]);
    }
}
