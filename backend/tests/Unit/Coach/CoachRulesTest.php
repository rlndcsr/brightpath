<?php

namespace Tests\Unit\Coach;

use App\Coach\Support\CoachRules;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * TR-005 at the domain level (FR-015 to FR-025, FR-028; data-model §4; contracts §9): the draft and strict rule
 * sets shared by the Form Requests and activation. Messages are asserted verbatim.
 */
class CoachRulesTest extends TestCase
{
    // ----- Headline (5 to 80) ---------------------------------------------------------------------------------

    public function test_headline_strict_boundaries(): void
    {
        $this->assertStrictError(['headline' => str_repeat('a', 4)], 'fields.headline', 'Use 5 to 80 characters for your headline.');
        $this->assertStrictPasses(['headline' => str_repeat('a', 5)]);
        $this->assertStrictPasses(['headline' => str_repeat('é', 80)]);
        $this->assertStrictError(['headline' => str_repeat('a', 81)], 'fields.headline', 'Use 5 to 80 characters for your headline.');
        $this->assertStrictError(['headline' => null], 'fields.headline', 'Enter a professional headline.');
        $this->assertStrictError(['headline' => '   '], 'fields.headline', 'Enter a professional headline.');
    }

    public function test_headline_draft_rules_defer_the_minimum_but_keep_the_maximum(): void
    {
        $this->assertDraftPasses(['headline' => 'A']);
        $this->assertDraftPasses(['headline' => null]);
        $this->assertDraftPasses(['headline' => str_repeat('a', 80)]);
        $this->assertDraftError(['headline' => str_repeat('a', 81)], 'fields.headline', 'Keep your headline to 80 characters or fewer.');
        $this->assertDraftError(['headline' => "Coach\u{202E}"], 'fields.headline', 'Remove unsupported characters from your headline.');
        $this->assertDraftError(['headline' => "Two\nlines"], 'fields.headline', 'Remove unsupported characters from your headline.');
        $this->assertDraftError(['headline' => ['array']], 'fields.headline', 'Remove unsupported characters from your headline.');
    }

    // ----- Introduction (40 to 600) ---------------------------------------------------------------------------

    public function test_introduction_boundaries(): void
    {
        $this->assertStrictError(['introduction' => str_repeat('a', 39)], 'fields.introduction', 'Use 40 to 600 characters for your introduction.');
        $this->assertStrictPasses(['introduction' => str_repeat('a', 40)]);
        $this->assertStrictPasses(['introduction' => str_repeat("a\n", 300)]);
        $this->assertStrictError(['introduction' => str_repeat('a', 601)], 'fields.introduction', 'Use 40 to 600 characters for your introduction.');
        $this->assertStrictError(['introduction' => ''], 'fields.introduction', 'Write a professional introduction.');
        $this->assertDraftPasses(['introduction' => 'Short']);
        $this->assertDraftError(['introduction' => str_repeat('a', 601)], 'fields.introduction', 'Keep your introduction to 600 characters or fewer.');
        $this->assertDraftError(['introduction' => "Bell\x07"], 'fields.introduction', 'Remove unsupported characters from your introduction.');
    }

    public function test_line_breaks_are_normalized_before_counting(): void
    {
        // 300 CRLF pairs become 300 LF characters: 40 + 300 = 340 code points, within 600.
        $text = str_repeat('a', 40).str_repeat("\r\n", 300).'b';
        $validated = CoachRules::validate(['introduction' => $text], strict: false);

        $this->assertSame(str_repeat('a', 40).str_repeat("\n", 300).'b', $validated['introduction']);
    }

    // ----- Optional long text ---------------------------------------------------------------------------------

    /**
     * @return array<string, array{string, int, string}>
     */
    public static function optionalTextFields(): array
    {
        return [
            'experience' => ['experience', 1000, 'Keep your experience to 1,000 characters or fewer.'],
            'education' => ['education', 500, 'Keep your education to 500 characters or fewer.'],
            'certifications' => ['certifications', 500, 'Keep your certifications to 500 characters or fewer.'],
        ];
    }

    #[DataProvider('optionalTextFields')]
    public function test_optional_text_boundaries(string $field, int $max, string $message): void
    {
        foreach ([false, true] as $strict) {
            $this->assertPasses([$field => str_repeat('a', $max - 1)], $strict);
            $this->assertPasses([$field => str_repeat('a', $max)], $strict);
            $this->assertError([$field => str_repeat('a', $max + 1)], $strict, "fields.{$field}", $message);
            $this->assertPasses([$field => null], $strict);
        }

        $this->assertNull(CoachRules::validate([$field => "  \n "], strict: false)[$field], 'whitespace-only clears the field');
    }

