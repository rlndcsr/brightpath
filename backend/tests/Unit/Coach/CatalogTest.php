<?php

namespace Tests\Unit\Coach;

use App\Enums\CoachLanguage;
use App\Enums\LearningArea;
use PHPUnit\Framework\TestCase;

/**
 * Contracts §8 (FR-017, FR-019; research R11): the backend catalogs are pinned to the contract, which is the
 * shared reference for the frontend copy. Codes are exact and case-sensitive; there is no "suggested" notion.
 */
class CatalogTest extends TestCase
{
    public function test_the_language_catalog_matches_contracts_8_1_exactly(): void
    {
        $expected = [
            'fil' => 'Filipino', 'ceb' => 'Cebuano', 'hil' => 'Hiligaynon', 'ilo' => 'Ilocano', 'war' => 'Waray',
            'pam' => 'Kapampangan', 'bik' => 'Bikol', 'pag' => 'Pangasinan', 'en' => 'English',
            'cmn' => 'Mandarin Chinese', 'ja' => 'Japanese', 'ko' => 'Korean', 'es' => 'Spanish', 'fr' => 'French',
            'de' => 'German', 'ar' => 'Arabic',
        ];

        $actual = [];
        foreach (CoachLanguage::cases() as $language) {
            $actual[$language->value] = $language->label();
        }

        $this->assertSame($expected, $actual);
    }

    public function test_the_learning_area_catalog_matches_contracts_8_2_exactly(): void
    {
        $expected = [
            'academics' => 'Academics', 'technology' => 'Technology', 'languages' => 'Languages',
            'creative_skills' => 'Creative Skills', 'career_business' => 'Career & Business',
            'gaming_hobbies' => 'Gaming & Hobbies',
        ];

        $actual = [];
        foreach (LearningArea::cases() as $area) {
            $actual[$area->value] = $area->label();
        }

        $this->assertSame($expected, $actual);
    }

    public function test_codes_are_exact_and_case_sensitive(): void
    {
        foreach (['EN', 'En', ' en', 'en ', 'eng', 'English', 'tl', 'zh', 'fil-PH', ''] as $code) {
            $this->assertNull(CoachLanguage::tryFrom($code), $code);
        }

        foreach (['Technology', 'tech', 'creative skills', 'career-business', 'coding', ''] as $code) {
            $this->assertNull(LearningArea::tryFrom($code), $code);
        }
    }
}
