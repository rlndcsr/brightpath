<?php

namespace App\Coach\Photos;

final class CoachImageStructureValidator
{
    public const MAX_BYTES = 2_097_152;

    public const MAX_SEGMENTS = 1_024;

    public const MAX_INFLATION = 65_536;   // 64 KiB inflation bound for zTXt

    public const MIN_DIMENSION = 128;

    public const MAX_DIMENSION = 4_096;

    private const E_WRONG_TYPE = 'Choose a JPEG, PNG or WebP image.';

    private const E_TOO_LARGE = 'Choose an image of 2 MB or less.';

    private const E_TOO_SMALL = "Choose an image at least 128 \u{00D7} 128 pixels.";

    private const E_TOO_BIG = 'Choose an image no larger than 4,096 pixels on each side.';

    private const E_ANIMATED = "Animated images aren't supported. Choose a still image.";

    private const E_FORBIDDEN = "This image contains content that isn't allowed. Choose a standard still image.";

    private const E_UNREADABLE = "We couldn't read this image. Choose another file.";

    // Standard PNG ancillary chunks we allow; everything else is rejected.
    private const PNG_SAFE_CHUNKS = [
        'IHDR', 'PLTE', 'IDAT', 'IEND',
        'bKGD', 'cHRM', 'gAMA', 'hIST', 'iCCP',
        'iTXt', 'pHYs', 'sBIT', 'sPLT', 'sRGB',
        'tEXt', 'tIME', 'tRNS', 'zTXt', 'eXIf',
    ];

    public function validate(string $bytes): ImageValidationResult
    {
        if (strlen($bytes) > self::MAX_BYTES) {
            return ImageValidationResult::invalid(self::E_TOO_LARGE);
        }

        if (str_starts_with($bytes, "\xFF\xD8")) {
            return $this->validateJpeg($bytes);
        }
        if (str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            return $this->validatePng($bytes);
        }
        if (str_starts_with($bytes, 'RIFF') && strlen($bytes) >= 12 && substr($bytes, 8, 4) === 'WEBP') {
            return $this->validateWebp($bytes);
        }

        return ImageValidationResult::invalid(self::E_WRONG_TYPE);
    }

    // ─── JPEG ─────────────────────────────────────────────────────────────────

