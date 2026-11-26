<?php

namespace App\Services\Pixelforge;

use App\Services\Pixelforge\Concerns\LogsPixelforgeActivity;
use App\Services\Pixelforge\Exceptions\InvalidSignatureException;

/**
 * Checks the `Pixelforge-Signature` header of a webhook request.
 *
 * The header looks like `t=1762265009,v1=5257a8...`, where `v1` is the hex
 * HMAC-SHA256 of "{t}.{raw body}" keyed with the API key's signing secret.
 * Anyone can POST to the webhook URL, so every request must pass this check
 * before it is trusted.
 */
class WebhookSignatureVerifier
{
    use LogsPixelforgeActivity;

    /**
     * @param  string  $payload  The raw request body, exactly as received (before any JSON decoding).
     * @param  string|null  $header  The `Pixelforge-Signature` header value.
     *
     * @throws InvalidSignatureException When the secret is missing or the signature is malformed, wrong or stale.
     */
    public function verify(string $payload, ?string $header): void
    {
        $secret = (string) config('pixelforge.webhook_secret');

        if ($secret === '') {
            $this->log()->error('Cannot verify Pixelforge webhook: PIXELFORGE_WEBHOOK_SECRET is not set.');

            throw new InvalidSignatureException('Webhook signing secret is not configured.', 'missing_webhook_secret');
        }

        [$timestamp, $signatures] = $this->parse((string) $header);

        if ($timestamp === null || $signatures === []) {
            $this->reject('malformed_signature', 'Signature header is missing or malformed.');
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);
        $matches = false;

        foreach ($signatures as $signature) {
            // Constant-time comparison so the signature can't be guessed byte by byte.
            $matches = $matches || hash_equals($expected, $signature);
        }

        if (! $matches) {
            $this->reject('signature_mismatch', 'Signature does not match the payload.');
        }

        // Each delivery attempt is signed with a fresh timestamp, so an old one means a replay.
        if (abs(now()->getTimestamp() - $timestamp) > (int) config('pixelforge.webhook.tolerance_seconds')) {
            $this->reject('timestamp_out_of_tolerance', 'Signature timestamp is too old.');
        }
    }

    /**
     * @return array{0: int|null, 1: list<string>} The timestamp and every `v1` signature in the header.
     */
    private function parse(string $header): array
    {
        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($key === 't' && ctype_digit($value)) {
                $timestamp = (int) $value;
            } elseif ($key === 'v1' && $value !== '') {
                $signatures[] = $value;
            }
        }

        return [$timestamp, $signatures];
    }

    /**
     * @throws InvalidSignatureException
     */
    private function reject(string $code, string $message): never
    {
        $this->log()->warning('Rejected Pixelforge webhook.', ['reason' => $code]);

        throw new InvalidSignatureException($message, $code);
    }
}
