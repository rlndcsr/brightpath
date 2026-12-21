<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use SensitiveParameter;

/**
 * Verification email (Feature 003, contracts/verification-email.md).
 *
 * Sent synchronously (not queued). The link is a bearer credential: it is kept
 * in a private property and never logged.
 */
class VerifyEmailAddress extends Mailable
{
    public function __construct(
        #[SensitiveParameter] private readonly string $verificationUrl,
        private readonly ?string $firstName,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(config('mail.from.address'), 'BrightPath'),
            subject: 'Verify your email address | BrightPath',
        );
    }

    public function content(): Content
    {
        $name = trim((string) $this->firstName);

        return new Content(
            view: 'mail.verify-email',
            text: 'mail.verify-email-text',
            with: [
                'greeting' => $name === '' ? 'Hi there,' : 'Hi '.$name.',',
                'verificationUrl' => $this->verificationUrl,
            ],
        );
    }
}
