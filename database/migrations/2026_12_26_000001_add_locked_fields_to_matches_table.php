<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `matches.locked_fields` — admin qo'lda tahrirlagan, import tegmaydigan
 * guruhlar: ["home_team", "score"]. Guruhlar: SportMatch::IMPORT_LOCK_GROUPS.
 *
 * NEGA BITTA `manual_override` BOOLEAN EMAS: u butun yozuvni muzlatardi —
 * admin faqat jamoani tuzatsa ham jonli hisob to'xtab qolardi.
 *
 * NULL = qulf yo'q. Indeks yo'q: ustun bo'yicha qidirilmaydi, yozuv
 * yuklangach PHP da tekshiriladi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('matches', function (Blueprint $table) {
            $table->json('locked_fields')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('matches', function (Blueprint $table) {
            $table->dropColumn('locked_fields');
        });
    }
};
