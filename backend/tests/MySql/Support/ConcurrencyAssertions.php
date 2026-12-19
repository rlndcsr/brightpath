<?php

namespace Tests\MySql\Support;

use App\Coach\Photos\CoachPhotoDirectory;
use App\Enums\CoachPhotoState;
use App\Enums\CoachStatusEvent as StatusEventType;
use App\Models\CoachPhoto;
use App\Models\CoachStatusEvent;
use Illuminate\Support\Facades\DB;
use Tests\Support\CoachImageFixtures;

/**
 * Shared helpers for the MySQL worker scenarios (quickstart §3, T044).
 *
 * contend() runs one deterministic contention scenario through WorkerHarness and asserts the lock-contention
 * evidence before returning: the server reported the expected row-lock waits while the holder kept the lock, no
 * contender finished before release, and every contender started before the holder released the lock and finished
 * after it. Outcome assertions are left to each test.
 */
trait ConcurrencyAssertions
{
    protected function requireWorkers(): void
    {
        $reason = WorkerHarness::unavailableReason();
        if ($reason !== null) {
            $this->markTestSkipped($reason);
        }
    }

    protected function currentLockWaits(): int
    {
        $row = DB::selectOne("SHOW GLOBAL STATUS LIKE 'Innodb_row_lock_current_waits'");
        if ($row === null) {
            throw new \RuntimeException('Innodb_row_lock_current_waits is not available.');
        }

        return (int) $row->Value;
    }

    /**
     * @param  array{lock: 'account'|'photo', id: int, then?: list<array{action: string, params?: array}>}  $holder
     * @param  list<array{action: string, params?: array}>  $contenders
     * @return array{holder: array, contenders: list<array>, evidence: array}
     */
    protected function contend(array $holder, array $contenders, ?int $expectedWaiters = null): array
    {
        $this->requireWorkers();
        $this->assertSame(0, $this->currentLockWaits(), 'No row-lock wait may exist before the scenario starts.');

        $run = WorkerHarness::contend($holder, $contenders, fn () => $this->currentLockWaits(), $expectedWaiters);

        $holderResult = $run['holder'];
        $this->assertTrue($holderResult['success'], 'The holder must complete: '.($holderResult['error'] ?? ''));
        foreach ($holderResult['data']['then'] ?? [] as $step) {
            $this->assertTrue((bool) ($step['data']['ok'] ?? false),
                "The holder's {$step['action']} must succeed: ".json_encode($step['data']));
        }
        $releasedAt = (float) $holderResult['released_at'];
        $this->assertGreaterThan(0, $releasedAt);

        $this->assertGreaterThanOrEqual($expectedWaiters ?? count($contenders), $run['evidence']['waiters_observed'],
            'MySQL must report the contenders waiting on the held lock.');
        $this->assertTrue($run['evidence']['none_finished_before_release'],
            'No contender may finish while the lock is held.');
        $this->assertLessThan($releasedAt, $run['evidence']['waiters_confirmed_at']);

        foreach ($run['contenders'] as $c) {
            $this->assertTrue($c['success'], "Contender {$c['worker']} ({$c['action']}) must not crash: ".($c['error'] ?? ''));
            $this->assertGreaterThan((float) $holderResult['locked_at'], $c['started_at'],
                "Contender {$c['worker']} must start after the holder took the lock.");
            $this->assertLessThan($releasedAt, $c['started_at'],
                "Contender {$c['worker']} must start before the holder released the lock.");
            $this->assertGreaterThanOrEqual($releasedAt, $c['finished_at'],
                "Contender {$c['worker']} must finish after the holder released the lock.");
        }

        $this->appendEvidence([
            'test' => $this->name(),
            'holder' => ['lock' => $holder['lock'], 'locked_at' => $holderResult['locked_at'], 'released_at' => $releasedAt,
                'then' => array_column($holder['then'] ?? [], 'action')],
            'waiters_observed' => $run['evidence']['waiters_observed'],
            'contenders' => array_map(fn (array $c) => [
                'action' => $c['action'],
                'started_before_release_ms' => round(($releasedAt - $c['started_at']) * 1000, 1),
                'finished_after_release_ms' => round(($c['finished_at'] - $releasedAt) * 1000, 1),
                'ok' => $c['data']['ok'] ?? null,
                'code' => $c['data']['code'] ?? null,
            ], $run['contenders']),
        ]);

        return $run;
    }

    /**
     * Append this scenario's evidence to a local JSON file (git-ignored storage; timings and outcomes only, no
     * secrets) so a complete suite run leaves one record of every scenario for the verification report.
     *
     * @param  array<string, mixed>  $entry
     */
    private function appendEvidence(array $entry): void
    {
        $file = storage_path('framework/testing/mysql-concurrency-evidence.json');
        $log = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
        $log[] = ['class' => static::class] + $entry;
        @file_put_contents($file, json_encode($log, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /**
     * @param  list<array>  $contenders
     * @return array{ok: list<array>, refused: list<array>}
     */
    protected function partition(array $contenders): array
    {
        $ok = array_values(array_filter($contenders, fn ($c) => ($c['data']['ok'] ?? null) === true));
        $refused = array_values(array_filter($contenders, fn ($c) => ($c['data']['ok'] ?? null) === false));
        $this->assertCount(count($contenders), array_merge($ok, $refused), 'Every contender must report ok or a refusal.');

        return ['ok' => $ok, 'refused' => $refused];
    }

    /**
     * @param  list<array>  $refused
     */
    protected function assertAllRefusedWith(int|array $codes, array $refused): void
    {
        $codes = (array) $codes;
        foreach ($refused as $r) {
            $this->assertContains($r['data']['code'] ?? null, $codes,
                "Refusal of {$r['action']} must be one of ".json_encode($codes).': '.json_encode($r['data']));
        }
    }

    protected function eventCount(int $profileId, StatusEventType $event): int
    {
        return CoachStatusEvent::query()->where('coach_profile_id', $profileId)->where('event', $event->value)->count();
    }

    protected function photoDirectory(): CoachPhotoDirectory
    {
        $dir = $this->app->make(CoachPhotoDirectory::class);
        $this->assertSame(CoachPhotoDirectory::TESTING_MYSQL, $dir->kind, 'The MySQL suite uses only its own root.');
        $dir->assertSafe();

        return $dir;
    }

    /**
     * A photo row in the given state with a real file in the MySQL suite's root; the file is removed after the test.
     */
    protected function photoWithFile(int $userId, CoachPhotoState $state): CoachPhoto
    {
        $photo = CoachPhoto::factory()->state(['user_id' => $userId, 'state' => $state])->create();
        $file = $this->photoDirectory()->path($photo->path);
        file_put_contents($file, CoachImageFixtures::jpegBaseline());
        $this->beforeApplicationDestroyed(function () use ($file) {
            if (is_file($file)) {
                @unlink($file);
            }
        });

        return $photo;
    }
}
