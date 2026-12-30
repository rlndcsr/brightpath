<?php

namespace Tests\Unit\BrowserTest;

use Database\Seeders\BrowserTest\CoachStateFixtureSeeder;
use PHPUnit\Framework\TestCase;

/** Feature 004 T046: the browser-test launcher and its fixtures agree, and the start without Mailpit keeps its guards. */
class LauncherFixturesTest extends TestCase
{
    public function test_the_launcher_allowlist_is_exactly_the_allowlisted_fixture_set(): void
    {
        $this->assertSame(1, preg_match('/\$FixtureAllowlist = @\((.*?)\) -join/s', $this->launcher(), $list));
        preg_match_all("/'([^']+)'/", $list[1], $emails);

        $expected = array_column(array_filter(CoachStateFixtureSeeder::ACCOUNTS, fn (array $account) => $account[3]), 0);

        $this->assertEqualsCanonicalizing($expected, $emails[1]);
        foreach (CoachStateFixtureSeeder::ACCOUNTS as [$email]) {
            $this->assertStringEndsWith('@browser-test.example', $email);
        }
    }

    public function test_starting_without_mailpit_keeps_every_other_guard(): void
    {
        $launcher = $this->launcher();
        $start = substr($launcher, (int) strpos($launcher, "\nif (\$Start) {"));
        $served = (int) strpos($start, 'Start-Process -FilePath (Get-Command php)');

        // Unconditional, before anything is served: free ports, the database preflight and the effective mail settings.
        foreach (['@($BackendPort, $FrontendPort, $MailpitSmtpPort, $MailpitHttpPort)', 'BrowserTestPreflightSeeder', "\n    Assert-EffectiveMailConfiguration"] as $guard) {
            $position = strpos($start, $guard);
            $this->assertIsInt($position, $guard);
            $this->assertLessThan($served, $position, $guard);
        }
        $this->assertStringContainsString('else { Resolve-ApprovedMailpit $MailpitPath }', $start);
        $this->assertStringContainsString('if ($WithoutMailpit -and (-not $Start -or $MailpitPath))', $launcher);
        $this->assertStringContainsString("\$env:MAIL_HOST = '127.0.0.1'", $launcher);
    }

    private function launcher(): string
    {
        return str_replace("\r\n", "\n", (string) file_get_contents(__DIR__.'/../../../scripts/browser-test-backend.ps1'));
    }
}
