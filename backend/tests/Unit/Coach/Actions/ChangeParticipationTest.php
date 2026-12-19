<?php

namespace Tests\Unit\Coach\Actions;

use App\Coach\Actions\ChangeParticipation;
use App\Coach\CoachException;
use App\Coach\CoachRestrictionService;
use App\Coach\Support\CoachRules;
use App\Enums\CoachActorType;
use App\Enums\CoachCapability;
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
use Illuminate\Validation\ValidationException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * Voluntary lifecycle transitions at the domain level (TR-011, TR-012; FR-080 to FR-087, FR-102, FR-103, FR-109
 * case 6; research R5; plan S5, S7).
 *
 * Order inside the locked transaction (contracts §7): restriction (403); status_revision for Pause, Resume and
 * Reactivate (409 stale); eligibility for Resume and Reactivate (403); the transition permitted from the committed
 * participation status, including repeats (409). Exactly one event per committed transition, none for rejected ones.
 * These run sequentially on SQLite; the concurrent scenarios are proven only by the MySQL worker harness (T044).
 */
class ChangeParticipationTest extends TestCase
{
    use InteractsWithCoach, RefreshDatabase;

    private const STALE = 'This was changed somewhere else. Load the latest version and try again.';

    private const NOT_PERMITTED = "This change can't be made from your current status.";

    private const DENIED = "This isn't available for your Coach profile right now.";

    private function change(User $user, CoachCapability $action, ?array $input = null): CoachProfile
    {
        $input ??= $action === CoachCapability::Deactivate ? [] : ['status_revision' => $this->profileOf($user)->status_revision];

        return $this->app->make(ChangeParticipation::class)->handle($user, $action, $input);
    }

    private function profileOf(User $user): ?CoachProfile
    {
        return CoachProfile::query()->where('user_id', $user->id)->first();
    }

