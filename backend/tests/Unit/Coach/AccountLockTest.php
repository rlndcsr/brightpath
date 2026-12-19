<?php

namespace Tests\Unit\Coach;

use App\Coach\CoachException;
use App\Coach\Support\AccountLock;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * AccountLock: the account row is always the first lock, taken inside a transaction, and the returned row is read
 * fresh (research R4, M-2). SQLite ignores FOR UPDATE, so this proves the logic only; blocking behaviour is proven
 * by the independent-process MySQL harness, never here.
 *
 * DatabaseMigrations (in-memory SQLite, as phpunit.xml forces) instead of RefreshDatabase: the latter wraps each
 * test in a transaction, which would hide the outside-a-transaction guard.
 */
class AccountLockTest extends TestCase
{
    use DatabaseMigrations, InteractsWithCoach;

    public function test_it_refuses_to_lock_outside_a_transaction(): void
    {
        $user = $this->makeCoachAccount();

        $this->expectException(LogicException::class);
        AccountLock::forUpdate($user);
    }

    public function test_it_returns_a_fresh_instance_of_the_account_row(): void
    {
        $user = $this->makeCoachAccount();
        User::query()->whereKey($user->id)->update(['email' => 'coach-changed@example.com', 'status' => 'suspended']);

        $locked = DB::transaction(fn () => AccountLock::forUpdate($user));

        $this->assertNotSame($user, $locked);
        $this->assertSame($user->id, $locked->id);
        $this->assertSame('coach-changed@example.com', $locked->email);
        $this->assertFalse($locked->isActive());
        $this->assertSame('active', $user->status, 'The given instance is never refreshed in place.');
    }

    public function test_it_accepts_an_id(): void
    {
        $user = $this->makeCoachAccount();

        $locked = DB::transaction(fn () => AccountLock::forUpdate($user->id));

        $this->assertSame($user->id, $locked->id);
    }

    public function test_the_account_row_is_the_first_query_and_targets_users(): void
    {
        $user = $this->makeCoachAccount();
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        DB::transaction(fn () => AccountLock::forUpdate($user));

        $this->assertNotEmpty($queries);
        $this->assertMatchesRegularExpression('/^select .* from "users" where "users"\."id" = \?/i', $queries[0]);
    }

    public function test_a_missing_account_is_refused_with_the_account_message(): void
    {
        $user = $this->makeCoachAccount();
        $id = $user->id;
        $user->profile()->delete();
        $user->delete();

        try {
            DB::transaction(fn () => AccountLock::forUpdate($id));
            $this->fail('A missing account must be refused.');
        } catch (CoachException $e) {
            $this->assertSame(403, $e->getStatusCode());
            $this->assertSame("This account can't be used right now.", $e->getMessage());
        }
    }
}
