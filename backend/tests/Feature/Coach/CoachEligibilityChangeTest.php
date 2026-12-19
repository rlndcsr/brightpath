<?php

namespace Tests\Feature\Coach;

use App\Coach\Actions\ChangeParticipation;
use App\Coach\CoachAccess;
use App\Coach\CoachRestrictionService;
use App\Enums\CoachActorType;
use App\Enums\CoachCapability;
use App\Enums\CoachState;
use App\Enums\ParticipationStatus;
use App\Enums\RestrictionReasonCategory;
use App\Models\CoachProfile;
use App\Models\CoachStatusEvent;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * Loss and restoration of eligibility at the domain level (TR-011, SC-014; FR-102, FR-103; research R7).
 *
 * Eligibility is evaluated per request. Losing it (flag disabled, designation removed, a non-local environment)
 * never writes the persisted status, the saved information or an event; it only denies the eligibility-dependent
 * capabilities. Restoring it re-enables them and never resumes, reactivates or lifts anything.
 */
class CoachEligibilityChangeTest extends TestCase
{
    use InteractsWithCoach, RefreshDatabase;

    private const DEPENDENT = [CoachCapability::EditProfile, CoachCapability::ManageProfilePhoto, CoachCapability::ViewDashboard,
        CoachCapability::ViewCompleteness, CoachCapability::ViewChecklist, CoachCapability::ViewVerification];

    /**
     * @return array<string, Closure(self, User): void>
     */
    private function losses(): array
    {
        return [
            'flag disabled' => fn (self $test) => $test->disableCoachActivationFlag(),
            'designation removed' => fn (self $test, User $user) => $test->removeFromCoachAllowlist($user),
            'testing environment' => fn (self $test) => $test->setEnvironment('testing'),
            'staging environment' => fn (self $test) => $test->setEnvironment('staging'),
            'production environment' => fn (self $test) => $test->setEnvironment('production'),
        ];
    }

    /** Everything persisted for the account's Coach profile. */
    private function persisted(User $user): array
    {
        $profile = CoachProfile::query()->where('user_id', $user->id)->firstOrFail();

        return [
            $profile->getAttributes(),
            DB::table('coach_profile_languages')->where('coach_profile_id', $profile->id)->get()->map(fn ($row) => (array) $row)->all(),
            DB::table('coach_profile_learning_areas')->where('coach_profile_id', $profile->id)->get()->map(fn ($row) => (array) $row)->all(),
            DB::table('coach_profile_skills')->where('coach_profile_id', $profile->id)->get()->map(fn ($row) => (array) $row)->all(),
            CoachStatusEvent::query()->count(),
        ];
    }

    private function access(): CoachAccess
    {
        return $this->app->make(CoachAccess::class);
    }

    public function test_losing_eligibility_changes_nothing_persisted_and_denies_dependent_capabilities(): void
    {
        foreach ($this->losses() as $case => $loss) {
            foreach ([CoachState::Active, CoachState::Paused] as $state) {
                $user = $this->makeCoach($state);
                $before = $this->persisted($user);

                $loss($this, $user);
                $standing = $this->access()->state($user);

                $this->assertSame(CoachState::Ineligible, $standing->state, "{$case}, {$state->value}");
                foreach (self::DEPENDENT as $capability) {
                    $this->assertFalse($this->access()->allows($standing, $capability), "{$case}: {$capability->value}");
                }
                $this->assertFalse($this->access()->allows($standing, CoachCapability::Resume), $case);
                $this->assertTrue($this->access()->allows($standing, CoachCapability::ViewProfile), $case);
                $this->assertTrue($this->access()->allows($standing, CoachCapability::Deactivate), $case);
                $this->assertSame($state === CoachState::Active, $this->access()->allows($standing, CoachCapability::Pause), $case);
                $this->assertSame($before, $this->persisted($user), "{$case}: nothing persisted changes.");

                $this->enableCoachActivation($user);
            }
        }
    }

    public function test_a_deactivated_coach_cannot_reactivate_without_eligibility(): void
    {
        $user = $this->makeCoach(CoachState::Deactivated);
        $this->removeFromCoachAllowlist($user);
        $standing = $this->access()->state($user);

        $this->assertSame(CoachState::Deactivated, $standing->state);
        $this->assertFalse($this->access()->allows($standing, CoachCapability::Reactivate));
        $this->assertTrue($this->access()->allows($standing, CoachCapability::ViewProfile));
    }

    public function test_restoring_eligibility_never_resumes_reactivates_or_lifts(): void
    {
        $paused = $this->makeCoach(CoachState::Paused);
        $deactivated = $this->makeCoach(CoachState::Deactivated);
        $suspended = $this->makeCoach(CoachState::Active);
        $this->app->make(CoachRestrictionService::class)->apply(
            CoachProfile::query()->where('user_id', $suspended->id)->firstOrFail(),
            RestrictionReasonCategory::Policy, CoachActorType::Administrator);
        $before = array_map(fn (User $user) => $this->persisted($user), [$paused, $deactivated, $suspended]);

        $this->disableCoachActivationFlag();
        $this->assertSame(CoachState::Ineligible, $this->access()->state($paused)->state);
        $this->enableCoachActivation();

        $this->assertSame(CoachState::Paused, $this->access()->state($paused)->state);
        $this->assertSame(CoachState::Deactivated, $this->access()->state($deactivated)->state);
        $this->assertSame(CoachState::Suspended, $this->access()->state($suspended)->state);
        $this->assertSame($before, array_map(fn (User $user) => $this->persisted($user), [$paused, $deactivated, $suspended]));
    }

    public function test_an_active_coach_regains_capabilities_without_a_transition(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $before = $this->persisted($user);

        $this->removeFromCoachAllowlist($user);
        $this->assertSame(CoachState::Ineligible, $this->access()->state($user)->state);
        $this->allowlistForCoachActivation($user->email);

        $standing = $this->access()->state($user);
        $this->assertSame(CoachState::Active, $standing->state);
        $this->assertTrue($this->access()->allows($standing, CoachCapability::EditProfile));
        $this->assertSame($before, $this->persisted($user));
    }

    public function test_reducing_actions_remain_available_while_ineligible(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $this->disableCoachActivationFlag();
        $change = $this->app->make(ChangeParticipation::class);

        $profile = $change->handle($user, CoachCapability::Pause, ['status_revision' => 1]);
        $this->assertSame(ParticipationStatus::Paused, $profile->participation_status);

        $profile = $change->handle($user, CoachCapability::Deactivate, []);
        $this->assertSame(ParticipationStatus::Deactivated, $profile->participation_status);
        $this->assertSame(2, CoachStatusEvent::query()->count(), 'Only the two voluntary transitions are events.');
    }
}
