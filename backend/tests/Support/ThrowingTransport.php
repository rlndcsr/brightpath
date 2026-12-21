<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/**
 * In-memory test transport that fails the hand-off (Feature 003): a refused connection, a timeout (possibly after
 * acceptance) or an SMTP rejection. The exception message deliberately contains a marker so tests can prove it is
 * never logged or returned. Opens no socket.
 */
class ThrowingTransport extends AbstractTransport
{
    public const MESSAGE_MARKER = 'smtp-dialogue-marker';

    public int $attempts = 0;

    /** @var list<int> */
    public array $transactionLevels = [];

    public function __construct(private readonly string $reason = 'Connection could not be established')
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $this->attempts++;
        $this->transactionLevels[] = DB::transactionLevel();

        throw new TransportException($this->reason.' '.self::MESSAGE_MARKER);
    }

    public function __toString(): string
    {
        return 'throwing://';
    }
}
