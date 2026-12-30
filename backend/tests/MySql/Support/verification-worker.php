<?php

/**
 * Independent PHP worker process for the Feature 003 email-verification concurrency scenarios (T020).
 *
 * Same protocol and bootstrap as coach-worker.php (READY, GO, LOCKED, RELEASE, STARTED, DONE, ERROR; started by
 * WorkerHarness with proc_open, no shell). MySqlIsolationGuard and the mail isolation guard run before READY, so a
 * worker is held to brightpath_test and to the in-memory array mail transport.
 *
 * Contender and holder "then" actions (data.ok true on success; ok false with code on a domain refusal). Outputs carry
 * outcome statuses and ids only: never a token, a link or an address.
 *   issue           {user_id}                              IssueEmailVerification::handle(); status, retry_after, messages
 *   reserve         {user_id}                              phase 1 only; status 'pending' (with verification_id) or the refusal
 *   finalize        {user_id, verification_id, accepted}   phase 3 only; status
 *   confirm         {user_id, token}                       ConfirmEmailVerification::handle(); status
 *   suspend-account {user_id}                              users.status = suspended, under the account lock
 *   change-email    {user_id, email}                       users.email = email (test-only; Feature 003 has no change path),
 *                                                          under the account lock; outputs ok only, never the address
 * Holder action: hold-lock {lock: account, id, then: [{action, params}]}
 *
 * Usage: php verification-worker.php <base64 JSON {"role":"holder|contender","action":"...","params":{...}}>
 *
 * Security: BRIGHTPATH_TEST_DB_PASSWORD comes from the process environment only; it is never printed or logged.
 */
$backendDir = realpath(__DIR__.'/../../..') ?: '';
$autoload = $backendDir.'/vendor/autoload.php';
if (! is_file($autoload)) {
    fwrite(STDERR, "Cannot find vendor/autoload.php.\n");
    exit(1);
}
require $autoload;

use App\Coach\CoachException;
use App\Coach\Support\AccountLock;
use App\EmailVerification\ConfirmEmailVerification;
use App\EmailVerification\IssueEmailVerification;
use App\EmailVerification\PendingVerification;
use App\EmailVerification\VerificationOutcome;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\MySql\MySqlIsolationGuard;
use Tests\MySql\Support\WorkerHarness;
use Tests\Support\MailIsolation;

/** @var Application $app */
$app = require $backendDir.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    MySqlIsolationGuard::assertSafe($app);
} catch (RuntimeException $e) {
    fwrite(STDERR, 'MySqlIsolationGuard failed: '.$e->getMessage()."\n");
    exit(1);
}

// The worker inherits the parent's post-boot environment, so only the effective-transport checks apply here.
try {
    MailIsolation::assertEffectiveArrayTransport($app);
} catch (RuntimeException $e) {
    fwrite(STDERR, 'Mail isolation failed: '.$e->getMessage()."\n");
    exit(1);
}

// Every activation pathway is off in this worker (forced test configuration; nothing leaks from backend/.env).
try {
    WorkerHarness::assertForcedWorkerConfiguration($app);
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage()."\n");
    exit(1);
}

$config = json_decode((string) base64_decode($argv[1] ?? '', true), true);
if (! is_array($config) || ! isset($config['role'], $config['action'])) {
    fwrite(STDERR, "Invalid worker configuration.\n");
    exit(1);
}
$role = (string) $config['role'];
$params = (array) ($config['params'] ?? []);

try {
    $run = $role === 'holder' ? null : prepareAction($app, (string) $config['action'], $params);
    $then = [];
    if ($role === 'holder') {
        foreach ((array) ($params['then'] ?? []) as $step) {
            $then[] = [(string) $step['action'], prepareAction($app, (string) $step['action'], (array) ($step['params'] ?? []))];
        }
    }
} catch (Throwable $e) {
    fwrite(STDOUT, 'ERROR:prepare: '.oneLine($e)."\n");
    exit(1);
}

emit('READY');
expect('GO');

try {
    if ($role === 'holder') {
        runHolder($app, $params, $then);
    } else {
        $startedAt = microtime(true);
        emit('STARTED', ['started_at' => $startedAt]);
        $data = $run();
        emit('DONE', ['started_at' => $startedAt, 'finished_at' => microtime(true), 'data' => $data]);
    }
} catch (Throwable $e) {
    fwrite(STDOUT, 'ERROR:'.oneLine($e)."\n");
    exit(1);
}
exit(0);

// ─── Protocol ────────────────────────────────────────────────────────────────

function emit(string $event, ?array $payload = null): void
{
    fwrite(STDOUT, $event.($payload === null ? '' : ':'.json_encode($payload, JSON_THROW_ON_ERROR))."\n");
    fflush(STDOUT);
}

function expect(string $command): void
{
    $line = fgets(STDIN);
    if ($line === false || trim($line) !== $command) {
        // EOF or anything else: the harness has gone or aborted; exit without acting.
        fwrite(STDERR, "Expected {$command}; stopping.\n");
        exit(2);
    }
}

