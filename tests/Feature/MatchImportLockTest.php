<?php

namespace Tests\Feature;

use App\Models\League;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Team;
use App\Models\User;
use App\Services\SportsData\Contracts\SportsDataProvider;
use App\Services\SportsData\DTO\FixtureData;
use App\Services\SportsData\DTO\MatchDetailData;
use App\Services\SportsData\SportsDataManager;
use Carbon\CarbonPeriod;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Admin qo'lda tahrirlagan maydonni avtomatik yozuvchilar bosmasligi kerak.
 *
 * Regressiya: `matches:fetch --scores` (har 5 daqiqa) va `matches:fetch`
 * (har 6 soat) admin tuzatgan jamoa/hisobni jimgina manbanikiga qaytarardi.
 *
 * Testlar ATAYLAB butun yo'lni yuradi: forma HTML dan o'qilgan qiymatlar →
 * PUT → haqiqiy buyruq. Qulfni qo'lda qo'yib sinash "forma hamma maydonni
 * yuboradi" muammosini ko'rsatmagan bo'lardi.
 */
class MatchImportLockTest extends TestCase
{
    use RefreshDatabase;

    private const EXTERNAL_ID = 'espn:401878737';

    private SportsCategory $sport;

    private Team $arsenal;

    private Team $chelsea;

    private Team $liverpool;

    private League $epl;

    private League $cup;

    private SportMatch $match;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Storage::fake('public');
        $this->seed(LanguageSeeder::class);
        Carbon::setTestNow('2026-12-26 16:00:00');

        $this->sport = SportsCategory::create(['name' => 'Football', 'slug' => 'football', 'is_active' => true]);

        [$this->arsenal, $this->chelsea, $this->liverpool] = array_map(
            fn (string $name) => Team::create([
                'name' => $name,
                'sports_category_id' => $this->sport->id,
                'logo' => $this->logo($name),
            ]),
            ['Arsenal', 'Chelsea', 'Liverpool'],
        );

        [$this->epl, $this->cup] = array_map(fn (string $name) => League::factory()->create([
            'name' => $name, 'sports_category_id' => $this->sport->id, 'provider' => 'espn',
            'is_active' => true, 'current_season' => $name === 'FA Cup' ? '2026' : '2026-2027',
        ]), ['Premier League', 'FA Cup']);

        $this->match = SportMatch::factory()
            ->between($this->arsenal, $this->chelsea)
            ->inLeague($this->epl)
            ->live(1, 0)
            ->create([
                'slug' => 'test-match',
                'external_id' => self::EXTERNAL_ID,
                'external_source' => 'espn',
                'home_team_logo' => $this->logo('Arsenal'),
                'away_team_logo' => $this->logo('Chelsea'),
                'venue' => 'Emirates Stadium',
                // Soniyali vaqt: datetime-local soniyani tashlab yuboradi, bu
                // esa "o'zgargan" deb hisoblanmasligi kerak.
                'kickoff_at' => '2026-12-26 15:00:37',
            ]);

        $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    private function logo(string $name): string
    {
        return 'https://logos.test/'.strtolower($name).'.png';
    }

    /* ── Yordamchilar ── */

    /** Manba nima deyishini belgilab, buyruqni yurgizadi. */
    private function import(array $fixture = [], bool $scores = false): void
    {
        $data = new FixtureData(...array_merge([
            'externalId' => self::EXTERNAL_ID,
            'homeTeamName' => 'Arsenal',
            'awayTeamName' => 'Chelsea',
            'homeTeamLogo' => $this->logo('Arsenal'),
            'awayTeamLogo' => $this->logo('Chelsea'),
            'kickoffAt' => Carbon::parse('2026-12-26 15:00:37', 'UTC'),
            'status' => 'live',
            'homeScore' => 1,
            'awayScore' => 0,
            'minute' => 60,
            // Matn FK dagi nomdan ATAYLAB farqli — ESPN haqiqatan shunday beradi.
            'league' => 'English Premier League',
            'round' => 'Matchday 18',
            'venue' => 'Emirates Stadium',
            'season' => '2026-2027',
        ], $fixture));

        $provider = new class($data) implements SportsDataProvider
        {
            public function __construct(private FixtureData $data) {}

            public function name(): string
            {
                return 'espn';
            }

            public function supports(League $league): bool
            {
                return true;
            }

            public function standings(League $league, string $season): Collection
            {
                return collect();
            }

            public function fixtures(League $league, CarbonPeriod $period): Collection
            {
                return collect([$this->data]);
            }

            public function liveScores(League $league): Collection
            {
                return collect([$this->data]);
            }

            public function matchDetail(SportMatch $match): ?MatchDetailData
            {
                return null;
            }
        };

        $manager = $this->app->make(SportsDataManager::class);
        $manager->forgetDrivers();
        $manager->extend('espn', fn () => $provider);

        // Liga ATAYLAB aniq beriladi: o'yin boshqa ligaga ko'chirilgan
        // bo'lsa ham manba uni o'z ligasi javobida qaytaraveradi.
        $exit = Artisan::call('matches:fetch', [
            '--league' => $this->epl->slug, '--scores' => $scores, '--all' => $scores,
        ]);
        $this->assertSame(0, $exit, Artisan::output());
    }

