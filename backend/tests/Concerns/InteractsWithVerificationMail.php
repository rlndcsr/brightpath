<?php

namespace Tests\Concerns;

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Tests\Support\CapturingTransport;
use Tests\Support\ThrowingTransport;

/**
 * Helpers for Feature 003 tests. Mail never leaves memory: the transports below replace the Symfony transport of an
 * already-resolved mailer, and every replacement is verified before the test continues. Links are extracted in memory
 * only; assertions about them use booleans so a failure never prints one (TC-3).
 */
trait InteractsWithVerificationMail
{
    /** @var list<MessageLogged> */
    protected array $logged = [];

    /**
     * Install an in-memory transport on the default mailer (the array mailer under "testing").
     */
    protected function captureMail(): CapturingTransport
    {
        return $this->installTransport(new CapturingTransport);
    }

    protected function failMail(string $reason = 'Connection could not be established'): ThrowingTransport
    {
        return $this->installTransport(new ThrowingTransport($reason));
    }

    /**
     * For tests that run as "local" (registration, CSRF): the allowlist permits only SMTP there, so the default mailer
     * becomes "smtp" with its transport replaced in memory before anything is sent. The configured port is a discard
     * port, never Mailpit's 1025, in case a replacement were ever lost.
     *
     * @template T of TransportInterface
     *
     * @param  T  $transport
     * @return T
     */
    protected function useInMemorySmtp(TransportInterface $transport): TransportInterface
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => '127.0.0.1',
            'mail.mailers.smtp.port' => 9,
            'mail.mailers.smtp.url' => null,
        ]);

        return $this->installTransport($transport);
    }

    /**
     * @template T of TransportInterface
     *
     * @param  T  $transport
     * @return T
     */
    private function installTransport(TransportInterface $transport): TransportInterface
    {
        $mailer = Mail::mailer(config('mail.default'));
        $mailer->setSymfonyTransport($transport);

        $this->assertSame($transport, Mail::mailer(config('mail.default'))->getSymfonyTransport(),
            'The in-memory transport must be in place before any mail is sent.');

        return $transport;
    }

    protected function captureLogs(): void
    {
        $this->logged = [];
        $this->app['events']->listen(MessageLogged::class, function (MessageLogged $event) {
            $this->logged[] = $event;
        });
    }

    /**
     * @return list<string>
     */
    protected function loggedMessages(): array
    {
        return array_map(fn (MessageLogged $e) => $e->message, $this->logged);
    }

    /**
     * Everything logged (messages and context), serialized, for leak checks.
     */
    protected function loggedText(): string
    {
        return implode("\n", array_map(
            fn (MessageLogged $e) => $e->level.' '.$e->message.' '.json_encode($e->context, JSON_PARTIAL_OUTPUT_ON_ERROR),
            $this->logged,
        ));
    }

    /**
     * The token carried by a captured message's plain-text part, extracted in memory.
     */
    protected function tokenFrom(SentMessage $message): string
    {
        $original = $message->getOriginalMessage();
        $text = method_exists($original, 'getTextBody') ? (string) $original->getTextBody() : '';
        $found = preg_match('/#token=([A-Za-z0-9_-]{43})(?![A-Za-z0-9_-])/', $text, $m) === 1;
        $this->assertTrue($found, 'The captured message must carry a well-formed verification link.');

        return $m[1];
    }

    protected function recipientOf(SentMessage $message): string
    {
        return $message->getEnvelope()->getRecipients()[0]->getAddress();
    }
}
