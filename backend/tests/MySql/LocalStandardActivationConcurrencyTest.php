<?php

namespace Tests\MySql;

use App\Enums\ActivationBasis;
use App\Enums\CoachStatusEvent as StatusEventType;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachProfile;
use App\Models\CoachStatusEvent;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithCoach;
use Tests\MySql\Support\ConcurrencyAssertions;

/**
 * Feature 003 T047 (AG-3; TR-015 concurrency, US6-12): concurrent activations through the local standard pathway.
 *
 * The account is a verified fictional account that is NOT allowlisted, so only the local standard pathway can admit
 * it; each worker enables that pathway in memory (environment "local" and its setting), as the fictional-path workers
 * do. Run by the owner only (phpunit.mysql.xml).
 */
class LocalStandardActivationConcurrencyTest extends MySqlTestCase
{
    use ConcurrencyAssertions, InteractsWithCoach;

    public function test_two_concurrent_local_standard_activations_create_one_profile_and_one_event(): void
    {
        $user = $this->giveVerificationEvidence($this->makeCompleteDraft(eligible: false));
        $draft = CoachOnboardingDraft::query()->where('user_id', $user->id)->firstOrFail();
        $params = ['user_id' => $user->id, 'draft_id' => $draft->public_id, 'revision' => $draft->revision,
            'local_standard' => true];

        $run = $this->contend(
            ['lock' => 'account', 'id' => $user->id],
            array_fill(0, 2, ['action' => 'activate-draft', 'params' => $params]),
        );

        ['ok' => $ok, 'refused' => $refused] = $this->partition($run['contenders']);
        $this->assertCount(1, $ok, 'Exactly one activation succeeds.');
        $this->assertCount(1, $refused);
        $this->assertAllRefusedWith(409, $refused);

        $this->assertSame(1, CoachProfile::query()->count(), 'Exactly one profile.');
        $this->assertSame(0, CoachOnboardingDraft::query()->count(), 'No draft remains.');
        $profile = CoachProfile::query()->firstOrFail();
        $this->assertSame($ok[0]['data']['profile_id'], $profile->id);
        $this->assertSame(ActivationBasis::LocalStandard->value,
            DB::table('coach_profiles')->where('id', $profile->id)->value('activation_basis'));
        $this->assertSame(1, $this->eventCount($profile->id, StatusEventType::Activated), 'Exactly one activated event.');
        $this->assertSame(1, CoachStatusEvent::query()->count(), 'No other event.');
        $this->assertSame([ActivationBasis::LocalStandard->value],
            DB::table('coach_status_events')->pluck('activation_basis')->all());
    }

    public function test_without_the_local_standard_setting_concurrent_activations_create_nothing(): void
    {
        $user = $this->giveVerificationEvidence($this->makeCompleteDraft(eligible: false));
        $draft = CoachOnboardingDraft::query()->where('user_id', $user->id)->firstOrFail();
        $params = ['user_id' => $user->id, 'draft_id' => $draft->public_id, 'revision' => $draft->revision];

        $run = $this->contend(
            ['lock' => 'account', 'id' => $user->id],
            array_fill(0, 2, ['action' => 'activate-draft', 'params' => $params]),
        );

        ['ok' => $ok, 'refused' => $refused] = $this->partition($run['contenders']);
        $this->assertCount(0, $ok);
        $this->assertAllRefusedWith(403, $refused);
        $this->assertSame(0, CoachProfile::query()->count());
        $this->assertSame(1, CoachOnboardingDraft::query()->count(), 'The draft is kept.');
        $this->assertSame(0, CoachStatusEvent::query()->count());
    }
}
