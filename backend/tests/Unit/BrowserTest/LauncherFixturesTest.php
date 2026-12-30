<?php

namespace Tests\Unit\BrowserTest;

use Database\Seeders\BrowserTest\CoachStateFixtureSeeder;
use PHPUnit\Framework\TestCase;

/** Feature 004 T046 and T051: the browser-test launcher and its fixtures agree, and every kind of start keeps its guards. */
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

    public function test_every_start_keeps_the_guards_with_or_without_a_mail_service(): void
    {
        $launcher = $this->launcher();
        $start = substr($launcher, (int) strpos($launcher, "\nif (\$Start) {"));
        $served = (int) strpos($start, 'Start-Process -FilePath (Get-Command php)');

        // Unconditional, before anything is served: free ports, the database preflight and the effective mail settings.
        foreach (['@($BackendPort, $FrontendPort, $MailSmtpPort, $MailHttpPort)', 'BrowserTestPreflightSeeder', "\n    Assert-EffectiveMailConfiguration"] as $guard) {
            $position = strpos($start, $guard);
            $this->assertIsInt($position, $guard);
            $this->assertLessThan($served, $position, $guard);
        }
        // The mail service starts only after those guards, and only when there is one.
        $mail = strpos($start, '$mail = Start-TestMail $mailService');
        $this->assertIsInt($mail);
        $this->assertLessThan($mail, strpos($start, "\n    Assert-EffectiveMailConfiguration"));
        $this->assertStringContainsString('if ($WithoutMail) { $null } else { Resolve-MailService }', $start);
        $this->assertStringContainsString('if ($WithoutMail -and (-not $Start -or $MailpitPath))', $launcher);
        $this->assertStringContainsString("\$env:MAIL_HOST = '127.0.0.1'", $launcher);
        $this->assertStringContainsString('$env:MAIL_PORT = "$MailSmtpPort"', $launcher);
    }

    public function test_the_mail_catcher_runs_sandboxed_on_the_launcher_ports_without_secrets(): void
    {
        $launcher = $this->launcher();
        $catcher = (string) file_get_contents(__DIR__.'/../../../../frontend/scripts/mail-catcher.mjs');

        // Mailpit stays optional and pinned to the approved file.
        $this->assertStringContainsString('executable = (Resolve-ApprovedMailpit $MailpitPath)', $launcher);
        $this->assertMatchesRegularExpression("/\\\$ApprovedMailpitSha256 = '[0-9a-f]{64}'/", $launcher);

        $this->assertStringContainsString("arguments = @('--permission', '--no-experimental-sqlite', ", $launcher);
        $this->assertDoesNotMatchRegularExpression('/--allow-(fs-write|child-process|worker|addons|wasi)/', $launcher);
        $this->assertStringContainsString("@('SystemRoot', 'windir', 'SystemDrive', 'TEMP', 'TMP') -notcontains", $launcher);

        foreach (['Smtp' => 'SMTP_PORT', 'Http' => 'HTTP_PORT'] as $name => $constant) {
            $this->assertSame(1, preg_match('/\$Mail'.$name.'Port = (\d+)/', $launcher, $port));
            $this->assertStringContainsString("const {$constant} = {$port[1]};", $catcher);
        }
        $this->assertStringContainsString('const HOST = "127.0.0.1";', $catcher);
        $this->assertSame(1, preg_match("/MAIL_FROM_ADDRESS = '([^']+)'/", $launcher, $sender));
        $this->assertStringContainsString("const SENDER = \"{$sender[1]}\";", $catcher);
    }

    private function launcher(): string
    {
        return str_replace("\r\n", "\n", (string) file_get_contents(__DIR__.'/../../../scripts/browser-test-backend.ps1'));
    }
}
