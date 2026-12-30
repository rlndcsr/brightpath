<?php

namespace Tests\Feature\CoachServices;

use App\Enums\CoachState;
use App\Models\CoachService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\Concerns\InteractsWithServices;
use Tests\TestCase;

/** US1: creation, progressive drafts, exact read-back and duplicate submission (FR-001 to FR-005, FR-015 to FR-018, FR-024). */
class ServiceCreateTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, InteractsWithServices, RefreshDatabase;

    public function test_a_title_only_draft_is_created_and_read_back(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $this->api('GET', self::SERVICES)->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.counts.all', 0);
        $this->assertSame(0, CoachService::query()->count(), 'Opening the list creates nothing.');

        $created = $this->api('POST', self::SERVICES, $this->creation(['title' => '  Guitar basics ']))->assertCreated()
            ->assertJsonPath('message', 'Draft saved.')->json('data');

        $service = CoachService::query()->sole();
        $this->assertSame($this->coachProfile($user)->id, $service->coach_profile_id);
        $this->assertSame([
            'id' => $service->public_id,
            'status' => 'draft',
            'revision' => 1,
            'updated_at' => $service->updated_at->toIso8601String(),
            'fields' => ['title' => 'Guitar basics', 'learning_area' => null, 'description' => null, 'skills' => [],
                'experience_level' => null, 'outcomes' => [], 'preparation' => null, 'delivery_format' => null,
                'location' => null, 'duration_minutes' => null, 'price' => null],
        ], array_slice($created, 0, 5));
        $this->assertSame(['id', 'status', 'revision', 'updated_at', 'fields', 'issues', 'availability', 'restriction', 'actions'], array_keys($created));
        $this->assertSame(['learning_area', 'description', 'skills', 'experience_level', 'outcomes', 'delivery_format', 'duration_minutes', 'price'], array_column($created['issues'], 'field'));
        $this->assertSame(['ready' => false, 'reasons' => ['not_published', 'incomplete']], $created['availability']);
        $this->assertSame(['edit' => true, 'publish' => true, 'unpublish' => false, 'archive' => true], $created['actions']);
        $this->assertNull($created['restriction']);
    }

    public function test_every_saved_value_survives_a_new_session(): void
    {
        $user = $this->signedInCoach(CoachState::Active);
        $fields = $this->serviceFields(['delivery_format' => 'both', 'location' => self::SAMPLE_CITY]);
        $id = $this->api('POST', self::SERVICES, $this->creation($fields))->assertCreated()->json('data.id');

        $this->api('POST', '/api/v1/auth/logout');
        $this->jar = [];
        $this->signIn($user->email)->assertOk();

        $this->assertSame([...$fields, 'location' => ['area' => ['id' => 'TEST-A1', 'name' => 'Testland Province'], 'city' => ['id' => 'TEST-C1', 'name' => 'Sample City']]],
            $this->api('GET', self::SERVICES."/{$id}")->assertOk()->json('data.fields'));
    }

    public function test_invalid_input_creates_nothing_and_reports_every_field(): void
    {
        $this->signedInCoach(CoachState::Active);

        $this->api('POST', self::SERVICES, $this->creation(['title' => 'abcd', 'skills' => ['x'], 'price' => '0']))
            ->assertUnprocessable()->assertJsonValidationErrors(['fields.title', 'fields.skills.0', 'fields.price']);
        $this->api('POST', self::SERVICES, $this->creation([]))->assertUnprocessable()->assertJsonValidationErrors(['fields.title']);

        $this->assertSame(0, CoachService::query()->count());
    }

    public function test_protected_and_malformed_envelope_keys_are_refused(): void
    {
        $this->signedInCoach(CoachState::Active);
        $other = $this->makeCoach(CoachState::Active);
        $valid = $this->creation(['title' => 'Guitar basics']);

        foreach (['status' => 'published', 'coach_profile_id' => $this->coachProfile($other)->id, 'restricted_at' => null, 'restriction_explanation' => 'x'] as $key => $value) {
            $this->api('POST', self::SERVICES, $valid + [$key => $value])->assertUnprocessable()->assertJsonValidationErrors([$key]);
            $this->api('POST', self::SERVICES, $this->creation(['title' => 'Guitar basics', $key => $value]))->assertUnprocessable()->assertJsonValidationErrors(["fields.{$key}"]);
        }
        foreach (['creation_key' => 'not-a-key', 'intent' => 'archive', 'fields' => 'title'] as $key => $value) {
            $this->api('POST', self::SERVICES, [$key => $value] + $valid)->assertUnprocessable()->assertJsonValidationErrors([$key]);
        }
        $this->assertSame(0, CoachService::query()->count());
    }

    public function test_repeating_a_submission_returns_the_same_service(): void
    {
        $this->signedInCoach(CoachState::Active);

        foreach (['draft', 'publish'] as $n => $intent) {
            $body = $this->creation($this->serviceFields(), $intent);
            $first = $this->api('POST', self::SERVICES, $body)->assertCreated()->json('data');
            $body['creation_key'] = strtoupper($body['creation_key']);
            $this->assertSame($first, $this->api('POST', self::SERVICES, $body)->assertOk()->json('data'));
            $this->assertSame($n + 1, CoachService::query()->count());
        }
    }

    public function test_a_repeat_with_newer_input_reports_the_existing_service_and_changes_nothing(): void
    {
        $this->signedInCoach(CoachState::Active);
        $body = $this->creation($this->serviceFields());
        $id = $this->api('POST', self::SERVICES, $body)->assertCreated()->json('data.id');
        $before = $this->serviceRow($service = CoachService::query()->sole());

        $newer = $body;
        $newer['fields']['title'] = 'A newer title';
        $publish = ['intent' => 'publish'] + $body;
        $invalid = $body;
        $invalid['fields']['price'] = '0';
        foreach ([$newer, $publish, $invalid] as $repeat) {
            $this->api('POST', self::SERVICES, $repeat)->assertConflict()
                ->assertJsonPath('code', 'already_created')
                ->assertJsonPath('data.id', $id)
                ->assertJsonPath('data.revision', 1);
        }
        $this->assertSame($before, $this->serviceRow($service));
        $this->assertSame(1, CoachService::query()->count());
    }

    public function test_the_same_key_of_another_coach_is_independent(): void
    {
        $body = $this->creation($this->serviceFields());
        foreach ([1, 2] as $count) {
            $this->jar = [];
            $this->signedInCoach(CoachState::Active);
            $this->api('POST', self::SERVICES, $body)->assertCreated();
            $this->assertSame($count, CoachService::query()->count());
        }
    }

    public function test_equal_titles_are_separate_services(): void
    {
        $this->signedInCoach(CoachState::Paused);

        $ids = array_map(fn () => $this->api('POST', self::SERVICES, $this->creation(['title' => 'Guitar basics']))->assertCreated()->json('data.id'), [1, 2]);

        $this->assertNotSame($ids[0], $ids[1]);
        $this->assertSame(2, CoachService::query()->count());
    }

    public function test_text_is_returned_as_plain_text(): void
    {
        $this->signedInCoach(CoachState::Active);

        $this->api('POST', self::SERVICES, $this->creation(['title' => '<script>alert(1)</script>', 'description' => '<b>bold</b> 😀']))
            ->assertCreated()->assertJsonPath('data.fields.title', '<script>alert(1)</script>')->assertJsonPath('data.fields.description', '<b>bold</b> 😀');
    }
}
