<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Eski matn ustunlari (ROADMAP 5.7): nom `teams`/`leagues` da, hisob esa
 * home_score/away_score da turadi — ikkinchi nusxa faqat ajralib ketardi.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->abortIfDataWouldBeLost();

        Schema::table('matches', function (Blueprint $table) {
            $table->dropColumn(['home_team', 'away_team', 'league', 'score']);
        });
    }

    /**
     * Matnni FK va sonlardan qayta tiklaydi. Tiklangan nom `teams`/`leagues`
     * dagisi bo'ladi: manbaning o'z yozilishi ("Arsenal FC") saqlanmagan.
     */
    public function down(): void
    {
        Schema::table('matches', function (Blueprint $table) {
            // Avval nullable: to'ldirilgan jadvalga NOT NULL ustun qo'shib bo'lmaydi
            $table->string('home_team')->nullable();
            $table->string('away_team')->nullable();
            $table->string('league')->nullable();
            $table->string('score')->nullable()->comment('e.g. 2-1');
        });

        DB::statement("UPDATE matches SET
            home_team = COALESCE((SELECT name FROM teams WHERE teams.id = matches.home_team_id), 'TBD'),
            away_team = COALESCE((SELECT name FROM teams WHERE teams.id = matches.away_team_id), 'TBD'),
            league = (SELECT name FROM leagues WHERE leagues.id = matches.league_id),
            score = CAST(home_score AS VARCHAR(5)) || '-' || CAST(away_score AS VARCHAR(5))");

        Schema::table('matches', function (Blueprint $table) {
            $table->string('home_team')->nullable(false)->change();
            $table->string('away_team')->nullable(false)->change();
        });
    }

    /**
     * Matni bor-u, FK si yoki soni yo'q yozuv bo'lsa TO'XTAYDI: ustun bilan
     * birga yagona nusxa ham ketardi. Matnni FK ga ko'chiradigan buyruqlar
     * endi yo'q, ya'ni keyin tuzatib ham bo'lmaydi.
     *
     * 'TBD' yo'qotish emas — FK null bo'lsa sayt baribir shuni ko'rsatadi.
     */
    private function abortIfDataWouldBeLost(): void
    {
        $ids = DB::table('matches')
            ->where(fn ($q) => $q->whereNull('home_team_id')->whereRaw("UPPER(TRIM(home_team)) NOT IN ('', 'TBD')"))
            ->orWhere(fn ($q) => $q->whereNull('away_team_id')->whereRaw("UPPER(TRIM(away_team)) NOT IN ('', 'TBD')"))
            ->orWhere(fn ($q) => $q->whereNull('league_id')->whereRaw("TRIM(league) <> ''"))
            ->orWhere(fn ($q) => $q->whereRaw("TRIM(score) <> ''")
                ->where(fn ($s) => $s->whereNull('home_score')->orWhereNull('away_score')))
            ->orderBy('id')
            ->pluck('id');

        if ($ids->isNotEmpty()) {
            throw new RuntimeException(
                "matches: {$ids->count()} ta yozuvda jamoa, liga yoki hisob faqat matnda — ustun o'chirilsa yo'qoladi. "
                .'ID: '.$ids->take(20)->implode(', ').'. '
                .'Avval ularni admin formasida bog\'lang yoki oldingi versiyada '
                .'`teams:backfill` va `matches:split-scores` ni ishga tushiring.'
            );
        }
    }
};
