<?php

namespace App\Billing;

use InvalidArgumentException;

/**
 * Integer money helpers. Every amount in the app is an integer number of
 * nanodollars (1e-9 USD), which is the precision Pixelforge bills at.
 */
final class Money
{
    public const NANO_PER_DOLLAR = 1_000_000_000;

    /**
     * Cost in nanodollars of $tokens at a rate given as a decimal string of
     * US dollars per 1M tokens (e.g. "12.50"). Exact for rates with up to
     * three decimals; any remainder beyond that is rounded up.
     */
    public static function tokenCost(int $tokens, string $ratePerMillion): int
    {
        [$units, $decimals] = self::parseDecimal($ratePerMillion);

        // dollars = tokens * rate / 1e6  =>  nano = tokens * rate * 1e3
        $numerator = $tokens * $units * 1_000;

        return self::ceilDiv($numerator, 10 ** $decimals);
    }

    /**
     * Apply a markup (in basis points) to an amount, rounding up so the user
     * is never undercharged.
     */
    public static function withMarkup(int $nano, int $markupBps): int
    {
        return self::ceilDiv($nano * (10_000 + $markupBps), 10_000);
    }

    /**
     * Convert a decimal dollar string ("0.046125000") to nanodollars.
     */
    public static function fromDollarString(string $dollars): int
    {
        [$units, $decimals] = self::parseDecimal($dollars);

        return self::ceilDiv($units * self::NANO_PER_DOLLAR, 10 ** $decimals);
    }

    /**
     * Format nanodollars as an exact 9-decimal dollar string.
     */
    public static function toDollarString(int $nano): string
    {
        $sign = $nano < 0 ? '-' : '';
        $abs = abs($nano);

        return sprintf(
            '%s%d.%09d',
            $sign,
            intdiv($abs, self::NANO_PER_DOLLAR),
            $abs % self::NANO_PER_DOLLAR,
        );
    }

    public static function ceilDiv(int $numerator, int $denominator): int
    {
        return intdiv($numerator + $denominator - 1, $denominator);
    }

    /**
     * @return array{0: int, 1: int} The digits as an integer and the number of decimals.
     */
    private static function parseDecimal(string $value): array
    {
        if (! preg_match('/^(\d+)(?:\.(\d+))?$/', $value, $matches)) {
            throw new InvalidArgumentException("Invalid decimal amount [{$value}].");
        }

        $fraction = $matches[2] ?? '';

        return [(int) ($matches[1].$fraction), strlen($fraction)];
    }
}
