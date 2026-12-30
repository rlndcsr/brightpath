<?php

namespace Tests\Unit\Coach;

use App\Coach\CoachAccess;
use App\Coach\CoachException;
use App\Coach\CoachStanding;
use App\Enums\CoachCapability;
use App\Enums\CoachState;
use App\Enums\ParticipationStatus;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;
use UnexpectedValueException;

/**
 * CoachAccess: effective state and the capability matrix (data-model §7; research R4, R5, R6; contracts §0.4, §7;
 * TR-027 state level; FR-079, FR-083, FR-087, FR-102, FR-103).
 *
 * Resolution order: account status, restriction, profile or draft, deactivated, eligibility, participation.
 * Lifecycle checks run restriction (403), then eligibility for Resume and Reactivate (403), then the transition
 * permitted from the committed status (409); the status_revision check sits between the first two, in the action.
 */
class CoachAccessTest extends TestCase
{
    use InteractsWithCoach, RefreshDatabase;

    /** Denial codes used in the matrix below: [status, exact message] (contracts §0.4). */
    private const CODES = [
        '403' => [403, "This isn't available for your Coach profile right now."],
        '403a' => [403, "Coach activation isn't available yet. Your draft is saved."],
        '403pp' => [403, 'Your Coach participation is paused. Resume it to publish services.'],
        '404d' => [404, 'No onboarding draft found.'],
        '404p' => [404, 'No Coach profile found.'],
        '404ph' => [404, 'Photo not found.'],
        '409d' => [409, 'You already have an onboarding draft.'],
        '409p' => [409, 'You already have a Coach profile.'],
        '409t' => [409, "This change can't be made from your current status."],
    ];

    /** Capability order of each matrix row below. */
    private const COLUMNS = [
        'start_onboarding', 'view_draft', 'save_draft', 'manage_draft_photo', 'discard_draft', 'activate',
        'view_dashboard', 'view_completeness', 'view_checklist', 'view_verification',
        'view_profile', 'view_photo', 'view_status', 'edit_profile', 'manage_profile_photo',
        'pause', 'deactivate', 'resume', 'reactivate',
        // Feature 004 FR-006.
        'view_services', 'manage_services', 'publish_services',
    ];

