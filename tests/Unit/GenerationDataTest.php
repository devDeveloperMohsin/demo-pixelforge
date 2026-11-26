<?php

namespace Tests\Unit;

use App\Enums\GenerationStatus;
use App\Services\Pixelforge\Data\CreateGenerationRequest;
use App\Services\Pixelforge\Data\GenerationData;
use App\Services\Pixelforge\Exceptions\InvalidResponseException;
use PHPUnit\Framework\TestCase;

class GenerationDataTest extends TestCase
{
    public function test_parses_a_succeeded_generation(): void
    {
        $data = GenerationData::fromArray([
            'id' => 'gen_1',
            'status' => 'succeeded',
            'prompt' => 'A lighthouse',
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_images' => ['https://example.com/a.png'],
            'metadata' => ['generation_id' => 'uuid-1'],
            'image_url' => 'https://img.test/a.png',
            'image_url_expires_at' => '2026-11-05T14:03:29Z',
            'usage' => ['input_text_tokens' => 12, 'input_image_tokens' => 765, 'output_tokens' => 6450, 'reasoning_tokens' => 3184, 'total_tokens' => 10411],
            'rates' => ['input_text_tokens' => '5.00'],
            'error' => null,
            'created_at' => '2026-11-04T14:03:11Z',
            'started_at' => '2026-11-04T14:03:13Z',
            'completed_at' => '2026-11-04T14:03:29Z',
        ]);

        $this->assertSame(GenerationStatus::Succeeded, $data->status);
        $this->assertSame('uuid-1', $data->localUuid());
        $this->assertSame(6450, $data->usage['output_tokens']);
        $this->assertArrayNotHasKey('total_tokens', $data->usage);
        $this->assertSame('2026-11-04 14:03:29', $data->completedAt?->toDateTimeString());
    }

    public function test_rejects_objects_without_id_or_with_unknown_status(): void
    {
        foreach ([['status' => 'queued'], ['id' => 'gen_1', 'status' => 'exploded'], ['id' => 'gen_1', 'status' => 'submitting']] as $data) {
            try {
                GenerationData::fromArray($data);
                $this->fail('Expected an invalid generation object.');
            } catch (InvalidResponseException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_create_payload_only_contains_documented_parameters(): void
    {
        $request = new CreateGenerationRequest('A fox', '1024x1024', 'low', [], ['generation_id' => 'uuid-1']);

        $this->assertSame([
            'prompt' => 'A fox',
            'size' => '1024x1024',
            'quality' => 'low',
            'metadata' => ['generation_id' => 'uuid-1'],
        ], $request->toPayload());
    }
}
