<?php

namespace Tests\Feature\EmailVerification;

use App\Mail\VerifyEmailAddress;
use Illuminate\Mail\Mailer;
use Illuminate\Mail\MailManager;
use Illuminate\Mail\Markdown;
use Illuminate\Mail\Message;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;
use SimpleXMLElement;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\RoundRobinTransport;
use Symfony\Component\Mime\Email;
use Tests\MySql\Support\WorkerHarness;
use Tests\Support\IsolatedMailManager;
use Tests\Support\MailIsolation;
use Tests\Support\NetworkBlockedTransport;
use Tests\TestCase;

/**
 * Test mail isolation (T008; H3, PD-F, FR-059; analysis finding N3): no automated test can route mail to an SMTP
 * server, in particular the owner's Mailpit on 127.0.0.1:1025.
 */
class TestMailIsolationTest extends TestCase
{
    public function test_both_phpunit_configurations_force_the_array_mailer(): void
    {
        foreach (['phpunit.xml', 'phpunit.mysql.xml'] as $file) {
            $xml = new SimpleXMLElement((string) file_get_contents(base_path($file)));
            $entries = $xml->xpath('/phpunit/php/env[@name="MAIL_MAILER"]') ?: [];

            $this->assertCount(1, $entries, "{$file}: exactly one MAIL_MAILER entry");
            $this->assertSame('array', (string) $entries[0]['value'], "{$file}: MAIL_MAILER is array");
            $this->assertSame('true', (string) $entries[0]['force'], "{$file}: MAIL_MAILER is forced");
        }
    }

    public function test_the_mysql_workers_are_forced_to_the_array_mailer(): void
    {
        $method = new ReflectionMethod(WorkerHarness::class, 'childEnvironment');

        $this->assertSame('array', $method->invoke(null)['MAIL_MAILER'] ?? null);
    }

    public function test_the_effective_runtime_mailer_and_transport_are_the_array_transport(): void
    {
        $this->assertSame('array', config('mail.default'));
        $this->assertSame('array', config('mail.mailers.array.transport'));
        $this->assertSame('array', $_ENV['MAIL_MAILER'] ?? getenv('MAIL_MAILER'));
        $this->assertInstanceOf(ArrayTransport::class, Mail::mailer()->getSymfonyTransport());
        $this->assertSame([], MailIsolation::inheritedMailVariableNames(), 'No MAIL_* variable is inherited from the shell.');
    }

    public function test_a_mail_sent_during_tests_is_captured_in_memory(): void
    {
        /** @var ArrayTransport $transport */
        $transport = Mail::mailer()->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport, 'Only the in-memory transport, which never opens a socket.');
        $before = $transport->messages()->count();

        Mail::raw('Isolation check.', fn (Message $m) => $m->to('isolation@example.test')->subject('Isolation'));

