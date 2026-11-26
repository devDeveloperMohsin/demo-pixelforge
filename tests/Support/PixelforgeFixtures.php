<?php

namespace Tests\Support;

use App\Models\Generation;
use Illuminate\Testing\TestResponse;

/**
 * Builders for Pixelforge API objects and signed webhook requests.
 */
trait PixelforgeFixtures
{
    protected const WEBHOOK_SECRET = 'whsec_test_secret';

    /** Usage from the API docs' example: costs $0.305510 at the default rates. */
    protected const USAGE = [
        'input_text_tokens' => 12,
        'input_image_tokens' => 765,
        'output_tokens' => 6450,
        'reasoning_tokens' => 3184,
        'total_tokens' => 10411,
    ];

    protected const PROVIDER_COST_NANO = 305_510_000;

    protected const CHARGED_NANO = 381_887_500;

    protected function configurePixelforge(): void
    {
        config([
            'pixelforge.api_key' => 'pf_test_key',
            'pixelforge.webhook_secret' => self::WEBHOOK_SECRET,
            'pixelforge.base_url' => 'https://pixelforge.test/v1',
        ]);
    }

    /**
     * A Pixelforge generation object for one of our generations.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function generationObject(Generation $generation, string $status, array $overrides = []): array
    {
        $object = [
            'id' => $generation->provider_id ?? 'gen_TEST0000000000000000000001',
            'object' => 'generation',
            'status' => $status,
            'prompt' => $generation->prompt,
            'size' => $generation->size,
            'quality' => $generation->quality,
            'reference_images' => $generation->reference_images,
            'metadata' => ['generation_id' => $generation->uuid],
            'image_url' => null,
            'image_url_expires_at' => null,
            'usage' => null,
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => '40.00',
                'reasoning_tokens' => '12.50',
            ],
            'error' => null,
            'created_at' => '2026-11-04T14:03:11Z',
            'started_at' => in_array($status, ['processing', 'succeeded', 'failed'], true) ? '2026-11-04T14:03:13Z' : null,
            'completed_at' => in_array($status, ['succeeded', 'failed'], true) ? '2026-11-04T14:03:29Z' : null,
        ];

        if ($status === 'succeeded') {
            $object['usage'] = self::USAGE;
            $object['image_url'] = 'https://pixelforge.test/images/'.$object['id'].'.png?signature=abc';
            $object['image_url_expires_at'] = now()->addDay()->toIso8601String();
        }

        if ($status === 'failed') {
            $object['error'] = ['code' => 'generation_failed', 'message' => 'The model could not produce an image for the prompt.'];
        }

        return array_replace($object, $overrides);
    }

    /**
     * @param  array<string, mixed>  $object
     * @return array<string, mixed>
     */
    protected function event(string $id, string $type, array $object): array
    {
        return [
            'id' => $id,
            'object' => 'event',
            'type' => $type,
            'created_at' => '2026-11-04T14:03:29Z',
            'data' => ['object' => $object],
        ];
    }

    /**
     * POST a webhook signed like Pixelforge does.
     *
     * @param  array<string, mixed>  $event
     */
    protected function postWebhook(array $event, ?string $signature = null, ?int $timestamp = null): TestResponse
    {
        $body = json_encode($event, JSON_THROW_ON_ERROR);
        $timestamp ??= now()->getTimestamp();
        $signature ??= 't='.$timestamp.',v1='.hash_hmac('sha256', "{$timestamp}.{$body}", self::WEBHOOK_SECRET);

        return $this->call('POST', route('webhooks.pixelforge'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PIXELFORGE_SIGNATURE' => $signature,
            'HTTP_PIXELFORGE_EVENT_ID' => $event['id'] ?? '',
            'HTTP_PIXELFORGE_DELIVERY_ATTEMPT' => '1',
        ], $body);
    }
}
