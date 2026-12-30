<?php

namespace Tests\MySql;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\MySql\Support\ConcurrencyAssertions;
use Tests\MySql\Support\WorkerHarness;

/**
 * Worker harness self-tests (T042, B-2, M4).
 *
 * - A worker bootstraps (autoload, application, isolation guard) and the holder protocol works end to end.
 * - Server-confirmed contention: a contender that must wait on the held lock is observed waiting by MySQL.
 * - Timeout and cleanup on this platform: a holder that is never released is terminated by the harness timeout; its
 *   process no longer exists and MySQL has released its row lock. Workers are started without a shell, so the
 *   terminated process is the worker itself.
 */
class WorkerBootstrapTest extends MySqlTestCase
{
    use ConcurrencyAssertions;

    public function test_holder_bootstraps_locks_and_releases(): void
    {
        $user = User::factory()->create();

        $run = $this->contend(['lock' => 'account', 'id' => $user->id], [], 0);

        $this->assertNotNull($run['holder']['locked_at']);
        $this->assertGreaterThanOrEqual($run['holder']['locked_at'], $run['holder']['released_at']);
    }

    public function test_a_contender_is_observed_waiting_by_the_server(): void
    {
        $user = User::factory()->create();

        // suspend-account takes the account lock (research R4); it must wait for the holder.
        $run = $this->contend(['lock' => 'account', 'id' => $user->id],
            [['action' => 'suspend-account', 'params' => ['user_id' => $user->id]]]);

        $this->assertGreaterThanOrEqual(1, $run['evidence']['waiters_observed']);
        $this->assertSame('suspended', $user->fresh()->status);
    }

    public function test_workers_are_spawned_without_a_shell(): void
    {
        $this->requireWorkers();
        $user = User::factory()->create();
        $this->contend(['lock' => 'account', 'id' => $user->id], [], 0);

        foreach (WorkerHarness::lastPids() as $pid) {
            $this->assertGreaterThan(0, $pid);
            $this->assertFalse(WorkerHarness::pidIsRunning($pid), "Worker {$pid} must have exited.");
        }
    }

    /**
     * Regression (2026-12-30): PHPUnit applies value="false" as an empty string, and Windows drops empty variables from
     * a child's environment, so a worker read those keys from backend/.env. No value given to a worker may be empty,
     * and every activation setting is forced off, whatever this process holds.
     */
    public function test_the_child_environment_forces_the_activation_settings_and_holds_no_empty_value(): void
    {
        $probe = 'BRIGHTPATH_HARNESS_EMPTY_PROBE';
        $_SERVER[$probe] = '';
        putenv("{$probe}=");
        try {
            $env = WorkerHarness::childEnvironment();
        } finally {
            unset($_SERVER[$probe]);
            putenv($probe);
        }

        $this->assertSame([], array_keys(array_filter($env, fn (string $v) => $v === '')), 'No empty value.');
        $this->assertSame(WorkerHarness::EMPTY_VALUE, $env[$probe]);
        $this->assertSame('testing', $env['APP_ENV']);
        $this->assertSame('false', $env['BRIGHTPATH_DEV_REGISTRATION']);
        $this->assertSame('false', $env['BRIGHTPATH_DEV_COACH_ACTIVATION']);
        $this->assertSame(WorkerHarness::EMPTY_VALUE, $env['BRIGHTPATH_DEV_COACH_ACCOUNTS']);
        $this->assertSame('false', $env['BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION']);
        $this->assertSame('array', $env['MAIL_MAILER']);
    }

    /**
     * The parent is pinned too (phpunit.mysql.xml <server>), and the baseline check every worker runs before READY
     * refuses any activation setting that is not the forced one.
     */
    public function test_the_forced_configuration_check_passes_here_and_refuses_each_leaked_setting(): void
    {
        foreach (['BRIGHTPATH_DEV_REGISTRATION', 'BRIGHTPATH_DEV_COACH_ACTIVATION', 'BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION'] as $key) {
            $this->assertFalse($_SERVER[$key] ?? null, "{$key} is pinned in \$_SERVER.");
        }
        WorkerHarness::assertForcedWorkerConfiguration($this->app);

        $leaks = [
            'brightpath.dev_registration' => true,
            'brightpath.dev_coach_activation' => true,
            'brightpath.dev_coach_accounts' => 'coach-leak@example.com',
            'brightpath.local_standard_coach_activation' => true,
        ];
        foreach ($leaks as $key => $value) {
            $original = config($key);
            config([$key => $value]);
            try {
                WorkerHarness::assertForcedWorkerConfiguration($this->app);
                $this->fail("{$key} must be refused.");
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString($key, $e->getMessage());
                $this->assertStringNotContainsString('coach-leak', $e->getMessage(), 'Settings only, never values.');
            } finally {
                config([$key => $original]);
            }
        }
    }

    public function test_timeout_terminates_the_worker_and_mysql_releases_its_lock(): void
    {
        $this->requireWorkers();
        $user = User::factory()->create();

        try {
            WorkerHarness::holdUntilTimeout('account', $user->id, 3.0);
            $this->fail('The harness must time out.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('timeout', $e->getMessage());
        }

        $pids = WorkerHarness::lastPids();
        $this->assertCount(1, $pids);
        $this->assertFalse(WorkerHarness::pidIsRunning($pids[0]), 'The timed-out worker process must be terminated.');

        // The terminated worker's connection is closed, so its row lock is released (bounded retry, NOWAIT).
        $deadline = microtime(true) + 10.0;
        $acquired = false;
        while (! $acquired && microtime(true) < $deadline) {
            try {
                DB::transaction(function () use ($user) {
                    DB::selectOne('SELECT id FROM users WHERE id = ? FOR UPDATE NOWAIT', [$user->id]);
                });
                $acquired = true;
            } catch (QueryException $e) {
                $this->assertSame(3572, (int) ($e->errorInfo[1] ?? 0), 'Only ER_LOCK_NOWAIT is expected while waiting.');
                usleep(100_000);
            }
        }
        $this->assertTrue($acquired, 'MySQL must release the terminated worker\'s lock.');
        $this->assertSame(0, $this->currentLockWaits());
    }
}