    /**
     * Every state variant × capability (data-model §7). "ok" is allowed; anything else is a key of CODES.
     *
     * @return array<string, array{string, bool, list<string>, CoachState}>
     */
    public static function matrix(): array
    {
        $profileOnly = ['409p', '409p', '409p', '409p', '409p', '409p'];
        $dashboard = ['ok', 'ok', 'ok', 'ok'];
        $dashboardDenied = ['403', '403', '403', '403'];

        return [
            'none' => ['none', false, [
                'ok', '404d', '404d', '404d', '404d', '404d',
                '404p', '404p', '404p', '404p',
                '404p', '404ph', 'ok', '403', '403',
                '403', '403', '403', '403',
                '404p', '404p', '404p',
            ], CoachState::None],
            'none, eligible' => ['none', true, [
                'ok', '404d', '404d', '404d', '404d', '404d',
                '404p', '404p', '404p', '404p',
                '404p', '404ph', 'ok', '403', '403',
                '403', '403', '403', '403',
                '404p', '404p', '404p',
            ], CoachState::None],
            'draft, eligible' => ['draft', true, [
                '409d', 'ok', 'ok', 'ok', 'ok', 'ok',
                '404p', '404p', '404p', '404p',
                '404p', 'ok', 'ok', '403', '403',
                '403', '403', '403', '403',
                '404p', '404p', '404p',
            ], CoachState::Draft],
            'draft, not eligible' => ['draft', false, [
                '409d', 'ok', 'ok', 'ok', 'ok', '403a',
                '404p', '404p', '404p', '404p',
                '404p', 'ok', 'ok', '403', '403',
                '403', '403', '403', '403',
                '404p', '404p', '404p',
            ], CoachState::Draft],
            'active' => ['active', true, [
                ...$profileOnly, ...$dashboard,
                'ok', 'ok', 'ok', 'ok', 'ok',
                'ok', 'ok', '409t', '409t',
                'ok', 'ok', 'ok',
            ], CoachState::Active],
            'paused' => ['paused', true, [
                ...$profileOnly, ...$dashboard,
                'ok', 'ok', 'ok', 'ok', 'ok',
                '409t', 'ok', 'ok', '409t',
                'ok', 'ok', '403pp',
            ], CoachState::Paused],
            'deactivated, eligible' => ['deactivated', true, [
                ...$profileOnly, ...$dashboardDenied,
                'ok', 'ok', 'ok', '403', '403',
                '409t', '409t', '409t', 'ok',
                'ok', '403', '403',
            ], CoachState::Deactivated],
            'deactivated, not eligible' => ['deactivated', false, [
                ...$profileOnly, ...$dashboardDenied,
                'ok', 'ok', 'ok', '403', '403',
                '409t', '409t', '403', '403',
                'ok', '403', '403',
            ], CoachState::Deactivated],
            'suspended over active' => ['suspended-active', true, [
                ...$profileOnly, ...$dashboardDenied,
                'ok', 'ok', 'ok', '403', '403',
                '403', '403', '403', '403',
                'ok', '403', '403',
            ], CoachState::Suspended],
            'suspended over paused' => ['suspended-paused', true, [
                ...$profileOnly, ...$dashboardDenied,
                'ok', 'ok', 'ok', '403', '403',
                '403', '403', '403', '403',
                'ok', '403', '403',
            ], CoachState::Suspended],
            'suspended over deactivated' => ['suspended-deactivated', true, [
                ...$profileOnly, ...$dashboardDenied,
                'ok', 'ok', 'ok', '403', '403',
                '403', '403', '403', '403',
                'ok', '403', '403',
            ], CoachState::Suspended],
            'suspended, not eligible' => ['suspended-active', false, [
                ...$profileOnly, ...$dashboardDenied,
                'ok', 'ok', 'ok', '403', '403',
                '403', '403', '403', '403',
                'ok', '403', '403',
            ], CoachState::Suspended],
            'ineligible over active' => ['active', false, [
                ...$profileOnly, ...$dashboardDenied,
                'ok', 'ok', 'ok', '403', '403',
                'ok', 'ok', '403', '403',
                'ok', '403', '403',
            ], CoachState::Ineligible],
            'ineligible over paused' => ['paused', false, [
                ...$profileOnly, ...$dashboardDenied,
                'ok', 'ok', 'ok', '403', '403',
                '409t', 'ok', '403', '403',
                'ok', '403', '403',
            ], CoachState::Ineligible],
        ];
    }

    private function access(): CoachAccess
    {
        return app(CoachAccess::class);
    }

    /**
     * In-memory rows for a variant: "none", "draft", a participation status, or "suspended-<participation>".
     *
     * @return array{User, ?CoachProfile, ?CoachOnboardingDraft}
     */
    private function rows(string $variant, bool $eligible, array $userAttributes = []): array
    {
        $user = User::factory()->make(array_merge(['email' => 'coach-a@example.com'], $userAttributes));
        $user->id = 1001;

        if ($eligible) {
            $this->enableCoachActivation($user);
        }

        if ($variant === 'none') {
            return [$user, null, null];
        }

        if ($variant === 'draft') {
            $draft = new CoachOnboardingDraft;
            $draft->setRawAttributes(['user_id' => $user->id]);

            return [$user, null, $draft];
        }

        $restricted = str_starts_with($variant, 'suspended-');

        return [$user, $this->profile($user, $restricted ? substr($variant, 10) : $variant, $restricted), null];
    }

