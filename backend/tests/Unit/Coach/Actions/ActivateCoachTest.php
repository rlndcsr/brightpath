<?php

namespace Tests\Unit\Coach\Actions;

use App\Coach\Actions\ActivateCoach;
use App\Coach\Actions\DiscardOnboardingDraft;
use App\Coach\Actions\SaveOnboardingDraft;
use App\Coach\CoachException;
use App\Coach\Support\CoachRules;
use App\Enums\ActivationBasis;
use App\Enums\CoachActorType;
use App\Enums\CoachLifecycleStatus;
use App\Enums\CoachPhotoState;
use App\Enums\CoachState;
use App\Enums\CoachStatusEvent as StatusEventType;
use App\Enums\ParticipationStatus;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachPhoto;
use App\Models\CoachProfile;
use App\Models\CoachStatusEvent;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * Initial activation at the domain level (TR-004; FR-038 to FR-042; FR-109 cases 4 and 5; plan S1, S2).
 *
 * Check order inside the locked transaction: profile (409), no draft (404), stale token (409), account status and
 * eligibility from the locked row (403), the strict rules on the SAVED draft (422). SQLite proves the logic and the
 * atomicity; the concurrent races are proven only by the MySQL worker harness (T044).
 */
class ActivateCoachTest extends TestCase
{
    use InteractsWithCoach, RefreshDatabase;

    private function activate(User $user, ?array $input = null): CoachProfile
    {
        return $this->app->make(ActivateCoach::class)->handle($user, $input ?? $this->tokens($user));
    }

    private function tokens(User $user, array $overrides = []): array
    {
        $draft = $this->draftOf($user);

        return array_merge(['draft_id' => $draft->public_id, 'revision' => $draft->revision], $overrides);
    }

    private function draftOf(User $user): ?CoachOnboardingDraft
    {
        return CoachOnboardingDraft::query()->where('user_id', $user->id)->first();
    }

