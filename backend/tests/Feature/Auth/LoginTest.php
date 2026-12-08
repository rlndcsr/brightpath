<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\TestCase;

/**
 * US5 (TR-011; FR-054 to FR-057, FR-065): Sign In.
 */
class LoginTest extends TestCase
{
    use InteractsWithAuthApi, RefreshDatabase;

    public function test_valid_credentials_sign_in_and_regenerate_the_session(): void
    {
        $user = $this->makeUser(['email' => 'ana.reyes@example.com']);
        $this->api('GET', '/sanctum/csrf-cookie');
        $before = $this->jar[$this->sessionCookieName()];

        $response = $this->signIn('ana.reyes@example.com');

        $response->assertOk()
            ->assertJsonPath('message', "You're signed in.")
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.email', 'ana.reyes@example.com')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.profile.first_name', $user->profile->first_name);
        $this->assertSame($this->accountKeys(), array_keys($response->json('data')));
        $this->assertNotSame($before, $this->jar[$this->sessionCookieName()]);

        $this->api('GET', '/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $user->id);
    }

    public function test_mixed_case_and_padded_email_is_accepted(): void
    {
        $this->makeUser(['email' => 'ana.reyes@example.com']);

        $this->signIn('  Ana.REYES@Example.com ')->assertOk();
    }

    public function test_wrong_password_and_unknown_email_are_indistinguishable(): void
    {
        $this->makeUser(['email' => 'ana.reyes@example.com']);

        $wrongPassword = $this->signIn('ana.reyes@example.com', 'Wrong-Fictional-Pass-1');
        $this->jar = [];
        $unknownEmail = $this->signIn('nobody@example.com', 'Wrong-Fictional-Pass-1');

        $wrongPassword->assertUnauthorized();
        $unknownEmail->assertUnauthorized();
        $this->assertSame($wrongPassword->json(), $unknownEmail->json());
        $this->assertSame(['message' => 'The email or password is incorrect.'], $wrongPassword->json());

        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_a_suspended_account_with_the_correct_password_is_refused(): void
    {
        $this->makeUser(['email' => 'suspended@example.com', 'status' => 'suspended']);

        $this->signIn('suspended@example.com')
            ->assertForbidden()
            ->assertExactJson(['message' => "This account can't be used to sign in right now."]);

        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_an_unknown_status_with_the_correct_password_is_refused(): void
    {
        $this->makeUser(['email' => 'unknown-status@example.com', 'status' => 'deleted']);

        $this->signIn('unknown-status@example.com')->assertForbidden();
        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_input_validation(): void
    {
        $this->api('POST', '/api/v1/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email', ['Enter your email address.'])
            ->assertJsonPath('errors.password', ['Enter your password.']);

        $this->signIn('ana@example.com', str_repeat('a', 1025))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->api('POST', '/api/v1/auth/login', ['email' => 'ana@example.com', 'password' => 'x', 'remember' => 'yes'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('remember');
    }

    public function test_an_existing_password_that_violates_the_registration_policy_still_signs_in(): void
    {
        $user = User::factory()->withProfile()->create(['email' => 'legacy@example.com', 'password' => Hash::make('short')]);

        $this->signIn('legacy@example.com', 'short')->assertOk()->assertJsonPath('data.id', $user->id);
    }

    public function test_a_signed_in_user_gets_409(): void
    {
        $this->makeUser(['email' => 'ana.reyes@example.com']);
        $this->signIn('ana.reyes@example.com')->assertOk();

        $this->signIn('ana.reyes@example.com')
            ->assertConflict()
            ->assertExactJson(['message' => "You're already signed in."]);
    }

    public function test_the_response_never_contains_secrets(): void
    {
        $user = $this->makeUser(['email' => 'ana.reyes@example.com']);

        $response = $this->signIn('ana.reyes@example.com', self::PASSWORD, true);
        $user->refresh();

        $response->assertOk();
        $this->assertNotNull($user->remember_token);
        $body = $response->getContent();
        foreach ([self::PASSWORD, $user->password, (string) $user->remember_token, 'remember', 'password', 'token', 'session'] as $secret) {
            $this->assertStringNotContainsString($secret, $body);
        }
        foreach ($this->jar as $cookie) {
            $this->assertStringNotContainsString($cookie, $body);
        }
    }
}
