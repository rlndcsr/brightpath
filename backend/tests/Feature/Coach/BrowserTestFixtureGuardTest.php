<?php

namespace Tests\Feature\Coach;

use App\Models\User;
use Database\Seeders\BrowserTest\BrowserTestEnvironment;
use Database\Seeders\BrowserTest\BrowserTestPreflightSeeder;
use Database\Seeders\BrowserTest\CoachStateFixtureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * The browser-test seeders refuse to run anywhere but the isolated browser-test environment (research R17;
 * tasks.md T065). In this suite (testing environment, SQLite) every guard path must refuse and write nothing.
 * The positive path needs brightpath_browser_test and is exercised by the launcher's -Reset (AG-2).
 */
class BrowserTestFixtureGuardTest extends TestCase
{
    use RefreshDatabase;

    private const FLAG = 'BRIGHTPATH_BROWSER_TEST';

    protected function tearDown(): void
    {
        putenv(self::FLAG);
        unset($_ENV[self::FLAG], $_SERVER[self::FLAG]);

        parent::tearDown();
    }

    private function setFlag(): void
    {
        putenv(self::FLAG.'=true');
        $_ENV[self::FLAG] = 'true';
        $_SERVER[self::FLAG] = 'true';
    }

    private function assertRefused(string $expected, callable $run): void
    {
        try {
            $run();
            $this->fail('The guard did not refuse.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($expected, $e->getMessage());
        }
    }

    public function test_refuses_outside_the_local_environment(): void
    {
        $this->setFlag();

        $this->assertRefused('not exactly "local"', fn () => BrowserTestEnvironment::assertSafe());
    }

    public function test_refuses_local_without_the_browser_test_flag(): void
    {
        $this->app['env'] = 'local';

        $this->assertRefused('BRIGHTPATH_BROWSER_TEST is not true', fn () => BrowserTestEnvironment::assertSafe());
    }

    public function test_refuses_a_connection_that_is_not_mysql(): void
    {
        $this->app['env'] = 'local';
        $this->setFlag();

        $this->assertRefused('not MySQL', fn () => BrowserTestEnvironment::assertSafe());
    }

    public function test_the_fixture_seeder_refuses_and_writes_nothing(): void
    {
        $this->app['env'] = 'local';

        $this->assertRefused('refused', fn () => $this->seed(CoachStateFixtureSeeder::class));
        $this->assertSame(0, User::query()->count());
    }

    public function test_the_preflight_seeder_refuses(): void
    {
        $this->assertRefused('refused', fn () => $this->seed(BrowserTestPreflightSeeder::class));
    }

    public function test_grant_check_accepts_only_exact_database_level_grants(): void
    {
        $user = 'brightpath_browser_test@127.0.0.1';
        $usage = 'GRANT USAGE ON *.* TO `brightpath_browser_test`@`127.0.0.1`';
        $exact = 'GRANT ALL PRIVILEGES ON `brightpath\_browser\_test`.* TO `brightpath_browser_test`@`127.0.0.1`';

        $this->assertNull(BrowserTestEnvironment::grantViolation([$usage, $exact], $user, true));
        $this->assertNull(BrowserTestEnvironment::grantViolation(
            [$usage, 'GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, INDEX, ALTER ON `brightpath\_browser\_test`.* TO `brightpath_browser_test`@`127.0.0.1`'],
            $user, true));

        $refused = [
            'partial_revokes on' => [[$usage, $exact], true, false],
            'unescaped wildcard name' => [[$usage, 'GRANT ALL PRIVILEGES ON `brightpath_browser_test`.* TO `brightpath_browser_test`@`127.0.0.1`'], true, true],
            'development database' => [[$usage, $exact, 'GRANT SELECT ON `brightpath\_dev`.* TO `brightpath_browser_test`@`127.0.0.1`'], true, true],
            'global privilege' => [['GRANT SELECT ON *.* TO `brightpath_browser_test`@`127.0.0.1`', $exact], true, true],
            'grant option' => [[$usage, $exact.' WITH GRANT OPTION'], true, true],
            'other grantee' => [[$usage, 'GRANT ALL PRIVILEGES ON `brightpath\_browser\_test`.* TO `someone`@`127.0.0.1`'], true, true],
            'no database grant' => [[$usage], true, true],
            'outside the privilege list' => [[$usage, 'GRANT SELECT, SUPER ON `brightpath\_browser\_test`.* TO `brightpath_browser_test`@`127.0.0.1`'], true, true],
        ];
        foreach ($refused as $case => [$grants, , $partialRevokesOff]) {
            $this->assertNotNull(BrowserTestEnvironment::grantViolation($grants, $user, $partialRevokesOff), $case);
        }
    }

    public function test_fixture_accounts_are_on_the_reserved_browser_test_domain(): void
    {
        foreach (CoachStateFixtureSeeder::ACCOUNTS as [$email]) {
            $this->assertStringEndsWith('@browser-test.example', $email);
        }
    }
}
