<?php

namespace Tests\Unit;

use App\Billing\CostCalculator;
use PHPUnit\Framework\TestCase;

class CostCalculatorTest extends TestCase
{
    private const RATES = [
        'input_text_tokens' => '5.00',
        'input_image_tokens' => '10.00',
        'output_tokens' => '40.00',
        'reasoning_tokens' => '12.50',
    ];

    /**
     * @return array<string, mixed>
     */
    private function tokens(): array
    {
        return (require __DIR__.'/../../config/pixelforge.php')['pricing']['tokens'];
    }

    public function test_provider_cost_matches_the_documented_usage_example(): void
    {
        $cost = (new CostCalculator)->providerCost([
            'input_text_tokens' => 41,
            'input_image_tokens' => 0,
            'output_tokens' => 3_300,
            'reasoning_tokens' => 2_950,
        ], self::RATES);

        // From the GET /v1/usage example: "0.169080000".
        $this->assertSame(169_080_000, $cost);
    }

    public function test_charge_adds_the_markup(): void
    {
        $calculator = new CostCalculator;

        $cost = $calculator->providerCost([
            'input_text_tokens' => 12,
            'input_image_tokens' => 765,
            'output_tokens' => 6_450,
            'reasoning_tokens' => 3_184,
        ], self::RATES);

        $this->assertSame(305_510_000, $cost);
        $this->assertSame(381_887_500, $calculator->charge($cost, 2500));
    }

    public function test_max_estimate_matches_the_documented_worst_case(): void
    {
        // 400 chars, 2 reference images, high quality 1536x1024.
        $estimate = (new CostCalculator)->estimate(
            str_repeat('a', 400),
            '1536x1024',
            'high',
            2,
            self::RATES,
            $this->tokens(),
            2500,
        );

        $this->assertSame(100, $estimate->textTokens);
        $this->assertSame(115, $estimate->textTokensMax);
        $this->assertSame(1_530, $estimate->imageTokens);
        $this->assertSame(6_450, $estimate->outputTokens);
        // "Maximum total 0.373875000" from the pricing docs.
        $this->assertSame(373_875_000, $estimate->providerCostMaxNano);
        $this->assertSame(467_343_750, $estimate->chargeMaxNano);
        $this->assertLessThan($estimate->chargeMaxNano, $estimate->chargeNano);
    }

    public function test_text_tokens_count_unicode_characters_not_bytes(): void
    {
        $estimate = (new CostCalculator)->estimate(
            str_repeat('é', 8),
            '1024x1024',
            'low',
            0,
            self::RATES,
            $this->tokens(),
            2500,
        );

        $this->assertSame(2, $estimate->textTokens);
    }
}
