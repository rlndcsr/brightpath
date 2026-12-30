<?php

namespace Tests\Unit\CoachServices;

use App\CoachServices\Locations\LocationReference;
use App\CoachServices\Locations\LocationReferenceBuilder;
use Illuminate\Log\Events\MessageLogged;
use RuntimeException;
use Tests\TestCase;

/**
 * The location reference and its builder (research R1; FR-067): identities survive renames and renumbering, and
 * anything unrecognised is refused. Every place and code here is invented.
 */
class LocationReferenceTest extends TestCase
{
    private const ABOUT = ['edition' => 'Test edition', 'source' => 'Tests', 'licence' => 'None', 'retrieved_on' => '2026-12-29'];

    private const HEADER = "\u{FEFF}10-digit PSGC,Name,Correspondence Code,Geographic Level,Old names\n";

    private const CSV = self::HEADER
        ."9900000000,Region Alpha,,Reg,\n"
        ."9900100000,Testland,,Prov,\n"
        ."9900101000,City of Sample (Capital),,City,\n"
        ."9900101001,Some Barangay,,Bgy,\n"
        ."9900102000,Example  Town,,Mun,\n"
        ."9930100000,Placeholder City,,City,\n"
        ."0800000000,Region Beta,,Reg,\n"
        ."800100000,Mockland,,Prov,\n"
        ."800101000,Fictional Town,,Mun,\n";

    private function build(string $csv, ?array $previous = null, array $successors = []): array
    {
        $handle = fopen('php://memory', 'r+b');
        fwrite($handle, $csv);
        rewind($handle);

        return LocationReferenceBuilder::build(LocationReferenceBuilder::readCsv($handle), self::ABOUT, $previous, $successors);
    }

    public function test_the_shipped_reference_is_valid_and_not_fictional(): void
    {
        $data = json_decode((string) file_get_contents(resource_path('reference/philippine-locations.json')), true);

        $this->assertFalse($data['fictional']);
        $this->assertIsArray(LocationReference::fromArray($data)->options());
    }

    public function test_fictional_data_is_refused_outside_tests(): void
    {
        $path = database_path('seeders/BrowserTest/locations.fictional.json');
        $this->assertNotSame([], LocationReference::fromFile($path, allowFictional: true)->options());

        // The environment reference is always the shipped file here, whatever the environment name says.
        foreach (['production', 'staging', 'local', 'testing'] as $environment) {
            $this->app['env'] = $environment;
            $this->assertNotContains('Testland Province', array_column(LocationReference::forEnvironment()->options(), 'name'));
        }

        $this->expectException(RuntimeException::class);
        LocationReference::fromFile($path);
    }

    public function test_aliases_and_new_codes_resolve_to_the_same_place(): void
    {
        $reference = LocationReference::fromFile(database_path('seeders/BrowserTest/locations.fictional.json'), true);

        foreach (['TEST-C2', 'TEST-C8', 'TEST-C9'] as $identifier) {
            $this->assertSame('TEST-C2', $reference->current('TEST-A1', $identifier)['city']['id']);
        }
        $this->assertNull($reference->select('TEST-A2', 'TEST-C1'));
        // A saved city that moved to another area stays supported, with its current area.
        $this->assertSame('TEST-A1', $reference->current('TEST-A2', 'TEST-C1')['area']['id']);
    }

