<?php

namespace Tests\Feature\Profile;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\TestCase;

/**
 * Increment 3 (TR-021; FR-082 to FR-089; contracts/profile-api.md): the session user's own private profile.
 * Fictional accounts only.
 */
class ProfileTest extends TestCase
{
    use InteractsWithAuthApi, RefreshDatabase;

    private const URI = '/api/v1/profile';

    private function signedInUser(string $email = 'ana.reyes@example.com'): User
    {
        $user = $this->makeUser(['email' => $email]);
        $user->profile->update(['first_name' => 'Ana', 'last_name' => 'Reyes']);
        $this->signIn($email)->assertOk();

        return $user->fresh();
    }

    private function profileRow(User $user): array
    {
        return (array) DB::table('user_profiles')->where('user_id', $user->id)->first();
    }

    // ---- Retrieval (US9) -------------------------------------------------------------------------------

    public function test_an_authenticated_user_gets_exactly_their_own_profile(): void
    {
        $user = $this->signedInUser();

        $response = $this->api('GET', self::URI);

        $response->assertOk()->assertExactJson([
            'data' => [
                'profile' => [
                    'first_name' => 'Ana',
                    'middle_name' => null,
                    'last_name' => 'Reyes',
                    'suffix' => null,
                    'display_name' => null,
                    'bio' => null,
                    'mobile_number' => null,
                ],
                'account' => [
                    'email' => 'ana.reyes@example.com',
                    'email_verified_at' => null,
                    'status' => 'active',
                    'created_at' => $user->created_at->toIso8601String(),
                ],
            ],
        ]);
    }

    public function test_the_response_is_private_and_contains_no_credentials_or_identifiers(): void
    {
        $this->signedInUser();

        $response = $this->api('GET', self::URI)->assertOk();

        foreach (['password', 'remember_token', 'remember_expires_at', 'updated_at', 'user_id', '"id"', 'token', 'session'] as $key) {
            $this->assertStringNotContainsString($key, $response->getContent(), $key);
        }
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
    }

    public function test_a_guest_gets_401_without_profile_data(): void
    {
        $this->api('GET', self::URI)->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
        $this->api('PATCH', self::URI, ['first_name' => 'Intruder'])->assertUnauthorized();
    }

    public function test_bearer_tokens_never_authenticate(): void
    {
        $this->makeUser(['email' => 'ana.reyes@example.com']);

        $this->api('GET', self::URI, [], ['Authorization' => 'Bearer 1|fictional-token-value'])->assertUnauthorized();
    }

