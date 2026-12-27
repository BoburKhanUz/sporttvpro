<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sports_category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('channel_id')->nullable()->constrained()->nullOnDelete();

            $table->string('slug')->unique();
            $table->string('home_team');
            $table->string('away_team');
            $table->string('home_team_logo')->nullable();
            $table->string('away_team_logo')->nullable();
            $table->string('league')->nullable();
            $table->string('venue')->nullable();

            $table->timestamp('kickoff_at');
            $table->enum('status', ['scheduled', 'live', 'finished', 'postponed', 'cancelled'])->default('scheduled');
            $table->string('score')->nullable()->comment('e.g. 2-1');

            $table->text('description')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description', 500)->nullable();

            $table->boolean('is_featured')->default(false);
            $table->timestamps();

            $table->index(['status', 'kickoff_at']);
            $table->index(['is_featured', 'kickoff_at']);
            $table->index('kickoff_at');
        });

        // Pivot: match can broadcast on multiple channels
        Schema::create('channel_match', function (Blueprint $table) {
            $table->foreignId('match_id')->constrained()->cascadeOnDelete();
            $table->foreignId('channel_id')->constrained()->cascadeOnDelete();
            $table->primary(['match_id', 'channel_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('channel_match');
        Schema::dropIfExists('matches');
    }
};
