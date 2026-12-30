<?php

namespace Tests\MySql\Support;

use Illuminate\Foundation\Application;

/**
 * Concurrency harness for the MySQL suite (B-2, T042).
 *
 * Independent PHP worker processes (coach-worker.php) are started with proc_open using an argument array, so no shell
 * is involved on any platform and proc_terminate() reaches the worker itself (M4). Each worker opens its own MySQL
 * connection and runs MySqlIsolationGuard before it signals READY.
 *
 * Deterministic lock contention (contend()):
 *   1. Every worker boots and signals READY.
 *   2. The holder is sent GO. It opens a transaction, takes the lock (the account row, or one photo row) and only then
 *      signals LOCKED with the time it acquired the lock.
 *   3. Only after LOCKED are the contenders sent GO. Each signals STARTED immediately before it calls its action.
 *   4. The harness polls the server until it reports at least the expected number of row-lock waits
 *      (Innodb_row_lock_current_waits), and checks that no contender has finished. Contention is therefore confirmed
 *      by MySQL itself, never inferred from a sleep or from overlapping process lifetimes.
 *   5. The holder is sent RELEASE. It runs its optional "then" actions inside the same locked transaction, records
 *      released_at immediately before COMMIT, commits and reports DONE.
 *   6. Contenders complete; their outcomes are collected.
 *
 * Evidence per contender (asserted by ConcurrencyAssertions): started_at < holder.released_at <= finished_at, and the
 * server-observed waiter count while the lock was held.
 *
 * Bounded timeouts at every phase; on any failure or timeout every worker started by this run, and only those, is
 * terminated, and its pipes are closed.
 *
 * Security: BRIGHTPATH_TEST_DB_PASSWORD is forwarded from this process's environment to each child only. It is never
 * logged, printed or included in any message.
 */
final class WorkerHarness
{
    private const DEFAULT_WORKER_SCRIPT = 'coach-worker.php';

    /** Worker scripts a test may select (file names in this directory). */
    private const WORKER_SCRIPTS = ['coach-worker.php', 'verification-worker.php'];

    private static string $workerScript = self::DEFAULT_WORKER_SCRIPT;

    /** @var list<int> PIDs of the workers started by the most recent run (for cleanup verification). */
    private static array $lastPids = [];

    // ─── Capability check ─────────────────────────────────────────────────────

    public static function available(): bool
    {
        return self::unavailableReason() === null;
    }

