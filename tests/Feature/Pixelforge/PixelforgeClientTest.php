<?php

namespace Tests\Feature\Pixelforge;

use App\Services\Pixelforge\Data\CreateGenerationRequest;
use App\Services\Pixelforge\Exceptions\AuthenticationException;
use App\Services\Pixelforge\Exceptions\InvalidRequestException;
use App\Services\Pixelforge\Exceptions\RateLimitException;
use App\Services\Pixelforge\Exceptions\ServiceUnavailableException;
use App\Services\Pixelforge\GenerationService;
use App\Services\Pixelforge\PixelforgeAuthenticator;
use App\Services\Pixelforge\PixelforgeClient;
use App\Services\Pixelforge\PricingService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

class PixelforgeClientTest extends TestCase
{
    use PixelforgeFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configurePixelforge();
        Http::preventStrayRequests();
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function fakeError(int $status, string $code, array $headers = [], array $extra = []): void
    {
        Http::fake(['*' => Http::response(['error' => [
            'type' => 'some_error',
            'code' => $code,
            'message' => "Simulated {$code}.",
            ...$extra,
        ]], $status, $headers)]);
    }

    private function client(): PixelforgeClient
    {
        return app(PixelforgeClient::class);
    }

    public function test_requests_are_authenticated_with_the_bearer_key(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);

        $this->client()->get('generations/gen_1');

        Http::assertSent(fn (Request $request) => $request->url() === 'https://pixelforge.test/v1/generations/gen_1'
            && $request->hasHeader('Authorization', 'Bearer pf_test_key'));
    }

    public function test_concurrency_limit_is_retryable_with_retry_after(): void
    {
        $this->fakeError(429, 'concurrency_limit_exceeded', ['Retry-After' => '5']);

        try {
            $this->client()->get('generations');
            $this->fail('Expected a rate limit exception.');
        } catch (RateLimitException $e) {
            $this->assertTrue($e->isRetryable());
            $this->assertSame(5, $e->retryAfter);
            $this->assertSame('concurrency_limit_exceeded', $e->errorCode);
        }
    }

    public function test_daily_limit_is_not_retryable(): void
    {
        $this->fakeError(429, 'daily_limit_exceeded');

        try {
            $this->client()->get('generations');
            $this->fail('Expected a rate limit exception.');
        } catch (RateLimitException $e) {
            $this->assertTrue($e->isDailyLimit());
            $this->assertFalse($e->isRetryable());
        }
    }

    public function test_overloaded_is_a_retryable_service_error(): void
    {
        $this->fakeError(503, 'overloaded', ['Retry-After' => '2']);

        try {
            $this->client()->get('generations');
            $this->fail('Expected a service unavailable exception.');
        } catch (ServiceUnavailableException $e) {
            $this->assertTrue($e->isRetryable());
            $this->assertSame(2, $e->retryAfter);
        }
    }

    public function test_validation_errors_are_invalid_requests(): void
    {
        $this->fakeError(422, 'validation_failed', [], ['param' => 'size', 'errors' => ['size' => ['The size is invalid.']]]);

        try {
            $this->client()->post('generations', []);
            $this->fail('Expected an invalid request exception.');
        } catch (InvalidRequestException $e) {
            $this->assertFalse($e->isRetryable());
            $this->assertSame('size', $e->param);
            $this->assertSame(['size' => ['The size is invalid.']], $e->errors);
        }
    }

    public function test_content_policy_rejection_is_an_invalid_request(): void
    {
        $this->fakeError(400, 'content_policy_violation');

        $this->expectExceptionObject(new InvalidRequestException('Simulated content_policy_violation.', 'content_policy_violation', 400));

        $this->client()->post('generations', []);
    }

    public function test_connection_failures_are_retryable(): void
    {
        Http::fake(fn () => throw new ConnectionException('Connection timed out'));

        $this->expectException(ServiceUnavailableException::class);

        $this->client()->get('generations');
    }

    public function test_a_revoked_key_stops_further_requests(): void
    {
        $this->fakeError(401, 'invalid_api_key');

        try {
            $this->client()->get('generations');
            $this->fail('Expected an authentication exception.');
        } catch (AuthenticationException) {
            $this->assertTrue(app(PixelforgeAuthenticator::class)->isRevoked());
        }

        // Now short-circuits without another HTTP call.
        try {
            $this->client()->get('generations');
            $this->fail('Expected an authentication exception.');
        } catch (AuthenticationException) {
            Http::assertSentCount(1);
        }

        // Rotating the key clears the flag.
        config(['pixelforge.api_key' => 'pf_new_key']);
        $this->assertFalse(app(PixelforgeAuthenticator::class)->isRevoked());
    }

    public function test_missing_key_fails_before_any_request(): void
    {
        config(['pixelforge.api_key' => null]);
        Http::fake();

        $this->expectException(AuthenticationException::class);

        try {
            $this->client()->get('generations');
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_create_sends_idempotency_key_and_only_documented_parameters(): void
    {
        Http::fake(['*/generations' => Http::response([
            'id' => 'gen_1', 'object' => 'generation', 'status' => 'queued',
            'metadata' => ['generation_id' => 'uuid-1'], 'rates' => [],
        ], 202)]);

        $result = app(GenerationService::class)->create(
            new CreateGenerationRequest('A fox', '1024x1024', 'low', [], ['generation_id' => 'uuid-1']),
            'uuid-1',
        );

        $this->assertSame('gen_1', $result->id);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->hasHeader('Idempotency-Key', 'uuid-1')
            && $request->data() === [
                'prompt' => 'A fox',
                'size' => '1024x1024',
                'quality' => 'low',
                'metadata' => ['generation_id' => 'uuid-1'],
            ]);
    }

    public function test_pricing_is_fetched_without_auth_and_cached(): void
    {
        config(['pixelforge.api_key' => null]);
        Http::fake(['*/pricing' => Http::response([
            'rates' => ['input_text_tokens' => '6.00', 'input_image_tokens' => '10.00', 'output_tokens' => '40.00', 'reasoning_tokens' => '12.50'],
            'tokens' => config('pixelforge.pricing.tokens'),
        ])]);

        $pricing = app(PricingService::class);

        $this->assertSame('6.00', $pricing->get()['rates']['input_text_tokens']);
        $this->assertSame('6.00', $pricing->get()['rates']['input_text_tokens']);
        Http::assertSentCount(1);
    }

    public function test_pricing_falls_back_to_config_when_unreachable(): void
    {
        Http::fake(['*/pricing' => Http::response([], 500)]);

        $this->assertSame(config('pixelforge.pricing.rates'), app(PricingService::class)->get()['rates']);
    }
}
