<?php

namespace Tests\Unit\Coach\Actions;

use App\Coach\Actions\CreateOnboardingDraft;
use App\Coach\Actions\DiscardOnboardingDraft;
use App\Coach\Actions\SaveOnboardingDraft;
use App\Coach\CoachException;
use App\Coach\Support\CoachRules;
use App\Enums\CoachPhotoState;
use App\Enums\CoachState;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachPhoto;
use App\Models\CoachProfile;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * The onboarding draft actions at the domain level (TR-003, TR-007 logic; FR-026 to FR-037; FR-109 cases 1 to 3;
 * research R4 and plan S3). Each action runs in one transaction that locks the account row first and decides from
 * the freshly locked rows. SQLite runs these sequentially: this proves the logic, never concurrency (research R4).
 */
class OnboardingDraftActionsTest extends TestCase
{
    use InteractsWithCoach, RefreshDatabase;

    private function create(User $user): CoachOnboardingDraft
    {
        return $this->app->make(CreateOnboardingDraft::class)->handle($user);
    }

    private function save(User $user, array $input): CoachOnboardingDraft
    {
        return $this->app->make(SaveOnboardingDraft::class)->handle($user, $input);
    }

    private function discard(User $user, array $input): void
    {
        $this->app->make(DiscardOnboardingDraft::class)->handle($user, $input);
    }

    private function draftOf(User $user): ?CoachOnboardingDraft
    {
        return CoachOnboardingDraft::query()->where('user_id', $user->id)->first();
    }

    /** The tokens of the user's current draft plus the given input. */
    private function tokens(User $user, array $input = []): array
    {
        $draft = $this->draftOf($user);

        return array_merge(['draft_id' => $draft->public_id, 'revision' => $draft->revision, 'step' => 1], $input);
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
     * @return array<string, list<string>>
     */
    private function validationErrors(Closure $action): array
    {
        try {
            $action();
        } catch (ValidationException $e) {
            return $e->errors();
        }

        $this->fail('Expected a ValidationException.');
    }

    /** A snapshot of the draft row to prove that nothing was written. */
    private function snapshot(User $user): ?array
    {
        return $this->draftOf($user)?->getAttributes();
    }

    // ─── Create ──────────────────────────────────────────────────────────────

    public function test_create_starts_an_empty_draft_for_an_account_without_coach_data(): void
    {
        $user = $this->makeCoach(CoachState::None);

        $draft = $this->create($user);

        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $draft->public_id);
        $this->assertSame(1, $draft->revision);
        $this->assertSame(1, $draft->current_step);
        $this->assertSame(CoachOnboardingDraft::SCHEMA_VERSION, $draft->schema_version);
        $this->assertSame(CoachOnboardingDraft::emptyData(), $draft->data);
        $this->assertNull($draft->photo_id);
        $this->assertSame(1, CoachOnboardingDraft::query()->where('user_id', $user->id)->count());
    }

    public function test_create_refuses_when_a_draft_exists(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $before = $this->snapshot($user);

        $this->assertCoachError(409, 'You already have an onboarding draft.', fn () => $this->create($user));

        $this->assertSame($before, $this->snapshot($user));
        $this->assertSame(1, CoachOnboardingDraft::query()->count());
    }

    public function test_create_refuses_in_every_profile_state(): void
    {
        foreach ([CoachState::Active, CoachState::Paused, CoachState::Deactivated, CoachState::Suspended, CoachState::Ineligible] as $state) {
            $user = $this->makeCoach($state);

            $this->assertCoachError(409, 'You already have a Coach profile.', fn () => $this->create($user));
            $this->assertNull($this->draftOf($user), $state->value);
        }
    }

    public function test_create_decides_from_the_locked_account_row_not_the_given_instance(): void
    {
        $user = $this->makeCoach(CoachState::None);
        User::query()->whereKey($user->id)->update(['status' => 'suspended']);

        $this->assertCoachError(403, "This account can't be used right now.", fn () => $this->create($user));
        $this->assertNull($this->draftOf($user));
    }