    // ----- Languages and learning areas -----------------------------------------------------------------------

    public function test_languages_are_catalog_values_chosen_once(): void
    {
        $this->assertStrictPasses(['languages' => ['fil', 'en']]);
        $this->assertStrictPasses(['languages' => ['fil', 'ceb', 'hil', 'ilo', 'war', 'pam', 'bik', 'pag', 'en', 'cmn', 'ja', 'ko', 'es', 'fr', 'de', 'ar']]);
        $this->assertStrictError(['languages' => []], 'fields.languages', 'Choose at least one language.');
        $this->assertStrictError(['languages' => null], 'fields.languages', 'Choose at least one language.');
        $this->assertDraftPasses(['languages' => []]);
        $this->assertDraftError(['languages' => ['xx']], 'fields.languages', 'Choose languages from the list.');
        $this->assertDraftError(['languages' => ['EN']], 'fields.languages', 'Choose languages from the list.');
        $this->assertDraftError(['languages' => ['Filipino (custom)']], 'fields.languages', 'Choose languages from the list.');
        $this->assertDraftError(['languages' => [1]], 'fields.languages', 'Choose languages from the list.');
        $this->assertDraftError(['languages' => ['en', 'en']], 'fields.languages', 'Each language can be chosen once.');
        $this->assertDraftError(['languages' => 'en'], 'fields.languages', 'Choose languages from the list.');
        $this->assertDraftError(['languages' => ['a' => 'en']], 'fields.languages', 'Choose languages from the list.');
    }

    public function test_learning_areas_are_catalog_values_chosen_once(): void
    {
        $this->assertStrictPasses(['learning_areas' => ['academics', 'technology', 'languages', 'creative_skills', 'career_business', 'gaming_hobbies']]);
        $this->assertStrictError(['learning_areas' => []], 'fields.learning_areas', 'Choose at least one learning area.');
        $this->assertDraftError(['learning_areas' => ['coding']], 'fields.learning_areas', 'Choose learning areas from the list.');
        $this->assertDraftError(['learning_areas' => ['technology', 'technology']], 'fields.learning_areas', 'Each learning area can be chosen once.');
        $this->assertDraftError(['learning_areas' => array_fill(0, 7, 'technology')], 'fields.learning_areas', 'Each learning area can be chosen once.');
    }

    // ----- Skills (1 to 12; each 2 to 50) ---------------------------------------------------------------------

    public function test_skill_count_boundaries(): void
    {
        $this->assertStrictError(['skills' => []], 'fields.skills', 'Add at least one skill.');
        $this->assertStrictPasses(['skills' => ['Laravel']]);
        $this->assertStrictPasses(['skills' => $this->skills(12)]);
        $this->assertStrictError(['skills' => $this->skills(13)], 'fields.skills', 'Add up to 12 skills.');
        $this->assertDraftPasses(['skills' => []]);
        $this->assertDraftError(['skills' => $this->skills(13)], 'fields.skills', 'Add up to 12 skills.');
    }

    public function test_each_skill_is_2_to_50_characters_even_in_a_saved_draft(): void
    {
        foreach ([false, true] as $strict) {
            $this->assertError(['skills' => ['A']], $strict, 'fields.skills.0', 'Use 2 to 50 characters for each skill.');
            $this->assertPasses(['skills' => ['Go']], $strict);
            $this->assertPasses(['skills' => [str_repeat('s', 50)]], $strict);
            $this->assertError(['skills' => ['Laravel', str_repeat('s', 51)]], $strict, 'fields.skills.1', 'Use 2 to 50 characters for each skill.');
        }
    }

    public function test_skills_are_unique_case_insensitively_after_normalization(): void
    {
        $this->assertDraftError(['skills' => ['Python', 'python']], 'fields.skills.1', 'Each skill can be added once.');
        $this->assertDraftError(['skills' => ['Web design', ' Web   DESIGN ']], 'fields.skills.1', 'Each skill can be added once.');
        $this->assertDraftError(['skills' => ['Straße', 'STRASSE']], 'fields.skills.1', 'Each skill can be added once.');
        $this->assertDraftPasses(['skills' => ['Español', 'Espanol']]);

        $validated = CoachRules::validate(['skills' => ["  Web \t design "]], strict: false);
        $this->assertSame(['Web design'], $validated['skills']);
    }