function oneLine(Throwable $e): string
{
    return get_class($e).': '.str_replace(["\r", "\n"], ' ', $e->getMessage());
}

// ─── Holder ──────────────────────────────────────────────────────────────────

/**
 * @param  list<array{0: string, 1: Closure}>  $then
 */
function runHolder(Application $app, array $params, array $then): void
{
    $lock = (string) ($params['lock'] ?? '');
    $id = (int) ($params['id'] ?? 0);
    if ($lock !== 'account' || $id <= 0) {
        throw new InvalidArgumentException('hold-lock: lock must be account, with a positive id.');
    }

    $db = $app->make('db')->connection();
    $db->beginTransaction();
    try {
        $row = $db->table('users')->where('id', $id)->lockForUpdate()->first();
        if ($row === null) {
            throw new RuntimeException("hold-lock: account {$id} not found.");
        }
        $lockedAt = microtime(true);
        emit('LOCKED', ['locked_at' => $lockedAt]);

        expect('RELEASE');

        // The domain actions open their own DB::transaction; inside this transaction they are savepoints on the same
        // connection, which already holds the account lock (the same pattern as coach-worker.php).
        $results = [];
        foreach ($then as [$name, $fn]) {
            $results[] = ['action' => $name, 'data' => $fn()];
        }
        $releasedAt = microtime(true);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }

    emit('DONE', [
        'locked_at' => $lockedAt, 'released_at' => $releasedAt, 'finished_at' => microtime(true),
        'data' => ['ok' => true, 'then' => $results],
    ]);
}

// ─── Actions (prepared before GO; the closure's first database work is the domain call) ─────────────────────────

function prepareAction(Application $app, string $action, array $params): Closure
{
    $user = static fn (): User => User::query()->findOrFail((int) ($params['user_id'] ?? 0));

    return match ($action) {
        'issue' => (function () use ($app, $user) {
            $u = $user();
            $issue = $app->make(IssueEmailVerification::class);

            return fn () => wrap(function () use ($issue, $u) {
                $outcome = $issue->handle($u);

                return ['status' => $outcome->status, 'retry_after' => $outcome->retryAfter, 'messages' => sentMessages()];
            });
        })(),
        'reserve' => (function () use ($app, $user) {
            $u = $user();
            $issue = $app->make(IssueEmailVerification::class);

            return fn () => wrap(function () use ($issue, $u) {
                $result = $issue->reserve($u);
                if ($result instanceof PendingVerification) {
                    return ['status' => 'pending', 'verification_id' => $result->verificationId];
                }

                return ['status' => $result->status];
            });
        })(),
        'finalize' => (function () use ($app, $params) {
            $issue = $app->make(IssueEmailVerification::class);
            $userId = (int) $params['user_id'];
            $verificationId = (int) $params['verification_id'];
            $accepted = (bool) $params['accepted'];

            return fn () => wrap(fn () => ['status' => $issue->finalize($userId, $verificationId, $accepted)->status]);
        })(),
        'confirm' => (function () use ($app, $params, $user) {
            $u = $user();
            $confirm = $app->make(ConfirmEmailVerification::class);
            $token = (string) ($params['token'] ?? '');

            return fn () => wrap(fn () => ['status' => outcomeStatus($confirm->handle($u, $token))]);
        })(),
        'suspend-account' => (function () use ($user) {
            $u = $user();

            // Any change to account status takes the account lock first (research R4).
            return fn () => DB::transaction(function () use ($u) {
                $locked = AccountLock::forUpdate($u);
                $locked->forceFill(['status' => 'suspended'])->save();

                return ['ok' => true];
            });
        })(),
        'change-email' => (function () use ($user, $params) {
            $u = $user();
            $email = (string) ($params['email'] ?? '');
            if (! str_ends_with($email, '@example.test')) {
                throw new InvalidArgumentException('change-email: a fictional @example.test address is required.');
            }

            // Test-only stand-in for a future email change: like any account change, it takes the account lock first.
            return fn () => DB::transaction(function () use ($u, $email) {
                $locked = AccountLock::forUpdate($u);
                $locked->forceFill(['email' => $email])->save();

                return ['ok' => true];
            });
        })(),
        default => throw new InvalidArgumentException("Unknown action '{$action}'."),
    };
}

function outcomeStatus(VerificationOutcome $outcome): string
{
    return $outcome->status;
}

/**
 * Messages held by this process's in-memory array transport (this worker's own sends only).
 */
function sentMessages(): int
{
    return Mail::mailer()->getSymfonyTransport()->messages()->count();
}

/**
 * Expected domain refusals become data (ok false, code); anything else is an ERROR.
 */
function wrap(callable $fn): array
{
    try {
        return array_merge(['ok' => true], (array) $fn());
    } catch (CoachException $e) {
        return ['ok' => false, 'code' => $e->getCode(), 'message' => $e->getMessage()];
    }
}
