<?php

namespace Tests\Feature\CoachServices;

use App\Enums\CoachState;
use App\Enums\ServiceStatus;
use App\Models\CoachProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\Concerns\InteractsWithServices;
use Tests\TestCase;

/** TR-005: another Coach's service is indistinguishable from a missing one, and nothing internal leaks (SPR-001, SPR-002, SPR-007). */
class ServiceOwnershipTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, InteractsWithServices, RefreshDatabase;

    public function test_foreign_unknown_and_malformed_ids_answer_identically(): void
    {
        $owner = $this->makeCoach(CoachState::Active);
        $foreign = $this->makeService($owner, ServiceStatus::Published);
        $before = $this->serviceRow($foreign);

        foreach ([CoachState::Active, CoachState::Paused, CoachState::Deactivated] as $state) {
            $this->jar = [];
            $this->signedInCoach($state);
            $answers = [];
            foreach ([$foreign->public_id, '01JF8Y3K2M7Q9T4V6W8X0Z1A2C', strtolower($foreign->public_id), (string) $foreign->id, 'x%27'] as $id) {
                $uri = self::SERVICES."/{$id}";
                $answer = [];
                foreach ([['GET', $uri, []], ['PATCH', $uri, ['revision' => 1, 'fields' => ['title' => 'Taken over']]], ['POST', "{$uri}/publish", ['revision' => 1]],
                    ['POST', "{$uri}/unpublish", ['revision' => 1]], ['POST', "{$uri}/archive", ['revision' => 1]]] as [$method, $path, $body]) {
                    $response = $this->api($method, $path, $body);
                    $answer[] = [$response->getStatusCode(), $response->getContent()];
                }
                $answers[] = $answer;
            }
            $this->assertSame([404, '{"message":"Service not found."}'], $answers[0][0]);
            $this->assertCount(1, array_unique(array_map('serialize', $answers)));
        }
        $this->assertSame($before, $this->serviceRow($foreign));
    }

    public function test_lists_counts_and_searches_never_include_another_coach(): void
    {
        $owner = $this->makeCoach(CoachState::Active);
        $this->makeService($owner, ServiceStatus::Published, ['title' => 'A private title']);
        $this->signedInCoach(CoachState::Active);

        foreach (['', '?search=private', '?status=published'] as $query) {
            $this->api('GET', self::SERVICES.$query)->assertOk()->assertJsonPath('data', [])
                ->assertJsonPath('meta.counts', ['all' => 0, 'draft' => 0, 'published' => 0, 'unpublished' => 0, 'archived' => 0]);
        }
    }

    public function test_responses_hold_no_internal_or_private_data(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $service = $this->makeService($user, ServiceStatus::Published);

        foreach ([self::SERVICES, $this->serviceUri($service)] as $uri) {
            $content = $this->api('GET', $uri)->assertOk()->getContent();
            foreach (['coach_profile_id', 'creation_key', $service->creation_key, 'restricted_at', 'user_id', $user->email, 'evidence', 'discoverable'] as $needle) {
                $this->assertStringNotContainsString($needle, $content);
            }
        }
        $this->assertSame([], json_decode($service->toJson(), true));
    }

    public function test_the_model_refuses_deletion_and_a_new_owner(): void
    {
        $service = $this->makeService($this->makeCoach(CoachState::Active));
        $other = CoachProfile::factory()->create();

        foreach ([fn () => $service->delete(), fn () => $service->forceFill(['coach_profile_id' => $other->id])->save(),
            fn () => $service->refresh()->forceFill(['public_id' => '01JF8Y3K2M7Q9T4V6W8X0Z1A2C'])->save()] as $change) {
            try {
                $change();
                $this->fail('The change must be refused.');
            } catch (\LogicException) {
                $this->addToAssertionCount(1);
            }
        }
        $archived = $this->makeService($this->makeCoach(CoachState::Active), ServiceStatus::Archived);
        $this->expectException(\LogicException::class);
        $archived->forceFill(['status' => ServiceStatus::Published])->save();
    }

    public function test_a_database_error_reveals_and_logs_no_service_text(): void
    {
        $this->signedInCoach(CoachState::Active);
        $logged = '';
        Log::listen(function ($message) use (&$logged) {
            $logged .= $message->message.json_encode(array_map(fn ($v) => $v instanceof \Throwable ? $v->getMessage() : $v, $message->context));
        });
        DB::statement('DROP TABLE coach_service_restriction_events');
        DB::statement('ALTER TABLE coach_services RENAME COLUMN description TO hidden_description');

        $response = $this->api('POST', self::SERVICES, $this->creation($this->serviceFields(['title' => 'Confidential title text'])))->assertStatus(500);

        $this->assertStringNotContainsString('Confidential title text', $response->getContent().$logged);
        $this->assertNotSame('', $logged);
    }
}
