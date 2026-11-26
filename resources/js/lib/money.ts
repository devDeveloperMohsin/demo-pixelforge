/**
 * Money is handled as integer nanodollars (1e-9 USD) in BigInt so it is exact
 * and matches the server.
 */
export const NANO_PER_DOLLAR = 1_000_000_000n;

export function toNano(
    value: string | number | bigint | null | undefined,
): bigint {
    if (value === null || value === undefined || value === '') {
        return 0n;
    }

    return BigInt(value);
}

/**
 * Format nanodollars as US dollars, exact, with at least 2 decimals and
 * trailing zeros trimmed after that (e.g. $0.3818875, $5.00).
 */
export function formatUsd(
    value: string | number | bigint | null | undefined,
): string {
    const nano = toNano(value);
    const negative = nano < 0n;
    const abs = negative ? -nano : nano;

    const whole = abs / NANO_PER_DOLLAR;
    let fraction = (abs % NANO_PER_DOLLAR).toString().padStart(9, '0');
    fraction = fraction.replace(/0+$/, '').padEnd(2, '0');

    return `${negative ? '-' : ''}$${whole.toLocaleString('en-US')}.${fraction}`;
}

export function ceilDiv(numerator: bigint, denominator: bigint): bigint {
    return (numerator + denominator - 1n) / denominator;
}

/** Cost of `tokens` at a rate in USD per 1M tokens given as a decimal string. */
export function tokenCost(tokens: number, ratePerMillion: string): bigint {
    const [whole, fraction = ''] = ratePerMillion.split('.');
    const units = BigInt(`${whole}${fraction}`);

    return ceilDiv(
        BigInt(tokens) * units * 1000n,
        10n ** BigInt(fraction.length),
    );
}

export function withMarkup(nano: bigint, markupBps: number): bigint {
    return ceilDiv(nano * BigInt(10_000 + markupBps), 10_000n);
}
