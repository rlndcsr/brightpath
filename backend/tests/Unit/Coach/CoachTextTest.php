<?php

namespace Tests\Unit\Coach;

use App\Coach\Support\CoachText;
use PHPUnit\Framework\TestCase;

/**
 * Research R11 (TR-005): normalization, code-point counting and the skill comparison key.
 */
class CoachTextTest extends TestCase
{
    public function test_text_is_nfc_normalized_and_trimmed(): void
    {
        $decomposed = "Jose\u{0301}";

        $this->assertSame("Jos\u{00E9}", CoachText::normalize($decomposed));
        $this->assertSame('Coach', CoachText::normalize("  \t Coach \n "));
        $this->assertSame('Coach', CoachText::normalize("\u{FEFF}Coach\u{200B}"));
        $this->assertSame('', CoachText::normalize(" \t\n "));
        $this->assertSame('a  b', CoachText::normalize('a  b'), 'single-line text keeps internal spacing');
    }

    public function test_multi_line_text_converts_line_breaks_before_trimming(): void
    {
        $this->assertSame("one\ntwo\nthree", CoachText::normalize("one\r\ntwo\rthree\r\n", multiline: true));
        $this->assertSame("one\r\ntwo", CoachText::normalize("one\r\ntwo"), 'single-line text is not rewritten');
    }

    public function test_skills_collapse_internal_whitespace(): void
    {
        $this->assertSame('Web design', CoachText::normalizeSkill("  Web \t  design  "));
        $this->assertSame('UI UX', CoachText::normalizeSkill("UI\u{00A0}\u{00A0}UX"));
        $this->assertSame('', CoachText::normalizeSkill('   '));
    }

    public function test_length_counts_code_points_after_normalization(): void
    {
        $this->assertSame(4, CoachText::length(CoachText::normalize("Jose\u{0301}")));
        $this->assertSame(1, CoachText::length("\u{1F600}"), 'an emoji outside the BMP is one code point, not two UTF-16 units');
        $this->assertSame(2, CoachText::length("\u{1F1F5}\u{1F1ED}"), 'a flag is two code points');
        $this->assertSame(80, CoachText::length(str_repeat('é', 80)));
    }

    public function test_the_skill_key_folds_case_but_keeps_accents(): void
    {
        $this->assertSame(CoachText::key('Python'), CoachText::key('python'));
        $this->assertSame(CoachText::key('PYTHON'), CoachText::key('pYtHoN'));
        $this->assertNotSame(CoachText::key('Español'), CoachText::key('Espanol'));
        $this->assertSame(CoachText::key('Straße'), CoachText::key('STRASSE'), 'full case folding');
        $this->assertSame(CoachText::key("Espan\u{0303}ol"), CoachText::key("Espa\u{00F1}ol"), 'composed and decomposed forms are equal');
        $this->assertSame('web design', CoachText::key('Web Design'));
    }

    public function test_invalid_utf8_is_returned_unchanged_for_validation_to_reject(): void
    {
        $invalid = "bad\xC3\x28";

        $this->assertSame($invalid, CoachText::normalize($invalid));
        // preg_match() returns false on invalid UTF-8; Laravel's regex rule (> 0) therefore rejects it.
        $this->assertNotSame(1, preg_match(CoachText::NAME_PATTERN, $invalid));
    }

    public function test_the_text_safety_patterns_are_the_feature_001_rules(): void
    {
        $this->assertSame(1, preg_match(CoachText::NAME_PATTERN, 'Laravel & PHP <b>'), 'markup is text, not rejected');
        $this->assertSame(0, preg_match(CoachText::NAME_PATTERN, "Laravel\u{202E}"), 'bidi override rejected');
        $this->assertSame(0, preg_match(CoachText::NAME_PATTERN, "Lara\nvel"), 'line break rejected in single-line text');
        $this->assertSame(1, preg_match(CoachText::BIO_PATTERN, "Line one\n\tLine two"), 'line breaks and tabs allowed in multi-line text');
        $this->assertSame(0, preg_match(CoachText::BIO_PATTERN, "Bell\x07"), 'control characters rejected');
        $this->assertSame(0, preg_match(CoachText::BIO_PATTERN, "Isolate\u{2066}"), 'bidi isolate rejected');
    }
}
