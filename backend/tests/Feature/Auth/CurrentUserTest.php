<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\TestCase;

/**
 * US6 (TR-012; FR-063, FR-066, FR-067): the current account, and only the current account.
 */
class CurrentUserTest extends TestCase
{
    use InteractsWithAuthApi, RefreshDatabase;

    public function test_an_authenticated_user_gets_exactly_the_public_representation(): void
    {
        $user = $this->makeUser(['email' => 'ana.reyes@example.com']);
        $this->signIn('ana.reyes@example.com', self::PASSWORD, true)->assertOk();

        $response = $this->api('GET', '/api/v1/auth/me');

        $response->assertOk()->assertExactJson([
            'data' => [
                'id' => $user->id,
                'email' => 'ana.reyes@example.com',
                'email_verified_at' => null,
                'status' => 'active',
                'profile' => [
                    'first_name' => $user->profile->first_name,
                    'last_name' => $user->profile->last_name,
                ],
            ],
        ]);

        foreach (['password', 'remember_token', 'remember_expires_at', 'created_at', 'updated_at', 'token'] as $key) {
            $this->assertStringNotContainsString($key, $response->getContent());
        }
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
    }

    public function test_a_guest_gets_401_json(): void
    {
        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_each_session_sees_only_its_own_account(): void
    {
        $ana = $this->makeUser(['email' => 'ana.reyes@example.com']);
        $ben = $this->makeUser(['email' => 'ben.lim@example.com']);

        $this->signIn('ana.reyes@example.com')->assertOk();
        $anaJar = $this->jar;

        $this->jar = [];
        $this->signIn('ben.lim@example.com')->assertOk();
        $benJar = $this->jar;

        $this->jar = $anaJar;
        $this->api('GET', '/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $ana->id);
        $this->api('GET', '/api/v1/auth/me?id='.$ben->id)->assertOk()->assertJsonPath('data.id', $ana->id);

        $this->jar = $benJar;
        $this->api('GET', '/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $ben->id);
    }

    public function test_bearer_tokens_never_authenticate(): void
    {
        $this->makeUser(['email' => 'ana.reyes@example.com']);

        $this->api('GET', '/api/v1/auth/me', [], ['Authorization' => 'Bearer 1|fictional-token-value'])->assertUnauthorized();
    }

    public function test_the_121st_request_in_a_minute_is_limited(): void
    {
        $this->makeUser(['email' => 'ana.reyes@example.com']);
        $this->signIn('ana.reyes@example.com')->assertOk();

        for ($i = 0; $i < 120; $i++) {
            $this->api('GET', '/api/v1/auth/me')->assertOk();
        }

        $this->api('GET', '/api/v1/auth/me')->assertTooManyRequests()->assertHeader('Retry-After');
    }
}