    private function validateJpeg(string $bytes): ImageValidationResult
    {
        $len = strlen($bytes);
        $offset = 2;      // past SOI \xFF\xD8
        $segCount = 0;
        $width = 0;
        $height = 0;
        $foundSof = false;

        while ($offset < $len) {
            if ($segCount >= self::MAX_SEGMENTS) {
                return ImageValidationResult::invalid(self::E_FORBIDDEN);
            }

            // Expect a 0xFF marker prefix; skip fill bytes (additional 0xFF).
            if (ord($bytes[$offset]) !== 0xFF) {
                return ImageValidationResult::invalid(self::E_UNREADABLE);
            }
            $offset++;
            while ($offset < $len && ord($bytes[$offset]) === 0xFF) {
                $offset++;
            }
            if ($offset >= $len) {
                return ImageValidationResult::invalid(self::E_UNREADABLE);
            }

            $marker = ord($bytes[$offset]);
            $offset++;
            $segCount++;

            // EOI — image is complete
            if ($marker === 0xD9) {
                if ($offset < $len && ltrim(substr($bytes, $offset), "\x00\x09\x0A\x0D\x20") !== '') {
                    return ImageValidationResult::invalid(self::E_FORBIDDEN);
                }

                return $foundSof
                    ? $this->dimensionResult('jpeg', $width, $height)
                    : ImageValidationResult::invalid(self::E_UNREADABLE);
            }

            // RST0–RST7: standalone markers in entropy-coded data, no length field.
            if ($marker >= 0xD0 && $marker <= 0xD7) {
                continue;
            }

            // All other markers carry a 2-byte length field.
            if ($offset + 2 > $len) {
                return ImageValidationResult::invalid(self::E_UNREADABLE);
            }
            $segLen = (ord($bytes[$offset]) << 8) | ord($bytes[$offset + 1]);
            if ($segLen < 2) {
                return ImageValidationResult::invalid(self::E_UNREADABLE);
            }
            $dataLen = $segLen - 2;
            $offset += 2;

            if ($offset + $dataLen > $len) {
                return ImageValidationResult::invalid(self::E_UNREADABLE);
            }
            $data = $dataLen > 0 ? substr($bytes, $offset, $dataLen) : '';
            $offset += $dataLen;

            // SOF3: lossless JPEG — not a supported encoding.
            if ($marker === 0xC3) {
                return ImageValidationResult::invalid(self::E_WRONG_TYPE);
            }

            // SOF0/SOF1/SOF2: baseline, extended sequential, progressive.
            if ($marker === 0xC0 || $marker === 0xC1 || $marker === 0xC2) {
                if ($dataLen < 5) {
                    return ImageValidationResult::invalid(self::E_UNREADABLE);
                }
                $height = (ord($data[1]) << 8) | ord($data[2]);
                $width = (ord($data[3]) << 8) | ord($data[4]);
                $foundSof = true;
                // Dimension-too-large is checked here, before any full GD decode.
                if ($width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION) {
                    return ImageValidationResult::invalid(self::E_TOO_BIG);
                }

                continue;
            }

            // COM: free-form comment — scan for forbidden content.
            if ($marker === 0xFE) {
                if ($this->hasForbiddenContent($data)) {
                    return ImageValidationResult::invalid(self::E_FORBIDDEN);
                }

                continue;
            }

            // APP1: EXIF or XMP — scan for embedded scripts/code.
            if ($marker === 0xE1) {
                if ($this->hasForbiddenContent($data)) {
                    return ImageValidationResult::invalid(self::E_FORBIDDEN);
                }

                continue;
            }

            // APP2: ICC profile is allowed; MPF (multi-picture) is not.
            if ($marker === 0xE2) {
                if (str_starts_with($data, "MPF\x00")) {
                    return ImageValidationResult::invalid(self::E_FORBIDDEN);
                }

                continue;
            }

            // SOS: entropy-coded image data follows the segment header.
            // Jump to the last EOI in the file; check for appended content.
            if ($marker === 0xDA) {
                $eoiPos = strrpos($bytes, "\xFF\xD9", $offset);
                if ($eoiPos === false) {
                    return ImageValidationResult::invalid(self::E_UNREADABLE);
                }
                $trailing = substr($bytes, $eoiPos + 2);
                if (ltrim($trailing, "\x00\x09\x0A\x0D\x20") !== '') {
                    return ImageValidationResult::invalid(self::E_FORBIDDEN);
                }

                return $foundSof
                    ? $this->dimensionResult('jpeg', $width, $height)
                    : ImageValidationResult::invalid(self::E_UNREADABLE);
            }

            // All other segments (DHT, DQT, DRI, DNL, APP0, APP3–APP15, etc.): skip.
        }

        return ImageValidationResult::invalid(self::E_UNREADABLE);
    }

    // ─── PNG ──────────────────────────────────────────────────────────────────

