<?php

namespace Database\Factories;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Generation>
 */
class GenerationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'uuid' => (string) Str::uuid(),
            'prompt' => fake()->sentence(10),
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'status' => GenerationStatus::Submitting,
            'markup_bps' => 2500,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function rates(): array
    {
        return [
            'input_text_tokens' => '5.00',
            'input_image_tokens' => '10.00',
            'output_tokens' => '40.00',
            'reasoning_tokens' => '12.50',
        ];
    }

    public function queued(): static
    {
        return $this->state(fn () => [
            'status' => GenerationStatus::Queued,
            'provider_id' => 'gen_'.Str::upper(Str::random(26)),
            'rates' => $this->rates(),
            'estimated_provider_cost_nano' => 50_000_000,
            'estimated_charge_nano' => 62_500_000,
            'max_charge_nano' => 80_000_000,
        ]);
    }

    public function processing(): static
    {
        return $this->queued()->state(fn () => [
            'status' => GenerationStatus::Processing,
            'started_at' => now(),
        ]);
    }

    public function succeeded(): static
    {
        return $this->processing()->state(function () {
            $providerCost = 2 * 5_000 + 1_100 * 40_000 + 800 * 12_500;

            return [
                'status' => GenerationStatus::Succeeded,
                'input_text_tokens' => 2,
                'input_image_tokens' => 0,
                'output_tokens' => 1_100,
                'reasoning_tokens' => 800,
                'provider_cost_nano' => $providerCost,
                'charged_nano' => intdiv($providerCost * 125 + 99, 100),
                'image_url' => 'https://pixelforge.promptedit.dev/images/example.png',
                'image_url_expires_at' => now()->addDay(),
                'completed_at' => now(),
                'settled_at' => now(),
            ];
        });
    }

    public function failed(): static
    {
        return $this->processing()->state(fn () => [
            'status' => GenerationStatus::Failed,
            'error_code' => 'generation_failed',
            'error_message' => 'The model could not produce an image for this prompt.',
            'completed_at' => now(),
        ]);
    }
}
