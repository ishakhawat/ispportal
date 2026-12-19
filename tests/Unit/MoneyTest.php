<?php

namespace Tests\Unit;

use App\Enums\Currency;
use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    /** @return array<string, array{string, int}> */
    public static function amounts(): array
    {
        return [
            'whole' => ['1250', 125000],
            'one decimal' => ['99.5', 9950],
            'two decimals' => ['0.07', 7],
            'zero' => ['0', 0],
            // 0.1 + 0.2 style float errors must not appear.
            'float trap' => ['19.99', 1999],
        ];
    }

    #[DataProvider('amounts')]
    public function test_converts_typed_amounts_to_paisa_and_back(string $typed, int $minor)
    {
        $this->assertSame($minor, Money::toMinor($typed));
        $this->assertSame($minor, Money::toMinor(Money::toDecimal($minor)));
    }

    /** @return array<string, array{string}> */
    public static function invalid(): array
    {
        return [
            'thousands separator' => ['1,250'],
            'negative' => ['-5'],
            'three decimals' => ['1.005'],
            'text' => ['abc'],
            'empty' => [''],
        ];
    }

    #[DataProvider('invalid')]
    public function test_rejects_anything_that_is_not_a_plain_amount(string $typed)
    {
        $this->expectException(InvalidArgumentException::class);

        Money::toMinor($typed);
    }

    public function test_formats_for_reading()
    {
        $this->assertSame('৳1,250.50', Money::format(125050, Currency::Bdt));
        $this->assertSame('0.05', Money::toDecimal(5));
    }
}
