<?php

namespace App\Actions\Generations;

use App\Billing\CostCalculator;
use App\Enums\GenerationStatus;
use App\Exceptions\InsufficientCreditsException;
use App\Jobs\SubmitGenerationJob;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge\PricingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Records a new generation request for a user: prices it, makes sure they can
 * afford the worst case, saves it in the `submitting` state and queues its
 * submission to Pixelforge.
 */
class CreateGeneration
{
    public function __construct(
        private readonly PricingService $pricing,
        private readonly CostCalculator $calculator,
    ) {}

    /**
     * @param  list<string>  $referenceImages
     *
     * @throws InsufficientCreditsException
     */
    public function handle(User $user, string $prompt, string $size, string $quality, array $referenceImages): Generation
    {
        $pricing = $this->pricing->get();
        $markupBps = (int) config('pixelforge.markup_bps');

        $estimate = $this->calculator->estimate(
            $prompt,
            $size,
            $quality,
            count($referenceImages),
            $pricing['rates'],
            $pricing['tokens'],
            $markupBps,
        );

        $generation = DB::transaction(function () use ($user, $prompt, $size, $quality, $referenceImages, $pricing, $markupBps, $estimate) {
            // Lock the user so two concurrent submissions can't both spend the same credits.
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            $available = $locked->availableBalanceNano();

            if ($available < $estimate->chargeMaxNano) {
                throw new InsufficientCreditsException($estimate->chargeMaxNano, $available);
            }

            return $locked->generations()->create([
                'uuid' => (string) Str::uuid(),
                'prompt' => $prompt,
                'size' => $size,
                'quality' => $quality,
                'reference_images' => $referenceImages,
                'status' => GenerationStatus::Submitting,
                'rates' => $pricing['rates'],
                'markup_bps' => $markupBps,
                'estimated_provider_cost_nano' => $estimate->providerCostNano,
                'estimated_charge_nano' => $estimate->chargeNano,
                'max_charge_nano' => $estimate->chargeMaxNano,
            ]);
        });

        // Sending to Pixelforge happens in the background so the user isn't
        // kept waiting on retries for rate limits or overloads.
        SubmitGenerationJob::dispatch($generation);

        return $generation;
    }
}