    public function test_a_suspended_account_is_refused_and_its_session_ended(): void
    {
        $user = $this->signedInUser();
        DB::table('users')->where('id', $user->id)->update(['status' => 'suspended']);

        $this->api('GET', self::URI)->assertForbidden()->assertExactJson(['message' => "This account can't be used right now."]);
        $this->api('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_a_suspended_account_cannot_update_its_profile(): void
    {
        $user = $this->signedInUser();
        DB::table('users')->where('id', $user->id)->update(['status' => 'suspended']);

        $this->api('PATCH', self::URI, ['first_name' => 'Changed'])->assertForbidden();
        $this->assertSame('Ana', $this->profileRow($user)['first_name']);
    }

    public function test_a_user_id_parameter_never_selects_another_profile(): void
    {
        $ben = $this->makeUser(['email' => 'ben.lim@example.com']);
        $this->signedInUser();

        $this->api('GET', self::URI.'?user_id='.$ben->id)
            ->assertOk()
            ->assertJsonPath('data.account.email', 'ana.reyes@example.com');
    }

    public function test_the_121st_read_in_a_minute_is_limited(): void
    {
        $this->signedInUser();

        for ($i = 0; $i < 120; $i++) {
            $this->api('GET', self::URI)->assertOk();
        }

        $this->api('GET', self::URI)->assertTooManyRequests()->assertHeader('Retry-After');
    }

    // ---- Update (US10) ---------------------------------------------------------------------------------

    public function test_a_full_update_is_persisted_and_returned(): void
    {
        $user = $this->signedInUser();

        $response = $this->api('PATCH', self::URI, [
            'first_name' => '  María José ',
            'middle_name' => 'Santos',
            'last_name' => "O'Brien-Dela Cruz",
            'suffix' => 'Jr.',
            'display_name' => 'Majo',
            'bio' => "Learning guitar.\r\nAlso calculus.",
            'mobile_number' => '0917 123 4567',
        ]);

        $response->assertOk()
            ->assertJsonPath('message', 'Profile updated.')
            ->assertJsonPath('data.profile.first_name', 'María José')
            ->assertJsonPath('data.profile.mobile_number', '+639171234567')
            ->assertJsonPath('data.account.email', 'ana.reyes@example.com');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $row = $this->profileRow($user);
        $this->assertSame('María José', $row['first_name']);
        $this->assertSame('Santos', $row['middle_name']);
        $this->assertSame("O'Brien-Dela Cruz", $row['last_name']);
        $this->assertSame('Jr.', $row['suffix']);
        $this->assertSame('Majo', $row['display_name']);
        $this->assertSame("Learning guitar.\nAlso calculus.", $row['bio']);
        $this->assertSame('+639171234567', $row['mobile_number']);

        // Visible through the existing account endpoint as well (BR-19).
        $this->api('GET', '/api/v1/auth/me')->assertJsonPath('data.profile.first_name', 'María José');
    }

    public function test_a_partial_update_keeps_the_other_fields(): void
    {
        $user = $this->signedInUser();
        $this->api('PATCH', self::URI, ['display_name' => 'Ana R.', 'bio' => 'Hello'])->assertOk();

        $this->api('PATCH', self::URI, ['bio' => 'Updated'])->assertOk();

        $row = $this->profileRow($user);
        $this->assertSame('Ana', $row['first_name']);
        $this->assertSame('Ana R.', $row['display_name']);
        $this->assertSame('Updated', $row['bio']);
    }

    public function test_unicode_names_are_accepted_unchanged(): void
    {
        $user = $this->signedInUser();

        foreach ([['Ñoño', 'Nguyễn'], ['李', 'Dela Cruz'], ['Zoë-Anne', "D'Souza"], ['José María', 'Ibáñez']] as [$first, $last]) {
            $this->api('PATCH', self::URI, ['first_name' => $first, 'last_name' => $last])->assertOk();
            $row = $this->profileRow($user);
            $this->assertSame($first, $row['first_name']);
            $this->assertSame($last, $row['last_name']);
        }
    }

    public function test_first_and_last_name_stay_required(): void
    {
        $user = $this->signedInUser();

        $this->api('PATCH', self::URI, ['first_name' => '   ', 'last_name' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'first_name' => 'Enter your first name.',
                'last_name' => 'Enter your last name.',
            ]);

        $row = $this->profileRow($user);
        $this->assertSame('Ana', $row['first_name']);
        $this->assertSame('Reyes', $row['last_name']);
    }

    public function test_length_limits_are_enforced_at_the_boundary(): void
    {
        $this->signedInUser();

        $this->api('PATCH', self::URI, [
            'first_name' => str_repeat('á', 100),
            'middle_name' => str_repeat('é', 100),
            'last_name' => str_repeat('í', 100),
            'suffix' => str_repeat('o', 20),
            'display_name' => str_repeat('ú', 100),
            'bio' => str_repeat('ñ', 500),
        ])->assertOk();

        $this->api('PATCH', self::URI, [
            'first_name' => str_repeat('á', 101),
            'middle_name' => str_repeat('é', 101),
            'last_name' => str_repeat('í', 101),
            'suffix' => str_repeat('o', 21),
            'display_name' => str_repeat('ú', 101),
            'bio' => str_repeat('ñ', 501),
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'first_name' => 'Keep your first name to 100 characters or fewer.',
            'middle_name' => 'Keep your middle name to 100 characters or fewer.',
            'last_name' => 'Keep your last name to 100 characters or fewer.',
            'suffix' => 'Keep your suffix to 20 characters or fewer.',
            'display_name' => 'Keep your display name to 100 characters or fewer.',
            'bio' => 'Keep your bio to 500 characters or fewer.',
        ]);
    }

    public function test_unsupported_characters_are_rejected(): void
    {
        $user = $this->signedInUser();

        $this->api('PATCH', self::URI, [
            'first_name' => "Ana\u{202E}",
            'middle_name' => "Line\nBreak",
            'display_name' => "Tab\x07",
            'bio' => "Fine\nbut\u{2066}not this",
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'first_name' => 'Remove unsupported characters from your first name.',
            'middle_name' => 'Remove unsupported characters from your middle name.',
            'display_name' => 'Remove unsupported characters from your display name.',
            'bio' => 'Remove unsupported characters from your bio.',
        ]);

        $this->assertSame('Ana', $this->profileRow($user)['first_name']);
    }

    public function test_non_string_values_are_rejected(): void
    {
        $this->signedInUser();

        $this->api('PATCH', self::URI, ['first_name' => ['Ana'], 'bio' => 42, 'mobile_number' => 9171234567])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['first_name', 'bio', 'mobile_number']);
    }

    public function test_optional_fields_can_be_cleared_to_null(): void
    {
        $user = $this->signedInUser();
        $this->api('PATCH', self::URI, [
            'middle_name' => 'Santos', 'suffix' => 'III', 'display_name' => 'Ana R.', 'bio' => 'Hi', 'mobile_number' => '+639171234567',
        ])->assertOk();

        $this->api('PATCH', self::URI, [
            'middle_name' => null, 'suffix' => '', 'display_name' => '   ', 'bio' => "  \n ", 'mobile_number' => '',
        ])->assertOk()->assertJsonPath('data.profile.middle_name', null);

        $row = $this->profileRow($user);
        foreach (['middle_name', 'suffix', 'display_name', 'bio', 'mobile_number'] as $field) {
            $this->assertNull($row[$field], $field);
        }
        $this->assertSame('Ana', $row['first_name']);
    }

    public function test_philippine_mobile_numbers_are_normalized(): void
    {
        $user = $this->signedInUser();

        foreach (['09171234567', '0917-123-4567', '(0917) 123.4567', '639171234567', '+63 917 123 4567'] as $input) {
            $this->api('PATCH', self::URI, ['mobile_number' => $input])->assertOk()->assertJsonPath('data.profile.mobile_number', '+639171234567');
        }
        $this->assertSame('+639171234567', $this->profileRow($user)['mobile_number']);
    }

    public function test_invalid_mobile_numbers_are_rejected(): void
    {
        $user = $this->signedInUser();

        foreach (['12345', '0281234567', '0917123456', '091712345678', '+6591234567', 'O917 123 4567', str_repeat('9', 30)] as $input) {
            $this->api('PATCH', self::URI, ['mobile_number' => $input])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['mobile_number' => 'Enter a Philippine mobile number, like 0917 123 4567.']);
        }
        $this->assertNull($this->profileRow($user)['mobile_number']);
    }

