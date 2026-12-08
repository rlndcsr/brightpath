<?php

namespace Tests\Feature\Auth;

use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * TR-010, FR-050: passwords are hashed with Argon2id only, and long passwords are never truncated.
 * Regression guard: the configuration (T045) exists before this test was written.
 */
class PasswordHashingTest extends TestCase
{
    public function test_the_hash_driver_is_argon2id(): void
    {
        $this->assertSame('argon2id', config('hashing.driver'));
        $this->assertSame(1, config('hashing.argon.threads'));
        $this->assertTrue((bool) config('hashing.argon.verify'));
    }

    public function test_hashes_use_the_argon2id_algorithm(): void
    {
        $hash = Hash::make('fictional passphrase for hashing');

        $this->assertSame('argon2id', Hash::info($hash)['algoName']);
        $this->assertStringStartsWith('$argon2id$', $hash);
        $this->assertTrue(Hash::check('fictional passphrase for hashing', $hash));
        $this->assertFalse(Hash::check('fictional passphrase for hashinG', $hash));
    }

    public function test_long_passwords_differing_after_byte_72_do_not_cross_verify(): void
    {
        $common = str_repeat('a', 100);
        $first = $common.str_repeat('X', 28);
        $second = $common.str_repeat('Y', 28);

        $this->assertSame(128, mb_strlen($first));

        $hash = Hash::make($first);

        $this->assertTrue(Hash::check($first, $hash));
        $this->assertFalse(Hash::check($second, $hash));
    }

    public function test_multibyte_passwords_are_not_truncated(): void
    {
        $first = str_repeat('ñ', 127).'a';
        $second = str_repeat('ñ', 127).'b';

        $this->assertSame(128, mb_strlen($first));
        $this->assertGreaterThan(72, strlen($first));

        $hash = Hash::make($first);

        $this->assertTrue(Hash::check($first, $hash));
        $this->assertFalse(Hash::check($second, $hash));
    }
}
