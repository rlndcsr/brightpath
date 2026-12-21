<?php

namespace Tests\Feature\EmailVerification;

use App\Models\EmailVerification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Retention (T005; PD-C, research R17, data-model §6): only unconsumed rows requested more than 7 days ago are pruned.
 * Never a consumed row (current evidence), a row inside the 60 s or 3600 s limit windows, or an unexpired sent row.
 * Production scheduling of model:prune is release prerequisite PR-P1 (not implemented here).
 */
class EmailVerificationPruningTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    private function row(User $user, string $status, \DateTimeInterface $requestedAt, ?\DateTimeInterface $consumedAt = null): int
    {
        $this->sequence++;

        return DB::table('email_verifications')->insertGetId([
            'user_id' => $user->id,
            'email_hash' => str_repeat('e', 64),
            'token_hash' => $consumedAt === null && $status === 'sent' ? str_pad((string) $this->sequence, 64, 'a') : null,
            'status' => $status,
            'requested_at' => $requestedAt,
            'expires_at' => (clone $requestedAt)->modify('+60 minutes'),
            'sent_at' => $status === 'sent' ? $requestedAt : null,
            'consumed_at' => $consumedAt,
        ]);
    }

    private function prune(): void
    {
        $this->artisan('model:prune', ['--model' => [EmailVerification::class]])->assertSuccessful();
    }

    public function test_prunes_only_old_unconsumed_rows(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();
        $now = now()->toImmutable();

        $prunable = [
            $this->row($user, 'sent', $now->subDays(8)),
            $this->row($user, 'failed', $now->subDays(30)),
            $this->row($user, 'pending', $now->subDays(7)->subSecond()),
        ];
        $kept = [
            'consumed, very old' => $this->row($user, 'sent', $now->subDays(90), $now->subDays(90)),
            'exactly 7 days' => $this->row($user, 'failed', $now->subDays(7)),
            'six days' => $this->row($user, 'pending', $now->subDays(6)),
            'inside the hour window' => $this->row($user, 'failed', $now->subMinutes(59)),
            'inside the cooldown' => $this->row($user, 'pending', $now->subSeconds(30)),
            'unexpired sent link' => $this->row($user, 'sent', $now->subMinutes(10)),
        ];

        $this->prune();

        foreach ($prunable as $id) {
            $this->assertFalse(DB::table('email_verifications')->where('id', $id)->exists(), "row {$id} pruned");
        }
        foreach ($kept as $label => $id) {
            $this->assertTrue(DB::table('email_verifications')->where('id', $id)->exists(), "{$label} kept");
        }
    }

    public function test_pruning_never_touches_users_or_other_accounts_recent_rows(): void
    {
        $this->freezeSecond();
        $verified = User::factory()->create(['email_verified_at' => now()->subDays(40)]);
        $other = User::factory()->create();
        $evidence = $this->row($verified, 'sent', now()->subDays(40), now()->subDays(40));
        $recent = $this->row($other, 'sent', now()->subMinutes(5));
        $before = DB::table('users')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

        $this->prune();

        $this->assertTrue(DB::table('email_verifications')->where('id', $evidence)->exists());
        $this->assertTrue(DB::table('email_verifications')->where('id', $recent)->exists());
        $this->assertSame($before, DB::table('users')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all());
    }
}