    public function test_each_new_draft_has_a_new_generation_identifier(): void
    {
        $user = $this->makeCoach(CoachState::None);
        $first = $this->create($user);
        $this->discard($user, ['draft_id' => $first->public_id, 'revision' => 1]);

        $second = $this->create($user);

        $this->assertNotSame($first->public_id, $second->public_id);
        $this->assertSame(1, $second->revision);
    }

    // ─── Save: tokens and preconditions ──────────────────────────────────────

    public function test_save_requires_the_draft_id_revision_and_step(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $before = $this->snapshot($user);

        $errors = $this->validationErrors(fn () => $this->save($user, ['fields' => ['headline' => 'Coach']]));

        foreach (['draft_id', 'revision', 'step'] as $key) {
            $this->assertSame([CoachRules::RELOAD_MESSAGE], $errors[$key], $key);
        }
        $this->assertSame($before, $this->snapshot($user));
    }

    public function test_save_rejects_malformed_tokens_and_steps(): void
    {
        $user = $this->makeCoach(CoachState::Draft);

        foreach ([['revision' => 'four'], ['revision' => 0], ['step' => 0], ['step' => 5], ['draft_id' => ['x']], ['advance' => 'maybe']] as $bad) {
            $errors = $this->validationErrors(fn () => $this->save($user, $this->tokens($user, $bad)));
            $this->assertSame([CoachRules::RELOAD_MESSAGE], $errors[array_key_first($bad)], json_encode($bad));
        }
    }

    public function test_save_rejects_unknown_and_protected_top_level_keys(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $before = $this->snapshot($user);

        foreach (['user_id', 'id', 'status', 'activation_basis', 'restricted_at', 'current_step'] as $key) {
            $errors = $this->validationErrors(fn () => $this->save($user, $this->tokens($user, [$key => 1])));
            $this->assertSame([CoachRules::UNKNOWN_KEY_MESSAGE], $errors[$key], $key);
        }
        $this->assertSame($before, $this->snapshot($user));
    }

    public function test_save_without_a_draft_is_not_found_and_never_creates_one(): void
    {
        $user = $this->makeCoach(CoachState::None);

        $this->assertCoachError(404, 'No onboarding draft found.', fn () => $this->save($user, [
            'draft_id' => '01JF8XZ5AAAAAAAAAAAAAAAAAA', 'revision' => 1, 'step' => 1, 'fields' => ['headline' => 'Coach'],
        ]));

        $this->assertSame(0, CoachOnboardingDraft::query()->count());
    }

    public function test_an_old_tab_cannot_recreate_a_discarded_draft(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $old = $this->tokens($user, ['fields' => ['headline' => 'From the old tab']]);
        $this->discard($user, ['draft_id' => $old['draft_id'], 'revision' => $old['revision']]);

        $this->assertCoachError(404, 'No onboarding draft found.', fn () => $this->save($user, $old));

        $this->assertNull($this->draftOf($user));
    }

    public function test_a_stale_request_cannot_overwrite_a_replacement_draft(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $old = $this->tokens($user, ['fields' => ['headline' => 'From the old tab']]);
        $this->discard($user, ['draft_id' => $old['draft_id'], 'revision' => $old['revision']]);
        $replacement = $this->create($user);
        $before = $this->snapshot($user);

        // Same revision (1), different generation: still stale (FR-109 case 2).
        $this->assertSame($old['revision'], $replacement->revision);
        $this->assertCoachError(409, 'This was changed somewhere else. Load the latest version and try again.',
            fn () => $this->save($user, $old));

        $this->assertSame($before, $this->snapshot($user));
    }

    public function test_save_with_a_stale_revision_writes_nothing(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $this->save($user, $this->tokens($user, ['fields' => ['headline' => 'First save']]));
        $before = $this->snapshot($user);

        $this->assertCoachError(409, 'This was changed somewhere else. Load the latest version and try again.',
            fn () => $this->save($user, $this->tokens($user, ['revision' => 1, 'fields' => ['headline' => 'Stale']])));

        $this->assertSame($before, $this->snapshot($user));
    }

