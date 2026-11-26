<?php

namespace App\Console\Commands;

use App\Enums\GenerationStatus;
use App\Jobs\ProcessWebhookEventJob;
use App\Jobs\SubmitGenerationJob;
use App\Jobs\SyncGenerationJob;
use App\Models\Generation;
use App\Models\WebhookEvent;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Safety net for anything the normal flow missed. Runs every minute:
 *  - polls in-flight generations we haven't heard about recently (lost webhooks);
 *  - re-queues generations stuck before submission (e.g. the queue was down);
 *  - re-queues stored webhook events that were never processed.
 *
 * Every job involved is idempotent and unique per record, so running this
 * more often than needed is harmless.
 */
#[Signature('pixelforge:sync {--limit=50 : Maximum records of each kind to queue}')]
#[Description('Poll stale Pixelforge generations and re-queue stuck work')]
class SyncPixelforgeGenerations extends Command
{
    /** How long a record may sit untouched before it's considered stuck. */
    private const STUCK_AFTER_SECONDS = 120;

    public function handle(): int
    {
        $limit = (int) $this->option('limit');
        $stuckBefore = now()->subSeconds(self::STUCK_AFTER_SECONDS);

        $stale = Generation::query()
            ->stale((int) config('pixelforge.sync.stale_after_seconds'))
            ->limit($limit)
            ->get();
        $stale->each(fn (Generation $generation) => SyncGenerationJob::dispatch($generation));

        $unsubmitted = Generation::query()
            ->where('status', GenerationStatus::Submitting)
            ->where('updated_at', '<', $stuckBefore)
            ->limit($limit)
            ->get();
        $unsubmitted->each(fn (Generation $generation) => SubmitGenerationJob::dispatch($generation));

        $unprocessed = WebhookEvent::query()
            ->whereNull('processed_at')
            ->where('received_at', '<', $stuckBefore)
            ->limit($limit)
            ->get();
        $unprocessed->each(fn (WebhookEvent $event) => ProcessWebhookEventJob::dispatch($event));

        $this->components->info(sprintf(
            'Queued %d poll(s), %d submission(s) and %d webhook event(s).',
            $stale->count(),
            $unsubmitted->count(),
            $unprocessed->count(),
        ));

        return self::SUCCESS;
    }
}
