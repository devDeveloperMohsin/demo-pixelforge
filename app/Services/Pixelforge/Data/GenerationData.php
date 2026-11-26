<?php

namespace App\Services\Pixelforge\Data;

use App\Enums\GenerationStatus;
use App\Services\Pixelforge\Exceptions\InvalidResponseException;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * A Pixelforge "generation" object, as returned by the API and embedded in
 * webhook events (`data.object`).
 */
final readonly class GenerationData
{
    public const USAGE_KEYS = ['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'];

    /**
     * @param  list<string>  $referenceImages
     * @param  array<string, string>  $metadata
     * @param  array{input_text_tokens: int, input_image_tokens: int, output_tokens: int, reasoning_tokens: int}|null  $usage  Null until succeeded.
     * @param  array<string, string>  $rates  USD per 1M tokens, fixed when the generation was created.
     */
    public function __construct(
        public string $id,
        public GenerationStatus $status,
        public string $prompt,
        public string $size,
        public string $quality,
        public array $referenceImages,
        public array $metadata,
        public ?string $imageUrl,
        public ?CarbonImmutable $imageUrlExpiresAt,
        public ?array $usage,
        public array $rates,
        public ?string $errorCode,
        public ?string $errorMessage,
        public ?CarbonImmutable $createdAt,
        public ?CarbonImmutable $startedAt,
        public ?CarbonImmutable $completedAt,
    ) {}

    /**
     * Build from the decoded JSON object.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidResponseException When required fields are missing or malformed.
     */
    public static function fromArray(array $data): self
    {
        $id = $data['id'] ?? null;
        $status = is_string($data['status'] ?? null) ? GenerationStatus::tryFrom($data['status']) : null;

        // "submitting" is our own local state; Pixelforge never reports it.
        if (! is_string($id) || $status === null || $status === GenerationStatus::Submitting) {
            throw new InvalidResponseException('Pixelforge generation object has no valid id or status.', 'invalid_generation_object');
        }

        $usage = null;

        if (is_array($data['usage'] ?? null)) {
            $usage = [];

            foreach (self::USAGE_KEYS as $key) {
                $usage[$key] = (int) ($data['usage'][$key] ?? 0);
            }
        }

        return new self(
            id: $id,
            status: $status,
            prompt: (string) ($data['prompt'] ?? ''),
            size: (string) ($data['size'] ?? ''),
            quality: (string) ($data['quality'] ?? ''),
            referenceImages: array_values(array_filter((array) ($data['reference_images'] ?? []), 'is_string')),
            metadata: array_map('strval', (array) ($data['metadata'] ?? [])),
            imageUrl: is_string($data['image_url'] ?? null) ? $data['image_url'] : null,
            imageUrlExpiresAt: self::date($data['image_url_expires_at'] ?? null),
            usage: $usage,
            rates: array_map('strval', (array) ($data['rates'] ?? [])),
            errorCode: is_string($data['error']['code'] ?? null) ? $data['error']['code'] : null,
            errorMessage: is_string($data['error']['message'] ?? null) ? $data['error']['message'] : null,
            createdAt: self::date($data['created_at'] ?? null),
            startedAt: self::date($data['started_at'] ?? null),
            completedAt: self::date($data['completed_at'] ?? null),
        );
    }

    /**
     * Our own generation uuid, which we send as `metadata.generation_id`.
     */
    public function localUuid(): ?string
    {
        return $this->metadata['generation_id'] ?? null;
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->utc();
        } catch (Throwable) {
            return null;
        }
    }
}
