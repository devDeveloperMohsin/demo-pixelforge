<?php

namespace App\Services\Pixelforge;

use App\Services\Pixelforge\Concerns\LogsPixelforgeActivity;
use App\Services\Pixelforge\Exceptions\PixelforgeException;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Current Pixelforge rates and token tables from `GET /v1/pricing`.
 *
 * Rates can change, so they are read from the API rather than hardcoded. The
 * result is cached briefly. If the endpoint can't be reached, the values in
 * config/pixelforge.php are used so the app can still show estimates; the
 * actual charge always uses the rates Pixelforge returns on the generation.
 */
class PricingService
{
    use LogsPixelforgeActivity;

    private const CACHE_KEY = 'pixelforge.pricing';

    /** How long to keep using the config fallback before trying the API again. */
    private const FALLBACK_CACHE_SECONDS = 60;

    public function __construct(
        private readonly PixelforgeClient $client,
        private readonly Cache $cache,
    ) {}

    /**
     * @return array{rates: array<string, string>, tokens: array<string, mixed>}
     */
    public function get(): array
    {
        $cached = $this->normalize($this->cache->get(self::CACHE_KEY));

        if ($cached !== null) {
            return $cached;
        }

        $pricing = $this->fetch();

        if ($pricing !== null) {
            $this->cache->put(self::CACHE_KEY, $pricing, (int) config('pixelforge.pricing_cache_seconds'));

            return $pricing;
        }

        $fallback = $this->normalize(config('pixelforge.pricing'))
            ?? throw new \LogicException('config/pixelforge.php is missing the "pricing.rates" and "pricing.tokens" fallback.');

        $this->cache->put(self::CACHE_KEY, $fallback, self::FALLBACK_CACHE_SECONDS);

        return $fallback;
    }

    /**
     * Shape a pricing payload (from the API, cache or config), or null if it
     * isn't one.
     *
     * @return array{rates: array<string, string>, tokens: array<string, mixed>}|null
     */
    private function normalize(mixed $pricing): ?array
    {
        if (! is_array($pricing) || ! is_array($pricing['rates'] ?? null) || ! is_array($pricing['tokens'] ?? null)) {
            return null;
        }

        $rates = [];
        foreach ($pricing['rates'] as $key => $rate) {
            $rates[(string) $key] = (string) $rate;
        }

        $tokens = [];
        foreach ($pricing['tokens'] as $key => $value) {
            $tokens[(string) $key] = $value;
        }

        return ['rates' => $rates, 'tokens' => $tokens];
    }

    /**
     * @return array{rates: array<string, string>, tokens: array<string, mixed>}|null
     */
    private function fetch(): ?array
    {
        try {
            $response = $this->client->get('pricing', authenticated: false);
        } catch (PixelforgeException $e) {
            $this->log()->warning('Could not load Pixelforge pricing; using config fallback.', [
                'code' => $e->errorCode,
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        $pricing = $this->normalize($response->json());

        if ($pricing === null) {
            $this->log()->warning('Pixelforge pricing response was malformed; using config fallback.');
        }

        return $pricing;
    }
}
