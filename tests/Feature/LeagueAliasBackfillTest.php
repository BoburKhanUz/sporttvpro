<?php

namespace Tests\Feature;

use App\Models\League;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use Database\Seeders\LeaguesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Liga aliaslari — `teams:backfill` eski nomlarni ham tanishi kerak.
 *
 * ──────────────────── NIMANI HIMOYA QILADI ────────────────────
 * `teams` jadvalida `aliases` ALLAQACHON bor edi, `leagues` da esa YO'Q.
 * Oqibati jonli bazada ko'rindi: `teams:backfill` 8 ta eski yozuvning
 * JAMOALARINI bog'lay oldi, lekin LIGASINI yo'q — eski yozuvlarda nomlar
 * boshqacha yozilgan:
 *     "English Premier League"  →  "Premier League"
 *     "Spanish La Liga"         →  "La Liga"
 *
 * Natijada 6 ta match `league_id` siz qolib, `matches.league` matn
 * ustunini O'CHIRIB BO'LMASDI — ma'lumot yo'qolardi. Ya'ni bu ustun
 * 5.7 (eski ustunlarni olib tashlash) uchun to'siq edi.
 */
class LeagueAliasBackfillTest extends TestCase
{
    use RefreshDatabase;

    private function league(string $name, array $aliases = []): League
    {
        $sport = SportsCategory::firstOrCreate(
            ['slug' => 'football'],
            ['name' => 'Football', 'is_active' => true],
        );

        return League::create([
            'sports_category_id' => $sport->id,
            'slug' => str($name)->slug()->value(),
            'name' => $name,
            'aliases' => $aliases,
            'provider' => 'espn',
            'current_season' => '2026-2027',
        ]);
    }

    private function match(string $leagueName): SportMatch
    {
        static $n = 0;
        $n++;

        return SportMatch::create([
            'home_team' => "Home {$n}",
            'away_team' => "Away {$n}",
            'league' => $leagueName,
            'slug' => "m-{$n}",
            'status' => 'scheduled',
            'kickoff_at' => now()->addDay(),
        ]);
    }

    /** Alias bo'yicha bog'lanishi SHART — aks holda league_id bo'sh qoladi. */
    public function test_alias_boyicha_ligaga_boglanadi(): void
    {
        $league = $this->league('Premier League', ['English Premier League']);
        $match = $this->match('English Premier League');

        $this->artisan('teams:backfill')->assertSuccessful();

        $this->assertSame($league->id, $match->fresh()->league_id);
    }

    /** Aniq nom bo'yicha ham ishlashda davom etishi kerak (regressiya emas). */
    public function test_aniq_nom_boyicha_hamon_boglanadi(): void
    {
        $league = $this->league('La Liga', ['Spanish La Liga']);
        $match = $this->match('La Liga');

        $this->artisan('teams:backfill')->assertSuccessful();

        $this->assertSame($league->id, $match->fresh()->league_id);
    }

    /** Mos kelmaydigan nom JIMGINA noto'g'ri ligaga bog'lanmasligi kerak. */
    public function test_notanish_nom_boglanmaydi(): void
    {
        $this->league('Premier League', ['English Premier League']);
        $match = $this->match('Butunlay Boshqa Liga');

        $this->artisan('teams:backfill')->assertSuccessful();

        $this->assertNull($match->fresh()->league_id);
    }

    /** `aliases` null bo'lsa yiqitmasligi kerak (eski yozuvlarda null). */
    public function test_aliases_null_bolsa_yiqitmaydi(): void
    {
        $league = $this->league('Serie A');
        $league->forceFill(['aliases' => null])->save();

        $match = $this->match('Serie A');

        $this->artisan('teams:backfill')->assertSuccessful();

        $this->assertSame($league->id, $match->fresh()->league_id);
    }

    /**
     * Seeder'dagi aliaslar jonli bazada UCHRAGAN nomlarni qoplashi kerak.
     *
     * Bu nomlar TheSportsDB davridan qolgan va jonli bazada aynan shu
     * ko'rinishda topilgan.
     */
    public function test_seeder_eski_nomlarni_qoplaydi(): void
    {
        $this->seed(LeaguesSeeder::class);

        $legacyNames = [
            'English Premier League' => 'premier-league',
            'Spanish La Liga' => 'la-liga',
            'German Bundesliga' => 'bundesliga',
            'Italian Serie A' => 'serie-a',
            'French Ligue 1' => 'ligue-1',
            // Bu ikkisi alias talab qilmaydi — nomlari aynan mos keladi,
            // lekin ligalar jadvalida BO'LISHI shart.
            'UEFA Champions League' => 'uefa-champions-league',
            'UEFA Europa League' => 'uefa-europa-league',
        ];

        foreach ($legacyNames as $legacy => $expectedSlug) {
            $league = League::where('slug', $expectedSlug)->first();

            $this->assertNotNull($league, "Liga yo'q: {$expectedSlug}");

            $matches = $league->name === $legacy
                || in_array($legacy, (array) $league->aliases, true);

            $this->assertTrue($matches, "«{$legacy}» → {$expectedSlug} ga bog'lanmaydi.");
        }
    }
}
