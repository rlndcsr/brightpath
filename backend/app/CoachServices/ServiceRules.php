<?php

namespace App\CoachServices;

use App\Coach\Support\CoachRules;
use App\Coach\Support\CoachText;
use App\CoachServices\Locations\LocationReference;
use App\Enums\LearningArea;
use App\Enums\ServiceDeliveryFormat;
use App\Enums\ServiceExperienceLevel;

/**
 * The single source of truth for service information (Feature 004 FR-009, FR-012, FR-014, FR-017, FR-022, FR-067;
 * research R7).
 *
 * evaluate() merges the submitted fields into the saved information and returns the resulting document with every error.
 * Supplied values must always be valid. A complete evaluation (publishing, and saving a Published service) also needs
 * every publication requirement and refuses outdated references. A progressive evaluation (Draft, Unpublished) allows
 * absent values, a short description and an unchanged outdated reference.
 *
 * issues() reports what a saved document still needs before it can be published. Both share the same messages.
 */
final class ServiceRules
{
    /** The request keys, in display order. */
    public const KEYS = ['title', 'learning_area', 'description', 'skills', 'experience_level', 'outcomes',
        'preparation', 'delivery_format', 'location', 'duration_minutes', 'price'];

    public const DURATIONS = [30, 45, 60, 90, 120];

    public const EMPTY = ['title' => null, 'learning_area' => null, 'description' => null, 'skills' => [],
        'experience_level' => null, 'outcomes' => [], 'preparation' => null, 'delivery_format' => null,
        'area_id' => null, 'area_name' => null, 'city_id' => null, 'city_name' => null, 'duration_minutes' => null,
        'price_centavos' => null];

    private const TITLE_LENGTH = 'Use 5 to 80 characters for the title.';

    private const DESCRIPTION_LENGTH = 'Use 40 to 2,000 characters for the description.';

    private const LOCATION_INVALID = 'Choose a supported location from the list.';

    public const OUTDATED_AREA = 'This learning area is no longer on your Coach profile. Add it to your profile again, or choose another one.';

    public const OUTDATED_LOCATION = 'This location is no longer supported. Choose another location, or change the format to Online.';

    /** No reference is installed, so there is nothing to choose from. */
    public const LOCATION_NONE = 'Locations can\'t be chosen yet. Choose Online, or keep this service unpublished until locations are available.';

    /** The reference is missing or damaged: nothing can be selected or confirmed, and nothing is called outdated. */
    public const LOCATION_UNAVAILABLE = 'Locations can\'t be checked right now. Try again later, or change the format to Online.';

    public function __construct(private readonly LocationReference $locations) {}

    /**
     * @param  array<array-key, mixed>  $submitted  the request's `fields`; absent keys keep the saved value
     * @param  array<string, mixed>|null  $saved  CoachService::information(), or null for a new service
     * @param  list<string>  $declaredAreas  the learning areas of the locked Coach profile
     * @return array{document: array<string, mixed>, errors: array<string, list<string>>} errors keyed `fields.*`
     */
    public function evaluate(array $submitted, ?array $saved, array $declaredAreas, bool $complete): array
    {
        $document = $saved ?? self::EMPTY;
        $errors = [];

        foreach (array_keys($submitted) as $key) {
            if (! in_array($key, self::KEYS, true)) {
                $errors[(string) $key] = CoachRules::UNKNOWN_KEY_MESSAGE;
            }
        }

        foreach (self::KEYS as $key) {
            if (! array_key_exists($key, $submitted) || $key === 'location') {
                continue;
            }

            $value = $submitted[$key];
            match ($key) {
                'title' => $this->text($document, $errors, 'title', $value, false, 5, 80, self::TITLE_LENGTH, 'title'),
                'description' => $this->text($document, $errors, 'description', $value, true, 0, 2000,
                    'Keep the description to 2,000 characters or fewer.', 'description'),
                'preparation' => $this->text($document, $errors, 'preparation', $value, true, 0, 1000,
                    'Keep this to 1,000 characters or fewer.', 'preparation notes'),
                'learning_area' => $this->learningArea($document, $errors, $value, $saved['learning_area'] ?? null, $declaredAreas),
                'skills' => $this->entries($document, $errors, 'skills', $value, 8, 2, 50, 'skill or topic', 'Add up to 8 skills or topics.'),
                'outcomes' => $this->entries($document, $errors, 'outcomes', $value, 5, 5, 200, 'learning outcome', 'Add up to 5 learning outcomes.'),
                'experience_level' => $this->choice($document, $errors, 'experience_level', $value,
                    array_column(ServiceExperienceLevel::cases(), 'value'), 'Choose an experience level from the list.'),
                'delivery_format' => $this->choice($document, $errors, 'delivery_format', $value,
                    array_column(ServiceDeliveryFormat::cases(), 'value'), 'Choose a session format from the list.'),
                'duration_minutes' => $this->choice($document, $errors, 'duration_minutes', $value,
                    self::DURATIONS, 'Choose a session duration from the list.'),
                'price' => $this->price($document, $errors, $value),
            };
        }

        $this->location($document, $errors, $submitted);

        foreach ($this->issues($document, $declaredAreas) as $issue) {
            $blocks = $complete || $issue['field'] === 'title';
            $reported = array_filter(array_keys($errors), fn (string $key) => $key === $issue['field'] || str_starts_with($key, $issue['field'].'.'));

            if ($blocks && $reported === []) {
                $errors[$issue['field']] = $issue['message'];
            }
        }

        $keyed = [];
        foreach ($errors as $key => $message) {
            $keyed["fields.{$key}"] = [$message];
        }

        return ['document' => $document, 'errors' => $keyed];
    }

