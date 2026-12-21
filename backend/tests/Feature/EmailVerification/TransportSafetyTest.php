<?php

namespace Tests\Feature\EmailVerification;

use App\EmailVerification\VerificationTransport;
use App\Mail\VerifyEmailAddress;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithVerificationMail;
use Tests\Support\CapturingTransport;
use Tests\Support\ThrowingTransport;
use Tests\TestCase;

/**
 * The transport allowlist (T008; TC-3, research R10; FR-027, FR-047): smtp everywhere, array only under "testing",
 * everything else refused before any hand-off and logged only as a fixed message with no recipient, token or link.
 */
class TransportSafetyTest extends TestCase
{
    use InteractsWithVerificationMail;

    private const RECIPIENT = 'transport.check@example.test';

    private const URL = 'http://localhost:3000/verify-email#token=TransportSafetyFixtureToken0123456789abcdefg';

    private function mail(): VerifyEmailAddress
    {
        return new VerifyEmailAddress(self::URL, 'Ana');
    }

    /**
     * @return array<string, array{0: ?string, 1: string, 2: bool}>
     */
    public static function matrix(): array
    {
        $cases = [];
        foreach (['testing', 'local', 'production', 'staging'] as $env) {
            $cases["smtp {$env}"] = ['smtp', $env, true];
            $cases["array {$env}"] = ['array', $env, $env === 'testing'];
            foreach (['log', 'sendmail', 'failover', 'roundrobin', 'ses', 'ses-v2', 'postmark', 'resend', 'mailgun', 'unknown', ''] as $t) {
                $cases["{$t} {$env}"] = [$t, $env, false];
            }
            $cases["null {$env}"] = [null, $env, false];
        }

        return $cases;
    }

    #[DataProvider('matrix')]
    public function test_the_allowlist(?string $transport, string $environment, bool $permitted): void
    {
        $this->assertSame($permitted, VerificationTransport::permits($transport, $environment));
    }

