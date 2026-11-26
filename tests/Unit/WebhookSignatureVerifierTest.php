<?php

namespace Tests\Unit;

use App\Services\Pixelforge\Exceptions\InvalidSignatureException;
use App\Services\Pixelforge\WebhookSignatureVerifier;
use Tests\TestCase;

class WebhookSignatureVerifierTest extends TestCase
{
    private const SECRET = 'whsec_unit';

    private const BODY = '{"id":"evt_1","type":"ping"}';

    protected function setUp(): void
    {
        parent::setUp();

        config(['pixelforge.webhook_secret' => self::SECRET]);
    }

    private function header(int $timestamp, string $body = self::BODY, string $secret = self::SECRET): string
    {
        return "t={$timestamp},v1=".hash_hmac('sha256', "{$timestamp}.{$body}", $secret);
    }

    public function test_valid_signature_passes(): void
    {
        (new WebhookSignatureVerifier)->verify(self::BODY, $this->header(now()->getTimestamp()));

        $this->addToAssertionCount(1);
    }

    public function test_tampered_body_is_rejected(): void
    {
        $this->expectExceptionObject(new InvalidSignatureException('Signature does not match the payload.', 'signature_mismatch'));

        (new WebhookSignatureVerifier)->verify('{"id":"evt_2"}', $this->header(now()->getTimestamp()));
    }

    public function test_wrong_secret_is_rejected(): void
    {
        $this->expectException(InvalidSignatureException::class);

        (new WebhookSignatureVerifier)->verify(self::BODY, $this->header(now()->getTimestamp(), secret: 'whsec_other'));
    }

    public function test_stale_timestamp_is_rejected(): void
    {
        $this->expectExceptionMessage('Signature timestamp is too old.');

        (new WebhookSignatureVerifier)->verify(self::BODY, $this->header(now()->subMinutes(6)->getTimestamp()));
    }

    public function test_malformed_or_missing_header_is_rejected(): void
    {
        foreach ([null, '', 'garbage', 't=abc,v1=123', 't=123'] as $header) {
            try {
                (new WebhookSignatureVerifier)->verify(self::BODY, $header);
                $this->fail('Expected the header to be rejected: '.var_export($header, true));
            } catch (InvalidSignatureException $e) {
                $this->assertSame('malformed_signature', $e->errorCode);
            }
        }
    }

    public function test_missing_secret_is_rejected(): void
    {
        config(['pixelforge.webhook_secret' => null]);

        $this->expectException(InvalidSignatureException::class);

        (new WebhookSignatureVerifier)->verify(self::BODY, $this->header(now()->getTimestamp()));
    }
}
