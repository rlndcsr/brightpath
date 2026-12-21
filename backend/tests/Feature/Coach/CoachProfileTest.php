<?php

namespace Tests\Feature\Coach;

use App\Enums\CoachState;
use App\Models\CoachProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * GET and PATCH /api/v1/coach/profile (contracts §4; TR-005 profile path, TR-006, TR-007, TR-027, TR-030;
 * FR-043 to FR-052). Shapes are asserted exactly, so no extra key (an ID, timestamp, basis or restriction detail)
 * can appear unnoticed. A rejected or refused save writes nothing.
 */
class CoachProfileTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, RefreshDatabase;

    private const URI = '/api/v1/coach/profile';

    private const DENIED = ['message' => "This isn't available for your Coach profile right now."];

    private const NO_PROFILE = ['message' => 'No Coach profile found.'];

    private const STALE = ['message' => 'This was changed somewhere else. Load the latest version and try again.'];

    private const SUSPENDED_EXPLANATION = 'Your Coach participation is restricted. Some Coach features are unavailable.';

    private function profileOf(User $user): CoachProfile
    {
        return CoachProfile::query()->where('user_id', $user->id)->firstOrFail();
    }

    /**
     * The profile row and its attribute rows, to prove that nothing was written.
     *
     * @return array<string, mixed>
     */
    private function snapshot(User $user): array
    {
        $profile = $this->profileOf($user);

        return [
            $profile->getAttributes(),
            $profile->languages()->get()->map->getAttributes()->all(),
            $profile->learningAreas()->get()->map->getAttributes()->all(),
            $profile->skills()->get()->map->getAttributes()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function profileFields(array $overrides = []): array
    {
        return array_merge([
            'headline' => 'Laravel and web development coach',
            'introduction' => 'I help beginners build real web projects step by step, at their own pace.',
            'languages' => ['en'],
            'learning_areas' => ['technology'],
            'skills' => ['Laravel'],
            'experience' => null,
            'education' => null,
            'certifications' => null,
            'portfolio_links' => [],
            'photo' => null,
        ], $overrides);
    }

    // ─── GET ─────────────────────────────────────────────────────────────────

    public function test_an_active_coach_reads_the_exact_profile_shape(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        $this->api('GET', self::URI)->assertOk()->assertExactJson(['data' => [
            'profile' => $this->profileFields(),
            'account_name' => ['first_name' => 'María José', 'last_name' => 'Dela Cruz'],
            'lifecycle_status' => 'active',
            'read_only' => false,
            'revision' => 1,
        ]]);

        $this->assertSame(1, $this->profileOf($user)->revision);
    }

    public function test_a_paused_coach_can_edit_and_reads_the_revision(): void
    {
        $this->signedInCoach(CoachState::Paused);

        $this->api('GET', self::URI)->assertOk()
            ->assertJsonPath('data.lifecycle_status', 'paused')
            ->assertJsonPath('data.read_only', false)
            ->assertJsonPath('data.revision', 1);
    }

    public function test_the_profile_lists_keep_the_saved_order_and_the_photo_is_a_reference_only(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $photo = $this->uploadStagedPhoto($user);
        $this->api('PATCH', self::URI, ['revision' => 1, 'photo_id' => $photo->public_id, 'fields' => [
            'languages' => ['fil', 'en'],
            'learning_areas' => ['technology', 'academics'],
            'skills' => ['Web design', 'Laravel'],
            'portfolio_links' => ['https://example.com/portfolio'],
        ]])->assertOk();

        $response = $this->api('GET', self::URI)->assertOk()
            ->assertJsonPath('data.profile.languages', ['fil', 'en'])
            ->assertJsonPath('data.profile.learning_areas', ['technology', 'academics'])
            ->assertJsonPath('data.profile.skills', ['Web design', 'Laravel'])
            ->assertJsonPath('data.profile.portfolio_links', ['https://example.com/portfolio'])
            ->assertJsonPath('data.profile.photo', ['id' => $photo->public_id, 'width' => 640, 'height' => 640]);

        foreach ([$photo->path, 'path', 'size_bytes', 'user_id', 'photo_id'] as $needle) {
            $this->assertStringNotContainsString($needle, $response->getContent(), $needle);
        }
    }

    /**
     * @return array<string, array{CoachState, string}>
     */
    public static function readOnlyStates(): array
    {
        return [
            'deactivated' => [CoachState::Deactivated, 'deactivated'],
            'ineligible' => [CoachState::Ineligible, 'active'],
        ];
    }

    #[DataProvider('readOnlyStates')]
    public function test_read_only_states_read_the_profile_without_a_revision(CoachState $state, string $status): void
    {
        $this->signedInCoach($state);

        $this->api('GET', self::URI)->assertOk()->assertExactJson(['data' => [
            'profile' => $this->profileFields(),
            'account_name' => ['first_name' => 'María José', 'last_name' => 'Dela Cruz'],
            'lifecycle_status' => $status,
            'read_only' => true,
        ]]);
    }

    public function test_a_suspended_coach_receives_exactly_the_allowlist_and_the_generic_explanation(): void
    {
        $user = $this->signedInCoach(CoachState::Suspended);
        CoachProfile::query()->where('user_id', $user->id)->update(['status_revision' => 947, 'revision' => 731]);

        $response = $this->api('GET', self::URI)->assertOk();
        $response->assertExactJson(['data' => [
            'profile' => $this->profileFields(),
            'account_name' => ['first_name' => 'María José', 'last_name' => 'Dela Cruz'],
            'lifecycle_status' => 'suspended',
            'read_only' => true,
            'status_explanation' => self::SUSPENDED_EXPLANATION,
        ]]);

        // "restricted" itself is part of the fixed generic explanation, so it is not searched for.
        foreach (['947', '731', 'revision', '"active"', 'participation_status', 'reason'] as $needle) {
            $this->assertStringNotContainsString($needle, $response->getContent(), $needle);
        }
    }

    public function test_every_suspended_coach_receives_the_same_body_whatever_the_underlying_status(): void
    {
        $bodies = [];
        foreach (['active', 'paused', 'deactivated'] as $participation) {
            $this->jar = [];
            $user = $this->signedInCoach(CoachState::Suspended);
            CoachProfile::query()->where('user_id', $user->id)->update(['participation_status' => $participation]);
            $bodies[] = $this->api('GET', self::URI)->assertOk()->getContent();
        }

        $this->assertSame($bodies[0], $bodies[1]);
        $this->assertSame($bodies[0], $bodies[2]);
    }

    public function test_no_profile_or_a_draft_gets_404_with_the_exact_body(): void
    {
        foreach ([CoachState::None, CoachState::Draft] as $state) {
            $this->jar = [];
            $this->signedInCoach($state);

            $this->api('GET', self::URI)->assertNotFound()->assertExactJson(self::NO_PROFILE);
        }
    }

    public function test_the_profile_is_the_session_owners_only(): void
    {
        $ana = $this->signedInCoach(CoachState::Active);
        $this->api('PATCH', self::URI, ['revision' => 1, 'fields' => ['headline' => 'Ana fictional headline']])->assertOk();

        $this->jar = [];
        $ben = $this->signedInCoach(CoachState::Active);

        $body = $this->api('GET', self::URI."?user_id={$ana->id}&id={$this->profileOf($ana)->id}")->assertOk()
            ->assertJsonPath('data.profile.headline', 'Laravel and web development coach')->getContent();
        $this->assertStringNotContainsString('Ana fictional headline', $body);
        $this->assertNotSame($ana->id, $ben->id);
    }

    public function test_the_account_name_comes_from_the_personal_profile(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $user->profile->forceFill(['first_name' => 'Ana', 'last_name' => 'Reyes'])->save();

        $this->api('GET', self::URI)->assertOk()
            ->assertJsonPath('data.account_name', ['first_name' => 'Ana', 'last_name' => 'Reyes']);
    }

    // ─── PATCH ───────────────────────────────────────────────────────────────

    public function test_a_save_updates_the_fields_increments_the_revision_and_returns_the_profile(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        $response = $this->api('PATCH', self::URI, ['revision' => 1, 'fields' => [
            'headline' => 'Senior Laravel coach',
            'skills' => ['Laravel', 'Web design'],
            'experience' => 'Ten years of fictional experience.',
        ]])->assertOk();

        $response->assertExactJson([
            'message' => 'Profile saved.',
            'data' => [
                'profile' => $this->profileFields([
                    'headline' => 'Senior Laravel coach',
                    'skills' => ['Laravel', 'Web design'],
                    'experience' => 'Ten years of fictional experience.',
                ]),
                'account_name' => ['first_name' => 'María José', 'last_name' => 'Dela Cruz'],
                'lifecycle_status' => 'active',
                'read_only' => false,
                'revision' => 2,
            ],
        ]);

        // The same data after a reload (FR-066).
        $this->api('GET', self::URI)->assertOk()->assertJsonPath('data.profile.headline', 'Senior Laravel coach')->assertJsonPath('data.revision', 2);
        $this->assertSame(2, $this->profileOf($user)->revision);
    }

    public function test_a_paused_coach_can_save_and_stays_paused(): void
    {
        $user = $this->signedInCoach(CoachState::Paused);

        $this->api('PATCH', self::URI, ['revision' => 1, 'fields' => ['headline' => 'Paused but polishing']])
            ->assertOk()->assertJsonPath('data.lifecycle_status', 'paused');

        $profile = $this->profileOf($user);
        $this->assertSame('paused', $profile->participation_status->value);
        $this->assertSame(1, $profile->status_revision);
    }

    public function test_optional_fields_can_be_cleared_and_unsent_fields_are_kept(): void
    {
        $this->signedInCoach(CoachState::Active);
        $this->api('PATCH', self::URI, ['revision' => 1, 'fields' => ['experience' => 'Some experience', 'portfolio_links' => ['https://example.com/a']]])->assertOk();

        $this->api('PATCH', self::URI, ['revision' => 2, 'fields' => ['experience' => null, 'portfolio_links' => []]])->assertOk()
            ->assertJsonPath('data.profile.experience', null)
            ->assertJsonPath('data.profile.portfolio_links', [])
            ->assertJsonPath('data.profile.headline', 'Laravel and web development coach')
            ->assertJsonPath('data.profile.skills', ['Laravel']);
    }

    public function test_an_empty_save_with_only_the_revision_succeeds_and_increments(): void
    {
        $this->signedInCoach(CoachState::Active);

        $this->api('PATCH', self::URI, ['revision' => 1])->assertOk()->assertJsonPath('data.revision', 2);
    }

    public function test_required_fields_cannot_be_emptied_and_a_rejected_save_writes_nothing(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $before = $this->snapshot($user);

        $cases = [
            ['headline' => null, 'fields.headline', 'Enter a professional headline.'],
            ['headline' => 'Abcd', 'fields.headline', 'Use 5 to 80 characters for your headline.'],
            ['introduction' => '', 'fields.introduction', 'Write a professional introduction.'],
            ['languages' => [], 'fields.languages', 'Choose at least one language.'],
            ['learning_areas' => [], 'fields.learning_areas', 'Choose at least one learning area.'],
            ['skills' => [], 'fields.skills', 'Add at least one skill.'],
        ];

        foreach ($cases as $case) {
            [$field] = array_keys($case);
            $this->api('PATCH', self::URI, ['revision' => 1, 'fields' => [$field => $case[$field]]])
                ->assertUnprocessable()->assertJsonPath('errors', [$case[0] => [$case[1]]]);
        }

        // A rejected key anywhere rejects the whole save, including valid sibling fields.
        $this->api('PATCH', self::URI, ['revision' => 1, 'fields' => ['headline' => 'Valid new headline', 'skills' => []]])
            ->assertUnprocessable();

        $this->assertSame($before, $this->snapshot($user));
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function protectedKeys(): array
    {
        $keys = ['user_id', 'id', 'status', 'participation_status', 'lifecycle_status', 'verification', 'completeness', 'checklist',
            'activation_basis', 'status_revision', 'restricted_at', 'account_name', 'first_name', 'photo_path'];

        $cases = [];
        foreach ($keys as $key) {
            $cases["top-level {$key}"] = [[$key => 1], $key];
            $cases["field {$key}"] = [['fields' => [$key => 'x']], "fields.{$key}"];
        }

        return $cases;
    }

    #[DataProvider('protectedKeys')]
    public function test_protected_and_unknown_keys_are_rejected_and_write_nothing(array $extra, string $errorKey): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $before = $this->snapshot($user);

        $this->api('PATCH', self::URI, array_merge(['revision' => 1], $extra))
            ->assertUnprocessable()
            ->assertJsonPath('errors', [$errorKey => ["This field can't be changed here."]]);

        $this->assertSame($before, $this->snapshot($user));
    }

    public function test_the_revision_is_required_and_must_be_a_positive_integer(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $before = $this->snapshot($user);

        foreach ([[], ['revision' => 'one'], ['revision' => 0], ['revision' => [1]]] as $body) {
            $this->api('PATCH', self::URI, $body + ['fields' => ['headline' => 'Valid new headline']])
                ->assertUnprocessable()->assertJsonPath('errors.revision', ['Reload the page and try again.']);
        }

        $this->assertSame($before, $this->snapshot($user));
    }

    public function test_the_save_never_changes_the_protected_columns(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $before = $this->profileOf($user)->getAttributes();

        $this->api('PATCH', self::URI, ['revision' => 1, 'fields' => ['headline' => 'Another valid headline']])->assertOk();

        $after = $this->profileOf($user)->getAttributes();
        foreach (['user_id', 'participation_status', 'restricted_at', 'activation_basis', 'activated_at', 'status_revision', 'photo_id'] as $column) {
            $this->assertSame($before[$column], $after[$column], $column);
        }
    }

    public function test_a_stale_revision_gets_409_and_writes_nothing(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $this->api('PATCH', self::URI, ['revision' => 1, 'fields' => ['headline' => 'Newer tab headline']])->assertOk();
        $before = $this->snapshot($user);

        $this->api('PATCH', self::URI, ['revision' => 1, 'fields' => ['headline' => 'Older tab headline']])
            ->assertConflict()->assertExactJson(self::STALE);
        $this->api('PATCH', self::URI, ['revision' => 3, 'fields' => ['headline' => 'Future tab headline']])
            ->assertConflict()->assertExactJson(self::STALE);

        $this->assertSame($before, $this->snapshot($user));
    }

    /**
     * @return array<string, array{CoachState}>
     */
    public static function deniedStates(): array
    {
        return [
            'deactivated' => [CoachState::Deactivated],
            'suspended' => [CoachState::Suspended],
            'ineligible' => [CoachState::Ineligible],
        ];
    }

    #[DataProvider('deniedStates')]
    public function test_states_without_edit_profile_get_the_generic_403_and_write_nothing(CoachState $state): void
    {
        $user = $this->signedInCoach($state);
        $before = $this->snapshot($user);

        // Even a stale revision or an invalid body gets the capability denial first (contracts §0.3).
        foreach ([['revision' => 1, 'fields' => ['headline' => 'Not permitted here']], ['revision' => 99], ['user_id' => 1]] as $body) {
            $this->api('PATCH', self::URI, $body)->assertForbidden()->assertExactJson(self::DENIED);
        }

        $this->assertSame($before, $this->snapshot($user));
    }

    public function test_no_profile_or_a_draft_gets_404_on_save_before_validation(): void
    {
        foreach ([CoachState::None, CoachState::Draft] as $state) {
            $this->jar = [];
            $this->signedInCoach($state);

            $this->api('PATCH', self::URI, ['revision' => 1, 'fields' => ['headline' => 'Nothing to save to']])
                ->assertNotFound()->assertExactJson(self::NO_PROFILE);
            $this->api('PATCH', self::URI, ['user_id' => 1])->assertNotFound()->assertExactJson(self::NO_PROFILE);
        }
    }

    public function test_a_restriction_committed_after_the_editor_opened_gets_403_and_keeps_the_profile(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $this->api('GET', self::URI)->assertOk();
        $before = $this->snapshot($user);

        CoachProfile::query()->where('user_id', $user->id)->update(['restricted_at' => now()]);
        $restricted = $this->snapshot($user);

        $response = $this->api('PATCH', self::URI, ['revision' => 1, 'fields' => ['headline' => 'After the restriction']])
            ->assertForbidden()->assertExactJson(self::DENIED);

        foreach (['restrict', 'suspend', 'reason'] as $needle) {
            $this->assertStringNotContainsString($needle, strtolower($response->getContent()));
        }
        $this->assertSame($restricted, $this->snapshot($user));
        $this->assertNotSame($before, $restricted);
    }

    public function test_an_eligibility_loss_committed_after_the_editor_opened_gets_403_and_keeps_the_profile(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $this->api('GET', self::URI)->assertOk();

        $this->removeFromCoachAllowlist($user);
        $before = $this->snapshot($user);

        $this->api('PATCH', self::URI, ['revision' => 1, 'fields' => ['headline' => 'After eligibility loss']])
            ->assertForbidden()->assertExactJson(self::DENIED);

        $this->assertSame($before, $this->snapshot($user));
        // The read-only view stays available (FR-079).
        $this->api('GET', self::URI)->assertOk()->assertJsonPath('data.read_only', true);
    }

    public function test_a_save_response_after_an_unrelated_revision_bump_uses_the_new_revision(): void
    {
        $this->signedInCoach(CoachState::Active);

        $this->api('PATCH', self::URI, ['revision' => 1, 'fields' => ['headline' => 'First save here']])->assertJsonPath('data.revision', 2);
        $this->api('PATCH', self::URI, ['revision' => 2, 'fields' => ['headline' => 'Second save here']])->assertJsonPath('data.revision', 3);
    }
}
