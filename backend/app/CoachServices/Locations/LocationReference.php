<?php

namespace App\CoachServices\Locations;

use App\Coach\Support\CoachText;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * The supported Philippine locations (Feature 004 FR-009, FR-012, FR-067; research R1; data-model §5).
 *
 * A versioned local file: areas (a province, or the region of a city outside any province) with their cities and
 * municipalities. The shipped file holds no locations until the owner installs the verified PSGC data, and an empty
 * reference simply supports nothing. A malformed file is refused as a whole: the application then runs with an
 * unavailable reference, which is not an empty one. No place can be selected or confirmed, and none is called outdated.
 *
 * `id` is the stable identity stored on services. `code` and `aliases` also resolve to the same place, so a renamed or
 * renumbered place stays supported. Fictional data is refused unless the caller is a test or the guarded browser-test
 * environment.
 */
final class LocationReference
{
    public const SCHEMA = 1;

    /** @var array<string, array{id: string, name: string}> every area identifier → area */
    private array $areas = [];

    /** @var array<string, array{area: array{id: string, name: string}, city: array{id: string, name: string}}> */
    private array $cities = [];

    /** @var list<array{id: string, name: string, cities: list<array{id: string, name: string}>}> */
    private array $options = [];

    /**
     * @param  array<array-key, mixed>  $data
     */
    private function __construct(array $data, bool $allowFictional, public readonly bool $available = true)
    {
        if (! $available) {
            $this->edition = null;

            return;
        }

        $areas = $data['areas'] ?? null;
        if (($data['schema'] ?? null) !== self::SCHEMA || ! is_bool($data['fictional'] ?? null) || ! is_array($areas) || ! array_is_list($areas)) {
            throw new RuntimeException('The location reference has an unsupported format.');
        }
        if ($data['fictional'] && ! $allowFictional) {
            throw new RuntimeException('The location reference is fictional test data; refused in this environment.');
        }
        if ($areas !== []) {
            foreach (['edition', 'source', 'licence', 'retrieved_on'] as $key) {
                if (! is_string($data[$key] ?? null) || trim($data[$key]) === '') {
                    throw new RuntimeException("The location reference does not state its {$key}.");
                }
            }
        }

        foreach ($areas as $area) {
            [$place, $identifiers] = $this->place($area);
            $this->register($this->areas, $identifiers, $place);

            $cities = [];
            foreach (is_array($area['cities'] ?? null) ? $area['cities'] : throw new RuntimeException('A location area has no city list.') as $city) {
                [$cityPlace, $cityIdentifiers] = $this->place($city);
                $this->register($this->cities, $cityIdentifiers, ['area' => $place, 'city' => $cityPlace]);
                $cities[] = $cityPlace;
            }
            $this->options[] = [...$place, 'cities' => $cities];
        }

        $this->edition = is_string($data['edition'] ?? null) ? $data['edition'] : null;
    }

    public readonly ?string $edition;

    public static function fromFile(string $path, bool $allowFictional = false): self
    {
        $json = is_file($path) ? @file_get_contents($path) : false;
        $data = $json === false ? null : json_decode($json, true);

        return self::fromArray(is_array($data) ? $data : [], $allowFictional);
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data, bool $allowFictional = false): self
    {
        return new self($data, $allowFictional);
    }

    /** The state after a missing or damaged file: nothing is known about any place. */
    public static function unavailable(): self
    {
        return new self([], false, available: false);
    }

    /**
     * The shipped reference; only the isolated browser-test environment (the condition CoachPhotoDirectory uses) reads
     * the fictional one instead.
     */
    public static function forEnvironment(): self
    {
        $connection = config('database.default');
        $browserTest = app()->environment() === 'local'
            && filter_var(env('BRIGHTPATH_BROWSER_TEST', false), FILTER_VALIDATE_BOOL)
            && is_string($connection)
            && config("database.connections.{$connection}.database") === 'brightpath_browser_test';

        return $browserTest
            ? self::load(database_path('seeders/BrowserTest/locations.fictional.json'), allowFictional: true)
            : self::load(resource_path('reference/philippine-locations.json'));
    }

    /**
     * The file for the running application. A missing or damaged one is logged and disables only what needs a trustworthy
     * place, so Online services, viewing, unpublishing and archiving keep working.
     */
    public static function load(string $path, bool $allowFictional = false): self
    {
        try {
            return self::fromFile($path, $allowFictional);
        } catch (RuntimeException $e) {
            Log::error('The location reference is unavailable.', ['reason' => $e->getMessage()]);

            return self::unavailable();
        }
    }

    /**
     * The choices for the editor.
     *
     * @return list<array{id: string, name: string, cities: list<array{id: string, name: string}>}>
     */
    public function options(): array
    {
        return $this->options;
    }

    /**
     * A new selection: a supported area, and a supported city that belongs to it (or none yet).
     *
     * @return array{area: array{id: string, name: string}, city: array{id: string, name: string}|null}|null
     */
    public function select(string $areaId, ?string $cityId): ?array
    {
        $area = $this->areas[$areaId] ?? null;
        if ($area === null || $cityId === null) {
            return $area === null ? null : ['area' => $area, 'city' => null];
        }

        $location = $this->cities[$cityId] ?? null;

        return $location !== null && $location['area']['id'] === $area['id'] ? $location : null;
    }

    /**
     * A saved place as it is today, or null when it is no longer supported (or, while the reference is unavailable,
     * when that is unknown). A supported city stays supported when it
     * is moved to another area.
     *
     * @return array{area: array{id: string, name: string}, city: array{id: string, name: string}|null}|null
     */
    public function current(string $areaId, ?string $cityId): ?array
    {
        return $cityId === null ? $this->select($areaId, null) : ($this->cities[$cityId] ?? null);
    }

    /**
     * @return array{0: array{id: string, name: string}, 1: list<string>}
     */
    private function place(mixed $entry): array
    {
        $aliases = is_array($entry) ? ($entry['aliases'] ?? null) : null;
        $identifiers = is_array($aliases) ? [$entry['id'] ?? null, $entry['code'] ?? null, ...array_values($aliases)] : [];
        $name = is_array($entry) ? ($entry['name'] ?? null) : null;

        foreach ($identifiers as $identifier) {
            if (! is_string($identifier) || preg_match('/^[0-9A-Z-]{1,16}$/D', $identifier) !== 1) {
                throw new RuntimeException('A location has an invalid identifier.');
            }
        }
        if ($identifiers === [] || ! is_string($name) || trim($name) === '' || CoachText::length($name) > 120) {
            throw new RuntimeException('A location has no valid name or identifier.');
        }

        return [['id' => $identifiers[0], 'name' => $name], array_values(array_unique($identifiers))];
    }

    /**
     * @param  array<string, mixed>  $map
     * @param  list<string>  $identifiers
     */
    private function register(array &$map, array $identifiers, mixed $value): void
    {
        foreach ($identifiers as $identifier) {
            // PHP turns numeric-string keys into integers; ten-digit codes with a leading zero stay strings, and the
            // lookup converts the same way, so both sides always match.
            if (isset($map[$identifier])) {
                throw new RuntimeException('Two locations share an identifier.');
            }
            $map[$identifier] = $value;
        }
    }
}
