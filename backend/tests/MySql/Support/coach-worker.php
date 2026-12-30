<?php

/**
 * Independent PHP worker process for the MySQL concurrency scenarios (T042, T044, B-2).
 *
 * Not an Artisan command: a standalone script started by WorkerHarness with proc_open (argument array, no shell). The
 * harness passes the forced test environment explicitly, and MySqlIsolationGuard runs here before READY, so every
 * worker is held to brightpath_test.
 *
 * Protocol (one line per message):
 *   worker → READY                      after bootstrap, guard and all action preparation
 *   harness → GO
 *   holder:    worker → LOCKED:{"locked_at":t}     the lock is held (transaction open)
 *              harness → RELEASE
 *              (runs its "then" actions inside the same transaction, records released_at, commits)
 *              worker → DONE:{"locked_at","released_at","finished_at","data"}
 *   contender: worker → STARTED:{"started_at":t}   immediately before the domain call
 *              worker → DONE:{"started_at","finished_at","data"}
 *   any unexpected failure → ERROR:<message>, exit 1
 *
 * Usage: php coach-worker.php <base64 JSON {"role":"holder|contender","action":"...","params":{...}}>
 *
 * Contender actions (data.ok true on success; data.ok false with data.code and data.message on expected domain
 * refusals). Any action given params.email enables the development activation exception for that account first:
 *   activate-draft    {user_id, draft_id, revision, email?, local_standard?, environment?}
 *   create-draft      {user_id}
 *   discard-draft     {user_id, draft_id, revision}
 *   save-draft        {user_id, draft_id, revision, step, fields?, photo_id?}
 *   update-profile    {user_id, revision, fields?, photo_id?}
 *   pause-coach       {user_id, status_revision}
 *   resume-coach      {user_id, status_revision, email}
 *   reactivate-coach  {user_id, status_revision, email}
 *   deactivate-coach  {user_id}
 *   restrict-coach    {user_id}                         administrator restriction (CoachRestrictionService)
 *   suspend-account   {user_id}                         users.status = suspended, under the account lock
 *   store-photo       {user_id}                         a valid 640×640 JPEG through the real validation pipeline
 *   purge-photo       {photo_id}                        CoachPhotoStore::purgePhoto()
 *   retire-photo      {user_id, photo_id}               account-locked discard (purge after commit)
 *   create-service    {user_id, email, input}           CreateService with {creation_key, intent, fields}
 *   update-service    {user_id, email, service, input}  UpdateService with {revision, fields}
 *   publish-service, unpublish-service, archive-service
 *                     {user_id, email, service, input}  ChangeServiceStatus with {revision, fields?}
 *   restrict-service  {service}                         administrator restriction (ServiceRestrictionService)
 *   (service is the public ID)
 * Holder action: hold-lock {lock: account|photo, id, then: [{action, params}]}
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

use App\Coach\Actions\ActivateCoach;
use App\Coach\Actions\ChangeParticipation;
use App\Coach\Actions\CreateOnboardingDraft;
use App\Coach\Actions\DiscardOnboardingDraft;
use App\Coach\Actions\SaveOnboardingDraft;
use App\Coach\Actions\UpdateCoachProfile;
use App\Coach\CoachException;
use App\Coach\CoachRestrictionService;
use App\Coach\Photos\CoachImageStructureValidator;
use App\Coach\Photos\CoachPhotoDirectory;
use App\Coach\Photos\CoachPhotoInspector;
use App\Coach\Photos\CoachPhotoSanitizer;
use App\Coach\Photos\CoachPhotoStore;
use App\Coach\Support\AccountLock;
use App\Coach\Support\CoachPhotoReferences;
use App\CoachServices\Actions\ChangeServiceStatus;
use App\CoachServices\Actions\CreateService;
use App\CoachServices\Actions\UpdateService;
use App\CoachServices\ServiceRestrictionService;
use App\Enums\CoachActorType;
use App\Enums\CoachCapability;
use App\Enums\RestrictionReasonCategory;
use App\Models\CoachPhoto;
use App\Models\CoachProfile;
use App\Models\CoachService;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\MySql\MySqlIsolationGuard;
use Tests\MySql\Support\WorkerHarness;
use Tests\Support\CoachImageFixtures;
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

// Feature 003 test mail isolation: the same effective-transport checks and isolated mail manager as every test
// (WorkerHarness forces MAIL_MAILER=array for this process).
try {
    MailIsolation::assertEffectiveArrayTransport($app);
} catch (RuntimeException $e) {
    fwrite(STDERR, 'Mail isolation failed: '.$e->getMessage()."\n");
    exit(1);
}

// The worker starts from the forced test configuration (every activation pathway off) before any scenario enables one
// in memory, so a setting leaking from the parent's shell or backend/.env cannot admit an account.
try {
    WorkerHarness::assertForcedWorkerConfiguration($app);
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage()."\n");
    exit(1);
}

// The photo directory is pinned while the environment is still "testing", so it is the MySQL suite's own root
// (kind testing-mysql) even after an action switches to "local" for the development activation exception.
$app->instance(CoachPhotoDirectory::class, CoachPhotoDirectory::forEnvironment());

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
    if (! in_array($lock, ['account', 'photo'], true) || $id <= 0) {
        throw new InvalidArgumentException('hold-lock: lock must be account or photo, with a positive id.');
    }

    $db = $app->make('db')->connection();
    $db->beginTransaction();
    try {
        $row = $lock === 'account'
            ? $db->table('users')->where('id', $id)->lockForUpdate()->first()
            : $db->table('coach_photos')->where('id', $id)->lockForUpdate()->first();
        if ($row === null) {
            throw new RuntimeException("hold-lock: {$lock} {$id} not found.");
        }
        $lockedAt = microtime(true);
        emit('LOCKED', ['locked_at' => $lockedAt]);

        expect('RELEASE');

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
    // Eligibility for the development activation exception is enabled in memory whenever the scenario passes the
    // account's email, so a refusal can only come from the state under test, never from ineligibility.
    if (($params['email'] ?? '') !== '') {
        enableDevActivation($app, (string) $params['email']);
    }

    // Feature 003 (T047): the local standard pathway, enabled in memory only when the scenario asks for it. The
    // account is not allowlisted, so only its verification evidence can admit it.
    if (($params['local_standard'] ?? false) === true) {
        enableLocalStandardActivation($app);
    }

    $user = static function () use ($params): User {
        $id = (int) ($params['user_id'] ?? 0);

        return User::query()->findOrFail($id);
    };

    return match ($action) {
        'activate-draft' => (function () use ($app, $params, $user) {
            enableDevActivation($app, (string) ($params['email'] ?? ''));
            // Feature 003 (FR-046 (a)): an optional non-local environment, applied after every in-memory enable, so a
            // scenario can show that the pathways need the exact "local" environment.
            if (isset($params['environment'])) {
                $app['env'] = (string) $params['environment'];
            }
            $u = $user();

            return fn () => wrap(fn () => ['profile_id' => $app->make(ActivateCoach::class)->handle($u, [
                'draft_id' => (string) $params['draft_id'], 'revision' => (int) $params['revision'],
            ])->getKey()]);
        })(),
        'create-draft' => (function () use ($app, $user) {
            $u = $user();

            return fn () => wrap(fn () => ['draft_id' => $app->make(CreateOnboardingDraft::class)->handle($u)->public_id]);
        })(),
        'discard-draft' => (function () use ($app, $params, $user) {
            $u = $user();

            return fn () => wrap(function () use ($app, $u, $params) {
                $app->make(DiscardOnboardingDraft::class)->handle($u, [
                    'draft_id' => (string) $params['draft_id'], 'revision' => (int) $params['revision'],
                ]);

                return [];
            });
        })(),
        'save-draft' => (function () use ($app, $params, $user) {
            $u = $user();
            $input = ['draft_id' => (string) $params['draft_id'], 'revision' => (int) $params['revision'],
                'step' => (int) ($params['step'] ?? 1)];
            foreach (['fields', 'photo_id', 'advance'] as $k) {
                if (array_key_exists($k, $params)) {
                    $input[$k] = $params[$k];
                }
            }

            return fn () => wrap(fn () => ['new_revision' => $app->make(SaveOnboardingDraft::class)->handle($u, $input)->revision]);
        })(),
        'update-profile' => (function () use ($app, $params, $user) {
            $u = $user();
            $input = ['revision' => (int) $params['revision']];
            foreach (['fields', 'photo_id'] as $k) {
                if (array_key_exists($k, $params)) {
                    $input[$k] = $params[$k];
                }
            }

            return fn () => wrap(fn () => ['new_revision' => $app->make(UpdateCoachProfile::class)->handle($u, $input)->revision]);
        })(),
        'pause-coach', 'resume-coach', 'reactivate-coach' => (function () use ($app, $params, $user, $action) {
            if (($params['email'] ?? '') !== '') {
                enableDevActivation($app, (string) $params['email']);
            }
            $u = $user();
            $capability = match ($action) {
                'pause-coach' => CoachCapability::Pause,
                'resume-coach' => CoachCapability::Resume,
                'reactivate-coach' => CoachCapability::Reactivate,
            };

            return fn () => wrap(fn () => ['new_status_revision' => $app->make(ChangeParticipation::class)
                ->handle($u, $capability, ['status_revision' => (int) $params['status_revision']])->status_revision]);
        })(),
        'deactivate-coach' => (function () use ($app, $user) {
            $u = $user();

            return fn () => wrap(fn () => ['new_status_revision' => $app->make(ChangeParticipation::class)
                ->handle($u, CoachCapability::Deactivate, [])->status_revision]);
        })(),
        'restrict-coach' => (function () use ($app, $user) {
            $u = $user();

            return fn () => wrap(function () use ($app, $u) {
                $profile = CoachProfile::query()->where('user_id', $u->getKey())->firstOrFail();

                return ['new_status_revision' => $app->make(CoachRestrictionService::class)
                    ->apply($profile, RestrictionReasonCategory::Policy, CoachActorType::Administrator)->status_revision];
            });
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
        'store-photo' => (function () use ($app, $user) {
            $u = $user();
            [$bytes, $mime, $width, $height] = validFixturePhoto();

            return fn () => wrap(function () use ($app, $u, $bytes, $mime, $width, $height) {
                $photo = $app->make(CoachPhotoStore::class)->store($u, $bytes, $mime, $width, $height);

                return ['public_id' => $photo->public_id, 'state' => $photo->state->value];
            });
        })(),
        'purge-photo' => (function () use ($app, $params) {
            $photo = CoachPhoto::query()->findOrFail((int) $params['photo_id']);

            return fn () => wrapPurge(fn () => $app->make(CoachPhotoStore::class)->purgePhoto($photo));
        })(),
        'retire-photo' => (function () use ($app, $params, $user) {
            $u = $user();
            $photoId = (int) $params['photo_id'];

            return fn () => DB::transaction(function () use ($app, $u, $photoId) {
                AccountLock::forUpdate($u);
                $app->make(CoachPhotoReferences::class)->discard($photoId);

                return ['ok' => true];
            });
        })(),
        'create-service' => (function () use ($app, $params, $user) {
            $u = $user();

            return fn () => wrap(function () use ($app, $u, $params) {
                ['outcome' => $outcome, 'service' => $service] = $app->make(CreateService::class)->handle($u, (array) $params['input']);

                return ['outcome' => $outcome, 'service' => $service->public_id];
            });
        })(),
        'update-service', 'publish-service', 'unpublish-service', 'archive-service' => (function () use ($app, $params, $user, $action) {
            $u = $user();
            [$id, $input] = [(string) $params['service'], (array) $params['input']];

            return fn () => wrap(fn () => ['new_revision' => ($action === 'update-service'
                ? $app->make(UpdateService::class)->handle($u, $id, $input)
                : $app->make(ChangeServiceStatus::class)->{str_replace('-service', '', $action)}($u, $id, $input))->revision]);
        })(),
        'restrict-service' => (function () use ($app, $params) {
            $service = CoachService::query()->where('public_id', (string) $params['service'])->firstOrFail();

            return fn () => wrap(function () use ($app, $service) {
                $app->make(ServiceRestrictionService::class)->apply($service, RestrictionReasonCategory::Policy, CoachActorType::Administrator);

                return [];
            });
        })(),
        default => throw new InvalidArgumentException("Unknown action '{$action}'."),
    };
}

/**
 * Enable the development activation exception for this process only (in memory; no file is read or changed).
 */
