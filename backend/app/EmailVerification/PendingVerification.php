<?php

namespace App\EmailVerification;

use JsonSerializable;
use LogicException;

/**
 * A reservation made by IssueEmailVerification::reserve() (research R5, phase 1), carried to the hand-off.
 *
 * It holds the only copy of the raw token, in memory, for phase 2. The token is never part of debug output, JSON or a
 * serialized form, so it cannot reach a log, a queue payload or an exception report by accident (TC-3, SPR-004).
 */
final class PendingVerification implements JsonSerializable
{
    public function __construct(
        public readonly int $userId,
        public readonly int $verificationId,
        #[\SensitiveParameter] private readonly string $token,
        #[\SensitiveParameter] private readonly string $email,
        private readonly ?string $firstName,
    ) {}

    public function token(): string
    {
        return $this->token;
    }

    public function email(): string
    {
        return $this->email;
    }

    public function firstName(): ?string
    {
        return $this->firstName;
    }

    /**
     * The link of the confirmation page, with the token in the fragment (research R3; FR-008).
     */
    public function url(): string
    {
        return config('brightpath.frontend_url').'/verify-email#token='.$this->token;
    }

    /**
     * @return array<string, int>
     */
    public function __debugInfo(): array
    {
        return ['userId' => $this->userId, 'verificationId' => $this->verificationId];
    }

    /**
     * @return array<string, int>
     */
    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    public function __serialize(): array
    {
        throw new LogicException('A pending verification is never serialized.');
    }
}
