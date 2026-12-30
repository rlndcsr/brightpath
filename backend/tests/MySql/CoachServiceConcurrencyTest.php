<?php

namespace Tests\MySql;

use App\CoachServices\Actions\CreateService;
use App\CoachServices\ServiceList;
use App\Enums\CoachState;
use App\Enums\ServiceStatus;
use App\Models\CoachProfile;
use App\Models\CoachService;
use App\Models\CoachServiceRestrictionEvent;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithCoach;
use Tests\Concerns\InteractsWithServices;
use Tests\MySql\Support\ConcurrencyAssertions;

/**
 * Feature 004 on real MySQL (T044; TR-007): constraints, search collation and concurrent writes.
 *
 * Every service write takes the account lock first, so contenders wait on it and then decide from the freshly locked
 * rows. Which contender goes first is not fixed; each test asserts what must hold in either order.
 */
class CoachServiceConcurrencyTest extends MySqlTestCase
{
    use ConcurrencyAssertions, InteractsWithCoach, InteractsWithServices;

    private function action(string $action, User $user, ?CoachService $service, array $input): array
    {
        return ['action' => $action, 'params' => array_filter(['user_id' => $user->id, 'email' => $user->email,
            'service' => $service?->public_id, 'input' => $input])];
    }

    private function service(User $user, ServiceStatus $status = ServiceStatus::Draft, array $attributes = []): CoachService
    {
        return $this->makeService($user, $status, $attributes);
    }

    public function test_simultaneous_identical_creations_make_one_service(): void
    {
        foreach (['draft' => ServiceStatus::Draft, 'publish' => ServiceStatus::Published] as $intent => $status) {
            $user = $this->makeCoach(CoachState::Active);
            $input = $this->creation($this->serviceFields(), $intent);
            $create = $this->action('create-service', $user, null, $input);

            $run = $this->contend(['lock' => 'account', 'id' => $user->id], [$create, $create]);

            $data = array_column($run['contenders'], 'data');
            $this->assertSame([true, true], array_column($data, 'ok'), json_encode($data));
            $this->assertEqualsCanonicalizing([CreateService::CREATED, CreateService::REPEATED], array_column($data, 'outcome'));
            $this->assertSame($data[0]['service'], $data[1]['service']);
            // sole() fails unless exactly one row was persisted for this Coach.
            $service = CoachService::query()->where('coach_profile_id', $this->coachProfile($user)->id)->sole();
            $this->assertSame($data[0]['service'], $service->public_id);
            $this->assertSame($status, $service->status);
            $this->assertSame(1, $service->revision);
        }
    }

    /** The key identifies one submission: the later one is told that the service exists, and overwrites nothing. */
    public function test_simultaneous_creations_with_one_key_and_other_content_keep_the_first(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $key = (string) Str::uuid();
        $titles = ['First simultaneous title', 'Second simultaneous title'];

        $run = $this->contend(['lock' => 'account', 'id' => $user->id], array_map(
            fn (string $title) => $this->action('create-service', $user, null, $this->creation($this->serviceFields(['title' => $title]), key: $key)), $titles));

        $outcomes = array_map(fn (array $contender) => $contender['data']['outcome'] ?? null, $run['contenders']);
        $this->assertEqualsCanonicalizing([CreateService::CREATED, CreateService::ALREADY_CREATED], $outcomes, json_encode($run['contenders']));
        $service = CoachService::query()->where('coach_profile_id', $this->coachProfile($user)->id)->sole();
        $this->assertSame([$titles[array_search(CreateService::CREATED, $outcomes, true)], 1], [$service->title, $service->revision]);
    }

    public function test_simultaneous_edits_never_lose_an_update(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $service = $this->service($user, ServiceStatus::Published);
        $titles = ['First simultaneous edit', 'Second simultaneous edit'];

        $run = $this->contend(['lock' => 'account', 'id' => $user->id], array_map(
            fn (string $title) => $this->action('update-service', $user, $service, ['revision' => 1, 'fields' => ['title' => $title]]), $titles));

        ['ok' => $ok, 'refused' => $refused] = $this->partition($run['contenders']);
        $this->assertCount(1, $ok);
        $this->assertAllRefusedWith(409, $refused);
        $fresh = $service->fresh();
        $this->assertSame(2, $fresh->revision);
        $this->assertContains($fresh->title, $titles);
    }

