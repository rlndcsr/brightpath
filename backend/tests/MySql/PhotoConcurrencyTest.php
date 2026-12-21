<?php

namespace Tests\MySql;

use App\Coach\Photos\CoachPhotoDirectory;
use App\Enums\CoachPhotoState;
use App\Enums\CoachState;
use App\Models\CoachPhoto;
use App\Models\CoachProfile;
use Tests\Concerns\InteractsWithCoach;
use Tests\MySql\Support\ConcurrencyAssertions;

/**
 * Photo worker scenarios (quickstart §3; T044; research R10, M-4, FR-109).
 *
 * Files live only in the MySQL suite's own root (kind testing-mysql); the SQLite suite's root is never touched.
 * Invariant checked everywhere: a profile never references a missing row or a missing file.
 */
class PhotoConcurrencyTest extends MySqlTestCase
{
    use ConcurrencyAssertions, InteractsWithCoach;

    /** @var list<string> Generated files created by workers in this test, removed afterwards. */
    private array $workerFiles = [];

    protected function tearDown(): void
    {
        // Remove only files tracked by this test's rows or created during it; never anything else in the root.
        if (isset($this->app)) {
            $dir = $this->app->make(CoachPhotoDirectory::class);
            foreach (array_unique(array_merge($this->workerFiles, CoachPhoto::query()->pluck('path')->all())) as $name) {
                if (CoachPhotoDirectory::isValidFilename($name)) {
                    $path = $dir->path($name);
                    if (is_file($path) && ! CoachPhotoDirectory::isLinkOrReparsePoint($path)) {
                        @unlink($path);
                    }
                }
            }
        }
        parent::tearDown();
    }

    private function filesBefore(): array
    {
        return $this->photoDirectory()->listMatchingFiles();
    }

    private function trackNewFiles(array $before): void
    {
        $this->workerFiles = array_values(array_diff($this->photoDirectory()->listMatchingFiles(), $before));
    }

    private function assertProfileReferenceIntact(CoachProfile $profile): void
    {
        $profile = $profile->fresh();
        if ($profile->photo_id === null) {
            return;
        }
        $photo = CoachPhoto::query()->find($profile->photo_id);
        $this->assertNotNull($photo, 'The profile never references a deleted row.');
        $this->assertSame(CoachPhotoState::Attached, $photo->state);
        $this->assertFileExists($this->photoDirectory()->path($photo->path), 'The profile never references a deleted file.');
    }

    public function test_two_profile_saves_attaching_different_staged_photos(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $profile = CoachProfile::query()->where('user_id', $user->id)->sole();
        $x = $this->photoWithFile($user->id, CoachPhotoState::Staged);
        $y = $this->photoWithFile($user->id, CoachPhotoState::Staged);
        $dir = $this->photoDirectory();

        $run = $this->contend(['lock' => 'account', 'id' => $user->id], [
            ['action' => 'update-profile', 'params' => ['user_id' => $user->id, 'email' => $user->email, 'revision' => $profile->revision,
                'photo_id' => $x->public_id]],
            ['action' => 'update-profile', 'params' => ['user_id' => $user->id, 'email' => $user->email, 'revision' => $profile->revision,
                'photo_id' => $y->public_id]],
        ]);

        ['ok' => $ok, 'refused' => $refused] = $this->partition($run['contenders']);
        $this->assertCount(1, $ok);
        $this->assertCount(1, $refused);
        $this->assertAllRefusedWith(409, $refused);

        [$winner, $loser] = $ok[0]['worker'] === 1 ? [$x, $y] : [$y, $x];
        $this->assertSame($winner->id, $profile->fresh()->photo_id);
        $this->assertSame(CoachPhotoState::Attached, $winner->fresh()->state);
        $this->assertFileExists($dir->path($winner->path), 'No referenced file is deleted.');
        $this->assertNull($loser->fresh(), 'The other staged photo is retired by the winning save and purged.');
        $this->assertFileDoesNotExist($dir->path($loser->path));
        $this->assertProfileReferenceIntact($profile);
    }

