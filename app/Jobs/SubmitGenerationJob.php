<?php

namespace App\Jobs;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Services\Pixelforge\Concerns\LogsPixelforgeActivity;
use App\Services\Pixelforge\Data\CreateGenerationRequest;
use App\Services\Pixelforge\Exceptions\AuthenticationException;
use App\Services\Pixelforge\Exceptions\InvalidRequestException;
use App\Services\Pixelforge\Exceptions\PixelforgeException;
use App\Services\Pixelforge\Exceptions\RateLimitException;
use App\Services\Pixelforge\GenerationService;
use App\Services\Pixelforge\GenerationSynchronizer;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Sends one of our generations to Pixelforge.
 *
 * Temporary rejections (rate limit, concurrency limit, overload, network
 * errors) are retried with backoff, respecting Retry-After, until the retry
 * window in config runs out. Every attempt reuses the generation's uuid as the
 * Idempotency-Key, so a retry can never create or bill a second image.
 * Permanent rejections fail the generation right away, free of charge.
 */
class SubmitGenerationJob implements ShouldBeUnique, ShouldQueue
{
    use LogsPixelforgeActivity, Queueable;

    /** Unlimited attempts; the retry window ({@see retryUntil()}) is the limit. */
    public int $tries = 0;

    /** Delay before retrying after an unexpected (non-Pixelforge) error. */
    public int $backoff = 10;

    public function __construct(public Generation $generation)
    {
        $this->onQueue(config('pixelforge.queue'));
    }

    /**
     * One submit job per generation at a time.
     */
    public function uniqueId(): string
    {
        return (string) $this->generation->id;
    }

    public function uniqueFor(): int
    {
        return (int) config('pixelforge.submit.retry_for_seconds');
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addSeconds((int) config('pixelforge.submit.retry_for_seconds'));
    }

    public function handle(GenerationService $generations, GenerationSynchronizer $synchronizer): void
    {
        $generation = $this->generation->refresh();

        // A webhook or an earlier attempt may already have moved it on.
        if ($generation->status !== GenerationStatus::Submitting) {
            return;
        }

        $generation->increment('submit_attempts');

        try {
            $remote = $generations->create(CreateGenerationRequest::fromGeneration($generation), $generation->uuid);
            $synchronizer->apply($remote, 'create');
        } catch (PixelforgeException $e) {
            if ($e->isRetryable()) {
                $delay = $this->backoffFor($e, $generation->submit_attempts);

                $this->log()->notice('Pixelforge submission deferred; will retry.', [
                    'generation_uuid' => $generation->uuid,
                    'attempt' => $generation->submit_attempts,
                    'code' => $e->errorCode,
                    'retry_in_seconds' => $delay,
                ]);

                $this->release($delay);

                return;
            }

            $synchronizer->failSubmission($generation, $e->errorCode ?? 'submission_failed', $this->messageFor($e));
        }
    }

    /**
     * Called when the retry window runs out or an unexpected error escapes.
     */
    public function failed(?Throwable $exception): void
    {
        $this->log()->error('Giving up submitting generation to Pixelforge.', [
            'generation_uuid' => $this->generation->uuid,
            'error' => $exception?->getMessage(),
        ]);

        app(GenerationSynchronizer::class)->failSubmission(
            $this->generation,
            'submission_timeout',
            'Pixelforge is busy right now and the image could not be started. You were not charged; please try again.',
        );
    }

    /**
     * Seconds to wait before the next attempt: exponential backoff, never
     * sooner than Pixelforge's Retry-After, capped at the configured maximum.
     */
    private function backoffFor(PixelforgeException $e, int $attempt): int
    {
        $exponential = (int) config('pixelforge.submit.base_backoff_seconds') * (2 ** max(0, $attempt - 1));
        $delay = max($e->retryAfter ?? 0, $exponential);

        return min($delay, (int) config('pixelforge.submit.max_backoff_seconds'));
    }

    /**
     * A message the user can act on, shown on the failed generation.
     */
    private function messageFor(PixelforgeException $e): string
    {
        return match (true) {
            $e->errorCode === InvalidRequestException::CONTENT_POLICY => 'This prompt was rejected by the content policy. You were not charged.',
            $e instanceof RateLimitException && $e->isDailyLimit() => 'The daily image limit has been reached. Please try again after midnight UTC. You were not charged.',
            $e instanceof AuthenticationException => 'Image generation is temporarily unavailable. You were not charged; please try again later.',
            default => "Pixelforge rejected this request: {$e->getMessage()} You were not charged.",
        };
    }
}
