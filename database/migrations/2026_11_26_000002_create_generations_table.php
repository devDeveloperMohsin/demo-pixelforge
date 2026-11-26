<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // Our own id: sent to Pixelforge as the Idempotency-Key and as
            // metadata.generation_id, so webhooks can be matched even when they
            // arrive before the create request has returned.
            $table->uuid('uuid')->unique();
            // Pixelforge id (gen_...).
            $table->string('provider_id')->nullable()->unique();

            $table->text('prompt');
            $table->string('size', 16);
            $table->string('quality', 16);
            $table->json('reference_images');

            // submitting (local, not yet accepted) | queued | processing | succeeded | failed
            $table->string('status', 16)->default('submitting');
            $table->unsignedInteger('submit_attempts')->default(0);

            // Per-1M-token rates (decimal strings) as billed for this generation.
            $table->json('rates')->nullable();
            // Markup in basis points (2500 = 25%).
            $table->unsignedInteger('markup_bps')->default(2500);

            // All money columns are integer nanodollars (1e-9 USD).
            $table->bigInteger('estimated_provider_cost_nano')->nullable();
            $table->bigInteger('estimated_charge_nano')->nullable();
            $table->bigInteger('max_charge_nano')->nullable();

            $table->unsignedInteger('input_text_tokens')->nullable();
            $table->unsignedInteger('input_image_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedInteger('reasoning_tokens')->nullable();

            // Set exactly once, when the generation succeeds. Null for failures.
            $table->bigInteger('provider_cost_nano')->nullable();
            $table->bigInteger('charged_nano')->nullable();

            $table->text('image_url')->nullable();
            $table->timestamp('image_url_expires_at')->nullable();
            $table->string('image_path')->nullable();

            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();

            $table->timestamp('started_at')->nullable();
            // Provider completion time; its UTC day is the reporting/billing day.
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index('status');
            $table->index('completed_at');
            $table->index(['user_id', 'completed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generations');
    }
};
