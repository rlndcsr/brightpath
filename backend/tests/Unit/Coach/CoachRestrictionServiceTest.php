<?php

namespace Tests\Unit\Coach;

use App\Coach\CoachAccess;
use App\Coach\CoachException;
use App\Coach\CoachRestrictionService;
use App\Enums\CoachActorType;
use App\Enums\CoachLifecycleStatus;
use App\Enums\CoachState;
use App\Enums\CoachStatusEvent as StatusEventType;
use App\Enums\ParticipationStatus;
use App\Enums\RestrictionReasonCategory;
use App\Models\CoachProfile;
use App\Models\CoachStatusEvent;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * The restriction foundation (TR-012; FR-088, FR-089, FR-102, FR-103, FR-107; research R18).
 *
 * A restriction is an overlay: participation_status is preserved underneath, status_revision moves, and one event
 * records the internal reason category, all under the account lock. Lifting restores the underlying status and never
 * reactivates; eligibility is evaluated again for capabilities. Called only by tests, the concurrency workers and the
 * guarded browser-test seeder: no route or command exists (TR-028).
 */
class CoachRestrictionServiceTest extends TestCase
{
    use InteractsWithCoach, RefreshDatabase;

    private function service(): CoachRestrictionService
    {
        return $this->app->make(CoachRestrictionService::class);
    }

    private function profileOf(User $user): CoachProfile
    {
        return CoachProfile::query()->where('user_id', $user->id)->firstOrFail();
    }

    private function assertCoachError(int $status, string $message, Closure $action): void
    {
        try {
            $action();
        } catch (CoachException $e) {
            $this->assertSame($status, $e->getStatusCode());
            $this->assertSame($message, $e->getMessage());

            return;
        }

        $this->fail("Expected a {$status} CoachException.");
    }

    /**
     * @return array<string, array{CoachState, ParticipationStatus}>
     */
    public static function underlyingStatuses(): array
    {
        return [
            'active' => [CoachState::Active, ParticipationStatus::Active],
            'paused' => [CoachState::Paused, ParticipationStatus::Paused],
            'deactivated' => [CoachState::Deactivated, ParticipationStatus::Deactivated],
        ];
    }

    #[DataProvider('underlyingStatuses')]
    public function test_applying_preserves_the_participation_status_and_records_the_reason(CoachState $state, ParticipationStatus $status): void
    {
        $user = $this->makeCoach($state);
        $before = $this->profileOf($user);

        $profile = $this->service()->apply($before, RestrictionReasonCategory::Safety, CoachActorType::Administrator);

        $this->assertNotNull($profile->restricted_at);
        $this->assertSame($status, $profile->participation_status);
        $this->assertSame(CoachLifecycleStatus::Suspended, $profile->lifecycleStatus());
        $this->assertSame($before->status_revision + 1, $profile->status_revision);
        $this->assertSame($before->revision, $profile->revision);
        $this->assertSame(CoachState::Suspended, $this->app->make(CoachAccess::class)->state($user)->state);

        $event = CoachStatusEvent::query()->sole();
        $this->assertSame(StatusEventType::Restricted, $event->event);
        $this->assertSame($status->lifecycleStatus(), $event->from_status);
        $this->assertSame(CoachLifecycleStatus::Suspended, $event->to_status);
        $this->assertSame($status, $event->participation_status);
        $this->assertSame(CoachActorType::Administrator, $event->actor_type);
        $this->assertSame(RestrictionReasonCategory::Safety, $event->reason_category);
        $this->assertNull($event->activation_basis);
        $this->assertArrayNotHasKey('reason_category', $event->toArray(), 'The reason category is never serialized.');
    }

    #[DataProvider('underlyingStatuses')]
    public function test_lifting_restores_the_underlying_status_and_never_reactivates(CoachState $state, ParticipationStatus $status): void
    {
        $user = $this->makeCoach($state);
        $restricted = $this->service()->apply($this->profileOf($user), RestrictionReasonCategory::Policy, CoachActorType::Administrator);

        $profile = $this->service()->lift($restricted, CoachActorType::System);

        $this->assertNull($profile->restricted_at);
        $this->assertSame($status, $profile->participation_status);
        $this->assertSame($status->lifecycleStatus(), $profile->lifecycleStatus());
        $this->assertSame($restricted->status_revision + 1, $profile->status_revision);
        $this->assertSame($state, $this->app->make(CoachAccess::class)->state($user)->state);

        $event = CoachStatusEvent::query()->orderByDesc('id')->first();
        $this->assertSame(StatusEventType::RestrictionLifted, $event->event);
        $this->assertSame(CoachLifecycleStatus::Suspended, $event->from_status);
        $this->assertSame($status->lifecycleStatus(), $event->to_status);
        $this->assertSame(CoachActorType::System, $event->actor_type);
        $this->assertNull($event->reason_category);
        $this->assertSame(2, CoachStatusEvent::query()->count());
    }

