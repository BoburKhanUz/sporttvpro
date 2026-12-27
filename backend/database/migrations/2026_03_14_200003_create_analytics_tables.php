<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_type', 50)->index(); // page_view, stream_play, stream_error, stream_switch
            $table->foreignId('channel_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('stream_id')->nullable()->index();
            $table->foreignId('match_id')->nullable()->index();

            $table->string('session_id', 64)->index();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('country_code', 5)->nullable();
            $table->string('referrer', 500)->nullable();

            // Stream-specific metadata
            $table->string('error_type', 100)->nullable(); // network, manifest, fragment, media
            $table->unsignedInteger('watch_duration')->nullable()->comment('seconds');
            $table->unsignedInteger('stream_index')->nullable();

            $table->json('meta')->nullable(); // flexible extra data
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['event_type', 'created_at']);
            $table->index(['channel_id', 'created_at']);
        });

        // Hourly aggregated stats for dashboards
        Schema::create('analytics_hourly', function (Blueprint $table) {
            $table->id();
            $table->timestamp('hour')->index();
            $table->foreignId('channel_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('page_views')->default(0);
            $table->unsignedInteger('stream_plays')->default(0);
            $table->unsignedInteger('stream_errors')->default(0);
            $table->unsignedInteger('unique_viewers')->default(0);
            $table->unsignedInteger('total_watch_seconds')->default(0);
            $table->timestamps();

            $table->unique(['hour', 'channel_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_hourly');
        Schema::dropIfExists('analytics_events');
    }
};
