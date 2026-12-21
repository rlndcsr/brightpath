<?php

namespace Tests\MySql;

use App\Enums\CoachState;
use App\Enums\CoachStatusEvent as StatusEventType;
use App\Enums\ParticipationStatus;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachPhoto;
use App\Models\CoachProfile;
use App\Models\CoachStatusEvent;
use App\Models\User;
use Tests\Concerns\InteractsWithCoach;
use Tests\MySql\Support\ConcurrencyAssertions;

/**
 * Restriction and account-suspension worker scenarios (quickstart §3; T044; FR-109, research R4).
 *
 * The restriction or suspension commits inside the holder's account-locked transaction while the voluntary writes are
 * already waiting on that lock (server-confirmed). Each write must then be refused from the freshly locked rows: no
 * voluntary write commits after the restriction or suspension.
 *
 * The store-photo contender is refused at reservation (no photo row, no file). A capability lost between reservation
 * and finalization is not covered by this suite; it is covered single-process in CoachPhotoStoreTest (section 6).
 */
class RestrictionConcurrencyTest extends MySqlTestCase
{
    use ConcurrencyAssertions, InteractsWithCoach;

    private const ACCOUNT_UNAVAILABLE = "This account can't be used right now.";

    private const CAPABILITY_DENIED = "This isn't available for your Coach profile right now.";

    private function profileOf(int $userId): CoachProfile
    {
        return CoachProfile::query()->where('user_id', $userId)->sole();
    }

    public function test_restriction_waits_for_the_account_lock(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $profile = $this->profileOf($user->id);

        $run = $this->contend(['lock' => 'account', 'id' => $user->id],
            [['action' => 'restrict-coach', 'params' => ['user_id' => $user->id]]]);

        $this->assertTrue($run['contenders'][0]['data']['ok']);
        $this->assertNotNull($profile->fresh()->restricted_at);
        $this->assertSame(1, $this->eventCount($profile->id, StatusEventType::Restricted));
    }

    /**
     * Positive control for the restriction scenarios: with the same eligible worker setup and no restriction, an edit
     * and a Resume waiting on the held lock both commit. Their refusal in the restriction scenarios is therefore
     * caused by the restriction, not by eligibility or the worker setup.
     */
    public function test_control_an_eligible_edit_and_resume_commit_after_waiting_without_restriction(): void
    {
        $active = $this->makeCoach(CoachState::Active);
        $activeProfile = $this->profileOf($active->id);
        $run = $this->contend(['lock' => 'account', 'id' => $active->id], [
            ['action' => 'update-profile', 'params' => ['user_id' => $active->id, 'email' => $active->email,
                'revision' => $activeProfile->revision, 'fields' => ['headline' => 'Edited while waiting']]],
        ]);
        $this->assertTrue($run['contenders'][0]['data']['ok'], json_encode($run['contenders'][0]['data']));
        $this->assertSame($activeProfile->revision + 1, $activeProfile->fresh()->revision);

        $paused = $this->makeCoach(CoachState::Paused);
        $pausedProfile = $this->profileOf($paused->id);
        $run = $this->contend(['lock' => 'account', 'id' => $paused->id], [
            ['action' => 'resume-coach', 'params' => ['user_id' => $paused->id, 'email' => $paused->email,
                'status_revision' => $pausedProfile->status_revision]],
        ]);
        $this->assertTrue($run['contenders'][0]['data']['ok'], json_encode($run['contenders'][0]['data']));
        $this->assertSame(ParticipationStatus::Active, $pausedProfile->fresh()->participation_status);
    }

    public function test_restriction_applied_against_an_edit(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $profile = $this->profileOf($user->id);
        $events = CoachStatusEvent::query()->count();

        $run = $this->contend(
            ['lock' => 'account', 'id' => $user->id, 'then' => [
                ['action' => 'restrict-coach', 'params' => ['user_id' => $user->id]],
            ]],
            [['action' => 'update-profile', 'params' => ['user_id' => $user->id, 'email' => $user->email, 'revision' => $profile->revision,
                'fields' => ['headline' => 'Edited after restriction']]]],
        );

        $edit = $run['contenders'][0];
        $this->assertFalse($edit['data']['ok'], 'The edit must not commit after the restriction.');
        $this->assertSame(403, $edit['data']['code']);
        $this->assertSame(self::CAPABILITY_DENIED, $edit['data']['message']);
        $fresh = $profile->fresh();
        $this->assertSame($profile->revision, $fresh->revision);
        $this->assertSame($profile->headline, $fresh->headline);
        $this->assertNotNull($fresh->restricted_at);
        $this->assertSame(1, $this->eventCount($profile->id, StatusEventType::Restricted));
        $this->assertSame($events + 1, CoachStatusEvent::query()->count());
    }

