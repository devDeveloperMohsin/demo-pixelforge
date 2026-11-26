<?php

namespace App\Services\Pixelforge\Data;

use App\Models\Generation;

/**
 * Parameters for `POST /v1/generations`.
 *
 * Pixelforge rejects unknown parameters, so {@see toPayload()} only ever
 * sends the documented ones.
 */
final readonly class CreateGenerationRequest
{
    /**
     * @param  list<string>  $referenceImages  At most 4 http(s) URLs.
     * @param  array<string, string>  $metadata  Echoed back on the generation and in every webhook.
     */
    public function __construct(
        public string $prompt,
        public string $size,
        public string $quality,
        public array $referenceImages = [],
        public array $metadata = [],
    ) {}

    /**
     * Build the request for one of our generations. Our uuid goes into the
     * metadata so webhooks can be matched to the row even if they arrive
     * before the create response does.
     */
    public static function fromGeneration(Generation $generation): self
    {
        return new self(
            prompt: $generation->prompt,
            size: $generation->size,
            quality: $generation->quality,
            referenceImages: $generation->reference_images,
            metadata: ['generation_id' => $generation->uuid],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        $payload = [
            'prompt' => $this->prompt,
            'size' => $this->size,
            'quality' => $this->quality,
        ];

        if ($this->referenceImages !== []) {
            $payload['reference_images'] = $this->referenceImages;
        }

        if ($this->metadata !== []) {
            $payload['metadata'] = $this->metadata;
        }

        return $payload;
    }
}