    public function test_mobile_numbers_are_not_unique_and_never_verified(): void
    {
        $ben = $this->makeUser(['email' => 'ben.lim@example.com']);
        $ben->profile->update(['mobile_number' => '+639171234567']);
        $this->signedInUser();

        $this->api('PATCH', self::URI, ['mobile_number' => '09171234567'])
            ->assertOk()
            ->assertJsonPath('data.account.email_verified_at', null);
    }

    public function test_protected_and_unknown_fields_are_rejected_and_nothing_is_saved(): void
    {
        $user = $this->signedInUser();
        $ben = $this->makeUser(['email' => 'ben.lim@example.com']);

        $protected = [
            'email' => 'attacker@example.com',
            'password' => 'Another-Fictional-Pass-1',
            'status' => 'active',
            'email_verified_at' => now()->toIso8601String(),
            'user_id' => $ben->id,
            'id' => $ben->id,
            'created_at' => '2020-01-01T00:00:00Z',
            'role' => 'admin',
        ];

        foreach ($protected as $key => $value) {
            $this->api('PATCH', self::URI, ['first_name' => 'Changed', $key => $value])
                ->assertUnprocessable()
                ->assertJsonValidationErrors([$key => "This field can't be changed here."]);
        }

        $this->assertSame('Ana', $this->profileRow($user)['first_name']);
        $fresh = $user->fresh();
        $this->assertSame('ana.reyes@example.com', $fresh->email);
        $this->assertNull($fresh->email_verified_at);
        $this->assertSame($ben->profile->first_name, $this->profileRow($ben)['first_name']);
    }

    public function test_an_update_only_ever_changes_the_session_users_profile(): void
    {
        $ben = $this->makeUser(['email' => 'ben.lim@example.com']);
        $benName = $ben->profile->first_name;
        $ana = $this->signedInUser();

        $this->api('PATCH', self::URI.'?user_id='.$ben->id, ['first_name' => 'Changed'])->assertOk();

        $this->assertSame('Changed', $this->profileRow($ana)['first_name']);
        $this->assertSame($benName, $this->profileRow($ben)['first_name']);
    }

    public function test_the_21st_update_in_a_minute_is_limited(): void
    {
        $this->signedInUser();

        for ($i = 0; $i < 20; $i++) {
            $this->api('PATCH', self::URI, ['bio' => "Update {$i}"])->assertOk();
        }

        $this->api('PATCH', self::URI, ['bio' => 'One too many'])->assertTooManyRequests()->assertHeader('Retry-After');
    }
}
