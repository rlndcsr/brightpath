<?php

namespace Tests\Feature\Coach;

use App\Coach\CoachEligibility;
use App\Enums\ActivationBasis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * The development Coach activation exception in committed configuration (research R7; TR-031, SPR-009,
 * FR-009 to FR-011): disabled and empty by default, forced off for tests, never naming a real account, and
 * never carrying a secret. The reserved domain list lives in code, so configuration alone cannot designate a
 * real address.
 */
class DevelopmentActivationConfigTest extends TestCase
{
    use InteractsWithCoach, RefreshDatabase;

    private const RESERVED_EMAIL = '/^[^@\s]+@(example\.(com|net|org)|([a-z0-9-]+\.)+(test|example|invalid))$/i';

    private function backendFile(string $relative): string
    {
        $contents = file_get_contents(base_path($relative));
        $this->assertIsString($contents, $relative);

        return $contents;
    }

    /**
     * Committed configuration files that could carry an account designation or a secret.
     *
     * @return array<string, string> relative path => contents
     */
    private function committedConfiguration(): array
    {
        $files = ['.env.example', 'phpunit.xml'];

        if (is_file(base_path('phpunit.mysql.xml'))) {
            $files[] = 'phpunit.mysql.xml';
        }

        foreach (glob(config_path('*.php')) as $path) {
            $files[] = 'config/'.basename($path);
        }

        $contents = [];
        foreach ($files as $file) {
            $contents[$file] = $this->backendFile($file);
        }

        return $contents;
    }

    /**
     * @return array<string, string> KEY => value from a dotenv-style file (comments and blank lines skipped)
     */
    private function dotenv(string $contents): array
    {
        $values = [];
        foreach (preg_split('/\R/', $contents) as $line) {
            if (preg_match('/^\s*([A-Z0-9_]+)\s*=\s*(.*)$/', $line, $match) === 1) {
                $values[$match[1]] = trim($match[2]);
            }
        }

        return $values;
    }

    public function test_the_config_file_defaults_are_disabled_and_empty(): void
    {
        $config = $this->backendFile('config/brightpath.php');

        $this->assertStringContainsString("(bool) env('BRIGHTPATH_DEV_COACH_ACTIVATION', false)", $config);
        $this->assertStringContainsString("env('BRIGHTPATH_DEV_COACH_ACCOUNTS', '')", $config);
    }

    public function test_the_example_environment_is_disabled_and_empty(): void
    {
        $values = $this->dotenv($this->backendFile('.env.example'));

        $this->assertSame('false', $values['BRIGHTPATH_DEV_COACH_ACTIVATION'] ?? null);
        $this->assertSame('', $values['BRIGHTPATH_DEV_COACH_ACCOUNTS'] ?? null);
    }

    public function test_the_test_configuration_forces_the_exception_off(): void
    {
        $phpunit = $this->backendFile('phpunit.xml');

        $this->assertMatchesRegularExpression(
            '/<env name="BRIGHTPATH_DEV_COACH_ACTIVATION" value="false" force="true"\s*\/>/', $phpunit);
        $this->assertMatchesRegularExpression(
            '/<env name="BRIGHTPATH_DEV_COACH_ACCOUNTS" value="" force="true"\s*\/>/', $phpunit);

        $this->assertFalse(config('brightpath.dev_coach_activation'));
        $this->assertSame('', config('brightpath.dev_coach_accounts'));
        $this->assertFalse(app()->environment('local'));
    }

    public function test_no_committed_configuration_names_a_coach_account(): void
    {
        foreach ($this->committedConfiguration() as $file => $contents) {
            if (preg_match_all('/BRIGHTPATH_DEV_COACH_ACCOUNTS["\']?[ \t]*(?:=|value=)[ \t]*["\']?([^"\'\r\n]*)/', $contents, $matches)) {
                foreach ($matches[1] as $value) {
                    $this->assertSame('', trim($value), "{$file} designates a Coach account.");
                }
            }
        }
    }

    public function test_every_email_in_committed_configuration_is_on_a_reserved_fictional_domain(): void
    {
        $found = 0;

        foreach ($this->committedConfiguration() as $file => $contents) {
            preg_match_all('/[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)+/', $contents, $matches);

            foreach ($matches[0] as $email) {
                $found++;
                $this->assertMatchesRegularExpression(self::RESERVED_EMAIL, $email, "{$file} contains {$email}.");
                $this->assertTrue(CoachEligibility::isReservedFictionalEmail($email), "{$file} contains {$email}.");
            }
        }

        // The scan reads real files: the example sender address is always present.
        $this->assertGreaterThan(0, $found);
    }

