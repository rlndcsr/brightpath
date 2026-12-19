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
