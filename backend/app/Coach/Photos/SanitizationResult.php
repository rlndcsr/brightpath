<?php

namespace App\Coach\Photos;

final class SanitizationResult
{
    private function __construct(
        public readonly bool $success,
        public readonly ?string $bytes = null,
        public readonly ?string $error = null,
    ) {}

    public static function success(string $bytes): self
    {
        return new self(success: true, bytes: $bytes);
    }

    public static function failure(string $error): self
    {
        return new self(success: false, error: $error);
    }
}
