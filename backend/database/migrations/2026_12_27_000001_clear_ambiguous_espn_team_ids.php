<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Futbol bo'lmagan jamoalardagi "espn:15" ko'rinishidagi id'ni bo'shatadi.
 *
 * ESPN raqami NBA/NFL/NHL/MLB da takrorlanadi, shuning uchun to'rtta jamoa
 * bitta yozuvga qo'shilib ketgan edi. Endi id "espn:nba:15" ko'rinishida.
 *
 * Jamoalar o'chirilmaydi: keyingi `standings:sync` ularni nomi bo'yicha topib
 * yangi id beradi. Boshqa sport jamoasi yozilgan jadval qatorlari esa
 * o'chiriladi (NFL jadvalidagi Milwaukee Bucks) — sync ularni qayta yozadi.
 */
return new class extends Migration
{
    public function up(): void
    {
        $football = DB::table('sports_categories')->where('slug', 'football')->value('id');

        // Futbol topilmasa hech narsa qilmaymiz: aks holda futbol id'lari ham ketardi
        if ($football === null) {
            return;
        }

        DB::table('teams')
            ->where('sports_category_id', '!=', $football)
            ->where('external_id', 'like', 'espn:%')
            ->where('external_id', 'not like', 'espn:%:%')
            ->update(['external_id' => null]);

        DB::table('standings')
            ->whereExists(fn ($q) => $q->selectRaw('1')
                ->from('teams')
                ->join('leagues', 'leagues.id', '=', 'standings.league_id')
                ->whereColumn('teams.id', 'standings.team_id')
                ->whereColumn('teams.sports_category_id', '!=', 'leagues.sports_category_id'))
            ->delete();
    }

    public function down(): void
    {
        // Eski id'lar xato edi va qaysi biri qaysi jamoaniki ekani noma'lum —
        // tiklanmaydi. Ustun nullable, ya'ni bo'sh qiymat hech narsani buzmaydi.
    }
};
