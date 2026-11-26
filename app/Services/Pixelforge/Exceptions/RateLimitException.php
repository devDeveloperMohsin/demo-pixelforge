<?php

namespace App\Services\Pixelforge\Exceptions;

/**
 * A `429` from Pixelforge: `rate_limit_exceeded` (per minute),
 * `concurrency_limit_exceeded` (3 in flight) or `daily_limit_exceeded`.
 *
 * Per-minute and concurrency limits clear on their own, so they are retryable
 * after {@see $retryAfter}. The daily quota only resets at midnight UTC.
 */
class RateLimitException extends PixelforgeException
{
    public const DAILY_LIMIT = 'daily_limit_exceeded';

    public function isDailyLimit(): bool
    {
        return $this->errorCode === self::DAILY_LIMIT;
    }

    public function isRetryable(): bool
    {
        return ! $this->isDailyLimit();
    }
}
