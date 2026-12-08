<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\TestCase;

/**
 * US5 (TR-011; FR-067, SC-014): failure limit per (email, IP), attempt limit per IP, no permanent lockout.
 */
class LoginRateLimitTest extends TestCase
{
    use InteractsWithAuthApi, RefreshDatabase;

    private function failSignIn(string $email = 'ana.reyes@example.com')
    {
        $this->jar = [];

        return $this->signIn($email, 'Wrong-Fictional-Pass-1');
    }

    public function test_five_failures_then_the_sixth_attempt_is_limited_even_with_the_right_password(): void
    {
        $this->makeUser(['email' => 'ana.reyes@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->failSignIn()->assertUnauthorized();
        }

        $this->jar = [];
        $response = $this->signIn('ana.reyes@example.com');

        $response->assertTooManyRequests()->assertHeader('Retry-After');
        $this->assertMatchesRegularExpression('/^Too many sign-in attempts\. Try again in \d+ seconds\.$/', $response->json('message'));
        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_the_failure_limit_is_per_email(): void
    {
        $this->makeUser(['email' => 'ana.reyes@example.com']);
        $this->makeUser(['email' => 'ben.lim@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->failSignIn()->assertUnauthorized();
        }

        $this->jar = [];
        $this->signIn('ben.lim@example.com')->assertOk();
    }

    public function test_the_thirty_first_attempt_from_one_ip_is_limited(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            $this->failSignIn("person{$i}@example.com")->assertUnauthorized();
        }

        $response = $this->failSignIn('person31@example.com');
        $response->assertTooManyRequests()->assertHeader('Retry-After');
        $this->assertMatchesRegularExpression('/^Too many sign-in attempts\. Try again in \d+ seconds\.$/', $response->json('message'));
    }

    public function test_success_clears_the_failure_counter(): void
    {
        $this->makeUser(['email' => 'ana.reyes@example.com']);

        for ($i = 0; $i < 4; $i++) {
            $this->failSignIn()->assertUnauthorized();
        }

        $this->jar = [];
        $this->signIn('ana.reyes@example.com')->assertOk();
        $this->api('POST', '/api/v1/auth/logout')->assertOk();

        for ($i = 0; $i < 5; $i++) {
            $this->failSignIn()->assertUnauthorized();
        }
    }

    public function test_the_limit_expires_and_there_is_no_permanent_lockout(): void
    {
        $this->makeUser(['email' => 'ana.reyes@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->failSignIn()->assertUnauthorized();
        }
        $this->jar = [];
        $this->signIn('ana.reyes@example.com')->assertTooManyRequests();

        $this->travel(61)->seconds();

        $this->jar = [];
        $this->signIn('ana.reyes@example.com')->assertOk();
    }
}
