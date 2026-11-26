<?php

namespace App\Services\Pixelforge;

use App\Billing\CostCalculator;
use App\Billing\Credits;
use App\Enums\GenerationStatus;
use App\Jobs\DownloadGenerationImageJob;
use App\Models\Generation;
use App\Services\Pixelforge\Concerns\LogsPixelforgeActivity;
use App\Services\Pixelforge\Data\GenerationData;
use App\Services\Pixelforge\Exceptions\InvalidResponseException;
use Illuminate\Support\Facades\DB;

/**
 * Brings our `generations` row in line with what Pixelforge reports, whether
 * that report came from the create response, a webhook, or a poll.
 *
 * Pixelforge delivers events at least once and in any order, so this class is
 * the single place that enforces the rules:
 *  - a generation only ever moves forward (submitting -> queued -> processing
 *    -> succeeded/failed) and never leaves a final state;
 *  - the cost is computed from the reported usage and the rates fixed at
 *    creation, and the user is charged exactly once;
 *  - failed generations are never charged.
 */
class GenerationSynchronizer
{
    use LogsPixelforgeActivity;

    public function __construct(
        private readonly CostCalculator $calculator,
        private readonly Credits $credits,
    ) {}

    /**
     * Apply a Pixelforge generation object to the matching local generation.
     *
     * @param  string  $source  Where the data came from (for logs): "create", "webhook" or "poll".
     * @return Generation|null The updated generation, or null if it isn't one of ours.
     *
     * @throws InvalidResponseException When a succeeded generation has no usage.
     */
    public function apply(GenerationData $remote, string $source): ?Generation
    {
        [$generation, $settled] = DB::transaction(function () use ($remote, $source) {
            $generation = $this->findAndLock($remote);

            if ($generation === null) {
                $this->log()->warning('Pixelforge reported a generation we have no record of.', [
                    'provider_id' => $remote->id,
                    'generation_uuid' => $remote->localUuid(),
                    'source' => $source,
                ]);

                return [null, false];
            }

            $this->backfill($generation, $remote);
            $previous = $generation->status;
            $advanced = $this->advance($generation, $remote);
            $generation->last_synced_at = now();
            $generation->save();

            if ($advanced && $generation->status === GenerationStatus::Succeeded) {
                $this->credits->chargeForGeneration($generation);
            }

            $this->log()->info($advanced ? 'Generation status changed.' : 'Generation update ignored (not newer).', [
                'generation_uuid' => $generation->uuid,
                'provider_id' => $generation->provider_id,
                'from' => $previous->value,
                'to' => $generation->status->value,
                'reported' => $remote->status->value,
                'source' => $source,
                'charged_nano' => $generation->charged_nano,
            ]);

            return [$generation, $advanced && $generation->status === GenerationStatus::Succeeded];
        });

        if ($settled) {
            DownloadGenerationImageJob::dispatch($generation);
        }

        return $generation;
    }

    /**
     * Fail a generation that Pixelforge never accepted (it was rejected at
     * submission, or we gave up retrying). Nothing was billed, so nothing is
     * charged, and its reserved credits are released.
     */
    public function failSubmission(Generation $generation, string $code, string $message): void
    {
        DB::transaction(function () use ($generation, $code, $message) {
            $locked = Generation::query()->lockForUpdate()->find($generation->id);

            // A webhook may have beaten us to it; never overwrite real progress.
            if ($locked === null || $locked->status !== GenerationStatus::Submitting) {
                return;
            }

            $locked->forceFill([
                'status' => GenerationStatus::Failed,
                'error_code' => $code,
                'error_message' => $message,
                'completed_at' => now(),
            ])->save();

            $generation->setRawAttributes($locked->getAttributes(), true);
        });

        $this->log()->notice('Generation failed before Pixelforge accepted it.', [
            'generation_uuid' => $generation->uuid,
            'code' => $code,
            'message' => $message,
        ]);
    }

    /**
     * Find our row by the uuid we put in the metadata (works even before we
     * know the Pixelforge id), falling back to the Pixelforge id.
     */
    private function findAndLock(GenerationData $remote): ?Generation
    {
        $uuid = $remote->localUuid();

        if ($uuid !== null) {
            $generation = Generation::query()->where('uuid', $uuid)->lockForUpdate()->first();

            if ($generation !== null) {
                return $generation;
            }
        }

        return Generation::query()->where('provider_id', $remote->id)->lockForUpdate()->first();
    }

    /**
     * Fill in facts that don't depend on event order.
     */
    private function backfill(Generation $generation, GenerationData $remote): void
    {
        $generation->provider_id ??= $remote->id;
        $generation->submitted_at ??= $remote->createdAt ?? now();
        $generation->started_at ??= $remote->startedAt;

        // Pixelforge's rates are fixed when the generation is created and are
        // what it actually bills, so they replace the ones we estimated with.
        if ($remote->rates !== []) {
            $generation->rates = $remote->rates;
        }
    }

    /**
     * Move the generation to the reported status if that is a step forward.
     *
     * @return bool Whether the status changed.
     *
     * @throws InvalidResponseException
     */
    private function advance(Generation $generation, GenerationData $remote): bool
    {
        if ($generation->isFinal() || $remote->status->rank() <= $generation->status->rank()) {
            return false;
        }

        match ($remote->status) {
            GenerationStatus::Succeeded => $this->settle($generation, $remote),
            GenerationStatus::Failed => $generation->forceFill([
                'error_code' => $remote->errorCode ?? 'generation_failed',
                'error_message' => $remote->errorMessage ?? 'The image could not be generated.',
                'completed_at' => $remote->completedAt ?? now(),
            ]),
            default => null,
        };

        $generation->status = $remote->status;

        return true;
    }

    /**
     * Record usage, provider cost and the user's charge for a succeeded generation.
     *
     * @throws InvalidResponseException
     */
    private function settle(Generation $generation, GenerationData $remote): void
    {
        if ($remote->usage === null) {
            throw new InvalidResponseException(
                "Succeeded generation [{$remote->id}] has no usage.",
                'missing_usage',
            );
        }

        $rates = $remote->rates !== [] ? $remote->rates : (array) $generation->rates;
        $providerCost = $this->calculator->providerCost($remote->usage, $rates);

        $generation->forceFill([
            ...$remote->usage,
            'provider_cost_nano' => $providerCost,
            'charged_nano' => $this->calculator->charge($providerCost, $generation->markup_bps),
            'image_url' => $remote->imageUrl,
            'image_url_expires_at' => $remote->imageUrlExpiresAt,
            'completed_at' => $remote->completedAt ?? now(),
            'settled_at' => now(),
        ]);
    }
}
