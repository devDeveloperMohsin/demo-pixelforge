<?php

namespace Database\Factories;

use App\Models\WebhookEvent;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<WebhookEvent>
 */
class WebhookEventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => 'evt_'.Str::upper(Str::random(26)),
            'type' => 'generation.processing',
            'provider_generation_id' => 'gen_'.Str::upper(Str::random(26)),
            'payload' => [],
            'delivery_attempt' => 1,
            'received_at' => now(),
        ];
    }
}
