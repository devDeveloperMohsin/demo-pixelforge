<?php

namespace App\Services\Pixelforge\Exceptions;

/**
 * Pixelforge (or a webhook) sent a body we couldn't understand, for example
 * a generation object without an id or with an unknown status.
 *
 * Treated as retryable: if a create call was accepted but its response was
 * unreadable, replaying it with the same Idempotency-Key returns the same
 * generation rather than creating a new one.
 */
class InvalidResponseException extends PixelforgeException
{
    public function isRetryable(): bool
    {
        return true;
    }
}
