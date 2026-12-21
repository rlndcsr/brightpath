<?php

namespace App\EmailVerification;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The verification-mail hand-off and its transport allowlist (TC-3, research R10; FR-027, FR-047).
 *
 * Allowed: the "smtp" transport in every environment, and the in-memory "array" transport only when the environment
 * is "testing". Everything else (log, sendmail, failover and roundrobin, which can contain log, ses and any other or
 * unknown transport) is refused before the mailer is resolved. The decision reads the configured transport of the
 * default mailer, not its name. A future production provider is added here under release prerequisite PR3-1.
 *
 * Logging: only fixed messages, the account id and an exception class. Never the recipient, the rendered message, the
 * link, the token or a transport exception message (which can contain SMTP dialogue).
 */
final class VerificationTransport
{
    public const NOT_ALLOWED = 'Verification email not sent: mailer not allowed';

    public const HAND_OFF_FAILED = 'Verification email hand-off failed.';

    public function __construct(private readonly Application $app) {}

    public static function permits(?string $transport, string $environment): bool
    {
        return $transport === 'smtp' || ($transport === 'array' && $environment === 'testing');
    }

    /**
     * Hand the message to the allowed default mailer. True only when the transport accepted it; false for a refused
     * transport and for every failure, including a timeout after which delivery may still have happened (PD-A).
     * Never throws.
     */
    public function deliver(Mailable $mail, #[\SensitiveParameter] string $recipient, int $userId): bool
    {
        try {
            $mailer = $this->config('mail.default');
            $transport = is_string($mailer) ? $this->config("mail.mailers.{$mailer}.transport") : null;

            // A mailer `url` replaces the transport with its scheme, and the legacy top-level `mail.driver` replaces the
            // whole mailer configuration (MailManager::getConfig). Either would make the checked value meaningless.
            $overridden = filled($this->config('mail.driver'))
                || (is_string($mailer) && filled($this->config("mail.mailers.{$mailer}.url")));

            if (! is_string($mailer) || $overridden || ! self::permits(is_string($transport) ? $transport : null, (string) $this->app->environment())) {
                Log::warning(self::NOT_ALLOWED, ['user_id' => $userId]);

                return false;
            }

            return Mail::mailer($mailer)->to($recipient)->send($mail) !== null;
        } catch (Throwable $e) {
            Log::warning(self::HAND_OFF_FAILED, ['user_id' => $userId, 'exception' => $e::class]);

            return false;
        }
    }

    private function config(string $key): mixed
    {
        return $this->app['config']->get($key);
    }
}
