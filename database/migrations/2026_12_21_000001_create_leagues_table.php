<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leagues', function (Blueprint $table) {
            $table->id();

            // Provider identifikatori: "espn:soccer/eng.1" ko'rinishida — takroriy import'ni to'xtatadi
            $table->string('external_id')->nullable()->unique();

            $table->foreignId('sports_category_id')->constrained()->cascadeOnDelete();

            $table->string('slug')->unique();
            $table->string('name');
            $table->string('short_name', 50)->nullable();
            $table->char('country_code', 2)->nullable();
            $table->string('logo')->nullable();

            // Joriy mavsum, masalan "2026-2027" yoki "2026"
            $table->string('current_season', 20)->nullable();

            // Ma'lumot manbai: espn | wikipedia | computed | thesportsdb
            $table->string('provider', 20)->default('espn');
            // Provider ichidagi kod, masalan "soccer/eng.1" yoki Wikipedia sahifa nomi
            $table->string('provider_code')->nullable();

            // Tenglikda o'rin aniqlash qoidasi, masalan ["goal_diff","goals_for","head_to_head"]
            $table->json('tiebreakers')->nullable();

            $table->boolean('has_standings')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);

            $table->timestamps();

            // Postgres FK ustuniga indeksni avtomatik yaratmaydi — qo'lda kerak
            $table->index(['sports_category_id', 'is_active', 'sort_order']);
            $table->index('is_active');
            $table->index('provider');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leagues');
    }
};
