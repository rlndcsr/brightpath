<?php

namespace Tests\Unit\Coach;

use App\Coach\CoachProfileCompleteness;
use App\Enums\CoachPhotoState;
use App\Models\CoachProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Unit tests for CoachProfileCompleteness (T035, TR-010, FR-064 to FR-067, research R13).
 *
 * Verifies:
 * - Integer weights summing to 100 (required items 70).
 * - Each component contributes its full weight only when present and valid, and 0 otherwise (FR-065).
 * - The three canonical scores: 70 (required only), 73 (required + education), 100 (all).
 * - Suggestions list zero-score components in weight-descending order.
 * - Components are returned in FR-064 spec order.
 * - Completeness is independent from activation, eligibility and verification (FR-067).
 * - Minimum-length boundaries for text components.
 *
 * Uses SQLite :memory: via RefreshDatabase (relations are loaded from the database).
 */
class CoachProfileCompletenessTest extends TestCase
{
    use RefreshDatabase;

    private CoachProfileCompleteness $completeness;

    protected function setUp(): void
    {
        parent::setUp();
        $this->completeness = new CoachProfileCompleteness;
    }

    // ─── Constants (no DB) ────────────────────────────────────────────────────

    public function test_all_weights_sum_to_100(): void
    {
        $result = $this->completeness->calculate(CoachProfile::factory()->create());
        $this->assertSame(100, array_sum(array_column($result['components'], 'weight')));
    }

    public function test_required_items_sum_to_70(): void
    {
        $required = array_filter(
            $this->completeness->calculate(CoachProfile::factory()->create())['components'],
            fn ($c) => $c['complete'],
        );
        // A fresh factory profile has exactly the five required items complete.
        $this->assertSame(70, array_sum(array_column(array_values($required), 'weight')));
    }

    // ─── Canonical scores ─────────────────────────────────────────────────────

    public function test_minimum_required_profile_scores_70(): void
    {
        // Factory default: headline + introduction + 1 language + 1 learning area + 1 skill; no optionals.
        $profile = CoachProfile::factory()->create();

        $this->assertSame(70, $this->completeness->calculate($profile)['percent']);
    }

    public function test_adding_education_to_minimum_profile_scores_73(): void
    {
        $profile = CoachProfile::factory()->create(['education' => 'BS Computer Science']);

        $this->assertSame(73, $this->completeness->calculate($profile)['percent']);
    }

    public function test_all_components_present_scores_100(): void
    {
        $profile = CoachProfile::factory()->create([
            'experience' => 'Five years as a full-stack developer building web applications.',
            'education' => 'BS Computer Science',
            'certifications' => 'AWS Certified Developer',
            'portfolio_links' => ['https://example.com'],
        ]);
        $photoId = $this->insertPhoto($profile->user_id);
        $profile->forceFill(['photo_id' => $photoId])->save();

        $this->assertSame(100, $this->completeness->calculate($profile->fresh())['percent']);
    }

    // ─── Each component: present and absent ───────────────────────────────────

    public function test_headline_contributes_15_when_present(): void
    {
        // The DB has a NOT NULL constraint on headline; use a too-short value (< 5 chars) for
        // the "invalid headline" case — it satisfies the constraint but fails application validation.
        $profile = CoachProfile::factory()->create(['headline' => 'Hi!']); // 3 chars — below min 5
        $this->assertSame(55, $this->completeness->calculate($profile)['percent'], 'Invalid headline (<5): 70-15=55');

        $profile->forceFill(['headline' => 'Laravel and web development coach'])->save();
        $this->assertSame(70, $this->completeness->calculate($profile->fresh())['percent'], 'Valid headline: 55+15=70');
    }

    public function test_introduction_contributes_20_when_present(): void
    {
        // The DB has a NOT NULL constraint on introduction; use a too-short value (< 40 chars).
        $profile = CoachProfile::factory()->create(['introduction' => str_repeat('x', 20)]); // 20 chars — below min 40
        $this->assertSame(50, $this->completeness->calculate($profile)['percent'], 'Invalid introduction (<40): 70-20=50');

        $profile->forceFill(['introduction' => 'I help beginners build real web projects step by step, at their own pace.'])->save();
        $this->assertSame(70, $this->completeness->calculate($profile->fresh())['percent'], 'Valid introduction: 50+20=70');
    }