function enableDevActivation(Application $app, string $email): void
{
    $app['env'] = 'local';
    config(['brightpath.dev_coach_activation' => true]);
    $current = array_values(array_filter(array_map('trim', explode(',', (string) config('brightpath.dev_coach_accounts')))));
    if ($email !== '' && ! in_array($email, $current, true)) {
        $current[] = $email;
    }
    config(['brightpath.dev_coach_accounts' => implode(',', $current)]);
}

/**
 * Enable the Feature 003 local standard activation pathway for this process only (in memory; no file is read or
 * changed): environment "local" and its own setting on. The fictional-account allowlist is not touched.
 */
function enableLocalStandardActivation(Application $app): void
{
    $app['env'] = 'local';
    config(['brightpath.local_standard_coach_activation' => true]);
}

/**
 * A fictional photo that satisfies the upload rules: a 640×640 baseline JPEG passed through the real structure
 * validator, inspector and sanitizer, then re-validated, exactly as an accepted upload would be (M7).
 *
 * @return array{0: string, 1: string, 2: int, 3: int}
 */
function validFixturePhoto(): array
{
    $validator = new CoachImageStructureValidator;
    $raw = CoachImageFixtures::jpegBaseline(640, 640);
    $first = $validator->validate($raw);
    if (! $first->valid) {
        throw new RuntimeException('store-photo fixture rejected: '.$first->error);
    }
    $inspection = (new CoachPhotoInspector)->inspect($raw, (string) $first->format);
    $sanitized = (new CoachPhotoSanitizer)->sanitize($raw, (string) $first->format, $inspection);
    if (! $sanitized->success) {
        throw new RuntimeException('store-photo fixture sanitization failed: '.$sanitized->error);
    }
    $final = $validator->validate((string) $sanitized->bytes);
    if (! $final->valid || $final->format !== 'jpeg') {
        throw new RuntimeException('store-photo sanitized fixture rejected.');
    }

    return [(string) $sanitized->bytes, 'image/jpeg', (int) $final->width, (int) $final->height];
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
    } catch (ValidationException $e) {
        return ['ok' => false, 'code' => 422, 'fields' => array_keys($e->errors())];
    }
}

function wrapPurge(callable $fn): array
{
    try {
        $fn();

        return ['ok' => true];
    } catch (LogicException $e) {
        return ['ok' => false, 'code' => 'refused'];
    }
}