    private function profile(User $user, ?string $participation, bool $restricted = false, string $basis = 'development'): CoachProfile
    {
        $profile = new CoachProfile;
        $profile->setRawAttributes([
            'user_id' => $user->id,
            'participation_status' => $participation,
            'restricted_at' => $restricted ? now()->toDateTimeString() : null,
            'activation_basis' => $basis,
            'status_revision' => 3,
        ]);

        return $profile;
    }

    private function standing(string $variant, bool $eligible): CoachStanding
    {
        [$user, $profile, $draft] = $this->rows($variant, $eligible);

        return $this->access()->stateFor($user, $profile, $draft);
    }

    #[DataProvider('matrix')]
    public function test_every_capability_cell_of_the_matrix(string $variant, bool $eligible, array $expected, CoachState $state): void
    {
        $this->assertCount(count(self::COLUMNS), $expected);
        $this->assertCount(count(CoachCapability::cases()), self::COLUMNS, 'Every capability has a column.');

        $standing = $this->standing($variant, $eligible);
        $this->assertSame($state, $standing->state);

        foreach (self::COLUMNS as $i => $column) {
            $capability = CoachCapability::from($column);
            $denial = $this->access()->denial($standing, $capability);

            if ($expected[$i] === 'ok') {
                $this->assertNull($denial, "{$column} should be allowed.");
                $this->assertTrue($this->access()->allows($standing, $capability), $column);
                $this->access()->require($standing, $capability);

                continue;
            }

            [$status, $message] = self::CODES[$expected[$i]];
            $this->assertInstanceOf(CoachException::class, $denial, "{$column} should be denied.");
            $this->assertSame($status, $denial->getStatusCode(), $column);
            $this->assertSame($message, $denial->getMessage(), $column);
            $this->assertFalse($this->access()->allows($standing, $capability), $column);

            try {
                $this->access()->require($standing, $capability);
                $this->fail("require({$column}) should throw.");
            } catch (CoachException $e) {
                $this->assertSame($status, $e->getStatusCode(), $column);
                $this->assertSame($message, $e->getMessage(), $column);
            }
        }
    }

    #[DataProvider('matrix')]
    public function test_no_state_is_eligible_for_future_discovery(string $variant, bool $eligible, array $expected, CoachState $state): void
    {
        $this->assertFalse($this->access()->eligibleForFutureDiscovery($this->standing($variant, $eligible)));
    }

    /**
     * @return array<string, array{string, bool, array<string, bool>}>
     */
    public static function capabilityFlags(): array
    {
        $none = [
            'start_onboarding' => false, 'edit_draft' => false, 'activate' => false,
            'view_dashboard' => false, 'view_profile' => false, 'edit_profile' => false, 'manage_photo' => false,
            'pause' => false, 'resume' => false, 'deactivate' => false, 'reactivate' => false,
            'view_services' => false, 'manage_services' => false, 'publish_services' => false,
        ];

        return [
            'none' => ['none', true, array_merge($none, ['start_onboarding' => true])],
            'draft, eligible' => ['draft', true, array_merge($none, ['edit_draft' => true, 'activate' => true, 'manage_photo' => true])],
            'draft, not eligible' => ['draft', false, array_merge($none, ['edit_draft' => true, 'manage_photo' => true])],
            'active' => ['active', true, array_merge($none, [
                'view_dashboard' => true, 'view_profile' => true, 'edit_profile' => true, 'manage_photo' => true,
                'pause' => true, 'deactivate' => true,
                'view_services' => true, 'manage_services' => true, 'publish_services' => true,
            ])],
            'paused' => ['paused', true, array_merge($none, [
                'view_dashboard' => true, 'view_profile' => true, 'edit_profile' => true, 'manage_photo' => true,
                'resume' => true, 'deactivate' => true, 'view_services' => true, 'manage_services' => true,
            ])],
            'deactivated, eligible' => ['deactivated', true, array_merge($none, ['view_profile' => true, 'reactivate' => true, 'view_services' => true])],
            'deactivated, not eligible' => ['deactivated', false, array_merge($none, ['view_profile' => true, 'view_services' => true])],
            'suspended' => ['suspended-active', true, array_merge($none, ['view_profile' => true, 'view_services' => true])],
            'ineligible over active' => ['active', false, array_merge($none, [
                'view_profile' => true, 'pause' => true, 'deactivate' => true, 'view_services' => true,
            ])],
            'ineligible over paused' => ['paused', false, array_merge($none, ['view_profile' => true, 'deactivate' => true, 'view_services' => true])],
        ];
    }

