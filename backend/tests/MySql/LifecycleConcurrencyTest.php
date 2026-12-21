<?php

namespace Tests\MySql;

use App\Enums\CoachState;
use App\Enums\CoachStatusEvent as StatusEventType;
use App\Enums\ParticipationStatus;
use App\Models\CoachProfile;
use App\Models\CoachStatusEvent;
use Tests\Concerns\InteractsWithCoach;
use Tests\MySql\Support\ConcurrencyAssertions;

/**
 * Lifecycle worker scenarios (quickstart §3; T044; US7, research R5, FR-109). Event counts are exact: the events
 * written by the scenario must match the committed transitions one for one.
 */
class LifecycleConcurrencyTest extends MySqlTestCase
{
    use ConcurrencyAssertions, InteractsWithCoach;

    private function profileOf(int $userId): CoachProfile
    {
        return CoachProfile::query()->where('user_id', $userId)->sole();
    }

    private function eventsBefore(CoachProfile $profile): int
    {
        return CoachStatusEvent::query()->where('coach_profile_id', $profile->id)->count();
    }

    public function test_pause_and_deactivate_from_active(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $profile = $this->profileOf($user->id);
        $before = $this->eventsBefore($profile);

        $run = $this->contend(['lock' => 'account', 'id' => $user->id], [
            ['action' => 'pause-coach', 'params' => ['user_id' => $user->id, 'status_revision' => $profile->status_revision]],
            ['action' => 'deactivate-coach', 'params' => ['user_id' => $user->id]],
        ]);

        [$pause, $deactivate] = $run['contenders'];
        $this->assertTrue($deactivate['data']['ok'], 'Deactivate is accepted from Active and from Paused.');
        if (! $pause['data']['ok']) {
            $this->assertSame(409, $pause['data']['code'], 'Pause after Deactivate is refused.');
        }

        $fresh = $profile->fresh();
        $this->assertSame(ParticipationStatus::Deactivated, $fresh->participation_status, 'Final state: deactivated.');
        $paused = $pause['data']['ok'] ? 1 : 0;
        $this->assertSame($paused, $this->eventCount($profile->id, StatusEventType::Paused));
        $this->assertSame(1, $this->eventCount($profile->id, StatusEventType::Deactivated));
        $this->assertSame($before + $paused + 1, $this->eventsBefore($profile), 'Events match the committed transitions.');
        $this->assertSame($profile->status_revision + $paused + 1, $fresh->status_revision);
    }

    public function test_two_resumes_with_the_same_status_revision(): void
    {
        $user = $this->makeCoach(CoachState::Paused);
        $profile = $this->profileOf($user->id);
        $before = $this->eventsBefore($profile);
        $params = ['user_id' => $user->id, 'status_revision' => $profile->status_revision, 'email' => $user->email];

        $run = $this->contend(['lock' => 'account', 'id' => $user->id], [
            ['action' => 'resume-coach', 'params' => $params],
            ['action' => 'resume-coach', 'params' => $params],
        ]);

        ['ok' => $ok, 'refused' => $refused] = $this->partition($run['contenders']);
        $this->assertCount(1, $ok);
        $this->assertCount(1, $refused);
        $this->assertAllRefusedWith(409, $refused);
        $this->assertSame(ParticipationStatus::Active, $profile->fresh()->participation_status);
        $this->assertSame(1, $this->eventCount($profile->id, StatusEventType::Resumed), 'Exactly one resumed event.');
        $this->assertSame($before + 1, $this->eventsBefore($profile));
    }

    public function test_stale_pause_after_another_sessions_pause_and_resume(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $profile = $this->profileOf($user->id);
        $before = $this->eventsBefore($profile);
        $s = $profile->status_revision;

        $run = $this->contend(
            ['lock' => 'account', 'id' => $user->id, 'then' => [
                ['action' => 'pause-coach', 'params' => ['user_id' => $user->id, 'status_revision' => $s]],
                ['action' => 'resume-coach', 'params' => ['user_id' => $user->id, 'status_revision' => $s + 1, 'email' => $user->email]],
            ]],
            [['action' => 'pause-coach', 'params' => ['user_id' => $user->id, 'status_revision' => $s]]],
        );

        $stale = $run['contenders'][0];
        $this->assertFalse($stale['data']['ok']);
        $this->assertSame(409, $stale['data']['code']);
        $fresh = $profile->fresh();
        $this->assertSame(ParticipationStatus::Active, $fresh->participation_status, 'The Coach stays Active.');
        $this->assertSame($s + 2, $fresh->status_revision);
        $this->assertSame(1, $this->eventCount($profile->id, StatusEventType::Paused), 'Only the other session paused.');
        $this->assertSame(1, $this->eventCount($profile->id, StatusEventType::Resumed));
        $this->assertSame($before + 2, $this->eventsBefore($profile), 'The stale Pause writes no event.');
    }

    public function test_stale_deactivate_after_another_sessions_pause_and_resume_is_accepted(): void
    {
        // Documented residual (research R5): Deactivate carries no status_revision.
        $user = $this->makeCoach(CoachState::Active);
        $profile = $this->profileOf($user->id);
        $before = $this->eventsBefore($profile);
        $s = $profile->status_revision;

        $run = $this->contend(
            ['lock' => 'account', 'id' => $user->id, 'then' => [
                ['action' => 'pause-coach', 'params' => ['user_id' => $user->id, 'status_revision' => $s]],
                ['action' => 'resume-coach', 'params' => ['user_id' => $user->id, 'status_revision' => $s + 1, 'email' => $user->email]],
            ]],
            [['action' => 'deactivate-coach', 'params' => ['user_id' => $user->id]]],
        );

        $this->assertTrue($run['contenders'][0]['data']['ok']);
        $fresh = $profile->fresh();
        $this->assertSame(ParticipationStatus::Deactivated, $fresh->participation_status);
        $this->assertSame(1, $this->eventCount($profile->id, StatusEventType::Deactivated), 'Exactly one deactivated event.');
        $this->assertSame($before + 3, $this->eventsBefore($profile));
    }

    public function test_two_reactivations_with_the_same_status_revision_restore_the_same_profile(): void
    {
        $user = $this->makeCoach(CoachState::Deactivated);
        $profile = $this->profileOf($user->id);
        $before = $this->eventsBefore($profile);
        $params = ['user_id' => $user->id, 'status_revision' => $profile->status_revision, 'email' => $user->email];

        $run = $this->contend(['lock' => 'account', 'id' => $user->id], [
            ['action' => 'reactivate-coach', 'params' => $params],
            ['action' => 'reactivate-coach', 'params' => $params],
        ]);

        ['ok' => $ok, 'refused' => $refused] = $this->partition($run['contenders']);
        $this->assertCount(1, $ok);
        $this->assertAllRefusedWith(409, $refused);
        $this->assertSame(1, CoachProfile::query()->count());
        $this->assertSame($profile->id, $this->profileOf($user->id)->id, 'Reactivation restores the same profile.');
        $this->assertSame(ParticipationStatus::Active, $profile->fresh()->participation_status);
        $this->assertSame(1, $this->eventCount($profile->id, StatusEventType::Reactivated));
        $this->assertSame($before + 1, $this->eventsBefore($profile));
    }
}
