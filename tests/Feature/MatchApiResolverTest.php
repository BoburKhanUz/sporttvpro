<?php

namespace Tests\Feature;

use App\Models\League;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * API jamoa/liga NOMLARINI FK larga bog'laydi.
 *
 * ──────────────────── NIMANI HIMOYA QILADI ────────────────────
 * `POST /api/v1/matches` tarixan `home_team` ni MATN sifatida qabul qiladi
 * va u to'g'ridan-to'g'ri `matches.home_team` ustuniga yozilardi. 5.7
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
            'home_team' => 'Arsenal',
            'away_team' => 'Chelsea',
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
}
