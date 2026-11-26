<?php

namespace App\Services\Pixelforge;

use App\Enums\GenerationStatus;
use App\Services\Pixelforge\Concerns\LogsPixelforgeActivity;
use App\Services\Pixelforge\Data\CreateGenerationRequest;
use App\Services\Pixelforge\Data\GenerationData;
use App\Services\Pixelforge\Exceptions\PixelforgeException;

/**
 * The generations endpoints: create, retrieve and list.
 */
class GenerationService
{
    use LogsPixelforgeActivity;

    public function __construct(private readonly PixelforgeClient $client) {}

    /**
     * Submit a generation. Pixelforge accepts it in the `queued` status.
     *
     * The idempotency key makes this safe to retry: the same key and
     * parameters return the original generation (as it is now) instead of
     * creating and billing a new one.
     *
     * @throws PixelforgeException
     */
    public function create(CreateGenerationRequest $request, string $idempotencyKey): GenerationData
    {
        $response = $this->client->post('generations', $request->toPayload(), [
            'Idempotency-Key' => $idempotencyKey,
        ]);

        $generation = GenerationData::fromArray((array) $response->json());

        $this->log()->info('Pixelforge accepted generation.', [
            'generation_uuid' => $idempotencyKey,
            'provider_id' => $generation->id,
            'status' => $generation->status->value,
            'replayed' => $response->header('Idempotent-Replayed') === 'true',
        ]);

        return $generation;
    }

    /**
     * Fetch the current state of a generation. Used as the fallback when a
     * webhook doesn't arrive.
     *
     * @param  string  $providerId  The Pixelforge id (gen_...).
     *
     * @throws PixelforgeException
     */
    public function retrieve(string $providerId): GenerationData
    {
        $response = $this->client->get('generations/'.rawurlencode($providerId));

        return GenerationData::fromArray((array) $response->json());
    }

    /**
     * List generations, newest first, with cursor pagination.
     *
     * @param  int  $limit  1 to 100.
     * @return array{data: list<GenerationData>, has_more: bool, next_cursor: string|null}
     *
     * @throws PixelforgeException
     */
    public function list(?GenerationStatus $status = null, int $limit = 20, ?string $cursor = null): array
    {
        $response = $this->client->get('generations', array_filter([
            'limit' => max(1, min(100, $limit)),
            'status' => $status?->value,
            'cursor' => $cursor,
        ]));

        return [
            'data' => array_map(
                fn (array $item) => GenerationData::fromArray($item),
                array_values((array) $response->json('data')),
            ),
            'has_more' => (bool) $response->json('has_more'),
            'next_cursor' => $response->json('next_cursor'),
        ];
    }
}
