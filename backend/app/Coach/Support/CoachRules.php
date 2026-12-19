<?php

namespace App\Coach\Support;

use App\Enums\CoachLanguage;
use App\Enums\LearningArea;
use Closure;
use Illuminate\Support\Facades\Validator as ValidatorFactory;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * The single source of truth for Coach field rules (data-model §4; contracts §9; research R11; FR-015 to FR-028).
 *
 * Two rule sets share the same field definitions:
 * - the draft rules (every draft save, FR-028): types, catalogs, maximum lengths and counts; minimums deferred;
 * - the strict rules (Continue for a step, activation and profile saves, FR-038, FR-046): the draft rules plus the
 *   required values and minimums.
 *
 * Used by the Form Requests and by activation's re-validation of the saved draft, so both always agree.
 * Unknown keys, including protected, prohibited-collection and legal-acceptance keys, are rejected (FR-012,
 * FR-049, FR-099). Every message is the verbatim contracts §9 copy that the frontend shows.
 */
final class CoachRules
{
    /** Every key of the professional fields document, in data-model §4 order. */
    public const KEYS = ['headline', 'introduction', 'languages', 'learning_areas', 'skills', 'experience',
        'education', 'certifications', 'portfolio_links'];

    /** The fields of each onboarding step. Step 1 also holds the optional photo; step 4 is the review. */
    public const STEP_KEYS = [
        1 => ['headline', 'introduction', 'languages'],
        2 => ['learning_areas', 'skills'],
        3 => ['experience', 'education', 'certifications', 'portfolio_links'],
        4 => [],
    ];

    public const UNKNOWN_KEY_MESSAGE = "This field can't be changed here.";

    /** A missing or malformed token or step (draft_id, revision, status_revision, step; contracts §9). */
    public const RELOAD_MESSAGE = 'Reload the page and try again.';

    private const SINGLE_LINE_TEXT = ['headline'];

    private const MULTI_LINE_TEXT = ['introduction', 'experience', 'education', 'certifications'];

    private const LISTS = ['languages', 'learning_areas', 'skills', 'portfolio_links'];

    private const LINK_INVALID = 'Enter a full link starting with http:// or https://.';

    /**
     * Normalize the provided keys only (research R11): text is NFC-normalized and trimmed (line breaks
     * converted in multi-line fields), empty text becomes null, null or "" clears a list, skills collapse
     * internal whitespace, links are trimmed. Values of the wrong type are left for validation to reject.
     *
     * @param  array<array-key, mixed>  $fields
     * @return array<array-key, mixed>
     */
    public static function normalize(array $fields): array
    {
        foreach ($fields as $key => $value) {
            if (in_array($key, self::SINGLE_LINE_TEXT, true) || in_array($key, self::MULTI_LINE_TEXT, true)) {
                if (is_string($value)) {
                    $value = CoachText::normalize($value, in_array($key, self::MULTI_LINE_TEXT, true));
                    $fields[$key] = $value === '' ? null : $value;
                }

                continue;
            }

            if (in_array($key, self::LISTS, true)) {
                if ($value === null || $value === '') {
                    $fields[$key] = [];
                } elseif (is_array($value) && $key === 'skills') {
                    $fields[$key] = array_map(fn ($item) => is_string($item) ? CoachText::normalizeSkill($item) : $item, $value);
                } elseif (is_array($value) && $key === 'portfolio_links') {
                    $fields[$key] = array_map(fn ($item) => is_string($item) ? CoachText::normalize($item) : $item, $value);
                }
            }
        }

        return $fields;
    }

    /**
     * Normalize and validate the given keys (all provided keys by default) and return their normalized values.
     * Unknown keys anywhere in $fields are always reported. Errors are keyed "{$prefix}.{key}".
     *
     * @param  array<array-key, mixed>  $fields
     * @param  list<string>|null  $keys
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public static function validate(array $fields, bool $strict, ?array $keys = null, string $prefix = 'fields'): array
    {
        $normalized = self::normalize($fields);
        $keys = array_values(array_intersect($keys ?? array_keys($fields), self::KEYS));
        $subset = array_intersect_key($normalized, array_flip($keys));

        $validator = ValidatorFactory::make(
            [$prefix => $subset],
            self::rules($strict, $keys, $prefix),
            self::messages($strict, $prefix),
        );
        $validator->after(self::afterHook($fields, $prefix));
        $validator->validate();

        return $subset;
    }

    /**
     * Whether the document passes the strict rules for the given keys (all keys by default), without throwing.
     * Keys missing from the document count as empty.
     *
     * @param  array<array-key, mixed>  $data
     * @param  list<string>|null  $keys
     */
    public static function passesStrict(array $data, ?array $keys = null): bool
    {
        $document = array_merge(array_fill_keys(self::KEYS, null), array_intersect_key($data, array_flip(self::KEYS)));

        try {
            self::validate($document, strict: true, keys: $keys ?? self::KEYS);

            return true;
        } catch (ValidationException) {
            return false;
        }
    }

