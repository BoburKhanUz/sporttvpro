<?php

namespace App\Services\SportsData\DTO;

/**
 * Turnir jadvalining BITTA qatori — provider'dan kelgan xom javobning
 * normallashtirilgan ko'rinishi.
 *
 * Maydonlar ESPN `/standings` javobidan kelib chiqadi (jonli tekshirilgan):
 * har bir `entry` ichida `team` bloki va `stats[]` massivi bo'ladi
 * (`gamesPlayed`, `wins`, `ties`, `losses`, `pointsFor`, `pointsAgainst`,
 * `pointDifferential`, `points`, `rank`, `note`).
 *
 * DIQQAT: bu DTO jamoani FAQAT tashqi id va nom orqali biladi. `team_id` ni
 * sinxron komandasi o'zi hal qiladi (external_id bo'yicha yoki
 * Team::matchByName() orqali), shuning uchun toArray() ichida `team_id` YO'Q.
 */
final readonly class StandingRow
{
    public function __construct(
        // Provider'dagi jamoa id'si: "espn:359" yoki xom "359".
        // Team.external_id bilan solishtiriladi.
        public string $externalTeamId,

        // Jamoaning to'liq nomi: "Arsenal". ESPN: `team.displayName`.
        public string $teamName,

        // Logotipning to'liq URL'i. ESPN: `team.logos[0].href`. Yo'q bo'lsa null.
        public ?string $teamLogo,

        // Jadvaldagi o'rin, 1 dan boshlanadi. ESPN: `stats[rank]`.
        public int $position,

        // O'ynalgan o'yinlar. ESPN: `gamesPlayed`.
        public int $played,

        // G'alabalar. ESPN: `wins`.
        public int $won,

        // Durranglar. ESPN: `ties` (NBA/NFL/NHL'da odatda 0).
        public int $drawn,

        // Mag'lubiyatlar. ESPN: `losses`.
        public int $lost,

        // Urilgan gol / to'plangan ochko. ESPN: `pointsFor`.
        public int $goalsFor,

        // O'tkazilgan gol / yo'qotilgan ochko. ESPN: `pointsAgainst`.
        public int $goalsAgainst,

        // Gol farqi — MANFIY bo'lishi mumkin. ESPN: `pointDifferential`.
        public int $goalDiff,

        // Turnir ochkosi. ESPN: `points`.
        public int $points,

        // Oxirgi 5 o'yin: "WWDLW" (faqat W/D/L harflari, ustun maks. 10 belgi).
        // ESPN hamma ligada bermaydi — yo'q bo'lsa null.
        public ?string $form = null,

        // Zona izohi: "Champions League", "Relegation" va h.k.
        // Standing::$zone accessor'i shundan rangni aniqlaydi.
        public ?string $note = null,

        // Guruh/konferensiya nomi: "Eastern Conference", "Group A".
        // SUKUT BO'YICHA '' — NULL EMAS! Sabab: standings jadvalidagi
        // unique(league_id, season, group, team_id) indeksi Postgres'da
        // NULL != NULL qoidasi tufayli ishlamay qoladi va har sinxronda
        // dublikat qator paydo bo'ladi.
        public string $group = '',

        // Qo'shimcha vaqt/bullitdagi mag'lubiyat (NHL) — $lost ga KIRMAYDI.
        // ESPN: `otLosses`.
        public int $otLost = 0,
    ) {}

    /**
     * Standing modeliga upsert() qilish uchun massiv.
     * Kalitlar `standings` jadvalining ustun nomlari bilan BIR XIL.
     *
     * Bu yerda YO'Q (chaqiruvchi qo'shadi, chunki DTO ularni bilmaydi):
     * league_id, team_id, season, source, synced_at.
     *
     * Misol:
     *   Standing::upsert(
     *       $rows->map(fn (StandingRow $r) => $r->toArray() + [
     *           'league_id' => $league->id,
     *           'team_id'   => $teamIds[$r->externalTeamId],
     *           'season'    => $season,
     *           'source'    => $provider->name(),
     *           'synced_at' => now(),
     *       ])->all(),
     *       ['league_id', 'season', 'group', 'team_id'],
     *       ['position', 'played', 'won', 'drawn', 'lost', 'ot_lost', 'goals_for',
     *        'goals_against', 'goal_diff', 'points', 'form', 'note', 'synced_at'],
     *   );
     *
     * @return array<string, int|string|null>
     */
    public function toArray(): array
    {
        return [
            'group' => $this->group,
            'position' => $this->position,
            'played' => $this->played,
            'won' => $this->won,
            'drawn' => $this->drawn,
            'lost' => $this->lost,
            'ot_lost' => $this->otLost,
            'goals_for' => $this->goalsFor,
            'goals_against' => $this->goalsAgainst,
            'goal_diff' => $this->goalDiff,
            'points' => $this->points,
            'form' => $this->form,
            'note' => $this->note,
        ];
    }

    /**
     * Jamoani `teams` jadvaliga upsert qilish uchun minimal ma'lumot —
     * jadval qatorida jamoa haqida shundan ko'pi bo'lmaydi.
     */
    public function toTeamData(): TeamData
    {
        return new TeamData(
            externalId: $this->externalTeamId,
            name: $this->teamName,
            logo: $this->teamLogo,
        );
    }

    /**
     * Bir liga ichidagi noyob kalit — provider javobida dublikat qator kelib
     * qolsa (ESPN ba'zan bir jamoani ikki guruhda qaytaradi) `keyBy()` bilan
     * filtrlash uchun. Aynan DB'dagi unique indeksning DTO analogi.
     */
    public function uniqueKey(): string
    {
        return $this->group.'|'.$this->externalTeamId;
    }
}
