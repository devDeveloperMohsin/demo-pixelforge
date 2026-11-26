<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('generation_id')->nullable()->constrained()->nullOnDelete();
            // purchase | generation_charge
            $table->string('type', 32);
            // Signed nanodollars: positive for purchases, negative for charges.
            $table->bigInteger('amount_nano');
            $table->bigInteger('balance_after_nano');
            $table->string('description')->nullable();
            $table->timestamp('created_at')->useCurrent();

            // A generation can be charged at most once (NULLs are ignored for purchases).
            $table->unique(['generation_id', 'type']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_transactions');
    }
};
