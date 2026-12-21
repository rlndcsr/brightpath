<?php

namespace Tests\Feature\EmailVerification;

use App\Enums\EmailVerificationStatus;
use App\Models\EmailVerification;
use App\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The EmailVerification model (T004; data-model §2): no mass assignment, enum and datetime casts, hidden hashes,
 * ownership relations.
 */
class EmailVerificationModelTest extends TestCase
{
    use RefreshDatabase;

    private function storedRow(User $user, array $overrides = []): EmailVerification
    {
        $id = DB::table('email_verifications')->insertGetId(array_merge([
            'user_id' => $user->id, 'email_hash' => str_repeat('e', 64), 'token_hash' => str_repeat('t', 64),
            'status' => 'sent', 'requested_at' => now(), 'expires_at' => now()->addHour(), 'sent_at' => now(),
        ], $overrides));

        return EmailVerification::query()->findOrFail($id);
    }

    public function test_no_attribute_is_mass_assignable(): void
    {
        $this->assertTrue((new EmailVerification)->totallyGuarded());

        $this->expectException(MassAssignmentException::class);
        new EmailVerification([
            'user_id' => 1, 'email_hash' => 'x', 'token_hash' => 'y', 'status' => 'sent', 'consumed_at' => now(),
        ]);
    }

    public function test_casts(): void
    {
        $row = $this->storedRow(User::factory()->create());

        $this->assertSame(EmailVerificationStatus::Sent, $row->status);
        $this->assertInstanceOf(Carbon::class, $row->requested_at);
        $this->assertInstanceOf(Carbon::class, $row->expires_at);
        $this->assertInstanceOf(Carbon::class, $row->sent_at);
        $this->assertNull($row->consumed_at);
    }

    public function test_an_unknown_stored_status_fails_closed(): void
    {
        $row = $this->storedRow(User::factory()->create(), ['status' => 'consumed']);

        $this->assertNull($row->status);
    }

    public function test_hashes_are_never_serialized(): void
    {
        $array = $this->storedRow(User::factory()->create())->toArray();

        $this->assertArrayNotHasKey('token_hash', $array);
        $this->assertArrayNotHasKey('email_hash', $array);
    }

    public function test_the_row_belongs_to_its_account_and_the_account_lists_its_rows(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $row = $this->storedRow($user);
        $this->storedRow($other, ['token_hash' => str_repeat('u', 64)]);

        $this->assertTrue($row->user->is($user));
        $this->assertSame([$row->id], $user->emailVerifications()->pluck('id')->all());
    }

    public function test_the_model_has_no_timestamps_columns(): void
    {
        $this->assertFalse((new EmailVerification)->usesTimestamps());
    }
}
