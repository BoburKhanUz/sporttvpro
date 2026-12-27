<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O'yinning batafsil ma'lumoti (sostav, forma, H2H, voqealar).
 *
 * NEGA ALOHIDA JADVAL: `matches` jadvali issiq — u bosh sahifada, jadvalda va
 * ro'yxatlarda o'qiladi. Batafsil ma'lumot esa faqat BITTA sahifada kerak va
 * hajmi katta (bitta o'yin uchun ~40 KB JSON). Uni `matches` ga qo'shsak
 * har bir ro'yxat so'rovi o'sha blob'ni ham sudrab yurardi.
 *
 * NEGA UMUMAN SAQLAYMIZ: `matchDetail()` ESPN'ga so'rov yuboradi. Saqlamasak
 * har bir sahifa ko'rinishida tashqi so'rov ketardi — bu ham sekin, ham
 * `PoliteClient` ning daqiqasiga 20 so'rov chegarasini darhol tugatardi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('match_details', function (Blueprint $table) {
            $table->id();

            // Bitta o'yin — bitta yozuv. O'yin o'chirilsa tafsilot ham ketadi.
            $table->foreignId('match_id')->unique()->constrained('matches')->cascadeOnDelete();

            // Bloklar JSON sifatida: ESPN har sport uchun turlicha struktura
            // qaytaradi, shuning uchun ustunlarga yoyish parserni sindirardi
            // (MatchDetailData docblock'ida sabab batafsil yozilgan).
            $table->json('lineups')->nullable();
            $table->json('last_five_games')->nullable();
            $table->json('h2h')->nullable();
            $table->json('events')->nullable();
            $table->json('broadcasts')->nullable();
            $table->json('standings')->nullable();
            $table->json('odds')->nullable();

            // Qaysi driver berdi va qachon — eskirganini aniqlash uchun
            $table->string('source', 30)->default('espn');
            $table->timestamp('synced_at')->nullable();

            $table->timestamps();

            // "Eng eski yangilangan tafsilotlarni ol" so'rovi uchun
            $table->index('synced_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_details');
    }
};
