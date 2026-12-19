<?php

namespace Tests\Unit\Coach;

use App\Coach\Photos\CoachImageStructureValidator;
use App\Coach\Photos\CoachPhotoInspector;
use App\Coach\Photos\CoachPhotoSanitizer;
use App\Coach\Photos\SanitizationResult;
use Tests\Support\CoachImageFixtures;
use Tests\TestCase;

/**
 * TR-009, TR-029, SPR-004, B-3 — sanitization pipeline:
 * strip metadata, apply orientation, re-encode in same format, verify output size.
 */
class CoachPhotoSanitizerTest extends TestCase
{
    private CoachImageStructureValidator $validator;

    private CoachPhotoInspector $inspector;

    private CoachPhotoSanitizer $sanitizer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->validator = new CoachImageStructureValidator;
        $this->inspector = new CoachPhotoInspector;
        $this->sanitizer = new CoachPhotoSanitizer;
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function sanitize(string $bytes, string $format): SanitizationResult
    {
        $inspection = $this->inspector->inspect($bytes, $format);

        return $this->sanitizer->sanitize($bytes, $format, $inspection);
    }

    private function assertOutputPassesValidator(string $bytes, string $expectedFormat): void
    {
        $result = $this->validator->validate($bytes);
        $this->assertTrue($result->valid, 'Sanitizer output failed structure validation: '.($result->error ?? ''));
        $this->assertSame($expectedFormat, $result->format);
    }

    // ─── JPEG sanitization ────────────────────────────────────────────────────

    public function test_jpeg_baseline_sanitization_succeeds(): void
    {
        $bytes = CoachImageFixtures::jpegBaseline(640, 640);
        $result = $this->sanitize($bytes, 'jpeg');

        $this->assertTrue($result->success, $result->error ?? '');
        $this->assertNotNull($result->bytes);
        $this->assertGreaterThan(0, strlen($result->bytes));
    }

    public function test_jpeg_sanitized_output_passes_structure_validator(): void
    {
        $bytes = CoachImageFixtures::jpegBaseline(640, 640);
        $result = $this->sanitize($bytes, 'jpeg');

        $this->assertTrue($result->success);
        $this->assertOutputPassesValidator($result->bytes, 'jpeg');
    }

    public function test_jpeg_sanitized_output_within_max_bytes(): void
    {
        $bytes = CoachImageFixtures::jpegBaseline(640, 640);
        $result = $this->sanitize($bytes, 'jpeg');

        $this->assertTrue($result->success);
        $this->assertLessThanOrEqual(CoachImageFixtures::MAX_BYTES, strlen($result->bytes));
    }

    public function test_jpeg_progressive_sanitization_succeeds(): void
    {
        $bytes = CoachImageFixtures::jpegProgressive(640, 640);
        $result = $this->sanitize($bytes, 'jpeg');

        $this->assertTrue($result->success, $result->error ?? '');
    }

    // ─── GPS and EXIF stripped ────────────────────────────────────────────────

    public function test_jpeg_exif_gps_orientation6_is_stripped_from_output(): void
    {
        $bytes = CoachImageFixtures::jpegWithGpsAndOrientation6(480, 640);
        $result = $this->sanitize($bytes, 'jpeg');

        $this->assertTrue($result->success, $result->error ?? '');

        // Output must pass as valid JPEG with no GPS metadata
        $outputInspection = $this->inspector->inspect($result->bytes, 'jpeg');
        $this->assertFalse($outputInspection->hasGps, 'GPS must be stripped from sanitized output');
    }

    public function test_jpeg_exif_orientation_1_in_output_after_stripping(): void
    {
        // After sanitization the rotation is baked into pixels; EXIF orientation must be absent or 1
        $bytes = CoachImageFixtures::jpegWithGpsAndOrientation6(480, 640);
        $result = $this->sanitize($bytes, 'jpeg');

        $this->assertTrue($result->success, $result->error ?? '');

        $outputInspection = $this->inspector->inspect($result->bytes, 'jpeg');
        $this->assertSame(
            1,
            $outputInspection->orientation,
            'Sanitized output must have orientation 1 (rotation baked in)'
        );
    }

