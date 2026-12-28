<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ikki manba bitta klubni ikki xil yozgani uchun ikkitadan yozuv paydo
 * bo'lgan edi: ESPN "Pakhtakor", Vikipediya "Paxtakor". Jamoa sahifasida
 * o'yin va jadvallarning yarmi ko'rinmasdi.
 *
 * Qayta paydo bo'lishini `Team::SAME_CLUB` to'xtatadi.
 */
return new class extends Migration
{
    private const PAIRS = [
        'espn:7123' => 'wikipedia:paxtakor',
        'espn:7530' => 'wikipedia:neftchi',
    ];

    public function up(): void
    {
        foreach (self::PAIRS as $duplicate => $keep) {
            $from = DB::table('teams')->where('external_id', $duplicate)->value('id');
            $to = DB::table('teams')->where('external_id', $keep)->value('id');

            if ($from === null || $to === null) {
                continue;
            }

            DB::table('matches')->where('home_team_id', $from)->update(['home_team_id' => $to]);
            DB::table('matches')->where('away_team_id', $from)->update(['away_team_id' => $to]);

            // Ikkalasi bitta jadvalda bo'lsa unique indeks ko'chirishga
            // qo'ymaydi; ortiqcha qator jamoa bilan birga (cascade) ketadi.
            foreach (DB::table('standings')->where('team_id', $from)->get() as $row) {
                $taken = DB::table('standings')
                    ->where('league_id', $row->league_id)
                    ->where('season', $row->season)
                    ->where('group', $row->group)
                    ->where('team_id', $to)
                    ->exists();

                if (! $taken) {
                    DB::table('standings')->where('id', $row->id)->update(['team_id' => $to]);
                }
            }

            DB::table('teams')->where('id', $from)->delete();
        }
    }

    public function down(): void
    {
        // Qaysi qator qaysi yozuvdan kelgani saqlanmagan, ajratib bo'lmaydi.
        // Sxema o'zgarmagan, shuning uchun rollback hech narsani buzmaydi.
    }
};
