<?php

namespace App\Services\Pixelforge;

use App\Services\Pixelforge\Concerns\LogsPixelforgeActivity;
use App\Services\Pixelforge\Exceptions\AuthenticationException;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Owns the Pixelforge API key: where it comes from, how it is sent, and what
 * happens when Pixelforge stops accepting it.
 *
 * Pixelforge keys don't expire on a schedule, but they can be revoked at any
 * time, after which every call returns `401 invalid_api_key`. When that
 * happens the key is flagged as revoked for a short while, so we stop sending
 * requests that can only fail. Because the flag is tied to a fingerprint of
 * the key, rotating to a new key in the environment clears it immediately.
 */
class PixelforgeAuthenticator
{
    use LogsPixelforgeActivity;

    public function __construct(private readonly Cache $cache) {}

    /**
     * Headers that authenticate a request.
     *
     * @return array<string, string>
     *
     * @throws AuthenticationException When no usable key is configured.
     */
    public function headers(): array
    {
        return ['Authorization' => 'Bearer '.$this->apiKey()];
    }

    /**
     * The configured API key.
     *
     * @throws AuthenticationException When the key is missing or known to be revoked.
     */
    public function apiKey(): string
    {
        $this->assertConfigured();

        return (string) config('pixelforge.api_key');
    }

    /**
     * Make sure there is a key and that Pixelforge hasn't recently rejected it.
     *
     * @throws AuthenticationException
     */
    public function assertConfigured(): void
    {
        if (! $this->hasKey()) {
            throw new AuthenticationException('No Pixelforge API key is configured (PIXELFORGE_API_KEY).', 'missing_api_key');
        }

        if ($this->isRevoked()) {
            throw new AuthenticationException('The Pixelforge API key was recently rejected as invalid or revoked.', 'invalid_api_key', 401);
        }
    }

    public function hasKey(): bool
    {
        return filled(config('pixelforge.api_key'));
    }

    /**
     * Remember that Pixelforge rejected the current key. Logged once per key,
     * at critical level, since nothing will work until the key is replaced.
     */
    public function markRevoked(): void
    {
        if (! $this->hasKey() || $this->isRevoked()) {
            return;
        }

        $this->cache->put($this->cacheKey(), true, (int) config('pixelforge.revoked_key_cache_seconds'));

        $this->log()->critical('Pixelforge rejected the API key (invalid or revoked). Replace PIXELFORGE_API_KEY.', [
            'key_fingerprint' => $this->fingerprint(),
        ]);
    }

    public function isRevoked(): bool
    {
        return $this->hasKey() && (bool) $this->cache->get($this->cacheKey(), false);
    }

    /**
     * Clear the revoked flag, e.g. after the key has been fixed in the dashboard.
     */
    public function forgetRevoked(): void
    {
        $this->cache->forget($this->cacheKey());
    }

    private function cacheKey(): string
    {
        return 'pixelforge.api_key_revoked.'.$this->fingerprint();
    }

    /**
     * A short, non-reversible identifier for the key, safe to log.
     */
    private function fingerprint(): string
    {
        return substr(hash('sha256', (string) config('pixelforge.api_key')), 0, 12);
    }
}
