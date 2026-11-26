<?php

namespace App\Services\Pixelforge\Exceptions;

/**
 * Pixelforge couldn't handle the request right now: `503 overloaded`, any
 * other 5xx, a timeout or a connection failure. Nothing was created, so the
 * request can be retried (with the same Idempotency-Key for creates).
 */
class ServiceUnavailableException extends PixelforgeException
{
    public function isRetryable(): bool
    {
        return true;
    }
}
