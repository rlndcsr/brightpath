<?php

namespace App\CoachServices\Locations;

use Normalizer;
use RuntimeException;

/**
 * Builds the location reference from the PSGC sheet that the owner exports as CSV (Feature 004 research R1). Used only by
 * scripts/build-location-reference.php; it needs no framework service, and only write() changes a file.
 *
 * It fails closed on anything it does not recognise: every row must have a known geographic level, so no place is left
 * out silently. Codes are RR PPP CC BBB (region, province, city or municipality,
 * barangay). A city whose province code has no province row belongs to its region.
 */
final class LocationReferenceBuilder
{
    /** @var array<string, string> purpose → normalized header */
    private const HEADERS = ['code' => '10-digit psgc', 'name' => 'name', 'level' => 'geographic level'];

    /** The levels that become areas and cities, and those below a city, which services do not use. */
    private const USED_LEVELS = ['reg', 'prov', 'city', 'mun'];

    private const IGNORED_LEVELS = ['submun', 'bgy'];

    /**
     * @param  resource  $csv
     * @return list<array{code: string, name: string, level: string}>
     */
    public static function readCsv($csv): array
    {
        $columns = null;
        $rows = [];

        while (($line = fgetcsv($csv, null, ',', '"', '')) !== false) {
            $cells = array_map(fn (?string $cell) => self::text((string) $cell), $line);

            if ($columns === null) {
                $columns = [];
                foreach (self::HEADERS as $purpose => $header) {
                    $index = array_search($header, array_map('mb_strtolower', $cells), true);
                    if ($index === false) {
                        throw new RuntimeException("The CSV has no \"{$header}\" column.");
                    }
                    $columns[$purpose] = $index;
                }

                continue;
            }

            // An unbalanced quote would swallow the following rows into one cell, and their places with them.
            if (preg_match('/[\r\n]/', implode('', $line)) === 1) {
                throw new RuntimeException('A cell near "'.mb_substr($cells[$columns['name']] ?? '', 0, 60).'" contains a line break. Check the quotation marks in that row.');
            }

            $code = $cells[$columns['code']] ?? '';
            $name = $cells[$columns['name']] ?? '';
            $level = $cells[$columns['level']] ?? '';
            if ($code === '' && $name === '' && $level === '') {
                continue;
            }
            // Spreadsheets drop the leading zero of a numeric code; anything else (such as 1.03E+08) is refused.
            if (preg_match('/^\d{9,10}$/D', $code) !== 1) {
                throw new RuntimeException("The code \"{$code}\" of \"{$name}\" is not 10 digits. Export the code column as text.");
            }

            $rows[] = [
                'code' => str_pad($code, 10, '0', STR_PAD_LEFT),
                'name' => $name,
                'level' => mb_strtolower($level),
            ];
        }

        return $rows;
    }

    /**
     * @param  list<array{code: string, name: string, level: string}>  $rows
     * @param  array{edition: string, source: string, licence: string, retrieved_on: string}  $about
     * @param  array<array-key, mixed>|null  $previous  the current reference, whose identities are kept
     * @param  array<string, string>  $successors  old code → new code of the same place
     * @return array{reference: array<string, mixed>, added: list<string>, renamed: list<string>, removed: list<string>}
     */
    public static function build(array $rows, array $about, ?array $previous = null, array $successors = []): array
    {
        if ($previous !== null) {
            LocationReference::fromArray($previous);
        }
        self::refuseUnknownLevels($rows);

        $regions = $provinces = $cities = $seen = [];
        foreach ($rows as $row) {
            if (in_array($row['level'], self::IGNORED_LEVELS, true)) {
                continue;
            }
            if ($row['name'] === '') {
                throw new RuntimeException("The place {$row['code']} has no name.");
            }
            if (isset($seen["c{$row['code']}"])) {
                throw new RuntimeException("The code {$row['code']} is listed twice.");
            }
            $seen["c{$row['code']}"] = true;
            match ($row['level']) {
                'reg' => $regions[] = $row,
                'prov' => $provinces[] = $row,
                'city', 'mun' => $cities[] = $row,
            };
        }
        if ($regions === [] || $provinces === [] || $cities === []) {
            throw new RuntimeException('The CSV has no regions, provinces or cities. Check that it is the PSGC sheet.');
        }

        $regions = array_column($regions, null, 'code');
        $provinces = array_column($provinces, null, 'code');

        $areas = [];
        foreach ($cities as $city) {
            $province = substr($city['code'], 0, 5).'00000';
            $region = substr($city['code'], 0, 2).'00000000';
            [$area, $kind] = isset($provinces[$province])
                ? [$provinces[$province], 'province']
                : [$regions[$region] ?? throw new RuntimeException("The place {$city['code']} belongs to no listed region."), 'region'];

            $areas[$area['code']] ??= ['id' => $area['code'], 'code' => $area['code'], 'name' => $area['name'], 'kind' => $kind, 'aliases' => [], 'cities' => []];
            $areas[$area['code']]['cities'][] = ['id' => $city['code'], 'code' => $city['code'], 'name' => $city['name'],
                'kind' => $city['level'] === 'city' ? 'city' : 'municipality', 'aliases' => []];
        }

        $report = ['added' => [], 'renamed' => [], 'removed' => []];
        $previousAreas = is_array($previous['areas'] ?? null) ? $previous['areas'] : [];
        $previousCities = array_merge([], ...array_map(fn (array $area) => $area['cities'], $previousAreas));

        $areas = self::carryIdentities(array_values($areas), $previousAreas, $successors, $report);
        $flat = [];
        foreach ($areas as $index => $area) {
            foreach ($area['cities'] as $city) {
                $flat[] = [...$city, 'parent' => $index];
            }
            $areas[$index]['cities'] = [];
        }
        foreach (self::carryIdentities($flat, $previousCities, $successors, $report) as $city) {
            $parent = $city['parent'];
            unset($city['parent']);
            $areas[$parent]['cities'][] = $city;
        }

        $byName = fn (array $a, array $b) => [$a['name'], $a['id']] <=> [$b['name'], $b['id']];
        usort($areas, $byName);
        foreach ($areas as &$area) {
            usort($area['cities'], $byName);
        }
        unset($area);

        $reference = ['schema' => LocationReference::SCHEMA, 'fictional' => false, ...$about, 'areas' => $areas];
        LocationReference::fromArray($reference);

        return ['reference' => $reference, ...$report];
    }

