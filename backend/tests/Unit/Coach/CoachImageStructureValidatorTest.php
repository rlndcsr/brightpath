<?php

namespace Tests\Unit\Coach;

use App\Coach\Photos\CoachImageStructureValidator;
use Tests\Support\CoachImageFixtures;
use Tests\TestCase;

/**
 * TR-009, SPR-004 — structural validation of uploaded photo bytes.
 * Tests run before T019 implements the classes, so they confirm expected failure first.
 */
class CoachImageStructureValidatorTest extends TestCase
{
    private CoachImageStructureValidator $validator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->validator = new CoachImageStructureValidator;
    }

    // ─── Valid formats ────────────────────────────────────────────────────────

    public function test_accepts_jpeg_baseline(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::jpegBaseline(640, 640));

        $this->assertTrue($result->valid, $result->error ?? '');
        $this->assertSame('jpeg', $result->format);
        $this->assertSame(640, $result->width);
        $this->assertSame(640, $result->height);
    }

    public function test_accepts_jpeg_progressive(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::jpegProgressive(640, 640));

        $this->assertTrue($result->valid, $result->error ?? '');
        $this->assertSame('jpeg', $result->format);
    }

    public function test_accepts_png_palette(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::pngPalette(640, 640));

        $this->assertTrue($result->valid, $result->error ?? '');
        $this->assertSame('png', $result->format);
        $this->assertSame(640, $result->width);
        $this->assertSame(640, $result->height);
    }

    public function test_accepts_png_alpha(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::pngAlpha(640, 640));

        $this->assertTrue($result->valid, $result->error ?? '');
        $this->assertSame('png', $result->format);
    }

    public function test_accepts_png_interlaced(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::pngInterlaced(640, 640));

        $this->assertTrue($result->valid, $result->error ?? '');
        $this->assertSame('png', $result->format);
    }

    public function test_accepts_webp_lossy(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::webpLossy(640, 640));

        $this->assertTrue($result->valid, $result->error ?? '');
        $this->assertSame('webp', $result->format);
        $this->assertSame(640, $result->width);
        $this->assertSame(640, $result->height);
    }

    public function test_accepts_webp_lossless(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::webpLossless(640, 640));

        $this->assertTrue($result->valid, $result->error ?? '');
        $this->assertSame('webp', $result->format);
    }

    public function test_accepts_webp_alpha(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::webpAlpha(640, 640));

        $this->assertTrue($result->valid, $result->error ?? '');
        $this->assertSame('webp', $result->format);
    }

    public function test_accepts_jpeg_with_exif_gps_orientation_6(): void
    {
        $result = $this->validator->validate(
            CoachImageFixtures::jpegWithGpsAndOrientation6(480, 640)
        );

        $this->assertTrue($result->valid, $result->error ?? '');
        $this->assertSame('jpeg', $result->format);
    }

    // ─── Exact size boundary ──────────────────────────────────────────────────

    public function test_accepts_exactly_max_bytes(): void
    {
        $result = $this->validator->validate(
            CoachImageFixtures::jpegPaddedTo(CoachImageFixtures::MAX_BYTES)
        );

        $this->assertTrue($result->valid, $result->error ?? '');
    }

    public function test_rejects_one_byte_over_max(): void
    {
        $result = $this->validator->validate(
            CoachImageFixtures::jpegPaddedTo(CoachImageFixtures::MAX_BYTES + 1)
        );

        $this->assertFalse($result->valid);
        $this->assertSame(
            'Choose an image of 2 MB or less.',
            $result->error
        );
    }

    // ─── Dimension boundaries ─────────────────────────────────────────────────

    public function test_rejects_dimension_127x127(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::jpegBaseline(127, 127));

        $this->assertFalse($result->valid);
        $this->assertSame(
            "Choose an image at least 128 \u{00D7} 128 pixels.",
            $result->error
        );
    }

    public function test_accepts_dimension_128x128(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::jpegBaseline(128, 128));

        $this->assertTrue($result->valid, $result->error ?? '');
        $this->assertSame(128, $result->width);
        $this->assertSame(128, $result->height);
    }

    public function test_accepts_dimension_4096x4096(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::jpegBaseline(4096, 4096));

        $this->assertTrue($result->valid, $result->error ?? '');
        $this->assertSame(4096, $result->width);
        $this->assertSame(4096, $result->height);
    }

    public function test_rejects_dimension_4097x10_before_decoding(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::jpegBaseline(4097, 10));

        $this->assertFalse($result->valid);
        $this->assertSame(
            'Choose an image no larger than 4,096 pixels on each side.',
            $result->error
        );
    }

    // ─── Wrong types ──────────────────────────────────────────────────────────

    public function test_rejects_gif(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::gif());

        $this->assertFalse($result->valid);
        $this->assertSame('Choose a JPEG, PNG or WebP image.', $result->error);
    }

    public function test_rejects_svg(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::svg());

        $this->assertFalse($result->valid);
        $this->assertSame('Choose a JPEG, PNG or WebP image.', $result->error);
    }

    public function test_rejects_text_file_renamed_jpg(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::textBytes());

        $this->assertFalse($result->valid);
        $this->assertSame('Choose a JPEG, PNG or WebP image.', $result->error);
    }

    public function test_rejects_html_file_renamed_jpg(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::htmlBytes());

        $this->assertFalse($result->valid);
        $this->assertSame('Choose a JPEG, PNG or WebP image.', $result->error);
    }

    public function test_rejects_gif_renamed_webp(): void
    {
        // GIF magic bytes \x47\x49\x46 do not match WebP; rejected regardless of extension
        $result = $this->validator->validate(CoachImageFixtures::gif());

        $this->assertFalse($result->valid);
        $this->assertSame('Choose a JPEG, PNG or WebP image.', $result->error);
    }

    // ─── Lossless JPEG (SOF3) ─────────────────────────────────────────────────

    public function test_rejects_lossless_jpeg_sof3(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::jpegLossless());

        $this->assertFalse($result->valid);
        $this->assertSame('Choose a JPEG, PNG or WebP image.', $result->error);
    }

    // ─── JPEG forbidden content ───────────────────────────────────────────────

    public function test_rejects_jpeg_with_script_in_com(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::jpegWithScriptInCom());

        $this->assertFalse($result->valid);
        $this->assertSame(
            'This image contains content that isn\'t allowed. Choose a standard still image.',
            $result->error
        );
    }

    public function test_rejects_jpeg_with_php_in_exif(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::jpegWithPhpInExif());

        $this->assertFalse($result->valid);
        $this->assertSame(
            'This image contains content that isn\'t allowed. Choose a standard still image.',
            $result->error
        );
    }

    public function test_rejects_jpeg_with_html_appended_after_eoi(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::jpegWithAppendedHtml());

        $this->assertFalse($result->valid);
        $this->assertSame(
            'This image contains content that isn\'t allowed. Choose a standard still image.',
            $result->error
        );
    }

    public function test_rejects_jpeg_with_zip_appended_after_eoi(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::jpegWithAppendedZip());

        $this->assertFalse($result->valid);
        $this->assertSame(
            'This image contains content that isn\'t allowed. Choose a standard still image.',
            $result->error
        );
    }

    public function test_rejects_jpeg_with_mpf_and_second_image(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::jpegWithMpf());

        $this->assertFalse($result->valid);
        $this->assertSame(
            'This image contains content that isn\'t allowed. Choose a standard still image.',
            $result->error
        );
    }

    // ─── JPEG unreadable ──────────────────────────────────────────────────────

    public function test_rejects_truncated_jpeg(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::jpegTruncated());

        $this->assertFalse($result->valid);
        $this->assertSame('We couldn\'t read this image. Choose another file.', $result->error);
    }

    // ─── PNG forbidden content ────────────────────────────────────────────────

    public function test_rejects_png_with_unknown_chunk(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::pngWithUnknownChunk());

        $this->assertFalse($result->valid);
        $this->assertSame(
            'This image contains content that isn\'t allowed. Choose a standard still image.',
            $result->error
        );
    }

    public function test_rejects_png_with_php_in_text_chunk(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::pngWithPhpInText());

        $this->assertFalse($result->valid);
        $this->assertSame(
            'This image contains content that isn\'t allowed. Choose a standard still image.',
            $result->error
        );
    }

    public function test_rejects_png_with_data_after_iend(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::pngWithDataAfterIend());

        $this->assertFalse($result->valid);
        $this->assertSame(
            'This image contains content that isn\'t allowed. Choose a standard still image.',
            $result->error
        );
    }

    public function test_rejects_png_with_zip_after_iend(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::pngWithZipAfterIend());

        $this->assertFalse($result->valid);
        $this->assertSame(
            'This image contains content that isn\'t allowed. Choose a standard still image.',
            $result->error
        );
    }

    // ─── PNG unreadable / corrupt ─────────────────────────────────────────────

    public function test_rejects_png_with_corrupt_crc(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::pngWithCorruptCrc());

        $this->assertFalse($result->valid);
        $this->assertSame('We couldn\'t read this image. Choose another file.', $result->error);
    }

    // ─── PNG decompression bomb ───────────────────────────────────────────────

    public function test_rejects_png_ztxt_decompression_bomb_within_inflation_bound(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::pngWithZtxtBomb());

        $this->assertFalse($result->valid);
        // Exceeds the 64 KiB inflation bound → treated as forbidden content
        $this->assertSame(
            'This image contains content that isn\'t allowed. Choose a standard still image.',
            $result->error
        );
    }

    // ─── Animated formats ─────────────────────────────────────────────────────

    public function test_rejects_apng(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::apng());

        $this->assertFalse($result->valid);
        $this->assertSame(
            'Animated images aren\'t supported. Choose a still image.',
            $result->error
        );
    }

    public function test_rejects_animated_webp(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::animatedWebp());

        $this->assertFalse($result->valid);
        $this->assertSame(
            'Animated images aren\'t supported. Choose a still image.',
            $result->error
        );
    }

    // ─── WebP malformed ───────────────────────────────────────────────────────

    public function test_rejects_webp_with_riff_size_smaller_than_file(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::webpWithRiffSizeMismatch());

        $this->assertFalse($result->valid);
        $this->assertSame(
            'This image contains content that isn\'t allowed. Choose a standard still image.',
            $result->error
        );
    }

    public function test_rejects_webp_with_unknown_chunk(): void
    {
        $result = $this->validator->validate(CoachImageFixtures::webpWithUnknownChunk());

        $this->assertFalse($result->valid);
        $this->assertSame(
            'This image contains content that isn\'t allowed. Choose a standard still image.',
            $result->error
        );
    }

    // ─── Bounded parsing ─────────────────────────────────────────────────────

    public function test_dimension_check_runs_before_full_decode(): void
    {
        // A 4097×10 image must be rejected from the header alone, not after full GD decode.
        // We verify this indirectly: the error message is the dimension message, not a decode error.
        $result = $this->validator->validate(CoachImageFixtures::jpegBaseline(4097, 10));

        $this->assertFalse($result->valid);
        $this->assertSame(
            'Choose an image no larger than 4,096 pixels on each side.',
            $result->error
        );
    }

    public function test_error_message_has_no_null_bytes(): void
    {
        // Error messages must never contain internal file paths or null bytes (M-5, TR-029)
        $result = $this->validator->validate(CoachImageFixtures::gif());

        $this->assertNotNull($result->error);
        $this->assertStringNotContainsString("\x00", $result->error);
        $this->assertStringNotContainsString('/', $result->error);
        $this->assertStringNotContainsString('\\', $result->error);
    }
}
