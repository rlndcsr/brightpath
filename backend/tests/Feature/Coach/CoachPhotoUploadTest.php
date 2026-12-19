<?php

namespace Tests\Feature\Coach;

use App\Coach\Photos\CoachPhotoDirectory;
use App\Enums\CoachPhotoState;
use App\Enums\CoachState;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachPhoto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\Support\CoachImageFixtures;
use Tests\TestCase;

/**
 * Photo upload to staging and cancellation over HTTP (contracts §5.1, §5.3, §9; TR-009 draft path; FR-053 to FR-063;
 * research R9, R10; plan S6). Every rejection happens before anything is reserved or written: no row and no file.
 * A new upload supersedes the account's previous staged photo; the saved attached photo is never changed by an
 * upload. Files are written only to the testing-kind root and removed after each test.
 */
class CoachPhotoUploadTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, RefreshDatabase;

    private const WRONG_TYPE = 'Choose a JPEG, PNG or WebP image.';

    private const PROHIBITED = "This image contains content that isn't allowed. Choose a standard still image.";

    private const UNREADABLE = "We couldn't read this image. Choose another file.";

    private const CHOOSE = 'Choose an image to upload.';

    private const DENIED = ['message' => "This isn't available for your Coach profile right now."];

    /**
     * @return list<string>
     */
    private function storedFiles(): array
    {
        return $this->app->make(CoachPhotoDirectory::class)->listMatchingFiles();
    }

    private function photosOf(User $user): array
    {
        return CoachPhoto::query()->where('user_id', $user->id)->orderBy('id')->get()->map->getAttributes()->all();
    }

    private function photo(string $publicId): CoachPhoto
    {
        return CoachPhoto::query()->where('public_id', $publicId)->firstOrFail();
    }

    // ─── Success ─────────────────────────────────────────────────────────────

    public function test_a_draft_user_uploads_a_staged_photo(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);

        $response = $this->uploadPhoto(CoachImageFixtures::jpegBaseline())->assertCreated();

        $id = $response->json('data.photo.id');
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $id);
        $response->assertExactJson(['data' => ['photo' => ['id' => $id, 'width' => 640, 'height' => 640]]]);

        $photo = $this->photo($id);
        $this->assertSame($user->id, $photo->user_id);
        $this->assertSame(CoachPhotoState::Staged, $photo->state);
        $this->assertSame('image/jpeg', $photo->mime);
        $this->assertSame("{$id}.jpg", $photo->path);
        $this->assertFileExists($this->photoFile($photo));
        $this->assertSame(filesize($this->photoFile($photo)), $photo->size_bytes);

        // Staged only: the draft is unchanged until a save attaches it.
        $this->assertNull(CoachOnboardingDraft::query()->where('user_id', $user->id)->first()->photo_id);
    }

    public function test_active_and_paused_coaches_can_upload_for_their_profile(): void
    {
        foreach ([CoachState::Active, CoachState::Paused] as $state) {
            $this->jar = [];
            $this->signedInCoach($state);

            $this->uploadPhoto(CoachImageFixtures::jpegBaseline())->assertCreated();
        }
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function formats(): array
    {
        return [
            'png named .jpg' => ['pngAlpha', 'image/png', 'png'],
            'png palette' => ['pngPalette', 'image/png', 'png'],
            'png interlaced' => ['pngInterlaced', 'image/png', 'png'],
            'webp lossy' => ['webpLossy', 'image/webp', 'webp'],
            'webp lossless' => ['webpLossless', 'image/webp', 'webp'],
            'jpeg progressive' => ['jpegProgressive', 'image/jpeg', 'jpg'],
        ];
    }

    #[DataProvider('formats')]
    public function test_the_server_decides_the_type_from_the_content(string $fixture, string $mime, string $extension): void
    {
        $this->signedInCoach(CoachState::Draft);
        $file = UploadedFile::fake()->createWithContent('photo.jpg', CoachImageFixtures::$fixture());

        $id = $this->uploadPhoto($file)->assertCreated()->json('data.photo.id');

        $photo = $this->photo($id);
        $this->assertSame($mime, $photo->mime);
        $this->assertSame("{$id}.{$extension}", $photo->path);
    }

    public function test_the_stored_image_is_re_encoded_oriented_and_stripped(): void
    {
        $this->signedInCoach(CoachState::Draft);
        $original = CoachImageFixtures::jpegWithGpsAndOrientation6(480, 640);

        $response = $this->uploadPhoto($original)->assertCreated();

        // Orientation 6 is applied to the pixels, so the stored image is 640 × 480.
        $this->assertSame(640, $response->json('data.photo.width'));
        $this->assertSame(480, $response->json('data.photo.height'));

        $stored = file_get_contents($this->photoFile($this->photo($response->json('data.photo.id'))));
        $this->assertNotSame($original, $stored);
        $this->assertStringNotContainsString('Exif', $stored);
        $this->assertStringNotContainsString('GPS', $stored);
    }

    public function test_the_largest_accepted_upload_is_exactly_2_mib(): void
    {
        $this->signedInCoach(CoachState::Draft);

        $this->uploadPhoto(CoachImageFixtures::jpegPaddedTo(CoachImageFixtures::MAX_BYTES))->assertCreated();
        $this->uploadPhoto(CoachImageFixtures::jpegPaddedTo(CoachImageFixtures::MAX_BYTES + 1))
            ->assertUnprocessable()
            ->assertJsonPath('errors', ['photo' => ['Choose an image of 2 MB or less.']]);
    }

    public function test_the_dimension_boundaries(): void
    {
        $this->signedInCoach(CoachState::Draft);

        $this->uploadPhoto(CoachImageFixtures::jpegBaseline(128, 128))->assertCreated();
        $this->uploadPhoto(CoachImageFixtures::jpegBaseline(4096, 128))->assertCreated();
        $this->uploadPhoto(CoachImageFixtures::jpegBaseline(127, 128))->assertUnprocessable()
            ->assertJsonPath('errors', ['photo' => ["Choose an image at least 128 \u{00D7} 128 pixels."]]);
        $this->uploadPhoto(CoachImageFixtures::jpegBaseline(128, 4097))->assertUnprocessable()
            ->assertJsonPath('errors', ['photo' => ['Choose an image no larger than 4,096 pixels on each side.']]);
    }

    // ─── Supersession (B-1) ──────────────────────────────────────────────────

    public function test_a_new_upload_supersedes_the_previous_staged_photo(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);

        $first = $this->photo($this->uploadPhoto(CoachImageFixtures::jpegBaseline())->assertCreated()->json('data.photo.id'));
        $second = $this->photo($this->uploadPhoto(CoachImageFixtures::pngAlpha())->assertCreated()->json('data.photo.id'));

        $this->assertPhotoRetired($first);
        $this->assertFileDoesNotExist($this->photoFile($first));
        $this->assertPhotoState($second, CoachPhotoState::Staged);
        $this->assertSame(1, CoachPhoto::query()->where('user_id', $user->id)->where('state', 'staged')->count());
    }

    public function test_an_upload_never_changes_the_saved_attached_photo(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $attached = $this->uploadStagedPhoto($user);
        $this->api('PATCH', '/api/v1/coach/onboarding-draft', $this->draftTokens($user, ['step' => 1, 'photo_id' => $attached->public_id]))->assertOk();

        $this->uploadPhoto(CoachImageFixtures::jpegBaseline())->assertCreated();

        $this->assertPhotoState($attached, CoachPhotoState::Attached);
        $this->assertSame($attached->id, CoachOnboardingDraft::query()->where('user_id', $user->id)->first()->photo_id);
        $this->api('GET', '/api/v1/coach/onboarding-draft')->assertOk()->assertJsonPath('data.draft.photo.id', $attached->public_id);
    }

    // ─── Rejections: nothing reserved or written ─────────────────────────────

    /**
     * @return array<string, array{string, string}>
     */
    public static function rejectedImages(): array
    {
        return [
            'gif' => ['gif', self::WRONG_TYPE],
            'svg' => ['svg', self::WRONG_TYPE],
            'text renamed' => ['textBytes', self::WRONG_TYPE],
            'html renamed' => ['htmlBytes', self::WRONG_TYPE],
            'lossless jpeg' => ['jpegLossless', self::WRONG_TYPE],
            'jpeg script in COM' => ['jpegWithScriptInCom', self::PROHIBITED],
            'jpeg php in EXIF' => ['jpegWithPhpInExif', self::PROHIBITED],
            'jpeg appended html' => ['jpegWithAppendedHtml', self::PROHIBITED],
            'jpeg appended zip' => ['jpegWithAppendedZip', self::PROHIBITED],
            'jpeg multi-picture' => ['jpegWithMpf', self::PROHIBITED],
            'jpeg truncated' => ['jpegTruncated', self::UNREADABLE],
            'png unknown chunk' => ['pngWithUnknownChunk', self::PROHIBITED],
            'png php in text' => ['pngWithPhpInText', self::PROHIBITED],
            'png data after IEND' => ['pngWithDataAfterIend', self::PROHIBITED],
            'png zip after IEND' => ['pngWithZipAfterIend', self::PROHIBITED],
            'png corrupt CRC' => ['pngWithCorruptCrc', self::UNREADABLE],
            'png zTXt bomb' => ['pngWithZtxtBomb', self::PROHIBITED],
            'apng' => ['apng', "Animated images aren't supported. Choose a still image."],
            'animated webp' => ['animatedWebp', "Animated images aren't supported. Choose a still image."],
            'webp RIFF size mismatch' => ['webpWithRiffSizeMismatch', self::PROHIBITED],
            'webp unknown chunk' => ['webpWithUnknownChunk', self::PROHIBITED],
        ];
    }

    #[DataProvider('rejectedImages')]
    public function test_rejected_images_store_nothing(string $fixture, string $message): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $files = $this->storedFiles();

        $this->uploadPhoto(CoachImageFixtures::$fixture())
            ->assertUnprocessable()
            ->assertJsonPath('errors', ['photo' => [$message]]);

        $this->assertSame([], $this->photosOf($user));
        $this->assertSame($files, $this->storedFiles());
    }

    public function test_the_request_shape_is_exactly_one_photo_file(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $jpeg = CoachImageFixtures::jpegBaseline();

        $this->uploadPhoto(null)->assertUnprocessable()->assertJsonPath('errors', ['photo' => [self::CHOOSE]]);
        $this->uploadPhoto(null, ['photo' => 'not-a-file'])->assertUnprocessable()->assertJsonPath('errors', ['photo' => [self::CHOOSE]]);
        $this->uploadPhoto(UploadedFile::fake()->createWithContent('photo.jpg', ''))->assertUnprocessable()
            ->assertJsonPath('errors', ['photo' => [self::CHOOSE]]);
        $this->uploadPhoto(null, ['photo' => [UploadedFile::fake()->createWithContent('a.jpg', $jpeg)]])->assertUnprocessable()
            ->assertJsonPath('errors', ['photo' => [self::CHOOSE]]);

        $this->uploadPhoto($jpeg, ['user_id' => 1])->assertUnprocessable()
            ->assertJsonPath('errors', ['user_id' => ["This field can't be changed here."]]);
        $this->uploadPhoto($jpeg, ['avatar' => UploadedFile::fake()->createWithContent('b.jpg', $jpeg)])->assertUnprocessable()
            ->assertJsonPath('errors', ['avatar' => ["This field can't be changed here."]]);
        $this->uploadPhoto($jpeg, field: 'image')->assertUnprocessable()
            ->assertJsonPath('errors.photo', [self::CHOOSE])
            ->assertJsonPath('errors.image', ["This field can't be changed here."]);

        $this->assertSame([], $this->photosOf($user));
    }

    public function test_an_oversized_request_body_is_refused_with_413(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);

        $response = $this->withServerVariables(['CONTENT_LENGTH' => (string) (8 * 1024 ** 3)])
            ->uploadPhoto(CoachImageFixtures::jpegBaseline());

        $response->assertStatus(413)->assertExactJson(['message' => 'Content Too Large']);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame([], $this->photosOf($user));
    }

    public function test_a_failed_write_returns_the_generic_500_and_keeps_no_usable_photo(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $previous = $this->uploadStagedPhoto($user);

        // A root that is not the fixed testing root: directory validation refuses before any write.
        $this->app->instance(CoachPhotoDirectory::class, CoachPhotoDirectory::forTest(storage_path('framework/testing/disks/not-the-coach-root')));

        $this->uploadPhoto(CoachImageFixtures::jpegBaseline())
            ->assertStatus(500)->assertExactJson(['message' => 'Something went wrong. Please try again.']);

        $this->assertDirectoryDoesNotExist(storage_path('framework/testing/disks/not-the-coach-root'));
        $this->assertSame(0, CoachPhoto::query()->where('user_id', $user->id)->where('state', 'pending')->count());
        $this->assertPhotoState($previous, CoachPhotoState::Staged);
    }

    // ─── Capability ──────────────────────────────────────────────────────────

    public function test_states_without_photo_management_are_refused_before_validation(): void
    {
        foreach ([CoachState::None, CoachState::Deactivated, CoachState::Suspended, CoachState::Ineligible] as $state) {
            $this->jar = [];
            $user = $this->signedInCoach($state);

            $this->uploadPhoto(CoachImageFixtures::jpegBaseline())->assertForbidden()->assertExactJson(self::DENIED);
            // The capability is checked before validation (contracts §0.3): an invalid upload gets the same 403.
            $this->uploadPhoto(CoachImageFixtures::gif())->assertForbidden()->assertExactJson(self::DENIED);

            $this->assertSame([], $this->photosOf($user), $state->value);
        }
    }

    // ─── Discard a staged upload (§5.3) ──────────────────────────────────────

    public function test_discarding_an_own_staged_photo(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $photo = $this->photo($this->uploadPhoto(CoachImageFixtures::jpegBaseline())->assertCreated()->json('data.photo.id'));

        $this->api('POST', "/api/v1/coach/photos/{$photo->public_id}/discard", [])
            ->assertOk()->assertExactJson(['message' => 'Photo removed.']);

        $this->assertPhotoRetired($photo);
        $this->assertFileDoesNotExist($this->photoFile($photo));
        $this->assertSame(0, CoachPhoto::query()->where('user_id', $user->id)->whereIn('state', ['staged', 'attached'])->count());

        // A repeat finds nothing.
        $this->api('POST', "/api/v1/coach/photos/{$photo->public_id}/discard", [])
            ->assertNotFound()->assertExactJson(['message' => 'Photo not found.']);
    }

    public function test_an_attached_photo_cannot_be_discarded_here(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $photo = $this->uploadStagedPhoto($user);
        $this->api('PATCH', '/api/v1/coach/onboarding-draft', $this->draftTokens($user, ['step' => 1, 'photo_id' => $photo->public_id]))->assertOk();

        $this->api('POST', "/api/v1/coach/photos/{$photo->public_id}/discard", [])
            ->assertConflict()->assertExactJson(['message' => "This photo can't be used. Upload it again."]);

        $this->assertPhotoState($photo, CoachPhotoState::Attached);
        $this->assertFileExists($this->photoFile($photo));
    }

    public function test_discard_rejects_body_keys_and_unavailable_states(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $photo = $this->uploadStagedPhoto($user);

        $this->api('POST', "/api/v1/coach/photos/{$photo->public_id}/discard", ['user_id' => 1])->assertUnprocessable()
            ->assertJsonPath('errors', ['user_id' => ["This field can't be changed here."]]);
        $this->assertPhotoState($photo, CoachPhotoState::Staged);

        $this->jar = [];
        $deactivated = $this->signedInCoach(CoachState::Deactivated);
        $staged = $this->makePhoto($deactivated);
        $this->api('POST', "/api/v1/coach/photos/{$staged->public_id}/discard", [])->assertForbidden()->assertExactJson(self::DENIED);
        $this->assertPhotoState($staged, CoachPhotoState::Staged);
    }
}