    // ─── Orientation applied to pixels ────────────────────────────────────────

    public function test_orientation_6_swaps_dimensions_in_output(): void
    {
        // Orientation=6: 90° CW rotation. 480w×640h input → 640w×480h output after correction.
        $bytes = CoachImageFixtures::jpegWithGpsAndOrientation6(480, 640);
        $result = $this->sanitize($bytes, 'jpeg');

        $this->assertTrue($result->success, $result->error ?? '');

        $outputValidation = $this->validator->validate($result->bytes);
        $this->assertTrue($outputValidation->valid);
        // After 90° rotation width and height swap
        $this->assertSame(640, $outputValidation->width);
        $this->assertSame(480, $outputValidation->height);
    }

    public function test_orientation_1_preserves_dimensions(): void
    {
        $bytes = CoachImageFixtures::jpegBaseline(320, 240);
        $result = $this->sanitize($bytes, 'jpeg');

        $this->assertTrue($result->success, $result->error ?? '');

        $outputValidation = $this->validator->validate($result->bytes);
        $this->assertSame(320, $outputValidation->width);
        $this->assertSame(240, $outputValidation->height);
    }

    // ─── PNG sanitization ─────────────────────────────────────────────────────

    public function test_png_palette_sanitization_succeeds(): void
    {
        $bytes = CoachImageFixtures::pngPalette(640, 640);
        $result = $this->sanitize($bytes, 'png');

        $this->assertTrue($result->success, $result->error ?? '');
        $this->assertNotNull($result->bytes);
    }

    public function test_png_sanitized_output_passes_structure_validator(): void
    {
        $bytes = CoachImageFixtures::pngPalette(640, 640);
        $result = $this->sanitize($bytes, 'png');

        $this->assertTrue($result->success);
        $this->assertOutputPassesValidator($result->bytes, 'png');
    }

    public function test_png_alpha_is_preserved_after_sanitization(): void
    {
        $bytes = CoachImageFixtures::pngAlpha(640, 640);
        $result = $this->sanitize($bytes, 'png');

        $this->assertTrue($result->success, $result->error ?? '');

        $outputInspection = $this->inspector->inspect($result->bytes, 'png');
        $this->assertTrue($outputInspection->hasAlpha, 'Alpha channel must be preserved in sanitized PNG');
    }

    public function test_png_interlaced_sanitization_succeeds(): void
    {
        $bytes = CoachImageFixtures::pngInterlaced(640, 640);
        $result = $this->sanitize($bytes, 'png');

        $this->assertTrue($result->success, $result->error ?? '');
    }

    public function test_png_sanitized_output_within_max_bytes(): void
    {
        $bytes = CoachImageFixtures::pngPalette(640, 640);
        $result = $this->sanitize($bytes, 'png');

        $this->assertTrue($result->success);
        $this->assertLessThanOrEqual(CoachImageFixtures::MAX_BYTES, strlen($result->bytes));
    }

    // ─── WebP sanitization ────────────────────────────────────────────────────

    public function test_webp_lossy_sanitization_succeeds(): void
    {
        $bytes = CoachImageFixtures::webpLossy(640, 640);
        $result = $this->sanitize($bytes, 'webp');

        $this->assertTrue($result->success, $result->error ?? '');
        $this->assertNotNull($result->bytes);
    }

    public function test_webp_sanitized_output_passes_structure_validator(): void
    {
        $bytes = CoachImageFixtures::webpLossy(640, 640);
        $result = $this->sanitize($bytes, 'webp');

        $this->assertTrue($result->success);
        $this->assertOutputPassesValidator($result->bytes, 'webp');
    }

    public function test_webp_alpha_is_preserved_after_sanitization(): void
    {
        $bytes = CoachImageFixtures::webpAlpha(640, 640);
        $result = $this->sanitize($bytes, 'webp');

        $this->assertTrue($result->success, $result->error ?? '');

        $outputInspection = $this->inspector->inspect($result->bytes, 'webp');
        $this->assertTrue($outputInspection->hasAlpha, 'Alpha channel must be preserved in sanitized WebP');
    }

