<?php

namespace Tests\Feature\Coach;

use App\Models\CoachOnboardingDraft;
use App\Models\CoachProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * The local development activation exception over HTTP (TR-008, TR-031; FR-008 to FR-013, FR-104; SPR-009). All four
 * conditions are required: environment exactly "local", the flag on, an active account, and an allowlisted email on
 * a reserved fictional domain. Each missing condition denies with the activation 403 and keeps the draft; GET /coach
 * reports `activation.available` consistently and never a reason.
 */
class DevelopmentActivationTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, RefreshDatabase;

    private const URI = '/api/v1/coach/onboarding-draft/activate';

    private const ACTIVATION_UNAVAILABLE = ['message' => "Coach activation isn't available yet. Your draft is saved."];

    private function readyAccount(string $email): User
    {
        $user = $this->makeCoachAccount(['email' => $email, 'password' => static::PASSWORD]);
        CoachOnboardingDraft::factory()->for($user)->complete()->create();
        $this->enableCoachActivation($user);
        $this->signIn($user->email)->assertOk();

        return $user;
    }

    private function assertDenied(User $user): void
    {
        $this->api('GET', '/api/v1/coach')->assertOk()
            ->assertJsonPath('data.activation', ['available' => false])
            ->assertJsonPath('data.capabilities.activate', false);

        $this->api('POST', self::URI, $this->draftTokens($user))
            ->assertForbidden()->assertExactJson(self::ACTIVATION_UNAVAILABLE);

        $this->assertNotNull(CoachOnboardingDraft::query()->where('user_id', $user->id)->first());
        $this->assertSame(0, CoachProfile::query()->where('user_id', $user->id)->count());
    }

    public function test_all_four_conditions_allow_activation(): void
    {
        $user = $this->readyAccount('designated.coach@example.com');

        $this->api('GET', '/api/v1/coach')->assertOk()
            ->assertJsonPath('data.activation', ['available' => true])
            ->assertJsonPath('data.capabilities.activate', true);
        $this->api('POST', self::URI, $this->draftTokens($user))->assertCreated();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonLocalEnvironments(): array
    {
        return ['testing' => ['testing'], 'staging' => ['staging'], 'production' => ['production']];
    }

    #[DataProvider('nonLocalEnvironments')]
    public function test_a_non_local_environment_denies_even_with_the_flag_on(string $environment): void
    {
        $user = $this->readyAccount('designated.coach@example.com');
        $this->setEnvironment($environment);

        $this->assertDenied($user);
    }

    public function test_the_flag_off_denies(): void
    {
        $user = $this->readyAccount('designated.coach@example.com');
        $this->disableCoachActivationFlag();

        $this->assertDenied($user);
    }

    public function test_a_non_designated_account_denies(): void
    {
        $user = $this->readyAccount('designated.coach@example.com');
        $this->removeFromCoachAllowlist($user);

        $this->assertDenied($user);
    }

    public function test_a_real_looking_domain_denies_even_when_allowlisted(): void
    {
        $user = $this->readyAccount('fictional.person@brightpath-coach.ph');

        $this->assertDenied($user);
    }

    public function test_unauthenticated_requests_get_401(): void
    {
        $this->api('POST', self::URI, ['draft_id' => '01JF8XZ5AAAAAAAAAAAAAAAAAA', 'revision' => 1])
            ->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_a_non_active_account_is_refused_and_signed_out(): void
    {
        $user = $this->readyAccount('designated.coach@example.com');
        User::query()->whereKey($user->id)->update(['status' => 'suspended']);

        $this->api('POST', self::URI, $this->draftTokens($user))
            ->assertForbidden()->assertExactJson(['message' => "This account can't be used right now."]);
        $this->api('GET', '/api/v1/coach')->assertUnauthorized();
        $this->assertSame(0, CoachProfile::query()->where('user_id', $user->id)->count());
    }

    public function test_invalid_saved_information_is_422_even_when_eligible(): void
    {
        $user = $this->readyAccount('designated.coach@example.com');
        CoachOnboardingDraft::query()->where('user_id', $user->id)->update(['data' => json_encode(array_merge(
            $this->completeDraftData(), ['headline' => null],
        ))]);

        $errors = $this->api('POST', self::URI, $this->draftTokens($user))->assertUnprocessable()->json('errors');
        $this->assertSame(['fields.headline' => ['Enter a professional headline.']], $errors);
        $this->assertSame(0, CoachProfile::query()->where('user_id', $user->id)->count());
    }

    public function test_activation_never_marks_the_account_verified(): void
    {
        $user = $this->readyAccount('designated.coach@example.com');

        $this->api('POST', self::URI, $this->draftTokens($user))->assertCreated();

        $this->assertNull(User::query()->findOrFail($user->id)->email_verified_at);
        $this->assertSame('active', User::query()->findOrFail($user->id)->status);
    }
}