    private function snapshot(User $user): ?array
    {
        return $this->profileOf($user)?->getAttributes();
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

    private function assertRejectedWithoutWrites(User $user, int $status, string $message, Closure $action): void
    {
        $before = $this->snapshot($user);
        $events = CoachStatusEvent::query()->count();

        $this->assertCoachError($status, $message, $action);

        $this->assertSame($before, $this->snapshot($user));
        $this->assertSame($events, CoachStatusEvent::query()->count(), 'A rejected request writes no event.');
    }

    /**
     * @return list<StatusEventType|null>
     */
    private function eventsOf(User $user): array
    {
        return CoachStatusEvent::query()->where('coach_profile_id', $this->profileOf($user)->id)
            ->orderBy('id')->get()->pluck('event')->all();
    }

    private function restrict(User $user): void
    {
        $this->app->make(CoachRestrictionService::class)
            ->apply($this->profileOf($user), RestrictionReasonCategory::Policy, CoachActorType::Administrator);
    }

    // ─── Permitted transitions ───────────────────────────────────────────────

    /**
     * @return array<string, array{CoachState, CoachCapability, ParticipationStatus, StatusEventType}>
     */
    public static function permittedTransitions(): array
    {
        return [
            'pause from active' => [CoachState::Active, CoachCapability::Pause, ParticipationStatus::Paused, StatusEventType::Paused],
            'resume from paused' => [CoachState::Paused, CoachCapability::Resume, ParticipationStatus::Active, StatusEventType::Resumed],
            'deactivate from active' => [CoachState::Active, CoachCapability::Deactivate, ParticipationStatus::Deactivated, StatusEventType::Deactivated],
            'deactivate from paused' => [CoachState::Paused, CoachCapability::Deactivate, ParticipationStatus::Deactivated, StatusEventType::Deactivated],
            'reactivate from deactivated' => [CoachState::Deactivated, CoachCapability::Reactivate, ParticipationStatus::Active, StatusEventType::Reactivated],
        ];
    }

    #[DataProvider('permittedTransitions')]
    public function test_a_permitted_transition_commits_with_exactly_one_event(
        CoachState $from, CoachCapability $action, ParticipationStatus $to, StatusEventType $event,
    ): void {
        $user = $this->makeCoach($from);
        $before = $this->profileOf($user);

        $profile = $this->change($user, $action);

        $this->assertSame($before->id, $profile->id, 'The same profile row is updated (FR-081).');
        $this->assertSame($to, $profile->participation_status);
        $this->assertSame($before->status_revision + 1, $profile->status_revision);
        $this->assertSame($before->revision, $profile->revision, 'A lifecycle change is not a content change.');
        $this->assertSame($before->getAttributes()['activation_basis'], $profile->getAttributes()['activation_basis']);

        $events = CoachStatusEvent::query()->get();
        $this->assertCount(1, $events);
        $record = $events->first();
        $this->assertSame($event, $record->event);
        $this->assertSame($before->lifecycleStatus(), $record->from_status);
        $this->assertSame($to->lifecycleStatus(), $record->to_status);
        $this->assertSame($to, $record->participation_status);
        $this->assertSame(CoachActorType::Owner, $record->actor_type);
        $this->assertNull($record->activation_basis);
        $this->assertNull($record->reason_category);
    }

    // ─── Non-permitted transitions and repeats ───────────────────────────────

    /**
     * @return array<string, array{CoachState, CoachCapability}>
     */
    public static function notPermittedTransitions(): array
    {
        return [
            'pause while paused' => [CoachState::Paused, CoachCapability::Pause],
            'pause while deactivated' => [CoachState::Deactivated, CoachCapability::Pause],
            'resume while active' => [CoachState::Active, CoachCapability::Resume],
            'resume while deactivated' => [CoachState::Deactivated, CoachCapability::Resume],
            'deactivate while deactivated' => [CoachState::Deactivated, CoachCapability::Deactivate],
            'reactivate while active' => [CoachState::Active, CoachCapability::Reactivate],
            'reactivate while paused' => [CoachState::Paused, CoachCapability::Reactivate],
        ];
    }

    #[DataProvider('notPermittedTransitions')]
    public function test_a_transition_not_permitted_from_the_committed_status_is_refused(CoachState $from, CoachCapability $action): void
    {
        $user = $this->makeCoach($from);

        $this->assertRejectedWithoutWrites($user, 409, self::NOT_PERMITTED, fn () => $this->change($user, $action));
    }

    public function test_only_lifecycle_capabilities_are_accepted(): void
    {
        $user = $this->makeCoach(CoachState::Active);

        $this->expectException(LogicException::class);
        $this->change($user, CoachCapability::EditProfile, []);
    }

    // ─── Tokens ──────────────────────────────────────────────────────────────

    public function test_pause_resume_and_reactivate_require_the_status_revision(): void
    {
        $user = $this->makeCoach(CoachState::Active);

        foreach ([CoachCapability::Pause, CoachCapability::Resume, CoachCapability::Reactivate] as $action) {
            foreach ([[], ['status_revision' => 'three'], ['status_revision' => 0]] as $input) {
                try {
                    $this->change($user, $action, $input);
                    $this->fail('Expected a ValidationException.');
                } catch (ValidationException $e) {
                    $this->assertSame([CoachRules::RELOAD_MESSAGE], $e->errors()['status_revision'], $action->value);
                }
            }
        }

        $this->assertSame(0, CoachStatusEvent::query()->count());
    }

    public function test_deactivate_carries_no_token_and_rejects_unknown_keys(): void
    {
        $user = $this->makeCoach(CoachState::Active);

        try {
            $this->change($user, CoachCapability::Deactivate, ['status_revision' => 1, 'reason' => 'x']);
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $e) {
            $this->assertSame([CoachRules::UNKNOWN_KEY_MESSAGE], $e->errors()['status_revision']);
            $this->assertSame([CoachRules::UNKNOWN_KEY_MESSAGE], $e->errors()['reason']);
        }

        $this->assertSame(ParticipationStatus::Active, $this->profileOf($user)->participation_status);
    }

    public function test_a_stale_pause_after_a_newer_pause_and_resume_is_refused(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $loaded = $this->profileOf($user)->status_revision;
        $this->change($user, CoachCapability::Pause);
        $this->change($user, CoachCapability::Resume);

        $this->assertRejectedWithoutWrites($user, 409, self::STALE,
            fn () => $this->change($user, CoachCapability::Pause, ['status_revision' => $loaded]));

        $this->assertSame(ParticipationStatus::Active, $this->profileOf($user)->participation_status);
    }

    public function test_a_stale_deactivate_permitted_by_the_committed_status_is_accepted(): void
    {
        // The documented residual of research R5: Deactivate is evaluated against the committed status.
        $user = $this->makeCoach(CoachState::Active);
        $this->change($user, CoachCapability::Pause);
        $this->change($user, CoachCapability::Resume);

        $profile = $this->change($user, CoachCapability::Deactivate);

        $this->assertSame(ParticipationStatus::Deactivated, $profile->participation_status);
        $this->assertSame([StatusEventType::Paused, StatusEventType::Resumed, StatusEventType::Deactivated], $this->eventsOf($user));
    }

    public function test_pause_committed_before_deactivate_ends_deactivated(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $prepared = ['status_revision' => $this->profileOf($user)->status_revision];

        $this->change($user, CoachCapability::Pause, $prepared);
        $profile = $this->change($user, CoachCapability::Deactivate);

        $this->assertSame(ParticipationStatus::Deactivated, $profile->participation_status);
        $this->assertSame([StatusEventType::Paused, StatusEventType::Deactivated], $this->eventsOf($user));
    }

    public function test_deactivate_committed_before_pause_ends_deactivated(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $prepared = ['status_revision' => $this->profileOf($user)->status_revision];

        $this->change($user, CoachCapability::Deactivate);
        $this->assertRejectedWithoutWrites($user, 409, self::STALE,
            fn () => $this->change($user, CoachCapability::Pause, $prepared));

        $this->assertSame(ParticipationStatus::Deactivated, $this->profileOf($user)->participation_status);
        $this->assertSame([StatusEventType::Deactivated], $this->eventsOf($user));
    }

    public function test_of_two_resumes_with_the_same_token_exactly_one_commits(): void
    {
        $user = $this->makeCoach(CoachState::Paused);
        $prepared = ['status_revision' => $this->profileOf($user)->status_revision];

        $this->change($user, CoachCapability::Resume, $prepared);
        $this->assertRejectedWithoutWrites($user, 409, self::STALE,
            fn () => $this->change($user, CoachCapability::Resume, $prepared));

        $this->assertSame([StatusEventType::Resumed], $this->eventsOf($user));
    }

    public function test_a_stale_reactivate_after_a_newer_reactivate_and_deactivate_is_refused(): void
    {
        $user = $this->makeCoach(CoachState::Deactivated);
        $prepared = ['status_revision' => $this->profileOf($user)->status_revision];
        $this->change($user, CoachCapability::Reactivate, $prepared);
        $this->change($user, CoachCapability::Deactivate);

        $this->assertRejectedWithoutWrites($user, 409, self::STALE,
            fn () => $this->change($user, CoachCapability::Reactivate, $prepared));
    }

    // ─── Eligibility ─────────────────────────────────────────────────────────

    public function test_resume_and_reactivate_require_eligibility(): void
    {
        foreach ([[CoachState::Paused, CoachCapability::Resume], [CoachState::Deactivated, CoachCapability::Reactivate]] as [$state, $action]) {
            $user = $this->makeCoach($state);
            $this->removeFromCoachAllowlist($user);

            $this->assertRejectedWithoutWrites($user, 403, self::DENIED, fn () => $this->change($user, $action));
        }
    }

    public function test_pause_and_deactivate_are_allowed_without_eligibility(): void
    {
        $user = $this->makeCoach(CoachState::Ineligible);

        $this->assertSame(ParticipationStatus::Paused, $this->change($user, CoachCapability::Pause)->participation_status);
        $this->assertSame(ParticipationStatus::Deactivated, $this->change($user, CoachCapability::Deactivate)->participation_status);
    }

    public function test_the_token_is_checked_before_eligibility_and_eligibility_before_the_transition(): void
    {
        $user = $this->makeCoach(CoachState::Paused);
        $this->removeFromCoachAllowlist($user);

        $this->assertRejectedWithoutWrites($user, 409, self::STALE,
            fn () => $this->change($user, CoachCapability::Resume, ['status_revision' => 99]));
        $this->assertRejectedWithoutWrites($user, 403, self::DENIED,
            fn () => $this->change($user, CoachCapability::Reactivate));
    }

    public function test_eligibility_is_read_from_the_locked_account_row(): void
    {
        $user = $this->makeCoach(CoachState::Paused);
        User::query()->whereKey($user->id)->update(['email' => 'coach-not-designated@example.com']);

        $this->assertRejectedWithoutWrites($user, 403, self::DENIED, fn () => $this->change($user, CoachCapability::Resume));
    }

    // ─── Restriction, account status and states without a profile ───────────

    public function test_every_action_is_refused_while_restricted_before_any_token_check(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $this->restrict($user);

        foreach (CoachCapability::cases() as $action) {
            if (! $action->isLifecycleTransition()) {
                continue;
            }

            foreach ([null, ['status_revision' => 99]] as $input) {
                $input = $action === CoachCapability::Deactivate ? [] : $input;
                $this->assertRejectedWithoutWrites($user, 403, self::DENIED, fn () => $this->change($user, $action, $input));
            }
        }

        $this->assertSame(ParticipationStatus::Active, $this->profileOf($user)->participation_status);
    }

    public function test_a_restriction_committed_first_defeats_a_pending_resume(): void
    {
        // Plan S5: the restriction commits first; the Resume prepared before it is refused (403), and after a lift
        // its token is stale.
        $user = $this->makeCoach(CoachState::Paused);
        $prepared = ['status_revision' => $this->profileOf($user)->status_revision];
        $this->restrict($user);

        $this->assertRejectedWithoutWrites($user, 403, self::DENIED,
            fn () => $this->change($user, CoachCapability::Resume, $prepared));

        $this->app->make(CoachRestrictionService::class)->lift($this->profileOf($user), CoachActorType::Administrator);
        $this->assertRejectedWithoutWrites($user, 409, self::STALE,
            fn () => $this->change($user, CoachCapability::Resume, $prepared));
    }

    public function test_a_restriction_written_after_loading_is_read_from_the_locked_profile_row(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        CoachProfile::query()->where('user_id', $user->id)->update(['restricted_at' => now()]);

        $this->assertRejectedWithoutWrites($user, 403, self::DENIED, fn () => $this->change($user, CoachCapability::Pause));
    }

    public function test_states_without_a_profile_are_refused(): void
    {
        foreach ([CoachState::None, CoachState::Draft] as $state) {
            $user = $this->makeCoach($state);

            foreach ([CoachCapability::Pause, CoachCapability::Resume, CoachCapability::Reactivate] as $action) {
                $this->assertCoachError(403, self::DENIED, fn () => $this->change($user, $action, ['status_revision' => 1]));
            }
            $this->assertCoachError(403, self::DENIED, fn () => $this->change($user, CoachCapability::Deactivate, []));
        }

        $this->assertSame(0, CoachStatusEvent::query()->count());
    }

    public function test_an_account_that_is_not_active_is_refused_from_the_locked_row(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        User::query()->whereKey($user->id)->update(['status' => 'suspended']);

        $this->assertRejectedWithoutWrites($user, 403, "This account can't be used right now.",
            fn () => $this->change($user, CoachCapability::Deactivate));
    }

    public function test_the_lifecycle_status_after_each_transition(): void
    {
        $user = $this->makeCoach(CoachState::Active);

        $this->assertSame(CoachLifecycleStatus::Paused, $this->change($user, CoachCapability::Pause)->lifecycleStatus());
        $this->assertSame(CoachLifecycleStatus::Deactivated, $this->change($user, CoachCapability::Deactivate)->lifecycleStatus());
        $this->assertSame(CoachLifecycleStatus::Active, $this->change($user, CoachCapability::Reactivate)->lifecycleStatus());
        $this->assertSame(4, $this->profileOf($user)->status_revision, 'Three transitions from status_revision 1.');
        $this->assertCount(3, $this->eventsOf($user));
    }
}
