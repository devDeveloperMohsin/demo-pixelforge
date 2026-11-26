<?php

namespace Tests\Feature\Pixelforge;

use App\Enums\GenerationStatus;
use App\Jobs\SubmitGenerationJob;
use App\Models\Generation;
use App\Services\Pixelforge\GenerationService;
use App\Services\Pixelforge\GenerationSynchronizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

class SubmitGenerationJobTest extends TestCase
{
    use PixelforgeFixtures, RefreshDatabase;

    private Generation $generation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configurePixelforge();
        Http::preventStrayRequests();
        $this->generation = Generation::factory()->create(['provider_id' => null]);
    }

    private function runJob(SubmitGenerationJob $job): SubmitGenerationJob
    {
        $job->withFakeQueueInteractions()->handle(app(GenerationService::class), app(GenerationSynchronizer::class));

        return $job;
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function errorResponse(int $status, string $code, array $headers = []): mixed
    {
        return Http::response(['error' => ['type' => 'x', 'code' => $code, 'message' => "Simulated {$code}."]], $status, $headers);
    }

    public function test_accepted_generation_is_queued_with_its_provider_id(): void
    {
        Http::fake(['*/generations' => Http::response($this->generationObject($this->generation, 'queued', ['id' => 'gen_NEW']), 202)]);

        $this->runJob(new SubmitGenerationJob($this->generation))->assertNotReleased();

        $generation = $this->generation->fresh();
        $this->assertSame(GenerationStatus::Queued, $generation->status);
        $this->assertSame('gen_NEW', $generation->provider_id);
        $this->assertSame(1, $generation->submit_attempts);
        $this->assertNotNull($generation->submitted_at);

        Http::assertSent(fn (Request $request) => $request->hasHeader('Idempotency-Key', $this->generation->uuid)
            && $request['metadata'] === ['generation_id' => $this->generation->uuid]);
    }

    public function test_concurrency_limit_releases_the_job_respecting_retry_after(): void
    {
        Http::fake(['*' => $this->errorResponse(429, 'concurrency_limit_exceeded', ['Retry-After' => '5'])]);

        $this->runJob(new SubmitGenerationJob($this->generation))->assertReleased(delay: 5);

        $this->assertSame(GenerationStatus::Submitting, $this->generation->fresh()->status);
    }

    public function test_overload_backs_off_exponentially(): void
    {
        Http::fake(['*' => $this->errorResponse(503, 'overloaded', ['Retry-After' => '2'])]);
        $this->generation->update(['submit_attempts' => 3]);

        // 4th attempt: 2s * 2^3 = 16s, more than Retry-After.
        $this->runJob(new SubmitGenerationJob($this->generation))->assertReleased(delay: 16);
    }

    public function test_retries_reuse_the_same_idempotency_key(): void
    {
        Http::fakeSequence('*/generations')
            ->push(['error' => ['code' => 'overloaded', 'message' => 'Busy']], 503, ['Retry-After' => '2'])
            ->push($this->generationObject($this->generation, 'queued'), 202);

        $this->runJob(new SubmitGenerationJob($this->generation))->assertReleased();
        $this->runJob(new SubmitGenerationJob($this->generation))->assertNotReleased();

        Http::assertSentCount(2);
        $keys = Http::recorded()->map(fn ($pair) => $pair[0]->header('Idempotency-Key')[0])->unique();
        $this->assertSame([$this->generation->uuid], $keys->values()->all());
        $this->assertSame(GenerationStatus::Queued, $this->generation->fresh()->status);
    }

    public function test_content_policy_rejection_fails_the_generation_for_free(): void
    {
        Http::fake(['*' => $this->errorResponse(400, 'content_policy_violation')]);

        $this->runJob(new SubmitGenerationJob($this->generation))->assertNotReleased();

        $generation = $this->generation->fresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame('content_policy_violation', $generation->error_code);
        $this->assertStringContainsString('content policy', $generation->error_message);
        $this->assertNull($generation->charged_nano);
    }

    public function test_daily_limit_fails_the_generation(): void
    {
        Http::fake(['*' => $this->errorResponse(429, 'daily_limit_exceeded')]);

        $this->runJob(new SubmitGenerationJob($this->generation))->assertNotReleased();

        $this->assertSame('daily_limit_exceeded', $this->generation->fresh()->error_code);
    }

    public function test_giving_up_marks_the_generation_failed(): void
    {
        (new SubmitGenerationJob($this->generation))->failed(null);

        $generation = $this->generation->fresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame('submission_timeout', $generation->error_code);
    }

    public function test_already_accepted_generations_are_not_resubmitted(): void
    {
        Http::fake();
        $this->generation->update(['status' => GenerationStatus::Processing, 'provider_id' => 'gen_X']);

        $this->runJob(new SubmitGenerationJob($this->generation));

        Http::assertNothingSent();
    }
}
