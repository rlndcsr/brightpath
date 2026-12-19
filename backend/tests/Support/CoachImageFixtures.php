<?php

namespace Tests\Support;

/**
 * Binary image builders for CoachImageStructureValidator, CoachPhotoInspector and CoachPhotoSanitizer tests.
 *
 * All images are generated in PHP — no committed binary files (TD-24, tasks T017).
 * Methods return raw bytes as strings, suitable for file_put_contents or UploadedFile::fake().
 *
 * Dimension and size limits (data-model §3.1, contracts §9):
 *   - 128 × 128 minimum; 4,096 × 4,096 maximum
 *   - 2,097,152 bytes maximum (input and re-encoded output)
 */
final class CoachImageFixtures
{
    public const MAX_BYTES = 2_097_152;

    // ─── Valid images ─────────────────────────────────────────────────────────

    public static function jpegBaseline(int $w = 640, int $h = 640): string
    {
        return self::gdJpeg($w, $h, false);
    }

    public static function jpegProgressive(int $w = 640, int $h = 640): string
    {
        return self::gdJpeg($w, $h, true);
    }

    public static function pngPalette(int $w = 640, int $h = 640): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, 100, 149, 237));
        imagetruecolortopalette($img, false, 256);

        ob_start();
        imagepng($img);
        $data = ob_get_clean();
        imagedestroy($img);

        return $data;
    }

    public static function pngAlpha(int $w = 640, int $h = 640): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        $color = imagecolorallocatealpha($img, 100, 149, 237, 64);
        imagefill($img, 0, 0, $color);

        ob_start();
        imagepng($img);
        $data = ob_get_clean();
        imagedestroy($img);

        return $data;
    }

    public static function pngInterlaced(int $w = 640, int $h = 640): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, 100, 149, 237));
        imageinterlace($img, true);

        ob_start();
        imagepng($img);
        $data = ob_get_clean();
        imagedestroy($img);

        return $data;
    }

    public static function webpLossy(int $w = 640, int $h = 640): string
    {
        return self::gdWebp($w, $h, false, false);
    }

    public static function webpLossless(int $w = 640, int $h = 640): string
    {
        return self::gdWebp($w, $h, true, false);
    }

    public static function webpAlpha(int $w = 640, int $h = 640): string
    {
        return self::gdWebp($w, $h, false, true);
    }

    // ─── EXIF / metadata ──────────────────────────────────────────────────────

    /**
     * JPEG with EXIF GPS coordinates and Orientation=6 (90° CW rotation).
     * The sanitizer must rotate the pixels and strip all EXIF/GPS metadata.
     */
    public static function jpegWithGpsAndOrientation6(int $w = 480, int $h = 640): string
    {
        $jpeg = self::gdJpeg($w, $h, false);
        $exifApp1 = self::buildExifApp1WithGps(6);

        // Insert EXIF APP1 immediately after SOI (\xFF\xD8)
        return "\xFF\xD8".$exifApp1.substr($jpeg, 2);
    }

    // ─── Wrong type ───────────────────────────────────────────────────────────

    public static function gif(int $w = 100, int $h = 100): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, 50, 100, 150));

        ob_start();
        imagegif($img);
        $data = ob_get_clean();
        imagedestroy($img);

        return $data;
    }

    /** Plain text content — rename to .jpg to simulate a disguised file. */
    public static function textBytes(): string
    {
        return "This is a plain text file, not an image.\nNothing to see here.\n";
    }

    /** HTML content renamed to a .jpg extension. */
    public static function htmlBytes(): string
    {
        return "<!DOCTYPE html><html><body><p>Not an image</p></body></html>\n";
    }

    /** SVG content — not a supported raster format. */
    public static function svg(): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"><rect width="100" height="100" fill="blue"/></svg>';
    }

    // ─── Invalid JPEG ─────────────────────────────────────────────────────────

    /**
     * Lossless JPEG (SOF3 marker) — not supported; rejected as wrong type.
     * Built by taking a valid baseline JPEG and replacing the SOF0 marker with SOF3.
     */
    public static function jpegLossless(): string
    {
        $jpeg = self::gdJpeg(128, 128, false);

        // Replace SOF0 (\xFF\xC0) with SOF3 (\xFF\xC3)
        return str_replace("\xFF\xC0", "\xFF\xC3", $jpeg);
    }

    /** JPEG with a COM segment (`\xFF\xFE`) containing `<script>`. */
    public static function jpegWithScriptInCom(): string
    {
        $jpeg = self::gdJpeg(128, 128, false);
        $com = self::jpegSegment(0xFE, '<script>alert(1)</script>');

        return "\xFF\xD8".$com.substr($jpeg, 2);
    }

    /** JPEG with `<?php` injected into an EXIF APP1 segment. */
    public static function jpegWithPhpInExif(): string
    {
        $jpeg = self::gdJpeg(128, 128, false);
        $exifData = "Exif\x00\x00"."II\x2A\x00\x08\x00\x00\x00".'<?php echo "injected"; ?>';
        $app1 = self::jpegSegment(0xE1, $exifData);

        return "\xFF\xD8".$app1.substr($jpeg, 2);
    }

    /** JPEG with HTML appended after EOI (`\xFF\xD9`). */
    public static function jpegWithAppendedHtml(): string
    {
        return self::gdJpeg(128, 128, false).'<html><body>Appended</body></html>';
    }

    /** JPEG with a ZIP local file header appended after EOI. */
    public static function jpegWithAppendedZip(): string
    {
        // ZIP local file header magic: PK\x03\x04
        $zipHeader = "PK\x03\x04".str_repeat("\x00", 26).'test.txt'.'content';

        return self::gdJpeg(128, 128, false).$zipHeader;
    }

    /**
     * JPEG with an MPF (Multi-Picture Format) APP2 segment and a second image appended.
     * The MPF index indicates a second image; the validator must reject it.
     */
    public static function jpegWithMpf(): string
    {
        $main = self::gdJpeg(128, 128, false);
        $second = self::gdJpeg(64, 64, false);

        // Build a minimal MPF APP2 (marker 0xE2)
        // MPF header: "MPF\x00" (4 bytes) followed by TIFF-like structure
        $mpfData = "MPF\x00";
        // Little-endian TIFF header pointing to MPF IFD
        $mpfData .= "II\x2A\x00\x08\x00\x00\x00";
        // IFD: 1 entry — MPFVersion (tag 0xB000)
        $mpfData .= pack('v', 1);
        $mpfData .= pack('v', 0xB000).pack('v', 7).pack('V', 4).'0100';
        $mpfData .= pack('V', 0); // next IFD offset

        $app2 = self::jpegSegment(0xE2, $mpfData);

        // Inject APP2 after SOI, then append the second image after EOI of the main image
        $result = "\xFF\xD8".$app2.substr($main, 2);
        // Append second JPEG to simulate MPF multi-picture
        $result .= $second;

        return $result;
    }

    /** JPEG that is abruptly truncated — no EOI marker. */
    public static function jpegTruncated(): string
    {
        $jpeg = self::gdJpeg(128, 128, false);

        // Drop the last 20 bytes (removes EOI and some scan data)
        return substr($jpeg, 0, -20);
    }

    // ─── Invalid PNG ──────────────────────────────────────────────────────────

    /** PNG with an unknown ancillary chunk ('tEst') before IDAT. */
    public static function pngWithUnknownChunk(): string
    {
        $png = self::gdPng(128, 128);
        // Insert an unknown chunk ('tEst' — unknown because it's not a standard chunk) after IHDR
        $unknown = self::pngChunk('tEst', 'unknown chunk data');

        return self::pngInsertAfterIhdr($png, $unknown);
    }

    /** PNG with `<?php` injected in a tEXt chunk. */
    public static function pngWithPhpInText(): string
    {
        $png = self::gdPng(128, 128);
        // tEXt chunk: keyword + null + text
        $textData = "Comment\x00<?php echo 'injected'; ?>";
        $text = self::pngChunk('tEXt', $textData);

        return self::pngInsertAfterIhdr($png, $text);
    }

    /** PNG with arbitrary data appended after IEND. */
    public static function pngWithDataAfterIend(): string
    {
        return self::gdPng(128, 128).'appended-data-after-iend';
    }

    /** PNG with a ZIP header appended after IEND. */
    public static function pngWithZipAfterIend(): string
    {
        return self::gdPng(128, 128)."PK\x03\x04".str_repeat("\x00", 26).'file.txt'.'data';
    }

    /** PNG with a corrupted CRC in the IHDR chunk. */
    public static function pngWithCorruptCrc(): string
    {
        $png = self::gdPng(128, 128);
        // Corrupt the CRC of the IHDR chunk. The IHDR chunk starts at offset 8:
        //   8-11: length (always 13 for IHDR)
        //   12-15: type "IHDR"
        //   16-28: data (13 bytes)
        //   29-32: CRC (4 bytes) ← corrupt these
        $crcOffset = 8 + 4 + 4 + 13; // = 29
        $result = substr($png, 0, $crcOffset);
        $result .= "\xDE\xAD\xBE\xEF"; // wrong CRC
        $result .= substr($png, $crcOffset + 4);

        return $result;
    }

    /**
     * PNG with a zTXt chunk whose compressed data would inflate to > 64 KiB (decompression bomb).
     * The validator must refuse within the 64 KiB inflation bound.
     */
    public static function pngWithZtxtBomb(): string
    {
        $png = self::gdPng(128, 128);

        // zTXt format: keyword + '\x00' + compression_method (0x00) + compressed_data
        // Compress 1 MiB of zeros → produces a tiny compressed blob
        $bombed = str_repeat("\x00", 1 * 1024 * 1024);
        $compressed = gzcompress($bombed, 9);
        $ztxt = "Comment\x00\x00".$compressed; // compression method = 0 (zlib)

        $chunk = self::pngChunk('zTXt', $ztxt);

        return self::pngInsertAfterIhdr($png, $chunk);
    }

    /**
     * APNG — animated PNG with an acTL chunk (animation control).
     * Animated images are not supported; rejected with the animated message.
     */
    public static function apng(): string
    {
        $png = self::gdPng(128, 128);

        // acTL chunk: num_frames (4 bytes) + num_plays (4 bytes)
        $actl = self::pngChunk('acTL', pack('NN', 2, 0)); // 2 frames, loop forever

        return self::pngInsertAfterIhdr($png, $actl);
    }

    // ─── Invalid WebP ─────────────────────────────────────────────────────────

    /**
     * WebP whose RIFF size field is smaller than the actual file length.
     * The validator detects the mismatch and rejects it.
     */
    public static function webpWithRiffSizeMismatch(): string
    {
        $webp = self::gdWebp(128, 128, false, false);
        // The RIFF size is at bytes 4-7 (little-endian), set it smaller than reality
        $actualSize = strlen($webp) - 8; // RIFF size = file size - 8 (RIFF header)
        $fakeSize = max(0, $actualSize - 100);

        return substr($webp, 0, 4).pack('V', $fakeSize).substr($webp, 8);
    }

    /**
     * WebP with an unknown chunk type inserted before the VP8/VP8L chunk.
     * The validator must reject files with unknown or unexpected chunks.
     */
    public static function webpWithUnknownChunk(): string
    {
        $webp = self::gdWebp(128, 128, false, false);
        // The WebP file: RIFF(4) + size(4) + WEBP(4) + VP8 chunk...
        // Insert an unknown chunk 'FAKE' between the RIFF header and the VP8 data
        $fakeChunk = 'FAKE'.pack('V', 4).'data';
        $header = substr($webp, 0, 12); // RIFF + size + WEBP
        $rest = substr($webp, 12);

        // Rebuild with updated RIFF size
        $newContent = 'WEBP'.$fakeChunk.$rest;
        $newRiffSize = strlen($newContent);

        return 'RIFF'.pack('V', $newRiffSize).$newContent;
    }

    /**
     * Animated WebP — has a VP8X chunk with the animation flag set.
     * Animated images are not supported.
     */
    public static function animatedWebp(): string
    {
        // Build a minimal animated WebP manually using a VP8 frame as the payload
        $frame = self::gdWebp(128, 128, false, false);
        // Extract VP8 chunk from the base WebP (skip RIFF+size+WEBP = 12 bytes)
        $vp8Chunk = substr($frame, 12);

        // VP8X flags: bit 1 (0x02) = animation
        $flags = pack('V', 0x00000002); // animation flag
        $canvasW = pack('V', 127)."\x00"; // canvas width - 1 = 127, stored as 3 bytes
        $canvasH = pack('V', 127)."\x00";
        // VP8X: flags(4) + reserved(3) + canvas_width_minus_one(3) + canvas_height_minus_one(3)
        $vp8xData = pack('V', 0x00000002) // flags: animation bit
            ."\x00\x00\x00"  // reserved
            .pack('V', 127)."\x00\x00" // canvas width - 1 (3 bytes): 127 (= 128 pixels)
            .pack('V', 127)."\x00\x00"; // canvas height - 1 (3 bytes)
        // Actually VP8X data is 10 bytes: flags(4)+reserved(3)+width-1(3)+height-1(3) = 10 bytes... but
        // the spec says flags=4, reserved=3, width-1=3, height-1=3 = 13 bytes. Let me use the correct layout.
        // VP8X chunk data (10 bytes per WebP spec):
        $vp8xData = "\x02\x00\x00\x00"  // flags: bit 1 set = animation (LE)
            ."\x7F\x00\x00"             // canvas width - 1 = 127 (3 bytes LE)
            ."\x7F\x00\x00";            // canvas height - 1 = 127 (3 bytes LE)
        $vp8xChunk = 'VP8X'.pack('V', strlen($vp8xData)).$vp8xData;

        // ANIM chunk: background_color(4) + loop_count(2) = 6 bytes
        $animData = "\x00\x00\x00\xFF"."\x00\x00"; // white background, loop forever
        $animChunk = 'ANIM'.pack('V', strlen($animData)).$animData;

        // ANMF chunk: frame offset X(3) + frame offset Y(3) + width-1(3) + height-1(3)
        //             + frame duration(3) + flags(1) + frame data (VP8/VP8L)
        $anmfData = "\x00\x00\x00"   // frame X (3 bytes)
            ."\x00\x00\x00"         // frame Y (3 bytes)
            ."\x7F\x00\x00"         // width - 1 (3 bytes)
            ."\x7F\x00\x00"         // height - 1 (3 bytes)
            ."\x64\x00\x00"         // duration = 100 ms (3 bytes)
            ."\x00"                 // flags
            .$vp8Chunk;             // actual VP8 data
        $anmfChunk = 'ANMF'.pack('V', strlen($anmfData)).$anmfData;

        $webpBody = 'WEBP'.$vp8xChunk.$animChunk.$anmfChunk;

        return 'RIFF'.pack('V', strlen($webpBody)).$webpBody;
    }

    // ─── Exact-size fixtures ──────────────────────────────────────────────────

    /**
     * JPEG padded to exactly `$bytes` bytes using COM segments.
     * The base image is 128×128 (minimum valid dimension) to keep it small before padding.
     */
    public static function jpegPaddedTo(int $bytes): string
    {
        $base = self::gdJpeg(128, 128, false);
        $baseLen = strlen($base);

        if ($baseLen >= $bytes) {
            return $base;
        }

        $remaining = $bytes - $baseLen;
        $padding = '';

        // Fill with COM segments (\xFF\xFE); each can carry 0-65533 bytes of content.
        // Segment overhead = 4 bytes (marker 2 bytes + length 2 bytes).
        while ($remaining > 0) {
            if ($remaining < 4) {
                // Cannot fit another segment; trim the padding that was already added
                // by shortening the last segment's content. This shouldn't happen with
                // typical JPEG sizes but is handled defensively.
                break;
            }
            $dataLen = min($remaining - 4, 65533);
            $padding .= "\xFF\xFE".pack('n', $dataLen + 2).str_repeat("\x00", $dataLen);
            $remaining -= ($dataLen + 4);
        }

        // Insert all COM segments after SOI (\xFF\xD8)
        return "\xFF\xD8".$padding.substr($base, 2);
    }

    /**
     * A large JPEG intended to cause the sanitizer's re-encoded output to exceed 2 MB.
     *
     * Input: 2000×2000 high-entropy JPEG at quality=5 (small file, passes the 2 MB check).
     * Re-encoding at quality=100 produces a file well over 2 MB.
     *
     * Tests that use this fixture must configure the sanitizer with a quality setting
     * that reliably triggers the over-limit condition (quality >= 90 is recommended).
     */
    public static function jpegForcedOverLimitReencode(): string
    {
        $w = 2000;
        $h = 2000;
        $img = imagecreatetruecolor($w, $h);

        // High-frequency colour variation using 4×4 blocks
        for ($x = 0; $x < $w; $x += 4) {
            for ($y = 0; $y < $h; $y += 4) {
                $r = ($x * 97 + $y * 53) % 256;
                $g = ($x * 53 + $y * 97 + 128) % 256;
                $b = (($x + $y) * 37) % 256;
                $c = imagecolorallocate($img, $r, $g, $b);
                imagefilledrectangle($img, $x, $y, min($x + 3, $w - 1), min($y + 3, $h - 1), $c);
            }
        }

        ob_start();
        imagejpeg($img, null, 5); // quality=5 → small input file
        $data = ob_get_clean();
        imagedestroy($img);

        return $data;
    }

    // ─── Private helpers ──────────────────────────────────────────────────────

    private static function gdJpeg(int $w, int $h, bool $progressive): string
    {
        $img = imagecreatetruecolor($w, $h);
        // Use a solid blue to keep the file small but clearly a real image
        imagefill($img, 0, 0, imagecolorallocate($img, 100, 149, 237));

        if ($progressive) {
            imageinterlace($img, true);
        }

        ob_start();
        imagejpeg($img, null, 85);
        $data = ob_get_clean();
        imagedestroy($img);

        return $data;
    }

    private static function gdPng(int $w, int $h): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, 100, 149, 237));

        ob_start();
        imagepng($img);
        $data = ob_get_clean();
        imagedestroy($img);

        return $data;
    }

    private static function gdWebp(int $w, int $h, bool $lossless, bool $alpha): string
    {
        $img = imagecreatetruecolor($w, $h);

        if ($alpha) {
            imagealphablending($img, false);
            imagesavealpha($img, true);
            $color = imagecolorallocatealpha($img, 100, 149, 237, 64);
        } else {
            $color = imagecolorallocate($img, 100, 149, 237);
        }

        imagefill($img, 0, 0, $color);

        ob_start();
        if ($lossless) {
            imagewebp($img, null, IMG_WEBP_LOSSLESS);
        } else {
            imagewebp($img, null, 85);
        }
        $data = ob_get_clean();
        imagedestroy($img);

        return $data;
    }

    /**
     * Build a JPEG APP1 EXIF segment with the given orientation and GPS coordinates.
     * The GPS data is minimal (14°34'0" N, 121°0'0" E) for test purposes.
     */
    private static function buildExifApp1WithGps(int $orientation): string
    {
        // TIFF/EXIF layout (little-endian). All offsets relative to start of TIFF data.
        // IFD0 at offset 8: 2 entries (Orientation + GPSInfoIFD)
        // GPS IFD at offset 38: 2 entries (GPSLatitudeRef + GPSLatitude)
        // Rational data at offset 68: 3 × 8 bytes

        $gpsIfdOffset = 38;
        $rationalOffset = 68;

        $tiff = 'II';                      // byte order: little-endian
        $tiff .= pack('v', 42);            // TIFF magic
        $tiff .= pack('V', 8);             // offset to IFD0

        // IFD0 — 2 entries
        $tiff .= pack('v', 2);

        // Entry 1: Orientation (tag=0x0112, type=SHORT, count=1, value=orientation)
        $tiff .= pack('v', 0x0112);        // tag
        $tiff .= pack('v', 3);             // type: SHORT
        $tiff .= pack('V', 1);             // count
        $tiff .= pack('v', $orientation)."\x00\x00"; // value (2-byte SHORT + 2-byte pad)

        // Entry 2: GPSInfoIFD (tag=0x8825, type=LONG, count=1, value=offset to GPS IFD)
        $tiff .= pack('v', 0x8825);        // tag
        $tiff .= pack('v', 4);             // type: LONG
        $tiff .= pack('V', 1);             // count
        $tiff .= pack('V', $gpsIfdOffset); // value: offset to GPS IFD

        // IFD0 next IFD: none
        $tiff .= pack('V', 0);

        // GPS IFD at offset 38 — 2 entries
        $tiff .= pack('v', 2);

        // Entry 1: GPSLatitudeRef (tag=0x0001, type=ASCII, count=2, value="N\x00")
        $tiff .= pack('v', 0x0001);        // tag
        $tiff .= pack('v', 2);             // type: ASCII
        $tiff .= pack('V', 2);             // count (includes null terminator)
        $tiff .= "N\x00\x00\x00";         // value: "N" padded to 4 bytes

        // Entry 2: GPSLatitude (tag=0x0002, type=RATIONAL, count=3, value=offset)
        $tiff .= pack('v', 0x0002);        // tag
        $tiff .= pack('v', 5);             // type: RATIONAL (unsigned)
        $tiff .= pack('V', 3);             // count: 3 rationals (degrees, minutes, seconds)
        $tiff .= pack('V', $rationalOffset); // value: offset to rational data

        // GPS IFD next IFD: none
        $tiff .= pack('V', 0);

        // GPS rationals at offset 68: 14°34'0" N
        $tiff .= pack('VV', 14, 1);        // 14/1 degrees
        $tiff .= pack('VV', 34, 1);        // 34/1 minutes
        $tiff .= pack('VV', 0, 1);         // 0/1 seconds

        // Wrap in EXIF APP1 segment
        $exifData = "Exif\x00\x00".$tiff;
        $segmentLength = strlen($exifData) + 2; // +2 for the length field itself

        return "\xFF\xE1".pack('n', $segmentLength).$exifData;
    }

    /**
     * Build a JPEG segment: marker byte + big-endian 2-byte length + data.
     * The length field includes itself (2 bytes) but not the 2-byte marker.
     */
    private static function jpegSegment(int $markerByte, string $data): string
    {
        $length = strlen($data) + 2; // +2 for the length field

        return "\xFF".chr($markerByte).pack('n', $length).$data;
    }

    /**
     * Build a PNG chunk: big-endian length + type + data + CRC of (type + data).
     */
    private static function pngChunk(string $type, string $data): string
    {
        return pack('N', strlen($data))
            .$type
            .$data
            .pack('N', crc32($type.$data) & 0xFFFFFFFF);
    }

    /**
     * Insert a chunk immediately after the IHDR chunk in a PNG stream.
     * PNG structure: 8-byte signature + IHDR chunk (25 bytes) + ...
     * IHDR: length(4) + "IHDR"(4) + data(13) + CRC(4) = 25 bytes
     */
    private static function pngInsertAfterIhdr(string $png, string $chunk): string
    {
        $signatureLen = 8;
        $ihdrLen = 4 + 4 + 13 + 4; // = 25

        return substr($png, 0, $signatureLen + $ihdrLen)
            .$chunk
            .substr($png, $signatureLen + $ihdrLen);
    }
}
