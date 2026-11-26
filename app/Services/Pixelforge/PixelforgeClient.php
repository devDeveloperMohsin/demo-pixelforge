<?php

namespace App\Services\Pixelforge;

use App\Services\Pixelforge\Concerns\LogsPixelforgeActivity;
use App\Services\Pixelforge\Exceptions\AuthenticationException;
use App\Services\Pixelforge\Exceptions\InvalidRequestException;
use App\Services\Pixelforge\Exceptions\PixelforgeException;
use App\Services\Pixelforge\Exceptions\RateLimitException;
use App\Services\Pixelforge\Exceptions\ServiceUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Low-level HTTP transport for the Pixelforge API.
 *
 * It knows the base URL, timeouts and authentication, and turns every
 * failure into a typed {@see PixelforgeException}. It deliberately does not
 * retry: retries (and their limits) are owned by the queued jobs, which know
 * whether a request is safe to repeat.
 */
class PixelforgeClient
{
    use LogsPixelforgeActivity;

    public function __construct(private readonly PixelforgeAuthenticator $authenticator) {}

    /**
     * @param  array<string, mixed>  $query
     * @param  bool  $authenticated  False for public endpoints such as /pricing.
     *
     * @throws PixelforgeException
     */
    public function get(string $path, array $query = [], bool $authenticated = true): Response
    {
        return $this->send('GET', $path, $authenticated, fn (PendingRequest $request) => $request->get($path, $query));
    }

    /**
     * @param  array<string, mixed>  $body  Sent as JSON.
     * @param  array<string, string>  $headers  Extra headers, e.g. Idempotency-Key.
     *
     * @throws PixelforgeException
     */
    public function post(string $path, array $body, array $headers = []): Response
    {
        return $this->send('POST', $path, true, fn (PendingRequest $request) => $request
            ->withHeaders($headers)
            ->post($path, $body));
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     *
     * @throws PixelforgeException
     */
    private function send(string $method, string $path, bool $authenticated, callable $call): Response
    {
        $request = Http::baseUrl(rtrim((string) config('pixelforge.base_url'), '/').'/')
            ->timeout((int) config('pixelforge.timeout'))
            ->connectTimeout((int) config('pixelforge.connect_timeout'))
            ->acceptJson()
            ->asJson();

        if ($authenticated) {
            $request->withHeaders($this->authenticator->headers());
        }

        try {
            $response = $call($request);
        } catch (ConnectionException $e) {
            $this->log()->warning('Could not reach Pixelforge.', [
                'method' => $method,
                'path' => $path,
                'error' => $e->getMessage(),
            ]);

            throw new ServiceUnavailableException('Could not reach Pixelforge.', 'connection_failed', previous: $e);
        }

        if ($response->successful()) {
            return $response;
        }

        throw $this->exceptionFor($method, $path, $response);
    }

    /**
     * Map an error response to the matching exception, using the documented
     * `error.code` and the `Retry-After` header.
     */
    private function exceptionFor(string $method, string $path, Response $response): PixelforgeException
    {
        $status = $response->status();
        $code = $response->json('error.code');
        $code = is_string($code) ? $code : null;
        $message = $response->json('error.message');
        $message = is_string($message) ? $message : "Pixelforge returned HTTP {$status}.";
        $retryAfter = is_numeric($response->header('Retry-After')) ? (int) $response->header('Retry-After') : null;

        $exception = match (true) {
            $status === 401 || $code === 'invalid_api_key' => new AuthenticationException($message, $code ?? 'invalid_api_key', $status),
            $status === 429 => new RateLimitException($message, $code ?? 'rate_limit_exceeded', $status, $retryAfter),
            $status >= 500 => new ServiceUnavailableException($message, $code ?? 'server_error', $status, $retryAfter),
            default => new InvalidRequestException(
                $message,
                $code,
                $status,
                is_string($response->json('error.param')) ? $response->json('error.param') : null,
                (array) ($response->json('error.errors') ?? []),
            ),
        };

        if ($exception instanceof AuthenticationException) {
            $this->authenticator->markRevoked();
        }

        $this->log()->log($exception->isRetryable() ? 'warning' : 'error', 'Pixelforge request failed.', [
            'method' => $method,
            'path' => $path,
            'status' => $status,
            'code' => $code,
            'message' => $message,
            'retry_after' => $retryAfter,
            'rate_limit_remaining' => $response->header('X-RateLimit-Remaining') ?: null,
        ]);

        return $exception;
    }
}