    /**
     * resume_step = min(current_step, first step whose strict rules fail), calculated on read (data-model §4).
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function resumeStep(int $currentStep, array $data): int
    {
        $current = max(1, min(4, $currentStep));

        foreach ([1, 2, 3] as $step) {
            if (! self::passesStrict($data, self::STEP_KEYS[$step])) {
                return min($current, $step);
            }
        }

        return $current;
    }

    /**
     * Rules for the given keys, keyed "{$prefix}.{key}".
     *
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    public static function rules(bool $strict, array $keys, string $prefix = 'fields'): array
    {
        $presence = $strict ? 'required' : 'nullable';
        $all = [
            'headline' => ['bail', $presence, 'string', ...($strict ? ['min:5'] : []), 'max:80', 'regex:'.CoachText::NAME_PATTERN],
            'introduction' => ['bail', $presence, 'string', ...($strict ? ['min:40'] : []), 'max:600', 'regex:'.CoachText::BIO_PATTERN],
            'experience' => ['bail', 'nullable', 'string', 'max:1000', 'regex:'.CoachText::BIO_PATTERN],
            'education' => ['bail', 'nullable', 'string', 'max:500', 'regex:'.CoachText::BIO_PATTERN],
            'certifications' => ['bail', 'nullable', 'string', 'max:500', 'regex:'.CoachText::BIO_PATTERN],
            'languages' => [...self::listPresence($strict), 'list', 'max:16', self::catalog(CoachLanguage::codes(), 'Choose languages from the list.', 'Each language can be chosen once.')],
            'learning_areas' => [...self::listPresence($strict), 'list', 'max:6', self::catalog(LearningArea::codes(), 'Choose learning areas from the list.', 'Each learning area can be chosen once.')],
            'skills' => [...self::listPresence($strict), 'list', 'max:12'],
            'skills.*' => ['bail', 'required', 'string', 'min:2', 'max:50', 'regex:'.CoachText::NAME_PATTERN],
            'portfolio_links' => ['bail', 'list', 'max:3'],
            'portfolio_links.*' => ['bail', 'required', self::link()],
        ];

        $rules = [];
        foreach ($keys as $key) {
            $rules["{$prefix}.{$key}"] = $all[$key];

            if (isset($all["{$key}.*"])) {
                $rules["{$prefix}.{$key}.*"] = $all["{$key}.*"];
            }
        }

        return $rules;
    }

    /**
     * Verbatim messages (contracts §9), keyed for the given prefix.
     *
     * @return array<string, string>
     */
    public static function messages(bool $strict, string $prefix = 'fields'): array
    {
        $p = $prefix;
        $headlineLength = $strict ? 'Use 5 to 80 characters for your headline.' : 'Keep your headline to 80 characters or fewer.';
        $introductionLength = $strict ? 'Use 40 to 600 characters for your introduction.' : 'Keep your introduction to 600 characters or fewer.';
        $skillLength = 'Use 2 to 50 characters for each skill.';
        $skillCharacters = 'Remove unsupported characters from this skill.';

        $messages = [
            "{$p}.headline.required" => 'Enter a professional headline.',
            "{$p}.headline.string" => 'Remove unsupported characters from your headline.',
            "{$p}.headline.min" => $headlineLength,
            "{$p}.headline.max" => $headlineLength,
            "{$p}.headline.regex" => 'Remove unsupported characters from your headline.',

            "{$p}.introduction.required" => 'Write a professional introduction.',
            "{$p}.introduction.string" => 'Remove unsupported characters from your introduction.',
            "{$p}.introduction.min" => $introductionLength,
            "{$p}.introduction.max" => $introductionLength,
            "{$p}.introduction.regex" => 'Remove unsupported characters from your introduction.',

            "{$p}.languages.required" => 'Choose at least one language.',
            "{$p}.languages.list" => 'Choose languages from the list.',
            "{$p}.languages.max" => 'Each language can be chosen once.',

            "{$p}.learning_areas.required" => 'Choose at least one learning area.',
            "{$p}.learning_areas.list" => 'Choose learning areas from the list.',
            "{$p}.learning_areas.max" => 'Each learning area can be chosen once.',

            "{$p}.skills.required" => 'Add at least one skill.',
            "{$p}.skills.list" => $skillCharacters,
            "{$p}.skills.max" => 'Add up to 12 skills.',
            "{$p}.skills.*.required" => $skillLength,
            "{$p}.skills.*.string" => $skillCharacters,
            "{$p}.skills.*.min" => $skillLength,
            "{$p}.skills.*.max" => $skillLength,
            "{$p}.skills.*.regex" => $skillCharacters,

            "{$p}.portfolio_links.list" => self::LINK_INVALID,
            "{$p}.portfolio_links.max" => 'Add up to 3 links.',
            "{$p}.portfolio_links.*.required" => self::LINK_INVALID,
        ];

        foreach (['experience' => 'experience', 'education' => 'education', 'certifications' => 'certifications'] as $key => $label) {
            $max = $key === 'experience' ? '1,000' : '500';
            $messages["{$p}.{$key}.string"] = "Remove unsupported characters from your {$label}.";
            $messages["{$p}.{$key}.max"] = "Keep your {$label} to {$max} characters or fewer.";
            $messages["{$p}.{$key}.regex"] = "Remove unsupported characters from your {$label}.";
        }

        return $messages;
    }