    public function test_the_example_environment_carries_no_secret(): void
    {
        $values = $this->dotenv($this->backendFile('.env.example'));

        foreach ($values as $key => $value) {
            if (preg_match('/(PASSWORD|SECRET|_KEY$|KEY_ID$|TOKEN)/', $key) === 1) {
                $this->assertContains($value, ['', 'null'], "{$key} must be empty in .env.example.");
            }
        }

        $this->assertArrayHasKey('DB_PASSWORD', $values);
        $this->assertArrayHasKey('APP_KEY', $values);
    }

    public function test_the_reserved_domain_list_is_code_not_configuration(): void
    {
        $this->assertNull(config('brightpath.reserved_domains'));
        $this->assertStringNotContainsString('RESERVED', $this->backendFile('config/brightpath.php'));

        // Allowlisting a real-looking address in memory cannot make it eligible.
        $user = $this->makeCoachAccount(['email' => 'fictional-coach@gmail.com']);
        $this->enableCoachActivation($user);

        $this->assertFalse(app(CoachEligibility::class)->isEligible($user));
    }

    public function test_non_local_environments_deny_a_persisted_allowlisted_account_with_the_flag_on(): void
    {
        $user = $this->makeCoachAccount();
        $this->enableCoachActivation($user);
        $this->assertTrue(app(CoachEligibility::class)->isEligible($user));

        foreach (['production', 'staging', 'testing'] as $environment) {
            $this->setEnvironment($environment);
            $this->assertFalse(app(CoachEligibility::class)->isEligible($user), $environment);
        }
    }

