<?php

namespace App\Coach\Photos;

final class CoachPhotoInspector
{
    /**
     * Inspect metadata from structurally valid image bytes.
     * The caller must have passed the bytes through CoachImageStructureValidator first.
     */
    public function inspect(string $bytes, string $format): ImageInspectionResult
    {
        $size = @getimagesizefromstring($bytes);
        $width = $size !== false ? (int) $size[0] : 0;
        $height = $size !== false ? (int) $size[1] : 0;

        return match ($format) {
            'jpeg' => $this->inspectJpeg($bytes, $width, $height),
            'png' => $this->inspectPng($bytes, $width, $height),
            'webp' => $this->inspectWebp($bytes, $width, $height),
            default => new ImageInspectionResult($width, $height, 1, false, false),
        };
    }

    // ─── JPEG ─────────────────────────────────────────────────────────────────

    private function inspectJpeg(string $bytes, int $width, int $height): ImageInspectionResult
    {
        $orientation = 1;
        $hasGps = false;

        // Use as_arrays=true so EXIF sections are keyed by name.
        // 'IFD0' holds the main image tags (including Orientation).
        // 'GPS' holds the GPS IFD when present.
        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes), null, true);

        if (is_array($exif)) {
            $orientation = isset($exif['IFD0']['Orientation']) ? (int) $exif['IFD0']['Orientation'] : 1;
            $hasGps = ! empty($exif['GPS']);
        }

        // Clamp to valid EXIF orientation range.
        if ($orientation < 1 || $orientation > 8) {
            $orientation = 1;
        }

        return new ImageInspectionResult($width, $height, $orientation, $hasGps, false);
    }

    // ─── PNG ──────────────────────────────────────────────────────────────────

    private function inspectPng(string $bytes, int $width, int $height): ImageInspectionResult
    {
        $hasAlpha = false;

        // PNG IHDR layout: signature(8) + length(4) + 'IHDR'(4) + width(4) + height(4)
        //   + bit_depth(1) + color_type(1) = byte 25.
        // color_type 4 = Grayscale+Alpha, 6 = RGBA.
        if (strlen($bytes) >= 26) {
            $colorType = ord($bytes[25]);
            $hasAlpha = $colorType === 4 || $colorType === 6;
        }

        // PNG has no standard EXIF orientation field.
        return new ImageInspectionResult($width, $height, 1, false, $hasAlpha);
    }

    // ─── WebP ─────────────────────────────────────────────────────────────────

    private function inspectWebp(string $bytes, int $width, int $height): ImageInspectionResult
    {
        $hasAlpha = false;
        $len = strlen($bytes);
        $offset = 12;  // past RIFF(4) + size(4) + WEBP(4)

        while ($offset + 8 <= $len) {
            $chunkId = substr($bytes, $offset, 4);
            $chunkSize = unpack('V', substr($bytes, $offset + 4, 4))[1];
            $offset += 8;

            switch ($chunkId) {
                case 'VP8X':
                    // VP8X flags: bit 4 (0x10) = alpha channel present.
                    if ($chunkSize >= 4) {
                        $flags = unpack('V', substr($bytes, $offset, 4))[1];
                        $hasAlpha = (bool) ($flags & 0x10);
                    }
                    // VP8X is always first if present; no need to continue.
                    goto done;

                case 'VP8 ':
                case 'VP8L':
                    // Simple format without VP8X → no separate alpha channel.
                    goto done;

                case 'ALPH':
                    // Explicit alpha chunk (can appear after VP8X in some encoders).
                    $hasAlpha = true;
                    goto done;
            }

            $paddedSize = ($chunkSize % 2 === 0) ? $chunkSize : $chunkSize + 1;
            $offset += $paddedSize;
        }

        done:
        return new ImageInspectionResult($width, $height, 1, false, $hasAlpha);
    }
}