    public function test_an_edit_and_a_publication_at_once_leave_one_coherent_result(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $service = $this->service($user);

        $run = $this->contend(['lock' => 'account', 'id' => $user->id], [
            $this->action('update-service', $user, $service, ['revision' => 1, 'fields' => ['title' => 'Edited only']]),
            $this->action('publish-service', $user, $service, ['revision' => 1, 'fields' => ['title' => 'Published together']]),
        ]);

        ['ok' => $ok, 'refused' => $refused] = $this->partition($run['contenders']);
        $this->assertCount(1, $ok);
        $this->assertAllRefusedWith(409, $refused);
        $fresh = $service->fresh();
        $this->assertSame(
            $ok[0]['action'] === 'publish-service' ? [ServiceStatus::Published, 'Published together'] : [ServiceStatus::Draft, 'Edited only'],
            [$fresh->status, $fresh->title],
        );
        $this->assertSame(2, $fresh->revision);
    }

    public function test_an_archive_and_an_edit_at_once_never_change_an_archived_service(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $service = $this->service($user, ServiceStatus::Unpublished);

        $run = $this->contend(['lock' => 'account', 'id' => $user->id], [
            $this->action('archive-service', $user, $service, ['revision' => 1]),
            $this->action('update-service', $user, $service, ['revision' => 1, 'fields' => ['title' => 'Edited in time']]),
        ]);

        ['ok' => $ok, 'refused' => $refused] = $this->partition($run['contenders']);
        $this->assertCount(1, $ok);
        $this->assertAllRefusedWith(409, $refused);
        $fresh = $service->fresh();
        $this->assertSame(
            $ok[0]['action'] === 'archive-service' ? [ServiceStatus::Archived, $service->title] : [ServiceStatus::Unpublished, 'Edited in time'],
            [$fresh->status, $fresh->title],
        );
    }

    public function test_a_save_and_an_unpublication_at_once_leave_one_coherent_result(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $service = $this->service($user, ServiceStatus::Published);

        $run = $this->contend(['lock' => 'account', 'id' => $user->id], [
            $this->action('unpublish-service', $user, $service, ['revision' => 1]),
            $this->action('update-service', $user, $service, ['revision' => 1, 'fields' => ['title' => 'Edited in time']]),
        ]);

        ['ok' => $ok, 'refused' => $refused] = $this->partition($run['contenders']);
        $this->assertCount(1, $ok);
        $this->assertAllRefusedWith(409, $refused);
        $fresh = $service->fresh();
        $this->assertSame(
            $ok[0]['action'] === 'unpublish-service' ? [ServiceStatus::Unpublished, $service->title] : [ServiceStatus::Published, 'Edited in time'],
            [$fresh->status, $fresh->title],
        );
        $this->assertSame(2, $fresh->revision);
    }

    /** A pause, a suspension or the removal of the learning area committed first decides a waiting publication. */
    public function test_a_change_committed_first_refuses_a_waiting_publication(): void
    {
        foreach (['pause-coach' => 403, 'suspend-account' => 403, 'update-profile' => 422] as $first => $code) {
            $user = $this->makeCoach(CoachState::Active);
            $profile = $this->coachProfile($user);
            $service = $this->service($user);

            $run = $this->contend(
                ['lock' => 'account', 'id' => $user->id, 'then' => [['action' => $first, 'params' => ['user_id' => $user->id, 'email' => $user->email,
                    'status_revision' => $profile->status_revision, 'revision' => $profile->revision, 'fields' => ['learning_areas' => ['academics']]]]]],
                [$this->action('publish-service', $user, $service, ['revision' => 1])],
            );

            $this->assertAllRefusedWith($code, $this->partition($run['contenders'])['refused']);
            $this->assertSame([ServiceStatus::Draft, 1], [$service->fresh()->status, $service->fresh()->revision], $first);
        }
    }

    public function test_a_coach_restriction_applied_first_refuses_every_waiting_service_write(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $draft = $this->service($user);
        $published = $this->service($user, ServiceStatus::Published);
        $unpublished = $this->service($user, ServiceStatus::Unpublished);

        $run = $this->contend(
            ['lock' => 'account', 'id' => $user->id, 'then' => [['action' => 'restrict-coach', 'params' => ['user_id' => $user->id]]]],
            [
                $this->action('publish-service', $user, $draft, ['revision' => 1]),
                $this->action('unpublish-service', $user, $published, ['revision' => 1]),
                $this->action('update-service', $user, $draft, ['revision' => 1, 'fields' => ['title' => 'Too late']]),
                $this->action('archive-service', $user, $unpublished, ['revision' => 1]),
                $this->action('create-service', $user, null, $this->creation($this->serviceFields())),
            ],
        );

        ['ok' => $ok, 'refused' => $refused] = $this->partition($run['contenders']);
        $this->assertCount(0, $ok);
        $this->assertAllRefusedWith(403, $refused);
        foreach ([$draft, $published, $unpublished] as $service) {
            $this->assertSame($service->getAttributes(), $service->fresh()->getAttributes());
        }
        $this->assertSame(3, CoachService::query()->count());
    }