    private function validatePng(string $bytes): ImageValidationResult
    {
        $len = strlen($bytes);
        $offset = 8;    // past 8-byte PNG signature
        $chunkCount = 0;
        $width = 0;
        $height = 0;
        $foundIhdr = false;
        $foundIend = false;

        while ($offset < $len && ! $foundIend) {
            if ($chunkCount >= self::MAX_SEGMENTS) {
                return ImageValidationResult::invalid(self::E_FORBIDDEN);
            }
            // Minimum bytes for a chunk: length(4) + type(4) + crc(4) = 12.
            if ($offset + 12 > $len) {
                return ImageValidationResult::invalid(self::E_UNREADABLE);
            }

            $dataLen = unpack('N', substr($bytes, $offset, 4))[1];
            $chunkType = substr($bytes, $offset + 4, 4);

            if ($offset + 12 + $dataLen > $len) {
                return ImageValidationResult::invalid(self::E_UNREADABLE);
            }

            $data = $dataLen > 0 ? substr($bytes, $offset + 8, $dataLen) : '';
            $storedCrc = substr($bytes, $offset + 8 + $dataLen, 4);
            $computed = pack('N', crc32($chunkType.$data) & 0xFFFFFFFF);

            if ($computed !== $storedCrc) {
                return ImageValidationResult::invalid(self::E_UNREADABLE);
            }

            $offset += 12 + $dataLen;
            $chunkCount++;

            // APNG animation control chunk.
            if ($chunkType === 'acTL') {
                return ImageValidationResult::invalid(self::E_ANIMATED);
            }

            if ($chunkType === 'IHDR') {
                if ($dataLen < 13) {
                    return ImageValidationResult::invalid(self::E_UNREADABLE);
                }
                $width = unpack('N', substr($data, 0, 4))[1];
                $height = unpack('N', substr($data, 4, 4))[1];
                $foundIhdr = true;
                if ($width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION) {
                    return ImageValidationResult::invalid(self::E_TOO_BIG);
                }

                continue;
            }

            if ($chunkType === 'IEND') {
                $foundIend = true;
                if ($offset < $len) {
                    return ImageValidationResult::invalid(self::E_FORBIDDEN);
                }
                break;
            }

            if ($chunkType === 'tEXt' || $chunkType === 'iTXt') {
                if ($this->hasForbiddenContent($data)) {
                    return ImageValidationResult::invalid(self::E_FORBIDDEN);
                }

                continue;
            }

            if ($chunkType === 'zTXt') {
                $nullPos = strpos($data, "\x00");
                if ($nullPos === false || ($nullPos + 2) > strlen($data)) {
                    return ImageValidationResult::invalid(self::E_FORBIDDEN);
                }
                // Byte after null = compression method (0 = zlib deflate).
                $compressed = substr($data, $nullPos + 2);
                // Limit inflation to MAX_INFLATION bytes; false = exceeded or corrupt.
                $inflated = @gzuncompress($compressed, self::MAX_INFLATION);
                if ($inflated === false) {
                    return ImageValidationResult::invalid(self::E_FORBIDDEN);
                }
                if ($this->hasForbiddenContent($inflated)) {
                    return ImageValidationResult::invalid(self::E_FORBIDDEN);
                }

                continue;
            }

            // Unknown chunk type: reject.
            if (! in_array($chunkType, self::PNG_SAFE_CHUNKS, true)) {
                return ImageValidationResult::invalid(self::E_FORBIDDEN);
            }
        }

        if (! $foundIend || ! $foundIhdr) {
            return ImageValidationResult::invalid(self::E_UNREADABLE);
        }

        return $this->dimensionResult('png', $width, $height);
    }

    // ─── WebP ─────────────────────────────────────────────────────────────────

