<?php

namespace Tests\Unit\CoachServices;

use App\CoachServices\Locations\LocationReference;
use App\CoachServices\ServiceRules;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithServices;
use Tests\TestCase;

/**
 * TR-001: every FR-009 limit at, just below and just above its boundary, for progressive (FR-017) and complete (FR-009,
 * FR-022) evaluations, and normalization.
 */
class ServiceRulesTest extends TestCase
{
    use InteractsWithServices;

    private const DECLARED = ['technology', 'languages'];

    /** @return array{document: array<string, mixed>, errors: array<string, list<string>>} */
    private function evaluate(array $fields, bool $complete, ?array $saved = null): array
    {
        return app(ServiceRules::class)->evaluate($fields, $saved, self::DECLARED, $complete);
    }

    /** @return array<string, array{string, mixed}> */
    public static function acceptedInBothModes(): array
    {
        $entry = fn (int $n, int $length) => array_map(fn (int $i) => str_pad((string) $i, $length, 'a', STR_PAD_LEFT), range(1, $n));

        return [
            'title 5' => ['title', 'abcde'],
            'title 80 code points' => ['title', str_repeat('ñ', 80)],
            'title emoji' => ['title', 'Chess ♟️ club 😀'],
            'markup is plain text' => ['title', '<b>Bold</b> title'],
            'description 40' => ['description', str_repeat('a', 40)],
            'description 2000' => ['description', str_repeat('é', 2000)],
            'description with lines' => ['description', "First line of the description\n\nSecond line of it"],
            '1 skill of 2' => ['skills', ['Go']],
            '8 skills of 50' => ['skills', $entry(8, 50)],
            '1 outcome of 5' => ['outcomes', ['abcde']],
            '5 outcomes of 200' => ['outcomes', $entry(5, 200)],
            'preparation 1000' => ['preparation', str_repeat('a', 1000)],
            'second declared area' => ['learning_area', 'languages'],
            'level' => ['experience_level', 'all_levels'],
            'duration 30' => ['duration_minutes', 30],
            'duration 45' => ['duration_minutes', 45],
            'duration 90' => ['duration_minutes', 90],
            'duration 120' => ['duration_minutes', 120],
        ];
    }

    #[DataProvider('acceptedInBothModes')]
    public function test_values_inside_the_limits_are_accepted_unchanged(string $key, mixed $value): void
    {
        foreach ([true, false] as $complete) {
            $result = $this->evaluate($this->serviceFields([$key => $value]), $complete);
            $this->assertSame([], $result['errors']);
            $this->assertSame($value, $result['document'][$key]);
        }
    }

    /** @return array<string, array{string, mixed, string, string}> */
    public static function refusedInBothModes(): array
    {
        $title = 'Use 5 to 80 characters for the title.';
        $skill = 'Use 2 to 50 characters for each skill or topic.';
        $outcome = 'Use 5 to 200 characters for each learning outcome.';

        return [
            'title 4' => ['title', 'abcd', 'title', $title],
            'title 81' => ['title', str_repeat('a', 81), 'title', $title],
            'title 4 after trimming' => ['title', '  abcd  ', 'title', $title],
            'title empty' => ['title', '   ', 'title', 'Enter a service title.'],
            'title null' => ['title', null, 'title', 'Enter a service title.'],
            'title two lines' => ['title', "Two\nlines", 'title', 'Remove unsupported characters from the title.'],
            'title bidi override' => ['title', "Title\u{202E}abc", 'title', 'Remove unsupported characters from the title.'],
            'title array' => ['title', ['abcde'], 'title', 'Remove unsupported characters from the title.'],
            'description 2001' => ['description', str_repeat('a', 2001), 'description', 'Keep the description to 2,000 characters or fewer.'],
            'description number' => ['description', 5, 'description', 'Remove unsupported characters from the description.'],
            'preparation 1001' => ['preparation', str_repeat('a', 1001), 'preparation', 'Keep this to 1,000 characters or fewer.'],
            'skill of 1' => ['skills', ['Go', 'C'], 'skills.1', $skill],
            'skill of 51' => ['skills', [str_repeat('a', 51)], 'skills.0', $skill],
            'skill empty' => ['skills', ['  '], 'skills.0', $skill],
            '9 skills' => ['skills', ['a1', 'a2', 'a3', 'a4', 'a5', 'a6', 'a7', 'a8', 'a9'], 'skills', 'Add up to 8 skills or topics.'],
            'duplicate skill, other case and spaces' => ['skills', ['React', ' react '], 'skills.1', 'Each skill or topic can be added once.'],
            'skills not a list' => ['skills', ['a' => 'React'], 'skills', 'Remove unsupported characters from each skill or topic.'],
            'skill not text' => ['skills', [['React']], 'skills.0', 'Remove unsupported characters from this skill or topic.'],
            'outcome of 4' => ['outcomes', ['abcd'], 'outcomes.0', $outcome],
            'outcome of 201' => ['outcomes', [str_repeat('a', 201)], 'outcomes.0', $outcome],
            '6 outcomes' => ['outcomes', ['aaaaa', 'bbbbb', 'ccccc', 'ddddd', 'eeeee', 'fffff'], 'outcomes', 'Add up to 5 learning outcomes.'],
            'unknown area' => ['learning_area', 'cooking', 'learning_area', 'Choose a learning area from the list.'],
            'undeclared area' => ['learning_area', 'academics', 'learning_area', 'Choose a learning area from your Coach profile.'],
            'unknown level' => ['experience_level', 'expert', 'experience_level', 'Choose an experience level from the list.'],
            'unknown format' => ['delivery_format', 'hybrid', 'delivery_format', 'Choose a session format from the list.'],
            'duration 61' => ['duration_minutes', 61, 'duration_minutes', 'Choose a session duration from the list.'],
            'duration as text' => ['duration_minutes', '60', 'duration_minutes', 'Choose a session duration from the list.'],
            'price 0' => ['price', '0', 'price', 'Enter a price from ₱1 to ₱100,000.'],
            'price of three decimals' => ['price', '1.234', 'price', 'Use at most two decimal places.'],
            'owner' => ['coach_profile_id', 5, 'coach_profile_id', "This field can't be changed here."],
            'status' => ['status', 'published', 'status', "This field can't be changed here."],
            'restriction' => ['restricted_at', null, 'restricted_at', "This field can't be changed here."],
            'explanation' => ['restriction_explanation', 'x', 'restriction_explanation', "This field can't be changed here."],
        ];
    }

