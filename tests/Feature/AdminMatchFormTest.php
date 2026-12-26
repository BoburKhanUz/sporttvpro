<?php

namespace Tests\Feature;

use App\Models\League;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Standing;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Admin'dagi match tahriri OMMAVIY SAHIFADA ko'rinishi kerak.
 *
 * Regressiya: sayt FK va home_score/away_score dan o'qiydigan bo'lgach
 * (c462a87), admin eski matn ustunlariga yozishda qolgan edi. Forma "Match
 * updated" derdi, sayt esa eski jamoa va eski hisobni ko'rsatardi. Shuning
 * uchun bu yerda bazadagi ustun emas, tashrifchi ko'radigan HTML tekshiriladi.
 */
class AdminMatchFormTest extends TestCase
{
    use RefreshDatabase;

    private SportsCategory $sport;

    private Team $arsenal;

    private Team $chelsea;

    private Team $liverpool;

    private League $epl;

    private SportMatch $match;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Storage::fake('public');
        $this->seed(LanguageSeeder::class);

        $this->sport = SportsCategory::create(['name' => 'Football', 'slug' => 'football', 'is_active' => true]);

        [$this->arsenal, $this->chelsea, $this->liverpool] = array_map(
            fn (string $name) => Team::create([
                'name' => $name,
                'sports_category_id' => $this->sport->id,
                'logo' => 'https://logos.test/'.strtolower($name).'.png',
            ]),
            ['Arsenal', 'Chelsea', 'Liverpool'],
        );

        $this->epl = League::factory()->create([
            'name' => 'Premier League', 'slug' => 'epl', 'sports_category_id' => $this->sport->id,
        ]);

        $this->match = SportMatch::factory()
            ->between($this->arsenal, $this->chelsea)
            ->inLeague($this->epl)
            ->live(1, 0)
            ->create(['slug' => 'test-match']);