    public function test_save_after_activation_is_refused_before_any_token_check(): void
    {
        $user = $this->makeCoach(CoachState::Active);

        $this->assertCoachError(409, 'You already have a Coach profile.', fn () => $this->save($user, [
            'draft_id' => '01JF8XZ5AAAAAAAAAAAAAAAAAA', 'revision' => 99, 'step' => 1,
        ]));

        $this->assertSame(0, CoachOnboardingDraft::query()->count());
    }

    public function test_save_decides_from_the_locked_account_row(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $input = $this->tokens($user, ['fields' => ['headline' => 'Coach headline']]);
        $before = $this->snapshot($user);
        User::query()->whereKey($user->id)->update(['status' => 'suspended']);

        $this->assertCoachError(403, "This account can't be used right now.", fn () => $this->save($user, $input));

        $this->assertSame($before, $this->snapshot($user));
    }

    // ─── Save: content ───────────────────────────────────────────────────────

    public function test_a_plain_save_merges_fields_and_increments_the_revision(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $this->save($user, $this->tokens($user, ['fields' => [
            'headline' => '  Laravel coach  ', 'languages' => ['fil', 'en'], 'skills' => ['Laravel', 'PHP'],
        ]]));

        $draft = $this->save($user, $this->tokens($user, ['step' => 2, 'fields' => [
            'skills' => ['Web design'], 'languages' => null,
        ]]));

        $this->assertSame(3, $draft->revision);
        $this->assertSame(2, $draft->current_step);
        $this->assertSame('Laravel coach', $draft->data['headline'], 'Absent keys are unchanged; text is trimmed.');
        $this->assertSame(['Web design'], $draft->data['skills'], 'Arrays replace whole.');
        $this->assertSame([], $draft->data['languages'], 'null clears a list.');
        $this->assertSame(array_keys(CoachOnboardingDraft::emptyData()), array_keys($draft->data));
        $this->assertSame($draft->getAttributes(), $this->snapshot($user), 'The returned draft is the saved row.');
    }

    public function test_empty_text_clears_a_field(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $this->save($user, $this->tokens($user, ['fields' => ['headline' => 'Laravel coach', 'experience' => 'Some years']]));

        $draft = $this->save($user, $this->tokens($user, ['fields' => ['headline' => '', 'experience' => null]]));

        $this->assertNull($draft->data['headline']);
        $this->assertNull($draft->data['experience']);
    }

    public function test_a_plain_save_keeps_minimums_deferred_but_enforces_maximums(): void
    {
        $user = $this->makeCoach(CoachState::Draft);

        $draft = $this->save($user, $this->tokens($user, ['fields' => ['headline' => 'Hi', 'introduction' => 'Short']]));
        $this->assertSame('Hi', $draft->data['headline'], 'Below the strict minimum is allowed in a draft.');

        foreach ([
            [['headline' => str_repeat('a', 81)], 'fields.headline', 'Keep your headline to 80 characters or fewer.'],
            [['skills' => ['L']], 'fields.skills.0', 'Use 2 to 50 characters for each skill.'],
            [['skills' => [str_repeat('b', 51)]], 'fields.skills.0', 'Use 2 to 50 characters for each skill.'],
            [['skills' => array_map(fn ($i) => "Skill {$i}", range(1, 13))], 'fields.skills', 'Add up to 12 skills.'],
            [['languages' => ['xx']], 'fields.languages', 'Choose languages from the list.'],
        ] as [$field, $key, $message]) {
            $before = $this->snapshot($user);
            $errors = $this->validationErrors(fn () => $this->save($user, $this->tokens($user, ['fields' => $field])));

            $this->assertSame([$message], $errors[$key], $key);
            $this->assertSame($before, $this->snapshot($user), 'Nothing is written on a validation failure.');
        }

        $draft = $this->save($user, $this->tokens($user, ['fields' => ['skills' => ['Go', str_repeat('c', 50)]]]));
        $this->assertSame(['Go', str_repeat('c', 50)], $draft->data['skills'], 'The 2 and 50 boundaries are accepted.');
    }

