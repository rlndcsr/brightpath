<?php

namespace Tests\Feature\Coach;

use App\Enums\CoachPhotoState;
use App\Enums\CoachState;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachPhoto;
use App\Models\CoachProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * The onboarding draft endpoints over HTTP (contracts §2; TR-003; FR-026 to FR-037, FR-070): create, read, save,
 * Save and exit, Continue, resume on another session, discard, the draft photo and staged-photo retirement. Bodies
 * are asserted exactly, so no internal ID, timestamp or extra key can appear unnoticed.
 */
class OnboardingDraftTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, RefreshDatabase;

    private const URI = '/api/v1/coach/onboarding-draft';

    private const EMPTY_FIELDS = [
        'headline' => null, 'introduction' => null, 'languages' => [], 'learning_areas' => [], 'skills' => [],
        'experience' => null, 'education' => null, 'certifications' => null, 'portfolio_links' => [],
    ];

    private const ACCOUNT_NAME = ['first_name' => 'María José', 'last_name' => 'Dela Cruz'];

    private function draftOf(User $user): ?CoachOnboardingDraft
    {
        return CoachOnboardingDraft::query()->where('user_id', $user->id)->first();
    }

    /**
     * The exact §2.1 data for the user's saved draft.
     */
    private function expectedData(User $user, int $resumeStep, int $progress, ?array $photo = null, array $fields = []): array
    {
        $draft = $this->draftOf($user);

        return [
            'draft' => [
                'draft_id' => $draft->public_id,
                'revision' => $draft->revision,
                'current_step' => $draft->current_step,
                'resume_step' => $resumeStep,
                'fields' => array_merge(self::EMPTY_FIELDS, $fields),
                'photo' => $photo,
                'progress' => $progress,
            ],
            'account_name' => self::ACCOUNT_NAME,
        ];
    }

    private function save(User $user, array $input): TestResponse
    {
        return $this->api('PATCH', self::URI, $this->draftTokens($user, $input));
    }

    // ─── POST: start onboarding ──────────────────────────────────────────────

    public function test_starting_onboarding_creates_an_empty_draft(): void
    {
        $user = $this->signedInCoach(CoachState::None);

        $response = $this->api('POST', self::URI, [])->assertCreated();

        $draft = $this->draftOf($user);
        $this->assertNotNull($draft);
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $draft->public_id);
        $this->assertSame(1, $draft->revision);
        $this->assertSame(1, $draft->current_step);

        $response->assertExactJson([
            'message' => 'Onboarding started.',
            'data' => $this->expectedData($user, 1, 0),
        ]);

        $this->api('GET', '/api/v1/coach')->assertOk()
            ->assertJsonPath('data.state', 'draft')
            ->assertJsonPath('data.draft', ['resume_step' => 1]);
    }

    public function test_starting_onboarding_grants_no_coach_capability(): void
    {
        $user = $this->signedInCoach(CoachState::None);

        $this->api('POST', self::URI, [])->assertCreated();

        $this->assertNull(CoachProfile::query()->where('user_id', $user->id)->first());
        $this->api('GET', '/api/v1/coach')->assertOk()
            ->assertJsonPath('data.lifecycle_status', null)
            ->assertJsonPath('data.capabilities.view_dashboard', false)
            ->assertJsonPath('data.capabilities.view_profile', false)
            ->assertJsonPath('data.capabilities.activate', false);
    }

    public function test_starting_onboarding_rejects_any_body_key(): void
    {
        $user = $this->signedInCoach(CoachState::None);

        $this->api('POST', self::URI, ['user_id' => 99, 'data' => ['headline' => 'Injected headline']])
            ->assertUnprocessable()
            ->assertJsonPath('errors', [
                'user_id' => ["This field can't be changed here."],
                'data' => ["This field can't be changed here."],
            ]);

        $this->assertNull($this->draftOf($user));
    }

    public function test_starting_onboarding_twice_is_refused(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $before = $this->draftOf($user)->getAttributes();

        $this->api('POST', self::URI, [])->assertConflict()
            ->assertExactJson(['message' => 'You already have an onboarding draft.']);

        $this->assertSame($before, $this->draftOf($user)->getAttributes());
    }

    public function test_starting_onboarding_with_a_profile_is_refused(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        $this->api('POST', self::URI, [])->assertConflict()
            ->assertExactJson(['message' => 'You already have a Coach profile.']);

        $this->assertNull($this->draftOf($user));
    }

    // ─── GET ─────────────────────────────────────────────────────────────────

    public function test_reading_the_draft_returns_the_exact_shape(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);

        $this->api('GET', self::URI)->assertOk()->assertExactJson(['data' => $this->expectedData($user, 1, 0)]);
    }

    public function test_reading_without_a_draft_is_404_and_with_a_profile_409(): void
    {
        $this->signedInCoach(CoachState::None);
        $this->api('GET', self::URI)->assertNotFound()->assertExactJson(['message' => 'No onboarding draft found.']);

        $this->jar = [];
        $this->signedInCoach(CoachState::Paused);
        $this->api('GET', self::URI)->assertConflict()->assertExactJson(['message' => 'You already have a Coach profile.']);
    }

    public function test_progress_uses_the_approved_weights_on_saved_data(): void
    {
        $user = $this->signedInCoach(CoachState::None);
        CoachOnboardingDraft::factory()->for($user)->complete()->create();

        // Required items only: 15 + 20 + 10 + 10 + 15.
        $this->api('GET', self::URI)->assertOk()->assertJsonPath('data.draft.progress', 70);

        $this->save($user, ['step' => 3, 'fields' => ['experience' => 'Five years of fictional web projects.', 'portfolio_links' => ['https://example.com/work']]])
            ->assertOk()->assertJsonPath('data.draft.progress', 85);

        $photo = $this->uploadStagedPhoto($user);
        $this->save($user, ['step' => 1, 'photo_id' => $photo->public_id])
            ->assertOk()->assertJsonPath('data.draft.progress', 95);

        $this->save($user, ['step' => 3, 'fields' => ['education' => 'BS Computer Science (self-reported)', 'certifications' => 'Fictional certificate']])
            ->assertOk()->assertJsonPath('data.draft.progress', 100);

        // Invalid or incomplete saved values contribute nothing (no partial credit).
        $this->save($user, ['step' => 1, 'fields' => ['headline' => 'Abc', 'skills' => []]])
            ->assertOk()->assertJsonPath('data.draft.progress', 70);
    }

    // ─── PATCH: save, Save and exit, Continue ────────────────────────────────

    public function test_a_plain_save_merges_the_sent_keys_and_keeps_the_step(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);

        $this->save($user, ['step' => 1, 'fields' => ['headline' => '  Laravel coach  ', 'languages' => ['fil']]])
            ->assertOk();
        $response = $this->save($user, ['step' => 1, 'fields' => ['introduction' => 'Short intro']])->assertOk();

        $draft = $this->draftOf($user);
        $this->assertSame(3, $draft->revision);
        $this->assertSame(1, $draft->current_step);

        $response->assertExactJson([
            'message' => 'Draft saved.',
            // A valid headline (15) and one language (10); the short introduction contributes nothing.
            'data' => $this->expectedData($user, 1, 25, null, [
                'headline' => 'Laravel coach',
                'introduction' => 'Short intro',
                'languages' => ['fil'],
            ]),
        ]);
    }

    public function test_null_or_empty_clears_and_arrays_replace_whole(): void
    {
        $user = $this->signedInCoach(CoachState::None);
        CoachOnboardingDraft::factory()->for($user)->complete(['portfolio_links' => ['https://example.com/a']])->create();

        $this->save($user, ['step' => 4, 'fields' => [
            'headline' => null, 'introduction' => '', 'languages' => ['en'], 'portfolio_links' => null,
        ]])->assertOk()
            ->assertJsonPath('data.draft.fields.headline', null)
            ->assertJsonPath('data.draft.fields.introduction', null)
            ->assertJsonPath('data.draft.fields.languages', ['en'])
            ->assertJsonPath('data.draft.fields.portfolio_links', [])
            ->assertJsonPath('data.draft.fields.skills', ['Laravel', 'Web design']);
    }

    public function test_continue_validates_the_step_strictly_and_advances(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $data = $this->completeDraftData();

        $this->save($user, ['step' => 1, 'advance' => true, 'fields' => [
            'headline' => $data['headline'], 'introduction' => $data['introduction'], 'languages' => $data['languages'],
        ]])->assertOk()
            ->assertJsonPath('data.draft.current_step', 2)
            ->assertJsonPath('data.draft.resume_step', 2);

        $this->save($user, ['step' => 2, 'advance' => true, 'fields' => [
            'learning_areas' => $data['learning_areas'], 'skills' => $data['skills'],
        ]])->assertOk()
            ->assertJsonPath('data.draft.current_step', 3)
            ->assertJsonPath('data.draft.resume_step', 3);

        $this->save($user, ['step' => 3, 'advance' => true])->assertOk()
            ->assertJsonPath('data.draft.current_step', 4)
            ->assertJsonPath('data.draft.resume_step', 4)
            ->assertJsonPath('data.draft.progress', 70);
    }

    public function test_a_failed_continue_saves_nothing(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $before = $this->draftOf($user)->getAttributes();

        $this->save($user, ['step' => 1, 'advance' => true, 'fields' => ['headline' => 'Laravel coach']])
            ->assertUnprocessable()
            ->assertJsonPath('errors', [
                'fields.introduction' => ['Write a professional introduction.'],
                'fields.languages' => ['Choose at least one language.'],
            ]);

        $this->assertSame($before, $this->draftOf($user)->getAttributes());
    }

    public function test_continue_is_not_allowed_from_the_review_step(): void
    {
        $user = $this->signedInCoach(CoachState::None);
        CoachOnboardingDraft::factory()->for($user)->complete()->create();

        $this->save($user, ['step' => 4, 'advance' => true])->assertUnprocessable()
            ->assertJsonPath('errors', ['advance' => ['Reload the page and try again.']]);
    }

    public function test_draft_saves_enforce_maximums_and_defer_minimums(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);

        $this->save($user, ['step' => 1, 'fields' => ['headline' => 'Abc', 'introduction' => 'Too short', 'languages' => []]])
            ->assertOk();

        $this->save($user, ['step' => 1, 'fields' => ['headline' => str_repeat('a', 81)]])
            ->assertUnprocessable()
            ->assertJsonPath('errors', ['fields.headline' => ['Keep your headline to 80 characters or fewer.']]);

        $this->assertSame('Abc', $this->draftOf($user)->data['headline']);
    }

    public function test_save_and_exit_keeps_the_current_step_and_resumes_there_in_another_session(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $data = $this->completeDraftData();

        $this->save($user, ['step' => 1, 'advance' => true, 'fields' => [
            'headline' => $data['headline'], 'introduction' => $data['introduction'], 'languages' => $data['languages'],
        ]])->assertOk();
        $this->save($user, ['step' => 2, 'advance' => true, 'fields' => [
            'learning_areas' => $data['learning_areas'], 'skills' => $data['skills'],
        ]])->assertOk();

        // Save and exit on step 3 with partial input.
        $this->save($user, ['step' => 3, 'fields' => ['experience' => 'Fictional experience']])->assertOk()
            ->assertJsonPath('data.draft.current_step', 3);

        // A second browser: a new session resumes at step 3 with the saved values.
        $this->jar = [];
        $this->signIn($user->email)->assertOk();

        $this->api('GET', '/api/v1/coach')->assertOk()->assertJsonPath('data.draft', ['resume_step' => 3]);
        $this->api('GET', self::URI)->assertOk()
            ->assertJsonPath('data.draft.resume_step', 3)
            ->assertJsonPath('data.draft.fields.experience', 'Fictional experience')
            ->assertJsonPath('data.draft.fields.skills', $data['skills']);
    }

    public function test_the_resume_step_falls_back_to_the_first_invalid_step(): void
    {
        $user = $this->signedInCoach(CoachState::None);
        CoachOnboardingDraft::factory()->for($user)->complete()->create();

        $this->save($user, ['step' => 4, 'fields' => ['skills' => []]])->assertOk()
            ->assertJsonPath('data.draft.current_step', 4)
            ->assertJsonPath('data.draft.resume_step', 2);
    }

    public function test_a_save_never_creates_a_draft(): void
    {
        $user = $this->signedInCoach(CoachState::None);

        $this->api('PATCH', self::URI, ['draft_id' => '01JF8XZ5AAAAAAAAAAAAAAAAAA', 'revision' => 1, 'step' => 1])
            ->assertNotFound()->assertExactJson(['message' => 'No onboarding draft found.']);

        $this->assertNull($this->draftOf($user));
    }

    // ─── Draft photo ─────────────────────────────────────────────────────────

    public function test_attaching_replacing_and_removing_the_draft_photo(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);

        $first = $this->uploadStagedPhoto($user);
        $this->save($user, ['step' => 1, 'photo_id' => $first->public_id])->assertOk()
            ->assertJsonPath('data.draft.photo', ['id' => $first->public_id, 'width' => 640, 'height' => 640]);
        $this->assertPhotoState($first, CoachPhotoState::Attached);
        $this->api('GET', self::URI)->assertOk()->assertJsonPath('data.draft.photo.id', $first->public_id);

        $second = $this->uploadStagedPhoto($user);
        $this->save($user, ['step' => 1, 'photo_id' => $second->public_id])->assertOk()
            ->assertJsonPath('data.draft.photo.id', $second->public_id);
        $this->assertPhotoState($second, CoachPhotoState::Attached);
        $this->assertPhotoRetired($first);

        // Absent photo_id leaves the photo unchanged.
        $this->save($user, ['step' => 1, 'fields' => ['headline' => 'Laravel coach']])->assertOk()
            ->assertJsonPath('data.draft.photo.id', $second->public_id);

        $this->save($user, ['step' => 1, 'photo_id' => null])->assertOk()->assertJsonPath('data.draft.photo', null);
        $this->assertPhotoRetired($second);
        $this->assertNull($this->draftOf($user)->photo_id);
    }

    public function test_a_staged_upload_is_not_part_of_the_draft_until_a_save_attaches_it(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $this->uploadStagedPhoto($user);

        $this->api('GET', self::URI)->assertOk()->assertJsonPath('data.draft.photo', null);
    }

    public function test_every_successful_save_retires_other_staged_photos(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $staged = $this->uploadStagedPhoto($user);

        $this->save($user, ['step' => 1, 'fields' => ['headline' => 'Laravel coach']])->assertOk();

        $this->assertPhotoRetired($staged);
        $this->assertFileDoesNotExist($this->photoFile($staged));
    }

    public function test_an_unusable_photo_id_saves_nothing(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $staged = $this->uploadStagedPhoto($user);
        $other = $this->makeCoach(CoachState::Draft);
        $foreign = $this->makePhoto($other);
        $discarded = $this->makePhoto($user, CoachPhotoState::Discarded);
        $before = $this->draftOf($user)->getAttributes();

        foreach (['01JF8Y3K2M7Q9T4V6W8X0Z1A2B', $foreign->public_id, $discarded->public_id, strtolower($staged->public_id), 'not-a-ulid'] as $photoId) {
            $this->save($user, ['step' => 1, 'fields' => ['headline' => 'Changed'], 'photo_id' => $photoId])
                ->assertConflict()
                ->assertExactJson(['message' => "This photo can't be used. Upload it again."]);
        }

        $this->assertSame($before, $this->draftOf($user)->getAttributes());
        $this->assertPhotoState($staged, CoachPhotoState::Staged);
        $this->assertPhotoState($foreign, CoachPhotoState::Staged);
    }

    // ─── Discard ─────────────────────────────────────────────────────────────

    public function test_discarding_deletes_the_draft_and_retires_its_photos(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $attached = $this->uploadStagedPhoto($user);
        $this->save($user, ['step' => 1, 'photo_id' => $attached->public_id])->assertOk();
        $staged = $this->uploadStagedPhoto($user);

        $this->api('POST', self::URI.'/discard', $this->draftTokens($user))
            ->assertOk()->assertExactJson(['message' => 'Draft discarded.']);

        $this->assertNull($this->draftOf($user));
        $this->assertPhotoRetired($attached);
        $this->assertPhotoRetired($staged);
        $this->assertSame(0, CoachPhoto::query()->where('user_id', $user->id)->whereIn('state', ['staged', 'attached'])->count());

        $this->api('GET', '/api/v1/coach')->assertOk()->assertJsonPath('data.state', 'none');
        $this->api('GET', self::URI)->assertNotFound();
    }

    public function test_discard_requires_valid_tokens_and_rejects_other_keys(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $before = $this->draftOf($user)->getAttributes();

        $this->api('POST', self::URI.'/discard', [])->assertUnprocessable()
            ->assertJsonPath('errors', [
                'draft_id' => ['Reload the page and try again.'],
                'revision' => ['Reload the page and try again.'],
            ]);

        $this->api('POST', self::URI.'/discard', $this->draftTokens($user, ['step' => 1]))->assertUnprocessable()
            ->assertJsonPath('errors', ['step' => ["This field can't be changed here."]]);

        $this->api('POST', self::URI.'/discard', $this->draftTokens($user, ['revision' => 2]))->assertConflict()
            ->assertExactJson(['message' => 'This was changed somewhere else. Load the latest version and try again.']);

        $this->assertSame($before, $this->draftOf($user)->getAttributes());
    }

    public function test_after_discard_onboarding_can_start_again_with_a_new_generation(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $old = $this->draftOf($user)->public_id;

        $this->api('POST', self::URI.'/discard', $this->draftTokens($user))->assertOk();
        $this->api('POST', self::URI, [])->assertCreated();

        $this->assertNotSame($old, $this->draftOf($user)->public_id);
        $this->assertSame(1, $this->draftOf($user)->revision);
    }
}