        $this->assertSame($before + 1, $transport->messages()->count());
    }

    public function test_the_guard_refuses_a_non_array_mailer(): void
    {
        config(['mail.default' => 'smtp']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('the effective default mailer is not the array mailer');

        MailIsolation::assertIsolated($this->app);
    }

    public function test_the_guard_refuses_an_array_mailer_whose_transport_was_changed(): void
    {
        config(['mail.mailers.array.transport' => 'smtp']);

        $this->expectException(RuntimeException::class);

        MailIsolation::assertIsolated($this->app);
    }

    /**
     * T023 incident correction: however a test reconfigures mail after the application booted, resolving a mailer
     * never builds a real transport. Resolution only; nothing is sent.
     */
    #[DataProvider('realTransportConfiguration')]
    public function test_a_reconfigured_mailer_resolves_to_the_blocking_transport(array $config): void
    {
        config(['mail.default' => 'smtp', ...$config]);

        $this->assertInstanceOf(NetworkBlockedTransport::class, Mail::mailer('smtp')->getSymfonyTransport());
    }

    public static function realTransportConfiguration(): array
    {
        return [
            'smtp transport' => [['mail.mailers.smtp.transport' => 'smtp', 'mail.mailers.smtp.url' => null]],
            'upper-case SMTP' => [['mail.mailers.smtp.transport' => 'SMTP', 'mail.mailers.smtp.url' => null]],
            'mixed-case Smtp' => [['mail.mailers.smtp.transport' => 'Smtp', 'mail.mailers.smtp.url' => null]],
            'smtp url' => [['mail.mailers.smtp.url' => 'smtp://127.0.0.1:1025']],
            'smtps url' => [['mail.mailers.smtp.url' => 'smtps://127.0.0.1:465']],
            'sendmail transport' => [['mail.mailers.smtp.transport' => 'sendmail', 'mail.mailers.smtp.url' => null]],
            'send_mail spelling' => [['mail.mailers.smtp.transport' => 'send_mail', 'mail.mailers.smtp.url' => null]],
            'sendmail url' => [['mail.mailers.smtp.url' => 'sendmail://localhost']],
            'php mail transport' => [['mail.mailers.smtp.transport' => 'mail', 'mail.mailers.smtp.url' => null]],
            'provider api url' => [['mail.mailers.smtp.url' => 'postmark://token@default']],
            'unknown transport' => [['mail.mailers.smtp.transport' => 'mystery', 'mail.mailers.smtp.url' => null]],
            'missing transport' => [['mail.mailers.smtp.transport' => null, 'mail.mailers.smtp.url' => null]],
            'legacy driver' => [['mail.driver' => 'smtp']],
        ];
    }

    #[DataProvider('providerTransports')]
    public function test_every_real_transport_is_built_as_the_blocking_transport(string $transport): void
    {
        $created = $this->app['mail.manager']->createSymfonyTransport(['transport' => $transport]);

        $this->assertInstanceOf(NetworkBlockedTransport::class, $created);
    }

    public static function providerTransports(): array
    {
        return array_map(fn (string $t) => [$t], array_combine(
            $t = ['smtp', 'sendmail', 'mail', 'ses', 'ses-v2', 'resend', 'cloudflare', 'mailgun', 'postmark', 'SES', 'Postmark'],
            $t,
        ));
    }

    #[DataProvider('wrapperTransports')]
    public function test_failover_and_round_robin_members_are_blocked(string $wrapper): void
    {
        config([
            'mail.mailers.smtp.url' => null,
            'mail.mailers.wrapped' => ['transport' => $wrapper, 'mailers' => ['smtp', 'sendmail', 'array']],
        ]);

        $transport = Mail::mailer('wrapped')->getSymfonyTransport();
        $members = (new ReflectionProperty(RoundRobinTransport::class, 'transports'))->getValue($transport);

        $this->assertCount(3, $members);
        $this->assertInstanceOf(NetworkBlockedTransport::class, $members[0]);
        $this->assertInstanceOf(NetworkBlockedTransport::class, $members[1]);
        $this->assertInstanceOf(ArrayTransport::class, $members[2]);
    }

    public static function wrapperTransports(): array
    {
        return ['failover' => ['failover'], 'roundrobin' => ['roundrobin']];
    }

    public function test_on_demand_mailers_are_blocked(): void
    {
        $this->assertInstanceOf(NetworkBlockedTransport::class, Mail::build(['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1025])->getSymfonyTransport());
        $this->assertInstanceOf(NetworkBlockedTransport::class, Mail::build(['transport' => 'smtp', 'url' => 'smtp://127.0.0.1:1025'])->getSymfonyTransport());
    }

    public function test_a_purged_mailer_is_re_resolved_through_the_isolated_manager(): void
    {
        config(['mail.mailers.smtp.url' => null]);
        $this->assertInstanceOf(NetworkBlockedTransport::class, Mail::mailer('smtp')->getSymfonyTransport());

        config(['mail.mailers.smtp.url' => 'smtp://127.0.0.1:1025']);
        Mail::purge('smtp');
        $this->assertInstanceOf(NetworkBlockedTransport::class, Mail::mailer('smtp')->getSymfonyTransport());

        Mail::forgetMailers();
        config(['mail.default' => 'smtp']);
        $this->assertInstanceOf(NetworkBlockedTransport::class, Mail::mailer()->getSymfonyTransport());
        $this->assertInstanceOf(NetworkBlockedTransport::class, app('mailer')->getSymfonyTransport());
    }

    /**
     * Re-review finding (High): MailServiceProvider is deferred. Rendering a mailable, resolving Markdown or the
     * "mailer" binding must not load it afterwards and re-register the stock manager over the isolated one.
     */
    #[DataProvider('deferredProviderTriggers')]
    public function test_loading_the_deferred_mail_provider_keeps_the_isolated_manager(string $trigger): void
    {
        match ($trigger) {
            'render' => (new VerifyEmailAddress('http://localhost:3000/verify-email#token=fixture', 'Ana'))->render(),
            'markdown' => $this->app->make(Markdown::class),
            'mailer binding' => $this->app->make('mailer'),
            'mailer class' => $this->app->make(Mailer::class),
        };

        config(['mail.default' => 'smtp', 'mail.mailers.smtp.url' => 'smtp://127.0.0.1:1025']);

        $this->assertInstanceOf(IsolatedMailManager::class, $this->app['mail.manager']);
        $this->assertInstanceOf(NetworkBlockedTransport::class, Mail::mailer('smtp')->getSymfonyTransport());
        $this->assertInstanceOf(NetworkBlockedTransport::class, $this->app->make('mailer')->getSymfonyTransport());
    }

    public static function deferredProviderTriggers(): array
    {
        return ['render' => ['render'], 'markdown' => ['markdown'], 'mailer binding' => ['mailer binding'], 'mailer class' => ['mailer class']];
    }

    public function test_a_custom_creator_is_blocked_even_under_an_allowlisted_name(): void
    {
        Mail::extend('array', fn () => new ArrayTransport);
        config(['mail.mailers.custom' => ['transport' => 'array']]);

        $this->assertInstanceOf(NetworkBlockedTransport::class, Mail::mailer('custom')->getSymfonyTransport());
    }

    public function test_the_isolated_manager_serves_the_facade_the_container_and_the_mailer_binding(): void
    {
        $this->assertInstanceOf(IsolatedMailManager::class, $this->app['mail.manager']);
        $this->assertSame($this->app['mail.manager'], Mail::getFacadeRoot());
        $this->assertSame($this->app['mail.manager'], $this->app->make(MailManager::class));
        $this->assertInstanceOf(ArrayTransport::class, app('mailer')->getSymfonyTransport());
    }

    public function test_the_blocking_transport_refuses_without_opening_a_connection(): void
    {
        $transport = new NetworkBlockedTransport('smtp');

        try {
            $transport->send((new Email)->from('a@example.test')->to('b@example.test')->text('x'));
            $this->fail('The blocking transport must refuse.');
        } catch (TransportException $e) {
            $this->assertSame(NetworkBlockedTransport::MESSAGE, $e->getMessage());
        }
    }

    public function test_the_isolation_classes_are_test_only(): void
    {
        $composer = json_decode((string) file_get_contents(base_path('composer.json')), true);
        $this->assertSame(['Tests\\' => 'tests/'], $composer['autoload-dev']['psr-4']);
        $this->assertArrayNotHasKey('Tests\\', $composer['autoload']['psr-4']);

        foreach (['app', 'bootstrap', 'config', 'routes', 'database'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php') {
                    $this->assertStringNotContainsString('Tests\\Support', (string) file_get_contents($file->getPathname()), $file->getPathname());
                }
            }
        }
    }
}
