<?php

namespace Tests\Support;

use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/**
 * Stands in for every real (network or system) mail transport during tests (Feature 003, N3; T023 correction).
 * Resolving a mailer whose transport is smtp, sendmail or a provider API yields this transport, which refuses every
 * message without opening a socket or starting a process. Tests that need SMTP behaviour replace it with an in-memory
 * transport (InteractsWithVerificationMail::useInMemorySmtp).
 */
final class NetworkBlockedTransport extends AbstractTransport
{
    public const MESSAGE = 'Test mail isolation: real mail transports are blocked in tests.';

    public function __construct(private readonly string $transport)
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        throw new TransportException(self::MESSAGE);
    }

    public function __toString(): string
    {
        return 'blocked://'.$this->transport;
    }
}
