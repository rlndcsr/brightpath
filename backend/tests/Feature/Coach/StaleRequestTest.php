<?php

namespace Tests\Feature\Coach;

use App\Coach\Actions\ActivateCoach;
use App\Enums\CoachPhotoState;
use App\Enums\CoachState;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachPhoto;
use App\Models\CoachProfile;
use App\Models\CoachStatusEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * Stale requests from old tabs and other devices (contracts §2.3, §2.4, §0.4; TR-007; FR-035, FR-109 cases 1 to 5;
 * plan S2, S3). Every stale request is refused with the exact body and writes nothing: no draft is created or
 * changed, and no photo changes state. SQLite runs these sequentially; the concurrent races are the MySQL worker
 * scenarios (T044).
 */
class StaleRequestTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, RefreshDatabase;

    private const URI = '/api/v1/coach/onboarding-draft';

    private const STALE = ['message' => 'This was changed somewhere else. Load the latest version and try again.'];

    private function draftOf(User $user): ?CoachOnboardingDraft
    {
        return CoachOnboardingDraft::query()->where('user_id', $user->id)->first();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function photoStates(User $user): array
    {
        return CoachPhoto::query()->where('user_id', $user->id)->orderBy('id')->get()
            ->map(fn (CoachPhoto $photo) => $photo->getAttributes())->all();
    }

    public function test_an_old_tab_after_discard_gets_404_and_creates_nothing(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $old = $this->draftTokens($user);

        $this->api('POST', self::URI.'/discard', $old)->assertOk();

        $this->api('PATCH', self::URI, $old + ['step' => 1, 'fields' => ['headline' => 'Old tab']])
            ->assertNotFound()->assertExactJson(['message' => 'No onboarding draft found.']);
        $this->api('POST', self::URI.'/discard', $old)
            ->assertNotFound()->assertExactJson(['message' => 'No onboarding draft found.']);

        $this->assertNull($this->draftOf($user));
    }

    public function test_an_old_tab_against_a_replacement_draft_gets_409(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $old = $this->draftTokens($user);

        $this->api('POST', self::URI.'/discard', $old)->assertOk();
        $this->api('POST', self::URI, [])->assertCreated();
        $replacement = $this->draftOf($user)->getAttributes();

        // Same revision number (1), different generation.
        $this->assertSame(1, $old['revision']);
        $this->api('PATCH', self::URI, $old + ['step' => 1, 'fields' => ['headline' => 'Old tab']])
            ->assertConflict()->assertExactJson(self::STALE);
        $this->api('POST', self::URI.'/discard', $old)->assertConflict()->assertExactJson(self::STALE);

        $this->assertSame($replacement, $this->draftOf($user)->getAttributes());
    }

    public function test_a_stale_revision_gets_409_and_writes_nothing(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $first = $this->draftTokens($user);
        $staged = $this->uploadStagedPhoto($user);

        // Another tab saves first.
        $this->api('PATCH', self::URI, $first + ['step' => 1, 'fields' => ['headline' => 'Newer tab']])->assertOk();
        $staged2 = $this->uploadStagedPhoto($user);
        $after = $this->draftOf($user)->getAttributes();
        $photos = $this->photoStates($user);

        $this->api('PATCH', self::URI, $first + ['step' => 1, 'advance' => true, 'fields' => ['headline' => 'Older tab'], 'photo_id' => $staged2->public_id])
            ->assertConflict()->assertExactJson(self::STALE);

        $this->assertSame($after, $this->draftOf($user)->getAttributes());
        $this->assertSame($photos, $this->photoStates($user));
        $this->assertPhotoRetired($staged);
        $this->assertPhotoState($staged2, CoachPhotoState::Staged);
    }

    public function test_a_save_or_discard_after_activation_gets_409_and_creates_nothing(): void
    {
        $user = $this->signedInCoach(CoachState::None);
        CoachOnboardingDraft::factory()->for($user)->complete()->create();
        $this->enableCoachActivation($user);
        $tokens = $this->draftTokens($user);

        // Another tab activates.
        $this->app->make(ActivateCoach::class)->handle(User::find($user->id), $tokens);
        $profile = CoachProfile::query()->where('user_id', $user->id)->first()->getAttributes();

        $this->api('PATCH', self::URI, $tokens + ['step' => 4])
            ->assertConflict()->assertExactJson(['message' => 'You already have a Coach profile.']);
        $this->api('POST', self::URI.'/discard', $tokens)
            ->assertConflict()->assertExactJson(['message' => 'You already have a Coach profile.']);
        $this->api('POST', self::URI, [])
            ->assertConflict()->assertExactJson(['message' => 'You already have a Coach profile.']);

        $this->assertNull($this->draftOf($user));
        $this->assertSame($profile, CoachProfile::query()->where('user_id', $user->id)->first()->getAttributes());
    }

    // ─── Lifecycle (contracts §7; TR-007; FR-109 case 6) ─────────────────────

    public function test_a_stale_pause_from_an_old_tab_gets_409_and_writes_nothing(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $old = ['status_revision' => 1];

        // Another tab pauses, then resumes: Active again, but the token moved on.
        $this->api('POST', '/api/v1/coach/participation/pause', $old)->assertOk();
        $this->api('POST', '/api/v1/coach/participation/resume', ['status_revision' => 2])->assertOk();
        $profile = CoachProfile::query()->where('user_id', $user->id)->first()->getAttributes();
        $events = CoachStatusEvent::query()->count();

        $this->api('POST', '/api/v1/coach/participation/pause', $old)->assertConflict()->assertExactJson(self::STALE);

        $this->assertSame($profile, CoachProfile::query()->where('user_id', $user->id)->first()->getAttributes());
        $this->assertSame($events, CoachStatusEvent::query()->count());
    }

    // ─── Profile (contracts §4.2; TR-007; FR-109) ────────────────────────────

    private const PROFILE = '/api/v1/coach/profile';

    /**
     * @return array<string, mixed>
     */
    private function profileRows(User $user): array
    {
        $profile = CoachProfile::query()->where('user_id', $user->id)->first();

        return [
            $profile->getAttributes(),
            $profile->languages()->get()->map->getAttributes()->all(),
            $profile->learningAreas()->get()->map->getAttributes()->all(),
            $profile->skills()->get()->map->getAttributes()->all(),
            $this->photoStates($user),
        ];
    }

    public function test_an_old_editor_revision_gets_409_and_writes_nothing(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        // Another tab or device saves first (a save retires every staged photo), then this tab uploads.
        $this->api('PATCH', self::PROFILE, ['revision' => 1, 'fields' => ['headline' => 'Newer tab headline']])->assertOk();
        $staged = $this->uploadStagedPhoto($user);
        $before = $this->profileRows($user);

        $this->api('PATCH', self::PROFILE, ['revision' => 1, 'fields' => ['headline' => 'Older tab headline', 'skills' => ['Other']], 'photo_id' => $staged->public_id])
            ->assertConflict()->assertExactJson(self::STALE);

        $this->assertSame($before, $this->profileRows($user));
        $this->assertPhotoState($staged, CoachPhotoState::Staged);

        // Reloading gives the latest revision, which then saves.
        $revision = $this->api('GET', self::PROFILE)->assertOk()->json('data.revision');
        $this->api('PATCH', self::PROFILE, ['revision' => $revision, 'fields' => ['headline' => 'Reloaded headline']])->assertOk();
    }

    public function test_a_repeated_save_from_the_same_editor_gets_409(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $body = ['revision' => 1, 'fields' => ['headline' => 'Double submitted']];

        $this->api('PATCH', self::PROFILE, $body)->assertOk();
        $before = $this->profileRows($user);

        $this->api('PATCH', self::PROFILE, $body)->assertConflict()->assertExactJson(self::STALE);

        $this->assertSame($before, $this->profileRows($user));
        $this->assertSame(2, CoachProfile::query()->where('user_id', $user->id)->value('revision'));
    }

    public function test_a_superseded_photo_on_a_profile_save_gets_409_and_writes_nothing(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $older = $this->uploadStagedPhoto($user);
        $newer = $this->uploadStagedPhoto($user);
        $this->assertPhotoRetired($older);
        $before = $this->profileRows($user);

        $this->api('PATCH', self::PROFILE, ['revision' => 1, 'fields' => ['headline' => 'Must not be saved'], 'photo_id' => $older->public_id])
            ->assertConflict()->assertExactJson(['message' => "This photo can't be used. Upload it again."]);

        $this->assertSame($before, $this->profileRows($user));
        $this->assertPhotoState($newer, CoachPhotoState::Staged);
    }

    public function test_a_photo_attached_from_another_tab_cannot_be_attached_again(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $photo = $this->uploadStagedPhoto($user);
        $this->api('PATCH', self::PROFILE, ['revision' => 1, 'photo_id' => $photo->public_id])->assertOk();
        $before = $this->profileRows($user);

        $this->api('PATCH', self::PROFILE, ['revision' => 2, 'photo_id' => $photo->public_id])
            ->assertConflict()->assertExactJson(['message' => "This photo can't be used. Upload it again."]);

        $this->assertSame($before, $this->profileRows($user));
        $this->assertPhotoState($photo, CoachPhotoState::Attached);
    }

    public function test_a_save_after_the_coach_was_restricted_elsewhere_gets_403_not_409(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $this->api('PATCH', self::PROFILE, ['revision' => 1, 'fields' => ['headline' => 'Newer tab headline']])->assertOk();
        CoachProfile::query()->where('user_id', $user->id)->update(['restricted_at' => now()]);
        $before = $this->profileRows($user);

        // The capability is checked before the revision (contracts §0.3), and the cause is never stated.
        $this->api('PATCH', self::PROFILE, ['revision' => 1, 'fields' => ['headline' => 'Older tab headline']])
            ->assertForbidden()->assertExactJson(['message' => "This isn't available for your Coach profile right now."]);

        $this->assertSame($before, $this->profileRows($user));
    }

    public function test_a_superseded_staged_photo_gets_409_and_writes_nothing(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $older = $this->uploadStagedPhoto($user);
        $newer = $this->uploadStagedPhoto($user);
        $this->assertPhotoRetired($older);
        $before = $this->draftOf($user)->getAttributes();

        $this->api('PATCH', self::URI, $this->draftTokens($user, ['step' => 1, 'fields' => ['headline' => 'Changed'], 'photo_id' => $older->public_id]))
            ->assertConflict()->assertExactJson(['message' => "This photo can't be used. Upload it again."]);

        $this->assertSame($before, $this->draftOf($user)->getAttributes());
        $this->assertPhotoState($newer, CoachPhotoState::Staged);
    }

    public function test_an_attached_photo_cannot_be_attached_again_from_an_old_tab(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $photo = $this->uploadStagedPhoto($user);
        $this->api('PATCH', self::URI, $this->draftTokens($user, ['step' => 1, 'photo_id' => $photo->public_id]))->assertOk();
        $before = $this->draftOf($user)->getAttributes();

        $this->api('PATCH', self::URI, $this->draftTokens($user, ['step' => 1, 'photo_id' => $photo->public_id]))
            ->assertConflict()->assertExactJson(['message' => "This photo can't be used. Upload it again."]);

        $this->assertSame($before, $this->draftOf($user)->getAttributes());
        $this->assertPhotoState($photo, CoachPhotoState::Attached);
    }
}