    /**
     * Tahrir formasini ochib, brauzer yuboradigan HAMMA maydonni o'qiydi.
     *
     * @return array<string, mixed>
     */
    private function openForm(): array
    {
        $html = $this->get("/admin/matches/{$this->match->id}/edit")->assertOk()->getContent();

        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        $xpath = new \DOMXPath($dom);
        $form = '//form[contains(@action, "/admin/matches/'.$this->match->id.'")]';
        $pairs = [];

        foreach ($xpath->query("{$form}//input[@name] | {$form}//textarea[@name] | {$form}//select[@name]") as $el) {
            if ($el->nodeName === 'select') {
                $selected = $xpath->query('.//option[@selected]', $el)->item(0) ?? $xpath->query('.//option', $el)->item(0);
                $value = $selected?->getAttribute('value') ?? '';
            } elseif ($el->nodeName === 'textarea') {
                $value = $el->textContent;
            } elseif ($el->getAttribute('type') === 'file'
                || ($el->getAttribute('type') === 'checkbox' && ! $el->hasAttribute('checked'))) {
                continue;
            } else {
                $value = $el->getAttribute('value');
            }

            $pairs[] = urlencode($el->getAttribute('name')).'='.urlencode($value);
        }

        parse_str(implode('&', $pairs), $fields);

        return $fields;
    }

    private function submit(array $fields): void
    {
        $this->put("/admin/matches/{$this->match->id}", $fields)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.matches.index'));

        $this->match->refresh();
    }

    private function edit(array $changes = []): void
    {
        $this->submit(array_merge($this->openForm(), $changes));
    }

    private function column(string $name): mixed
    {
        return $this->match->fresh()->getAttributes()[$name];
    }

    /* ── Import admin tahririni bosmaydi ── */

    public function test_jonli_yangilash_admin_hisobini_bosmaydi(): void
    {
        $this->edit(['home_score' => 3, 'away_score' => 2]);
        $this->import(['homeScore' => 1, 'awayScore' => 1, 'minute' => 77], scores: true);

        $this->assertSame([3, 2, '3-2'], [
            $this->column('home_score'), $this->column('away_score'), $this->column('score'),
        ]);
        $this->assertSame(77, $this->column('minute'), 'Qulflanmagan maydon ham to\'xtab qoldi.');
    }

    /** Bitta boolean bayroq yetarli bo'lmasligining sababi aynan shu. */
    public function test_jamoa_tuzatilsa_jonli_hisob_toxtamaydi(): void
    {
        $this->edit(['home_team_id' => $this->liverpool->id]);

        $this->import(['homeScore' => 2, 'awayScore' => 0], scores: true);
        $this->import(['homeScore' => 2, 'awayScore' => 0, 'status' => 'finished']);

        $this->match->refresh()->load(['homeTeam', 'awayTeam']);
        $this->assertSame('Liverpool', $this->match->displayHomeTeam());
        $this->assertSame('Liverpool', $this->match->home_team, 'Matn ustuni FK dan ajralib ketdi.');
        $this->assertSame($this->logo('Liverpool'), $this->match->home_team_logo);
        $this->assertSame('Chelsea', $this->match->displayAwayTeam());
        $this->assertSame('2-0', $this->match->score_display);
        $this->assertSame('finished', $this->match->status);
        $this->assertSame(['home_team'], $this->match->locked_fields);

        $this->get('/en/match/test-match')->assertOk()->assertSee('Liverpool vs Chelsea');
    }

