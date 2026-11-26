<?php

namespace App\Services\Pixelforge\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Base class for every error raised while talking to Pixelforge.
 *
 * Callers should branch on the exception type (or on {@see $errorCode}, which
 * is Pixelforge's documented `error.code`) and use {@see isRetryable()} to
 * decide whether trying again could succeed.
 */
class PixelforgeException extends RuntimeException
{
    /**
     * @param  string  $message  Human-readable description (safe to show in logs).
     * @param  string|null  $errorCode  Pixelforge `error.code`, or our own code for local failures.
     * @param  int|null  $httpStatus  HTTP status of the failed response, if there was one.
     * @param  int|null  $retryAfter  Seconds from the `Retry-After` header, if sent.
     */
    public function __construct(
        string $message,
        public readonly ?string $errorCode = null,
        public readonly ?int $httpStatus = null,
        public readonly ?int $retryAfter = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus ?? 0, $previous);
    }

    /**
     * Whether the same request could succeed if sent again later.
     */
    public function isRetryable(): bool
    {
        return false;
    }
}
