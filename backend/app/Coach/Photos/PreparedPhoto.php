<?php

namespace App\Coach\Photos;

/**
 * The outcome of the R9 upload pipeline: either the sanitized, re-validated image ready to store, or the verbatim
 * contracts §9 message that rejects it.
 */
final class PreparedPhoto
{
    private function __construct(
        public readonly bool $accepted,
        public readonly ?string $bytes = null,
        public readonly ?string $mime = null,
        public readonly ?int $width = null,
        public readonly ?int $height = null,
        public readonly ?string $error = null,
    ) {}

    public static function accepted(string $bytes, string $mime, int $width, int $height): self
    {
        return new self(accepted: true, bytes: $bytes, mime: $mime, width: $width, height: $height);
    }

    public static function rejected(string $error): self
    {
        return new self(accepted: false, error: $error);
    }
}
