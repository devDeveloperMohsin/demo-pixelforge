<?php

namespace App\Billing;

use InvalidArgumentException;

/**
 * Turns token counts and rates into nanodollar costs. Pure and side-effect free.
 */
final class CostCalculator
{
    /**
     * Actual provider cost of a finished generation, from its reported usage
     * and the rates it was billed at (USD per 1M tokens, as decimal strings).
     *
     * @param  array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int}  $usage
     * @param  array<string, string>  $rates
     */
    public function providerCost(array $usage, array $rates): int
    {
        $total = 0;

        foreach (['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'] as $kind) {
            $total += Money::tokenCost((int) $usage[$kind], $rates[$kind]);
        }

        return $total;
    }

    /**
     * What the user is charged for a given provider cost.
     */
    public function charge(int $providerCostNano, int $markupBps): int
    {
        return Money::withMarkup($providerCostNano, $markupBps);
    }

    /**
     * @param  array<string, string>  $rates  USD per 1M tokens
     * @param  array<string, mixed>  $tokens  The "tokens" section of GET /v1/pricing
     */
    public function estimate(
        string $prompt,
        string $size,
        string $quality,
        int $referenceImages,
        array $rates,
        array $tokens,
        int $markupBps,
    ): Estimate {
        $output = $tokens['output'][$quality][$size] ?? null;
        $reasoning = $tokens['reasoning'][$quality] ?? null;

        if ($output === null || $reasoning === null) {
            throw new InvalidArgumentException("Unknown size [{$size}] or quality [{$quality}].");
        }

        $characters = mb_strlen($prompt);
        $textTokens = Money::ceilDiv($characters, (int) $tokens['characters_per_text_token']);
        // Variance is a fraction (0.15). Work in whole percent to stay in integers.
        $variancePercent = (int) round(((float) $tokens['text_token_variance']) * 100);
        $textTokensMax = Money::ceilDiv($textTokens * (100 + $variancePercent), 100);

        $imageTokens = $referenceImages * (int) $tokens['per_reference_image'];

        $reasoningMin = (int) $reasoning['min'];
        $reasoningMax = (int) $reasoning['max'];
        $reasoningLikely = intdiv($reasoningMin + $reasoningMax, 2);

        $likely = $this->providerCost([
            'input_text_tokens' => $textTokens,
            'input_image_tokens' => $imageTokens,
            'output_tokens' => (int) $output,
            'reasoning_tokens' => $reasoningLikely,
        ], $rates);

        $max = $this->providerCost([
            'input_text_tokens' => $textTokensMax,
            'input_image_tokens' => $imageTokens,
            'output_tokens' => (int) $output,
            'reasoning_tokens' => $reasoningMax,
        ], $rates);

        return new Estimate(
            textTokens: $textTokens,
            textTokensMax: $textTokensMax,
            imageTokens: $imageTokens,
            outputTokens: (int) $output,
            reasoningTokensMin: $reasoningMin,
            reasoningTokensLikely: $reasoningLikely,
            reasoningTokensMax: $reasoningMax,
            providerCostNano: $likely,
            providerCostMaxNano: $max,
            chargeNano: $this->charge($likely, $markupBps),
            chargeMaxNano: $this->charge($max, $markupBps),
        );
    }
}
