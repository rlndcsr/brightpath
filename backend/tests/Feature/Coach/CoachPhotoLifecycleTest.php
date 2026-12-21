<?php

namespace Tests\Feature\Coach;

use App\Coach\Photos\CoachPhotoDirectory;
use App\Coach\Photos\CoachPhotoStore;
use App\Enums\CoachPhotoState;
use App\Enums\CoachState;
use App\Models\CoachPhoto;
use App\Models\CoachProfile;
use App\Models\User;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\Support\CoachImageFixtures;
use Tests\Support\PhotoDirectoryFixtures;
use Tests\TestCase;

/**
 * The profile photo path over HTTP (contracts §4.2, §5; TR-009 profile path, SC-008; FR-053 to FR-063, FR-109 case 7;
 * quickstart §4 lifecycle table): upload under ManageProfilePhoto, attach on profile save, replace, remove, failed
 * replacement, superseded and retired photo IDs, capability lost before finalize, GPS removal, and no orphan file or
 * referenced-file deletion in any case. Files are checked on disk in the testing-kind photo root, which each test
 * empties (keeping its marker) before and after.
 */
class CoachPhotoLifecycleTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, PhotoDirectoryFixtures, RefreshDatabase;

    private const PROFILE = '/api/v1/coach/profile';

    private const UNUSABLE = ['message' => "This photo can't be used. Upload it again."];

    private const DENIED = ['message' => "This isn't available for your Coach profile right now."];

    private CoachPhotoDirectory $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->wipeDisk();
        $this->directory = CoachPhotoDirectory::forEnvironment();
        $this->directory->assertSafe();
    }

    protected function tearDown(): void
    {
        $this->wipeDisk();
        parent::tearDown();
    }

    private function wipeDisk(): void
    {
        $this->emptyPhotoRootKeepingMarker(storage_path('framework/testing/disks/coach_photos'));
    }

    private function profileOf(User $user): CoachProfile
    {
        return CoachProfile::query()->where('user_id', $user->id)->firstOrFail();
    }

    /** Upload a fictional JPEG through the API and return its row. */
    private function upload(?string $bytes = null): CoachPhoto
    {
        $id = $this->uploadPhoto($bytes ?? CoachImageFixtures::jpegBaseline())->assertCreated()->json('data.photo.id');

        return CoachPhoto::query()->where('public_id', $id)->firstOrFail();
    }

    /** Save the profile with the given photo_id (or null) and any extra fields. */
    private function save(User $user, array $body)
    {
        return $this->api('PATCH', self::PROFILE, array_merge(['revision' => $this->profileOf($user)->revision], $body));
    }

    /** Upload and attach a photo through the API. */
    private function attachNewPhoto(User $user): CoachPhoto
    {
        $photo = $this->upload();
        $this->save($user, ['photo_id' => $photo->public_id])->assertOk();

        return $photo;
    }

    private function storedFileExists(CoachPhoto $photo): bool
    {
        return is_file($this->photoFile($photo));
    }

    private function assertPurged(CoachPhoto $photo, string $label = ''): void
    {
        $this->assertNull(CoachPhoto::query()->whereKey($photo->getKey())->first(), "{$label} row removed");
        $this->assertFalse($this->storedFileExists($photo), "{$label} file removed");
    }

    /**
     * No orphan file (every file in the root has a photo row), every staged or attached photo and every referenced
     * photo still has its file (a referenced file is never deleted).
     */
    private function assertNoOrphansAndNoMissingFiles(): void
    {
        $paths = CoachPhoto::query()->pluck('path')->all();
        $this->assertSame([], array_values(array_diff($this->directory->listMatchingFiles(), $paths)), 'No orphan file.');

        foreach (CoachPhoto::query()->whereIn('state', [CoachPhotoState::Staged->value, CoachPhotoState::Attached->value])->get() as $photo) {
            $this->assertTrue($this->storedFileExists($photo), "{$photo->state->value} photo keeps its file");
        }

        foreach (CoachProfile::query()->whereNotNull('photo_id')->get() as $profile) {
            $this->assertTrue($this->storedFileExists($profile->photo), 'A referenced file is never deleted.');
        }
    }

    // ─── Upload and attach ───────────────────────────────────────────────────

    /**
     * @return array<string, array{CoachState}>
     */
    public static function editableStates(): array
    {
        return ['active' => [CoachState::Active], 'paused' => [CoachState::Paused]];
    }

    #[DataProvider('editableStates')]
    public function test_an_upload_is_staged_and_attached_to_nothing_until_the_profile_is_saved(CoachState $state): void
    {
        $user = $this->signedInCoach($state);

        $response = $this->uploadPhoto(CoachImageFixtures::jpegBaseline())->assertCreated();
        $response->assertExactJson(['data' => ['photo' => ['id' => $response->json('data.photo.id'), 'width' => 640, 'height' => 640]]]);
        $photo = CoachPhoto::query()->where('public_id', $response->json('data.photo.id'))->firstOrFail();

        $this->assertSame(CoachPhotoState::Staged, $photo->state);
        $this->assertNull($this->profileOf($user)->photo_id);
        $this->api('GET', self::PROFILE)->assertOk()->assertJsonPath('data.profile.photo', null);
        $this->api('GET', "/api/v1/coach/photos/{$photo->public_id}")->assertOk();
        $this->assertNoOrphansAndNoMissingFiles();
    }

    public function test_saving_attaches_the_staged_photo_and_the_profile_shows_it(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $photo = $this->upload();

        $this->save($user, ['photo_id' => $photo->public_id, 'fields' => ['headline' => 'Now with a photo']])->assertOk()
            ->assertJsonPath('data.profile.photo', ['id' => $photo->public_id, 'width' => 640, 'height' => 640])
            ->assertJsonPath('data.profile.headline', 'Now with a photo');

        $this->assertPhotoState($photo, CoachPhotoState::Attached);
        $this->assertSame($photo->id, $this->profileOf($user)->photo_id);
        $this->api('GET', "/api/v1/coach/photos/{$photo->public_id}")->assertOk();
        $this->assertNoOrphansAndNoMissingFiles();
    }

    public function test_a_gps_jpeg_is_stored_without_location_and_only_the_owner_reads_it(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $photo = $this->upload(CoachImageFixtures::jpegWithGpsAndOrientation6(480, 640));
        $this->save($user, ['photo_id' => $photo->public_id])->assertOk();

        $stored = (string) file_get_contents($this->photoFile($photo));
        $this->assertStringNotContainsString('Exif', $stored);
        $this->assertStringNotContainsString('GPS', $stored);

        $bytes = $this->api('GET', "/api/v1/coach/photos/{$photo->public_id}")->assertOk()->getContent();
        $this->assertSame($stored, $bytes);

        $this->jar = [];
        $this->signedInCoach(CoachState::Active);
        $this->api('GET', "/api/v1/coach/photos/{$photo->public_id}")->assertNotFound();
    }

    // ─── Replace and remove ──────────────────────────────────────────────────

    public function test_replacing_discards_and_purges_the_old_photo_after_the_save_commits(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $old = $this->attachNewPhoto($user);
        $new = $this->upload();
        $this->assertTrue($this->storedFileExists($old));

        $this->save($user, ['photo_id' => $new->public_id])->assertOk()
            ->assertJsonPath('data.profile.photo.id', $new->public_id);

        $this->assertPurged($old, 'old photo');
        $this->assertPhotoState($new, CoachPhotoState::Attached);
        $this->assertSame($new->id, $this->profileOf($user)->photo_id);
        $this->api('GET', "/api/v1/coach/photos/{$old->public_id}")->assertNotFound();
        $this->assertNoOrphansAndNoMissingFiles();
    }

    public function test_removing_the_photo_discards_and_purges_it(): void
    {
        $user = $this->signedInCoach(CoachState::Paused);
        $photo = $this->attachNewPhoto($user);

        $this->save($user, ['photo_id' => null])->assertOk()->assertJsonPath('data.profile.photo', null);

        $this->assertPurged($photo);
        $this->assertNull($this->profileOf($user)->photo_id);
        $this->assertNoOrphansAndNoMissingFiles();
    }

    public function test_a_save_without_photo_id_keeps_the_attached_photo(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $photo = $this->attachNewPhoto($user);

        $this->save($user, ['fields' => ['headline' => 'Content only change']])->assertOk()
            ->assertJsonPath('data.profile.photo.id', $photo->public_id);

        $this->assertPhotoState($photo, CoachPhotoState::Attached);
        $this->assertNoOrphansAndNoMissingFiles();
    }

    public function test_a_save_retires_every_other_staged_photo_and_purges_it(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $leftover = $this->makePhotoWithFile($user, CoachPhotoState::Staged);
        $staged = $this->upload();
        $this->assertPurged($leftover, 'superseded by the upload');
        $second = $this->makePhotoWithFile($user, CoachPhotoState::Staged);

        // A content-only save retires the staged photos too.
        $this->save($user, ['fields' => ['headline' => 'Content only change']])->assertOk();

        $this->assertPurged($staged, 'staged');
        $this->assertPurged($second, 'second staged');
        $this->assertNull($this->profileOf($user)->photo_id);
        $this->assertNoOrphansAndNoMissingFiles();
    }

    public function test_attaching_one_photo_retires_the_other_staged_photo(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $chosen = $this->upload();
        $other = $this->makePhotoWithFile($user, CoachPhotoState::Staged);

        $this->save($user, ['photo_id' => $chosen->public_id])->assertOk();

        $this->assertPhotoState($chosen, CoachPhotoState::Attached);
        $this->assertPurged($other, 'other staged');
        $this->assertNoOrphansAndNoMissingFiles();
    }

    // ─── Failed replacement ──────────────────────────────────────────────────

    public function test_a_failed_replacement_keeps_the_old_photo_attached_and_the_new_one_staged(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $old = $this->attachNewPhoto($user);
        $new = $this->upload();
        $before = $this->profileOf($user)->getAttributes();

        // 422: an invalid field in the same save.
        $this->save($user, ['photo_id' => $new->public_id, 'fields' => ['headline' => 'Abcd']])->assertUnprocessable();
        // 409: a stale revision.
        $this->api('PATCH', self::PROFILE, ['revision' => 99, 'photo_id' => $new->public_id])->assertConflict();
        // 422: a protected key.
        $this->save($user, ['photo_id' => $new->public_id, 'status' => 'active'])->assertUnprocessable();

        $this->assertPhotoState($old, CoachPhotoState::Attached);
        $this->assertPhotoState($new, CoachPhotoState::Staged);
        $this->assertSame($before, $this->profileOf($user)->getAttributes());
        $this->assertTrue($this->storedFileExists($old));
        $this->assertTrue($this->storedFileExists($new));
        $this->assertNoOrphansAndNoMissingFiles();

        // The same staged photo can still be saved afterwards.
        $this->save($user, ['photo_id' => $new->public_id])->assertOk();
        $this->assertPurged($old, 'old photo');
    }

    public function test_a_failed_removal_keeps_the_photo(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $photo = $this->attachNewPhoto($user);

        $this->save($user, ['photo_id' => null, 'fields' => ['skills' => []]])->assertUnprocessable();

        $this->assertPhotoState($photo, CoachPhotoState::Attached);
        $this->assertSame($photo->id, $this->profileOf($user)->photo_id);
        $this->assertNoOrphansAndNoMissingFiles();
    }

    // ─── Superseded, retired and foreign IDs ─────────────────────────────────

    public function test_a_superseded_or_retired_photo_id_gets_409_and_nothing_is_saved(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $attached = $this->attachNewPhoto($user);
        $older = $this->upload();
        $newer = $this->upload();
        $this->assertPurged($older, 'superseded');
        $before = $this->profileOf($user)->getAttributes();

        foreach ([$older->public_id, $attached->public_id] as $id) {
            $this->save($user, ['photo_id' => $id, 'fields' => ['headline' => 'Must not be saved']])
                ->assertConflict()->assertExactJson(self::UNUSABLE);
        }

        $this->assertSame($before, $this->profileOf($user)->getAttributes());
        $this->assertPhotoState($attached, CoachPhotoState::Attached);
        $this->assertPhotoState($newer, CoachPhotoState::Staged);
        $this->assertNoOrphansAndNoMissingFiles();
    }

    public function test_pending_discarded_malformed_and_foreign_photo_ids_get_409_and_nothing_is_saved(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $pending = $this->makePhoto($user, CoachPhotoState::Pending);
        $discarded = $this->makePhoto($user, CoachPhotoState::Discarded);
        $other = $this->makeCoach(CoachState::Draft);
        $foreign = $this->uploadStagedPhoto($other);
        $before = $this->profileOf($user)->getAttributes();

        foreach ([$pending->public_id, $discarded->public_id, $foreign->public_id, 'not-a-photo', '01JF8Y3K2M7Q9T4V6W8X0Z1A2B'] as $id) {
            $this->save($user, ['photo_id' => $id, 'fields' => ['headline' => 'Must not be saved']])
                ->assertConflict()->assertExactJson(self::UNUSABLE);
        }

        $this->assertSame($before, $this->profileOf($user)->getAttributes());
        $this->assertPhotoState($foreign, CoachPhotoState::Staged);
        $this->assertTrue($this->storedFileExists($foreign));
    }

    // ─── Capability lost ─────────────────────────────────────────────────────

    /**
     * @return array<string, array{string}>
     */
    public static function lostStates(): array
    {
        return ['deactivated' => [CoachState::Deactivated->value], 'suspended' => [CoachState::Suspended->value], 'ineligible' => [CoachState::Ineligible->value]];
    }

    #[DataProvider('lostStates')]
    public function test_upload_discard_and_save_with_a_photo_are_denied_without_changing_photos(string $state): void
    {
        $user = $this->signedInCoach(CoachState::from($state));
        $staged = $this->makePhotoWithFile($user, CoachPhotoState::Staged);
        $attached = $this->makePhotoWithFile($user, CoachPhotoState::Attached);
        CoachProfile::query()->where('user_id', $user->id)->update(['photo_id' => $attached->id]);
        $before = $this->profileOf($user)->getAttributes();

        $this->uploadPhoto(CoachImageFixtures::jpegBaseline())->assertForbidden()->assertExactJson(self::DENIED);
        $this->api('POST', "/api/v1/coach/photos/{$staged->public_id}/discard", [])->assertForbidden()->assertExactJson(self::DENIED);
        $this->api('PATCH', self::PROFILE, ['revision' => 1, 'photo_id' => $staged->public_id])->assertForbidden()->assertExactJson(self::DENIED);
        $this->api('PATCH', self::PROFILE, ['revision' => 1, 'photo_id' => null])->assertForbidden()->assertExactJson(self::DENIED);

        $this->assertPhotoState($staged, CoachPhotoState::Staged);
        $this->assertPhotoState($attached, CoachPhotoState::Attached);
        $this->assertSame($before, $this->profileOf($user)->getAttributes());
        $this->assertNoOrphansAndNoMissingFiles();
    }

    /**
     * @return array<string, array{\Closure(User): void}>
     */
    public static function capabilityLosses(): array
    {
        return [
            'coach restricted' => [fn (User $user) => DB::table('coach_profiles')->where('user_id', $user->id)->update(['restricted_at' => now()])],
            'eligibility lost' => [fn (User $user) => DB::table('users')->where('id', $user->id)->update(['email' => 'coach-not-designated@example.com'])],
        ];
    }

    #[DataProvider('capabilityLosses')]
    public function test_capability_lost_before_finalize_gets_403_and_previous_photos_are_unchanged(\Closure $loss): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $attached = $this->attachNewPhoto($user);
        $staged = $this->upload();

        $applied = false;
        Event::listen(TransactionCommitted::class, function () use ($user, $loss, &$applied): void {
            // The first commit that leaves a pending reservation is the reserve step; the file is not written yet.
            if ($applied || ! CoachPhoto::query()->where('user_id', $user->id)->where('state', CoachPhotoState::Pending->value)->exists()) {
                return;
            }
            $applied = true;
            $loss($user);
        });

        $this->uploadPhoto(CoachImageFixtures::jpegBaseline())->assertForbidden()->assertExactJson(self::DENIED);

        $this->assertTrue($applied, 'The capability loss was applied between reservation and finalize.');
        $this->assertPhotoState($attached, CoachPhotoState::Attached);
        $this->assertPhotoState($staged, CoachPhotoState::Staged);
        $this->assertSame($attached->id, $this->profileOf($user)->photo_id);
        $this->assertSame(0, CoachPhoto::query()->where('state', CoachPhotoState::Pending->value)->count());
        $this->assertSame(2, CoachPhoto::query()->count(), 'The reservation was discarded and purged.');
        $this->assertNoOrphansAndNoMissingFiles();
    }

    public function test_a_restriction_committed_before_a_save_with_a_photo_gets_403_and_changes_nothing(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $attached = $this->attachNewPhoto($user);
        $new = $this->upload();

        CoachProfile::query()->where('user_id', $user->id)->update(['restricted_at' => now()]);
        $before = $this->profileOf($user)->getAttributes();

        $this->api('PATCH', self::PROFILE, ['revision' => 2, 'photo_id' => $new->public_id])->assertForbidden()->assertExactJson(self::DENIED);

        $this->assertSame($before, $this->profileOf($user)->getAttributes());
        $this->assertPhotoState($attached, CoachPhotoState::Attached);
        $this->assertPhotoState($new, CoachPhotoState::Staged);
        $this->assertNoOrphansAndNoMissingFiles();
    }

    // ─── Discard ─────────────────────────────────────────────────────────────

    public function test_discarding_a_staged_photo_purges_it_and_an_attached_photo_cannot_be_discarded(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $attached = $this->attachNewPhoto($user);
        $staged = $this->upload();

        $this->api('POST', "/api/v1/coach/photos/{$attached->public_id}/discard", [])->assertConflict()->assertExactJson(self::UNUSABLE);
        $this->assertPhotoState($attached, CoachPhotoState::Attached);

        $this->api('POST', "/api/v1/coach/photos/{$staged->public_id}/discard", [])->assertOk()->assertExactJson(['message' => 'Photo removed.']);
        $this->assertPurged($staged, 'discarded');

        // Repeating is a 404 (the staged photo no longer exists), and the attached photo is untouched.
        $this->api('POST', "/api/v1/coach/photos/{$staged->public_id}/discard", [])->assertNotFound();
        $this->assertPhotoState($attached, CoachPhotoState::Attached);
        $this->assertNoOrphansAndNoMissingFiles();
    }

    public function test_the_profile_keeps_its_photo_after_a_discarded_replacement_upload(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $attached = $this->attachNewPhoto($user);
        $new = $this->upload();

        $this->api('POST', "/api/v1/coach/photos/{$new->public_id}/discard", [])->assertOk();

        $this->api('GET', self::PROFILE)->assertOk()->assertJsonPath('data.profile.photo.id', $attached->public_id);
        $this->assertPurged($new);
        $this->assertNoOrphansAndNoMissingFiles();
    }

    // ─── Failed storage ──────────────────────────────────────────────────────

    public function test_a_failed_storage_write_leaves_no_orphan_and_keeps_the_previous_photos(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $attached = $this->attachNewPhoto($user);
        $staged = $this->upload();

        $unwritable = CoachPhotoDirectory::forTest(storage_path('framework/testing/disks/coach_photos_unwritable/deeply/nested/nonexistent'));
        $this->app->instance(CoachPhotoDirectory::class, $unwritable);
        $this->app->forgetInstance(CoachPhotoStore::class);

        $this->uploadPhoto(CoachImageFixtures::jpegBaseline())->assertStatus(500)
            ->assertExactJson(['message' => 'Something went wrong. Please try again.']);

        $this->assertSame(0, CoachPhoto::query()->where('state', CoachPhotoState::Pending->value)->count());
        $this->assertSame(2, CoachPhoto::query()->whereNot('state', CoachPhotoState::Discarded->value)->count());
        $this->assertPhotoState($attached, CoachPhotoState::Attached);
        $this->assertPhotoState($staged, CoachPhotoState::Staged);

        $this->app->instance(CoachPhotoDirectory::class, $this->directory);
        $this->app->forgetInstance(CoachPhotoStore::class);
        $this->assertNoOrphansAndNoMissingFiles();
        $this->assertFileDoesNotExist(storage_path('framework/testing/disks/coach_photos_unwritable'));
    }

    // ─── Dashboard summary follows the saved photo ───────────────────────────

    public function test_the_photo_component_follows_the_saved_photo(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $photo = $this->attachNewPhoto($user);

        $this->api('GET', '/api/v1/coach/dashboard')->assertOk()
            ->assertJsonPath('data.summary.photo.id', $photo->public_id);

        $this->save($user, ['photo_id' => null])->assertOk();
        $this->api('GET', '/api/v1/coach/dashboard')->assertOk()->assertJsonPath('data.summary.photo', null);
    }
}
