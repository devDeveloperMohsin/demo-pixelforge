<?php

namespace App\Billing;

/**
 * A pre-submission price estimate. Money values are nanodollars.
 *
 * Output and reference-image tokens are exact. Text tokens vary by up to the
 * configured variance and reasoning tokens by quality, so "likely" assumes the
 * estimated text tokens and the midpoint of the reasoning range, and "max"
 * assumes the worst case for both.
 */
final readonly class Estimate
{
    public function __construct(
        public int $textTokens,
        public int $textTokensMax,
        public int $imageTokens,
        public int $outputTokens,
        public int $reasoningTokensMin,
        public int $reasoningTokensLikely,
        public int $reasoningTokensMax,
        public int $providerCostNano,
        public int $providerCostMaxNano,
        public int $chargeNano,
        public int $chargeMaxNano,
    ) {}

    /**
     * @return array<string, int>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
