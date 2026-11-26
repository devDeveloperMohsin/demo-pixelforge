<?php

namespace App\Services\Pixelforge\Exceptions;

use Throwable;

/**
 * Pixelforge rejected the request itself: `validation_failed`,
 * `content_policy_violation`, `idempotency_key_reused` or `not_found`.
 * Sending the same request again will fail the same way.
 */
class InvalidRequestException extends PixelforgeException
{
    public const CONTENT_POLICY = 'content_policy_violation';

    public const NOT_FOUND = 'not_found';

    /**
     * @param  array<string, list<string>>  $errors  Per-parameter validation messages.
     */
    public function __construct(
        string $message,
        ?string $errorCode = null,
        ?int $httpStatus = null,
        public readonly ?string $param = null,
        public readonly array $errors = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $errorCode, $httpStatus, null, $previous);
    }
}