    public function test_languages_contributes_10_when_present(): void
    {
        $profile = CoachProfile::factory()->create();
        $profile->languages()->delete();
        $this->assertSame(60, $this->completeness->calculate($profile->fresh())['percent'], 'Without languages: 70-10=60');

        $profile->languages()->create(['language' => 'en', 'position' => 0]);
        $this->assertSame(70, $this->completeness->calculate($profile->fresh())['percent'], 'With language: 60+10=70');
    }

    public function test_learning_areas_contributes_10_when_present(): void
    {
        $profile = CoachProfile::factory()->create();
        $profile->learningAreas()->delete();
        $this->assertSame(60, $this->completeness->calculate($profile->fresh())['percent'], 'Without learning areas: 70-10=60');

        $profile->learningAreas()->create(['learning_area' => 'technology', 'position' => 0]);
        $this->assertSame(70, $this->completeness->calculate($profile->fresh())['percent'], 'With learning area: 60+10=70');
    }

    public function test_skills_contributes_15_when_present(): void
    {
        $profile = CoachProfile::factory()->create();
        $profile->skills()->delete();
        $this->assertSame(55, $this->completeness->calculate($profile->fresh())['percent'], 'Without skills: 70-15=55');

        $profile->skills()->create(['name' => 'Laravel', 'name_key' => 'laravel', 'position' => 0]);
        $this->assertSame(70, $this->completeness->calculate($profile->fresh())['percent'], 'With skill: 55+15=70');
    }

    public function test_photo_contributes_10_when_present(): void
    {
        $profile = CoachProfile::factory()->create();
        $this->assertSame(70, $this->completeness->calculate($profile)['percent'], 'Without photo: 70');

        $photoId = $this->insertPhoto($profile->user_id);
        $profile->forceFill(['photo_id' => $photoId])->save();
        $this->assertSame(80, $this->completeness->calculate($profile->fresh())['percent'], 'With photo: 70+10=80');
    }

    public function test_experience_contributes_10_when_present(): void
    {
        $profile = CoachProfile::factory()->create();
        $this->assertSame(70, $this->completeness->calculate($profile)['percent'], 'Without experience: 70');

        $profile->forceFill(['experience' => 'Five years as a full-stack developer.'])->save();
        $this->assertSame(80, $this->completeness->calculate($profile->fresh())['percent'], 'With experience: 70+10=80');
    }

    public function test_education_contributes_3_when_present(): void
    {
        $profile = CoachProfile::factory()->create();
        $this->assertSame(70, $this->completeness->calculate($profile)['percent'], 'Without education: 70');

        $profile->forceFill(['education' => 'BS Computer Science'])->save();
        $this->assertSame(73, $this->completeness->calculate($profile->fresh())['percent'], 'With education: 70+3=73');
    }

    public function test_certifications_contributes_2_when_present(): void
    {
        $profile = CoachProfile::factory()->create();
        $this->assertSame(70, $this->completeness->calculate($profile)['percent'], 'Without certifications: 70');

        $profile->forceFill(['certifications' => 'AWS Certified Developer'])->save();
        $this->assertSame(72, $this->completeness->calculate($profile->fresh())['percent'], 'With certifications: 70+2=72');
    }

    public function test_portfolio_links_contributes_5_when_present(): void
    {
        $profile = CoachProfile::factory()->create();
        $this->assertSame(70, $this->completeness->calculate($profile)['percent'], 'Without links: 70');

        $profile->forceFill(['portfolio_links' => ['https://example.com']])->save();
        $this->assertSame(75, $this->completeness->calculate($profile->fresh())['percent'], 'With link: 70+5=75');
    }

    // ─── Suggestions ──────────────────────────────────────────────────────────

    public function test_suggestions_contain_all_zero_score_component_keys(): void
    {
        // Factory default: 5 required items complete, 5 optional missing.
        $profile = CoachProfile::factory()->create();
        $result = $this->completeness->calculate($profile);

        $this->assertEqualsCanonicalizing(
            ['photo', 'experience', 'education', 'certifications', 'portfolio_links'],
            $result['suggestions'],
        );
    }

    public function test_suggestions_are_in_weight_descending_order(): void
    {
        // With only required items, optionals are suggested in weight order:
        // photo(10), experience(10), portfolio_links(5), education(3), certifications(2).
        $profile = CoachProfile::factory()->create();
        $result = $this->completeness->calculate($profile);

        $this->assertSame(['photo', 'experience', 'portfolio_links', 'education', 'certifications'], $result['suggestions']);
    }

