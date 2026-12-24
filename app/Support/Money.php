<?php

namespace App\Support;

use App\Enums\Currency;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Money is stored as whole minor units (paisa) so sums never drift.
 * Conversion works on the text the user typed, never through floats.
 */
final class Money
{
    /** "1,250.5" is not accepted; "1250.5" becomes 125050. */
    public static function toMinor(string $amount): int
    {
        if (! preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/', $amount, $parts)) {
            throw new InvalidArgumentException("Not a money amount: {$amount}");
        }

        return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '0', 2, '0');
    }

    /** 125050 becomes "1250.50", for form fields. */
    public static function toDecimal(int $minor): string
    {
        return intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }

    /** 125050 becomes "৳1,250.50", for reading. */
    public static function format(int $minor, Currency $currency): string
    {
        return $currency->symbol().number_format($minor / 100, 2);
    }

    /** As format(), but whole amounts without ".00": figures on a screen read faster. */
    public static function short(int $minor, Currency $currency): string
    {
        return Str::chopEnd(self::format($minor, $currency), '.00');
    }
}
