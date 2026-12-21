<?php

namespace Tests\Feature\EmailVerification;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The email_verifications table (T003; data-model §2, §7): columns, nullability, indexes, the unique token hash and
 * cascade delete. SQLite in memory; the MySQL behaviour of the unique index is covered in tests/MySql (T020).
 */
class EmailVerificationSchemaTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array<string, mixed>>
     */
    private function columns(): array
    {
        return collect(Schema::getColumns('email_verifications'))->keyBy('name')->all();
    }

    public function test_the_table_has_exactly_the_data_model_columns(): void
    {
        $this->assertEqualsCanonicalizing(
            ['id', 'user_id', 'email_hash', 'token_hash', 'status', 'requested_at', 'expires_at', 'sent_at', 'consumed_at'],
            array_keys($this->columns()),
        );
    }

    public function test_nullability_and_defaults(): void
    {
        $columns = $this->columns();

        foreach (['user_id', 'email_hash', 'status', 'requested_at', 'expires_at'] as $required) {
            $this->assertFalse($columns[$required]['nullable'], "{$required} is NOT NULL");
        }
        foreach (['token_hash', 'sent_at', 'consumed_at'] as $optional) {
            $this->assertTrue($columns[$optional]['nullable'], "{$optional} is nullable");
        }
        $this->assertStringContainsString('pending', (string) $columns['status']['default']);
    }

    public function test_the_indexes(): void
    {
        $indexes = collect(Schema::getIndexes('email_verifications'))
            ->map(fn (array $i) => ['columns' => $i['columns'], 'unique' => $i['unique']])
            ->all();

        $this->assertContains(['columns' => ['token_hash'], 'unique' => true], $indexes);
        $this->assertContains(['columns' => ['user_id', 'requested_at'], 'unique' => false], $indexes);
        $this->assertContains(['columns' => ['user_id', 'status', 'id'], 'unique' => false], $indexes);
        $this->assertContains(['columns' => ['consumed_at', 'requested_at'], 'unique' => false], $indexes);
    }

    public function test_user_id_references_users_with_cascade_delete(): void
    {
        $foreign = collect(Schema::getForeignKeys('email_verifications'))->sole();

        $this->assertSame(['user_id'], $foreign['columns']);
        $this->assertSame('users', $foreign['foreign_table']);
        $this->assertSame(['id'], $foreign['foreign_columns']);
        $this->assertSame('cascade', strtolower((string) $foreign['on_delete']));
    }

    public function test_the_token_hash_is_unique_but_allows_many_nulls(): void
    {
        $user = User::factory()->create();
        $row = fn (?string $hash) => [
            'user_id' => $user->id, 'email_hash' => str_repeat('e', 64), 'token_hash' => $hash, 'status' => 'failed',
            'requested_at' => now(), 'expires_at' => now()->addHour(),
        ];

        DB::table('email_verifications')->insert($row(null));
        DB::table('email_verifications')->insert($row(null));
        DB::table('email_verifications')->insert($row(str_repeat('a', 64)));
        $this->assertSame(3, DB::table('email_verifications')->count());

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('email_verifications')->insert($row(str_repeat('a', 64)));
    }

    public function test_deleting_the_account_deletes_its_rows(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        foreach ([$user, $other] as $owner) {
            DB::table('email_verifications')->insert([
                'user_id' => $owner->id, 'email_hash' => str_repeat('e', 64), 'status' => 'pending',
                'requested_at' => now(), 'expires_at' => now()->addHour(),
            ]);
        }

        $user->delete();

        $this->assertSame(0, DB::table('email_verifications')->where('user_id', $user->id)->count());
        $this->assertSame(1, DB::table('email_verifications')->where('user_id', $other->id)->count());
    }

    public function test_the_users_table_is_unchanged(): void
    {
        $this->assertFalse(Schema::hasColumn('users', 'email_verification_token'));
        $this->assertTrue(Schema::hasColumn('users', 'email_verified_at'));
    }
}