    public function test_webp_lossless_sanitization_succeeds(): void
    {
        $bytes = CoachImageFixtures::webpLossless(640, 640);
        $result = $this->sanitize($bytes, 'webp');

        $this->assertTrue($result->success, $result->error ?? '');
    }

    public function test_webp_sanitized_output_within_max_bytes(): void
    {
        $bytes = CoachImageFixtures::webpLossy(640, 640);
        $result = $this->sanitize($bytes, 'webp');

        $this->assertTrue($result->success);
        $this->assertLessThanOrEqual(CoachImageFixtures::MAX_BYTES, strlen($result->bytes));
    }

    // ─── Same-format re-encoding ──────────────────────────────────────────────

    public function test_jpeg_input_produces_jpeg_output(): void
    {
        $bytes = CoachImageFixtures::jpegBaseline(640, 640);
        $result = $this->sanitize($bytes, 'jpeg');

        $this->assertTrue($result->success);
        // JPEG magic bytes: \xFF\xD8
        $this->assertSame("\xFF\xD8", substr($result->bytes, 0, 2));
    }

    public function test_png_input_produces_png_output(): void
    {
        $bytes = CoachImageFixtures::pngPalette(640, 640);
        $result = $this->sanitize($bytes, 'png');

        $this->assertTrue($result->success);
        // PNG signature: \x89PNG\r\n\x1a\n
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($result->bytes, 0, 8));
    }

    public function test_webp_input_produces_webp_output(): void
    {
        $bytes = CoachImageFixtures::webpLossy(640, 640);
        $result = $this->sanitize($bytes, 'webp');

        $this->assertTrue($result->success);
        // WebP magic bytes: RIFF...WEBP
        $this->assertSame('RIFF', substr($result->bytes, 0, 4));
        $this->assertSame('WEBP', substr($result->bytes, 8, 4));
    }

    // ─── Over-limit re-encode output rejected ─────────────────────────────────

    public function test_rejects_re_encoded_output_over_max_bytes(): void
    {
        // jpegForcedOverLimitReencode() is a 2000×2000 high-entropy JPEG encoded at quality=5
        // (input < 2 MB), but re-encoding at quality >= 90 will exceed 2 MB.
        // The sanitizer is constructed with quality=92 to trigger the rejection.
        // quality=100 reliably re-encodes the high-entropy 2000×2000 fixture over 2 MB
        $sanitizer = new CoachPhotoSanitizer(jpegQuality: 100);
        $bytes = CoachImageFixtures::jpegForcedOverLimitReencode();
        $inspection = $this->inspector->inspect($bytes, 'jpeg');

        $result = $sanitizer->sanitize($bytes, 'jpeg', $inspection);

        $this->assertFalse($result->success);
        $this->assertSame(
            'We couldn\'t prepare this image within the 2 MB limit. Choose a smaller image.',
            $result->error
        );
    }

    // ─── Result type ──────────────────────────────────────────────────────────

    public function test_returns_sanitization_result_instance(): void
    {
        $bytes = CoachImageFixtures::jpegBaseline(640, 640);
        $inspection = $this->inspector->inspect($bytes, 'jpeg');
        $result = $this->sanitizer->sanitize($bytes, 'jpeg', $inspection);

        $this->assertInstanceOf(SanitizationResult::class, $result);
    }

    // ─── Error messages (M-5, TR-029) ────────────────────────────────────────

    public function test_error_message_has_no_null_bytes_or_paths(): void
    {
        $sanitizer = new CoachPhotoSanitizer(jpegQuality: 100);
        $bytes = CoachImageFixtures::jpegForcedOverLimitReencode();
        $inspection = $this->inspector->inspect($bytes, 'jpeg');

        $result = $sanitizer->sanitize($bytes, 'jpeg', $inspection);

        if (! $result->success && $result->error !== null) {
            $this->assertStringNotContainsString("\x00", $result->error);
            $this->assertStringNotContainsString('/', $result->error);
            $this->assertStringNotContainsString('\\', $result->error);
        }
    }
}
