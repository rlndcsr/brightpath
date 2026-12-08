<?php

namespace Tests\Feature\Profile;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\TestCase;

/**
 * FR-084: CSRF protection stays enabled on PATCH /api/v1/profile. Runs as "local" (like CsrfProtectionTest),
 * because the framework skips CSRF verification while the environment is "testing".
 */
class ProfileCsrfTest extends TestCase
{
    use InteractsWithAuthApi, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'local';
    }

    public function test_a_profile_update_without_a_token_is_refused_and_nothing_is_saved(): void
    {
        $user = $this->makeUser(['email' => 'ana.reyes@example.com']);
        $before = $user->profile->first_name;
        $this->signIn('ana.reyes@example.com')->assertOk();

        $response = $this->api('PATCH', '/api/v1/profile', ['first_name' => 'Changed'], [], false);

        $response->assertStatus(419)->assertExactJson(['message' => 'Your session expired. Please try again.']);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame($before, DB::table('user_profiles')->where('user_id', $user->id)->value('first_name'));
    }

    public function test_a_wrong_token_is_refused(): void
    {
        $this->makeUser(['email' => 'ana.reyes@example.com']);
        $this->signIn('ana.reyes@example.com')->assertOk();

        $this->api('PATCH', '/api/v1/profile', ['first_name' => 'Changed'], ['X-CSRF-TOKEN' => 'not-the-session-token'])
            ->assertStatus(419);
    }

    public function test_the_token_from_the_csrf_cookie_is_accepted(): void
    {
        $this->makeUser(['email' => 'ana.reyes@example.com']);
        $this->signIn('ana.reyes@example.com')->assertOk();

        $this->api('PATCH', '/api/v1/profile', ['first_name' => 'Changed'])
            ->assertOk()
            ->assertJsonPath('data.profile.first_name', 'Changed');
    }
}
