<?php

namespace Tests\Unit;

use App\Rules\NotCommonPassword;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * R13, FR-049: the bundled common-password list rejects listed entries in any letter case.
 */
class NotCommonPasswordTest extends TestCase
{
    private function passes(string $password): bool
    {
        return Validator::make(['password' => $password], ['password' => [new NotCommonPassword]])->passes();
    }

    public function test_a_listed_entry_is_rejected_in_any_letter_case(): void
    {
        $this->assertFalse($this->passes('password1234'));
        $this->assertFalse($this->passes('PASSWORD1234'));
        $this->assertFalse($this->passes('PassWord1234'));

        $messages = Validator::make(['password' => 'password1234'], ['password' => [new NotCommonPassword]])->errors()->all();
        $this->assertSame([NotCommonPassword::MESSAGE], $messages);
    }

    public function test_an_unlisted_passphrase_passes(): void
    {
        $this->assertTrue($this->passes('mango tricycle lantern 47'));
        $this->assertTrue($this->passes('Fictional-Pass-2026!'));
    }

    public function test_the_list_is_loaded_once_and_contains_only_policy_length_entries(): void
    {
        NotCommonPassword::flush();
        $this->assertFalse(NotCommonPassword::isLoaded());

        $first = NotCommonPassword::entries();
        $this->assertTrue(NotCommonPassword::isLoaded());
        $this->assertSame($first, NotCommonPassword::entries());

        $this->assertGreaterThan(1000, count($first));
        $outOfRange = $notLowercase = 0;
        foreach (array_keys($first) as $entry) {
            $entry = (string) $entry;
            $length = mb_strlen($entry);
            $outOfRange += ($length < 12 || $length > 128) ? 1 : 0;
            $notLowercase += mb_strtolower($entry) === $entry ? 0 : 1;
        }
        $this->assertSame(0, $outOfRange, 'entries outside 12-128 code points');
        $this->assertSame(0, $notLowercase, 'entries not lowercase');
    }

    public function test_non_string_values_are_left_to_other_rules(): void
    {
        $this->assertTrue(Validator::make(['password' => ['x']], ['password' => [new NotCommonPassword]])->passes());
    }
}
