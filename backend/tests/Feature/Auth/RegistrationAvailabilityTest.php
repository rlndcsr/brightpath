<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\TestCase;

/**
 * US4 (TR-010; FR-052, FR-064, FR-067): registration exists only locally with the flag on, is rate
 * limited, and is refused to signed-in users.
 */
class RegistrationAvailabilityTest extends TestCase
{
    use InteractsWithAuthApi, RefreshDatabase;

    public function test_the_flag_is_off_by_default(): void
    {
        $this->assertFalse(config('brightpath.dev_registration'));
        $this->app['env'] = 'local';

        $this->api('POST', '/api/v1/auth/register', $this->validRegistration())
            ->assertForbidden()
            ->assertExactJson(['message' => 'Registration is not available.']);

        $this->assertSame(0, User::count());
    }

    public function test_other_environments_refuse_even_with_the_flag_on(): void
    {
        config(['brightpath.dev_registration' => true]);

        foreach (['production', 'testing', 'staging'] as $environment) {
            $this->app['env'] = $environment;

            $this->api('POST', '/api/v1/auth/register', $this->validRegistration())
                ->assertForbidden()
                ->assertExactJson(['message' => 'Registration is not available.']);
        }

        $this->assertSame(0, User::count());
    }

    public function test_availability_is_checked_before_validation(): void
    {
        $this->app['env'] = 'production';
        config(['brightpath.dev_registration' => true]);

        $this->api('POST', '/api/v1/auth/register', [])->assertForbidden();
    }

    public function test_local_with_the_flag_on_creates_the_account(): void
    {
        $this->enableRegistration();

        $this->api('POST', '/api/v1/auth/register', $this->validRegistration())->assertCreated();
        $this->assertSame(1, User::count());
    }

    public function test_the_sixth_registration_in_a_minute_from_one_ip_is_rate_limited(): void
    {
        $this->enableRegistration();

        for ($i = 1; $i <= 5; $i++) {
            $this->jar = [];
            $this->api('POST', '/api/v1/auth/register', $this->validRegistration(['email' => "limit{$i}@example.com"]))
                ->assertCreated();
        }

        $this->jar = [];
        $response = $this->api('POST', '/api/v1/auth/register', $this->validRegistration(['email' => 'limit6@example.com']));

        $response->assertTooManyRequests()->assertHeader('Retry-After');
        $this->assertSame(['message'], array_keys($response->json()));
        $this->assertSame(5, User::count());
    }

    public function test_a_signed_in_user_cannot_register(): void
    {
        $this->enableRegistration();
        $user = $this->makeUser();
        $this->signIn($user->email)->assertOk();

        $this->api('POST', '/api/v1/auth/register', $this->validRegistration(['email' => 'second@example.com']))
            ->assertConflict()
            ->assertExactJson(['message' => "You're already signed in."]);

        $this->assertSame(1, User::count());
    }
}
