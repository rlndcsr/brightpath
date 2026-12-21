<?php

namespace App\EmailVerification;

use App\Models\User;

/**
 * Small result values of issuance and confirmation (research R5, R6; contracts §1 to §3). Controllers map them to
 * responses; nothing here ever carries a token, a link or a recipient.
 */
final class VerificationOutcome
{
    // Issuance.
    public const SENT = 'sent';

    public const UNCONFIRMED = 'unconfirmed';

    public const RATE_LIMITED = 'rate_limited';

    // Both.
    public const ALREADY_VERIFIED = 'already_verified';

    public const INACTIVE = 'inactive';

    // Confirmation.
    public const VERIFIED = 'verified';

    public const INVALID = 'invalid';

    public const EXPIRED = 'expired';

    // Rate-limit reasons.
    public const COOLDOWN = 'cooldown';

    public const HOURLY_LIMIT = 'hourly_limit';

    private function __construct(
        public readonly string $status,
        public readonly ?int $retryAfter = null,
        public readonly ?string $reason = null,
        public readonly ?User $user = null,
    ) {}

    public static function sent(int $retryAfter): self
    {
        return new self(self::SENT, $retryAfter);
    }

    public static function unconfirmed(int $retryAfter): self
    {
        return new self(self::UNCONFIRMED, $retryAfter);
    }

    public static function rateLimited(string $reason, int $retryAfter): self
    {
        return new self(self::RATE_LIMITED, $retryAfter, $reason);
    }

    public static function alreadyVerified(?User $user = null): self
    {
        return new self(self::ALREADY_VERIFIED, user: $user);
    }

    public static function inactive(): self
    {
        return new self(self::INACTIVE);
    }

    public static function verified(User $user): self
    {
        return new self(self::VERIFIED, user: $user);
    }

    public static function invalid(): self
    {
        return new self(self::INVALID);
    }

    public static function expired(): self
    {
        return new self(self::EXPIRED);
    }

    public function is(string $status): bool
    {
        return $this->status === $status;
    }
}
