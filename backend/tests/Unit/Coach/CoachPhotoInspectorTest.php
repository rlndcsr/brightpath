<?php

namespace Tests\Unit\Coach;

use App\Coach\Photos\CoachPhotoInspector;
use App\Coach\Photos\ImageInspectionResult;
use Tests\Support\CoachImageFixtures;
use Tests\TestCase;

/**
 * TR-009 — metadata reading from structurally valid image bytes.
 * Input to the inspector is always an image that has already passed CoachImageStructureValidator.
 */
class CoachPhotoInspectorTest extends TestCase
{
    private CoachPhotoInspector $inspector;

    protected function setUp(): void
    {
        parent::setUp();
        $this->inspector = new CoachPhotoInspector;
    }

    // ─── JPEG orientation and GPS ─────────────────────────────────────────────

    public function test_jpeg_without_exif_has_orientation_1(): void
    {
        $result = $this->inspector->inspect(CoachImageFixtures::jpegBaseline(640, 640), 'jpeg');

        $this->assertSame(1, $result->orientation);
        $this->assertFalse($result->hasGps);
    }

    public function test_jpeg_with_exif_reads_orientation_6_and_gps(): void
    {
        $result = $this->inspector->inspect(
            CoachImageFixtures::jpegWithGpsAndOrientation6(480, 640),
            'jpeg'
        );

        $this->assertSame(6, $result->orientation);
        $this->assertTrue($result->hasGps);
    }

    public function test_jpeg_progressive_has_orientation_1(): void
    {
        $result = $this->inspector->inspect(CoachImageFixtures::jpegProgressive(640, 640), 'jpeg');

        $this->assertSame(1, $result->orientation);
    }

    // ─── JPEG dimensions ──────────────────────────────────────────────────────

    public function test_jpeg_reports_correct_dimensions(): void
    {
        $result = $this->inspector->inspect(CoachImageFixtures::jpegBaseline(320, 480), 'jpeg');

        $this->assertSame(320, $result->width);
        $this->assertSame(480, $result->height);
    }

    public function test_jpeg_has_no_alpha(): void
    {
        $result = $this->inspector->inspect(CoachImageFixtures::jpegBaseline(640, 640), 'jpeg');

        $this->assertFalse($result->hasAlpha);
    }

    // ─── PNG inspection ───────────────────────────────────────────────────────

    public function test_png_palette_has_no_alpha_and_orientation_1(): void
    {
        $result = $this->inspector->inspect(CoachImageFixtures::pngPalette(640, 640), 'png');

        $this->assertFalse($result->hasAlpha);
        $this->assertSame(1, $result->orientation);
        $this->assertFalse($result->hasGps);
    }

    public function test_png_alpha_reports_alpha_channel(): void
    {
        $result = $this->inspector->inspect(CoachImageFixtures::pngAlpha(640, 640), 'png');

        $this->assertTrue($result->hasAlpha);
    }

    public function test_png_reports_correct_dimensions(): void
    {
        $result = $this->inspector->inspect(CoachImageFixtures::pngPalette(256, 128), 'png');

        $this->assertSame(256, $result->width);
        $this->assertSame(128, $result->height);
    }

    public function test_png_interlaced_reports_correct_dimensions(): void
    {
        $result = $this->inspector->inspect(CoachImageFixtures::pngInterlaced(400, 300), 'png');

        $this->assertSame(400, $result->width);
        $this->assertSame(300, $result->height);
    }

    // ─── WebP inspection ──────────────────────────────────────────────────────

    public function test_webp_lossy_has_no_alpha_and_orientation_1(): void
    {
        $result = $this->inspector->inspect(CoachImageFixtures::webpLossy(640, 640), 'webp');

        $this->assertFalse($result->hasAlpha);
        $this->assertSame(1, $result->orientation);
        $this->assertFalse($result->hasGps);
    }

    public function test_webp_alpha_reports_alpha_channel(): void
    {
        $result = $this->inspector->inspect(CoachImageFixtures::webpAlpha(640, 640), 'webp');

        $this->assertTrue($result->hasAlpha);
    }

    public function test_webp_reports_correct_dimensions(): void
    {
        $result = $this->inspector->inspect(CoachImageFixtures::webpLossy(300, 400), 'webp');

        $this->assertSame(300, $result->width);
        $this->assertSame(400, $result->height);
    }

    public function test_webp_lossless_reports_correct_dimensions(): void
    {
        $result = $this->inspector->inspect(CoachImageFixtures::webpLossless(512, 256), 'webp');

        $this->assertSame(512, $result->width);
        $this->assertSame(256, $result->height);
    }

    // ─── Result type ──────────────────────────────────────────────────────────

    public function test_returns_image_inspection_result_instance(): void
    {
        $result = $this->inspector->inspect(CoachImageFixtures::jpegBaseline(640, 640), 'jpeg');

        $this->assertInstanceOf(ImageInspectionResult::class, $result);
    }

    public function test_orientation_is_integer_between_1_and_8(): void
    {
        $result = $this->inspector->inspect(CoachImageFixtures::jpegBaseline(640, 640), 'jpeg');

        $this->assertIsInt($result->orientation);
        $this->assertGreaterThanOrEqual(1, $result->orientation);
        $this->assertLessThanOrEqual(8, $result->orientation);
    }

    public function test_exif_orientation_6_is_integer(): void
    {
        $result = $this->inspector->inspect(
            CoachImageFixtures::jpegWithGpsAndOrientation6(480, 640),
            'jpeg'
        );

        $this->assertIsInt($result->orientation);
    }
}
