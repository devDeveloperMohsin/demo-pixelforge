import type {
    GenerationQuality,
    GenerationSize,
    Pricing,
    RateKey,
} from '@/types/generation';
import { ceilDiv, tokenCost, withMarkup } from '@/lib/money';

export type EstimateLine = {
    key: RateKey;
    label: string;
    /** Estimated token count (for ranges, the likely value). */
    tokens: number;
    /** Highest token count it could be. */
    tokensMax: number;
    exact: boolean;
    cost: bigint;
    costMax: bigint;
};

export type Estimate = {
    lines: EstimateLine[];
    providerCost: bigint;
    providerCostMax: bigint;
    charge: bigint;
    chargeMax: bigint;
};

/**
 * Mirrors App\Billing\CostCalculator::estimate so the number shown before
 * submitting matches what the server reserves. The server stays authoritative.
 */
export function estimate(
    prompt: string,
    size: GenerationSize,
    quality: GenerationQuality,
    referenceImages: number,
    pricing: Pricing,
    markupBps: number,
): Estimate {
    const { rates, tokens } = pricing;

    const characters = Array.from(prompt.trim()).length;
    const text = Number(
        ceilDiv(BigInt(characters), BigInt(tokens.characters_per_text_token)),
    );
    const variancePercent = Math.round(tokens.text_token_variance * 100);
    const textMax = Number(
        ceilDiv(BigInt(text * (100 + variancePercent)), 100n),
    );

    const image = referenceImages * tokens.per_reference_image;
    const output = tokens.output[quality][size];
    const { min, max } = tokens.reasoning[quality];
    const reasoningLikely = Math.floor((min + max) / 2);

    const line = (
        key: RateKey,
        label: string,
        likely: number,
        likelyMax: number,
        exact: boolean,
    ): EstimateLine => ({
        key,
        label,
        tokens: likely,
        tokensMax: likelyMax,
        exact,
        cost: tokenCost(likely, rates[key]),
        costMax: tokenCost(likelyMax, rates[key]),
    });

    const lines = [
        line('input_text_tokens', 'Prompt text', text, textMax, false),
        line('input_image_tokens', 'Reference images', image, image, true),
        line('output_tokens', 'Image output', output, output, true),
        line('reasoning_tokens', 'Reasoning', reasoningLikely, max, false),
    ];

    const providerCost = lines.reduce((sum, l) => sum + l.cost, 0n);
    const providerCostMax = lines.reduce((sum, l) => sum + l.costMax, 0n);

    return {
        lines,
        providerCost,
        providerCostMax,
        charge: withMarkup(providerCost, markupBps),
        chargeMax: withMarkup(providerCostMax, markupBps),
    };
}
