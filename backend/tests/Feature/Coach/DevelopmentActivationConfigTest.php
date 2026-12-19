<?php

namespace Tests\Feature\Coach;

use App\Coach\CoachEligibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
}
