<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `leagues.aliases` — liganing muqobil nomlari.
 *
 * ──────────────────── NEGA KERAK ────────────────────
 * `teams` jadvalida `aliases` ALLAQACHON bor va `Team::matchByName()`
 * unga tayanadi ("Arsenal" va "Arsenal FC" bitta jamoa bo'lishi shunga
 * asoslangan). Ligada esa bunday ustun yo'q edi.
 *
 * Oqibati jonli ma'lumotda ko'rindi: `teams:backfill` 8 ta eski yozuvning
 * JAMOALARINI bog'lay oldi, lekin LIGASINI yo'q — chunki eski yozuvlarda
 * nomlar boshqacha yozilgan:
 *     "English Premier League"  →  "Premier League"
 *     "Spanish La Liga"         →  "La Liga"
 *     "German Bundesliga"       →  "Bundesliga"
 * Natijada 6 ta match `league_id` siz qolib, `matches.league` matn
 * ustunini o'chirib bo'lmasdi — ma'lumot yo'qolardi.
 *
 * Ustun `teams.aliases` bilan BIR XIL shaklda (JSON massiv), shuning
 * uchun qidirish mantig'i ham bir xil bo'ladi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leagues', function (Blueprint $table) {
            $table->json('aliases')->nullable()->after('short_name');
        });
    }

    public function down(): void
    {
        Schema::table('leagues', function (Blueprint $table) {
            $table->dropColumn('aliases');
        });
    }
};