    public function test_unknown_and_prohibited_field_keys_are_rejected(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $before = $this->snapshot($user);

        foreach (['date_of_birth', 'age', 'id_document', 'terms_accepted', 'consent', 'photo'] as $key) {
            $errors = $this->validationErrors(fn () => $this->save($user, $this->tokens($user, ['fields' => [$key => 'x']])));
            $this->assertSame([CoachRules::UNKNOWN_KEY_MESSAGE], $errors["fields.{$key}"], $key);
        }

        $this->assertSame($before, $this->snapshot($user));
    }

    public function test_fields_must_be_an_object(): void
    {
        $user = $this->makeCoach(CoachState::Draft);

        $errors = $this->validationErrors(fn () => $this->save($user, $this->tokens($user, ['fields' => 'headline'])));

        $this->assertSame([CoachRules::RELOAD_MESSAGE], $errors['fields']);
    }

    public function test_advance_applies_the_strict_rules_of_the_current_step_only(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $before = $this->snapshot($user);

        $errors = $this->validationErrors(fn () => $this->save($user, $this->tokens($user, [
            'advance' => true, 'fields' => ['headline' => 'Hi', 'languages' => ['en']],
        ])));
        $this->assertSame(['Use 5 to 80 characters for your headline.'], $errors['fields.headline']);
        $this->assertSame(['Write a professional introduction.'], $errors['fields.introduction'],
            'The merged result is checked, including keys not sent.');
        $this->assertArrayNotHasKey('fields.skills', $errors, 'Other steps are not checked.');
        $this->assertSame($before, $this->snapshot($user), 'A failed advance saves nothing.');

        $step1 = array_intersect_key($this->completeDraftData(), array_flip(CoachRules::STEP_KEYS[1]));
        $draft = $this->save($user, $this->tokens($user, ['advance' => true, 'fields' => $step1]));

        $this->assertSame(2, $draft->current_step);
        $this->assertSame([], $draft->data['skills']);
    }

    public function test_advance_from_each_step_moves_to_the_next(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $complete = $this->completeDraftData();

        foreach ([1, 2, 3] as $step) {
            $fields = array_intersect_key($complete, array_flip(CoachRules::STEP_KEYS[$step]));
            $draft = $this->save($user, $this->tokens($user, ['step' => $step, 'advance' => true, 'fields' => $fields]));
            $this->assertSame($step + 1, $draft->current_step);
        }

        $errors = $this->validationErrors(fn () => $this->save($user, $this->tokens($user, ['step' => 4, 'advance' => true])));
        $this->assertSame([CoachRules::RELOAD_MESSAGE], $errors['advance'], 'Advance is allowed only for steps 1 to 3.');

        $this->assertSame(4, $this->save($user, $this->tokens($user, ['step' => 4]))->current_step);
    }

    public function test_the_resume_step_follows_the_draft_validity_rule(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $complete = $this->completeDraftData();
        foreach ([1, 2] as $step) {
            $fields = array_intersect_key($complete, array_flip(CoachRules::STEP_KEYS[$step]));
            $this->save($user, $this->tokens($user, ['step' => $step, 'advance' => true, 'fields' => $fields]));
        }

        $draft = $this->save($user, $this->tokens($user, ['step' => 3, 'fields' => ['headline' => null]]));

        $this->assertSame(3, $draft->current_step);
        $this->assertSame(1, CoachRules::resumeStep($draft->current_step, $draft->data));
    }

    // ─── Save: photos ────────────────────────────────────────────────────────

    public function test_save_attaches_the_users_own_staged_photo(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $photo = $this->makePhoto($user);

        $draft = $this->save($user, $this->tokens($user, ['photo_id' => $photo->public_id]));

        $this->assertSame($photo->id, $draft->photo_id);
        $this->assertPhotoState($photo, CoachPhotoState::Attached);
        $this->assertSame(2, $draft->revision);
    }