    public function test_a_service_restriction_applied_first_refuses_a_waiting_publication(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $service = $this->service($user);

        $run = $this->contend(
            ['lock' => 'account', 'id' => $user->id, 'then' => [['action' => 'restrict-service', 'params' => ['service' => $service->public_id]]]],
            [$this->action('publish-service', $user, $service, ['revision' => 1])],
        );

        $this->assertAllRefusedWith(403, $this->partition($run['contenders'])['refused']);
        $fresh = $service->fresh();
        $this->assertSame(ServiceStatus::Draft, $fresh->status);
        $this->assertTrue($fresh->isRestricted());
    }

    public function test_evidence_matches_the_information_that_was_restricted(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $service = $this->service($user, ServiceStatus::Published, ['title' => 'Before the edit']);

        $run = $this->contend(['lock' => 'account', 'id' => $user->id], [
            $this->action('update-service', $user, $service, ['revision' => 1, 'fields' => ['title' => 'After the edit']]),
            ['action' => 'restrict-service', 'params' => ['service' => $service->public_id]],
        ]);

        $this->assertCount(2, $this->partition($run['contenders'])['ok']);
        $evidence = CoachServiceRestrictionEvent::query()->where('coach_service_id', $service->getKey())->sole()->evidence;
        $this->assertSame([1 => 'Before the edit', 2 => 'After the edit'][$evidence['revision']], $evidence['title']);
        $fresh = $service->fresh();
        $this->assertSame(['After the edit', 2, true], [$fresh->title, $fresh->revision, $fresh->isRestricted()]);
    }

    /**
     * One Coach's creation stays open while another Coach creates on a second connection. A locking lookup of the creation
     * key would take a gap lock on which this insert waits, and it would fail here after the two-second lock wait. This
     * proves that the second creation is not blocked. It does not stage the two-way deadlock that such waits could lead to.
     */
    public function test_another_coachs_open_creation_does_not_block_a_creation(): void
    {
        [$first, $second] = [$this->makeCoach(CoachState::Active), $this->makeCoach(CoachState::Active)];
        $default = (string) config('database.default');
        config(['database.connections.second' => config("database.connections.{$default}")]);
        DB::connection('second')->statement('SET SESSION innodb_lock_wait_timeout = 2');

        DB::connection($default)->beginTransaction();
        try {
            app(CreateService::class)->handle($first, $this->creation($this->serviceFields()));

            DB::setDefaultConnection('second');
            $created = app(CreateService::class)->handle(User::query()->findOrFail($second->id), $this->creation($this->serviceFields()));
            $this->assertSame(CreateService::CREATED, $created['outcome']);
        } finally {
            DB::setDefaultConnection($default);
            DB::connection($default)->commit();
            DB::purge('second');
        }

        $this->assertSame(2, CoachService::query()->count());
    }

    public function test_the_creation_key_is_unique_per_coach_only(): void
    {
        $key = (string) Str::uuid();
        [$one, $other] = [$this->makeCoach(CoachState::Active), $this->makeCoach(CoachState::Active)];
        $this->service($one, attributes: ['creation_key' => $key]);
        $this->service($other, attributes: ['creation_key' => $key]);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->service($one, attributes: ['creation_key' => $key]);
    }

    public function test_search_ignores_case_and_treats_wildcards_literally(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        foreach (['Guitar basics', '100% English', 'Snake_case names', 'Back\\slash path', 'Exclaim! loudly', 'Piñata craft 🎉'] as $title) {
            $this->service($user, attributes: ['title' => $title]);
        }
        $profile = CoachProfile::query()->where('user_id', $user->id)->sole();
        $titles = fn (string $search) => app(ServiceList::class)->page($profile, null, $search, 1)['services']->pluck('title')->all();

        foreach (['gUiTaR' => 'Guitar basics', '%' => '100% English', '_' => 'Snake_case names', '\\' => 'Back\\slash path',
            '!' => 'Exclaim! loudly', 'PIÑATA' => 'Piñata craft 🎉', '🎉' => 'Piñata craft 🎉'] as $search => $title) {
            $this->assertSame([$title], $titles((string) $search), (string) $search);
        }
        $this->assertCount(6, $titles(''));
    }

    public function test_exact_values_and_lists_survive_the_round_trip(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $service = $this->service($user, attributes: ['price_centavos' => 10_000_000, 'skills' => ['React', 'Ünïcode'],
            'outcomes' => ['Second goal', 'First goal'], 'description' => str_repeat('ñ', 2000), 'preparation' => str_repeat('é', 1000)]);

        $this->assertSame([10_000_000, ['React', 'Ünïcode'], ['Second goal', 'First goal'], 2000, 1000], [$service->price_centavos,
            $service->skills, $service->outcomes, mb_strlen($service->description), mb_strlen($service->preparation)]);
    }
}