    /**
     * Cross-element checks that need the whole list (case-insensitive skill and normalized link duplicates,
     * reported on the later element) and unknown-key rejection.
     *
     * @param  array<array-key, mixed>  $fields  the request's fields, before normalization
     * @return Closure(Validator): void
     */
    public static function afterHook(array $fields, string $prefix = 'fields'): Closure
    {
        return function (Validator $validator) use ($fields, $prefix) {
            $errors = $validator->errors();
            $data = $validator->getData()[$prefix] ?? [];

            foreach (array_keys($fields) as $key) {
                if (! in_array($key, self::KEYS, true)) {
                    $errors->add("{$prefix}.{$key}", self::UNKNOWN_KEY_MESSAGE);
                }
            }

            self::addDuplicateErrors($validator, $data['skills'] ?? null, "{$prefix}.skills", 'Each skill can be added once.',
                fn (mixed $skill) => is_string($skill) ? CoachText::key($skill) : null);

            self::addDuplicateErrors($validator, $data['portfolio_links'] ?? null, "{$prefix}.portfolio_links", 'Each link can be added once.',
                fn (mixed $link) => is_string($link) && PortfolioLink::problem($link) === null ? PortfolioLink::key($link) : null);
        };
    }

    /**
     * @param  Closure(mixed): ?string  $keyOf
     */
    private static function addDuplicateErrors(Validator $validator, mixed $items, string $attribute, string $message, Closure $keyOf): void
    {
        $errors = $validator->errors();

        if (! is_array($items) || ! array_is_list($items) || $errors->has($attribute)) {
            return;
        }

        $seen = [];
        foreach ($items as $index => $item) {
            if ($errors->has("{$attribute}.{$index}") || ($key = $keyOf($item)) === null) {
                continue;
            }

            if (isset($seen[$key])) {
                $errors->add("{$attribute}.{$index}", $message);

                continue;
            }

            $seen[$key] = true;
        }
    }

    /**
     * @return list<string>
     */
    private static function listPresence(bool $strict): array
    {
        return $strict ? ['bail', 'required'] : ['bail'];
    }

    /**
     * @param  list<string>  $codes
     */
    private static function catalog(array $codes, string $outside, string $repeated): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($codes, $outside, $repeated) {
            $seen = [];

            foreach ((array) $value as $item) {
                if (! is_string($item) || ! in_array($item, $codes, true)) {
                    $fail($outside);

                    return;
                }

                if (isset($seen[$item])) {
                    $fail($repeated);

                    return;
                }

                $seen[$item] = true;
            }
        };
    }

    private static function link(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (! is_string($value)) {
                $fail(self::LINK_INVALID);

                return;
            }

            match (PortfolioLink::problem($value)) {
                PortfolioLink::TOO_LONG => $fail('Keep each link to 2,048 characters or fewer.'),
                PortfolioLink::CREDENTIALS => $fail('Remove the username or password from this link.'),
                PortfolioLink::INVALID => $fail(self::LINK_INVALID),
                default => null,
            };
        };
    }
}
