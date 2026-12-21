<?php

namespace App\EmailVerification;

/**
 * The verification secret (research R2; FR-004, FR-008).
 *
 * 32 bytes from random_bytes(), encoded base64url without padding (43 characters). Only hash() is ever stored
 * (email_verifications.token_hash); the raw token exists only in the email and, transiently, in memory. 256 bits of
 * entropy make an unkeyed SHA-256 non-recoverable, so no key (and no APP_KEY coupling) is needed.
 */
final class VerificationToken
{
    public const LENGTH = 43;

    private const BYTES = 32;

    public static function generate(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(self::BYTES)), '+/', '-_'), '=');
    }

    public static function hash(#[\SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Exactly 43 characters of [A-Za-z0-9_-]. Anything else (another type, length or alphabet) is malformed.
     */
    public static function isWellFormed(#[\SensitiveParameter] mixed $token): bool
    {
        return is_string($token) && preg_match('/\A[A-Za-z0-9_-]{'.self::LENGTH.'}\z/', $token) === 1;
    }

    /**
     * Binds a verification to an address without storing a copy of it (FR-002; data-model §2 email_hash). Emails are
     * stored trimmed and lowercase (Feature 001 FR-048), so the stored value is hashed as is.
     */
    public static function emailHash(string $email): string
    {
        return hash('sha256', $email);
    }
}