    private function validateWebp(string $bytes): ImageValidationResult
    {
        $len = strlen($bytes);

        // RIFF declared size (LE uint32 at offset 4) covers bytes 8 … end.
        $declaredPayload = unpack('V', substr($bytes, 4, 4))[1];
        if ($declaredPayload + 8 < $len) {
            // Trailing data beyond the declared RIFF block.
            return ImageValidationResult::invalid(self::E_FORBIDDEN);
        }
        if ($declaredPayload + 8 > $len) {
            return ImageValidationResult::invalid(self::E_UNREADABLE);
        }

        $offset = 12;   // past RIFF(4) + size(4) + WEBP(4)
        $chunkCount = 0;
        $width = 0;
        $height = 0;
        $foundDimensions = false;

        while ($offset < $len) {
            if ($chunkCount >= self::MAX_SEGMENTS) {
                return ImageValidationResult::invalid(self::E_FORBIDDEN);
            }
            if ($offset + 8 > $len) {
                return ImageValidationResult::invalid(self::E_UNREADABLE);
            }

            $chunkId = substr($bytes, $offset, 4);
            $chunkSize = unpack('V', substr($bytes, $offset + 4, 4))[1];
            $offset += 8;
            $chunkCount++;

            // WebP chunk data is padded to even length.
            $paddedSize = ($chunkSize % 2 === 0) ? $chunkSize : $chunkSize + 1;
            if ($offset + $paddedSize > $len) {
                return ImageValidationResult::invalid(self::E_UNREADABLE);
            }

            $data = $chunkSize > 0 ? substr($bytes, $offset, $chunkSize) : '';
            $offset += $paddedSize;

            switch ($chunkId) {
                case 'VP8X':
                    if ($chunkSize < 10) {
                        return ImageValidationResult::invalid(self::E_UNREADABLE);
                    }
                    $flags = unpack('V', substr($data, 0, 4))[1];
                    if ($flags & 0x02) {
                        // Bit 1 = animation flag.
                        return ImageValidationResult::invalid(self::E_ANIMATED);
                    }
                    // Canvas width-1 (3 bytes LE) and height-1 (3 bytes LE).
                    $width = (ord($data[4]) | (ord($data[5]) << 8) | (ord($data[6]) << 16)) + 1;
                    $height = (ord($data[7]) | (ord($data[8]) << 8) | (ord($data[9]) << 16)) + 1;
                    $foundDimensions = true;
                    if ($width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION) {
                        return ImageValidationResult::invalid(self::E_TOO_BIG);
                    }
                    break;

                case 'VP8 ':
                    // VP8 lossy keyframe: frame_tag(3) + start_code(3=0x9D,0x01,0x2A) + w(2) + h(2).
                    if (! $foundDimensions && $chunkSize >= 10
                        && ord($data[3]) === 0x9D && ord($data[4]) === 0x01 && ord($data[5]) === 0x2A
                    ) {
                        $width = (ord($data[6]) | (ord($data[7]) << 8)) & 0x3FFF;
                        $height = (ord($data[8]) | (ord($data[9]) << 8)) & 0x3FFF;
                        $foundDimensions = true;
                        if ($width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION) {
                            return ImageValidationResult::invalid(self::E_TOO_BIG);
                        }
                    }
                    break;

                case 'VP8L':
                    // VP8L lossless: 0x2F + 32-bit LE containing w-1(14b), h-1(14b).
                    if (! $foundDimensions && $chunkSize >= 5 && ord($data[0]) === 0x2F) {
                        $bits = ord($data[1]) | (ord($data[2]) << 8) | (ord($data[3]) << 16) | (ord($data[4]) << 24);
                        $width = ($bits & 0x3FFF) + 1;
                        $height = (($bits >> 14) & 0x3FFF) + 1;
                        $foundDimensions = true;
                        if ($width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION) {
                            return ImageValidationResult::invalid(self::E_TOO_BIG);
                        }
                    }
                    break;

                case 'ANIM':
                case 'ANMF':
                    return ImageValidationResult::invalid(self::E_ANIMATED);

                case 'ALPH':
                case 'EXIF':
                case 'ICCP':
                case 'XMP ':
                    // Known metadata / auxiliary chunks — allowed.
                    break;

                default:
                    return ImageValidationResult::invalid(self::E_FORBIDDEN);
            }
        }

        if (! $foundDimensions) {
            return ImageValidationResult::invalid(self::E_UNREADABLE);
        }

        return $this->dimensionResult('webp', $width, $height);
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function dimensionResult(string $format, int $width, int $height): ImageValidationResult
    {
        if ($width < self::MIN_DIMENSION || $height < self::MIN_DIMENSION) {
            return ImageValidationResult::invalid(self::E_TOO_SMALL);
        }

        return ImageValidationResult::valid($format, $width, $height);
    }

    private function hasForbiddenContent(string $data): bool
    {
        return stripos($data, '<?php') !== false
            || stripos($data, '<?=') !== false
            || stripos($data, '<script') !== false
            || stripos($data, '<html') !== false
            || str_contains($data, "PK\x03\x04");
    }
}
