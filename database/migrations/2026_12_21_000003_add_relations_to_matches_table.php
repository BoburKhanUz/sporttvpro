<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('matches', function (Blueprint $table) {
            // Normallashtirish: matn ustunlar o'rniga FK'lar.
            // Eski home_team / away_team / league / score matn ustunlari SAQLANADI —
            // bosqichma-bosqich o'tish (fallback) uchun, Faza 5 oxirida olib tashlanadi.
            $table->foreignId('league_id')->nullable()->after('sports_category_id')
                ->constrained()->nullOnDelete();
            $table->foreignId('home_team_id')->nullable()->after('league_id')
                ->constrained('teams')->nullOnDelete();
            $table->foreignId('away_team_id')->nullable()->after('home_team_id')
                ->constrained('teams')->nullOnDelete();

            // Hisob alohida ustunlarda ("2-1" matnidan ajratiladi)
            $table->unsignedTinyInteger('home_score')->nullable()->after('score');
            $table->unsignedTinyInteger('away_score')->nullable()->after('home_score');

            $table->string('season', 20)->nullable();
            $table->string('round', 50)->nullable();            // "Matchday 17"
            $table->unsignedSmallInteger('minute')->nullable(); // jonli efirdagi daqiqa

            // Postgres FK ustunlariga indeksni AVTOMATIK yaratmaydi — qo'lda qo'shamiz
            $table->index(['league_id', 'season', 'status']);
            $table->index(['home_team_id', 'kickoff_at']);
            $table->index(['away_team_id', 'kickoff_at']);
        });

        // Audit topilmasi: matches.channel_id da indeks yo'q edi
        Schema::table('matches', function (Blueprint $table) {
            $table->index('channel_id');
        });
    }

    public function down(): void
    {
        Schema::table('matches', function (Blueprint $table) {
            $table->dropIndex(['channel_id']);
        });

        Schema::table('matches', function (Blueprint $table) {
            // Avval indekslar, keyin FK constraint'lar, oxirida ustunlar
            $table->dropIndex(['league_id', 'season', 'status']);
            $table->dropIndex(['home_team_id', 'kickoff_at']);
            $table->dropIndex(['away_team_id', 'kickoff_at']);

            $table->dropForeign(['league_id']);
            $table->dropForeign(['home_team_id']);
            $table->dropForeign(['away_team_id']);

            $table->dropColumn([
                'league_id',
                'home_team_id',
                'away_team_id',
                'home_score',
                'away_score',
                'season',
                'round',
                'minute',
            ]);
        });
    }
};
