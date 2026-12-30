<?php

namespace Tests\Feature\CoachServices;

use App\Enums\CoachState;
use App\Enums\ServiceStatus;
use App\Models\CoachService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\Concerns\InteractsWithServices;
use Tests\TestCase;

/** US5, TR-010 and TR-016: list, search, filters, counts, paging, and the Dashboard figure (FR-049 to FR-052, FR-056, FR-066). */
class ServiceListTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, InteractsWithServices, RefreshDatabase;

    private function titles(string $query = ''): array
    {
        return array_column(array_column($this->api('GET', self::SERVICES.$query)->assertOk()->json('data'), 'fields'), 'title');
    }

    public function test_all_excludes_archived_and_orders_by_the_latest_update(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        foreach (ServiceStatus::cases() as $i => $status) {
            $this->makeService($user, $status, ['title' => "Service {$status->value}", 'updated_at' => now()->subMinutes($i)]);
        }

        $this->assertSame(['Service draft', 'Service published', 'Service unpublished'], $this->titles());
        foreach (ServiceStatus::cases() as $status) {
            $this->assertSame(["Service {$status->value}"], $this->titles("?status={$status->value}"));
        }

        $this->travel(5)->minutes();
        $oldest = CoachService::query()->where('status', 'unpublished')->sole();
        $this->api('PATCH', $this->serviceUri($oldest), ['revision' => 1, 'fields' => ['price' => '10']])->assertOk();
        $this->assertSame('Service unpublished', $this->titles()[0]);
    }

    public function test_list_items_are_summaries(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $this->makeService($user, ServiceStatus::Published);

        $item = $this->api('GET', self::SERVICES)->json('data.0');
        $this->assertSame(['id', 'status', 'revision', 'updated_at', 'fields', 'issues', 'availability', 'restriction', 'actions'], array_keys($item));
        $this->assertSame(['title' => 'Laravel basics for beginners', 'learning_area' => 'technology', 'delivery_format' => 'online', 'duration_minutes' => 60, 'price' => '750.00'], $item['fields']);
    }

    public function test_search_matches_part_of_a_title_in_any_case_and_treats_wildcards_literally(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        foreach (['Guitar basics', '100% English', 'Snake_case names', 'Exclaim! loudly', 'Back\\slash path'] as $title) {
            $this->makeService($user, attributes: ['title' => $title]);
        }

        foreach (['GUITAR' => ['Guitar basics'], '%' => ['100% English'], '_' => ['Snake_case names'], '!' => ['Exclaim! loudly'], '\\' => ['Back\\slash path'], '  basics ' => ['Guitar basics'], "' OR 1=1 --" => []] as $search => $expected) {
            $this->assertSame($expected, $this->titles('?search='.urlencode((string) $search)), (string) $search);
        }
        $this->assertCount(5, $this->titles('?search='));
        $this->assertSame([], $this->titles('?status=published&search=guitar'));
    }

    public function test_counts_ignore_the_search_filter_and_page_and_the_total_does_not(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        foreach (['draft' => 3, 'published' => 14, 'unpublished' => 1, 'archived' => 2] as $status => $n) {
            CoachService::factory()->count($n)->for($this->coachProfile($user), 'profile')->status(ServiceStatus::from($status))->create();
        }
        $counts = ['all' => 18, 'draft' => 3, 'published' => 14, 'unpublished' => 1, 'archived' => 2];

        foreach (['' => [18, 2], '?status=published' => [14, 2], '?status=archived' => [2, 1], '?search=nothing' => [0, 1], '?page=2' => [18, 2]] as $query => [$total, $lastPage]) {
            $this->api('GET', self::SERVICES.$query)->assertOk()->assertJsonPath('meta.counts', $counts)
                ->assertJsonPath('meta.total', $total)->assertJsonPath('meta.last_page', $lastPage)->assertJsonPath('meta.per_page', 12);
        }
    }

    public function test_two_hundred_services_updated_together_are_paged_once_each_with_few_queries(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        CoachService::factory()->count(200)->for($this->coachProfile($user), 'profile')->create(['updated_at' => now()]);

        $seen = [];
        for ($page = 1; $page <= 17; $page++) {
            $items = $this->api('GET', self::SERVICES."?page={$page}")->assertOk()->json('data');
            $this->assertCount($page === 17 ? 8 : 12, $items);
            $seen = [...$seen, ...array_column($items, 'id')];
        }
        $this->assertCount(200, array_unique($seen));

        DB::enableQueryLog();
        $this->api('GET', self::SERVICES)->assertOk();
        $queries = array_filter(DB::getQueryLog(), fn (array $query) => str_contains($query['query'], 'coach_'));
        $this->assertLessThanOrEqual(6, count($queries));
    }

    public function test_a_page_beyond_the_last_returns_the_last(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        CoachService::factory()->count(13)->for($this->coachProfile($user), 'profile')->create();

        $this->api('GET', self::SERVICES.'?page=9')->assertOk()->assertJsonPath('meta.page', 2)->assertJsonCount(1, 'data');
        $this->api('GET', self::SERVICES.'?page=9&status=published')->assertOk()->assertJsonPath('meta.page', 1)->assertJsonCount(0, 'data');
    }

    public function test_invalid_queries_are_refused(): void
    {
        $this->signedInCoach(CoachState::Active);

        foreach (['status=deleted' => 'status', 'search='.str_repeat('a', 81) => 'search', 'search[]=a' => 'search', 'search=%FF' => 'search', 'page=0' => 'page', 'page=x' => 'page'] as $query => $key) {
            $this->api('GET', self::SERVICES."?{$query}")->assertUnprocessable()->assertJsonValidationErrors([$key]);
        }
    }

    public function test_the_dashboard_figure_and_checklist_follow_every_status_mix(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $assert = function (int $published, string $item) {
            $this->api('GET', '/api/v1/coach/dashboard')->assertOk()
                ->assertJsonPath('data.services', ['published_count' => $published])
                ->assertJsonPath('data.checklist', [
                    ['key' => 'profile_setup', 'state' => 'complete'], ['key' => 'identity_verification', 'state' => 'coming_soon'],
                    ['key' => 'first_service', 'state' => $item], ['key' => 'availability', 'state' => 'coming_soon'],
                ]);
        };
        $clear = fn () => DB::table('coach_services')->delete();

        $assert(0, 'incomplete');
        foreach (['draft' => 0, 'published' => 1, 'unpublished' => 0] as $status => $published) {
            $this->makeService($user, ServiceStatus::from($status));
            $assert($published, 'complete');
            $clear();
        }
        $this->makeService($user, ServiceStatus::Archived);
        $assert(0, 'incomplete');

        $this->makeService($user, ServiceStatus::Published);
        $this->restrictService($this->makeService($user, ServiceStatus::Published));
        $this->makeService($user, ServiceStatus::Draft);
        $this->makeService($this->makeCoach(CoachState::Active), ServiceStatus::Published);
        $assert(2, 'complete');

        $this->coachProfile($user)->forceFill(['participation_status' => 'paused'])->save();
        $assert(2, 'complete');

        foreach ([['participation_status' => 'deactivated'], ['restricted_at' => now()]] as $state) {
            $this->coachProfile($user)->forceFill($state)->save();
            $this->api('GET', '/api/v1/coach/dashboard')->assertForbidden()->assertJsonMissingPath('data');
        }
    }
}