    public function test_evaluating_eligibility_runs_no_query_and_writes_nothing(): void
    {
        $user = $this->makeCoachAccount(['email_verified_at' => null]);
        $this->enableCoachActivation($user);

        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });

        app(CoachEligibility::class)->isEligible($user);
        app(CoachEligibility::class)->activationBasisFor($user);
        $this->setEnvironment('production');
        app(CoachEligibility::class)->isEligible($user);

        $this->assertSame(0, $queries);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    // ─── Feature 003: the local standard activation setting (T045; FR-048, PD-E) ─────

    public function test_the_local_standard_setting_defaults_to_false_and_is_documented_as_false(): void
    {
        $this->assertStringContainsString(
            "'local_standard_coach_activation' => env('BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION', false) === true,",
            $this->backendFile('config/brightpath.php'));
        $this->assertSame('false', $this->dotenv($this->backendFile('.env.example'))['BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION'] ?? null);
    }

    public function test_both_test_configurations_force_the_local_standard_setting_off(): void
    {
        foreach (['phpunit.xml', 'phpunit.mysql.xml'] as $file) {
            $this->assertMatchesRegularExpression(
                '/<env name="BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION" value="false" force="true"\s*\/>/',
                $this->backendFile($file), $file);
        }
        // Regression (2026-12-30): the MySQL suite also pins it in $_SERVER, which <env force> never changes and
        // Laravel's env() reads first, so an exported shell value cannot enable it in the parent process.
        $this->assertMatchesRegularExpression(
            '/<server name="BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION" value="false"\s*\/>/',
            $this->backendFile('phpunit.mysql.xml'));

        $this->assertFalse(config('brightpath.local_standard_coach_activation'));
        $this->assertFalse(app()->environment('local'));
    }

    // ─── Strict parsing of the local standard setting (owner-approved remediation, 2026-12-22) ─────

    private const LOCAL_STANDARD_KEY = 'BRIGHTPATH_LOCAL_STANDARD_COACH_ACTIVATION';

    /**
     * The value the real config/brightpath.php produces for a raw process value of the setting (null = not set),
     * through Laravel's own env() normalization. The previous $_SERVER, $_ENV and getenv() values are restored.
     */
    private function effectiveLocalStandardSetting(?string $raw): mixed
    {
        $key = self::LOCAL_STANDARD_KEY;
        $server = array_key_exists($key, $_SERVER) ? [$_SERVER[$key]] : [];
        $env = array_key_exists($key, $_ENV) ? [$_ENV[$key]] : [];
        $process = getenv($key);

        try {
            if ($raw === null) {
                unset($_SERVER[$key], $_ENV[$key]);
                putenv($key);
            } else {
                $_SERVER[$key] = $raw;
                $_ENV[$key] = $raw;
                putenv("{$key}={$raw}");
            }

            $config = require base_path('config/brightpath.php');

            return $config['local_standard_coach_activation'];
        } finally {
            unset($_SERVER[$key], $_ENV[$key]);
            if ($server !== []) {
                $_SERVER[$key] = $server[0];
            }
            if ($env !== []) {
                $_ENV[$key] = $env[0];
            }
            $process === false ? putenv($key) : putenv("{$key}={$process}");
        }
    }

    /** @return array<string, array{0: ?string, 1: bool}> */
    public static function localStandardRawValues(): array
    {
        return [
            'true' => ['true', true],
            'TRUE' => ['TRUE', true],
            'True' => ['True', true],
            '(true)' => ['(true)', true],
            'missing' => [null, false],
            'false' => ['false', false],
            'FALSE' => ['FALSE', false],
            '(false)' => ['(false)', false],
            'empty string' => ['', false],
            'null' => ['null', false],
            'empty' => ['empty', false],
            '0' => ['0', false],
            '1' => ['1', false],
            'yes' => ['yes', false],
            'on' => ['on', false],
            'off' => ['off', false],
            'no' => ['no', false],
            'enabled' => ['enabled', false],
            'disabled' => ['disabled', false],
            'leading space' => [' true', false],
            'trailing space' => ['true ', false],
            'quoted in the process value' => ['"true"', false],
            'misspelt' => ['ture', false],
        ];
    }

    #[DataProvider('localStandardRawValues')]
    public function test_only_the_explicit_boolean_true_enables_the_local_standard_setting(?string $raw, bool $expected): void
    {
        $this->assertSame($expected, $this->effectiveLocalStandardSetting($raw));
    }

    /**
     * PHPUnit applies the forced value="false" as an empty string (its XML loader reads "false" as a boolean), which the
     * strict setting reads as off; the helper must leave exactly that in place.
     */
    public function test_reading_a_raw_value_leaves_the_forced_test_value_in_place(): void
    {
        $key = self::LOCAL_STANDARD_KEY;
        $before = [$_SERVER[$key] ?? '(unset)', $_ENV[$key] ?? '(unset)', getenv($key)];

        $this->assertTrue($this->effectiveLocalStandardSetting('true'));
        $this->assertFalse($this->effectiveLocalStandardSetting(null));

        $this->assertSame($before, [$_SERVER[$key] ?? '(unset)', $_ENV[$key] ?? '(unset)', getenv($key)]);
        $this->assertNotSame(true, env($key));
        $this->assertFalse((require base_path('config/brightpath.php'))['local_standard_coach_activation']);
        $this->assertFalse(config('brightpath.local_standard_coach_activation'));
    }

    /** @return array<string, array{0: ?string, 1: bool}> */
    public static function localStandardEligibilityValues(): array
    {
        return [
            'true' => ['true', true],
            '(true)' => ['(true)', true],
            'missing' => [null, false],
            'false' => ['false', false],
            '1' => ['1', false],
            'yes' => ['yes', false],
            'on' => ['on', false],
            'off' => ['off', false],
            'enabled' => ['enabled', false],
        ];
    }

    /**
     * End to end from the raw value: the effective setting, in the exact local environment, for an active account with
     * current-email evidence. Only the explicit true admits it, with the local_standard basis.
     */
    #[DataProvider('localStandardEligibilityValues')]
    public function test_the_effective_setting_decides_local_standard_eligibility(?string $raw, bool $admitted): void
    {
        $user = $this->giveVerificationEvidence($this->makeCoachAccount(['email' => 'strict.flag@example.com']));
        $this->setEnvironment('local');
        config(['brightpath.local_standard_coach_activation' => $this->effectiveLocalStandardSetting($raw)]);

        $eligibility = app(CoachEligibility::class);
        $this->assertTrue($eligibility->meetsStandardRules($user));
        $this->assertSame($admitted, $eligibility->localStandardPathSatisfied($user));
        $this->assertSame($admitted ? ActivationBasis::LocalStandard : null, $eligibility->activationBasisFor($user));
    }

    public function test_the_explicit_true_still_needs_the_exact_local_environment_and_current_evidence(): void
    {
        $verified = $this->giveVerificationEvidence($this->makeCoachAccount(['email' => 'strict.evidence@example.com']));
        $timestampOnly = $this->makeCoachAccount(['email' => 'strict.timestamp@example.com', 'email_verified_at' => now()]);
        $eligibility = app(CoachEligibility::class);

        foreach (['testing', 'staging', 'production'] as $environment) {
            $this->setEnvironment($environment);
            config(['brightpath.local_standard_coach_activation' => $this->effectiveLocalStandardSetting('true')]);
            $this->assertFalse($eligibility->localStandardPathSatisfied($verified), $environment);
        }

        $this->setEnvironment('local');
        config(['brightpath.local_standard_coach_activation' => $this->effectiveLocalStandardSetting('true')]);
        $this->assertTrue($eligibility->localStandardPathSatisfied($verified));
        $this->assertFalse($eligibility->localStandardPathSatisfied($timestampOnly));
    }
}