    public function test_restriction_applied_against_a_resume(): void
    {
        $user = $this->makeCoach(CoachState::Paused);
        $profile = $this->profileOf($user->id);
        $events = CoachStatusEvent::query()->count();

        $run = $this->contend(
            ['lock' => 'account', 'id' => $user->id, 'then' => [
                ['action' => 'restrict-coach', 'params' => ['user_id' => $user->id]],
            ]],
            [['action' => 'resume-coach', 'params' => ['user_id' => $user->id,
                'status_revision' => $profile->status_revision, 'email' => $user->email]]],
        );

        $resume = $run['contenders'][0];
        $this->assertFalse($resume['data']['ok'], 'The Resume must not commit after the restriction.');
        $this->assertContains($resume['data']['code'], [403, 409]);
        $fresh = $profile->fresh();
        $this->assertSame(ParticipationStatus::Paused, $fresh->participation_status);
        $this->assertNotNull($fresh->restricted_at);
        $this->assertSame(0, $this->eventCount($profile->id, StatusEventType::Resumed));
        $this->assertSame($events + 1, CoachStatusEvent::query()->count(), 'Only the restricted event is written.');
    }

    public function test_account_suspension_against_coach_writes_of_an_active_coach(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $profile = $this->profileOf($user->id);
        $events = CoachStatusEvent::query()->count();

        $run = $this->contend(
            ['lock' => 'account', 'id' => $user->id, 'then' => [
                ['action' => 'suspend-account', 'params' => ['user_id' => $user->id]],
            ]],
            [
                ['action' => 'update-profile', 'params' => ['user_id' => $user->id, 'email' => $user->email, 'revision' => $profile->revision,
                    'fields' => ['headline' => 'Edited after suspension']]],
                ['action' => 'pause-coach', 'params' => ['user_id' => $user->id, 'email' => $user->email, 'status_revision' => $profile->status_revision]],
                ['action' => 'store-photo', 'params' => ['user_id' => $user->id, 'email' => $user->email]],
            ],
        );

        ['ok' => $ok, 'refused' => $refused] = $this->partition($run['contenders']);
        $this->assertCount(0, $ok, 'No Coach write commits after the account suspension.');
        $this->assertAllRefusedWith(403, $refused);
        foreach ($refused as $r) {
            $this->assertSame(self::ACCOUNT_UNAVAILABLE, $r['data']['message'],
                "{$r['action']} is refused from the freshly locked, suspended account row.");
        }
        $this->assertSame('suspended', User::query()->find($user->id)->status);
        $fresh = $profile->fresh();
        $this->assertSame($profile->revision, $fresh->revision);
        $this->assertSame($profile->status_revision, $fresh->status_revision);
        $this->assertSame(ParticipationStatus::Active, $fresh->participation_status);
        $this->assertSame($events, CoachStatusEvent::query()->count());
        $this->assertSame(0, CoachPhoto::query()->where('user_id', $user->id)->count(), 'No upload is reserved.');
    }

    public function test_account_suspension_against_a_draft_save(): void
    {
        $user = $this->makeCompleteDraft();
        $draft = CoachOnboardingDraft::query()->where('user_id', $user->id)->sole();

        $run = $this->contend(
            ['lock' => 'account', 'id' => $user->id, 'then' => [
                ['action' => 'suspend-account', 'params' => ['user_id' => $user->id]],
            ]],
            [['action' => 'save-draft', 'params' => ['user_id' => $user->id, 'email' => $user->email, 'draft_id' => $draft->public_id,
                'revision' => $draft->revision, 'step' => 1, 'fields' => ['headline' => 'After suspension']]]],
        );

        $save = $run['contenders'][0];
        $this->assertFalse($save['data']['ok']);
        $this->assertSame(403, $save['data']['code']);
        $this->assertSame(self::ACCOUNT_UNAVAILABLE, $save['data']['message']);
        $this->assertSame($draft->revision, $draft->fresh()->revision);
    }
}