    public function test_upload_finalize_against_a_newer_upload(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $before = $this->filesBefore();

        $run = $this->contend(['lock' => 'account', 'id' => $user->id], [
            ['action' => 'store-photo', 'params' => ['user_id' => $user->id, 'email' => $user->email]],
            ['action' => 'store-photo', 'params' => ['user_id' => $user->id, 'email' => $user->email]],
        ]);
        $this->trackNewFiles($before);

        ['ok' => $ok, 'refused' => $refused] = $this->partition($run['contenders']);
        $this->assertNotEmpty($ok, 'At least one upload must succeed; both failing is a failure.');
        $this->assertAllRefusedWith(409, $refused);

        $staged = CoachPhoto::query()->where('user_id', $user->id)->where('state', CoachPhotoState::Staged->value)->get();
        $this->assertCount(1, $staged, 'Exactly one staged photo.');
        $winnerIds = array_map(fn ($r) => $r['data']['public_id'], $ok);
        $this->assertContains($staged[0]->public_id, $winnerIds);
        // The newest successful upload is the staged one; every other photo of the account is discarded or purged.
        $others = CoachPhoto::query()->where('user_id', $user->id)->whereKeyNot($staged[0]->id)->get();
        foreach ($others as $other) {
            $this->assertSame(CoachPhotoState::Discarded, $other->state);
        }

        // Technical cleanup converges: only the staged photo's row and file remain.
        $this->artisan('coach:photos:prune')->assertExitCode(0);
        $this->assertSame([$staged[0]->id], CoachPhoto::query()->where('user_id', $user->id)->pluck('id')->all());
        $this->assertSame([$staged[0]->path], array_values(array_diff($this->photoDirectory()->listMatchingFiles(), $before)));
    }

    public function test_purge_against_an_attach_attempt_for_the_same_discarded_photo(): void
    {
        // The holder keeps the photo row lock. Both contenders take the locks in the account-first order (R4): the
        // purge (account, then that row) and the attach (account, profile, then that row). Whichever takes the
        // account lock first waits on the photo row, and the other waits on the account lock; both are server-confirmed
        // waiters before the release. Either order ends the same way: the purge deletes, the attach is refused.
        $user = $this->makeCoach(CoachState::Active);
        $profile = CoachProfile::query()->where('user_id', $user->id)->sole();
        $photo = $this->photoWithFile($user->id, CoachPhotoState::Discarded);
        $file = $this->photoDirectory()->path($photo->path);

        $run = $this->contend(['lock' => 'photo', 'id' => $photo->id], [
            ['action' => 'purge-photo', 'params' => ['photo_id' => $photo->id]],
            ['action' => 'update-profile', 'params' => ['user_id' => $user->id, 'email' => $user->email, 'revision' => $profile->revision,
                'photo_id' => $photo->public_id]],
        ]);

        [$purge, $attach] = $run['contenders'];
        $this->assertTrue($purge['data']['ok']);
        $this->assertFalse($attach['data']['ok'], 'A discarded photo is never attached.');
        $this->assertSame(409, $attach['data']['code']);
        $this->assertNull($photo->fresh(), 'Discarded and deleted.');
        $this->assertFileDoesNotExist($file);
        $this->assertNull($profile->fresh()->photo_id);
        $this->assertProfileReferenceIntact($profile);
    }

    public function test_purge_waits_for_the_owners_account_lock(): void
    {
        // Account-first purge (R4): while another transaction holds only the owner's account row, the purge cannot
        // proceed (server-confirmed waiter) and completes only after the release.
        $user = $this->makeCoach(CoachState::Active);
        $photo = $this->photoWithFile($user->id, CoachPhotoState::Discarded);
        $file = $this->photoDirectory()->path($photo->path);

        $run = $this->contend(['lock' => 'account', 'id' => $user->id],
            [['action' => 'purge-photo', 'params' => ['photo_id' => $photo->id]]]);

        $this->assertTrue($run['contenders'][0]['data']['ok']);
        $this->assertNull($photo->fresh());
        $this->assertFileDoesNotExist($file);
    }

    public function test_purge_and_attach_of_the_same_photo_serialize_on_the_account_lock(): void
    {
        // Both wait on the owner's account lock, then run one after the other in either order: never a deadlock, the
        // purge deletes the discarded photo and the attach is refused with 409.
        $user = $this->makeCoach(CoachState::Active);
        $profile = CoachProfile::query()->where('user_id', $user->id)->sole();
        $photo = $this->photoWithFile($user->id, CoachPhotoState::Discarded);
        $file = $this->photoDirectory()->path($photo->path);

        $run = $this->contend(['lock' => 'account', 'id' => $user->id], [
            ['action' => 'purge-photo', 'params' => ['photo_id' => $photo->id]],
            ['action' => 'update-profile', 'params' => ['user_id' => $user->id, 'email' => $user->email, 'revision' => $profile->revision,
                'photo_id' => $photo->public_id]],
        ]);

        [$purge, $attach] = $run['contenders'];
        $this->assertTrue($purge['data']['ok']);
        $this->assertFalse($attach['data']['ok'], 'A discarded photo is never attached.');
        $this->assertSame(409, $attach['data']['code']);
        $this->assertNull($photo->fresh());
        $this->assertFileDoesNotExist($file);
        $this->assertNull($profile->fresh()->photo_id);
        $this->assertSame($profile->revision, $profile->fresh()->revision, 'The refused attach changed nothing.');
        $this->assertProfileReferenceIntact($profile);
    }