    #[DataProvider('capabilityFlags')]
    public function test_the_contract_capability_flags_per_state(string $variant, bool $eligible, array $flags): void
    {
        $this->assertSame($flags, $this->access()->capabilities($this->standing($variant, $eligible)));
    }

    public function test_the_suspended_flags_show_only_the_read_only_views(): void
    {
        $flags = $this->access()->capabilities($this->standing('suspended-paused', true));

        $this->assertSame(['view_profile', 'view_services'], array_keys(array_filter($flags)));
    }

    // --- Resolution order -------------------------------------------------------------------------------------

    public function test_an_inactive_account_wins_over_every_coach_state(): void
    {
        foreach (['none', 'draft', 'active', 'suspended-active'] as $variant) {
            [$user, $profile, $draft] = $this->rows($variant, true, ['status' => 'suspended']);

            try {
                $this->access()->stateFor($user, $profile, $draft);
                $this->fail("{$variant}: an inactive account must be refused.");
            } catch (CoachException $e) {
                $this->assertSame(403, $e->getStatusCode());
                $this->assertSame("This account can't be used right now.", $e->getMessage());
            }
        }
    }

    public function test_an_unknown_account_status_is_refused(): void
    {
        [$user, $profile] = $this->rows('active', true, ['status' => 'frozen']);

        $this->expectException(CoachException::class);
        $this->access()->stateFor($user, $profile);
    }

    public function test_a_restriction_wins_over_participation_and_eligibility(): void
    {
        foreach (['active', 'paused', 'deactivated'] as $participation) {
            foreach ([true, false] as $eligible) {
                $standing = $this->standing("suspended-{$participation}", $eligible);
                $this->assertSame(CoachState::Suspended, $standing->state, $participation);
            }
        }
    }

    public function test_a_restriction_over_an_unknown_participation_status_is_still_suspended(): void
    {
        [$user] = $this->rows('none', true);

        $standing = $this->access()->stateFor($user, $this->profile($user, 'legacy', restricted: true));

        $this->assertSame(CoachState::Suspended, $standing->state);
    }

    public function test_a_profile_wins_over_a_draft(): void
    {
        [$user, $profile] = $this->rows('active', true);
        $draft = new CoachOnboardingDraft;
        $draft->setRawAttributes(['user_id' => $user->id]);

        $this->assertSame(CoachState::Active, $this->access()->stateFor($user, $profile, $draft)->state);
    }

    public function test_deactivated_wins_over_missing_eligibility(): void
    {
        $this->assertSame(CoachState::Deactivated, $this->standing('deactivated', false)->state);
    }

    public function test_active_or_paused_without_eligibility_is_ineligible_and_keeps_the_persisted_status(): void
    {
        foreach (['active' => ParticipationStatus::Active, 'paused' => ParticipationStatus::Paused] as $variant => $status) {
            $standing = $this->standing($variant, false);

            $this->assertSame(CoachState::Ineligible, $standing->state);
            $this->assertSame($status, $standing->participation);
            $this->assertSame($status, $standing->profile->participation_status);
        }
    }

