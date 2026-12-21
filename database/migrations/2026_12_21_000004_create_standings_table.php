<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('standings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('league_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();

            $table->string('season', 20);

            // ⚠️ nullable EMAS — Postgres'da NULL != NULL, shuning uchun nullable
            //    ustun bilan quyidagi unique indeks ishlamay qoladi va har sinxronda
            //    dublikat qator paydo bo'ladi. Guruhsiz ligalar uchun bo'sh satr.
            //    Kerak: UCL (36 qator), NBA/NFL/NHL/MLB konferensiyalari, guruh bosqichlari.
            $table->string('group', 50)->default('');

            $table->unsignedSmallInteger('position');
            $table->unsignedSmallInteger('played')->default(0);
            $table->unsignedSmallInteger('won')->default(0);
            $table->unsignedSmallInteger('drawn')->default(0);
            $table->unsignedSmallInteger('lost')->default(0);

            // Manfiy bo'lishi mumkin (gol farqi, ochko yechimi) — shuning uchun signed
            $table->smallInteger('goals_for')->default(0);
            $table->smallInteger('goals_against')->default(0);
            $table->smallInteger('goal_diff')->default(0);
            $table->smallInteger('points')->default(0);

            $table->string('form', 10)->nullable()->comment('e.g. WWDLW');
            $table->string('note')->nullable()->comment('e.g. Champions League / Relegation');

            $table->string('source', 20)->default('espn');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            // upsert() uchun yagona kalit
            $table->unique(['league_id', 'season', 'group', 'team_id']);

            // Jadvalni o'rin bo'yicha o'qish (league_id FK indeksini ham qoplaydi)
            $table->index(['league_id', 'season', 'position']);

            // Postgres FK ustunlariga indeks avtomatik yaratmaydi — jamoa sahifasi uchun
            $table->index('team_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('standings');
    }
};