    /** Qulflangan tomonning manbadagi nomi uchun `teams` ga keraksiz yozuv qo'shilmasin. */
    public function test_qulflangan_jamoa_uchun_yangi_jamoa_yaratilmaydi(): void
    {
        $this->edit(['home_team_id' => $this->liverpool->id]);
        $this->import(['homeTeamName' => 'Xato Nomli Klub']);

        $this->assertSame(3, Team::count());
        $this->assertSame($this->liverpool->id, $this->column('home_team_id'));
    }

    /**
     * @param  array<string, mixed>  $change
     * @param  array<string, mixed>  $source
     * @param  array<string, mixed>  $expected
     */
    #[DataProvider('fields')]
    public function test_har_bir_guruh_import_dan_himoyalanadi(string $group, array $change, array $source, array $expected): void
    {
        // Liga/jamoa id lari data provider ichida hali mavjud emas
        $change = array_map(fn ($v) => $v instanceof \Closure ? $v($this) : $v, $change);
        $expected = array_map(fn ($v) => $v instanceof \Closure ? $v($this) : $v, $expected);

        $this->edit($change);
        $this->assertSame([$group], $this->match->locked_fields);

        $this->import($source);

        foreach ($expected as $column => $value) {
            $this->assertSame($value, $this->column($column), "{$column} import bilan bosildi.");
        }
    }

    /** @return array<string, array<int, mixed>> */
    public static function fields(): array
    {
        return [
            'mehmon' => ['away_team', ['away_team_id' => fn (self $t) => $t->liverpool->id], [],
                ['away_team_id' => fn (self $t) => $t->liverpool->id, 'away_team' => 'Liverpool', 'away_team_logo' => 'https://logos.test/liverpool.png']],
            'liga' => ['league', ['league_id' => fn (self $t) => $t->cup->id], [],
                ['league_id' => fn (self $t) => $t->cup->id, 'league' => 'FA Cup', 'season' => '2026']],
            'liga tozalandi' => ['league', ['league_id' => ''], [],
                ['league_id' => null, 'league' => null, 'season' => null]],
            'hisob tozalandi' => ['score', ['home_score' => '', 'away_score' => ''], [],
                ['home_score' => null, 'away_score' => null, 'score' => null]],
            'status' => ['status', ['status' => 'postponed'], [], ['status' => 'postponed']],
            'vaqt' => ['kickoff', ['kickoff_at' => '2026-12-26T18:30'], [], ['kickoff_at' => '2026-12-26 18:30:00']],
            'stadion' => ['venue', ['venue' => 'Wembley'], [], ['venue' => 'Wembley']],
            'stadion tozalandi' => ['venue', ['venue' => ''], [], ['venue' => null]],
            'sport tozalandi' => ['sport', ['sports_category_id' => ''], [], ['sports_category_id' => null]],
        ];
    }

    public function test_yuklangan_logo_himoyalanadi(): void
    {
        $this->edit(['home_team_logo' => UploadedFile::fake()->image('a.png')]);
        $uploaded = $this->column('home_team_logo');
        $this->assertStringStartsWith('matches/', $uploaded);

        $this->import();

        $this->assertSame($uploaded, $this->column('home_team_logo'));
    }

    /* ── Faqat haqiqatan o'zgargani qulflanadi ── */

    public function test_ozgarishsiz_saqlash_hech_narsani_qulflamaydi(): void
    {
        // Import matn ustunini FK nomidan farqli yozadi; saqlashda u
        // tekislanadi, lekin bu admin tahriri EMAS.
        $this->import();
        $this->assertSame('English Premier League', $this->column('league'));

        $this->edit();
        $this->assertNull($this->match->locked_fields);
        $this->assertSame('2026-12-26 15:00:37', $this->column('kickoff_at'));

        $this->import(['homeScore' => 4, 'awayScore' => 4, 'status' => 'finished', 'venue' => 'Wembley']);
        $this->assertSame(['4-4', 'finished', 'Wembley'], [
            $this->column('score'), $this->column('status'), $this->column('venue'),
        ]);
    }