    public function test_restoring_eligibility_restores_the_state_without_a_transition(): void
    {
        [$user, $profile] = $this->rows('paused', false);
        $this->assertSame(CoachState::Ineligible, $this->access()->stateFor($user, $profile)->state);

        $this->enableCoachActivation($user);
        $this->assertSame(CoachState::Paused, $this->access()->stateFor($user, $profile)->state);
        $this->assertSame(3, $profile->status_revision);
    }

    public function test_a_production_basis_profile_is_ineligible(): void
    {
        [$user] = $this->rows('none', true);

        $standing = $this->access()->stateFor($user, $this->profile($user, 'active', basis: 'production'));

        $this->assertSame(CoachState::Ineligible, $standing->state);
    }

    public function test_an_unknown_participation_status_fails_closed(): void
    {
        [$user] = $this->rows('none', true);

        $this->expectException(UnexpectedValueException::class);
        $this->access()->stateFor($user, $this->profile($user, 'legacy'));
    }

    public function test_rows_of_another_account_are_refused(): void
    {
        [$user] = $this->rows('none', true);
        $other = User::factory()->make();
        $other->id = 2002;

        try {
            $this->access()->stateFor($user, $this->profile($other, 'active'));
            $this->fail('A profile of another account must be refused.');
        } catch (LogicException) {
        }

        $draft = new CoachOnboardingDraft;
        $draft->setRawAttributes(['user_id' => $other->id]);

        $this->expectException(LogicException::class);
        $this->access()->stateFor($user, null, $draft);
    }

    public function test_eligibility_is_reported_for_none_and_draft(): void
    {
        // Not-eligible first: enabling the exception persists in memory for the rest of the test.
        $this->assertFalse($this->standing('none', false)->eligible);
        $this->assertFalse($this->standing('draft', false)->eligible);
        $this->assertTrue($this->standing('none', true)->eligible);
        $this->assertTrue($this->standing('draft', true)->eligible);
    }

    // --- state() and stateFor() with persisted rows -----------------------------------------------------------

    public function test_state_reads_each_persisted_state(): void
    {
        foreach (CoachState::cases() as $state) {
            $user = $this->makeCoach($state);

            $this->assertSame($state, $this->access()->state($user)->state, $state->value);
        }
    }

    public function test_state_for_uses_the_passed_locked_rows_not_the_middleware_user(): void
    {
        $middlewareUser = $this->makeCoach(CoachState::Active);
        $profile = $middlewareUser->coachProfile;

        // Another request changes the account after the middleware loaded it.
        User::query()->whereKey($middlewareUser->id)->update(['email' => 'coach-renamed@example.com']);
        $locked = User::query()->whereKey($middlewareUser->id)->first();

        $this->assertSame(CoachState::Active, $this->access()->stateFor($middlewareUser, $profile)->state);
        $this->assertSame(CoachState::Ineligible, $this->access()->stateFor($locked, $profile)->state);

        User::query()->whereKey($middlewareUser->id)->update(['status' => 'suspended']);
        $locked = User::query()->whereKey($middlewareUser->id)->first();

        $this->expectException(CoachException::class);
        $this->access()->stateFor($locked, $profile);
    }

    public function test_state_for_uses_the_passed_profile_row(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $stale = $user->coachProfile;

        CoachProfile::query()->whereKey($stale->id)->update(['restricted_at' => now()]);
        $locked = CoachProfile::query()->whereKey($stale->id)->first();

        $this->assertSame(CoachState::Active, $this->access()->stateFor($user, $stale)->state);
        $this->assertSame(CoachState::Suspended, $this->access()->stateFor($user, $locked)->state);
    }

    public function test_state_never_writes(): void
    {
        $user = $this->makeCoach(CoachState::Paused);
        $before = $user->coachProfile->getAttributes();

        $this->access()->state($user);
        $this->disableCoachActivationFlag();
        $this->access()->state($user);

        $this->assertSame($before, $user->coachProfile()->first()->getAttributes());
        $this->assertSame(0, $user->coachProfile->statusEvents()->count());
    }
}
