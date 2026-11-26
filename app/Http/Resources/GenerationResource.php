<?php

namespace App\Http\Resources;

use App\Models\Generation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Money values are sent as nanodollar strings; the frontend formats them.
 *
 * @mixin Generation
 */
class GenerationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $localUrl = $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
        $remoteUrlValid = $this->image_url && $this->image_url_expires_at?->isFuture();
        $imageUrl = $localUrl ?? ($remoteUrlValid ? $this->image_url : null);

        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'prompt' => $this->prompt,
            'size' => $this->size,
            'quality' => $this->quality,
            'reference_images' => $this->reference_images,
            'status' => $this->status->value,
            'submit_attempts' => $this->submit_attempts,
            'image_url' => $imageUrl,
            'image_expired' => $this->image_url !== null && $imageUrl === null,
            'error_code' => $this->error_code,
            'error_message' => $this->error_message,
            'estimated_charge_nano' => $this->nano($this->estimated_charge_nano),
            'max_charge_nano' => $this->nano($this->max_charge_nano),
            'charged_nano' => $this->nano($this->charged_nano),
            'provider_cost_nano' => $this->nano($this->provider_cost_nano),
            'markup_bps' => $this->markup_bps,
            'usage' => $this->input_text_tokens === null ? null : [
                'input_text_tokens' => $this->input_text_tokens,
                'input_image_tokens' => $this->input_image_tokens,
                'output_tokens' => $this->output_tokens,
                'reasoning_tokens' => $this->reasoning_tokens,
            ],
            'rates' => $this->rates,
            'created_at' => $this->created_at?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }

    private function nano(?int $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