    private function profileOf(User $user): ?CoachProfile
    {
        return CoachProfile::query()->where('user_id', $user->id)->first();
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

    /** Nothing created, and the draft kept exactly as it was. */
    private function assertNothingActivated(User $user, array $draftBefore): void
    {
        $this->assertNull($this->profileOf($user));
        $this->assertSame(0, CoachStatusEvent::query()->count());
        $this->assertSame(0, DB::table('coach_profile_languages')->count());
        $this->assertSame(0, DB::table('coach_profile_skills')->count());
        $this->assertSame($draftBefore, $this->draftOf($user)?->getAttributes());
    }

    // ─── Success ─────────────────────────────────────────────────────────────

    public function test_activation_creates_exactly_one_active_profile_from_the_saved_draft(): void
    {
        $user = $this->makeCompleteDraft(data: [
            'experience' => 'Five years of fictional teaching.',
            'portfolio_links' => ['https://example.com/work'],
            'skills' => ['Laravel', 'Web design', 'PHP'],
        ]);

        $profile = $this->activate($user);

        $this->assertSame(1, CoachProfile::query()->count());
        $this->assertSame($user->id, (int) $profile->user_id);
        $this->assertSame(ParticipationStatus::Active, $profile->participation_status);
        $this->assertSame(ActivationBasis::Development, $profile->activation_basis);
        $this->assertNull($profile->restricted_at);
        $this->assertNotNull($profile->activated_at);
        $this->assertSame(1, $profile->revision);
        $this->assertSame(1, $profile->status_revision);

        $this->assertSame('Laravel and web development coach', $profile->headline);
        $this->assertSame('Five years of fictional teaching.', $profile->experience);
        $this->assertNull($profile->education);
        $this->assertSame(['https://example.com/work'], $profile->portfolio_links);
        $this->assertSame(['fil', 'en'], $profile->languages->pluck('language')->all());
        $this->assertSame([0, 1], $profile->languages->pluck('position')->all());
        $this->assertSame(['technology'], $profile->learningAreas->pluck('learning_area')->all());
        $this->assertSame(['Laravel', 'Web design', 'PHP'], $profile->skills->pluck('name')->all());
        $this->assertSame(['laravel', 'web design', 'php'], $profile->skills->pluck('name_key')->all());

        $this->assertNull($this->draftOf($user), 'The draft is consumed.');
    }

    public function test_activation_records_one_activated_event_with_the_basis(): void
    {
        $user = $this->makeCompleteDraft();

        $profile = $this->activate($user);

        $events = CoachStatusEvent::query()->get();
        $this->assertCount(1, $events);
        $event = $events->first();
        $this->assertSame($profile->id, (int) $event->coach_profile_id);
        $this->assertSame(StatusEventType::Activated, $event->event);
        $this->assertNull($event->from_status);
        $this->assertSame(CoachLifecycleStatus::Active, $event->to_status);
        $this->assertSame(ParticipationStatus::Active, $event->participation_status);
        $this->assertSame(CoachActorType::Owner, $event->actor_type);
        $this->assertSame(ActivationBasis::Development, $event->activation_basis);
        $this->assertNull($event->reason_category);
        $this->assertNotNull($event->created_at);
    }

    public function test_empty_portfolio_links_are_stored_as_none(): void
    {
        $user = $this->makeCompleteDraft(data: ['portfolio_links' => []]);

        $this->assertNull($this->activate($user)->portfolio_links);
    }

    public function test_the_draft_photo_moves_to_the_profile_and_other_staged_photos_are_retired(): void
    {
        $user = $this->makeCompleteDraft();
        $photo = $this->makePhoto($user);
        $this->app->make(SaveOnboardingDraft::class)->handle($user,
            ['draft_id' => $this->draftOf($user)->public_id, 'revision' => 1, 'step' => 4, 'photo_id' => $photo->public_id]);
        $unused = $this->makePhoto($user);

        $profile = $this->activate($user);

        $this->assertSame($photo->id, (int) $profile->photo_id);
        $this->assertPhotoState($photo, CoachPhotoState::Attached);
        $this->assertPhotoRetired($unused);
        $this->assertSame(0, CoachOnboardingDraft::query()->where('photo_id', $photo->id)->count(),
            'After activation the photo is referenced only by the profile.');
    }

    public function test_activation_does_not_touch_email_verification(): void
    {
        $user = $this->makeCompleteDraft();
        $before = User::query()->find($user->id)->getAttributes();

        $this->activate($user);

        $this->assertSame($before, User::query()->find($user->id)->getAttributes());
    }

    // ─── Check order ─────────────────────────────────────────────────────────

    public function test_a_profile_is_checked_first(): void
    {
        foreach ([CoachState::Active, CoachState::Deactivated, CoachState::Suspended, CoachState::Ineligible] as $state) {
            $user = $this->makeCoach($state);

            $this->assertCoachError(409, 'You already have a Coach profile.',
                fn () => $this->activate($user, ['draft_id' => '01JF8XZ5AAAAAAAAAAAAAAAAAA', 'revision' => 7]));
        }

        $this->assertSame(4, CoachProfile::query()->count());
        $this->assertSame(0, CoachStatusEvent::query()->count());
    }

    public function test_no_draft_is_not_found(): void
    {
        $user = $this->makeCoach(CoachState::None);
        $this->enableCoachActivation($user);

        $this->assertCoachError(404, 'No onboarding draft found.',
            fn () => $this->activate($user, ['draft_id' => '01JF8XZ5AAAAAAAAAAAAAAAAAA', 'revision' => 1]));
        $this->assertNull($this->profileOf($user));
    }

    public function test_stale_tokens_are_checked_before_eligibility(): void
    {
        $user = $this->makeCompleteDraft(eligible: false);
        $before = $this->draftOf($user)->getAttributes();

        foreach ([['revision' => 2], ['draft_id' => '01JF8XZ5AAAAAAAAAAAAAAAAAA']] as $stale) {
            $this->assertCoachError(409, 'This was changed somewhere else. Load the latest version and try again.',
                fn () => $this->activate($user, $this->tokens($user, $stale)));
        }

        $this->assertNothingActivated($user, $before);
    }

    public function test_an_ineligible_account_keeps_its_draft(): void
    {
        $user = $this->makeCompleteDraft(eligible: false);
        $before = $this->draftOf($user)->getAttributes();

        $this->assertCoachError(403, "Coach activation isn't available yet. Your draft is saved.", fn () => $this->activate($user));

        $this->assertNothingActivated($user, $before);
    }

    public function test_eligibility_is_checked_before_the_saved_data(): void
    {
        $user = $this->makeCoachAccount();
        CoachOnboardingDraft::factory()->for($user)->create();
        $before = $this->draftOf($user)->getAttributes();

        $this->assertCoachError(403, "Coach activation isn't available yet. Your draft is saved.", fn () => $this->activate($user));

        $this->assertNothingActivated($user, $before);
    }

    public function test_every_missing_development_condition_denies_activation(): void
    {
        $cases = [
            'flag off' => fn () => $this->disableCoachActivationFlag(),
            'not allowlisted' => fn (User $user) => $this->removeFromCoachAllowlist($user),
            'testing environment' => fn () => $this->setEnvironment('testing'),
            'staging environment' => fn () => $this->setEnvironment('staging'),
            'production environment' => fn () => $this->setEnvironment('production'),
        ];

        foreach ($cases as $case => $change) {
            $user = $this->makeCompleteDraft();
            $change($user);
            $before = $this->draftOf($user)->getAttributes();

            $this->assertCoachError(403, "Coach activation isn't available yet. Your draft is saved.",
                fn () => $this->activate($user));
            $this->assertNothingActivated($user, $before);

            $this->enableCoachActivation();
        }
    }

    public function test_account_status_is_rechecked_from_the_locked_row(): void
    {
        $user = $this->makeCompleteDraft();
        $before = $this->draftOf($user)->getAttributes();
        User::query()->whereKey($user->id)->update(['status' => 'suspended']);

        $this->assertCoachError(403, "This account can't be used right now.", fn () => $this->activate($user));

        $this->assertNothingActivated($user, $before);
    }

    public function test_eligibility_is_rechecked_from_the_locked_row(): void
    {
        $user = $this->makeCompleteDraft();
        $before = $this->draftOf($user)->getAttributes();
        // The middleware's instance still carries the allowlisted email; the locked row does not (M-2).
        User::query()->whereKey($user->id)->update(['email' => 'coach-not-designated@example.com']);

        $this->assertCoachError(403, "Coach activation isn't available yet. Your draft is saved.", fn () => $this->activate($user));

        $this->assertNothingActivated($user, $before);
    }

    public function test_the_strict_rules_apply_to_the_saved_draft(): void
    {
        $user = $this->makeCompleteDraft(data: ['introduction' => 'Too short', 'skills' => []]);
        $before = $this->draftOf($user)->getAttributes();

        try {
            $this->activate($user);
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $e) {
            $this->assertSame(['Use 40 to 600 characters for your introduction.'], $e->errors()['fields.introduction']);
            $this->assertSame(['Add at least one skill.'], $e->errors()['fields.skills']);
        }

        $this->assertNothingActivated($user, $before);
    }

    public function test_request_content_never_replaces_the_saved_draft(): void
    {
        $user = $this->makeCompleteDraft(data: ['headline' => null]);

        try {
            $this->activate($user, $this->tokens($user, ['fields' => ['headline' => 'Sent with activation']]));
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $e) {
            $this->assertSame([CoachRules::UNKNOWN_KEY_MESSAGE], $e->errors()['fields']);
        }

        $this->assertNull($this->profileOf($user));
    }

    public function test_the_tokens_are_required_and_protected_keys_are_rejected(): void
    {
        $user = $this->makeCompleteDraft();

        try {
            $this->activate($user, ['activation_basis' => 'production', 'participation_status' => 'active']);
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $e) {
            $this->assertSame([CoachRules::RELOAD_MESSAGE], $e->errors()['draft_id']);
            $this->assertSame([CoachRules::RELOAD_MESSAGE], $e->errors()['revision']);
            $this->assertSame([CoachRules::UNKNOWN_KEY_MESSAGE], $e->errors()['activation_basis']);
            $this->assertSame([CoachRules::UNKNOWN_KEY_MESSAGE], $e->errors()['participation_status']);
        }

        $this->assertNull($this->profileOf($user));
    }

    // ─── Atomicity, repeats and the discard race ─────────────────────────────

    public function test_an_injected_failure_creates_nothing_and_keeps_the_draft_and_photos(): void
    {
        $user = $this->makeCompleteDraft();
        $photo = $this->makePhoto($user);
        $this->app->make(SaveOnboardingDraft::class)->handle($user,
            ['draft_id' => $this->draftOf($user)->public_id, 'revision' => 1, 'step' => 4, 'photo_id' => $photo->public_id]);
        $staged = $this->makePhoto($user);
        $before = $this->draftOf($user)->getAttributes();

        Event::listen('eloquent.creating: '.CoachStatusEvent::class, function () {
            throw new RuntimeException('Injected failure.');
        });

        try {
            $this->activate($user);
            $this->fail('Expected the injected failure.');
        } catch (RuntimeException $e) {
            $this->assertSame('Injected failure.', $e->getMessage());
        }

        $this->assertNothingActivated($user, $before);
        $this->assertPhotoState($photo, CoachPhotoState::Attached);
        $this->assertPhotoState($staged, CoachPhotoState::Staged);
        $this->assertSame(0, DB::table('coach_profile_learning_areas')->count());
    }

    public function test_a_repeat_activation_creates_nothing_new(): void
    {
        $user = $this->makeCompleteDraft();
        $tokens = $this->tokens($user);
        $this->activate($user, $tokens);

        $this->assertCoachError(409, 'You already have a Coach profile.', fn () => $this->activate($user, $tokens));

        $this->assertSame(1, CoachProfile::query()->count());
        $this->assertSame(1, CoachStatusEvent::query()->count());
    }

    public function test_activation_then_discard_has_exactly_one_outcome(): void
    {
        $user = $this->makeCompleteDraft();
        $tokens = $this->tokens($user);

        $this->activate($user, $tokens);
        $this->assertCoachError(409, 'You already have a Coach profile.',
            fn () => $this->app->make(DiscardOnboardingDraft::class)->handle($user, $tokens));

        $this->assertNotNull($this->profileOf($user));
    }

    public function test_discard_then_activation_has_exactly_one_outcome(): void
    {
        $user = $this->makeCompleteDraft();
        $tokens = $this->tokens($user);

        $this->app->make(DiscardOnboardingDraft::class)->handle($user, $tokens);
        $this->assertCoachError(404, 'No onboarding draft found.', fn () => $this->activate($user, $tokens));

        $this->assertNull($this->profileOf($user));
        $this->assertNull($this->draftOf($user));
    }

    public function test_the_basis_cannot_be_changed_after_activation(): void
    {
        $user = $this->makeCompleteDraft();
        $profile = $this->activate($user);

        $profile->activation_basis = ActivationBasis::Production;
        $this->expectException(\LogicException::class);
        $profile->save();
    }

    public function test_the_draft_photo_is_not_discarded_or_purged(): void
    {
        $user = $this->makeCompleteDraft();
        $photo = $this->uploadStagedPhoto($user);
        $this->app->make(SaveOnboardingDraft::class)->handle($user,
            ['draft_id' => $this->draftOf($user)->public_id, 'revision' => 1, 'step' => 4, 'photo_id' => $photo->public_id]);

        $this->activate($user);

        $this->assertPhotoState($photo, CoachPhotoState::Attached);
        $this->assertFileExists($this->photoFile($photo));
        $this->assertSame(1, CoachPhoto::query()->count());
    }
}
