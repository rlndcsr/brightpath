<?php

namespace Tests\MySql;

use App\Enums\ActivationBasis;
use App\Enums\CoachStatusEvent as StatusEventType;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachProfile;
use App\Models\CoachStatusEvent;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithCoach;
use Tests\MySql\Support\ConcurrencyAssertions;
use Tests\MySql\Support\WorkerHarness;

/**
 * Feature 003 T047 (AG-3; TR-015 concurrency, US6-12): concurrent activations through the local standard pathway.
 *
 * The account is a verified fictional account that is NOT allowlisted, so only the local standard pathway can admit
 * it; each worker enables that pathway in memory (environment "local" and its setting), as the fictional-path workers
 * do. Run by the owner only (phpunit.mysql.xml).
 */
class LocalStandardActivationConcurrencyTest extends MySqlTestCase
{
    use ConcurrencyAssertions, InteractsWithCoach;

    public function test_two_concurrent_local_standard_activations_create_one_profile_and_one_event(): void
    {
        $user = $this->giveVerificationEvidence($this->makeCompleteDraft(eligible: false));
        $draft = CoachOnboardingDraft::query()->where('user_id', $user->id)->firstOrFail();
        $params = ['user_id' => $user->id, 'draft_id' => $draft->public_id, 'revision' => $draft->revision,
            'local_standard' => true];

        $run = $this->contend(
            ['lock' => 'account', 'id' => $user->id],
            array_fill(0, 2, ['action' => 'activate-draft', 'params' => $params]),
        );

        ['ok' => $ok, 'refused' => $refused] = $this->partition($run['contenders']);
        $this->assertCount(1, $ok, 'Exactly one activation succeeds.');
        $this->assertCount(1, $refused);
        $this->assertAllRefusedWith(409, $refused);

        $this->assertSame(1, CoachProfile::query()->count(), 'Exactly one profile.');
        $this->assertSame(0, CoachOnboardingDraft::query()->count(), 'No draft remains.');
        $profile = CoachProfile::query()->firstOrFail();
        $this->assertSame($ok[0]['data']['profile_id'], $profile->id);
        $this->assertSame(ActivationBasis::LocalStandard->value,
            DB::table('coach_profiles')->where('id', $profile->id)->value('activation_basis'));
        $this->assertSame(1, $this->eventCount($profile->id, StatusEventType::Activated), 'Exactly one activated event.');
        $this->assertSame(1, CoachStatusEvent::query()->count(), 'No other event.');
        $this->assertSame([ActivationBasis::LocalStandard->value],
            DB::table('coach_status_events')->pluck('activation_basis')->all());
    }

    public function test_without_the_local_standard_setting_concurrent_activations_create_nothing(): void
    {
        $user = $this->giveVerificationEvidence($this->makeCompleteDraft(eligible: false));
        $draft = CoachOnboardingDraft::query()->where('user_id', $user->id)->firstOrFail();
        $params = ['user_id' => $user->id, 'draft_id' => $draft->public_id, 'revision' => $draft->revision];

        $run = $this->contend(
            ['lock' => 'account', 'id' => $user->id],
            array_fill(0, 2, ['action' => 'activate-draft', 'params' => $params]),
        );

        ['ok' => $ok, 'refused' => $refused] = $this->partition($run['contenders']);
        $this->assertCount(0, $ok);
        $this->assertAllRefusedWith(403, $refused);
        $this->assertSame(0, CoachProfile::query()->count());
        $this->assertSame(1, CoachOnboardingDraft::query()->count(), 'The draft is kept.');
        $this->assertSame(0, CoachStatusEvent::query()->count());
    }