    /**
     * Null when a child PHP process can be started without a shell; otherwise the reason, for markTestSkipped().
     */
    public static function unavailableReason(): ?string
    {
        if (! function_exists('proc_open')) {
            return 'UNTESTED: proc_open is not available (disable_functions).';
        }
        $proc = @proc_open([PHP_BINARY, '-r', 'echo 1;'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($proc)) {
            return 'UNTESTED: proc_open returned false; child processes may be blocked by policy.';
        }
        $out = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($proc);

        return $out === '1' && $exit === 0 ? null : 'UNTESTED: a child PHP process could not run.';
    }

    /**
     * Select the worker script for later runs (Feature 003 uses verification-worker.php). The default is
     * coach-worker.php; a test class that selects another script must call resetWorkerScript() in tearDown().
     */
    public static function useWorkerScript(string $script): void
    {
        if (! in_array($script, self::WORKER_SCRIPTS, true)) {
            throw new \InvalidArgumentException('WorkerHarness: unknown worker script.');
        }
        self::$workerScript = $script;
    }

    public static function resetWorkerScript(): void
    {
        self::$workerScript = self::DEFAULT_WORKER_SCRIPT;
    }

    /**
     * @return list<int>
     */
    public static function lastPids(): array
    {
        return self::$lastPids;
    }

    // ─── Deterministic contention ─────────────────────────────────────────────

    /**
     * @param  array{lock: 'account'|'photo', id: int, then?: list<array{action: string, params?: array}>}  $holder
     * @param  list<array{action: string, params?: array}>  $contenders
     * @param  callable(): int  $currentLockWaits  Reads Innodb_row_lock_current_waits on the test's own connection.
     * @param  int|null  $expectedWaiters  Defaults to the number of contenders.
     * @param  array{ready?: float, locked?: float, waiters?: float, done?: float}  $timeouts  Seconds per phase.
     * @return array{holder: array, contenders: list<array>, evidence: array{waiters_observed: int,
     *               waiters_confirmed_at: float, none_finished_before_release: bool}}
     */
    public static function contend(
        array $holder,
        array $contenders,
        callable $currentLockWaits,
        ?int $expectedWaiters = null,
        array $timeouts = [],
    ): array {
        $t = array_merge(['ready' => 90.0, 'locked' => 15.0, 'waiters' => 20.0, 'done' => 90.0], $timeouts);
        $expectedWaiters ??= count($contenders);

        $definitions = [[
            'role' => 'holder',
            'action' => 'hold-lock',
            'params' => ['lock' => $holder['lock'], 'id' => $holder['id'], 'then' => $holder['then'] ?? []],
        ]];
        foreach ($contenders as $c) {
            $definitions[] = ['role' => 'contender', 'action' => $c['action'], 'params' => $c['params'] ?? []];
        }

        $procs = self::spawnAll($definitions);
        try {
            self::await($procs, array_keys($procs), 'READY', $t['ready']);

            self::send($procs[0], 'GO');
            self::await($procs, [0], 'LOCKED', $t['locked']);

            $contenderIdx = array_slice(array_keys($procs), 1);
            foreach ($contenderIdx as $i) {
                self::send($procs[$i], 'GO');
            }
            self::await($procs, $contenderIdx, 'STARTED', $t['waiters']);

            // Server-confirmed contention: the contenders are blocked on the held lock.
            $deadline = microtime(true) + $t['waiters'];
            $observed = 0;
            while (true) {
                self::pump($procs);
                foreach ($contenderIdx as $i) {
                    if (isset($procs[$i]['events']['DONE']) || isset($procs[$i]['events']['ERROR'])) {
                        throw new \RuntimeException(
                            "WorkerHarness: contender {$i} ({$procs[$i]['action']}) finished while the lock was held; ".
                            'it did not wait on the lock.'
                        );
                    }
                }
                $observed = (int) $currentLockWaits();
                if ($observed >= $expectedWaiters) {
                    break;
                }
                if (microtime(true) > $deadline) {
                    throw new \RuntimeException(
                        "WorkerHarness: the server reported {$observed} row-lock waits; expected {$expectedWaiters}."
                    );
                }
                usleep(20_000);
            }
            $confirmedAt = microtime(true);
            self::pump($procs);
            $noneFinished = true;
            foreach ($contenderIdx as $i) {
                $noneFinished = $noneFinished && ! isset($procs[$i]['events']['DONE']) && ! isset($procs[$i]['events']['ERROR']);
            }

            self::send($procs[0], 'RELEASE');
            self::awaitFinished($procs, array_keys($procs), $t['done']);

            return [
                'holder' => self::result($procs[0], 0),
                'contenders' => array_map(fn (int $i) => self::result($procs[$i], $i), $contenderIdx),
                'evidence' => [
                    'waiters_observed' => $observed,
                    'waiters_confirmed_at' => $confirmedAt,
                    'none_finished_before_release' => $noneFinished,
                ],
            ];
        } finally {
            self::terminateAll($procs);
        }
    }

    /**
     * Start the holder only, wait for LOCKED, and never release it, so the caller can verify that a timeout
     * terminates the worker and that MySQL releases its lock (M4). Always throws the timeout exception.
     *
     * @throws \RuntimeException
     */
    public static function holdUntilTimeout(string $lock, int $id, float $timeoutSeconds): never
    {
        $procs = self::spawnAll([[
            'role' => 'holder', 'action' => 'hold-lock', 'params' => ['lock' => $lock, 'id' => $id, 'then' => []],
        ]]);
        try {
            self::await($procs, [0], 'READY', 90.0);
            self::send($procs[0], 'GO');
            self::await($procs, [0], 'LOCKED', 15.0);
            // No RELEASE is ever sent: the worker blocks until the harness timeout ends it.
            self::awaitFinished($procs, [0], $timeoutSeconds);
            throw new \LogicException('WorkerHarness: the holder finished without RELEASE.');
        } finally {
            self::terminateAll($procs);
        }
    }

    // ─── Internal: processes ──────────────────────────────────────────────────

    /**
     * @param  list<array{role: string, action: string, params: array}>  $definitions
     * @return array<int, array<string, mixed>>
     */
    private static function spawnAll(array $definitions): array
    {
        $script = realpath(__DIR__.DIRECTORY_SEPARATOR.self::$workerScript);
        if ($script === false) {
            throw new \RuntimeException('WorkerHarness: worker script not found.');
        }
        $env = self::childEnvironment();

        // stdout and stderr go to per-worker files: on Windows, stream_select() reports an empty pipe as ready and
        // fread() then blocks until the child exits, so pipes cannot be polled safely. Files never block.
        $ioDir = dirname(__DIR__, 3).DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'framework'
            .DIRECTORY_SEPARATOR.'testing'.DIRECTORY_SEPARATOR.'worker-io'.DIRECTORY_SEPARATOR.bin2hex(random_bytes(6));
        if (! @mkdir($ioDir, 0700, true) && ! is_dir($ioDir)) {
            throw new \RuntimeException('WorkerHarness: cannot create the worker I/O directory.');
        }

        self::$lastPids = [];
        $procs = [];
        foreach ($definitions as $i => $def) {
            $out = $ioDir.DIRECTORY_SEPARATOR."worker-{$i}.out";
            $err = $ioDir.DIRECTORY_SEPARATOR."worker-{$i}.err";
            $desc = [0 => ['pipe', 'r'], 1 => ['file', $out, 'w'], 2 => ['file', $err, 'w']];
            $arg = base64_encode(json_encode($def, JSON_THROW_ON_ERROR));
            // Argument array: no shell on any platform (PHP 7.4+), so proc_terminate() reaches the worker itself.
            $proc = @proc_open([PHP_BINARY, $script, $arg], $desc, $pipes, dirname($script), $env);
            if (! is_resource($proc)) {
                self::terminateAll($procs);
                throw new \RuntimeException("WorkerHarness: proc_open failed for worker {$i} ({$def['action']}).");
            }
            $pid = (int) (proc_get_status($proc)['pid'] ?? 0);
            self::$lastPids[] = $pid;
            $procs[$i] = [
                'proc' => $proc, 'pipes' => $pipes, 'pid' => $pid, 'action' => $def['action'], 'role' => $def['role'],
                'outFile' => $out, 'errFile' => $err, 'ioDir' => $ioDir, 'offset' => 0,
                'out' => '', 'events' => [], 'exit' => null,
            ];
        }

        return $procs;
    }

    /**
     * Laravel's env() literal for an empty value. A child process cannot be given an empty variable reliably: the
     * empty value does not reach the worker (observed with proc_open on Windows, PHP 8.3 and 8.4), and the worker's
     * Dotenv then reads that key from backend/.env (the owner's development values). PHPUnit applies value="false" as
     * an empty string. Every empty value is therefore passed as this literal, which env() reads back as ''.
     */
    public const EMPTY_VALUE = '(empty)';

    /**
     * The settings every worker starts with, whatever the parent process, its shell or backend/.env say. A worker
     * enables a pathway in memory only (coach-worker.php); assertForcedWorkerConfiguration() checks the result.
     */
    private const FORCED_ENVIRONMENT = [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => 'mysql',
        'DB_URL' => self::EMPTY_VALUE,
        'DB_SOCKET' => self::EMPTY_VALUE,
        'DB_HOST' => '127.0.0.1',
        'DB_PORT' => '3306',
        'DB_DATABASE' => 'brightpath_test',
        'DB_USERNAME' => 'brightpath_test',
        'DB_PASSWORD' => self::EMPTY_VALUE,
        'BRIGHTPATH_DEV_REGISTRATION' => 'false',
        'BRIGHTPATH_DEV_COACH_ACTIVATION' => 'false',
        'BRIGHTPATH_DEV_COACH_ACCOUNTS' => self::EMPTY_VALUE,
        // Feature 003 (FR-048): off in every worker unless the scenario enables it in memory (local_standard).
        'BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION' => 'false',
        // Feature 003 (T008): workers never reach an SMTP server, whatever the parent process inherited.
        'MAIL_MAILER' => 'array',
    ];

    /**
     * The child environment: this process's string variables plus the forced test values, with no empty value left
     * (see EMPTY_VALUE). Passed explicitly so the isolation guard also holds in every worker. Public for the MySQL
     * suite's own regression tests.
     *
     * @return array<string, string>
     */
    public static function childEnvironment(): array
    {
        $env = array_filter(getenv() ?: [], 'is_string');
        foreach ($_SERVER as $k => $v) {
            if (is_string($k) && is_string($v) && preg_match('/^[A-Z][A-Z0-9_]*$/', $k) === 1) {
                $env[$k] = $v;
            }
        }
        // Set below only when it has a value, so an empty one keeps the guard's own "absent or empty" refusal.
        unset($env['BRIGHTPATH_TEST_DB_PASSWORD']);

        $env = array_merge($env, self::FORCED_ENVIRONMENT);
        foreach ($env as $k => $v) {
            if ($v === '') {
                $env[$k] = self::EMPTY_VALUE;
            }
        }

        $password = $_SERVER['BRIGHTPATH_TEST_DB_PASSWORD'] ?? getenv('BRIGHTPATH_TEST_DB_PASSWORD');
        if (is_string($password) && $password !== '') {
            $env['BRIGHTPATH_TEST_DB_PASSWORD'] = $password;
        }

        return $env;
    }

    /**
     * Run by every worker after bootstrap and before any in-memory change: its effective configuration must be the
     * forced baseline, so a value leaking from the parent's shell or backend/.env stops the worker (fails closed)
     * instead of silently changing what a scenario proves. The message names settings only, never values.
     */
    public static function assertForcedWorkerConfiguration(Application $app): void
    {
        $checks = [
            'environment testing' => $app->environment() === 'testing',
            'brightpath.dev_registration' => config('brightpath.dev_registration') === false,
            'brightpath.dev_coach_activation' => config('brightpath.dev_coach_activation') === false,
            'brightpath.dev_coach_accounts' => config('brightpath.dev_coach_accounts') === '',
            'brightpath.local_standard_coach_activation' => config('brightpath.local_standard_coach_activation') === false,
        ];
        $failed = array_keys(array_filter($checks, fn (bool $ok) => ! $ok));
        if ($failed !== []) {
            throw new \RuntimeException('WorkerHarness: the worker did not start from the forced test configuration: '
                .implode(', ', $failed).'.');
        }
    }

    private static function send(array &$p, string $command): void
    {
        if (! is_resource($p['pipes'][0] ?? null) || @fwrite($p['pipes'][0], $command."\n") === false) {
            throw new \RuntimeException("WorkerHarness: cannot send {$command} to the {$p['role']} ({$p['action']}).");
        }
        @fflush($p['pipes'][0]);
    }

    /**
     * Read everything available from every worker and record protocol events (first occurrence of each).
     */
    private static function pump(array &$procs): void
    {
        foreach ($procs as $i => &$p) {
            // Exit status first, then output: everything a finished worker wrote is read in the same pass.
            if ($p['exit'] === null && is_resource($p['proc'])) {
                $status = proc_get_status($p['proc']);
                if (! $status['running']) {
                    $p['exit'] = (int) $status['exitcode'];
                }
            }
            clearstatcache(true, $p['outFile']);
            $size = @filesize($p['outFile']);
            if (is_int($size) && $size > $p['offset']) {
                $chunk = @file_get_contents($p['outFile'], false, null, $p['offset'], $size - $p['offset']);
                if (is_string($chunk) && $chunk !== '') {
                    $p['out'] .= $chunk;
                    $p['offset'] += strlen($chunk);
                }
            }
            while (($nl = strpos($p['out'], "\n")) !== false) {
                $line = rtrim(substr($p['out'], 0, $nl), "\r");
                $p['out'] = substr($p['out'], $nl + 1);
                if (preg_match('/^(READY|LOCKED|STARTED|DONE|ERROR)(?::(.*))?$/s', $line, $m) === 1) {
                    $p['events'][$m[1]] ??= ['at' => microtime(true), 'payload' => $m[2] ?? ''];
                }
            }
        }
    }

    /**
     * @param  list<int>  $indexes
     */
    private static function await(array &$procs, array $indexes, string $event, float $timeout): void
    {
        $deadline = microtime(true) + $timeout;
        while (true) {
            self::pump($procs);
            $pending = [];
            foreach ($indexes as $i) {
                if (isset($procs[$i]['events'][$event])) {
                    continue;
                }
                if (isset($procs[$i]['events']['ERROR']) || $procs[$i]['exit'] !== null) {
                    throw new \RuntimeException(sprintf(
                        'WorkerHarness: %s %d (%s) stopped before %s. %s',
                        $procs[$i]['role'], $i, $procs[$i]['action'], $event, self::diagnostics($procs[$i]),
                    ));
                }
                $pending[] = $i;
            }
            if ($pending === []) {
                return;
            }
            if (microtime(true) > $deadline) {
                throw new \RuntimeException(sprintf(
                    'WorkerHarness: timeout after %.1fs waiting for %s from worker(s) %s.',
                    $timeout, $event, implode(',', $pending),
                ));
            }
            usleep(10_000);
        }
    }

    /**
     * @param  list<int>  $indexes
     */
    private static function awaitFinished(array &$procs, array $indexes, float $timeout): void
    {
        $deadline = microtime(true) + $timeout;
        while (true) {
            self::pump($procs);
            $pending = array_filter($indexes, fn (int $i) => ! isset($procs[$i]['events']['DONE'])
                && ! isset($procs[$i]['events']['ERROR']) && $procs[$i]['exit'] === null);
            if ($pending === []) {
                return;
            }
            if (microtime(true) > $deadline) {
                throw new \RuntimeException(sprintf(
                    'WorkerHarness: timeout after %.1fs waiting for worker(s) %s to finish.',
                    $timeout, implode(',', $pending),
                ));
            }
            usleep(10_000);
        }
    }

    private static function result(array $p, int $index): array
    {
        $done = $p['events']['DONE'] ?? null;
        $payload = $done !== null ? (json_decode($done['payload'], true) ?? []) : [];

        return [
            'worker' => $index,
            'role' => $p['role'],
            'action' => $p['action'],
            'success' => $done !== null,
            'started_at' => isset($p['events']['STARTED'])
                ? (float) (json_decode($p['events']['STARTED']['payload'], true)['started_at'] ?? 0)
                : (float) ($payload['started_at'] ?? 0),
            'locked_at' => isset($payload['locked_at']) ? (float) $payload['locked_at'] : null,
            'released_at' => isset($payload['released_at']) ? (float) $payload['released_at'] : null,
            'finished_at' => (float) ($payload['finished_at'] ?? 0),
            'data' => $payload['data'] ?? null,
            'error' => $done === null ? (($p['events']['ERROR']['payload'] ?? '') ?: self::diagnostics($p)) : null,
        ];
    }

    private static function diagnostics(array $p): string
    {
        $raw = is_file($p['errFile'] ?? '') ? (string) @file_get_contents($p['errFile'], false, null, 0, 8192) : '';
        $err = trim(preg_replace('/\s+/', ' ', $raw) ?? '');

        return sprintf('exit=%s stderr=%s', $p['exit'] ?? 'running', $err === '' ? '(empty)' : substr($err, 0, 2000));
    }

    // ─── Internal: termination (own children only) ────────────────────────────

    private static function terminateAll(array &$procs): void
    {
        foreach ($procs as &$p) {
            if (! is_resource($p['proc'] ?? null)) {
                continue;
            }
            foreach ($p['pipes'] as $k => $pipe) {
                if ($k === 0 && is_resource($pipe)) {
                    @fclose($pipe); // EOF on stdin: a waiting worker exits on its own.
                    $p['pipes'][0] = null;
                }
            }
            $status = proc_get_status($p['proc']);
            if ($status['running'] && (int) $status['pid'] === $p['pid']) {
                proc_terminate($p['proc']);
                $deadline = microtime(true) + 5.0;
                while (proc_get_status($p['proc'])['running'] && microtime(true) < $deadline) {
                    usleep(20_000);
                }
            }
            foreach ($p['pipes'] as $pipe) {
                if (is_resource($pipe)) {
                    @fclose($pipe);
                }
            }
            $p['pipes'] = [];
            proc_close($p['proc']);
            $p['proc'] = null;
        }
        unset($p);
        // Remove only the I/O files and directory created by this run.
        foreach ($procs as $p) {
            foreach (['outFile', 'errFile'] as $k) {
                if (isset($p[$k]) && is_file($p[$k])) {
                    @unlink($p[$k]);
                }
            }
            if (isset($p['ioDir']) && is_dir($p['ioDir'])) {
                @rmdir($p['ioDir']);
            }
        }
    }

    /**
     * True while a process with this PID exists (used only to verify cleanup of this harness's own workers).
     */
    public static function pidIsRunning(int $pid): bool
    {
        if ($pid <= 0) {
            return false;
        }
        if (PHP_OS_FAMILY === 'Windows') {
            $out = [];
            exec('tasklist /FI "PID eq '.$pid.'" /NH /FO CSV 2>NUL', $out);

            return str_contains(implode("\n", $out), '"'.$pid.'"');
        }
        if (function_exists('posix_kill')) {
            return @posix_kill($pid, 0);
        }

        return is_dir('/proc/'.$pid);
    }
}
