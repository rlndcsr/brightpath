<?php

namespace Tests\Feature\Coach;

use App\Enums\CoachPhotoState;
use App\Enums\CoachState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * Exact 404 bodies on Coach routes (contracts §0.4; TR-029; research R19, M-5). A 404 body is one of the fixed
 * messages: never a model class name, an internal ID, a storage path or exception details, and never the
 * framework's "No query results for model" text. Grown by every later Coach route.
 */
class CoachNotFoundBodyTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, RefreshDatabase;

    private function assertExactNotFound(TestResponse $response, string $message, string $label): void
    {
        $response->assertNotFound();
        $this->assertSame(['message' => $message], $response->json(), $label);

        foreach (['App\\', 'Model', 'model', 'Coach'.'OnboardingDraft', 'CoachPhoto', 'No query results', 'Exception', 'storage', '.php', 'SQL'] as $needle) {
            $this->assertStringNotContainsString($needle, $response->getContent(), "{$label}: {$needle}");
        }
    }

    public function test_draft_routes_without_a_draft_return_the_exact_body(): void
    {
        $user = $this->signedInCoach(CoachState::None);
        $tokens = ['draft_id' => '01JF8XZ5AAAAAAAAAAAAAAAAAA', 'revision' => 1];

        $this->assertExactNotFound($this->api('GET', '/api/v1/coach/onboarding-draft'), 'No onboarding draft found.', 'GET');
        $this->assertExactNotFound($this->api('PATCH', '/api/v1/coach/onboarding-draft', $tokens + ['step' => 1]), 'No onboarding draft found.', 'PATCH');
        $this->assertExactNotFound($this->api('POST', '/api/v1/coach/onboarding-draft/discard', $tokens), 'No onboarding draft found.', 'discard');

        // An invalid body still gets the 404 first: the target is checked before validation (contracts §0.3).
        $this->assertExactNotFound($this->api('PATCH', '/api/v1/coach/onboarding-draft', ['user_id' => $user->id]), 'No onboarding draft found.', 'PATCH invalid');
    }

    /**
     * contracts §4, §6: no profile (none or draft) answers exactly "No Coach profile found." on every profile and
     * dashboard route, before validation.
     */
    public function test_profile_and_dashboard_routes_without_a_profile_return_the_exact_body(): void
    {
        foreach ([CoachState::None, CoachState::Draft] as $state) {
            $this->jar = [];
            $this->signedInCoach($state);

            $this->assertExactNotFound($this->api('GET', '/api/v1/coach/profile'), 'No Coach profile found.', "GET profile {$state->value}");
            $this->assertExactNotFound($this->api('PATCH', '/api/v1/coach/profile', ['revision' => 1, 'fields' => ['headline' => 'Nothing to save to']]), 'No Coach profile found.', "PATCH profile {$state->value}");
            $this->assertExactNotFound($this->api('PATCH', '/api/v1/coach/profile', ['user_id' => 1]), 'No Coach profile found.', "PATCH invalid {$state->value}");
            $this->assertExactNotFound($this->api('GET', '/api/v1/coach/dashboard'), 'No Coach profile found.', "GET dashboard {$state->value}");
        }
    }

    /**
     * contracts §5.2, §5.3 (M-5): malformed, unknown, another user's, pending, discarded or file-missing photos all
     * answer exactly {"message":"Photo not found."}; existence is never revealed.
     */
    public function test_every_unavailable_photo_returns_the_same_exact_body(): void
    {
        $other = $this->makeCoach(CoachState::Draft);
        $foreign = $this->uploadStagedPhoto($other);

        $user = $this->signedInCoach(CoachState::Draft);
        $own = $this->uploadStagedPhoto($user);
        $pending = $this->makePhoto($user, CoachPhotoState::Pending);
        $discarded = $this->makePhoto($user, CoachPhotoState::Discarded);
        $missingFile = $this->makePhoto($user, CoachPhotoState::Attached);

        $ids = [
            'malformed' => 'not-a-photo',
            'too long' => $own->public_id.'0',
            'lowercase' => strtolower($own->public_id),
            'numeric internal id' => (string) $own->id,
            'unknown' => '01JF8Y3K2M7Q9T4V6W8X0Z1A2B',
            'foreign' => $foreign->public_id,
            'pending' => $pending->public_id,
            'discarded' => $discarded->public_id,
        ];

        foreach ($ids as $label => $id) {
            $this->assertExactNotFound($this->api('GET', '/api/v1/coach/photos/'.rawurlencode($id)), 'Photo not found.', "GET {$label}");
            $this->assertExactNotFound($this->api('POST', '/api/v1/coach/photos/'.rawurlencode($id).'/discard', []), 'Photo not found.', "discard {$label}");
        }

        Log::spy();
        $this->assertExactNotFound($this->api('GET', "/api/v1/coach/photos/{$missingFile->public_id}"), 'Photo not found.', 'GET missing file');
        Log::shouldHaveReceived('warning')->once()->with('Coach photo file missing.', ['photo' => $missingFile->public_id]);

        // The owner's own staged photo is still served: the refusals above changed nothing.
        $this->api('GET', "/api/v1/coach/photos/{$own->public_id}")->assertOk();
        $this->assertPhotoState($foreign, CoachPhotoState::Staged);
    }

    public function test_a_photo_request_without_any_coach_data_returns_the_photo_body(): void
    {
        $this->signedInCoach(CoachState::None);

        $this->assertExactNotFound($this->api('GET', '/api/v1/coach/photos/01JF8Y3K2M7Q9T4V6W8X0Z1A2B'), 'Photo not found.', 'GET none');
    }

    public function test_a_draft_removed_by_another_tab_returns_the_exact_body(): void
    {
        $user = $this->signedInCoach(CoachState::Draft);
        $tokens = $this->draftTokens($user);

        $this->api('POST', '/api/v1/coach/onboarding-draft/discard', $tokens)->assertOk();

        $this->assertExactNotFound($this->api('PATCH', '/api/v1/coach/onboarding-draft', $tokens + ['step' => 1]), 'No onboarding draft found.', 'PATCH after discard');
        $this->assertExactNotFound($this->api('GET', '/api/v1/coach/onboarding-draft'), 'No onboarding draft found.', 'GET after discard');
    }
}
