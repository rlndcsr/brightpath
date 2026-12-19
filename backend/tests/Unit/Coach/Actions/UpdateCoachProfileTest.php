<?php

namespace Tests\Unit\Coach\Actions;

use App\Coach\Actions\UpdateCoachProfile;
use App\Coach\CoachException;
use App\Coach\Support\CoachRules;
use App\Enums\CoachPhotoState;
use App\Enums\CoachState;
use App\Enums\ParticipationStatus;
use App\Models\CoachPhoto;
use App\Models\CoachProfile;
use App\Models\CoachStatusEvent;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * Saving the professional profile at the domain level (TR-007, TR-009 domain; FR-045 to FR-052, FR-060, FR-061;
 * research R10; plan S4). EditProfile and ManageProfilePhoto are re-checked from the locked rows; revision protects
 * against stale saves; attribute sets are replaced whole; protected fields never change.
 */
class UpdateCoachProfileTest extends TestCase
{
    use InteractsWithCoach, RefreshDatabase;

    private function update(User $user, array $input): CoachProfile
    {
        return $this->app->make(UpdateCoachProfile::class)->handle($user, $input);
    }

    private function profileOf(User $user): ?CoachProfile
    {
        return CoachProfile::query()->where('user_id', $user->id)->first();
    }

    /** The profile row and its attribute rows, to prove that nothing was written. */
    private function snapshot(User $user): array
    {
        $profile = $this->profileOf($user);

        return [
            $profile?->getAttributes(),
            $profile?->languages()->get()->map->getAttributes()->all(),
            $profile?->learningAreas()->get()->map->getAttributes()->all(),
            $profile?->skills()->get()->map->getAttributes()->all(),
        ];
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

    private function attachPhoto(User $user, CoachPhoto $photo): CoachProfile
    {
        return $this->update($user, ['revision' => $this->profileOf($user)->revision, 'photo_id' => $photo->public_id]);
    }

    // ─── Content ─────────────────────────────────────────────────────────────

    public function test_a_save_updates_the_sent_fields_and_increments_the_revision(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $before = $this->profileOf($user);

        $profile = $this->update($user, ['revision' => 1, 'fields' => [
            'headline' => '  Senior Laravel coach ', 'experience' => 'Fictional teaching experience.',
            'portfolio_links' => ['https://example.com/work'],
        ]]);

        $this->assertSame(2, $profile->revision);
        $this->assertSame('Senior Laravel coach', $profile->headline);
        $this->assertSame('Fictional teaching experience.', $profile->experience);
        $this->assertSame(['https://example.com/work'], $profile->portfolio_links);
        $this->assertSame($before->introduction, $profile->introduction, 'Unsent fields are unchanged.');
    }

    public function test_optional_fields_can_be_cleared_and_required_fields_cannot(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $this->update($user, ['revision' => 1, 'fields' => ['education' => 'BS (fictional)', 'portfolio_links' => ['https://example.com/a']]]);

        $profile = $this->update($user, ['revision' => 2, 'fields' => ['education' => null, 'portfolio_links' => []]]);
        $this->assertNull($profile->education);
        $this->assertNull($profile->portfolio_links);

        $before = $this->snapshot($user);
        $errors = $this->validationErrors(fn () => $this->update($user, ['revision' => 3, 'fields' => [
            'headline' => '', 'introduction' => null, 'languages' => [], 'learning_areas' => null, 'skills' => [],
        ]]));

        $this->assertSame(['Enter a professional headline.'], $errors['fields.headline']);
        $this->assertSame(['Write a professional introduction.'], $errors['fields.introduction']);
        $this->assertSame(['Choose at least one language.'], $errors['fields.languages']);
        $this->assertSame(['Choose at least one learning area.'], $errors['fields.learning_areas']);
        $this->assertSame(['Add at least one skill.'], $errors['fields.skills']);
        $this->assertSame($before, $this->snapshot($user));
    }

    public function test_the_strict_rules_apply_to_every_sent_key(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $before = $this->snapshot($user);

        $errors = $this->validationErrors(fn () => $this->update($user, ['revision' => 1, 'fields' => [
            'headline' => 'Hi', 'introduction' => 'Too short', 'skills' => ['Go', 'go'],
        ]]));

        $this->assertSame(['Use 5 to 80 characters for your headline.'], $errors['fields.headline']);
        $this->assertSame(['Use 40 to 600 characters for your introduction.'], $errors['fields.introduction']);
        $this->assertSame(['Each skill can be added once.'], $errors['fields.skills.1']);
        $this->assertSame($before, $this->snapshot($user));
    }

    public function test_attribute_sets_are_replaced_as_a_whole(): void
    {
        $user = $this->makeCoach(CoachState::Active);

        $profile = $this->update($user, ['revision' => 1, 'fields' => [
            'languages' => ['ja', 'fil', 'en'], 'learning_areas' => ['languages', 'technology'],
            'skills' => ['Español', 'Espanol', 'Laravel'],
        ]]);

        $this->assertSame(['ja', 'fil', 'en'], $profile->languages->pluck('language')->all());
        $this->assertSame([0, 1, 2], $profile->languages->pluck('position')->all());
        $this->assertSame(['languages', 'technology'], $profile->learningAreas->pluck('learning_area')->all());
        $this->assertSame(['Español', 'Espanol', 'Laravel'], $profile->skills->pluck('name')->all());
        $this->assertSame(3, $profile->skills()->count());

        $profile = $this->update($user, ['revision' => 2, 'fields' => ['skills' => ['PHP']]]);
        $this->assertSame(['PHP'], $profile->skills->pluck('name')->all());
        $this->assertSame(['ja', 'fil', 'en'], $profile->languages->pluck('language')->all(), 'Unsent sets are unchanged.');
    }

    public function test_protected_and_unknown_keys_are_rejected(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $before = $this->snapshot($user);

        foreach (['activation_basis', 'participation_status', 'restricted_at', 'status_revision', 'user_id'] as $key) {
            $errors = $this->validationErrors(fn () => $this->update($user, ['revision' => 1, $key => 'x']));
            $this->assertSame([CoachRules::UNKNOWN_KEY_MESSAGE], $errors[$key], $key);

            $errors = $this->validationErrors(fn () => $this->update($user, ['revision' => 1, 'fields' => [$key => 'x']]));
            $this->assertSame([CoachRules::UNKNOWN_KEY_MESSAGE], $errors["fields.{$key}"], $key);
        }

        $this->assertSame($before, $this->snapshot($user));
    }

    public function test_a_save_never_changes_the_protected_columns(): void
    {
        $user = $this->makeCoach(CoachState::Paused);
        $before = $this->profileOf($user);

        $profile = $this->update($user, ['revision' => 1, 'fields' => ['headline' => 'Paused coach headline']]);

        foreach (['user_id', 'participation_status', 'restricted_at', 'activation_basis', 'activated_at', 'status_revision'] as $column) {
            $this->assertSame($before->getAttributes()[$column], $profile->getAttributes()[$column], $column);
        }
        $this->assertSame(ParticipationStatus::Paused, $profile->participation_status);
        $this->assertSame(0, CoachStatusEvent::query()->count(), 'A content save is not a lifecycle event.');
    }

    // ─── Tokens and capability from the locked rows ──────────────────────────

    public function test_the_revision_is_required(): void
    {
        $user = $this->makeCoach(CoachState::Active);

        foreach ([[], ['revision' => 'seven'], ['revision' => 0]] as $input) {
            $errors = $this->validationErrors(fn () => $this->update($user, $input + ['fields' => ['headline' => 'Laravel coach']]));
            $this->assertSame([CoachRules::RELOAD_MESSAGE], $errors['revision']);
        }
    }

    public function test_a_stale_revision_writes_nothing(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $this->update($user, ['revision' => 1, 'fields' => ['headline' => 'First save here']]);
        $before = $this->snapshot($user);

        $this->assertCoachError(409, 'This was changed somewhere else. Load the latest version and try again.',
            fn () => $this->update($user, ['revision' => 1, 'fields' => ['headline' => 'Stale save here']]));

        $this->assertSame($before, $this->snapshot($user));
    }

    public function test_states_without_edit_profile_are_denied(): void
    {
        foreach ([CoachState::None, CoachState::Draft, CoachState::Deactivated, CoachState::Suspended, CoachState::Ineligible] as $state) {
            $user = $this->makeCoach($state);
            $before = $this->snapshot($user);

            $this->assertCoachError(403, "This isn't available for your Coach profile right now.",
                fn () => $this->update($user, ['revision' => 1, 'fields' => ['headline' => 'Not permitted here']]));
            $this->assertSame($before, $this->snapshot($user), $state->value);
        }
    }

    public function test_a_restriction_committed_after_the_editor_opened_is_enforced(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        CoachProfile::query()->where('user_id', $user->id)->update(['restricted_at' => now()]);
        $before = $this->snapshot($user);

        $this->assertCoachError(403, "This isn't available for your Coach profile right now.",
            fn () => $this->update($user, ['revision' => 1, 'fields' => ['headline' => 'After restriction']]));

        $this->assertSame($before, $this->snapshot($user));
    }

    public function test_an_eligibility_loss_committed_after_the_editor_opened_is_enforced(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        User::query()->whereKey($user->id)->update(['email' => 'coach-not-designated@example.com']);
        $before = $this->snapshot($user);

        $this->assertCoachError(403, "This isn't available for your Coach profile right now.",
            fn () => $this->update($user, ['revision' => 1, 'fields' => ['headline' => 'After eligibility loss']]));

        $this->assertSame($before, $this->snapshot($user));
    }

    public function test_an_inactive_account_is_refused_from_the_locked_row(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        User::query()->whereKey($user->id)->update(['status' => 'suspended']);

        $this->assertCoachError(403, "This account can't be used right now.",
            fn () => $this->update($user, ['revision' => 1, 'fields' => ['headline' => 'Inactive account']]));
    }

    public function test_the_capability_is_checked_before_the_revision(): void
    {
        $user = $this->makeCoach(CoachState::Deactivated);

        $this->assertCoachError(403, "This isn't available for your Coach profile right now.",
            fn () => $this->update($user, ['revision' => 99]));
    }

    // ─── Photos ──────────────────────────────────────────────────────────────

    public function test_attaching_a_staged_photo_discards_the_old_one_and_retires_other_staged_photos(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $old = $this->makePhoto($user);
        $this->attachPhoto($user, $old);
        $new = $this->makePhoto($user);
        $unused = $this->makePhoto($user);

        $profile = $this->update($user, ['revision' => 2, 'photo_id' => $new->public_id]);

        $this->assertSame($new->id, (int) $profile->photo_id);
        $this->assertSame(3, $profile->revision);
        $this->assertPhotoState($new, CoachPhotoState::Attached);
        $this->assertPhotoRetired($old);
        $this->assertPhotoRetired($unused);
    }

    public function test_removing_the_photo(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $photo = $this->makePhoto($user);
        $this->attachPhoto($user, $photo);

        $profile = $this->update($user, ['revision' => 2, 'photo_id' => null]);

        $this->assertNull($profile->photo_id);
        $this->assertPhotoRetired($photo);
    }

    public function test_a_photo_that_is_not_a_staged_photo_of_the_user_is_refused(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $other = $this->makeCoach(CoachState::Active);

        foreach ([
            $this->makePhoto($other)->public_id,
            $this->makePhoto($user, CoachPhotoState::Attached)->public_id,
            $this->makePhoto($user, CoachPhotoState::Discarded)->public_id,
            $this->makePhoto($user, CoachPhotoState::Pending)->public_id,
            'not-a-ulid',
        ] as $photoId) {
            $before = $this->snapshot($user);
            $this->assertCoachError(409, "This photo can't be used. Upload it again.",
                fn () => $this->update($user, ['revision' => 1, 'photo_id' => $photoId]));
            $this->assertSame($before, $this->snapshot($user));
        }
    }

    public function test_a_failed_save_keeps_the_old_photo_attached_and_the_new_one_staged(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $old = $this->makePhoto($user);
        $this->attachPhoto($user, $old);
        $new = $this->makePhoto($user);

        $this->validationErrors(fn () => $this->update($user, [
            'revision' => 2, 'photo_id' => $new->public_id, 'fields' => ['headline' => 'Hi'],
        ]));
        $this->assertCoachError(409, 'This was changed somewhere else. Load the latest version and try again.',
            fn () => $this->update($user, ['revision' => 1, 'photo_id' => $new->public_id]));

        $this->assertPhotoState($old, CoachPhotoState::Attached);
        $this->assertPhotoState($new, CoachPhotoState::Staged);
        $this->assertSame($old->id, (int) $this->profileOf($user)->photo_id);
    }

    public function test_a_content_save_retires_staged_photos(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $staged = $this->makePhoto($user);

        $this->update($user, ['revision' => 1, 'fields' => ['headline' => 'Laravel coach again']]);

        $this->assertPhotoRetired($staged);
    }

    public function test_the_replaced_photo_file_is_purged_after_commit(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $old = $this->uploadStagedPhoto($user);
        $this->attachPhoto($user, $old);
        $new = $this->uploadStagedPhoto($user);

        $this->update($user, ['revision' => 2, 'photo_id' => $new->public_id]);

        $this->assertNull(CoachPhoto::query()->find($old->id));
        $this->assertFileDoesNotExist($this->photoFile($old));
        $this->assertFileExists($this->photoFile($new));
        $this->assertPhotoState($new, CoachPhotoState::Attached);
    }
}
