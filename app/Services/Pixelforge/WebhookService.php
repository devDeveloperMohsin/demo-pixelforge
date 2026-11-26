<?php

namespace App\Services\Pixelforge;

use App\Jobs\ProcessWebhookEventJob;
use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Services\Pixelforge\Concerns\LogsPixelforgeActivity;
use App\Services\Pixelforge\Data\WebhookEventData;
use App\Services\Pixelforge\Exceptions\InvalidResponseException;
use App\Services\Pixelforge\Exceptions\InvalidSignatureException;
use Illuminate\Http\Request;
use JsonException;

/**
 * Receives Pixelforge webhooks: verifies them, stores each event once, and
 * hands new events to a queued job.
 *
 * Pixelforge counts any 2xx within 10 seconds as delivered, so nothing slow
 * happens here. Deduplication is done by inserting the event id into a
 * unique column: a repeated delivery simply inserts nothing.
 */
class WebhookService
{
    use LogsPixelforgeActivity;

    public const ACCEPTED = 'accepted';

    public const DUPLICATE = 'duplicate';

    public const PING = 'ping';

    public function __construct(private readonly WebhookSignatureVerifier $verifier) {}

    /**
     * @return string One of {@see ACCEPTED}, {@see DUPLICATE} or {@see PING}.
     *
     * @throws InvalidSignatureException When the request isn't genuinely from Pixelforge.
     * @throws InvalidResponseException When the body isn't a valid event.
     */
    public function handle(Request $request): string
    {
        // Verify against the raw body, before any JSON decoding.
        $payload = $request->getContent();
        $this->verifier->verify($payload, $request->header('Pixelforge-Signature'));

        $event = WebhookEventData::fromArray($this->decode($payload));
        $context = [
            'event_id' => $event->id,
            'type' => $event->type,
            'provider_id' => $event->generationId(),
            'delivery_attempt' => (int) $request->header('Pixelforge-Delivery-Attempt', '1'),
        ];

        if ($event->isPing()) {
            $this->log()->info('Received Pixelforge test event.', $context);

            return self::PING;
        }

        $inserted = WebhookEvent::query()->insertOrIgnore([
            'event_id' => $event->id,
            'type' => $event->type,
            'provider_generation_id' => $event->generationId(),
            'generation_id' => $this->localGenerationId($event),
            'payload' => $payload,
            'delivery_attempt' => $context['delivery_attempt'],
            'received_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($inserted === 0) {
            $this->log()->info('Ignored duplicate Pixelforge webhook.', $context);

            return self::DUPLICATE;
        }

        $stored = WebhookEvent::query()->where('event_id', $event->id)->firstOrFail();
        ProcessWebhookEventJob::dispatch($stored);

        $this->log()->info('Accepted Pixelforge webhook.', $context);

        return self::ACCEPTED;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws InvalidResponseException
     */
    private function decode(string $payload): array
    {
        try {
            $decoded = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidResponseException('Webhook body is not valid JSON.', 'invalid_json', previous: $e);
        }

        if (! is_array($decoded)) {
            throw new InvalidResponseException('Webhook body is not a JSON object.', 'invalid_json');
        }

        return $decoded;
    }

    /**
     * Link the event to our generation when we can already tell which it is.
     */
    private function localGenerationId(WebhookEventData $event): ?int
    {
        $uuid = $event->object['metadata']['generation_id'] ?? null;

        if (! is_string($uuid) && $event->generationId() === null) {
            return null;
        }

        return Generation::query()
            ->when(
                is_string($uuid),
                fn ($query) => $query->where('uuid', $uuid),
                fn ($query) => $query->where('provider_id', $event->generationId()),
            )
            ->value('id');
    }
}
