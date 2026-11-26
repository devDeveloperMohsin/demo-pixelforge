<?php

namespace Tests\Feature\Pixelforge;

use App\Enums\CreditTransactionType;
use App\Enums\GenerationStatus;
use App\Jobs\ProcessWebhookEventJob;
use App\Jobs\SubmitGenerationJob;
use App\Jobs\SyncGenerationJob;
use App\Models\Generation;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

class SyncCommandTest extends TestCase
{
    use PixelforgeFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configurePixelforge();
    }

    public function test_it_queues_polls_and_stuck_work(): void
    {
        Queue::fake();

        $stale = Generation::factory()->processing()->create(['last_synced_at' => now()->subMinutes(10)]);
        Generation::factory()->processing()->create(['last_synced_at' => now()]);
        Generation::factory()->succeeded()->create(['last_synced_at' => now()->subMinutes(10)]);
        $stuck = Generation::factory()->create();
        $stuck->forceFill(['updated_at' => now()->subMinutes(10)])->saveQuietly();
        $event = WebhookEvent::factory()->create(['received_at' => now()->subMinutes(10)]);

        $this->artisan('pixelforge:sync')->assertSuccessful();

        Queue::assertPushed(SyncGenerationJob::class, 1);
        Queue::assertPushed(SyncGenerationJob::class, fn ($job) => $job->generation->is($stale));
        Queue::assertPushed(SubmitGenerationJob::class, fn ($job) => $job->generation->is($stuck));
        Queue::assertPushed(ProcessWebhookEventJob::class, fn ($job) => $job->event->is($event));
    }

    public function test_polling_settles_a_generation_whose_webhook_was_lost(): void
    {
        Storage::fake('public');
        $generation = Generation::factory()->processing()->create();
        Http::fake([
            '*/generations/*' => Http::response($this->generationObject($generation, 'succeeded')),
            'pixelforge.test/images/*' => Http::response('PNG', 200, ['Content-Type' => 'image/png']),
        ]);

        SyncGenerationJob::dispatchSync($generation);

        $generation->refresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame(self::CHARGED_NANO, $generation->charged_nano);
        $this->assertNotNull($generation->last_synced_at);
        $this->assertSame(1, $generation->user->creditTransactions()->where('type', CreditTransactionType::GenerationCharge)->count());
    }
}