    public function test_every_skill_passes_the_same_rules_and_no_suggested_flag_exists(): void
    {
        $this->assertDraftError(['skills' => [['name' => 'Laravel', 'suggested' => true]]], 'fields.skills.0', 'Remove unsupported characters from this skill.');
        $this->assertDraftError(['skills' => ["Lara\u{202E}vel"]], 'fields.skills.0', 'Remove unsupported characters from this skill.');
        $this->assertDraftError(['suggested_skills' => ['Laravel']], 'fields.suggested_skills', "This field can't be changed here.");
        $this->assertDraftError(['skills' => 'Laravel'], 'fields.skills', 'Remove unsupported characters from this skill.');
    }

    // ----- Portfolio links (0 to 3) ---------------------------------------------------------------------------

    public function test_portfolio_link_rules(): void
    {
        $this->assertStrictPasses(['portfolio_links' => []]);
        $this->assertStrictPasses(['portfolio_links' => ['https://example.com/a', 'https://example.com/b', 'http://example.org']]);
        $this->assertStrictError(['portfolio_links' => ['https://example.com/a', 'https://example.com/b', 'https://example.com/c', 'https://example.com/d']], 'fields.portfolio_links', 'Add up to 3 links.');
        $this->assertDraftError(['portfolio_links' => ['ftp://example.com']], 'fields.portfolio_links.0', 'Enter a full link starting with http:// or https://.');
        $this->assertDraftError(['portfolio_links' => ['javascript:alert(1)']], 'fields.portfolio_links.0', 'Enter a full link starting with http:// or https://.');
        $this->assertDraftError(['portfolio_links' => [42]], 'fields.portfolio_links.0', 'Enter a full link starting with http:// or https://.');
        $this->assertDraftError(['portfolio_links' => ['https://user:secret@example.com']], 'fields.portfolio_links.0', 'Remove the username or password from this link.');
        $this->assertDraftError(['portfolio_links' => ['https://example.com/a', 'HTTPS://EXAMPLE.com/a#top']], 'fields.portfolio_links.1', 'Each link can be added once.');

        $prefix = 'https://example.com/';
        $this->assertDraftPasses(['portfolio_links' => [$prefix.str_repeat('a', 2048 - strlen($prefix))]]);
        $this->assertDraftError(['portfolio_links' => [$prefix.str_repeat('a', 2049 - strlen($prefix))]], 'fields.portfolio_links.0', 'Keep each link to 2,048 characters or fewer.');
    }

    public function test_links_are_stored_as_entered_after_trimming(): void
    {
        $validated = CoachRules::validate(['portfolio_links' => ['  https://Example.com/Work?b=2&a=1  ']], strict: false);

        $this->assertSame(['https://Example.com/Work?b=2&a=1'], $validated['portfolio_links']);
    }

    // ----- Keys -----------------------------------------------------------------------------------------------

    /**
     * @return array<string, array{string}>
     */
    public static function protectedKeys(): array
    {
        $keys = ['user_id', 'id', 'status', 'participation_status', 'lifecycle_status', 'activation_basis',
            'restricted_at', 'verification', 'verified', 'completeness', 'checklist', 'revision', 'photo',
            'date_of_birth', 'age', 'birthdate', 'id_document', 'identity_document', 'qualification_evidence',
            'terms_accepted', 'consent', 'legal_acceptance'];

        return array_combine($keys, array_map(fn ($key) => [$key], $keys));
    }

    /**
     * FR-012, FR-049, FR-099, SPR-002: unknown, protected, prohibited-collection and legal-acceptance keys are
     * rejected as unknown, and nothing in the request is accepted.
     */
    #[DataProvider('protectedKeys')]
    public function test_unknown_and_protected_keys_are_rejected(string $key): void
    {
        $this->assertDraftError(['headline' => 'Valid headline', $key => 'x'], "fields.{$key}", "This field can't be changed here.");
        $this->assertStrictError(['headline' => 'Valid headline', $key => true], "fields.{$key}", "This field can't be changed here.");
    }

    public function test_markup_is_kept_as_text(): void
    {
        $headline = '<b>Laravel</b> & <script>alert(1)</script>';
        $validated = CoachRules::validate(['headline' => $headline], strict: false);

        $this->assertSame($headline, $validated['headline']);
    }

    public function test_absent_keys_are_not_validated_and_arrays_clear_with_null_or_empty_string(): void
    {
        $validated = CoachRules::validate(['languages' => null, 'skills' => '', 'headline' => ''], strict: false);

        $this->assertSame(['languages' => [], 'skills' => [], 'headline' => null], $validated);
    }