    public function test_lifting_records_a_reason_category_when_given(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $this->service()->apply($this->profileOf($user), RestrictionReasonCategory::Fraud, CoachActorType::Administrator);

        $this->service()->lift($this->profileOf($user), CoachActorType::Administrator, RestrictionReasonCategory::Eligibility);

        $this->assertSame(RestrictionReasonCategory::Eligibility, CoachStatusEvent::query()->orderByDesc('id')->first()->reason_category);
    }

    public function test_lifting_reevaluates_eligibility_without_changing_the_status(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $this->service()->apply($this->profileOf($user), RestrictionReasonCategory::Security, CoachActorType::Administrator);
        $this->removeFromCoachAllowlist($user);

        $profile = $this->service()->lift($this->profileOf($user), CoachActorType::Administrator);

        $this->assertSame(ParticipationStatus::Active, $profile->participation_status);
        $this->assertSame(CoachState::Ineligible, $this->app->make(CoachAccess::class)->state($user)->state);
    }

    public function test_applying_twice_or_lifting_an_unrestricted_profile_is_refused_without_an_event(): void
    {
        $user = $this->makeCoach(CoachState::Active);

        $this->assertCoachError(409, "This change can't be made from your current status.",
            fn () => $this->service()->lift($this->profileOf($user), CoachActorType::Administrator));

        $this->service()->apply($this->profileOf($user), RestrictionReasonCategory::Policy, CoachActorType::Administrator);
        $before = $this->profileOf($user)->getAttributes();
        $this->assertCoachError(409, "This change can't be made from your current status.",
            fn () => $this->service()->apply($this->profileOf($user), RestrictionReasonCategory::Policy, CoachActorType::Administrator));

        $this->assertSame($before, $this->profileOf($user)->getAttributes());
        $this->assertSame(1, CoachStatusEvent::query()->count());
    }

    public function test_the_owner_can_never_be_the_actor(): void
    {
        $user = $this->makeCoach(CoachState::Active);

        foreach ([
            fn () => $this->service()->apply($this->profileOf($user), RestrictionReasonCategory::Policy, CoachActorType::Owner),
            fn () => $this->service()->lift($this->profileOf($user), CoachActorType::Owner),
        ] as $call) {
            try {
                $call();
                $this->fail('Expected a LogicException.');
            } catch (LogicException) {
                // Expected.
            }
        }

        $this->assertNull($this->profileOf($user)->restricted_at);
        $this->assertSame(0, CoachStatusEvent::query()->count());
    }

    public function test_the_locked_rows_decide_not_the_given_instance(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $stale = $this->profileOf($user);
        CoachProfile::query()->whereKey($stale->id)->update(['participation_status' => 'paused', 'status_revision' => 4]);

        $profile = $this->service()->apply($stale, RestrictionReasonCategory::Policy, CoachActorType::Administrator);

        $this->assertSame(ParticipationStatus::Paused, $profile->participation_status);
        $this->assertSame(5, $profile->status_revision);
        $this->assertSame(CoachLifecycleStatus::Paused, CoachStatusEvent::query()->sole()->from_status);
    }

    public function test_the_account_row_is_locked_first(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $profile = $this->profileOf($user);
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        $this->service()->apply($profile, RestrictionReasonCategory::Policy, CoachActorType::Administrator);

        $this->assertMatchesRegularExpression('/^select .* from "users"/i', $queries[0]);
        $this->assertMatchesRegularExpression('/^select .* from "coach_profiles"/i', $queries[1]);
    }

    public function test_a_restriction_applies_whatever_the_account_status(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        User::query()->whereKey($user->id)->update(['status' => 'suspended']);

        $profile = $this->service()->apply($this->profileOf($user), RestrictionReasonCategory::Safety, CoachActorType::Administrator);

        $this->assertNotNull($profile->restricted_at);
    }
}