    public function test_attaching_a_photo_that_is_not_a_staged_photo_of_the_user_writes_nothing(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $other = $this->makeCoach(CoachState::Draft);
        $mine = $this->makePhoto($user);

        $candidates = [
            'another user\'s staged photo' => $this->makePhoto($other)->public_id,
            'pending' => $this->makePhoto($user, CoachPhotoState::Pending)->public_id,
            'attached' => $this->makePhoto($user, CoachPhotoState::Attached)->public_id,
            'discarded' => $this->makePhoto($user, CoachPhotoState::Discarded)->public_id,
            'unknown' => '01JF8XZ5AAAAAAAAAAAAAAAAAA',
            'malformed' => '../../etc/passwd',
            'lowercase' => strtolower($mine->public_id),
        ];

        foreach ($candidates as $case => $photoId) {
            $before = $this->snapshot($user);
            $this->assertCoachError(409, "This photo can't be used. Upload it again.",
                fn () => $this->save($user, $this->tokens($user, ['photo_id' => $photoId, 'fields' => ['headline' => 'Changed']])));
            $this->assertSame($before, $this->snapshot($user), $case);
        }

        $this->assertPhotoState($mine, CoachPhotoState::Staged);
        $this->assertSame(CoachPhotoState::Staged, CoachPhoto::query()->where('user_id', $other->id)->first()->state);
    }

    public function test_photo_id_must_be_a_string_or_null(): void
    {
        $user = $this->makeCoach(CoachState::Draft);

        $errors = $this->validationErrors(fn () => $this->save($user, $this->tokens($user, ['photo_id' => 12])));

        $this->assertSame([CoachRules::RELOAD_MESSAGE], $errors['photo_id']);
    }

    public function test_replacing_the_draft_photo_discards_the_old_one(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $first = $this->makePhoto($user);
        $this->save($user, $this->tokens($user, ['photo_id' => $first->public_id]));
        $second = $this->makePhoto($user);

        $draft = $this->save($user, $this->tokens($user, ['photo_id' => $second->public_id]));

        $this->assertSame($second->id, $draft->photo_id);
        $this->assertPhotoState($second, CoachPhotoState::Attached);
        $this->assertPhotoRetired($first);
    }

    public function test_a_null_photo_id_removes_the_draft_photo(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $photo = $this->makePhoto($user);
        $this->save($user, $this->tokens($user, ['photo_id' => $photo->public_id]));

        $draft = $this->save($user, $this->tokens($user, ['photo_id' => null]));

        $this->assertNull($draft->photo_id);
        $this->assertPhotoRetired($photo);
    }

    public function test_an_absent_photo_id_leaves_the_draft_photo_unchanged(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $photo = $this->makePhoto($user);
        $this->save($user, $this->tokens($user, ['photo_id' => $photo->public_id]));

        $draft = $this->save($user, $this->tokens($user, ['fields' => ['headline' => 'Laravel coach']]));

        $this->assertSame($photo->id, $draft->photo_id);
        $this->assertPhotoState($photo, CoachPhotoState::Attached);
    }

    public function test_a_successful_save_retires_every_other_staged_photo(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $unused = $this->makePhoto($user);
        $attach = $this->makePhoto($user);
        $othersPhoto = $this->makePhoto($this->makeCoach(CoachState::Draft));

        $this->save($user, $this->tokens($user, ['photo_id' => $attach->public_id]));

        $this->assertPhotoState($attach, CoachPhotoState::Attached);
        $this->assertPhotoRetired($unused);
        $this->assertPhotoState($othersPhoto, CoachPhotoState::Staged);

        $later = $this->makePhoto($user);
        $this->save($user, $this->tokens($user, ['fields' => ['headline' => 'A plain save']]));
        $this->assertPhotoRetired($later);
    }

    public function test_a_failed_save_changes_no_photo(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $attached = $this->makePhoto($user);
        $this->save($user, $this->tokens($user, ['photo_id' => $attached->public_id]));
        $staged = $this->makePhoto($user);

        $this->validationErrors(fn () => $this->save($user, $this->tokens($user, [
            'photo_id' => $staged->public_id, 'fields' => ['headline' => str_repeat('a', 81)],
        ])));
        $this->assertCoachError(409, 'This was changed somewhere else. Load the latest version and try again.',
            fn () => $this->save($user, $this->tokens($user, ['revision' => 1, 'photo_id' => $staged->public_id])));

        $this->assertPhotoState($attached, CoachPhotoState::Attached);
        $this->assertPhotoState($staged, CoachPhotoState::Staged);
        $this->assertSame($attached->id, $this->draftOf($user)->photo_id);
    }

