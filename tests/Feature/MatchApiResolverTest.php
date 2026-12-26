<?php

namespace Tests\Feature;

use App\Models\League;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * API jamoa/liga NOMLARINI FK larga bog'laydi.
 *
 * ──────────────────── NIMANI HIMOYA QILADI ────────────────────
 * `POST /api/v1/matches` tarixan `home_team` ni MATN sifatida qabul qiladi
 * va u ilgari `matches.home_team` ustuniga yozilardi. 5.7
 * bo'yicha o'sha ustunlar olib tashlanadi, lekin API shartnomasi
 * BUZILMASLIGI kerak (CLAUDE.md: eski API orqaga moslik uchun ishlaydi).
 *
 * Shu testlar ikki narsani qo'riqlaydi:
 *   1. ESKI SHAKL ISHLAYVERADI — `home_team` matni qabul qilinadi;
 *   2. lekin endi u FK ga BOG'LANADI va nom tanilmasa 422 qaytadi.
 *
 * Ikkinchisi — ATAYLAB QILINGAN XULQ O'ZGARISHI. Ilgari noto'g'ri
 * yozilgan nom shunchaki matn bo'lib saqlanaverardi: o'yin bazada bor-u,
 * birorta jamoa sahifasiga bog'lanmasdi va buni HECH KIM sezmasdi.
 */
class MatchApiResolverTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'test-api-secret';

    private SportsCategory $sport;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sport = SportsCategory::create([
            'name' => 'Football', 'slug' => 'football', 'is_active' => true,
        ]);

        Team::create([
            'name' => 'Arsenal', 'slug' => 'arsenal',
            'sports_category_id' => $this->sport->id,
            'aliases' => ['Arsenal FC'],
        ]);

        Team::create([
            'name' => 'Chelsea', 'slug' => 'chelsea',
            'sports_category_id' => $this->sport->id,
        ]);

        League::create([
            'name' => 'Premier League', 'slug' => 'premier-league',
            'short_name' => 'EPL',
            'sports_category_id' => $this->sport->id,
            'aliases' => ['English Premier League'],
            'provider' => 'espn', 'current_season' => '2026-2027',
        ]);
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'home_team' => 'Arsenal',
            'away_team' => 'Chelsea',
            'kickoff_at' => now()->addDay()->toIso8601String(),
            'sports_category_id' => $this->sport->id,
        ], $overrides);
    }

    /**
     * API bearer token bilan so'rov.
     *
     * `api.token` middleware `config('app.api_secret')` ni tekshiradi —
     * bu sessiya autentifikatsiyasi EMAS, shuning uchun `actingAs()`
     * yordam bermaydi (birinchi urinishda 401 oldim).
     */
    private function asApi(): self
    {
        config(['app.api_secret' => self::TOKEN]);

        return $this->withHeader('Authorization', 'Bearer '.self::TOKEN);
    }

    /* ───────────────── eski shakl ishlayveradi ───────────────── */

    public function test_nom_boyicha_fk_boglanadi(): void
    {
        $this->asApi()
            ->postJson('/api/v1/matches', $this->payload())
            ->assertCreated();

        $match = SportMatch::sole();

        $this->assertNotNull($match->home_team_id, 'home_team_id bog\'lanmadi.');
        $this->assertNotNull($match->away_team_id, 'away_team_id bog\'lanmadi.');
        $this->assertSame('Arsenal', $match->homeTeam->name);
        $this->assertSame('Chelsea', $match->awayTeam->name);
    }

    /** Alias ham tanilishi kerak — "Arsenal FC" → Arsenal. */
    public function test_alias_boyicha_ham_boglanadi(): void
    {
        $this->asApi()
            ->postJson('/api/v1/matches', $this->payload(['home_team' => 'Arsenal FC']))
            ->assertCreated();

        $this->assertSame('Arsenal', SportMatch::sole()->homeTeam->name);
    }

    public function test_liga_nomi_ham_boglanadi(): void
    {
        $this->asApi()
            ->postJson('/api/v1/matches', $this->payload(['league' => 'Premier League']))
            ->assertCreated();

        $this->assertNotNull(SportMatch::sole()->league_id);
    }

    /** Liga aliasi: eski "English Premier League" nomi. */
    public function test_liga_aliasi_boyicha_boglanadi(): void
    {
        $this->asApi()
            ->postJson('/api/v1/matches', $this->payload(['league' => 'English Premier League']))
            ->assertCreated();

        $this->assertNotNull(SportMatch::sole()->league_id);
    }

    /** "2-1" matni sonlarga ham ajratilishi kerak. */
    public function test_hisob_matni_sonlarga_ajratiladi(): void
    {
        $this->asApi()
            ->postJson('/api/v1/matches', $this->payload(['score' => '2-1']))
            ->assertCreated();

        $match = SportMatch::sole();

        $this->assertSame(2, $match->home_score);
        $this->assertSame(1, $match->away_score);
    }

    /** Turli formatlar: "2 : 1", "115 - 122". */
    public function test_hisob_turli_formatlarda(): void
    {
        $this->asApi()
            ->patchJson('/api/v1/matches/'.$this->createMatch()->id.'/score', ['score' => '115 - 122'])
            ->assertOk();

        $match = SportMatch::sole();

        $this->assertSame(115, $match->home_score);
        $this->assertSame(122, $match->away_score);
    }

    /* ───────────────── tanilmagan nom → 422 ───────────────── */

    /**
     * ATAYLAB QILINGAN XULQ O'ZGARISHI.
     *
     * Ilgari noto'g'ri nom shunchaki matn bo'lib saqlanaverardi — o'yin
     * bazada bor-u, birorta jamoa sahifasiga bog'lanmasdi. Endi xato
     * darhol ko'rinadi va QAYSI nom tanilmagani aytiladi.
     */
    public function test_tanilmagan_jamoa_422_qaytaradi(): void
    {
        $response = $this->asApi()
            ->postJson('/api/v1/matches', $this->payload(['home_team' => 'Allaqanday Jamoa']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('home_team');

        // Xabar QAYSI nom tanilmaganini aytishi kerak — aks holda
        // integratsiyani tuzatish uchun taxmin qilishga to'g'ri kelardi.
        $this->assertStringContainsString(
            'Allaqanday Jamoa',
            $response->json('errors.home_team.0'),
        );

        $this->assertSame(0, SportMatch::count(), 'Xatoga qaramay yozuv yaratildi.');
    }

    public function test_tanilmagan_liga_422_qaytaradi(): void
    {
        $this->asApi()
            ->postJson('/api/v1/matches', $this->payload(['league' => 'Allaqanday Liga']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('league');

        $this->assertSame(0, SportMatch::count());
    }

    /** Avtomatik YARATMASLIGI kerak — `teams` jadvali ifloslanmasin. */
    public function test_tanilmagan_jamoa_avtomatik_yaratilmaydi(): void
    {
        $before = Team::count();

        $this->asApi()
            ->postJson('/api/v1/matches', $this->payload(['home_team' => 'Yangi Jamoa']))
            ->assertStatus(422);

        $this->assertSame($before, Team::count(), 'Jamoa avtomatik yaratildi — teams jadvali ifloslanadi.');
    }

    /* ───────────────── update ───────────────── */

    public function test_update_ham_fk_ga_boglaydi(): void
    {
        $match = $this->createMatch();

        $this->asApi()
            ->putJson('/api/v1/matches/'.$match->id, ['home_team' => 'Chelsea'])
            ->assertOk();

        $this->assertSame('Chelsea', $match->fresh()->homeTeam->name);
    }

    /** `sports_category_id` berilmasa mavjud yozuvnikidan olinishi kerak. */
    public function test_update_sportni_mavjud_yozuvdan_oladi(): void
    {
        $match = $this->createMatch();

        $this->asApi()
            ->putJson('/api/v1/matches/'.$match->id, ['away_team' => 'Arsenal'])
            ->assertOk();

        $this->assertSame('Arsenal', $match->fresh()->awayTeam->name);
    }

    private function createMatch(): SportMatch
    {
        return SportMatch::create([
            'slug' => 'test-match',
            'sports_category_id' => $this->sport->id,
            'home_team_id' => Team::where('slug', 'arsenal')->value('id'),
            'away_team_id' => Team::where('slug', 'chelsea')->value('id'),
            'status' => 'scheduled',
            'kickoff_at' => now()->addDay(),
        ]);
    }

    /* ───────────────── slug ───────────────── */

    public function test_slug_bilan_yaratish_va_band_slug_422(): void
    {
        $this->asApi()->postJson('/api/v1/matches', $this->payload(['slug' => 'mening-slugim']))
            ->assertCreated()
            ->assertJsonPath('slug', 'mening-slugim');

        $this->asApi()->postJson('/api/v1/matches', $this->payload(['slug' => 'mening-slugim']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('slug');
    }

    public function test_bir_juftlik_bir_kunda_ikki_marta_yaratiladi(): void
    {
        $slugs = [];
        foreach ([1, 8, 15] as $days) {
            $slugs[] = $this->asApi()
                ->postJson('/api/v1/matches', $this->payload(['kickoff_at' => now()->addDays($days)->toIso8601String()]))
                ->assertCreated()
                ->json('slug');
        }

        $base = 'arsenal-vs-chelsea-'.now()->format('Y-m-d');
        $this->assertSame([$base, "{$base}-1", "{$base}-2"], $slugs);
    }

    /** Uzunlik SQLite'da tekshirilmaydi — shuning uchun slug o'zi o'lchanadi. */
    public function test_juda_uzun_nomlar_slug_ustuniga_sigadi(): void
    {
        $long = str_repeat('a', 190);
        Team::create(['name' => $long, 'sports_category_id' => $this->sport->id]);

        $slug = $this->asApi()
            ->postJson('/api/v1/matches', $this->payload(['home_team' => $long, 'away_team' => $long]))
            ->assertCreated()
            ->json('slug');

        $this->assertLessThanOrEqual(255, strlen($slug));
        $this->assertStringEndsWith(now()->format('Y-m-d'), $slug);
    }

    /* ───────────────── javob shakli ───────────────── */

    /**
     * Matn ustunlari yo'q, lekin tashqi mijoz ularni o'qiydi. Ehtiyot
     * qilinmasa `home_team`/`league` o'rnida butun OBYEKT kelardi: Eloquent
     * `homeTeam` relation'ini xuddi shu kalit bilan chiqaradi.
     */
    public function test_javob_eski_matn_kalitlarini_saqlaydi(): void
    {
        $expected = ['home_team' => 'Arsenal', 'away_team' => 'Chelsea', 'league' => 'Premier League', 'score' => '2-1'];

        $id = $this->asApi()
            ->postJson('/api/v1/matches', $this->payload([
                'home_team' => 'Arsenal FC', 'league' => 'EPL', 'score' => '2 : 1',
            ]))
            ->assertCreated()
            ->assertJson($expected)
            ->json('id');

        // Ikkinchi match: bitta qatorda lazy-load himoyasi yoqilmaydi, ya'ni
        // index'dagi unutilgan eager-load (N+1) sezilmasdi.
        $this->createMatch()->update(['kickoff_at' => now()->subYear()]);
        $this->asApi()->getJson('/api/v1/matches')->assertOk()
            ->assertJson(['data' => [$expected, ['score' => null]], 'total' => 2]);
        $this->asApi()->putJson("/api/v1/matches/{$id}", ['venue' => 'Wembley'])->assertOk()
            ->assertJson(['venue' => 'Wembley'] + $expected);
    }

    public function test_hisob_va_liga_yoq_bolsa_null(): void
    {
        $this->asApi()->postJson('/api/v1/matches', $this->payload())->assertCreated()
            ->assertJsonPath('score', null)
            ->assertJsonPath('league', null);
    }

    /* ───────────────── hisob matni ───────────────── */

    /** @return array<string, array{0: string, 1: int, 2: int}> */
    public static function scores(): array
    {
        return [
            'oddiy tire' => ['2-1', 2, 1],
            'ikki nuqta' => ['3:0', 3, 0],
            'en dash' => ["2 \u{2013} 2", 2, 2],
            'em dash' => ["4 \u{2014} 1", 4, 1],
            'unicode minus' => ["5\u{2212}3", 5, 3],
            'qavsli izoh' => ['3 - 2 (AET)', 3, 2],
            'nol-nol' => ['0-0', 0, 0],
        ];
    }

    #[DataProvider('scores')]
    public function test_hisob_formatlari_ajratiladi(string $raw, int $home, int $away): void
    {
        $match = $this->createMatch();

        $this->asApi()->patchJson("/api/v1/matches/{$match->id}/score", ['score' => $raw])
            ->assertOk()
            ->assertJsonPath('score', "{$home}-{$away}");

        $this->assertSame([$home, $away], [$match->refresh()->home_score, $match->away_score]);
    }

    /** Matn ustuni yo'q — tanilmagan hisob 200 bilan jimgina yo'qolmasin. */
    #[DataProvider('badScores')]
    public function test_tanilmagan_hisob_422(string $raw): void
    {
        $match = $this->createMatch();
        $match->update(['home_score' => 1, 'away_score' => 1]);

        $this->asApi()->patchJson("/api/v1/matches/{$match->id}/score", ['score' => $raw])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('score');

        $this->assertSame('1-1', $match->fresh()->score_display);
    }

    /** @return list<array{0: string}> */
    public static function badScores(): array
    {
        return [['vs'], ['TBD'], ['? - ?'], ['7'], ['256-0'], ['0-99999']];
    }

    public function test_null_hisob_va_ligani_tozalaydi(): void
    {
        $match = $this->createMatch();
        $match->update(['home_score' => 1, 'away_score' => 1, 'league_id' => League::sole()->id]);

        $this->asApi()->putJson("/api/v1/matches/{$match->id}", ['score' => null, 'league' => null])
            ->assertOk()
            ->assertJsonPath('score', null)
            ->assertJsonPath('league', null);

        $match->refresh();
        $this->assertSame([null, null, null], [$match->home_score, $match->away_score, $match->league_id]);
    }
}
