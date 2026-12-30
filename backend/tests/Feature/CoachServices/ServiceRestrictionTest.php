<?php

namespace Tests\Feature\CoachServices;

use App\CoachServices\ServiceRestrictionService;
use App\Enums\CoachActorType;
use App\Enums\CoachState;
use App\Enums\RestrictionReasonCategory;
use App\Enums\ServiceStatus;
use App\Http\Resources\Coach\CoachServiceResource;
use App\Models\CoachService;
use App\Models\CoachServiceRestrictionEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route as RouteFacade;
use Symfony\Component\Finder\Finder;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\Concerns\InteractsWithServices;
use Tests\TestCase;

/** US7 and TR-009: restrictions, their private evidence and what the Coach may see (FR-043 to FR-047, FR-065, FR-068, SC-016). */
class ServiceRestrictionTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, InteractsWithServices, RefreshDatabase;

    private function restrictions(): ServiceRestrictionService
    {
        return app(ServiceRestrictionService::class);
    }

    private function events(CoachService $service): array
    {
        return $service->restrictionEvents()->get()->map->getAttributes()->all();
    }

    public function test_applying_records_evidence_and_changes_neither_status_revision_nor_order(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $service = $this->makeService($user, ServiceStatus::Published, $this->faceToFace());
        $other = $this->makeService($user, ServiceStatus::Published);
        $before = $this->serviceRow($service);
        $information = $service->information();
        $this->travel(10)->minutes();

        $restricted = $this->restrictions()->apply($service, RestrictionReasonCategory::Fraud, CoachActorType::Administrator, "  Please correct\r\nthe price. ");

        $this->assertTrue($restricted->isRestricted());
        $row = $this->serviceRow($service);
        $this->assertSame([...$before, 'restricted_at' => $row['restricted_at'], 'restriction_explanation' => "Please correct\nthe price."], $row);
        $this->assertNull($this->serviceRow($other)['restricted_at']);

        $event = CoachServiceRestrictionEvent::query()->sole();
        $this->assertSame(['restricted', 'administrator', 'fraud', "Please correct\nthe price."],
            [$event->event->value, $event->actor_type->value, $event->reason_category->value, $event->coach_explanation]);
        $this->assertEquals(['status' => 'published', 'revision' => 1, ...$information], $event->evidence);
        $this->assertStringNotContainsString($user->email, json_encode($event->evidence));
    }

    public function test_the_coach_can_correct_and_withdraw_but_never_republish(): void
    {
        foreach ([CoachState::Active, CoachState::Paused] as $state) {
            $this->jar = [];
            $user = $this->signedInCoach($state);
            $service = $this->restrictService($this->makeService($user, ServiceStatus::Published), 'Correct the description.');
            $events = $this->events($service);
            $overlay = fn () => array_intersect_key($this->serviceRow($service), array_flip(['restricted_at', 'restriction_explanation']));
            $expected = $overlay();

            $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => $this->serviceFields()])->assertOk()->assertJsonPath('data.status', 'published');
            $this->api('POST', $this->serviceUri($service, 'unpublish'), ['revision' => 2])->assertOk();
            $this->api('POST', $this->serviceUri($service, 'publish'), ['revision' => 3])->assertForbidden();
            $this->api('PATCH', $this->serviceUri($service), ['revision' => 3, 'fields' => ['restriction_explanation' => 'None', 'restricted_at' => null]])->assertUnprocessable();
            $this->api('POST', $this->serviceUri($service, 'archive'), ['revision' => 3])->assertOk()
                ->assertJsonPath('data.restriction', ['notice' => CoachServiceResource::RESTRICTION_NOTICE, 'explanation' => 'Correct the description.']);

            $this->assertSame($expected, $overlay());
            $this->assertSame($events, $this->events($service));
            $this->assertSame('Laravel basics for beginners', $service->restrictionEvents()->first()->evidence['title']);
        }
    }

    public function test_a_coach_without_the_capability_cannot_change_a_restricted_service(): void
    {
        foreach ([CoachState::Deactivated, CoachState::Suspended, CoachState::Ineligible] as $state) {
            $this->jar = [];
            $user = $this->signedInCoach($state);
            $service = $this->restrictService($this->makeService($user, ServiceStatus::Published));

            $this->api('GET', $this->serviceUri($service))->assertOk()->assertJsonPath('data.restriction.explanation', null);
            $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => $this->serviceFields()])->assertForbidden();
            $this->api('POST', $this->serviceUri($service, 'unpublish'), ['revision' => 1])->assertForbidden();
        }
    }

    public function test_no_response_reveals_internal_reasons_records_or_evidence(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $plain = $this->makeService($user, ServiceStatus::Unpublished);
        $service = $this->makeService($user, ServiceStatus::Unpublished);
        $this->restrictions()->apply($service, RestrictionReasonCategory::Fraud, CoachActorType::System);

        $responses = [
            $this->api('GET', self::SERVICES), $this->api('GET', $this->serviceUri($service)),
            $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => ['title' => 'A new title']]),
            $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => ['title' => 'A new title']]),
            $this->api('PATCH', $this->serviceUri($service), ['revision' => 2, 'fields' => ['title' => 'x']]),
            $this->api('POST', $this->serviceUri($service, 'publish'), ['revision' => 2]),
            $this->api('GET', '/api/v1/coach/dashboard'), $this->api('GET', '/api/v1/coach'),
        ];
        foreach ($responses as $response) {
            foreach (['fraud', 'system', 'evidence', 'event', 'reason_category', 'actor', 'restricted_at', 'administrator'] as $needle) {
                $this->assertStringNotContainsString($needle, strtolower($response->getContent()));
            }
        }
        $this->assertSame(['notice' => CoachServiceResource::RESTRICTION_NOTICE, 'explanation' => null], $responses[1]->json('data.restriction'));
        $this->api('GET', $this->serviceUri($plain))->assertJsonPath('data.restriction', null);
        $this->assertSame([], CoachServiceRestrictionEvent::query()->sole()->toArray());
    }

    public function test_restriction_operations_and_the_coachs_requests_log_nothing(): void
    {
        $messages = [];
        $this->app['events']->listen(MessageLogged::class, function (MessageLogged $event) use (&$messages) {
            $messages[] = $event->message;
        });
        $user = $this->signedInCoach(CoachState::Active);
        $service = $this->makeService($user, ServiceStatus::Unpublished);

        $this->restrictions()->apply($service, RestrictionReasonCategory::Fraud, CoachActorType::Administrator, 'Correct the price.');
        $this->restrictions()->changeExplanation($service, CoachActorType::Administrator, null);
        $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => ['title' => 'A new title']])->assertOk();
        $this->api('POST', $this->serviceUri($service, 'publish'), ['revision' => 2])->assertForbidden();
        $this->restrictions()->lift($service, CoachActorType::Administrator, RestrictionReasonCategory::Fraud);

        $this->assertSame([], $messages);
        logger()->warning('control');
        $this->assertSame(['control'], $messages);
    }

    public function test_explanations_change_and_lifting_keeps_the_status_and_history(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $service = $this->makeService($user, ServiceStatus::Published);

        $this->restrictService($service);
        $this->restrictions()->changeExplanation($service, CoachActorType::Administrator, 'Correct the price.');
        $this->api('GET', $this->serviceUri($service))->assertJsonPath('data.restriction.explanation', 'Correct the price.');
        $this->restrictions()->lift($service, CoachActorType::Administrator, RestrictionReasonCategory::Policy);
        $this->api('GET', $this->serviceUri($service))->assertJsonPath('data.restriction', null)
            ->assertJsonPath('data.status', 'published')->assertJsonPath('data.revision', 1)->assertJsonPath('data.availability.ready', true);

        $this->api('PATCH', $this->serviceUri($service), ['revision' => 1, 'fields' => ['title' => 'Changed after lifting']])->assertOk();
        $this->restrictService($service);

        $events = $service->restrictionEvents()->get();
        $this->assertSame(['restricted', 'explanation_changed', 'lifted', 'restricted'], $events->map(fn ($event) => $event->event->value)->all());
        $this->assertSame(['Laravel basics for beginners', null, null, 'Changed after lifting'], $events->map(fn ($event) => $event->evidence['title'] ?? null)->all());
        $this->assertSame([null, 'Correct the price.', null, null], $events->pluck('coach_explanation')->all());
        $this->assertSame(['policy', null, 'policy', 'policy'], $events->map(fn ($event) => $event->reason_category?->value)->all());
    }

    public function test_misuse_is_refused(): void
    {
        $service = $this->makeService($this->makeCoach(CoachState::Active));
        $apply = fn (CoachActorType $actor, ?string $text = null) => $this->restrictions()->apply($service, RestrictionReasonCategory::Policy, $actor, $text);

        foreach ([
            [\LogicException::class, fn () => $apply(CoachActorType::Owner)],
            [\InvalidArgumentException::class, fn () => $apply(CoachActorType::System, str_repeat('a', 501))],
            [\InvalidArgumentException::class, fn () => $apply(CoachActorType::System, "Hidden\u{202E}")],
            [HttpException::class, fn () => $this->restrictions()->lift($service, CoachActorType::System, RestrictionReasonCategory::Policy)],
            [HttpException::class, fn () => $this->restrictions()->changeExplanation($service, CoachActorType::System, 'x')],
        ] as [$exception, $misuse]) {
            try {
                $misuse();
                $this->fail("Expected {$exception}.");
            } catch (\Exception $e) {
                $this->assertInstanceOf($exception, $e);
            }
        }
        $this->assertSame(0, CoachServiceRestrictionEvent::query()->count());

        $apply(CoachActorType::System);
        $event = CoachServiceRestrictionEvent::query()->sole();
        foreach ([fn () => $apply(CoachActorType::System), fn () => $event->forceFill(['reason_category' => 'safety'])->save(), fn () => $event->delete()] as $misuse) {
            try {
                $misuse();
                $this->fail('Expected a refusal.');
            } catch (HttpException|\LogicException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(1, CoachServiceRestrictionEvent::query()->count());
    }

    public function test_no_route_command_or_application_code_reaches_the_mechanism(): void
    {
        $references = [];
        foreach (Finder::create()->files()->name('*.php')->in([app_path(), base_path('routes'), base_path('bootstrap')])->notPath('CoachServices/ServiceRestrictionService.php') as $file) {
            $code = implode('', array_map(fn (\PhpToken $token) => $token->is([T_COMMENT, T_DOC_COMMENT]) ? '' : $token->text, \PhpToken::tokenize($file->getContents())));
            if (str_contains($code, 'ServiceRestrictionService') || str_contains($code, 'new CoachServiceRestrictionEvent')) {
                $references[] = $file->getRelativePathname();
            }
        }
        $this->assertSame([], $references);

        $uris = collect(RouteFacade::getRoutes()->getRoutes())->map(fn (Route $route) => $route->uri())->filter(fn (string $uri) => preg_match('/restrict|lift|evidence|explanation/i', $uri));
        $this->assertSame([], $uris->all());
        $this->assertSame([], array_values(array_filter(array_keys(Artisan::all()), fn (string $name) => str_contains($name, 'service') && str_contains($name, 'coach'))));
    }
}
