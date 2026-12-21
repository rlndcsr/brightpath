<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/**
 * In-memory test transport (Feature 003): records each accepted message and the database transaction level at the
 * moment of the hand-off, so tests prove no transaction (and no lock) is held across delivery (TC-2, TC-4). Opens no
 * socket. A test installs it on a mailer with Mailer::setSymfonyTransport().
 */
class CapturingTransport extends AbstractTransport
{
    /** @var list<SentMessage> */
    public array $messages = [];

    /** @var list<int> */
    public array $transactionLevels = [];

    /** @var (callable(): void)|null Runs during the hand-off, before the message is accepted. */
    public $during = null;

    protected function doSend(SentMessage $message): void
    {
        $this->transactionLevels[] = DB::transactionLevel();

        if ($this->during !== null) {
            ($this->during)();
        }

        $this->messages[] = $message;
    }

    public function __toString(): string
    {
        return 'capturing://';
    }
}