    #[DataProvider('refusedInBothModes')]
    public function test_values_outside_the_limits_are_refused_in_both_modes(string $key, mixed $value, string $error, string $message): void
    {
        foreach ([true, false] as $complete) {
            $this->assertSame(["fields.{$error}" => [$message]], $this->evaluate($this->serviceFields([$key => $value]), $complete)['errors']);
        }
    }

    /** @return array<string, array{array<string, mixed>, string, string}> */
    public static function neededToPublishOnly(): array
    {
        return [
            'description' => [['description' => null], 'description', 'Write a description.'],
            'description 39' => [['description' => str_repeat('a', 39)], 'description', 'Use 40 to 2,000 characters for the description.'],
            'learning area' => [['learning_area' => null], 'learning_area', 'Choose a learning area.'],
            'skills' => [['skills' => []], 'skills', 'Add at least one skill or topic.'],
            'level' => [['experience_level' => null], 'experience_level', 'Choose an experience level.'],
            'outcomes' => [['outcomes' => null], 'outcomes', 'Add at least one learning outcome.'],
            'format' => [['delivery_format' => null], 'delivery_format', 'Choose a session format.'],
            'location' => [['delivery_format' => 'both'], 'location', 'Choose a province or area, and a city or municipality.'],
            'city' => [['delivery_format' => 'face_to_face', 'location' => ['area_id' => 'TEST-A1', 'city_id' => null]], 'location', 'Choose a city or municipality.'],
            'duration' => [['duration_minutes' => null], 'duration_minutes', 'Choose a session duration.'],
            'price' => [['price' => ''], 'price', 'Enter a price.'],
        ];
    }

    #[DataProvider('neededToPublishOnly')]
    public function test_absent_values_are_accepted_progressively_and_refused_completely(array $change, string $error, string $message): void
    {
        $fields = $this->serviceFields($change);

        $this->assertSame([], $this->evaluate($fields, false)['errors']);
        $this->assertSame(["fields.{$error}" => [$message]], $this->evaluate($fields, true)['errors']);
    }

    public function test_preparation_is_optional_and_a_title_alone_is_a_valid_draft(): void
    {
        $this->assertSame([], $this->evaluate($this->serviceFields(['preparation' => null]), true)['errors']);
        $this->assertSame([], $this->evaluate(['title' => 'Only a title'], false)['errors']);
        $this->assertSame(['fields.learning_area', 'fields.description', 'fields.skills', 'fields.experience_level', 'fields.outcomes',
            'fields.delivery_format', 'fields.duration_minutes', 'fields.price'], array_keys($this->evaluate(['title' => 'Only a title'], true)['errors']));
    }

    public function test_text_is_normalized_and_capitalization_is_kept(): void
    {
        $document = $this->evaluate($this->serviceFields([
            'title' => "  Cafe\u{0301} English  ",
            'description' => "Line one of this description\r\nand line two of this description ",
            'skills' => ['  Public   Speaking '],
        ]), true)['document'];

        $this->assertSame("Caf\u{00E9} English", $document['title']);
        $this->assertSame("Line one of this description\nand line two of this description", $document['description']);
        $this->assertSame(['Public Speaking'], $document['skills']);
    }