    public function test_import_yozmaydigan_maydon_qulflamaydi(): void
    {
        $this->edit(['description' => 'Yangi matn', 'is_featured' => 1, 'meta_title' => 'SEO']);

        $this->assertSame('Yangi matn', $this->match->description);
        $this->assertNull($this->match->locked_fields);
    }

    /**
     * Eski yozuv: FK va sonli hisob bo'sh. Forma ularni nom va "1-0" matnidan
     * o'zi to'ldiradi — admin hech narsa o'zgartirmagan.
     */
    public function test_forma_ozi_toldirgan_qiymat_tahrir_hisoblanmaydi(): void
    {
        $this->match->update(['home_team_id' => null, 'home_score' => null, 'away_score' => null]);

        $this->edit();

        $this->assertNull($this->match->locked_fields);
        $this->assertSame($this->arsenal->id, $this->match->home_team_id);
        $this->assertSame(1, $this->match->home_score);
    }

    /**
     * Forma ochiq turganda import hisobni yangiladi. Admin faqat stadionni
     * tuzatdi — eski hisob na qaytib yozilsin, na qulflansin.
     */
    public function test_eskirgan_forma_yangi_hisobni_bosmaydi_va_qulflamaydi(): void
    {
        $form = $this->openForm();
        $this->import(['homeScore' => 2, 'awayScore' => 1, 'status' => 'finished', 'kickoffAt' => Carbon::parse('2026-12-26 15:30', 'UTC')]);

        $this->submit(['venue' => 'Wembley'] + $form);

        $this->assertSame(['venue'], $this->match->locked_fields);
        $this->assertSame(['2-1', 2, 'finished', '2026-12-26 15:30:00', 'Wembley'], [
            $this->column('score'), $this->column('home_score'), $this->column('status'),
            $this->column('kickoff_at'), $this->column('venue'),
        ]);
    }

    public function test_qulflar_keyingi_tahrirda_saqlanib_toplanadi(): void
    {
        $this->edit(['venue' => 'Wembley']);
        $this->edit(['home_score' => 5]);

        $this->assertEqualsCanonicalizing(['venue', 'score'], $this->match->locked_fields);
    }

    /** Qo'lda yaratilgan o'yinga import tegmaydi — qulf faqat matches:finish ni to'xtatib qo'yardi. */
    public function test_import_qilinmagan_match_qulflanmaydi(): void
    {
        $this->match->update(['external_id' => null, 'status' => 'scheduled']);

        $this->edit(['status' => 'live']);
        $this->assertNull($this->match->locked_fields);

        $this->travel(5)->hours();
        Artisan::call('matches:finish');
        $this->assertSame('finished', $this->column('status'));
    }

    /* ── Qulfni ko'rish va yechish ── */

    public function test_qulf_korinadi_va_yechilgach_import_yana_yozadi(): void
    {
        $this->get('/admin/matches')->assertOk()->assertDontSee('data-import-locks', false);
        $this->get("/admin/matches/{$this->match->id}/edit")->assertDontSee('name="unlock[]"', false);

        $this->edit(['venue' => 'Wembley', 'home_score' => 5]);

        $this->get('/admin/matches')->assertOk()->assertSee('data-import-locks', false);
        $this->get("/admin/matches/{$this->match->id}/edit")
            ->assertSee('name="unlock[]" value="score"', false)
            ->assertSee('name="unlock[]" value="venue"', false)
            ->assertDontSee('name="unlock[]" value="status"', false);

        $this->edit(['unlock' => ['score']]);
        $this->assertSame(['venue'], $this->match->locked_fields);

        $this->import(['homeScore' => 1, 'awayScore' => 1]);
        $this->assertSame(['1-1', 1, 'Wembley'], [
            $this->column('score'), $this->column('home_score'), $this->column('venue'),
        ]);

        $this->edit(['unlock' => ['venue']]);
        $this->assertNull($this->match->locked_fields);
    }

    public function test_nomalum_qulf_nomi_rad_etiladi(): void
    {
        $this->put("/admin/matches/{$this->match->id}", ['unlock' => ['slug']] + $this->openForm())
            ->assertSessionHasErrors('unlock.0');
    }

    /* ── matches jadvaliga yozadigan boshqa yo'llar ── */

