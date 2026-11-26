<?php

namespace Tests\Feature\Pixelforge;

use App\Enums\CreditTransactionType;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

class WebhookTest extends TestCase
{
    use PixelforgeFixtures, RefreshDatabase;

    private const BALANCE = 1_000_000_000;

    private Generation $generation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configurePixelforge();
        Storage::fake('public');
        Http::fake(['pixelforge.test/images/*' => Http::response('PNG', 200, ['Content-Type' => 'image/png'])]);

        $user = User::factory()->withBalance(self::BALANCE)->create();
        $this->generation = Generation::factory()->queued()->for($user)->create();
    }

    private function succeededEvent(string $eventId = 'evt_succeeded'): array
    {
        return $this->event($eventId, 'generation.succeeded', $this->generationObject($this->generation, 'succeeded'));
    }

    private function charges(): int
    {
        return $this->generation->user->creditTransactions()->where('type', CreditTransactionType::GenerationCharge)->count();
    }

    public function test_invalid_signatures_are_rejected(): void
    {
        $this->postWebhook($this->succeededEvent(), signature: 't=1,v1=deadbeef')->assertStatus(400);

        $old = now()->subMinutes(10)->getTimestamp();
        $this->postWebhook($this->succeededEvent(), timestamp: $old)->assertStatus(400);

        $this->assertSame(0, WebhookEvent::query()->count());
        $this->assertSame(GenerationStatus::Queued, $this->generation->fresh()->status);
    }

    public function test_ping_is_acknowledged_and_not_stored(): void
    {
        $this->postWebhook($this->event('evt_ping', 'ping', []))->assertNoContent();

        $this->assertSame(0, WebhookEvent::query()->count());
    }

    public function test_succeeded_event_records_the_exact_cost_and_charges_once(): void
    {
        $this->postWebhook($this->succeededEvent())->assertNoContent();

        $generation = $this->generation->fresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame(self::PROVIDER_COST_NANO, $generation->provider_cost_nano);
        $this->assertSame(self::CHARGED_NANO, $generation->charged_nano);
        $this->assertSame(6450, $generation->output_tokens);
        $this->assertSame(self::BALANCE - self::CHARGED_NANO, $generation->user->fresh()->balance_nano);
        $this->assertSame(1, $this->charges());
        $this->assertNotNull(WebhookEvent::query()->sole()->processed_at);

        // The image was downloaded so it outlives the signed URL.
        $this->assertSame("generations/{$generation->uuid}.png", $generation->image_path);
        Storage::disk('public')->assertExists($generation->image_path);
    }

    public function test_duplicate_deliveries_are_stored_and_charged_once(): void
    {
        $this->postWebhook($this->succeededEvent())->assertNoContent();
        $this->postWebhook($this->succeededEvent())->assertNoContent();

        $this->assertSame(1, WebhookEvent::query()->count());
        $this->assertSame(1, $this->charges());
        $this->assertSame(self::BALANCE - self::CHARGED_NANO, $this->generation->user->fresh()->balance_nano);
    }

    public function test_a_second_success_event_with_a_new_id_does_not_charge_again(): void
    {
        $this->postWebhook($this->succeededEvent('evt_a'))->assertNoContent();
        $this->postWebhook($this->succeededEvent('evt_b'))->assertNoContent();

        $this->assertSame(2, WebhookEvent::query()->count());
        $this->assertSame(1, $this->charges());
    }

    public function test_late_processing_event_does_not_move_a_generation_backwards(): void
    {
        $this->postWebhook($this->succeededEvent())->assertNoContent();
        $this->postWebhook($this->event('evt_processing', 'generation.processing', $this->generationObject($this->generation, 'processing')))
            ->assertNoContent();

        $this->assertSame(GenerationStatus::Succeeded, $this->generation->fresh()->status);
        $this->assertSame(1, $this->charges());
    }

    public function test_webhook_arriving_before_the_create_response_is_matched_by_uuid(): void
    {
        $generation = Generation::factory()->for($this->generation->user)->create(); // still "submitting", no provider id

        $object = $this->generationObject($generation, 'succeeded', ['id' => 'gen_EARLY']);
        $this->postWebhook($this->event('evt_early', 'generation.succeeded', $object))->assertNoContent();

        $generation->refresh();
        $this->assertSame('gen_EARLY', $generation->provider_id);
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame(self::CHARGED_NANO, $generation->charged_nano);
        $this->assertSame($generation->id, WebhookEvent::query()->sole()->generation_id);
    }

    public function test_failed_generations_are_not_charged(): void
    {
        $this->postWebhook($this->event('evt_failed', 'generation.failed', $this->generationObject($this->generation, 'failed')))
            ->assertNoContent();

        $generation = $this->generation->fresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame('generation_failed', $generation->error_code);
        $this->assertNull($generation->charged_nano);
        $this->assertSame(0, $this->charges());
        $this->assertSame(self::BALANCE, $generation->user->fresh()->balance_nano);

        // A late success can't resurrect it either.
        $this->postWebhook($this->succeededEvent())->assertNoContent();
        $this->assertSame(GenerationStatus::Failed, $generation->fresh()->status);
        $this->assertSame(0, $this->charges());
    }

    public function test_malformed_events_are_rejected(): void
    {
        $this->postWebhook(['type' => 'generation.succeeded'])->assertStatus(400);

        $this->assertSame(0, WebhookEvent::query()->count());
    }
}
