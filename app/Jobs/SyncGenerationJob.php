<?php

namespace App\Jobs;

use App\Models\Generation;
use App\Services\Pixelforge\Concerns\LogsPixelforgeActivity;
use App\Services\Pixelforge\Exceptions\PixelforgeException;
use App\Services\Pixelforge\GenerationService;
use App\Services\Pixelforge\GenerationSynchronizer;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Polls Pixelforge for a generation's current state.
 *
 * This is the fallback for webhooks that never arrive: webhook delivery is
 * not guaranteed, but `GET /v1/generations/{id}` always tells the truth.
 */
class SyncGenerationJob implements ShouldBeUnique, ShouldQueue
{
    use LogsPixelforgeActivity, Queueable;

    public int $tries = 3;

    /** Don't queue more than one poll per generation per minute. */
    public int $uniqueFor = 60;

    public function __construct(public Generation $generation)
    {
        $this->onQueue(config('pixelforge.queue'));
    }

    public function uniqueId(): string
    {
        return (string) $this->generation->id;
    }

    public function handle(GenerationService $generations, GenerationSynchronizer $synchronizer): void
    {
        $generation = $this->generation->refresh();

        if ($generation->isFinal() || $generation->provider_id === null) {
            return;
        }

        try {
            $synchronizer->apply($generations->retrieve($generation->provider_id), 'poll');
        } catch (PixelforgeException $e) {
            if ($e->isRetryable() && $this->attempts() < $this->tries) {
                $this->release($e->retryAfter ?? 10);

                return;
            }

            // The next scheduled sync will try again; nothing else to do now.
            $this->log()->error('Could not poll generation from Pixelforge.', [
                'generation_uuid' => $generation->uuid,
                'provider_id' => $generation->provider_id,
                'code' => $e->errorCode,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
