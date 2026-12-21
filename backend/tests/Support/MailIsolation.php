<?php

namespace Tests\Support;

use Illuminate\Foundation\Application;
use Illuminate\Mail\Markdown;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Facade;
use RuntimeException;

/**
 * Test mail isolation (Feature 003, T008; PD-F, FR-059; analysis finding N3).
 *
 * Every automated test must send mail only to the in-memory array transport. Both PHPUnit configurations force
 * MAIL_MAILER=array, WorkerHarness forces it on MySQL workers, and this guard runs before every test (Tests\TestCase,
 * Tests\MySql\MySqlTestCase) and in the verification worker:
 *
 *   1. Inherited shell configuration: the process environment is captured once, before the first application boots
 *      (`php artisan test` removes .env-loaded variables before it starts PHPUnit), and any MAIL_* variable other
 *      than the forced MAIL_MAILER stops the run. Only variable names are reported, never values.
 *   2. Effective configuration: MAIL_MAILER, mail.default and the array mailer's transport are all "array".
 *   3. Effective transport: the resolved default mailer's Symfony transport is Laravel's ArrayTransport, which keeps
 *      messages in memory and never opens a socket.
 *   4. Real transports: the mail manager is replaced by IsolatedMailManager, so any mailer resolved later, however
 *      the test reconfigures it, can only get an in-process transport (see installIsolatedMailManager()).
 *
 * A test may switch the mailer inside its own body (for example to an in-memory capturing transport). Checks 1 to 3
 * cover the state every test starts from; check 4 covers what a test changes afterwards. This is application-level
 * isolation of Laravel's mail paths, not an operating-system network sandbox.
 */
final class MailIsolation
{
    /** @var list<string>|null MAIL_* names present in the process environment before the first application boot. */
    private static ?array $inheritedNames = null;

    /**
     * Capture the inherited process environment once. Must be called before the first application is created.
     */
    public static function captureInheritedEnvironment(): void
    {
        if (self::$inheritedNames !== null) {
            return;
        }

        $names = [];
        foreach (array_keys(getenv() ?: []) as $name) {
            if (is_string($name) && str_starts_with(strtoupper($name), 'MAIL_') && strtoupper($name) !== 'MAIL_MAILER') {
                $names[] = $name;
            }
        }
        sort($names);
        self::$inheritedNames = $names;
    }

    /**
     * @return list<string>
     */
    public static function inheritedMailVariableNames(): array
    {
        return self::$inheritedNames ?? [];
    }

    /**
     * @throws RuntimeException when the test would not use the in-memory array transport.
     */
    public static function assertIsolated(Application $app): void
    {
        $inherited = self::inheritedMailVariableNames();
        if ($inherited !== []) {
            throw new RuntimeException(
                'Test mail isolation: MAIL_* variables are set in the shell ('.implode(', ', $inherited).'). '
                .'Clear them before running tests.'
            );
        }

        self::assertEffectiveArrayTransport($app);
    }

    /**
     * 4. Real transports (T023 incident correction): replace the application's mail manager with IsolatedMailManager,
     * which builds only allowlisted in-process transports and turns every other transport into NetworkBlockedTransport.
     * Applied before the effective transport is checked, so mailers resolved later (after a test changes `transport`,
     * `url`, `mail.driver` or the default mailer, or purges cached mailers) are built by it too. The Mail facade's
     * cached manager is cleared so it resolves the replacement; the "mailer" binding is not shared and always asks
     * the manager. Idempotent.
     */
    public static function installIsolatedMailManager(Application $app): void
    {
        if ($app->resolved('mail.manager') && $app['mail.manager'] instanceof IsolatedMailManager) {
            return;
        }

        // MailServiceProvider is deferred: load it first, so resolving "mailer", Markdown or the mail factory later
        // cannot register the stock manager over the replacement (T023 re-review finding).
        $app->loadDeferredProvider('mail.manager');
        $app->instance('mail.manager', new IsolatedMailManager($app));
        Facade::clearResolvedInstance('mail.manager');
    }

    /**
     * The effective-configuration and effective-transport checks only (2 and 3 above). Used on its own by MySQL worker
     * processes, whose environment is built by WorkerHarness (which forces MAIL_MAILER=array) from the parent process
     * after its application booted, so check 1 does not apply to them.
     *
     * @throws RuntimeException
     */
    public static function assertEffectiveArrayTransport(Application $app): void
    {
        $envMailer = $_ENV['MAIL_MAILER'] ?? getenv('MAIL_MAILER');
        if ($envMailer !== 'array') {
            throw new RuntimeException('Test mail isolation: MAIL_MAILER must be forced to "array" by the PHPUnit configuration.');
        }

        $config = $app['config'];
        if ($config->get('mail.default') !== 'array' || $config->get('mail.mailers.array.transport') !== 'array') {
            throw new RuntimeException('Test mail isolation: the effective default mailer is not the array mailer.');
        }

        self::installIsolatedMailManager($app);

        // Resolve every service of the deferred mail provider, then check the manager is still the isolated one.
        $app->make('mailer');
        $app->make(Markdown::class);
        $manager = $app['mail.manager'];
        $transport = $manager->mailer()->getSymfonyTransport();
        if (! $manager instanceof IsolatedMailManager || ! $transport instanceof ArrayTransport) {
            throw new RuntimeException('Test mail isolation: the effective mail transport is not the in-memory array transport.');
        }
    }
}