    public function test_finish_qulflangan_statusga_tegmaydi_qolganini_tugatadi(): void
    {
        $other = SportMatch::factory()->between($this->liverpool, $this->chelsea)->inLeague($this->epl)
            ->live(0, 0)->create(['kickoff_at' => '2026-12-26 15:00', 'external_id' => 'espn:2']);
        $overdue = SportMatch::factory()->between($this->liverpool, $this->arsenal)->inLeague($this->epl)
            ->scheduled()->create(['kickoff_at' => '2026-12-26 15:00']);
        $this->match->update(['status' => 'scheduled']);
        $this->edit(['status' => 'live']);

        $this->travel(5)->hours();
        $this->assertSame(0, Artisan::call('matches:finish'));

        $this->assertSame('live', $this->column('status'));
        $this->assertSame('finished', $other->fresh()->status);
        $this->assertSame('finished', $overdue->fresh()->status);
    }

    /** Mass update() observer'ni chetlab o'tardi: sahifa 'live' ni ko'rsatib turaverardi. */
    public function test_finish_bosh_sahifa_keshini_tozalaydi(): void
    {
        $this->travel(5)->hours();
        cache()->put('home.matches', 'eski', 600);

        Artisan::call('matches:finish');

        $this->assertNull(cache()->get('home.matches'));
    }

    public function test_api_qulflangan_maydonni_otkazib_yuboradi_va_aytadi(): void
    {
        config(['app.api_secret' => 'test-api-secret']);
        $this->edit(['home_team_id' => $this->liverpool->id, 'home_score' => 3, 'away_score' => 2, 'status' => 'postponed']);
        $this->withHeader('Authorization', 'Bearer test-api-secret');
        $url = "/api/v1/matches/{$this->match->id}";

        $this->patchJson("{$url}/score", ['score' => '0-0', 'status' => 'finished'])->assertOk()
            ->assertJsonPath('score', '3-2')
            ->assertJsonPath('status', 'postponed')
            ->assertJsonPath('skipped_locked', ['score', 'status']);
        $this->patchJson("{$url}/status", ['status' => 'finished'])->assertOk()
            ->assertJsonPath('status', 'postponed')
            ->assertJsonPath('skipped_locked', ['status']);
        $this->putJson($url, ['home_team' => 'Arsenal', 'score' => '0-0', 'venue' => 'Wembley'])->assertOk()
            ->assertJsonPath('skipped_locked', ['home_team', 'score']);

        $this->match->refresh();
        $this->assertSame([$this->liverpool->id, 'Liverpool', 3, 2, '3-2', 'postponed', 'Wembley'], [
            $this->match->home_team_id, $this->match->home_team, $this->match->home_score,
            $this->match->away_score, $this->match->score, $this->match->status, $this->match->venue,
        ]);
    }

    /** Qulfsiz matchda API javobi eskicha: mijoz yangi kalit kutmaydi. */
    public function test_api_qulfsiz_matchda_ozgarmagan(): void
    {
        config(['app.api_secret' => 'test-api-secret']);

        $this->withHeader('Authorization', 'Bearer test-api-secret')
            ->patchJson("/api/v1/matches/{$this->match->id}/score", ['score' => '2-2'])
            ->assertOk()
            ->assertExactJson(['id' => $this->match->id, 'score' => '2-2', 'status' => 'live']);
    }

    public function test_fix_logos_qulflangan_logoga_tegmaydi(): void
    {
        $this->edit(['home_team_id' => $this->liverpool->id]);
        $this->match->update(['external_id' => 'sportsdb_1']);
        Http::fake(['*' => Http::response(['events' => [[
            'strHomeTeamBadge' => 'https://x.test/h.png', 'strAwayTeamBadge' => 'https://x.test/a.png', 'strLeagueBadge' => null,
        ]]])]);

        Artisan::call('matches:fix-logos', ['--all' => true]);

        $this->assertSame($this->logo('Liverpool'), $this->column('home_team_logo'));
        $this->assertSame('https://x.test/a.png', $this->column('away_team_logo'));
    }

    public function test_migratsiya_orqaga_qaytadi_va_malumot_saqlanadi(): void
    {
        $migration = require database_path('migrations/2026_12_26_000001_add_locked_fields_to_matches_table.php');

        $migration->down();
        $this->assertFalse(Schema::hasColumn('matches', 'locked_fields'));
        $this->assertSame(1, SportMatch::count());

        $migration->up();
        $this->assertNull($this->match->fresh()->locked_fields);
    }
}
