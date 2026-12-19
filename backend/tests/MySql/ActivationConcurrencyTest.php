<?php

namespace Tests\MySql;

use App\Enums\CoachPhotoState;
use App\Enums\CoachStatusEvent as StatusEventType;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachPhoto;
use App\Models\CoachProfile;
use App\Models\CoachStatusEvent;
use Tests\Concerns\InteractsWithCoach;
use Tests\MySql\Support\ConcurrencyAssertions;

/**
 * Activation worker scenarios (quickstart §3; T044; FR-038 to FR-042, FR-109).
 *
 * Every scenario runs independent worker processes behind a holder that keeps the account lock until MySQL reports
 * every contender waiting on it (ConcurrencyAssertions::contend()).
 */
class ActivationConcurrencyTest extends MySqlTestCase
{
    use ConcurrencyAssertions, InteractsWithCoach;

    public function test_ten_concurrent_activations_of_one_draft(): void
    {
        $user = $this->makeCompleteDraft();
        $draft = CoachOnboardingDraft::query()->where('user_id', $user->id)->firstOrFail();
        $params = ['user_id' => $user->id, 'draft_id' => $draft->public_id, 'revision' => $draft->revision,
            'email' => $user->email];

        $run = $this->contend(
            ['lock' => 'account', 'id' => $user->id],
            array_fill(0, 10, ['action' => 'activate-draft', 'params' => $params]),
        );

        ['ok' => $ok, 'refused' => $refused] = $this->partition($run['contenders']);
        $this->assertCount(1, $ok, 'Exactly one activation succeeds.');
        $this->assertCount(9, $refused);
        $this->assertAllRefusedWith(409, $refused);

        $this->assertSame(1, CoachProfile::query()->count(), 'Exactly one profile.');
        $this->assertSame(0, CoachOnboardingDraft::query()->count(), 'No draft remains.');
        $profile = CoachProfile::query()->firstOrFail();
        $this->assertSame($ok[0]['data']['profile_id'], $profile->id);
        $this->assertSame(1, $this->eventCount($profile->id, StatusEventType::Activated), 'Exactly one activated event.');
        $this->assertSame(1, CoachStatusEvent::query()->count(), 'No other event.');
    }

    public function test_activation_against_discard(): void
    {
        $user = $this->makeCompleteDraft();
        $draft = CoachOnboardingDraft::query()->where('user_id', $user->id)->firstOrFail();
        $photo = $this->photoWithFile($user->id, CoachPhotoState::Attached);
        $draft->forceFill(['photo_id' => $photo->id])->save();
        $draft->refresh();
        $file = $this->photoDirectory()->path($photo->path);

        $run = $this->contend(['lock' => 'account', 'id' => $user->id], [
            ['action' => 'activate-draft', 'params' => ['user_id' => $user->id, 'draft_id' => $draft->public_id,
                'revision' => $draft->revision, 'email' => $user->email]],
            ['action' => 'discard-draft', 'params' => ['user_id' => $user->id, 'draft_id' => $draft->public_id,
                'revision' => $draft->revision]],
        ]);

        [$activation, $discard] = $run['contenders'];
        ['ok' => $ok, 'refused' => $refused] = $this->partition($run['contenders']);
        $this->assertCount(1, $ok, 'Exactly one of activation and discard succeeds.');
        $this->assertAllRefusedWith([403, 404, 409], $refused);
        $this->assertSame(0, CoachOnboardingDraft::query()->count(), 'Never a draft left beside the outcome.');

        if ($activation['data']['ok']) {
            $profile = CoachProfile::query()->sole();
            $this->assertSame($photo->id, $profile->photo_id, 'The attached photo moves to the profile, not lost.');
            $this->assertSame(CoachPhotoState::Attached, $photo->fresh()->state);
            $this->assertFileExists($file);
            $this->assertSame(1, $this->eventCount($profile->id, StatusEventType::Activated));
        } else {
            $this->assertTrue($discard['data']['ok']);
            $this->assertSame(0, CoachProfile::query()->count(), 'Discard won: no profile.');
            $fresh = CoachPhoto::query()->find($photo->id);
            $this->assertTrue($fresh === null || $fresh->state === CoachPhotoState::Discarded);
            if ($fresh === null) {
                $this->assertFileDoesNotExist($file);
            }
            $this->assertSame(0, CoachStatusEvent::query()->count());
        }
    }

    public function test_draft_creation_against_activation(): void
    {
        $user = $this->makeCompleteDraft();
        $draft = CoachOnboardingDraft::query()->where('user_id', $user->id)->firstOrFail();

        $run = $this->contend(['lock' => 'account', 'id' => $user->id], [
            ['action' => 'create-draft', 'params' => ['user_id' => $user->id]],
            ['action' => 'activate-draft', 'params' => ['user_id' => $user->id, 'draft_id' => $draft->public_id,
                'revision' => $draft->revision, 'email' => $user->email]],
        ]);

        [$create, $activation] = $run['contenders'];
        $this->assertTrue($activation['data']['ok'], 'The existing draft activates in either order.');
        if (! $create['data']['ok']) {
            $this->assertContains($create['data']['code'], [403, 409]);
        }
        $this->assertSame(1, CoachProfile::query()->count());
        $this->assertSame(0, CoachOnboardingDraft::query()->count(), 'Never a draft and a profile at once.');
        $this->assertSame(1, $this->eventCount(CoachProfile::query()->sole()->id, StatusEventType::Activated));
    }

    public function test_draft_creation_waits_for_and_sees_a_committed_activation(): void
    {
        // Deterministic order: the activation commits inside the held transaction while the creation waits.
        $user = $this->makeCompleteDraft();
        $draft = CoachOnboardingDraft::query()->where('user_id', $user->id)->firstOrFail();

        $run = $this->contend(
            ['lock' => 'account', 'id' => $user->id, 'then' => [
                ['action' => 'activate-draft', 'params' => ['user_id' => $user->id, 'draft_id' => $draft->public_id,
                    'revision' => $draft->revision, 'email' => $user->email]],
            ]],
            [['action' => 'create-draft', 'params' => ['user_id' => $user->id]]],
        );

        $create = $run['contenders'][0];
        $this->assertFalse($create['data']['ok'], 'A draft cannot be created once the profile exists.');
        $this->assertContains($create['data']['code'], [403, 409]);
        $this->assertSame(1, CoachProfile::query()->count());
        $this->assertSame(0, CoachOnboardingDraft::query()->count());
    }
}
