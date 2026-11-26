<?php

namespace App\Jobs;

use App\Models\Generation;
use App\Services\Pixelforge\Concerns\LogsPixelforgeActivity;
use App\Services\Pixelforge\ImageStorageService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Downloads a finished image so it outlives Pixelforge's 24-hour signed URL.
 */
class DownloadGenerationImageJob implements ShouldQueue
{
    use LogsPixelforgeActivity, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public function __construct(public Generation $generation)
    {
        $this->onQueue(config('pixelforge.queue'));
    }

    public function handle(ImageStorageService $images): void
    {
        $images->store($this->generation->refresh());
    }

    /**
     * Not fatal: the image is still shown from Pixelforge's URL until it expires.
     */
    public function failed(?Throwable $exception): void
    {
        $this->log()->warning('Could not store generated image; falling back to the Pixelforge URL.', [
            'generation_uuid' => $this->generation->uuid,
            'error' => $exception?->getMessage(),
        ]);
    }
}