    public function test_only_the_requested_keys_are_validated_strictly(): void
    {
        // Step 2 strict keys on a document whose step 1 is still incomplete.
        $data = array_merge($this->emptyDocument(), ['learning_areas' => ['technology'], 'skills' => ['Laravel']]);

        $this->assertSame($data['skills'], CoachRules::validate($data, strict: true, keys: CoachRules::STEP_KEYS[2])['skills']);

        try {
            CoachRules::validate($data, strict: true, keys: CoachRules::STEP_KEYS[1]);
            $this->fail('Step 1 strict rules passed on an empty step 1.');
        } catch (ValidationException $e) {
            $this->assertEqualsCanonicalizing(['fields.headline', 'fields.introduction', 'fields.languages'], array_keys($e->errors()));
        }
    }

    public function test_errors_can_use_another_prefix(): void
    {
        try {
            CoachRules::validate(['headline' => 'abc'], strict: true, prefix: 'profile');
            $this->fail('Expected a validation error.');
        } catch (ValidationException $e) {
            $this->assertSame(['profile.headline' => ['Use 5 to 80 characters for your headline.']], $e->errors());
        }
    }

    // ----- Steps and resume step ------------------------------------------------------------------------------

    public function test_step_keys_follow_the_four_steps(): void
    {
        $this->assertSame([
            1 => ['headline', 'introduction', 'languages'],
            2 => ['learning_areas', 'skills'],
            3 => ['experience', 'education', 'certifications', 'portfolio_links'],
            4 => [],
        ], CoachRules::STEP_KEYS);
        $this->assertEqualsCanonicalizing(CoachRules::KEYS, array_merge(...array_values(CoachRules::STEP_KEYS)));
    }

    public function test_resume_step_is_the_saved_step_or_the_first_step_failing_strict_rules(): void
    {
        $complete = array_merge($this->emptyDocument(), [
            'headline' => 'Laravel coach', 'introduction' => str_repeat('a', 40), 'languages' => ['en'],
            'learning_areas' => ['technology'], 'skills' => ['Laravel'],
        ]);

        $this->assertSame(4, CoachRules::resumeStep(4, $complete));
        $this->assertSame(2, CoachRules::resumeStep(2, $complete));
        $this->assertSame(1, CoachRules::resumeStep(1, $this->emptyDocument()));
        $this->assertSame(1, CoachRules::resumeStep(4, array_merge($complete, ['headline' => null])));
        $this->assertSame(2, CoachRules::resumeStep(3, array_merge($complete, ['skills' => []])));
        $this->assertSame(3, CoachRules::resumeStep(4, array_merge($complete, ['portfolio_links' => ['ftp://x']])));
        $this->assertSame(1, CoachRules::resumeStep(4, []), 'a missing document resumes at step 1');
    }

    public function test_passes_strict_reports_without_throwing(): void
    {
        $this->assertFalse(CoachRules::passesStrict($this->emptyDocument()));
        $this->assertTrue(CoachRules::passesStrict(array_merge($this->emptyDocument(), [
            'headline' => 'Laravel coach', 'introduction' => str_repeat('a', 40), 'languages' => ['en'],
            'learning_areas' => ['technology'], 'skills' => ['Laravel'],
        ])));
    }

    // ----- Helpers --------------------------------------------------------------------------------------------

    /**
     * @return list<string>
     */
    private function skills(int $count): array
    {
        return array_map(fn (int $i) => "Skill {$i}", range(1, $count));
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyDocument(): array
    {
        return array_fill_keys(CoachRules::KEYS, null);
    }

    private function assertStrictPasses(array $fields): void
    {
        $this->assertPasses($fields, true);
    }

    private function assertDraftPasses(array $fields): void
    {
        $this->assertPasses($fields, false);
    }

    private function assertPasses(array $fields, bool $strict): void
    {
        try {
            CoachRules::validate($fields, strict: $strict, keys: array_keys($fields));
            $this->addToAssertionCount(1);
        } catch (ValidationException $e) {
            $this->fail('Unexpected validation errors: '.json_encode($e->errors()));
        }
    }

    private function assertStrictError(array $fields, string $key, string $message): void
    {
        $this->assertError($fields, true, $key, $message);
    }

    private function assertDraftError(array $fields, string $key, string $message): void
    {
        $this->assertError($fields, false, $key, $message);
    }

    private function assertError(array $fields, bool $strict, string $key, string $message): void
    {
        try {
            CoachRules::validate($fields, strict: $strict, keys: array_keys($fields));
            $this->fail("Expected {$key}: {$message}");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors(), json_encode($e->errors()));
            $this->assertSame([$message], $e->errors()[$key]);
        }
    }
}
