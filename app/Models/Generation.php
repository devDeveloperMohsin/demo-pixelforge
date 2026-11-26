<?php

namespace App\Models;

use App\Enums\GenerationStatus;
use Carbon\CarbonImmutable;
use Database\Factories\GenerationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * All `*_nano` columns are integer nanodollars (1e-9 USD).
 *
 * @property int $id
 * @property int $user_id
 * @property string $uuid
 * @property string|null $provider_id
 * @property string $prompt
 * @property string $size
 * @property string $quality
 * @property list<string> $reference_images
 * @property GenerationStatus $status
 * @property int $submit_attempts
 * @property CarbonImmutable|null $submitted_at
 * @property array<string, string>|null $rates
 * @property int $markup_bps
 * @property int|null $estimated_provider_cost_nano
 * @property int|null $estimated_charge_nano
 * @property int|null $max_charge_nano
 * @property int|null $input_text_tokens
 * @property int|null $input_image_tokens
 * @property int|null $output_tokens
 * @property int|null $reasoning_tokens
 * @property int|null $provider_cost_nano
 * @property int|null $charged_nano
 * @property string|null $image_url
 * @property CarbonImmutable|null $image_url_expires_at
 * @property string|null $image_path
 * @property string|null $error_code
 * @property string|null $error_message
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $settled_at
 * @property CarbonImmutable|null $last_synced_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'user_id', 'uuid', 'provider_id', 'prompt', 'size', 'quality', 'reference_images',
    'status', 'submit_attempts', 'submitted_at', 'rates', 'markup_bps',
    'estimated_provider_cost_nano', 'estimated_charge_nano', 'max_charge_nano',
    'input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens',
    'provider_cost_nano', 'charged_nano',
    'image_url', 'image_url_expires_at', 'image_path',
    'error_code', 'error_message', 'started_at', 'completed_at', 'settled_at', 'last_synced_at',
])]
class Generation extends Model
{
    /** @use HasFactory<GenerationFactory> */
    use HasFactory;

    public const SIZES = ['1024x1024', '1536x1024', '1024x1536'];

    public const QUALITIES = ['low', 'medium', 'high'];

    public const MAX_REFERENCE_IMAGES = 4;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => GenerationStatus::class,
            'reference_images' => 'array',
            'rates' => 'array',
            'submit_attempts' => 'integer',
            'markup_bps' => 'integer',
            'estimated_provider_cost_nano' => 'integer',
            'estimated_charge_nano' => 'integer',
            'max_charge_nano' => 'integer',
            'input_text_tokens' => 'integer',
            'input_image_tokens' => 'integer',
            'output_tokens' => 'integer',
            'reasoning_tokens' => 'integer',
            'provider_cost_nano' => 'integer',
            'charged_nano' => 'integer',
            'image_url_expires_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'settled_at' => 'datetime',
            'submitted_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<WebhookEvent, $this>
     */
    public function webhookEvents(): HasMany
    {
        return $this->hasMany(WebhookEvent::class);
    }

    /**
     * The ledger entry that charged the user for this generation.
     *
     * @return HasOne<CreditTransaction, $this>
     */
    public function charge(): HasOne
    {
        return $this->hasOne(CreditTransaction::class);
    }

    /**
     * @param  Builder<Generation>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', GenerationStatus::active());
    }

    /**
     * @param  Builder<Generation>  $query
     */
    public function scopeSucceeded(Builder $query): void
    {
        $query->where('status', GenerationStatus::Succeeded);
    }

    /**
     * In-flight generations Pixelforge has accepted but we haven't heard about
     * recently (by webhook or poll). These are candidates for polling.
     *
     * @param  Builder<Generation>  $query
     */
    public function scopeStale(Builder $query, int $seconds): void
    {
        $cutoff = now()->subSeconds($seconds);

        $query->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->whereNotNull('provider_id')
            ->where(fn (Builder $query) => $query
                ->where('last_synced_at', '<', $cutoff)
                ->orWhere(fn (Builder $query) => $query
                    ->whereNull('last_synced_at')
                    ->where('updated_at', '<', $cutoff)));
    }

    public function isFinal(): bool
    {
        return $this->status->isFinal();
    }
}
