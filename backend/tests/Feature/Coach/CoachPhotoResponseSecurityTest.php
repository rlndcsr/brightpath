<?php

namespace Tests\Feature\Coach;

use App\Enums\CoachPhotoState;
use App\Enums\CoachState;
use App\Models\CoachPhoto;
use App\Models\CoachProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\Support\CoachImageFixtures;
use Tests\TestCase;

/**
 * Owner-only photo retrieval and response safety (contracts §5.2; TR-029, TR-009; FR-057; SPR-004; research R9, R19).
 * The bytes are served only to their owner, with the server-chosen Content-Type, nosniff, a sandboxing CSP, a
 * same-site CORP and no-store. No response anywhere carries a storage path, file name or internal ID. Polyglots and
 * embedded content are rejected at upload, so they are never stored or served.
 */
class CoachPhotoResponseSecurityTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, RefreshDatabase;

    private function show(string $publicId): TestResponse
    {
        return $this->api('GET', "/api/v1/coach/photos/{$publicId}");
    }

    private function assertImageHeaders(TestResponse $response, string $mime, string $extension): void
    {
        $response->assertOk();
        $this->assertSame($mime, $response->headers->get('Content-Type'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('inline; filename="photo.'.$extension.'"', $response->headers->get('Content-Disposition'));
        $this->assertSame("default-src 'none'; sandbox", $response->headers->get('Content-Security-Policy'));
        $this->assertSame('same-site', $response->headers->get('Cross-Origin-Resource-Policy'));
        $this->assertSame('no-store, private', $response->headers->get('Cache-Control'));
        $this->assertSame('no-cache', $response->headers->get('Pragma'));
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function formats(): array
    {
        return [
            'jpeg' => ['jpegBaseline', 'image/jpeg', 'jpg'],
            'png' => ['pngAlpha', 'image/png', 'png'],
            'webp' => ['webpLossy', 'image/webp', 'webp'],
        ];
    }

    #[DataProvider('formats')]
    public function test_the_owner_receives_the_stored_bytes_with_safe_headers(string $fixture, string $mime, string $extension): void
    {
        $this->signedInCoach(CoachState::Draft);
        $id = $this->uploadPhoto(CoachImageFixtures::$fixture())->assertCreated()->json('data.photo.id');
        $photo = CoachPhoto::query()->where('public_id', $id)->firstOrFail();

        $response = $this->show($id);

        $this->assertImageHeaders($response, $mime, $extension);
        $this->assertSame(file_get_contents($this->photoFile($photo)), $response->getContent());
        $this->assertNull($response->headers->get('Last-Modified'));
        $this->assertNull($response->headers->get('ETag'));
    }

    public function test_the_draft_photo_and_profile_photos_in_every_profile_state_are_retrievable(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $photo = $this->uploadStagedPhoto($user);
        $this->api('PATCH', '/api/v1/coach/onboarding-draft', $this->draftTokens($user, ['step' => 1, 'photo_id' => $photo->public_id]))->assertOk();
        $this->assertImageHeaders($this->show($photo->public_id), 'image/jpeg', 'jpg');

        // FR-057: Paused, Deactivated, Suspended and ineligible Coaches can still see their own profile photo.
        $changes = [
            'active' => fn (User $coach) => null,
            'paused' => fn (User $coach) => CoachProfile::query()->where('user_id', $coach->id)->update(['participation_status' => 'paused']),
            'deactivated' => fn (User $coach) => CoachProfile::query()->where('user_id', $coach->id)->update(['participation_status' => 'deactivated']),
            'suspended' => fn (User $coach) => CoachProfile::query()->where('user_id', $coach->id)->update(['restricted_at' => now()]),
            'ineligible' => fn (User $coach) => $this->removeFromCoachAllowlist($coach),
        ];

        foreach ($changes as $state => $change) {
            $this->jar = [];
            $coach = $this->signedInCoach(CoachState::Active);
            $attached = $this->uploadStagedPhoto($coach);
            $attached->state = CoachPhotoState::Attached;
            $attached->save();
            CoachProfile::query()->where('user_id', $coach->id)->update(['photo_id' => $attached->id]);
            $change($coach);

            $this->api('GET', '/api/v1/coach')->assertOk()->assertJsonPath('data.state', $state);
            $this->assertImageHeaders($this->show($attached->public_id), 'image/jpeg', 'jpg');
        }
    }

    public function test_a_staged_upload_is_retrievable_by_its_owner(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $photo = $this->uploadStagedPhoto($user);

        $this->assertImageHeaders($this->show($photo->public_id), 'image/jpeg', 'jpg');
    }

    public function test_another_users_photo_is_never_served(): void
    {
        $owner = $this->signedInCoach(CoachState::Draft);
        $photo = $this->uploadStagedPhoto($owner);
        $this->show($photo->public_id)->assertOk();

        $this->jar = [];
        $this->signedInCoach(CoachState::Active);

        $this->show($photo->public_id)->assertNotFound()->assertExactJson(['message' => 'Photo not found.']);
        $this->api('POST', "/api/v1/coach/photos/{$photo->public_id}/discard", [])->assertNotFound()->assertExactJson(['message' => 'Photo not found.']);
        $this->assertPhotoState($photo, CoachPhotoState::Staged);
    }

    public function test_no_response_reveals_a_storage_path_file_name_or_internal_id(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $upload = $this->uploadPhoto(CoachImageFixtures::jpegBaseline())->assertCreated();
        $photo = CoachPhoto::query()->where('public_id', $upload->json('data.photo.id'))->firstOrFail();
        $draft = $this->api('PATCH', '/api/v1/coach/onboarding-draft', $this->draftTokens($user, ['step' => 1, 'photo_id' => $photo->public_id]))->assertOk();
        $shown = $this->show($photo->public_id);

        foreach ([$upload, $draft] as $response) {
            $body = $response->getContent();
            foreach (['storage', 'coach_photos', 'coach-photos', $photo->path, '"path"', '"user_id"', '"size_bytes"', '"mime"', '"state"', '"url"', '"photo_id"'] as $needle) {
                $this->assertStringNotContainsString($needle, $body, $needle);
            }
            $this->assertStringNotContainsString('"id":'.$photo->id.',', $body);
        }

        foreach ($shown->headers->all() as $name => $values) {
            foreach ($values as $value) {
                $this->assertStringNotContainsString($photo->public_id, (string) $value, $name);
                $this->assertStringNotContainsString('storage', (string) $value, $name);
            }
        }
    }

    public function test_a_served_image_never_carries_the_uploaded_metadata(): void
    {
        $this->signedInCoach(CoachState::Draft);
        $id = $this->uploadPhoto(CoachImageFixtures::jpegWithGpsAndOrientation6())->assertCreated()->json('data.photo.id');

        $bytes = $this->show($id)->assertOk()->getContent();

        $this->assertStringNotContainsString('Exif', $bytes);
        $this->assertStringNotContainsString('GPS', $bytes);
    }

    /**
     * @return array<string, array{\Closure(): string}>
     */
    public static function polyglots(): array
    {
        $inScan = function (string $payload): string {
            $jpeg = CoachImageFixtures::jpegBaseline();
            $sos = strpos($jpeg, "\xFF\xDA");
            $length = (ord($jpeg[$sos + 2]) << 8) | ord($jpeg[$sos + 3]);
            $start = $sos + 2 + $length + 16;

            return substr($jpeg, 0, $start).$payload.substr($jpeg, $start);
        };

        return [
            'script inside the JPEG scan data' => [fn () => $inScan('<script>alert(1)</script>')],
            'php opener inside the JPEG scan data' => [fn () => $inScan('<?php echo 1; ?>')],
            'short php opener inside the JPEG scan data' => [fn () => $inScan('<?= 1 ?>')],
            'html after the JPEG end' => [fn () => CoachImageFixtures::jpegWithAppendedHtml()],
            'zip after the PNG end' => [fn () => CoachImageFixtures::pngWithZipAfterIend()],
            'php in PNG text' => [fn () => CoachImageFixtures::pngWithPhpInText()],
            'script in JPEG comment' => [fn () => CoachImageFixtures::jpegWithScriptInCom()],
        ];
    }

    #[DataProvider('polyglots')]
    public function test_polyglots_and_embedded_content_are_rejected_and_never_stored(\Closure $bytes): void
    {
        $user = $this->signedInCoach(CoachState::Draft);

        $this->uploadPhoto($bytes())->assertUnprocessable()
            ->assertJsonPath('errors', ['photo' => ["This image contains content that isn't allowed. Choose a standard still image."]]);

        $this->assertSame(0, CoachPhoto::query()->where('user_id', $user->id)->count());
    }
}
