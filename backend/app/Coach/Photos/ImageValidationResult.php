<?php

namespace App\Coach\Photos;

final class ImageValidationResult
{
    private function __construct(
        public readonly bool $valid,
        public readonly ?string $format = null,
        public readonly ?int $width = null,
        public readonly ?int $height = null,
        public readonly ?string $error = null,
    ) {}

    public static function valid(string $format, int $width, int $height): self
    {
        return new self(valid: true, format: $format, width: $width, height: $height);
    }

    public static function invalid(string $error): self
    {
        return new self(valid: false, error: $error);
    }
}
