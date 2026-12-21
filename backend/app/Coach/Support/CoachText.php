<?php

namespace App\Coach\Support;

use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use Illuminate\Support\Str;
use Normalizer;

/**
 * Text normalization and counting for Coach fields (research R11; FR-021, I-1).
 *
 * Every text value is NFC-normalized and trimmed before validation and storage. Lengths are counted in Unicode
 * code points after normalization, which is what Laravel's min and max rules (mb_strlen) count and what the
 * database's VARCHAR(n) holds. The text-safety patterns are the Feature 001 rules.
 */
final class CoachText
{
    /** Single-line fields (headline, skills): no control or bidi override/isolate characters. */
    public const NAME_PATTERN = RegisterRequest::NAME_PATTERN;

    /** Multi-line fields (introduction, experience, education, certifications): line breaks and tabs allowed. */
    public const BIO_PATTERN = UpdateProfileRequest::BIO_PATTERN;

    /**
     * Convert line breaks (multi-line fields only), apply NFC, then trim (Unicode-aware). Whitespace-only text
     * becomes "". Invalid UTF-8 is returned unchanged so that validation rejects it.
     */
    public static function normalize(string $value, bool $multiline = false): string
    {
        if ($multiline) {
            $value = str_replace(["\r\n", "\r"], "\n", $value);
        }

        $normalized = Normalizer::normalize($value, Normalizer::FORM_C);

        if ($normalized === false) {
            return $value;
        }

        return Str::trim($normalized);
    }

    /**
     * Skills: normalized, with every internal whitespace run collapsed to one space (FR-018).
     */
    public static function normalizeSkill(string $value): string
    {
        $value = self::normalize($value);

        return preg_replace('/[\s\p{Z}]+/u', ' ', $value) ?? $value;
    }

    /**
     * Length in Unicode code points.
     */
    public static function length(string $value): int
    {
        return mb_strlen($value, 'UTF-8');
    }

    /**
     * The skill comparison key: NFC plus full Unicode case folding, so "Python" and "python" (and "Straße" and
     * "STRASSE") are duplicates while accents stay significant ("Español" and "Espanol" are distinct).
     */
    public static function key(string $value): string
    {
        $nfc = Normalizer::normalize($value, Normalizer::FORM_C);
        $folded = mb_convert_case($nfc === false ? $value : $nfc, MB_CASE_FOLD, 'UTF-8');
        $refolded = Normalizer::normalize($folded, Normalizer::FORM_C);

        return $refolded === false ? $folded : $refolded;
    }
}
