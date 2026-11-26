<?php

namespace App\Jobs;

use App\Models\WebhookEvent;
use App\Services\Pixelforge\Concerns\LogsPixelforgeActivity;
use App\Services\Pixelforge\Data\WebhookEventData;
use App\Services\Pixelforge\GenerationSynchronizer;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Applies a stored webhook event to its generation.
 *
 * Safe to run more than once: an event is processed only until it has a
 * `processed_at`, and the synchronizer ignores updates that aren't newer.
 */
class ProcessWebhookEventJob implements ShouldBeUnique, ShouldQueue
{
    use LogsPixelforgeActivity, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 30, 120];

    public function __construct(public WebhookEvent $event)
    {
        $this->onQueue(config('pixelforge.queue'));
    }

    public function uniqueId(): string
    {
        return $this->event->event_id;
    }

    public function handle(GenerationSynchronizer $synchronizer): void
    {
        $event = $this->event->refresh();

        if ($event->processed_at !== null) {
            return;
        }

        try {
            $data = WebhookEventData::fromArray($event->payload);

            if (! $data->isGenerationEvent()) {
                $this->log()->info('Ignoring webhook event with no generation.', ['event_id' => $event->event_id, 'type' => $event->type]);
                $event->update(['processed_at' => now(), 'error' => null]);

                return;
            }

            $generation = $synchronizer->apply($data->generation(), 'webhook');

            $event->update([
                'generation_id' => $event->generation_id ?? $generation?->id,
                'processed_at' => now(),
                'error' => $generation === null ? 'No matching generation.' : null,
            ]);
        } catch (Throwable $e) {
            // Record why, then let the queue retry.
            $event->update(['error' => $e->getMessage()]);

            throw $e;
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->log()->error('Failed to process Pixelforge webhook event.', [
            'event_id' => $this->event->event_id,
            'type' => $this->event->type,
            'error' => $exception?->getMessage(),
        ]);
    }
}
