<?php

namespace App\Services\Pixelforge\Data;

use App\Services\Pixelforge\Exceptions\InvalidResponseException;

/**
 * The envelope of a Pixelforge webhook event.
 */
final readonly class WebhookEventData
{
    public const PING = 'ping';

    /**
     * @param  array<string, mixed>  $object  `data.object`: the full generation at the moment of the event.
     */
    public function __construct(
        public string $id,
        public string $type,
        public ?string $createdAt,
        public array $object,
    ) {}

    /**
     * @param  array<string, mixed>  $payload  The decoded request body.
     *
     * @throws InvalidResponseException When the envelope has no id or type.
     */
    public static function fromArray(array $payload): self
    {
        if (! is_string($payload['id'] ?? null) || ! is_string($payload['type'] ?? null)) {
            throw new InvalidResponseException('Webhook event has no id or type.', 'invalid_webhook_event');
        }

        return new self(
            id: $payload['id'],
            type: $payload['type'],
            createdAt: is_string($payload['created_at'] ?? null) ? $payload['created_at'] : null,
            object: is_array($payload['data']['object'] ?? null) ? $payload['data']['object'] : [],
        );
    }

    public function isPing(): bool
    {
        return $this->type === self::PING;
    }

    /**
     * Whether this is a `generation.*` event carrying a generation object.
     */
    public function isGenerationEvent(): bool
    {
        return str_starts_with($this->type, 'generation.') && $this->object !== [];
    }

    /**
     * The Pixelforge generation id (gen_...) the event is about, if any.
     */
    public function generationId(): ?string
    {
        return is_string($this->object['id'] ?? null) ? $this->object['id'] : null;
    }

    /**
     * @throws InvalidResponseException When the embedded object isn't a valid generation.
     */
    public function generation(): GenerationData
    {
        return GenerationData::fromArray($this->object);
    }
}
