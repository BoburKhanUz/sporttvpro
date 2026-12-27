<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('matches', function (Blueprint $table) {
            $table->string('external_id')->nullable()->unique()->after('id');
            $table->string('external_source')->nullable()->after('external_id');
        });
    }

    public function down(): void
    {
        Schema::table('matches', function (Blueprint $table) {
            // Indeks ustundan OLDIN olib tashlanishi shart.
            //
            // Postgres ustun bilan birga unga tegishli indeksni o'zi
            // o'chiradi, SQLite esa YO'Q — u ustunni o'chirgandan keyin
            // indeks "no such column: external_id" deb yiqiladi. Testlar
            // SQLite'da ishlagani uchun bu farq CI'da fosh bo'ladi.
            $table->dropUnique('matches_external_id_unique');
            $table->dropColumn(['external_id', 'external_source']);
        });
    }
};