    /**
     * Replace the reference file in one step: the new content is written beside it, read back through the same checks as
     * the application, and only then renamed over the old file. A failure leaves the old file as it was.
     *
     * @param  array<string, mixed>  $reference
     */
    public static function write(string $path, array $reference): void
    {
        $json = json_encode($reference, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
        $temporary = $path.'.'.bin2hex(random_bytes(6)).'.tmp';

        try {
            if (@file_put_contents($temporary, $json) !== strlen($json)) {
                throw new RuntimeException('The new reference could not be written. The current file is unchanged.');
            }
            LocationReference::fromFile($temporary);
            if (! @rename($temporary, $path)) {
                throw new RuntimeException('The reference file could not be replaced. The current file is unchanged.');
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    /**
     * @param  list<array{code: string, name: string, level: string}>  $rows
     */
    private static function refuseUnknownLevels(array $rows): void
    {
        $unknown = array_values(array_filter($rows, fn (array $row) => ! in_array($row['level'], [...self::USED_LEVELS, ...self::IGNORED_LEVELS], true)));
        if ($unknown === []) {
            return;
        }

        $lines = array_map(fn (array $row) => "  {$row['code']} {$row['name']}: ".($row['level'] === '' ? 'no level' : "\"{$row['level']}\""), array_slice($unknown, 0, 20));
        throw new RuntimeException(sprintf("%d rows have an unknown geographic level. Nothing was imported.\n%s%s\nCheck them in the PSA publication; see quickstart §F.",
            count($unknown), implode("\n", $lines), count($unknown) > 20 ? "\n  and more" : ''));
    }

    /**
     * Keep the id and aliases of every place that is still listed, by its code or by an explicit successor. Nothing is
     * matched by name: an unmatched old place is reported as removed.
     *
     * @param  list<array<string, mixed>>  $places
     * @param  list<array<string, mixed>>  $previous
     * @param  array<string, string>  $successors
     * @param  array{added: list<string>, renamed: list<string>, removed: list<string>}  $report
     * @return list<array<string, mixed>>
     */
    private static function carryIdentities(array $places, array $previous, array $successors, array &$report): array
    {
        $known = [];
        foreach ($previous as $place) {
            foreach (array_unique([$place['id'], $place['code'], ...$place['aliases']]) as $identifier) {
                $known["c{$identifier}"] = $place;
            }
        }
        $predecessors = [];
        foreach ($successors as $old => $new) {
            $predecessors["c{$new}"] = (string) $old;
        }

        $kept = [];
        foreach ($places as $index => $place) {
            $label = "{$place['code']} {$place['name']}";
            $before = $known["c{$place['code']}"] ?? $known['c'.($predecessors["c{$place['code']}"] ?? '')] ?? null;

            if ($before === null) {
                $report['added'][] = $label;

                continue;
            }

            $kept["c{$before['id']}"] = true;
            $places[$index]['id'] = $before['id'];
            $places[$index]['aliases'] = array_values(array_diff(
                array_unique([...$before['aliases'], $before['code']]),
                [$before['id'], $place['code']],
            ));
            if ($before['name'] !== $place['name']) {
                $report['renamed'][] = "{$label} (was {$before['name']})";
            }
        }

        foreach ($previous as $place) {
            if (! isset($kept["c{$place['id']}"])) {
                $report['removed'][] = "{$place['code']} {$place['name']}";
            }
        }

        return $places;
    }

    private static function text(string $value): string
    {
        $value = preg_replace('/^\x{FEFF}/u', '', $value) ?? throw new RuntimeException('The CSV is not UTF-8.');
        $value = trim(preg_replace('/[\s\p{Z}]+/u', ' ', Normalizer::normalize($value, Normalizer::FORM_C) ?: '') ?? '');

        return preg_replace('/ \(Capital\)$/Di', '', $value) ?? $value;
    }
}