    /**
     * Every publication requirement the document does not meet.
     *
     * @param  array<string, mixed>  $document
     * @param  list<string>  $declaredAreas
     * @return list<array{field: string, kind: 'missing'|'invalid'|'outdated'|'unavailable', message: string}>
     */
    public function issues(array $document, array $declaredAreas): array
    {
        $issues = [];
        $add = function (string $field, string $kind, string $message) use (&$issues) {
            $issues[] = ['field' => $field, 'kind' => $kind, 'message' => $message];
        };

        if ($document['title'] === null) {
            $add('title', 'missing', 'Enter a service title.');
        }

        if ($document['learning_area'] === null) {
            $add('learning_area', 'missing', 'Choose a learning area.');
        } elseif (! in_array($document['learning_area'], $declaredAreas, true)) {
            $add('learning_area', 'outdated', self::OUTDATED_AREA);
        }

        if ($document['description'] === null) {
            $add('description', 'missing', 'Write a description.');
        } elseif (CoachText::length($document['description']) < 40) {
            $add('description', 'invalid', self::DESCRIPTION_LENGTH);
        }

        if ($document['skills'] === []) {
            $add('skills', 'missing', 'Add at least one skill or topic.');
        }
        if ($document['experience_level'] === null) {
            $add('experience_level', 'missing', 'Choose an experience level.');
        }
        if ($document['outcomes'] === []) {
            $add('outcomes', 'missing', 'Add at least one learning outcome.');
        }

        $format = $document['delivery_format'] === null ? null : ServiceDeliveryFormat::tryFrom($document['delivery_format']);
        if ($format === null) {
            $add('delivery_format', 'missing', 'Choose a session format.');
        }
        if ($format?->needsLocation() || $document['area_id'] !== null) {
            if ($document['area_id'] === null) {
                $add('location', 'missing', match (true) {
                    ! $this->locations->available => self::LOCATION_UNAVAILABLE,
                    $this->locations->options() === [] => self::LOCATION_NONE,
                    default => 'Choose a province or area, and a city or municipality.',
                });
            } elseif (! $this->locations->available) {
                $add('location', 'unavailable', self::LOCATION_UNAVAILABLE);
            } elseif ($this->locations->current($document['area_id'], $document['city_id']) === null) {
                $add('location', 'outdated', self::OUTDATED_LOCATION);
            } elseif ($document['city_id'] === null) {
                $add('location', 'missing', 'Choose a city or municipality.');
            }
        }

        if ($document['duration_minutes'] === null) {
            $add('duration_minutes', 'missing', 'Choose a session duration.');
        }
        if ($document['price_centavos'] === null) {
            $add('price', 'missing', 'Enter a price.');
        }

        return $issues;
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  array<string, string>  $errors
     */
    private function text(array &$document, array &$errors, string $key, mixed $value, bool $multiline, int $min, int $max, string $length, string $label): void
    {
        $characters = "Remove unsupported characters from the {$label}.";

        if ($value === null) {
            $document[$key] = null;

            return;
        }
        if (! is_string($value)) {
            $errors[$key] = $characters;

            return;
        }

        $value = CoachText::normalize($value, $multiline);
        if ($value === '') {
            $document[$key] = null;

            return;
        }

        if (preg_match($multiline ? CoachText::BIO_PATTERN : CoachText::NAME_PATTERN, $value) !== 1) {
            $errors[$key] = $characters;
        } elseif (CoachText::length($value) < $min || CoachText::length($value) > $max) {
            $errors[$key] = $length;
        } else {
            $document[$key] = $value;
        }
    }

    /**
     * Skills and outcomes: whole lists, each entry one line of text.
     *
     * @param  array<string, mixed>  $document
     * @param  array<string, string>  $errors
     */
    private function entries(array &$document, array &$errors, string $key, mixed $value, int $maxEntries, int $min, int $max, string $label, string $tooMany): void
    {
        $value ??= [];
        if (! is_array($value) || ! array_is_list($value)) {
            $errors[$key] = "Remove unsupported characters from each {$label}.";

            return;
        }
        if (count($value) > $maxEntries) {
            $errors[$key] = $tooMany;

            return;
        }

        $entries = [];
        $seen = [];
        $valid = true;
        foreach ($value as $index => $entry) {
            $entry = is_string($entry) ? CoachText::normalizeSkill($entry) : null;
            $error = match (true) {
                $entry === null || ($entry !== '' && preg_match(CoachText::NAME_PATTERN, $entry) !== 1) => "Remove unsupported characters from this {$label}.",
                CoachText::length($entry) < $min || CoachText::length($entry) > $max => "Use {$min} to {$max} characters for each {$label}.",
                $key === 'skills' && isset($seen[CoachText::key($entry)]) => 'Each skill or topic can be added once.',
                default => null,
            };

            if ($error !== null) {
                $errors["{$key}.{$index}"] = $error;
                $valid = false;

                continue;
            }

            $seen[CoachText::key($entry)] = true;
            $entries[] = $entry;
        }

        if ($valid) {
            $document[$key] = $entries;
        }
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  array<string, string>  $errors
     * @param  list<string|int>  $allowed
     */
    private function choice(array &$document, array &$errors, string $key, mixed $value, array $allowed, string $message): void
    {
        if ($value === null || $value === '') {
            $document[$key] = null;
        } elseif (in_array($value, $allowed, true)) {
            $document[$key] = $value;
        } else {
            $errors[$key] = $message;
        }
    }

    /**
     * An undeclared area is accepted only when it is the saved one: it was declared when it was saved, so it is an
     * unchanged outdated reference (FR-067).
     *
     * @param  array<string, mixed>  $document
     * @param  array<string, string>  $errors
     * @param  list<string>  $declaredAreas
     */
    private function learningArea(array &$document, array &$errors, mixed $value, ?string $saved, array $declaredAreas): void
    {
        $this->choice($document, $errors, 'learning_area', $value, LearningArea::codes(), 'Choose a learning area from the list.');

        if (! isset($errors['learning_area']) && $document['learning_area'] !== null
            && $document['learning_area'] !== $saved && ! in_array($document['learning_area'], $declaredAreas, true)) {
            $errors['learning_area'] = 'Choose a learning area from your Coach profile.';
        }
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  array<string, string>  $errors
     */
    private function price(array &$document, array &$errors, mixed $value): void
    {
        $value = is_string($value) ? trim($value) : $value;
        if ($value === null || $value === '') {
            $document['price_centavos'] = null;

            return;
        }

        $parsed = ServicePrice::parse($value);
        if (is_string($parsed)) {
            $errors['price'] = $parsed;
        } else {
            $document['price_centavos'] = $parsed;
        }
    }

    /**
     * The location is decided last, because it depends on the resulting format: an Online service has none (FR-012).
     * Selecting a place needs a supported one whose city belongs to the area. Keeping the saved place is always allowed
     * here; issues() reports it when it is outdated or cannot be checked.
     *
     * @param  array<string, mixed>  $document
     * @param  array<string, string>  $errors
     * @param  array<array-key, mixed>  $submitted
     */
    private function location(array &$document, array &$errors, array $submitted): void
    {
        $value = $submitted['location'] ?? null;
        $online = $document['delivery_format'] === ServiceDeliveryFormat::Online->value;

        if (isset($errors['delivery_format'])) {
            return;
        }

        if ($online && $value !== null) {
            $errors['location'] = 'An Online service has no location. Remove it, or choose another format.';

            return;
        }

        if ($online || (array_key_exists('location', $submitted) && $value === null)) {
            $this->setLocation($document, null);

            return;
        }

        if (! array_key_exists('location', $submitted)) {
            $this->refreshLocation($document);

            return;
        }

        $areaId = is_array($value) ? ($value['area_id'] ?? null) : null;
        $cityId = is_array($value) ? ($value['city_id'] ?? null) : null;
        if (! is_string($areaId) || ! ($cityId === null || is_string($cityId)) || array_diff(array_keys($value), ['area_id', 'city_id']) !== []) {
            $errors['location'] = self::LOCATION_INVALID;

            return;
        }

        if ($areaId === $document['area_id'] && $cityId === $document['city_id']) {
            $this->refreshLocation($document);

            return;
        }

        $selected = $this->locations->select($areaId, $cityId);
        if ($selected === null) {
            $errors['location'] = $this->locations->available ? self::LOCATION_INVALID : self::LOCATION_UNAVAILABLE;

            return;
        }

        $this->setLocation($document, $selected);
    }

    /**
     * Keep the saved place, with its current identifier and name when it is still supported.
     *
     * @param  array<string, mixed>  $document
     */
    private function refreshLocation(array &$document): void
    {
        if ($document['area_id'] !== null) {
            $current = $this->locations->current($document['area_id'], $document['city_id']);

            if ($current !== null) {
                $this->setLocation($document, $current);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  array{area: array{id: string, name: string}, city: array{id: string, name: string}|null}|null  $location
     */
    private function setLocation(array &$document, ?array $location): void
    {
        $document['area_id'] = $location['area']['id'] ?? null;
        $document['area_name'] = $location['area']['name'] ?? null;
        $document['city_id'] = $location['city']['id'] ?? null;
        $document['city_name'] = $location['city']['name'] ?? null;
    }
}