    public function test_a_replaced_draft_photo_file_is_purged_after_commit(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $old = $this->uploadStagedPhoto($user);
        $this->save($user, $this->tokens($user, ['photo_id' => $old->public_id]));
        $new = $this->uploadStagedPhoto($user);
        $this->assertFileExists($this->photoFile($old));

        $this->save($user, $this->tokens($user, ['photo_id' => $new->public_id]));

        $this->assertNull(CoachPhoto::query()->find($old->id), 'The discarded row is purged after commit.');
        $this->assertFileDoesNotExist($this->photoFile($old));
        $this->assertFileExists($this->photoFile($new));
    }

    // ─── Discard ─────────────────────────────────────────────────────────────

    public function test_discard_removes_the_draft_and_discards_its_photo_and_staged_photos(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $attached = $this->uploadStagedPhoto($user);
        $this->save($user, $this->tokens($user, ['photo_id' => $attached->public_id]));
        $staged = $this->uploadStagedPhoto($user);
        $othersPhoto = $this->makePhoto($this->makeCoach(CoachState::Draft));
        $draft = $this->draftOf($user);

        $this->discard($user, ['draft_id' => $draft->public_id, 'revision' => $draft->revision]);

        $this->assertNull($this->draftOf($user));
        foreach ([$attached, $staged] as $photo) {
            $this->assertNull(CoachPhoto::query()->find($photo->id));
            $this->assertFileDoesNotExist($this->photoFile($photo));
        }
        $this->assertPhotoState($othersPhoto, CoachPhotoState::Staged);
    }

    public function test_discard_without_a_draft_is_not_found(): void
    {
        $user = $this->makeCoach(CoachState::None);

        $this->assertCoachError(404, 'No onboarding draft found.',
            fn () => $this->discard($user, ['draft_id' => '01JF8XZ5AAAAAAAAAAAAAAAAAA', 'revision' => 1]));
    }

    public function test_discard_with_a_profile_is_refused(): void
    {
        $user = $this->makeCoach(CoachState::Active);

        $this->assertCoachError(409, 'You already have a Coach profile.',
            fn () => $this->discard($user, ['draft_id' => '01JF8XZ5AAAAAAAAAAAAAAAAAA', 'revision' => 1]));
        $this->assertNotNull(CoachProfile::query()->where('user_id', $user->id)->first());
    }

    public function test_discard_with_stale_tokens_deletes_nothing(): void
    {
        $user = $this->makeCoach(CoachState::Draft);
        $photo = $this->makePhoto($user);
        $draft = $this->save($user, $this->tokens($user, ['photo_id' => $photo->public_id]));
        $before = $this->snapshot($user);

        foreach ([
            ['draft_id' => $draft->public_id, 'revision' => 1],
            ['draft_id' => '01JF8XZ5AAAAAAAAAAAAAAAAAA', 'revision' => $draft->revision],
        ] as $stale) {
            $this->assertCoachError(409, 'This was changed somewhere else. Load the latest version and try again.',
                fn () => $this->discard($user, $stale));
        }

        $this->assertSame($before, $this->snapshot($user));
        $this->assertPhotoState($photo, CoachPhotoState::Attached);
    }

    public function test_discard_requires_its_tokens(): void
    {
        $user = $this->makeCoach(CoachState::Draft);

        $errors = $this->validationErrors(fn () => $this->discard($user, ['revision' => 1, 'extra' => true]));

        $this->assertSame([CoachRules::RELOAD_MESSAGE], $errors['draft_id']);
        $this->assertSame([CoachRules::UNKNOWN_KEY_MESSAGE], $errors['extra']);
        $this->assertNotNull($this->draftOf($user));
    }
}
