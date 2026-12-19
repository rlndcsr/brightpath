<?php

namespace App\Coach\Photos;

final class ImageInspectionResult
{
    public function __construct(
        public readonly int $width,
        public readonly int $height,
        public readonly int $orientation,
        public readonly bool $hasGps,
        public readonly bool $hasAlpha,
    ) {}
}