    public function test_the_array_mailer_is_used_under_testing(): void
    {
        $this->captureLogs();
        /** @var ArrayTransport $array */
        $array = Mail::mailer()->getSymfonyTransport();

        $this->assertTrue(app(VerificationTransport::class)->deliver($this->mail(), self::RECIPIENT, 7));

        $this->assertSame(1, $array->messages()->count());
        $this->assertSame(self::RECIPIENT, $this->recipientOf($array->messages()->first()));
        $this->assertSame([], $this->loggedMessages());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function refusedMailers(): array
    {
        return ['log' => ['log'], 'sendmail' => ['sendmail'], 'failover' => ['failover'], 'roundrobin' => ['roundrobin'],
            'ses' => ['ses'], 'unknown' => ['does-not-exist']];
    }

    #[DataProvider('refusedMailers')]
    public function test_a_refused_mailer_is_never_resolved_or_used(string $mailer): void
    {
        $this->captureLogs();
        /** @var ArrayTransport $array */
        $array = Mail::mailer('array')->getSymfonyTransport();
        config(['mail.default' => $mailer]);

        $this->assertFalse(app(VerificationTransport::class)->deliver($this->mail(), self::RECIPIENT, 7));

        $this->assertSame(['Verification email not sent: mailer not allowed'], $this->loggedMessages());
        $this->assertSame(['user_id' => 7], $this->logged[0]->context);
        $this->assertSame(0, $array->messages()->count());
        $this->assertFalse(str_contains($this->loggedText(), self::RECIPIENT), 'No recipient logged.');
        $this->assertFalse(str_contains($this->loggedText(), 'verify-email'), 'No link logged.');
    }

    public function test_a_mailer_named_smtp_with_another_transport_is_refused(): void
    {
        $this->captureLogs();
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.transport' => 'log']);

        $this->assertFalse(app(VerificationTransport::class)->deliver($this->mail(), self::RECIPIENT, 7));
        $this->assertSame(['Verification email not sent: mailer not allowed'], $this->loggedMessages());
    }

    /**
     * T022 finding (Medium): a mailer `url` replaces the configured transport with its scheme (MailManager::getConfig),
     * and the legacy top-level `mail.driver` replaces the whole mailer configuration. Either could route the link to
     * the log transport while the mailer still reads "smtp", so both are refused before the mailer is resolved.
     */
    #[DataProvider('overridingConfiguration')]
    public function test_configuration_that_overrides_the_transport_is_refused(array $config): void
    {
        $this->captureLogs();
        $this->app['env'] = 'local';
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.transport' => 'smtp', ...$config]);

        $this->assertFalse(app(VerificationTransport::class)->deliver($this->mail(), self::RECIPIENT, 7));
        $this->assertSame(['Verification email not sent: mailer not allowed'], $this->loggedMessages());
        $this->assertFalse(str_contains($this->loggedText(), self::RECIPIENT), 'No recipient logged.');
        $this->assertFalse(str_contains($this->loggedText(), 'verify-email'), 'No link logged.');
    }

    public static function overridingConfiguration(): array
    {
        return [
            'log url' => [['mail.mailers.smtp.url' => 'log://localhost']],
            'smtp url' => [['mail.mailers.smtp.url' => 'smtp://127.0.0.1:1025']],
            'sendmail url' => [['mail.mailers.smtp.url' => 'sendmail://localhost']],
            'legacy driver' => [['mail.driver' => 'log']],
        ];
    }

    public function test_the_array_mailer_is_refused_outside_testing(): void
    {
        $this->captureLogs();
        /** @var ArrayTransport $array */
        $array = Mail::mailer()->getSymfonyTransport();
        $this->app['env'] = 'local';

        $this->assertFalse(app(VerificationTransport::class)->deliver($this->mail(), self::RECIPIENT, 7));

        $this->assertSame(0, $array->messages()->count());
        $this->assertSame(['Verification email not sent: mailer not allowed'], $this->loggedMessages());
    }

    public function test_smtp_is_used_outside_testing(): void
    {
        $this->app['env'] = 'local';
        $capture = $this->useInMemorySmtp(new CapturingTransport);

        $this->assertTrue(app(VerificationTransport::class)->deliver($this->mail(), self::RECIPIENT, 7));
        $this->assertCount(1, $capture->messages);
    }

    public function test_a_failed_hand_off_is_caught_and_logged_without_its_message(): void
    {
        $this->captureLogs();
        $throwing = $this->failMail();

        $this->assertFalse(app(VerificationTransport::class)->deliver($this->mail(), self::RECIPIENT, 7));

        $this->assertSame(1, $throwing->attempts);
        $this->assertSame(['Verification email hand-off failed.'], $this->loggedMessages());
        $this->assertSame(['user_id', 'exception'], array_keys($this->logged[0]->context));
        $this->assertFalse(str_contains($this->loggedText(), ThrowingTransport::MESSAGE_MARKER), 'No transport message logged.');
        $this->assertFalse(str_contains($this->loggedText(), self::RECIPIENT), 'No recipient logged.');
        $this->assertFalse(str_contains($this->loggedText(), 'verify-email'), 'No link logged.');
    }

    public function test_the_smtp_timeout_defaults_to_ten_seconds(): void
    {
        $this->assertSame(10, config('mail.mailers.smtp.timeout'));
    }

    public function test_the_frontend_url_is_the_first_configured_origin(): void
    {
        $this->assertSame('http://localhost:3000', config('brightpath.frontend_url'));

        $previous = [$_ENV['FRONTEND_URL'] ?? null, $_SERVER['FRONTEND_URL'] ?? null];
        $_ENV['FRONTEND_URL'] = $_SERVER['FRONTEND_URL'] = ' http://app.example.test/ , http://other.example.test';
        try {
            $config = require config_path('brightpath.php');
        } finally {
            [$_ENV['FRONTEND_URL'], $_SERVER['FRONTEND_URL']] = $previous;
        }

        $this->assertSame('http://app.example.test', $config['frontend_url']);
    }

    public function test_the_env_example_documents_local_smtp_without_secrets(): void
    {
        $lines = file(base_path('.env.example'), FILE_IGNORE_NEW_LINES) ?: [];
        $values = [];
        foreach ($lines as $line) {
            if (preg_match('/^(MAIL_[A-Z_]+)=(.*)$/', $line, $m) === 1) {
                $values[$m[1]] = $m[2];
            }
        }

        $this->assertSame('smtp', $values['MAIL_MAILER'] ?? null);
        $this->assertSame('127.0.0.1', $values['MAIL_HOST'] ?? null);
        $this->assertSame('1025', $values['MAIL_PORT'] ?? null);
        $this->assertSame('10', $values['MAIL_TIMEOUT'] ?? null);
        $this->assertArrayHasKey('MAIL_FROM_ADDRESS', $values);
        foreach (['MAIL_USERNAME', 'MAIL_PASSWORD'] as $secret) {
            $this->assertContains($values[$secret] ?? 'null', ['', 'null'], "{$secret} carries no secret");
        }
    }
}
