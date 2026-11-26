<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('generations', function (Blueprint $table) {
            // When Pixelforge accepted the create request.
            $table->timestamp('submitted_at')->nullable()->after('submit_attempts');
            // Last time a webhook or poll was applied; drives the polling fallback.
            $table->timestamp('last_synced_at')->nullable()->after('settled_at');

            $table->index(['status', 'last_synced_at']);
        });

        Schema::table('webhook_events', function (Blueprint $table) {
            $table->text('error')->nullable()->after('processed_at');

            $table->index('processed_at');
        });
    }

    public function down(): void
    {
        Schema::table('generations', function (Blueprint $table) {
            $table->dropIndex(['status', 'last_synced_at']);
            $table->dropColumn(['submitted_at', 'last_synced_at']);
        });

        Schema::table('webhook_events', function (Blueprint $table) {
            $table->dropIndex(['processed_at']);
            $table->dropColumn('error');
        });
    }
};