    public function test_complete_components_are_absent_from_suggestions(): void
    {
        $profile = CoachProfile::factory()->create();
        $result = $this->completeness->calculate($profile);

        foreach (['headline', 'introduction', 'languages', 'learning_areas', 'skills'] as $key) {
            $this->assertNotContains($key, $result['suggestions'], "{$key} is complete; must not appear in suggestions.");
        }
    }

    public function test_no_suggestions_when_all_components_complete(): void
    {
        $profile = CoachProfile::factory()->create([
            'experience' => 'Five years as a full-stack developer.',
            'education' => 'BS Computer Science',
            'certifications' => 'AWS Certified',
            'portfolio_links' => ['https://example.com'],
        ]);
        $photoId = $this->insertPhoto($profile->user_id);
        $profile->forceFill(['photo_id' => $photoId])->save();

        $this->assertSame([], $this->completeness->calculate($profile->fresh())['suggestions']);
    }

    // ─── Component order ──────────────────────────────────────────────────────

    public function test_components_returned_in_fr064_spec_order(): void
    {
        $profile = CoachProfile::factory()->create();
        $keys = array_column($this->completeness->calculate($profile)['components'], 'key');

        $this->assertSame(
            ['headline', 'introduction', 'languages', 'learning_areas', 'skills',
                'photo', 'experience', 'education', 'certifications', 'portfolio_links'],
            $keys,
        );
    }

    // ─── Minimum-length validity conditions ───────────────────────────────────

    public function test_headline_below_minimum_length_does_not_contribute(): void
    {
        // Minimum is 5 code points (FR-015).
        $profile = CoachProfile::factory()->create(['headline' => 'Hi!']); // 3 chars

        $result = $this->completeness->calculate($profile);
        $headline = array_values(array_filter($result['components'], fn ($c) => $c['key'] === 'headline'))[0];

        $this->assertFalse($headline['complete']);
        $this->assertContains('headline', $result['suggestions']);
    }

    public function test_headline_at_minimum_length_contributes(): void
    {
        $profile = CoachProfile::factory()->create(['headline' => 'Coach']); // exactly 5 chars

        $headline = array_values(array_filter(
            $this->completeness->calculate($profile)['components'],
            fn ($c) => $c['key'] === 'headline',
        ))[0];

        $this->assertTrue($headline['complete']);
    }

    public function test_introduction_below_minimum_length_does_not_contribute(): void
    {
        // Minimum is 40 code points (FR-015).
        $profile = CoachProfile::factory()->create(['introduction' => str_repeat('x', 39)]); // 39 chars

        $intro = array_values(array_filter(
            $this->completeness->calculate($profile)['components'],
            fn ($c) => $c['key'] === 'introduction',
        ))[0];

        $this->assertFalse($intro['complete']);
    }

    public function test_introduction_at_minimum_length_contributes(): void
    {
        $profile = CoachProfile::factory()->create(['introduction' => str_repeat('x', 40)]); // exactly 40 chars

        $intro = array_values(array_filter(
            $this->completeness->calculate($profile)['components'],
            fn ($c) => $c['key'] === 'introduction',
        ))[0];

        $this->assertTrue($intro['complete']);
    }

    // ─── Completeness independence (FR-067) ───────────────────────────────────

    public function test_completeness_result_contains_no_verification_or_eligibility_data(): void
    {
        $profile = CoachProfile::factory()->create();
        $result = $this->completeness->calculate($profile);

        $this->assertArrayHasKey('percent', $result);
        $this->assertArrayHasKey('components', $result);
        $this->assertArrayHasKey('suggestions', $result);
        $this->assertCount(3, $result, 'Result must have exactly percent, components and suggestions — no extra fields.');
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function insertPhoto(int $userId): int
    {
        return DB::table('coach_photos')->insertGetId([
            'public_id' => '01JGEABC1234567890ABCDEFMJ',
            'user_id' => $userId,
            'state' => CoachPhotoState::Attached->value,
            'path' => '01JGEABC1234567890ABCDEFMJ.jpg',
            'mime' => 'image/jpeg',
            'width' => 400,
            'height' => 400,
            'size_bytes' => 100,
            'state_changed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
