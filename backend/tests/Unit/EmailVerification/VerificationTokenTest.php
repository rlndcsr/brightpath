<?php

namespace Tests\Unit\EmailVerification;

use App\EmailVerification\VerificationToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The verification secret (T002; research R2; FR-004, FR-008): 32 random bytes, base64url without padding, stored only
 * as a SHA-256 hash. Assertions compare booleans or lengths so a failure never prints a generated token.
 */
class VerificationTokenTest extends TestCase
{
    public function test_a_token_is_43_base64url_characters_without_padding(): void
    {
        for ($i = 0; $i < 50; $i++) {
            $token = VerificationToken::generate();

            $this->assertSame(43, strlen($token));
            $this->assertTrue(preg_match('/\A[A-Za-z0-9_-]{43}\z/', $token) === 1, 'Token alphabet is base64url only.');
            $this->assertFalse(str_contains($token, '='), 'No padding.');
            $this->assertTrue(VerificationToken::isWellFormed($token), 'A generated token passes the format check.');
        }
    }

    public function test_a_token_encodes_32_bytes(): void
    {
        $token = VerificationToken::generate();
        $bytes = base64_decode(strtr($token, '-_', '+/').'=', true);

        $this->assertIsString($bytes);
        $this->assertSame(32, strlen($bytes));
    }

    public function test_two_generations_differ(): void
    {
        $tokens = [];
        for ($i = 0; $i < 100; $i++) {
            $tokens[] = VerificationToken::generate();
        }

        $this->assertCount(100, array_unique($tokens), 'Every generated token is distinct.');
    }

    public function test_the_hash_is_sha256_hex(): void
    {
        $token = str_repeat('a', 43);

        $this->assertSame(hash('sha256', $token), VerificationToken::hash($token));
        $this->assertSame(64, strlen(VerificationToken::hash($token)));
        $this->assertTrue(preg_match('/\A[0-9a-f]{64}\z/', VerificationToken::hash($token)) === 1);
    }

    public function test_the_hash_never_equals_the_token(): void
    {
        $token = VerificationToken::generate();

        $this->assertFalse(VerificationToken::hash($token) === $token);
        $this->assertFalse(str_contains(VerificationToken::hash($token), $token));
    }

    public function test_the_email_hash_is_sha256_of_the_stored_address(): void
    {
        $this->assertSame(hash('sha256', 'ana@example.test'), VerificationToken::emailHash('ana@example.test'));
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function malformed(): array
    {
        return [
            'empty' => [''],
            '42 characters' => [str_repeat('A', 42)],
            '44 characters' => [str_repeat('A', 44)],
            'padding' => [str_repeat('A', 42).'='],
            'plus' => [str_repeat('A', 42).'+'],
            'slash' => [str_repeat('A', 42).'/'],
            'space' => [str_repeat('A', 42).' '],
            'trailing newline' => [str_repeat('A', 43)."\n"],
            'non-ascii' => [str_repeat('A', 42).'é'],
            'null byte' => [str_repeat('A', 42)."\0"],
            'null' => [null],
            'integer' => [123],
            'array' => [[str_repeat('A', 43)]],
        ];
    }

    #[DataProvider('malformed')]
    public function test_the_format_check_rejects_every_other_length_and_alphabet(mixed $value): void
    {
        $this->assertFalse(VerificationToken::isWellFormed($value));
    }

    public function test_the_format_check_accepts_the_full_alphabet(): void
    {
        $this->assertTrue(VerificationToken::isWellFormed('ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijk0189-_'));
    }
}