    public function test_purge_wins_against_an_attach_attempt_for_the_same_staged_photo(): void
    {
        // A newer upload finalizes inside the held transaction and retires the staged photo; its purge runs after
        // commit and, like the attach already waiting, takes the account lock first (R4), so the two serialize.
        $user = $this->makeCoach(CoachState::Active);
        $profile = CoachProfile::query()->where('user_id', $user->id)->sole();
        $photo = $this->photoWithFile($user->id, CoachPhotoState::Staged);
        $file = $this->photoDirectory()->path($photo->path);
        $before = $this->filesBefore();

        $run = $this->contend(
            ['lock' => 'account', 'id' => $user->id, 'then' => [
                ['action' => 'store-photo', 'params' => ['user_id' => $user->id, 'email' => $user->email]],
            ]],
            [['action' => 'update-profile', 'params' => ['user_id' => $user->id, 'email' => $user->email, 'revision' => $profile->revision,
                'photo_id' => $photo->public_id]]],
        );
        $this->trackNewFiles($before);

        $attach = $run['contenders'][0];
        $this->assertFalse($attach['data']['ok']);
        $this->assertSame(409, $attach['data']['code']);
        $this->assertNull($photo->fresh(), 'The retired photo is purged.');
        $this->assertFileDoesNotExist($file);
        $this->assertNull($profile->fresh()->photo_id);
        $this->assertProfileReferenceIntact($profile);
    }

    public function test_attach_wins_against_a_newer_upload_for_the_same_staged_photo(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $profile = CoachProfile::query()->where('user_id', $user->id)->sole();
        $photo = $this->photoWithFile($user->id, CoachPhotoState::Staged);
        $file = $this->photoDirectory()->path($photo->path);
        $before = $this->filesBefore();

        $run = $this->contend(
            ['lock' => 'account', 'id' => $user->id, 'then' => [
                ['action' => 'update-profile', 'params' => ['user_id' => $user->id, 'email' => $user->email, 'revision' => $profile->revision,
                    'photo_id' => $photo->public_id]],
            ]],
            [['action' => 'store-photo', 'params' => ['user_id' => $user->id, 'email' => $user->email]]],
        );
        $this->trackNewFiles($before);

        $this->assertTrue($run['contenders'][0]['data']['ok'], 'The newer upload is staged.');
        $this->assertSame($photo->id, $profile->fresh()->photo_id);
        $this->assertSame(CoachPhotoState::Attached, $photo->fresh()->state, 'Attached and kept.');
        $this->assertFileExists($file);
        $this->assertSame(1, CoachPhoto::query()->where('user_id', $user->id)->where('state', CoachPhotoState::Staged->value)->count());
        $this->assertProfileReferenceIntact($profile);
    }

    public function test_attach_racing_a_newer_upload_never_leaves_a_reference_to_a_deleted_file(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $profile = CoachProfile::query()->where('user_id', $user->id)->sole();
        $photo = $this->photoWithFile($user->id, CoachPhotoState::Staged);
        $file = $this->photoDirectory()->path($photo->path);
        $before = $this->filesBefore();

        $run = $this->contend(['lock' => 'account', 'id' => $user->id], [
            ['action' => 'update-profile', 'params' => ['user_id' => $user->id, 'email' => $user->email, 'revision' => $profile->revision,
                'photo_id' => $photo->public_id]],
            ['action' => 'store-photo', 'params' => ['user_id' => $user->id, 'email' => $user->email]],
        ]);
        $this->trackNewFiles($before);

        [$attach] = $run['contenders'];
        if ($attach['data']['ok']) {
            $this->assertSame(CoachPhotoState::Attached, $photo->fresh()->state, 'Either attached and kept…');
            $this->assertFileExists($file);
        } else {
            $this->assertSame(409, $attach['data']['code']);
            $fresh = $photo->fresh();
            $this->assertTrue($fresh === null || $fresh->state === CoachPhotoState::Discarded, '…or discarded and deleted.');
            if ($fresh === null) {
                $this->assertFileDoesNotExist($file);
            }
        }
        $this->assertProfileReferenceIntact($profile);
    }
}
