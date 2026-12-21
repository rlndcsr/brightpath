<?php

namespace Tests\Feature\Coach;

use App\Enums\CoachState;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * Coach field rules over HTTP on the draft path (contracts §9; data-model §4; TR-005; FR-015 to FR-028): every
 * boundary, the catalogs, the verbatim messages and their keys, the envelope tokens, and unknown or protected keys.
 * A rejected save writes nothing. Lengths count Unicode code points after NFC and trimming.
 */
class CoachFieldValidationTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, RefreshDatabase;

    private const URI = '/api/v1/coach/onboarding-draft';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->signedInCoach(CoachState::None);
        CoachOnboardingDraft::factory()->for($this->user)->complete()->create();
    }

    private function save(array $input): TestResponse
    {
        return $this->api('PATCH', self::URI, $this->draftTokens($this->user, $input));
    }

    private function saved(): array
    {
        return CoachOnboardingDraft::query()->where('user_id', $this->user->id)->first()->getAttributes();
    }

    /**
     * Draft-rule cases (a plain save): [fields, error key, message] or [fields, null, null] when accepted.
     *
     * @return array<string, array{array<string, mixed>, ?string, ?string}>
     */
    public static function draftCases(): array
    {
        $links = fn (int $n) => array_map(fn ($i) => "https://example.com/work-{$i}", range(1, $n));
        $skills = fn (int $n) => array_map(fn ($i) => "Skill {$i}", range(1, $n));
        $longLink = 'https://example.com/'.str_repeat('a', 2048 - strlen('https://example.com/'));

        return [
            'headline 80' => [['headline' => str_repeat('é', 80)], null, null],
            'headline 81' => [['headline' => str_repeat('é', 81)], 'fields.headline', 'Keep your headline to 80 characters or fewer.'],
            'headline 4 deferred' => [['headline' => 'Abcd'], null, null],
            'headline control character' => [['headline' => "Laravel\u{0007}coach"], 'fields.headline', 'Remove unsupported characters from your headline.'],
            'headline bidi override' => [['headline' => "Laravel \u{202E}coach"], 'fields.headline', 'Remove unsupported characters from your headline.'],
            'headline not a string' => [['headline' => ['x']], 'fields.headline', 'Remove unsupported characters from your headline.'],
            'headline markup stored as text' => [['headline' => '<b>Laravel</b> coach'], null, null],
            'introduction 600' => [['introduction' => str_repeat('a', 600)], null, null],
            'introduction 601' => [['introduction' => str_repeat('a', 601)], 'fields.introduction', 'Keep your introduction to 600 characters or fewer.'],
            'introduction line breaks' => [['introduction' => "Line one\nLine two\tand a tab"], null, null],
            'introduction control character' => [['introduction' => "Line\u{0000}two"], 'fields.introduction', 'Remove unsupported characters from your introduction.'],
            'languages not in catalog' => [['languages' => ['xx']], 'fields.languages', 'Choose languages from the list.'],
            'languages repeated' => [['languages' => ['en', 'en']], 'fields.languages', 'Each language can be chosen once.'],
            'languages all sixteen' => [['languages' => ['fil', 'ceb', 'hil', 'ilo', 'war', 'pam', 'bik', 'pag', 'en', 'cmn', 'ja', 'ko', 'es', 'fr', 'de', 'ar']], null, null],
            'languages empty deferred' => [['languages' => []], null, null],
            'learning areas not in catalog' => [['learning_areas' => ['cooking']], 'fields.learning_areas', 'Choose learning areas from the list.'],
            'learning areas repeated' => [['learning_areas' => ['academics', 'academics']], 'fields.learning_areas', 'Each learning area can be chosen once.'],
            'learning areas all six' => [['learning_areas' => ['academics', 'technology', 'languages', 'creative_skills', 'career_business', 'gaming_hobbies']], null, null],
            'skills 12' => [['skills' => $skills(12)], null, null],
            'skills 13' => [['skills' => $skills(13)], 'fields.skills', 'Add up to 12 skills.'],
            'skill 1 character' => [['skills' => ['Laravel', 'A']], 'fields.skills.1', 'Use 2 to 50 characters for each skill.'],
            'skill 50 characters' => [['skills' => [str_repeat('b', 50)]], null, null],
            'skill 51 characters' => [['skills' => [str_repeat('b', 51)]], 'fields.skills.0', 'Use 2 to 50 characters for each skill.'],
            'skill duplicate case-insensitive' => [['skills' => ['Python', 'python']], 'fields.skills.1', 'Each skill can be added once.'],
            'skill duplicate after whitespace collapse' => [['skills' => ['Web design', "Web \u{00A0} design"]], 'fields.skills.1', 'Each skill can be added once.'],
            'skill control character' => [['skills' => ["Web\u{0007}"]], 'fields.skills.0', 'Remove unsupported characters from this skill.'],
            'experience 1000' => [['experience' => str_repeat('x', 1000)], null, null],
            'experience 1001' => [['experience' => str_repeat('x', 1001)], 'fields.experience', 'Keep your experience to 1,000 characters or fewer.'],
            'education 500' => [['education' => str_repeat('x', 500)], null, null],
            'education 501' => [['education' => str_repeat('x', 501)], 'fields.education', 'Keep your education to 500 characters or fewer.'],
            'certifications 501' => [['certifications' => str_repeat('x', 501)], 'fields.certifications', 'Keep your certifications to 500 characters or fewer.'],
            'links 3' => [['portfolio_links' => $links(3)], null, null],
            'links 4' => [['portfolio_links' => $links(4)], 'fields.portfolio_links', 'Add up to 3 links.'],
            'link not http' => [['portfolio_links' => ['ftp://example.com/file']], 'fields.portfolio_links.0', 'Enter a full link starting with http:// or https://.'],
            'link javascript' => [['portfolio_links' => ['javascript:alert(1)']], 'fields.portfolio_links.0', 'Enter a full link starting with http:// or https://.'],
            'link without scheme' => [['portfolio_links' => ['example.com']], 'fields.portfolio_links.0', 'Enter a full link starting with http:// or https://.'],
            'link 2048' => [['portfolio_links' => [$longLink]], null, null],
            'link 2049' => [['portfolio_links' => [$longLink.'a']], 'fields.portfolio_links.0', 'Keep each link to 2,048 characters or fewer.'],
            'link credentials' => [['portfolio_links' => ['https://user:secret@example.com/']], 'fields.portfolio_links.0', 'Remove the username or password from this link.'],
            'link duplicate after normalization' => [['portfolio_links' => ['https://Example.com', 'https://example.com:443/']], 'fields.portfolio_links.1', 'Each link can be added once.'],
            'unknown field key' => [['hourly_rate' => 500], 'fields.hourly_rate', "This field can't be changed here."],
            'protected field key' => [['participation_status' => 'active'], 'fields.participation_status', "This field can't be changed here."],
            'suggested label ignored' => [['skills' => ['Suggested: Laravel']], null, null],
        ];
    }

    #[DataProvider('draftCases')]
    public function test_draft_rules(array $fields, ?string $key, ?string $message): void
    {
        $before = $this->saved();

        $response = $this->save(['step' => 1, 'fields' => $fields]);

        if ($key === null) {
            $response->assertOk();

            return;
        }

        $response->assertUnprocessable()->assertJsonPath('errors', [$key => [$message]]);
        $this->assertSame($before, $this->saved(), 'A rejected save writes nothing.');
    }

    /**
     * Strict-rule cases (Continue on the field's step): [step, fields, error key, message] or null when accepted.
     *
     * @return array<string, array{int, array<string, mixed>, ?string, ?string}>
     */
    public static function strictCases(): array
    {
        return [
            'headline missing' => [1, ['headline' => null], 'fields.headline', 'Enter a professional headline.'],
            'headline 4' => [1, ['headline' => 'Abcd'], 'fields.headline', 'Use 5 to 80 characters for your headline.'],
            'headline 5' => [1, ['headline' => 'Abcde'], null, null],
            'headline 5 after trimming' => [1, ['headline' => '   Abcd   '], 'fields.headline', 'Use 5 to 80 characters for your headline.'],
            // Sent values always pass the draft rules first, so an over-long value gets the draft (maximum) message.
            'headline 81' => [1, ['headline' => str_repeat('a', 81)], 'fields.headline', 'Keep your headline to 80 characters or fewer.'],
            'headline combining characters count after NFC' => [1, ['headline' => str_repeat("e\u{0301}", 80)], null, null],
            'introduction missing' => [1, ['introduction' => ''], 'fields.introduction', 'Write a professional introduction.'],
            'introduction 39' => [1, ['introduction' => str_repeat('a', 39)], 'fields.introduction', 'Use 40 to 600 characters for your introduction.'],
            'introduction 40' => [1, ['introduction' => str_repeat('a', 40)], null, null],
            'introduction 601' => [1, ['introduction' => str_repeat('a', 601)], 'fields.introduction', 'Keep your introduction to 600 characters or fewer.'],
            'languages none' => [1, ['languages' => []], 'fields.languages', 'Choose at least one language.'],
            'learning areas none' => [2, ['learning_areas' => []], 'fields.learning_areas', 'Choose at least one learning area.'],
            'skills none' => [2, ['skills' => []], 'fields.skills', 'Add at least one skill.'],
            'skills one' => [2, ['skills' => ['Laravel']], null, null],
            'optional step 3 empty' => [3, ['experience' => null, 'education' => null, 'certifications' => null, 'portfolio_links' => []], null, null],
        ];
    }

    #[DataProvider('strictCases')]
    public function test_strict_rules_on_continue(int $step, array $fields, ?string $key, ?string $message): void
    {
        $before = $this->saved();

        $response = $this->save(['step' => $step, 'advance' => true, 'fields' => $fields]);

        if ($key === null) {
            $response->assertOk()->assertJsonPath('data.draft.current_step', $step + 1);

            return;
        }

        $response->assertUnprocessable();
        $this->assertSame([$message], $response->json('errors')[$key] ?? null, $key);
        $this->assertSame($before, $this->saved(), 'A failed Continue saves nothing.');
    }

    public function test_values_are_stored_normalized(): void
    {
        $this->save(['step' => 2, 'fields' => [
            'headline' => "  Cafe\u{0301} coach  ",
            'introduction' => "First line\r\nSecond line",
            'skills' => ['  Web   design  ', 'Laravel'],
        ]])->assertOk()
            ->assertJsonPath('data.draft.fields.headline', "Caf\u{00E9} coach")
            ->assertJsonPath('data.draft.fields.introduction', "First line\nSecond line")
            ->assertJsonPath('data.draft.fields.skills', ['Web design', 'Laravel']);
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function envelopeCases(): array
    {
        return [
            'draft_id missing' => [['draft_id' => null], 'draft_id', 'Reload the page and try again.'],
            'draft_id not a string' => [['draft_id' => ['x']], 'draft_id', 'Reload the page and try again.'],
            'revision missing' => [['revision' => null], 'revision', 'Reload the page and try again.'],
            'revision not an integer' => [['revision' => 'four'], 'revision', 'Reload the page and try again.'],
            'revision zero' => [['revision' => 0], 'revision', 'Reload the page and try again.'],
            'step missing' => [['step' => null], 'step', 'Reload the page and try again.'],
            'step 0' => [['step' => 0], 'step', 'Reload the page and try again.'],
            'step 5' => [['step' => 5], 'step', 'Reload the page and try again.'],
            'advance not boolean' => [['advance' => 'yes'], 'advance', 'Reload the page and try again.'],
            'fields not an object' => [['fields' => 'headline'], 'fields', 'Reload the page and try again.'],
            'user_id' => [['user_id' => 1], 'user_id', "This field can't be changed here."],
            'status' => [['status' => 'active'], 'status', "This field can't be changed here."],
            'completeness' => [['completeness' => 100], 'completeness', "This field can't be changed here."],
            'activation_basis' => [['activation_basis' => 'production'], 'activation_basis', "This field can't be changed here."],
            'current_step' => [['current_step' => 4], 'current_step', "This field can't be changed here."],
            'legal acceptance' => [['accepted_terms' => true], 'accepted_terms', "This field can't be changed here."],
        ];
    }

    #[DataProvider('envelopeCases')]
    public function test_the_envelope_and_unknown_keys(array $override, string $key, string $message): void
    {
        $before = $this->saved();
        $input = array_merge($this->draftTokens($this->user, ['step' => 1]), $override);

        $this->api('PATCH', self::URI, array_filter($input, fn ($value) => $value !== null))
            ->assertUnprocessable()
            ->assertJsonPath("errors.{$key}", [$message]);

        $this->assertSame($before, $this->saved());
    }

    // ─── Profile path (PATCH /api/v1/coach/profile): the strict rules for every sent key ──────────────────

    private const PROFILE = '/api/v1/coach/profile';

    /**
     * Profile cases: [fields, error key, message] or [fields, null, null] when accepted. The strict rules apply to
     * every sent key (FR-046): required fields cannot be emptied, optional fields can be cleared, and the length
     * messages are the strict ones ("Use 5 to 80 characters", contracts §9).
     *
     * @return array<string, array{array<string, mixed>, ?string, ?string}>
     */
    public static function profileCases(): array
    {
        $links = fn (int $n) => array_map(fn ($i) => "https://example.com/work-{$i}", range(1, $n));
        $skills = fn (int $n) => array_map(fn ($i) => "Skill {$i}", range(1, $n));

        return [
            'headline null' => [['headline' => null], 'fields.headline', 'Enter a professional headline.'],
            'headline blank' => [['headline' => '   '], 'fields.headline', 'Enter a professional headline.'],
            'headline 4' => [['headline' => 'Abcd'], 'fields.headline', 'Use 5 to 80 characters for your headline.'],
            'headline 5' => [['headline' => 'Abcde'], null, null],
            'headline 80' => [['headline' => str_repeat('é', 80)], null, null],
            'headline 81' => [['headline' => str_repeat('é', 81)], 'fields.headline', 'Use 5 to 80 characters for your headline.'],
            'headline control character' => [['headline' => "Laravel\u{0007}coach"], 'fields.headline', 'Remove unsupported characters from your headline.'],
            'introduction empty' => [['introduction' => ''], 'fields.introduction', 'Write a professional introduction.'],
            'introduction 39' => [['introduction' => str_repeat('a', 39)], 'fields.introduction', 'Use 40 to 600 characters for your introduction.'],
            'introduction 40' => [['introduction' => str_repeat('a', 40)], null, null],
            'introduction 601' => [['introduction' => str_repeat('a', 601)], 'fields.introduction', 'Use 40 to 600 characters for your introduction.'],
            'languages empty' => [['languages' => []], 'fields.languages', 'Choose at least one language.'],
            'languages not in catalog' => [['languages' => ['xx']], 'fields.languages', 'Choose languages from the list.'],
            'languages repeated' => [['languages' => ['en', 'en']], 'fields.languages', 'Each language can be chosen once.'],
            'learning areas empty' => [['learning_areas' => []], 'fields.learning_areas', 'Choose at least one learning area.'],
            'learning areas not in catalog' => [['learning_areas' => ['cooking']], 'fields.learning_areas', 'Choose learning areas from the list.'],
            'skills empty' => [['skills' => []], 'fields.skills', 'Add at least one skill.'],
            'skills 12' => [['skills' => $skills(12)], null, null],
            'skills 13' => [['skills' => $skills(13)], 'fields.skills', 'Add up to 12 skills.'],
            'skill 1 character' => [['skills' => ['A']], 'fields.skills.0', 'Use 2 to 50 characters for each skill.'],
            'skill duplicate' => [['skills' => ['Python', 'python']], 'fields.skills.1', 'Each skill can be added once.'],
            'experience cleared' => [['experience' => null], null, null],
            'experience 1001' => [['experience' => str_repeat('x', 1001)], 'fields.experience', 'Keep your experience to 1,000 characters or fewer.'],
            'education cleared' => [['education' => ''], null, null],
            'education 501' => [['education' => str_repeat('x', 501)], 'fields.education', 'Keep your education to 500 characters or fewer.'],
            'certifications 501' => [['certifications' => str_repeat('x', 501)], 'fields.certifications', 'Keep your certifications to 500 characters or fewer.'],
            'links cleared' => [['portfolio_links' => []], null, null],
            'links 3' => [['portfolio_links' => $links(3)], null, null],
            'links 4' => [['portfolio_links' => $links(4)], 'fields.portfolio_links', 'Add up to 3 links.'],
            'link javascript' => [['portfolio_links' => ['javascript:alert(1)']], 'fields.portfolio_links.0', 'Enter a full link starting with http:// or https://.'],
            'link credentials' => [['portfolio_links' => ['https://user:secret@example.com/']], 'fields.portfolio_links.0', 'Remove the username or password from this link.'],
            'link duplicate after normalization' => [['portfolio_links' => ['https://Example.com', 'https://example.com:443/']], 'fields.portfolio_links.1', 'Each link can be added once.'],
            'unknown field key' => [['hourly_rate' => 500], 'fields.hourly_rate', "This field can't be changed here."],
            'protected field key' => [['participation_status' => 'active'], 'fields.participation_status', "This field can't be changed here."],
        ];
    }

    #[DataProvider('profileCases')]
    public function test_profile_rules(array $fields, ?string $key, ?string $message): void
    {
        $this->jar = [];
        $user = $this->signedInCoach(CoachState::Active);
        $before = $this->profileSnapshot($user);

        $response = $this->api('PATCH', self::PROFILE, ['revision' => 1, 'fields' => $fields]);

        if ($key === null) {
            $response->assertOk();

            return;
        }

        $response->assertUnprocessable()->assertJsonPath('errors', [$key => [$message]]);
        $this->assertSame($before, $this->profileSnapshot($user), 'A rejected save writes nothing.');
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function profileEnvelopeCases(): array
    {
        return [
            'revision missing' => [['revision' => null], 'revision', 'Reload the page and try again.'],
            'revision not an integer' => [['revision' => 'seven'], 'revision', 'Reload the page and try again.'],
            'revision zero' => [['revision' => 0], 'revision', 'Reload the page and try again.'],
            'fields not an object' => [['fields' => 'headline'], 'fields', 'Reload the page and try again.'],
            'photo_id not a string' => [['photo_id' => ['x']], 'photo_id', 'Reload the page and try again.'],
            'user_id' => [['user_id' => 1], 'user_id', "This field can't be changed here."],
            'status' => [['status' => 'active'], 'status', "This field can't be changed here."],
            'verification' => [['verification' => 'verified'], 'verification', "This field can't be changed here."],
            'completeness' => [['completeness' => 100], 'completeness', "This field can't be changed here."],
            'draft_id' => [['draft_id' => '01JF8XZ5AAAAAAAAAAAAAAAAAA'], 'draft_id', "This field can't be changed here."],
            'step' => [['step' => 1], 'step', "This field can't be changed here."],
        ];
    }

    #[DataProvider('profileEnvelopeCases')]
    public function test_the_profile_envelope_and_unknown_keys(array $override, string $key, string $message): void
    {
        $this->jar = [];
        $user = $this->signedInCoach(CoachState::Active);
        $before = $this->profileSnapshot($user);
        $input = array_filter(array_merge(['revision' => 1], $override), fn ($value) => $value !== null);

        $this->api('PATCH', self::PROFILE, $input)->assertUnprocessable()->assertJsonPath('errors', [$key => [$message]]);

        $this->assertSame($before, $this->profileSnapshot($user));
    }

    public function test_profile_values_are_stored_normalized(): void
    {
        $this->jar = [];
        $this->signedInCoach(CoachState::Active);

        $this->api('PATCH', self::PROFILE, ['revision' => 1, 'fields' => [
            'headline' => "  Cafe\u{0301} coach  ",
            'introduction' => "First line and more text to reach forty characters.\r\nSecond line",
            'skills' => ['  Web   design  ', 'Laravel'],
        ]])->assertOk()
            ->assertJsonPath('data.profile.headline', "Caf\u{00E9} coach")
            ->assertJsonPath('data.profile.introduction', "First line and more text to reach forty characters.\nSecond line")
            ->assertJsonPath('data.profile.skills', ['Web design', 'Laravel']);
    }

    public function test_profile_errors_never_echo_the_submitted_value(): void
    {
        $this->jar = [];
        $this->signedInCoach(CoachState::Active);
        $secret = 'fictional-value-'.bin2hex(random_bytes(4));

        $body = $this->api('PATCH', self::PROFILE, ['revision' => 1, 'fields' => ['headline' => str_repeat('a', 81).$secret, 'unknown' => $secret], $secret => 1])
            ->assertUnprocessable()->getContent();

        $this->assertSame(1, substr_count($body, $secret));
    }

    /**
     * @return array<string, mixed>
     */
    private function profileSnapshot(User $user): array
    {
        $profile = CoachProfile::query()->where('user_id', $user->id)->first();

        return [
            $profile->getAttributes(),
            $profile->languages()->get()->map->getAttributes()->all(),
            $profile->learningAreas()->get()->map->getAttributes()->all(),
            $profile->skills()->get()->map->getAttributes()->all(),
        ];
    }

    public function test_field_and_envelope_errors_never_echo_the_submitted_value(): void
    {
        $secret = 'fictional-value-'.bin2hex(random_bytes(4));

        $body = $this->save(['step' => 1, 'fields' => ['headline' => str_repeat('a', 81).$secret, 'unknown' => $secret], $secret => 1])
            ->assertUnprocessable()->getContent();

        // The unknown key itself is named (it is the field), but no submitted value is echoed.
        $this->assertSame(1, substr_count($body, $secret));
        $this->assertStringContainsString('"'.$secret.'":["This field can', $body);
    }
}
