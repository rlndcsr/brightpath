<?php

namespace Tests\Feature\Coach;

use App\Enums\CoachPhotoState;
use App\Enums\CoachState;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachPhoto;
use App\Models\CoachProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\Support\CoachImageFixtures;
use Tests\TestCase;

/**
 * Session owner only (contracts §0.2; FR-049, SPR-002; TR-006). No route or query parameter selects another
 * account, and bearer tokens never authenticate. Grown by every later Coach endpoint.
 */
class CoachOwnershipTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, RefreshDatabase;

    public function test_each_session_sees_only_its_own_coach_state(): void
    {
        $active = $this->signedInCoach(CoachState::Active);
        $activeJar = $this->jar;

        $this->jar = [];
        $none = $this->signedInCoach(CoachState::None);
        $noneJar = $this->jar;

        $this->jar = $activeJar;
        $this->api('GET', '/api/v1/coach')->assertOk()->assertJsonPath('data.state', 'active');

        $this->jar = $noneJar;
        $this->api('GET', '/api/v1/coach')->assertOk()->assertJsonPath('data.state', 'none');

        foreach (['user_id', 'id', 'account', 'coach', 'profile_id'] as $parameter) {
            $this->api('GET', "/api/v1/coach?{$parameter}={$active->id}")->assertOk()->assertJsonPath('data.state', 'none');
        }

        $this->assertNotSame($active->id, $none->id);
    }

    public function test_bearer_tokens_never_authenticate(): void
    {
        $this->makeCoach(CoachState::Active);

        $this->api('GET', '/api/v1/coach', [], ['Authorization' => 'Bearer 1|fictional-token-value'])
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_the_route_takes_no_identifier_segment(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        $this->api('GET', '/api/v1/coach/'.$user->id)->assertNotFound();
    }

    // ─── Onboarding draft routes (Increment 2) ───────────────────────────────

    private function draftOf(User $user): ?CoachOnboardingDraft
    {
        return CoachOnboardingDraft::query()->where('user_id', $user->id)->first();
    }

    public function test_each_session_reads_only_its_own_draft(): void
    {
        $ana = $this->signedInCoach(CoachState::Draft);
        $this->api('PATCH', '/api/v1/coach/onboarding-draft', $this->draftTokens($ana, ['step' => 1, 'fields' => ['headline' => 'Ana fictional headline']]))->assertOk();
        $anaJar = $this->jar;

        $this->jar = [];
        $ben = $this->signedInCoach(CoachState::Draft);

        $body = $this->api('GET', "/api/v1/coach/onboarding-draft?user_id={$ana->id}&draft_id={$this->draftOf($ana)->public_id}")
            ->assertOk()
            ->assertJsonPath('data.draft.draft_id', $this->draftOf($ben)->public_id)
            ->getContent();
        $this->assertStringNotContainsString('Ana fictional headline', $body);

        $this->jar = $anaJar;
        $this->api('GET', '/api/v1/coach/onboarding-draft')->assertOk()
            ->assertJsonPath('data.draft.fields.headline', 'Ana fictional headline');
    }

    public function test_another_accounts_draft_tokens_never_reach_its_draft(): void
    {
        $ana = $this->makeCoach(CoachState::Draft);
        $anaDraft = $this->draftOf($ana)->getAttributes();
        $anaTokens = $this->draftTokens($ana);

        // Ben has his own draft: Ana's tokens are stale for him.
        $ben = $this->signedInCoach(CoachState::Draft);
        $benDraft = $this->draftOf($ben)->getAttributes();
        $this->api('PATCH', '/api/v1/coach/onboarding-draft', $anaTokens + ['step' => 1, 'fields' => ['headline' => 'Overwrite']])
            ->assertConflict();
        $this->api('POST', '/api/v1/coach/onboarding-draft/discard', $anaTokens)->assertConflict();
        $this->assertSame($benDraft, $this->draftOf($ben)->getAttributes());

        // Cara has no draft: Ana's tokens find nothing, and no draft is created.
        $this->jar = [];
        $cara = $this->signedInCoach(CoachState::None);
        $this->api('PATCH', '/api/v1/coach/onboarding-draft', $anaTokens + ['step' => 1])->assertNotFound();
        $this->api('POST', '/api/v1/coach/onboarding-draft/discard', $anaTokens)->assertNotFound();
        $this->assertNull($this->draftOf($cara));

        $this->assertSame($anaDraft, $this->draftOf($ana)->getAttributes());
    }

    public function test_a_body_can_never_select_or_set_an_account(): void
    {
        $ana = $this->makeCoach(CoachState::None);
        $ben = $this->signedInCoach(CoachState::None);

        $this->api('POST', '/api/v1/coach/onboarding-draft', ['user_id' => $ana->id])->assertUnprocessable()
            ->assertJsonPath('errors.user_id', ["This field can't be changed here."]);
        $this->assertNull($this->draftOf($ana));
        $this->assertNull($this->draftOf($ben));

        $this->api('POST', '/api/v1/coach/onboarding-draft', [])->assertCreated();
        foreach (['user_id', 'id'] as $key) {
            $this->api('PATCH', '/api/v1/coach/onboarding-draft', $this->draftTokens($ben, ['step' => 1, $key => $ana->id]))
                ->assertUnprocessable()->assertJsonPath("errors.{$key}", ["This field can't be changed here."]);
        }
        $this->assertNull($this->draftOf($ana));
    }

    // ─── Profile and dashboard routes (Increment 3) ──────────────────────────

    public function test_each_session_edits_only_its_own_profile(): void
    {
        $ana = $this->makeCoach(CoachState::Active);
        $ben = $this->signedInCoach(CoachState::Active);
        $anaProfile = CoachProfile::query()->where('user_id', $ana->id)->first()->getAttributes();

        // A body or query can never select another account: every selector is rejected or ignored.
        foreach (['user_id', 'id', 'profile_id'] as $i => $key) {
            $this->api('PATCH', '/api/v1/coach/profile', ['revision' => $i + 1, $key => $ana->id])
                ->assertUnprocessable()->assertJsonPath("errors.{$key}", ["This field can't be changed here."]);
            $this->api('PATCH', "/api/v1/coach/profile?{$key}={$ana->id}", ['revision' => $i + 1, 'fields' => ['headline' => 'Ben only headline']])->assertOk();
        }

        $this->assertSame($anaProfile, CoachProfile::query()->where('user_id', $ana->id)->first()->getAttributes());
        $this->assertSame('Ben only headline', CoachProfile::query()->where('user_id', $ben->id)->value('headline'));
        $this->api('GET', "/api/v1/coach/profile/{$ana->id}")->assertNotFound();
        $this->api('GET', "/api/v1/coach/dashboard/{$ana->id}")->assertNotFound();
    }

    public function test_another_accounts_photo_never_attaches_to_this_profile(): void
    {
        $ana = $this->signedInCoach(CoachState::Active);
        $anaPhoto = $this->uploadStagedPhoto($ana);
        $anaJar = $this->jar;

        $this->jar = [];
        $this->signedInCoach(CoachState::Active);
        $this->api('PATCH', '/api/v1/coach/profile', ['revision' => 1, 'photo_id' => $anaPhoto->public_id])
            ->assertConflict()->assertExactJson(['message' => "This photo can't be used. Upload it again."]);

        $this->assertPhotoState($anaPhoto, CoachPhotoState::Staged);
        $this->jar = $anaJar;
        $this->api('GET', "/api/v1/coach/photos/{$anaPhoto->public_id}")->assertOk();
    }

    public function test_bearer_tokens_never_authenticate_the_profile_and_dashboard_routes(): void
    {
        $this->makeCoach(CoachState::Active);
        $bearer = ['Authorization' => 'Bearer 1|fictional-token-value'];

        foreach ([['GET', '/api/v1/coach/profile'], ['PATCH', '/api/v1/coach/profile'], ['GET', '/api/v1/coach/dashboard']] as [$method, $uri]) {
            $this->api($method, $uri, [], $bearer)->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
        }
    }

    // ─── Lifecycle routes (Increment 4) ──────────────────────────────────────

    public function test_lifecycle_actions_change_only_the_session_owners_profile(): void
    {
        $ana = $this->makeCoach(CoachState::Active);
        $ben = $this->signedInCoach(CoachState::Active);
        $anaProfile = CoachProfile::query()->where('user_id', $ana->id)->first()->getAttributes();

        // No body key or query value selects an account.
        foreach (['user_id', 'id', 'profile_id'] as $key) {
            $this->api('POST', '/api/v1/coach/participation/pause', ['status_revision' => 1, $key => $ana->id])
                ->assertUnprocessable()->assertJsonPath("errors.{$key}", ["This field can't be changed here."]);
        }
        $this->api('POST', "/api/v1/coach/participation/pause?user_id={$ana->id}", ['status_revision' => 1])->assertOk();

        $this->assertSame($anaProfile, CoachProfile::query()->where('user_id', $ana->id)->first()->getAttributes());
        $this->assertSame('paused', CoachProfile::query()->where('user_id', $ben->id)->first()->participation_status->value);
        $this->api('POST', "/api/v1/coach/participation/{$ana->id}/pause", ['status_revision' => 1])->assertNotFound();
    }

    public function test_bearer_tokens_never_authenticate_the_lifecycle_routes(): void
    {
        $this->makeCoach(CoachState::Active);

        foreach (['pause', 'resume', 'deactivate', 'reactivate'] as $action) {
            $this->api('POST', "/api/v1/coach/participation/{$action}", [], ['Authorization' => 'Bearer 1|fictional-token-value'])
                ->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
        }
    }

    // ─── Photo routes (Increment 2) ──────────────────────────────────────────

    public function test_photos_are_reachable_only_by_their_owner(): void
    {
        $ana = $this->signedInCoach(CoachState::Draft);
        $anaPhoto = $this->uploadStagedPhoto($ana);
        $anaJar = $this->jar;

        $this->jar = [];
        $ben = $this->signedInCoach(CoachState::Draft);
        $benPhoto = $this->uploadStagedPhoto($ben);

        $this->api('GET', "/api/v1/coach/photos/{$anaPhoto->public_id}")->assertNotFound()->assertExactJson(['message' => 'Photo not found.']);
        $this->api('GET', "/api/v1/coach/photos/{$anaPhoto->public_id}?user_id={$ana->id}")->assertNotFound();
        $this->api('POST', "/api/v1/coach/photos/{$anaPhoto->public_id}/discard", [])->assertNotFound();
        $this->api('PATCH', '/api/v1/coach/onboarding-draft', $this->draftTokens($ben, ['step' => 1, 'photo_id' => $anaPhoto->public_id]))
            ->assertConflict()->assertExactJson(['message' => "This photo can't be used. Upload it again."]);
        $this->api('GET', "/api/v1/coach/photos/{$benPhoto->public_id}")->assertOk();

        $this->assertPhotoState($anaPhoto, CoachPhotoState::Staged);

        $this->jar = $anaJar;
        $this->api('GET', "/api/v1/coach/photos/{$anaPhoto->public_id}")->assertOk();
        $this->api('GET', "/api/v1/coach/photos/{$benPhoto->public_id}")->assertNotFound();
    }

    public function test_an_upload_can_never_be_made_for_another_account(): void
    {
        $ana = $this->makeCoach(CoachState::Draft);
        $ben = $this->signedInCoach(CoachState::Draft);

        $this->uploadPhoto(CoachImageFixtures::jpegBaseline(), ['user_id' => $ana->id])->assertUnprocessable();
        $id = $this->uploadPhoto(CoachImageFixtures::jpegBaseline())->assertCreated()->json('data.photo.id');

        $this->assertSame($ben->id, CoachPhoto::query()->where('public_id', $id)->value('user_id'));
        $this->assertSame(0, CoachPhoto::query()->where('user_id', $ana->id)->count());
    }

    public function test_bearer_tokens_never_authenticate_the_photo_routes(): void
    {
        $owner = $this->makeCoach(CoachState::Draft);
        $photo = $this->makePhoto($owner);
        $bearer = ['Authorization' => 'Bearer 1|fictional-token-value'];

        $this->api('GET', "/api/v1/coach/photos/{$photo->public_id}", [], $bearer)->assertUnauthorized();
        $this->api('POST', "/api/v1/coach/photos/{$photo->public_id}/discard", [], $bearer)->assertUnauthorized();
        $this->uploadPhoto(CoachImageFixtures::jpegBaseline(), headers: $bearer)->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_bearer_tokens_never_authenticate_the_draft_routes(): void
    {
        $this->makeCoach(CoachState::Draft);

        foreach ([['GET', ''], ['POST', ''], ['PATCH', ''], ['POST', '/discard']] as [$method, $suffix]) {
            $this->api($method, '/api/v1/coach/onboarding-draft'.$suffix, [], ['Authorization' => 'Bearer 1|fictional-token-value'])
                ->assertUnauthorized()
                ->assertExactJson(['message' => 'Unauthenticated.']);
        }
    }
}