        $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'home_team_id' => $this->arsenal->id,
            'away_team_id' => $this->chelsea->id,
            'league_id' => $this->epl->id,
            'sports_category_id' => $this->sport->id,
            'kickoff_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'status' => 'live',
            'home_score' => 1,
            'away_score' => 0,
        ], $overrides);
    }

    private function save(array $overrides = []): void
    {
        $this->put("/admin/matches/{$this->match->id}", $this->payload($overrides))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.matches.index'));
    }

    public function test_tahrir_match_sahifasida_korinadi(): void
    {
        $url = '/en/match/test-match';
        $this->get($url)->assertOk()->assertSee('Arsenal vs Chelsea');

        $this->save(['home_team_id' => $this->liverpool->id, 'home_score' => 3, 'away_score' => 2]);

        $html = $this->get($url)
            ->assertOk()
            ->assertSee('Liverpool vs Chelsea')
            ->assertSee('https://logos.test/liverpool.png')
            ->getContent();

        $this->assertStringNotContainsString('Arsenal', $html, 'Eski jamoa sahifada (sarlavha, logo yoki matnda) qolib ketdi.');
        $this->assertMatchesRegularExpression('/3\s*[-–:]\s*2/u', strip_tags($html), 'Yangi hisob chiqmadi.');
    }

    public function test_match_sahifasi_sarlavhasi_ham_fk_dan_olinadi(): void
    {
        $this->get('/en/match/test-match')->assertOk()
            ->assertSee('<title>Arsenal vs Chelsea', false);
    }

    /** Kesh avval ESKI qiymat bilan to'ldiriladi — invalidatsiya ham sinaladi. */
    public function test_tahrir_bosh_sahifa_va_skorbordda_darhol_korinadi(): void
    {
        $this->get('/en')->assertOk()->assertSee('Arsenal');
        $this->getJson('/api/live/scores')->assertOk()->assertJsonPath('live.0.home', 'Arsenal');

        $this->save(['home_team_id' => $this->liverpool->id, 'home_score' => 3, 'away_score' => 2]);

        $this->get('/en')->assertOk()->assertSee('Liverpool')->assertDontSee('Arsenal');
        $this->getJson('/api/live/scores')
            ->assertOk()
            ->assertJsonPath('live.0.home', 'Liverpool')
            ->assertJsonPath('live.0.home_score', 3)
            ->assertJsonPath('live.0.away_score', 2);
    }

    /** Jamoa almashganda mini-jadval eski jamoa atrofida qolmasin. */
    public function test_jamoa_almashganda_mini_jadval_keshi_yangilanadi(): void
    {
        foreach ([[1, $this->arsenal], [2, $this->chelsea], [9, $this->liverpool]] as [$position, $team]) {
            Standing::create([
                'league_id' => $this->epl->id, 'team_id' => $team->id,
                'season' => '2026-2027', 'position' => $position,
            ]);
        }

        $this->get('/en/match/test-match')->assertOk()->assertDontSee('Liverpool');

        $this->save(['home_team_id' => $this->liverpool->id]);

        $this->get('/en/match/test-match')->assertOk()
            ->assertViewHas('miniStandings', fn ($groups) => $groups->flatten(1)
                ->pluck('team_id')->contains($this->liverpool->id));
    }

    public function test_hisobni_tozalash_eski_hisobni_qaytarmaydi(): void
    {
        $this->save(['home_score' => '', 'away_score' => '']);

        $this->match->refresh();
        $this->assertNull($this->match->home_score);
        $this->assertNull($this->match->score_display);
    }

    public function test_yangi_match_liga_mavsumi_va_jamoa_logosini_oladi(): void
    {
        $this->post('/admin/matches', $this->payload(['home_team_id' => $this->liverpool->id]))
            ->assertSessionHasNoErrors();

        $match = SportMatch::where('home_team_id', $this->liverpool->id)->sole();

        $this->assertSame('liverpool-vs-chelsea-live-stream', $match->slug);
        $this->assertSame('2026-2027', $match->season);
        $this->assertSame('https://logos.test/liverpool.png', $match->home_team_logo);
        $this->get("/en/match/{$match->slug}")->assertOk()->assertSee('Liverpool vs Chelsea');
    }

    public function test_notogri_kiritish_rad_etiladi(): void
    {
        $url = "/admin/matches/{$this->match->id}";

        $this->put($url, $this->payload(['home_team_id' => $this->chelsea->id]))->assertSessionHasErrors('home_team_id');
        $this->put($url, $this->payload(['home_team_id' => 999999]))->assertSessionHasErrors('home_team_id');
        $this->put($url, $this->payload(['league_id' => 999999]))->assertSessionHasErrors('league_id');
        $this->put($url, $this->payload(['away_score' => '']))->assertSessionHasErrors('away_score');
        $this->put($url, $this->payload(['home_score' => 256]))->assertSessionHasErrors('home_score');

        // Eski shakl: matn yuborilsa jim qabul qilinmasin
        $this->put($url, ['home_team' => 'Liverpool', 'away_team' => 'Chelsea', 'kickoff_at' => now(), 'status' => 'live'])
            ->assertSessionHasErrors(['home_team_id', 'away_team_id']);

        $this->assertSame($this->arsenal->id, $this->match->fresh()->home_team_id);
    }

    public function test_band_slug_rad_etiladi_ozinikisi_emas(): void
    {
        $this->post('/admin/matches', $this->payload(['slug' => 'test-match']))->assertSessionHasErrors('slug');
        $this->save(['slug' => 'test-match']);
    }

    public function test_formalar_select_va_ikkita_son_korsatadi(): void
    {
        $this->get('/admin/matches/create')->assertOk()
            ->assertSee('name="home_team_id"', false)
            ->assertSee('name="away_team_id"', false)
            ->assertSee('name="league_id"', false)
            ->assertSee('name="home_score"', false)
            ->assertDontSee('name="home_team"', false)
            ->assertDontSee('name="score"', false);

        $html = $this->get("/admin/matches/{$this->match->id}/edit")->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/value="'.$this->arsenal->id.'"\s+selected\s*>Arsenal</', $html);
        $this->assertMatchesRegularExpression('/value="'.$this->epl->id.'"\s+selected\s*>Premier League</', $html);
        $this->assertStringContainsString('name="home_score" min="0" max="255" value="1"', $html);
        $this->assertStringContainsString('name="away_score" min="0" max="255" value="0"', $html);
    }

    /** Pley-off: import juftlikni bilmagan, admin aniqlangach jamoani tanlaydi. */
    public function test_nomalum_jamoa_ornini_admin_toldiradi(): void
    {
        $this->match->update(['home_team_id' => null, 'home_team_logo' => null]);

        $this->get('/admin/matches')->assertOk()->assertSee('TBD vs Chelsea');
        $this->get('/en/match/test-match')->assertOk()->assertSee('TBD vs Chelsea');
        $this->get("/admin/matches/{$this->match->id}/edit")->assertOk();

        $this->save(['home_team_id' => $this->liverpool->id]);

        $this->get('/en/match/test-match')->assertOk()->assertSee('Liverpool vs Chelsea');
        $this->assertSame('https://logos.test/liverpool.png', $this->match->fresh()->home_team_logo);
    }

    public function test_royxat_va_qidiruv_fk_nomlari_bilan_ishlaydi(): void
    {
        // Ikkinchi qator: bittasida lazy-load himoyasi yoqilmaydi va
        // ro'yxatdagi unutilgan eager-load sezilmasdi.
        SportMatch::factory()->between($this->arsenal, $this->chelsea)->inLeague($this->epl)->scheduled()->create();

        foreach (['arsen', 'CHELS', 'premier'] as $q) {
            $this->get("/admin/matches?q={$q}")->assertOk()
                ->assertSee('Arsenal vs Chelsea')
                ->assertSee('Premier League')
                ->assertSee('1-0');
        }

        $this->get('/admin/matches?q=liverpool')->assertOk()->assertDontSee('Arsenal vs Chelsea');
    }

    /** `teams` dan ko'chirilgan yo'lni o'chirsak, jamoa logosi hamma joyda yo'qolardi. */
    public function test_jamoaning_oz_logo_fayli_ochirilmaydi(): void
    {
        Storage::disk('public')->put('teams/arsenal.png', 'x');
        $this->match->update(['home_team_logo' => 'teams/arsenal.png']);

        $this->save(['home_team_logo' => UploadedFile::fake()->image('a.png')]);
        Storage::disk('public')->assertExists('teams/arsenal.png');

        $uploaded = $this->match->fresh()->home_team_logo;
        Storage::disk('public')->assertExists($uploaded);

        $this->delete("/admin/matches/{$this->match->id}");
        Storage::disk('public')->assertMissing($uploaded);
    }
}
