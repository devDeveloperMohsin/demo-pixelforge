<?php

namespace Tests\Unit;

use App\Billing\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_token_cost_is_exact_in_nanodollars(): void
    {
        // $12.50 per 1M tokens = 12,500 nanodollars per token.
        $this->assertSame(12_500, Money::tokenCost(1, '12.50'));
        $this->assertSame(39_800_000, Money::tokenCost(3_184, '12.50'));
        $this->assertSame(258_000_000, Money::tokenCost(6_450, '40.00'));
        $this->assertSame(0, Money::tokenCost(0, '40.00'));
    }

    public function test_token_cost_rounds_up_beyond_nanodollar_precision(): void
    {
        // 1 token at $0.0005 per 1M is 0.5 nanodollars.
        $this->assertSame(1, Money::tokenCost(1, '0.0005'));
    }

    public function test_markup_is_applied_and_rounded_up(): void
    {
        $this->assertSame(125, Money::withMarkup(100, 2500));
        $this->assertSame(2, Money::withMarkup(1, 2500));
        $this->assertSame(0, Money::withMarkup(0, 2500));
    }

    public function test_dollar_string_round_trip(): void
    {
        $this->assertSame(46_125_000, Money::fromDollarString('0.046125000'));
        $this->assertSame('0.046125000', Money::toDollarString(46_125_000));
        $this->assertSame('-1.500000000', Money::toDollarString(-1_500_000_000));
        $this->assertSame(1_000_000_000, Money::fromDollarString('1'));
    }

    public function test_invalid_decimals_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::tokenCost(1, '1e3');
    }
}