    public function test_every_problem_is_reported_at_once(): void
    {
        $errors = $this->evaluate($this->serviceFields(['title' => 'abcd', 'skills' => ['C'], 'price' => '0', 'description' => null]), true)['errors'];

        $this->assertEqualsCanonicalizing(['fields.title', 'fields.skills.0', 'fields.price', 'fields.description'], array_keys($errors));
    }

    public function test_locations_must_be_supported_and_belong_together(): void
    {
        $invalid = 'Choose a supported location from the list.';
        $with = fn (mixed $location) => $this->serviceFields(['delivery_format' => 'both', 'location' => $location]);

        $document = $this->evaluate($with(['area_id' => 'TEST-A1', 'city_id' => 'TEST-C1']), true)['document'];
        $this->assertSame(['TEST-A1', 'Testland Province', 'TEST-C1', 'Sample City'],
            [$document['area_id'], $document['area_name'], $document['city_id'], $document['city_name']]);

        foreach ([
            'city of another area' => ['area_id' => 'TEST-A1', 'city_id' => 'TEST-C3'],
            'unknown city' => ['area_id' => 'TEST-A1', 'city_id' => 'NOPE'],
            'unknown area' => ['area_id' => 'NOPE', 'city_id' => null],
            'city without area' => ['city_id' => 'TEST-C1'],
            'free text' => 'Quezon Avenue 1',
            'street' => ['area_id' => 'TEST-A1', 'city_id' => 'TEST-C1', 'street' => 'Main Street 1'],
        ] as $label => $location) {
            $this->assertSame(['fields.location' => [$invalid]], $this->evaluate($with($location), false)['errors'], $label);
        }
    }

    public function test_an_online_service_has_no_location(): void
    {
        $this->assertSame(['fields.location' => ['An Online service has no location. Remove it, or choose another format.']],
            $this->evaluate($this->serviceFields(['location' => self::SAMPLE_CITY]), false)['errors']);

        $saved = $this->evaluate($this->serviceFields(['delivery_format' => 'both', 'location' => self::SAMPLE_CITY]), true)['document'];
        $online = $this->evaluate(['delivery_format' => 'online'], true, $saved);
        $this->assertSame([], $online['errors']);
        $this->assertNull($online['document']['area_id'] ?? $online['document']['city_id'] ?? $online['document']['area_name'] ?? $online['document']['city_name']);
    }

    public function test_absent_keys_keep_the_saved_values(): void
    {
        $saved = $this->evaluate($this->serviceFields(), true)['document'];

        $this->assertSame([...$saved, 'price_centavos' => 90000], $this->evaluate(['price' => '900'], true, $saved)['document']);
    }

    public function test_without_a_reference_no_location_is_supported(): void
    {
        $this->useShippedLocations();

        $this->assertSame([], $this->evaluate($this->serviceFields(), true)['errors']);
        $this->assertArrayHasKey('fields.location', $this->evaluate($this->serviceFields(['delivery_format' => 'both', 'location' => self::SAMPLE_CITY]), false)['errors']);
    }

    /** An empty and an unavailable reference both refuse a place, for different reasons, and Online never needs one. */
    public function test_a_place_cannot_be_published_without_a_trustworthy_reference(): void
    {
        $saved = $this->evaluate($this->serviceFields(['delivery_format' => 'both', 'location' => self::SAMPLE_CITY]), true)['document'];

        foreach ([
            [LocationReference::fromArray(['schema' => 1, 'fictional' => false, 'areas' => []]), ServiceRules::LOCATION_NONE, 'Choose a supported location from the list.', ServiceRules::OUTDATED_LOCATION],
            [LocationReference::unavailable(), ServiceRules::LOCATION_UNAVAILABLE, ServiceRules::LOCATION_UNAVAILABLE, ServiceRules::LOCATION_UNAVAILABLE],
        ] as [$reference, $none, $selected, $kept]) {
            $this->useLocations($reference);

            foreach (['face_to_face', 'both'] as $format) {
                $place = fn (?array $location, bool $complete, ?array $from = null) => $this->evaluate(['delivery_format' => $format, 'location' => $location] + $this->serviceFields(), $complete, $from)['errors'];

                $this->assertSame(['fields.location' => [$none]], $place(null, true));
                $this->assertSame([], $place(null, false));
                $this->assertSame(['fields.location' => [$selected]], $place(self::SAMPLE_CITY, false));
                $this->assertSame(['fields.location' => [$kept]], $place(self::SAMPLE_CITY, true, $saved));
                $this->assertSame([], $place(self::SAMPLE_CITY, false, $saved));
            }
            $this->assertSame([], $this->evaluate($this->serviceFields(), true)['errors']);
        }
    }
}
