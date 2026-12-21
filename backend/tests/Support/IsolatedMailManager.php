<?php

namespace Tests\Support;

use Illuminate\Mail\MailManager;

/**
 * The mail manager used by every test application and MySQL worker (Feature 003, N3; T023 incident correction).
 *
 * Every transport the manager creates passes through createSymfonyTransport(): mailers resolved by name (with their
 * `transport`, a `url` that replaces it, or the legacy top-level `mail.driver`), Mail::build() on-demand mailers, and
 * each member of a failover or round-robin mailer (which call this method again). It is an allowlist, compared
 * exactly: only the in-memory array transport, the log transport (no network; PHPUnit sets LOG_CHANNEL=null) and the
 * failover and round-robin wrappers are built. Every other value, including smtp, sendmail, provider APIs, custom
 * creators and case or spelling variants that PHP's case-insensitive method lookup would otherwise accept (for
 * example "SMTP" or "send_mail"), becomes NetworkBlockedTransport, which opens no socket, starts no process and makes
 * no HTTP request.
 *
 * A test that needs SMTP behaviour installs an in-memory transport on a resolved mailer with setSymfonyTransport().
 * This class lives under tests/ (autoload-dev) and is installed only by MailIsolation; the application never uses it.
 */
final class IsolatedMailManager extends MailManager
{
    public const BUILT_TRANSPORTS = ['array', 'log', 'failover', 'roundrobin'];

    public function createSymfonyTransport(array $config)
    {
        $transport = $config['transport'] ?? $this->app['config']['mail.driver'];

        // Custom creators (Mail::extend) are blocked too, even under an allowlisted name.
        if (! is_string($transport) || ! in_array($transport, self::BUILT_TRANSPORTS, true) || isset($this->customCreators[$transport])) {
            return new NetworkBlockedTransport(is_string($transport) ? $transport : 'unknown');
        }

        return parent::createSymfonyTransport($config);
    }
}
