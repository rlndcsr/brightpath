<?php

namespace Tests\Unit\CoachServices;

use App\CoachServices\ServicePrice;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** TR-001, SC-009: exact peso amounts, never rounded. */
class ServicePriceTest extends TestCase
{
    /** @return array<string, array{mixed, int|string}> */
    public static function values(): array
    {
        return [
            'minimum' => ['1', 100],
            'minimum with decimals' => ['1.00', 100],
            'just above' => ['1.01', 101],
            'one decimal' => ['750.5', 75050],
            'integer' => [750, 75000],
            'just below the maximum' => ['99999.99', 9999999],
            'maximum' => ['100000', 10000000],
            'maximum with decimals' => ['100000.00', 10000000],
            'zero' => ['0', ServicePrice::RANGE_MESSAGE],
            'just below the minimum' => ['0.99', ServicePrice::RANGE_MESSAGE],
            'just above the maximum' => ['100000.01', ServicePrice::RANGE_MESSAGE],
            'huge' => [str_repeat('9', 40), ServicePrice::RANGE_MESSAGE],
            'negative' => ['-1', ServicePrice::RANGE_MESSAGE],
            'negative integer' => [-5, ServicePrice::RANGE_MESSAGE],
            'three decimals' => ['10.001', ServicePrice::DECIMALS_MESSAGE],
            'three decimals ending in zero' => ['10.000', ServicePrice::DECIMALS_MESSAGE],
            'float' => [10.5, ServicePrice::FORMAT_MESSAGE],
            'exponent' => ['1e3', ServicePrice::FORMAT_MESSAGE],
            'separator' => ['1,000', ServicePrice::FORMAT_MESSAGE],
            'currency' => ['₱750', ServicePrice::FORMAT_MESSAGE],
            'leading zero' => ['0750', ServicePrice::FORMAT_MESSAGE],
            'no digits after the point' => ['10.', ServicePrice::FORMAT_MESSAGE],
            'newline' => ["10\n", ServicePrice::FORMAT_MESSAGE],
            'words' => ['ten', ServicePrice::FORMAT_MESSAGE],
            'boolean' => [true, ServicePrice::FORMAT_MESSAGE],
            'array' => [['1'], ServicePrice::FORMAT_MESSAGE],
        ];
    }

    #[DataProvider('values')]
    public function test_parse(mixed $value, int|string $expected): void
    {
        $this->assertSame($expected, ServicePrice::parse($value));
    }

    public function test_every_amount_of_two_decimals_survives_a_round_trip(): void
    {
        for ($centavos = 100; $centavos <= ServicePrice::MAX_CENTAVOS; $centavos += 997) {
            $this->assertSame($centavos, ServicePrice::parse(ServicePrice::format($centavos)));
        }
        $this->assertSame('750.05', ServicePrice::format(75005));
        $this->assertNull(ServicePrice::format(null));
    }
}
