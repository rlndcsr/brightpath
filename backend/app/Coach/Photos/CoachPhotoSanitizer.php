<?php

namespace App\Coach\Photos;

use GdImage;

final class CoachPhotoSanitizer
{
    private const E_REENCODED_TOO_LARGE = "We couldn't prepare this image within the 2 MB limit. Choose a smaller image.";

    public function __construct(private readonly int $jpegQuality = 85) {}

    /**
     * Strip metadata, apply EXIF orientation, and re-encode in the same format.
     * Input must have already passed CoachImageStructureValidator.
     */
    public function sanitize(string $bytes, string $format, ImageInspectionResult $inspection): SanitizationResult
    {
        $im = @imagecreatefromstring($bytes);
        if ($im === false) {
            return SanitizationResult::failure(self::E_REENCODED_TOO_LARGE);
        }

        // Apply EXIF orientation by rotating/flipping pixels.
        if ($inspection->orientation !== 1) {
            $im = $this->applyOrientation($im, $inspection->orientation);
        }

        // Encode to an in-memory buffer; GD strips all metadata on re-encode.
        $output = $this->encode($im, $format, $inspection->hasAlpha);
        imagedestroy($im);

        if ($output === null) {
            return SanitizationResult::failure(self::E_REENCODED_TOO_LARGE);
        }

        if (strlen($output) > CoachImageStructureValidator::MAX_BYTES) {
            return SanitizationResult::failure(self::E_REENCODED_TOO_LARGE);
        }

        return SanitizationResult::success($output);
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function encode(GdImage $im, string $format, bool $hasAlpha): ?string
    {
        ob_start();

        $ok = match ($format) {
            'jpeg' => imagejpeg($im, null, $this->jpegQuality),
            'png' => $this->encodePng($im, $hasAlpha),
            'webp' => $this->encodeWebp($im, $hasAlpha),
            default => false,
        };

        $bytes = ob_get_clean();

        return ($ok && $bytes !== false && $bytes !== '') ? $bytes : null;
    }

    private function encodePng(GdImage $im, bool $hasAlpha): bool
    {
        if ($hasAlpha) {
            imagealphablending($im, false);
            imagesavealpha($im, true);
        }

        return imagepng($im, null, -1);
    }

    private function encodeWebp(GdImage $im, bool $hasAlpha): bool
    {
        if ($hasAlpha) {
            imagealphablending($im, false);
            imagesavealpha($im, true);
        }

        return imagewebp($im, null, 80);
    }

    /**
     * Rotate/flip the image to canonical orientation (all output uses orientation=1).
     * Orientations 2, 4, 5, 7 involve mirroring; handle them with imageflip() + rotate.
     */
    private function applyOrientation(GdImage $im, int $orientation): GdImage
    {
        switch ($orientation) {
            case 2:
                imageflip($im, IMG_FLIP_HORIZONTAL);
                break;

            case 3:
                $rotated = imagerotate($im, 180, 0);
                imagedestroy($im);
                $im = $rotated;
                break;

            case 4:
                imageflip($im, IMG_FLIP_VERTICAL);
                break;

            case 5:
                imageflip($im, IMG_FLIP_HORIZONTAL);
                $rotated = imagerotate($im, 90, 0);
                imagedestroy($im);
                $im = $rotated;
                break;

            case 6:
                // Stored 90° CW → correct by rotating 90° CCW.
                $rotated = imagerotate($im, 90, 0);
                imagedestroy($im);
                $im = $rotated;
                break;

            case 7:
                imageflip($im, IMG_FLIP_HORIZONTAL);
                $rotated = imagerotate($im, 270, 0);
                imagedestroy($im);
                $im = $rotated;
                break;

            case 8:
                // Stored 90° CCW → correct by rotating 90° CW (270° CCW).
                $rotated = imagerotate($im, 270, 0);
                imagedestroy($im);
                $im = $rotated;
                break;
        }

        return $im;
    }
}
