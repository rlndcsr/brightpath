<?php

/**
 * Builds resources/reference/philippine-locations.json from a PSGC sheet exported as CSV (Feature 004 research R1,
 * quickstart §F). Run by the owner from backend/. It reads local files only and writes only with --write.
 */

use App\CoachServices\Locations\LocationReferenceBuilder;

require __DIR__.'/../vendor/autoload.php';

$target = __DIR__.'/../resources/reference/philippine-locations.json';
$options = getopt('', ['csv:', 'edition:', 'licence:', 'source:', 'retrieved:', 'successors:', 'write']);

try {
    foreach (['csv', 'edition', 'licence', 'source', 'retrieved'] as $name) {
        if (! is_string($options[$name] ?? null) || trim($options[$name]) === '') {
            throw new RuntimeException("--{$name} is required.");
        }
    }
    if (DateTimeImmutable::createFromFormat('!Y-m-d', $options['retrieved'])?->format('Y-m-d') !== $options['retrieved']) {
        throw new RuntimeException('--retrieved must be a date such as 2027-01-15.');
    }

    $open = fn (string $path) => is_file($path) ? fopen($path, 'rb') : throw new RuntimeException("File not found: {$path}");

    $successors = [];
    if (is_string($options['successors'] ?? null)) {
        $handle = $open($options['successors']);
        while (($line = fgetcsv($handle, null, ',', '"', '')) !== false) {
            if (count($line) !== 2 || preg_match('/^\d{10}$/D', $line[0].'') !== 1 || preg_match('/^\d{10}$/D', $line[1].'') !== 1) {
                throw new RuntimeException('Each successors line must be: old 10-digit code,new 10-digit code');
            }
            $successors[$line[0]] = $line[1];
        }
    }

    // Without the current file every place would get a new identity, and saved services would lose theirs.
    if (! is_file($target)) {
        throw new RuntimeException('The current reference file is missing. Restore it from Git first, so that places keep their identity.');
    }
    $previous = json_decode((string) file_get_contents($target), true, flags: JSON_THROW_ON_ERROR);
    $result = LocationReferenceBuilder::build(LocationReferenceBuilder::readCsv($open($options['csv'])), [
        'edition' => trim($options['edition']),
        'source' => trim($options['source']),
        'licence' => trim($options['licence']),
        'retrieved_on' => $options['retrieved'],
    ], $previous, $successors);

    $areas = $result['reference']['areas'];
    printf("Areas: %d. Cities and municipalities: %d.\n", count($areas), array_sum(array_map(fn (array $area) => count($area['cities']), $areas)));
    foreach (['added', 'renamed', 'removed'] as $change) {
        printf("%s: %d\n", ucfirst($change), count($result[$change]));
        foreach ($change === 'added' && ($previous['areas'] ?? []) === [] ? [] : $result[$change] as $place) {
            echo "  {$place}\n";
        }
    }

    if (isset($options['write'])) {
        LocationReferenceBuilder::write($target, $result['reference']);
        echo "Written.\n";
    } else {
        echo "Nothing written. Add --write to save.\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage()."\n");
    exit(1);
}