    /**
     * Regression (2026-12-30): the owner's backend/.env enables the local standard setting for manual acceptance, and
     * workers used to read it because Windows drops the empty value PHPUnit forces. Here the surrounding parent
     * environment ($_SERVER, $_ENV and getenv(), as an exported shell variable would) enables that setting AND the
     * development exception for this very account; every worker must still start from the forced configuration, so
     * concurrent activations are refused and create nothing.
     */
    public function test_the_disabled_scenario_stays_disabled_when_the_surrounding_environment_enables_activation(): void
    {
        $user = $this->giveVerificationEvidence($this->makeCompleteDraft(eligible: false));
        $draft = CoachOnboardingDraft::query()->where('user_id', $user->id)->firstOrFail();
        $params = ['user_id' => $user->id, 'draft_id' => $draft->public_id, 'revision' => $draft->revision];

        $this->surroundingEnvironment([
            'BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION' => 'true',
            'BRIGHTPATH_DEV_COACH_ACTIVATION' => 'true',
            'BRIGHTPATH_DEV_COACH_ACCOUNTS' => $user->email,
        ]);
        $env = WorkerHarness::childEnvironment();
        $this->assertSame('false', $env['BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION']);
        $this->assertSame('false', $env['BRIGHTPATH_DEV_COACH_ACTIVATION']);
        $this->assertSame(WorkerHarness::EMPTY_VALUE, $env['BRIGHTPATH_DEV_COACH_ACCOUNTS']);

        $run = $this->contend(
            ['lock' => 'account', 'id' => $user->id],
            array_fill(0, 2, ['action' => 'activate-draft', 'params' => $params]),
        );

        ['ok' => $ok, 'refused' => $refused] = $this->partition($run['contenders']);
        $this->assertCount(0, $ok);
        $this->assertCount(2, $refused);
        $this->assertAllRefusedWith(403, $refused);
        $this->assertSame(0, CoachProfile::query()->count());
        $this->assertSame(1, CoachOnboardingDraft::query()->count(), 'The draft is kept.');
        $this->assertSame(0, CoachStatusEvent::query()->count());
    }

    /**
     * FR-046 (a): with the setting enabled in memory, any environment other than exactly "local" admits nobody, under
     * real contention too.
     */
    public function test_the_enabled_setting_outside_the_local_environment_creates_nothing(): void
    {
        foreach (['testing', 'staging', 'production'] as $environment) {
            $user = $this->giveVerificationEvidence($this->makeCompleteDraft(eligible: false));
            $draft = CoachOnboardingDraft::query()->where('user_id', $user->id)->firstOrFail();
            $params = ['user_id' => $user->id, 'draft_id' => $draft->public_id, 'revision' => $draft->revision,
                'local_standard' => true, 'environment' => $environment];

            $run = $this->contend(
                ['lock' => 'account', 'id' => $user->id],
                array_fill(0, 2, ['action' => 'activate-draft', 'params' => $params]),
            );

            ['ok' => $ok, 'refused' => $refused] = $this->partition($run['contenders']);
            $this->assertCount(0, $ok, $environment);
            $this->assertCount(2, $refused, $environment);
            $this->assertAllRefusedWith(403, $refused);
        }

        $this->assertSame(0, CoachProfile::query()->count());
        $this->assertSame(3, CoachOnboardingDraft::query()->count(), 'Every draft is kept.');
        $this->assertSame(0, CoachStatusEvent::query()->count());
    }

    /** @var array<string, array{server: array, env: array, process: string|false}> */
    private array $savedEnvironment = [];

    /**
     * Set variables in this (parent) process as an exported shell variable would appear: $_SERVER, $_ENV and getenv().
     * Restored in tearDown(). Only fictional values; this process's own configuration was read at boot and is unchanged.
     *
     * @param  array<string, string>  $values
     */
    private function surroundingEnvironment(array $values): void
    {
        foreach ($values as $key => $value) {
            $this->savedEnvironment[$key] ??= [
                'server' => array_key_exists($key, $_SERVER) ? [$_SERVER[$key]] : [],
                'env' => array_key_exists($key, $_ENV) ? [$_ENV[$key]] : [],
                'process' => getenv($key),
            ];
            $_SERVER[$key] = $value;
            $_ENV[$key] = $value;
            putenv("{$key}={$value}");
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->savedEnvironment as $key => $saved) {
            unset($_SERVER[$key], $_ENV[$key]);
            if ($saved['server'] !== []) {
                $_SERVER[$key] = $saved['server'][0];
            }
            if ($saved['env'] !== []) {
                $_ENV[$key] = $saved['env'][0];
            }
            $saved['process'] === false ? putenv($key) : putenv("{$key}={$saved['process']}");
        }
        $this->savedEnvironment = [];

        parent::tearDown();
    }
}