    public function test_malformed_references_are_refused(): void
    {
        $city = ['id' => '1', 'code' => '1', 'name' => 'A', 'aliases' => []];
        $area = ['id' => '2', 'code' => '2', 'name' => 'B', 'aliases' => [], 'cities' => [$city]];
        $valid = ['schema' => 1, 'fictional' => false, ...self::ABOUT, 'areas' => [$area]];
        $this->assertCount(1, LocationReference::fromArray($valid)->options());

        foreach ([
            'empty' => [],
            'schema' => ['schema' => 2] + $valid,
            'no licence' => ['licence' => null] + $valid,
            'no city list' => ['areas' => [['cities' => null] + $area]] + $valid,
            'no name' => ['areas' => [['name' => ' '] + $area]] + $valid,
            'duplicate' => ['areas' => [['cities' => [$city, $city]] + $area]] + $valid,
            'alias of another place' => ['areas' => [['cities' => [$city, ['id' => '3', 'code' => '3', 'name' => 'C', 'aliases' => ['1']]]] + $area]] + $valid,
        ] as $label => $data) {
            try {
                LocationReference::fromArray($data);
                $this->fail("{$label} must be refused.");
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_builder_groups_cities_by_province_or_region(): void
    {
        $result = $this->build(self::CSV);

        $places = array_map(fn (array $area) => [$area['id'], $area['name'], $area['kind'], array_column($area['cities'], 'name')], $result['reference']['areas']);
        $this->assertSame([
            ['0800100000', 'Mockland', 'province', ['Fictional Town']],
            ['9900000000', 'Region Alpha', 'region', ['Placeholder City']],
            ['9900100000', 'Testland', 'province', ['City of Sample', 'Example Town']],
        ], $places);
        $this->assertSame([], $result['removed']);
    }

    public function test_identities_survive_renames_and_explicit_successors(): void
    {
        $first = $this->build(self::CSV)['reference'];
        $changed = strtr(self::CSV, ['Example  Town' => 'New Example', '9930100000' => '9930200000', "9900101000,City of Sample (Capital),,City,\n" => '']);

        $result = $this->build($changed, $first, ['9930100000' => '9930200000']);
        $reference = LocationReference::fromArray($result['reference']);

        $this->assertSame('New Example', $reference->current('9900100000', '9900102000')['city']['name']);
        $this->assertSame(['id' => '9930100000', 'name' => 'Placeholder City'], $reference->current('9900000000', '9930100000')['city']);
        $this->assertSame('9930100000', $reference->select('9900000000', '9930200000')['city']['id']);
        $this->assertNull($reference->current('9900100000', '9900101000'));
        $this->assertSame(['9900102000 New Example (was Example Town)'], $result['renamed']);
        $this->assertSame(['9900101000 City of Sample'], $result['removed']);

        // A second import keeps the identity without the mapping. Without any mapping, nothing is guessed.
        $this->assertSame([], $this->build($changed, $result['reference'])['removed']);
        $this->assertContains('9930100000 Placeholder City', $this->build($changed, $first)['removed']);
    }

    public function test_unrecognised_files_are_refused(): void
    {
        foreach ([
            'other columns' => "Code,Name\n1,A\n",
            'damaged codes' => self::HEADER."1.03E+09,Region,,Reg,\n",
            'no places' => self::HEADER,
            'city without a region' => strtr(self::CSV, ["9900000000,Region Alpha,,Reg,\n" => '']),
            'duplicate code' => self::CSV."9900102000,Again,,Mun,\n",
            'no name' => self::CSV."9900103000,,,Mun,\n",
            'a place without a code' => self::CSV.",Lost Town,,Mun,\n",
            'a quote that swallows the next rows' => self::HEADER."9900000000,Region Alpha,,Reg,\n9900100000,Testland,,Prov,\n9900101000,Town A,,Mun,\"old\n9900102000,Town B,,Mun,\n9900103000,Town C,,Mun,\n",
            'duplicate province code' => self::CSV."9900100000,Testland again,,Prov,\n",
        ] as $label => $csv) {
            try {
                $this->build($csv);
                $this->fail("{$label} must be refused.");
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_every_row_needs_a_known_level_and_unknown_ones_are_named(): void
    {
        // Levels below a city are known and not used, in any capitalization.
        $lower = self::CSV."9930101000,Some District,,SubMun,\n9930101001,Another Barangay,,BGY,\n";
        $this->assertSame($this->build(self::CSV)['reference'], $this->build($lower)['reference']);

        foreach (['' => 'no level', 'Dist' => '"dist"', 'Munic' => '"munic"', 'City ?' => '"city ?"'] as $level => $named) {
            try {
                $this->build(self::CSV."9900103000,Quiet Town,,{$level},\n9900104000,Second Town,,{$level},\n");
                $this->fail("The level \"{$level}\" must be refused.");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('Nothing was imported', $e->getMessage());
                $this->assertStringContainsString("9900103000 Quiet Town: {$named}", $e->getMessage());
                $this->assertStringContainsString("9900104000 Second Town: {$named}", $e->getMessage());
            }
        }
    }

    public function test_a_damaged_current_reference_stops_the_import(): void
    {
        $this->expectException(RuntimeException::class);
        $this->build(self::CSV, ['schema' => 1, 'fictional' => false, 'areas' => [['id' => 'x']]]);
    }

    public function test_writing_replaces_the_file_in_one_step_or_not_at_all(): void
    {
        $directory = storage_path('framework/testing/location-reference-'.bin2hex(random_bytes(6)));
        mkdir($directory, recursive: true);
        $path = "{$directory}/reference.json";

        try {
            file_put_contents($path, 'previous');

            try {
                LocationReferenceBuilder::write($path, ['schema' => 2]);
                $this->fail('An invalid reference must not be written.');
            } catch (RuntimeException) {
                $this->assertSame('previous', file_get_contents($path));
            }

            LocationReferenceBuilder::write($path, $this->build(self::CSV)['reference']);
            $this->assertCount(3, LocationReference::fromFile($path)->options());
            $this->assertSame([$path], glob("{$directory}/*"));
        } finally {
            array_map('unlink', glob("{$directory}/*"));
            rmdir($directory);
        }
    }

    public function test_an_unavailable_reference_is_not_an_empty_one(): void
    {
        $unavailable = LocationReference::unavailable();
        $empty = LocationReference::fromArray(['schema' => 1, 'fictional' => false, 'areas' => []]);

        $this->assertSame([false, true], [$unavailable->available, $empty->available]);
        $this->assertSame([[], null, null, null], [$unavailable->options(), $unavailable->edition, $unavailable->select('1', null), $unavailable->current('1', '2')]);
    }

    /** A missing or damaged file is logged without a path or content, and never becomes a valid empty reference. */
    public function test_a_missing_or_damaged_file_makes_the_reference_unavailable(): void
    {
        $path = storage_path('framework/testing/location-damaged-'.bin2hex(random_bytes(6)).'.json');
        $valid = (string) file_get_contents(resource_path('reference/philippine-locations.json'));
        $logged = [];
        $this->app['events']->listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
            $logged[] = [$event->level, $event->message, array_keys($event->context), json_encode($event->context)];
        });

        try {
            foreach ([
                'missing' => null, 'empty' => '', 'cut off' => substr($valid, 0, -10), 'not an object' => '[]',
                'fictional' => (string) file_get_contents(database_path('seeders/BrowserTest/locations.fictional.json')),
            ] as $label => $content) {
                if ($content !== null) {
                    file_put_contents($path, $content);
                }
                $logged = [];
                $this->assertFalse(LocationReference::load($path)->available, $label);
                $this->assertCount(1, $logged, $label);
                $this->assertSame(['error', 'The location reference is unavailable.', ['reason']], array_slice($logged[0], 0, 3));
                $this->assertStringNotContainsString('location-damaged', $logged[0][3]);
            }

            file_put_contents($path, $valid);
            $logged = [];
            $this->assertTrue(LocationReference::load($path)->available);
            $this->assertTrue(LocationReference::forEnvironment()->available);
            $this->assertSame([], $logged);
        } finally {
            @unlink($path);
        }
    }
}
