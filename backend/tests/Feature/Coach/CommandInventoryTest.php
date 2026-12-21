<?php

namespace Tests\Feature\Coach;

use Illuminate\Foundation\Console\ClosureCommand;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route as RouteFacade;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * No restriction, lift, eligibility-override or administrative entry point exists (TR-028; FR-106; research R18;
 * TD-9). The only Coach Artisan command is the manual, technical photo prune; CoachRestrictionService is reachable
 * only from tests, the concurrency workers and the guarded browser-test seeder, never from a route or command.
 */
class CommandInventoryTest extends TestCase
{
    private const FORBIDDEN = '/restrict|suspend|lift|eligib|verif|admin|operator|audit|activation|override/i';

    public function test_the_only_application_command_is_the_coach_photo_prune(): void
    {
        $commands = Artisan::all();

        $application = array_keys(array_filter($commands, fn ($command) => str_starts_with($command::class, 'App\\')));
        $closures = array_keys(array_filter($commands, fn ($command) => $command instanceof ClosureCommand));

        $this->assertSame(['coach:photos:prune'], array_values($application));
        $this->assertSame(['inspire'], array_values($closures), 'Only the skeleton closure command exists.');
    }

    public function test_no_command_reaches_coach_restrictions_or_administration(): void
    {
        foreach (array_keys(Artisan::all()) as $name) {
            if (str_contains($name, 'coach')) {
                $this->assertSame('coach:photos:prune', $name);
            }
        }

        $coachCommands = array_filter(array_keys(Artisan::all()), fn (string $name) => preg_match(self::FORBIDDEN, $name)
            && str_contains($name, 'coach'));
        $this->assertSame([], array_values($coachCommands));
    }

    public function test_no_route_reaches_coach_restrictions_or_administration(): void
    {
        $uris = collect(RouteFacade::getRoutes()->getRoutes())
            ->map(fn (Route $route) => $route->uri())
            ->filter(fn (string $uri) => str_contains($uri, 'coach'))
            ->filter(fn (string $uri) => preg_match(self::FORBIDDEN, $uri))
            ->values()
            ->all();

        $this->assertSame([], $uris);
    }

    public function test_the_restriction_service_is_not_referenced_by_any_entry_point(): void
    {
        $finder = Finder::create()->files()->name('*.php')
            ->in([app_path(), base_path('routes'), base_path('bootstrap')])
            ->notPath('Coach/CoachRestrictionService.php');

        $references = [];
        foreach ($finder as $file) {
            $code = implode('', array_map(
                fn (\PhpToken $token) => $token->is([T_COMMENT, T_DOC_COMMENT]) ? '' : $token->text,
                \PhpToken::tokenize($file->getContents()),
            ));

            if (str_contains($code, 'CoachRestrictionService')) {
                $references[] = str_replace('\\', '/', $file->getRelativePathname());
            }
        }

        $this->assertSame([], $references);
    }
}
