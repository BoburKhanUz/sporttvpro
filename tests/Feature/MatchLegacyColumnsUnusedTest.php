<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\League;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Stream;
use App\Models\Team;
use Database\Seeders\LanguageSeeder;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Ommaviy sahifalar jamoa, liga va hisobni FK va sonlardan ko'rsatadi.
 *
 * ──────────────────── NEGA BU TEST BOR ────────────────────
 * `matches` da ilgari home_team / away_team / league / score MATN ustunlari
 * bor edi (5.7 da o'chirildi). Endi nomning yagona manbai — relation, ya'ni
 * har bir sahifa uni eager-load qilishi SHART: unutilsa production'da N+1
 * so'rov, test va dev'da esa LazyLoadingViolationException.
 *
 * Bu testlar qaysi sahifa eager-load qilmayotganini ko'rsatadi va shablonlar
 * yo'q ustunga qaytib murojaat qilishini to'sadi.
 */
class MatchLegacyColumnsUnusedTest extends TestCase
{
    use RefreshDatabase;

    private SportMatch $match;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(LanguageSeeder::class);

        $sport = SportsCategory::create([
            'name' => 'Football', 'slug' => 'football', 'is_active' => true,
        ]);

        $home = Team::create(['name' => 'Arsenal', 'slug' => 'arsenal', 'sports_category_id' => $sport->id]);
        $away = Team::create(['name' => 'Chelsea', 'slug' => 'chelsea', 'sports_category_id' => $sport->id]);

        $league = League::create([
            'name' => 'Premier League', 'slug' => 'premier-league',
            'sports_category_id' => $sport->id, 'provider' => 'espn',
            'current_season' => '2026-2027',
        ]);

        $this->match = SportMatch::create([
            'slug' => 'arsenal-vs-chelsea',
            'sports_category_id' => $sport->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'league_id' => $league->id,
            'home_score' => 2,
            'away_score' => 1,
            'status' => 'live',
            'kickoff_at' => now()->subHour(),
        ]);

        // ──────────────── IKKINCHI MATCH — KO'R NUQTANI YOPADI ────────────────
        // Birinchi match `live`, ya'ni u bosh sahifada IKKI manbadan chiqadi:
        // `$featuredMatches` (controller) va jonli skorbord vidjeti (u o'z
        // payload'ini o'zi eager-load qiladi). Shuning uchun HomeController'dan
        // eager-load'ni olib tashlasam ham jamoa nomi skorborddan chiqaverardi
        // va test buni SEZMASDI — mutatsiya bilan tekshirganda aniqlandi.
        //
        // Bu match ataylab 10 SOATDAN keyin: skorbord faqat jonli va keyingi
        // 6 soatni oladi, ya'ni u YAGONA `$featuredMatches` orqali ko'rinadi.
        $farHome = Team::create(['name' => 'Fulham', 'slug' => 'fulham', 'sports_category_id' => $sport->id]);
        $farAway = Team::create(['name' => 'Brentford', 'slug' => 'brentford', 'sports_category_id' => $sport->id]);

        SportMatch::create([
            'slug' => 'fulham-vs-brentford',
            'sports_category_id' => $sport->id,
            'home_team_id' => $farHome->id,
            'away_team_id' => $farAway->id,
            'league_id' => $league->id,
            'status' => 'scheduled',
            'kickoff_at' => now()->addHours(10),
        ]);

        // ──────────────── HAR RO'YXATDA KAMIDA IKKI MATCH ────────────────
        // Laravel lazy-load himoyasini faqat 2+ qator o'qilganda yoqadi. Jonli
        // va kelgusi ro'yxatda bittadan match bo'lsa, eager-load olib
        // tashlansa ham relation jim yuklanib, sahifa testlari yashil qolardi
        // (mutatsiya bilan aniqlandi).
        foreach (['live' => now()->subMinutes(30), 'scheduled' => now()->addHours(11)] as $status => $kickoffAt) {
            SportMatch::factory()->inLeague($league)->create(['status' => $status, 'kickoff_at' => $kickoffAt]);
        }
    }

    /**
     * @return list<array{0: string}>
     */
    public static function pages(): array
    {
        return [
            'bosh sahifa' => ['/en'],
            "o'yinlar ro'yxati" => ['/en/matches'],
            'kategoriya' => ['/en/category/football'],
            'match sahifasi' => ['/en/match/arsenal-vs-chelsea'],
        ];
    }

    /**
     * Jamoa nomlari chiqishi SHART.
     *
     * @dataProvider pages
     */
    public function test_sahifa_jamoa_nomini_korsatadi(string $url): void
    {
        $html = $this->get($url)->assertOk()->getContent();

        $this->assertStringContainsString('Arsenal', $html,
            "«{$url}» da uy egasining nomi yo'q — relation eager-load qilinmagan bo'lishi mumkin.");
        $this->assertStringContainsString('Chelsea', $html,
            "«{$url}» da mehmon jamoa nomi yo'q.");
    }

    /**
     * BOSH SAHIFA — aynan `$featuredMatches` yo'li.
     *
     * Yuqoridagi test bosh sahifada ko'r nuqtaga ega edi: jonli match
     * skorbord vidjetidan ham chiqadi va u o'z payload'ini o'zi
     * eager-load qiladi, ya'ni HomeController'dagi eager-load yo'qolsa ham
     * nom ko'rinaverardi. Bu match 10 soatdan keyin — skorbord uni
     * OLMAYDI (u faqat jonli + 6 soatni qamraydi).
     */
    public function test_bosh_sahifadagi_featured_matches_eager_load_qilinadi(): void
    {
        $html = $this->get('/en')->assertOk()->getContent();

        $this->assertStringContainsString('Fulham', $html,
            'HomeController::$featuredMatches homeTeam ni eager-load qilmayapti.');
        $this->assertStringContainsString('Brentford', $html,
            'HomeController::$featuredMatches awayTeam ni eager-load qilmayapti.');
    }

    /**
     * KANAL SAHIFASI — alohida test.
     *
     * Kanal sahifasi `pages()` ro'yxatiga kirmaydi, chunki u oqimli kanal
     * mavjudligini talab qiladi. Usiz `ChannelController` dagi eager-load
     * umuman tekshirilmasdi — mutatsiya bilan aniqlandi (uni olib
     * tashlaganimda birorta test qulamadi).
     */
    public function test_kanal_sahifasi_jamoa_nomini_korsatadi(): void
    {
        $channel = Channel::create([
            'name' => 'beIN Sports',
            'slug' => 'bein-sports',
            'is_active' => true,
            'priority' => 10,
        ]);

        Stream::create([
            'channel_id' => $channel->id,
            'label' => 'HD',
            'url' => 'https://example.test/stream.m3u8',
            'is_active' => true,
            'is_primary' => true,
        ]);

        SportMatch::query()->update(['channel_id' => $channel->id]);

        $html = $this->get('/en/channel/bein-sports')->assertOk()->getContent();

        $this->assertStringContainsString('Arsenal', $html,
            'ChannelController homeTeam ni eager-load qilmayapti.');
        $this->assertStringContainsString('Chelsea', $html,
            'ChannelController awayTeam ni eager-load qilmayapti.');
    }

    /** Hisob `home_score`/`away_score` dan yasaladi. */
    public function test_hisob_sonlardan_yasaladi(): void
    {
        $fresh = $this->match->fresh();

        $this->assertSame('2-1', $fresh->score_display);

        $html = $this->get('/en/match/arsenal-vs-chelsea')->assertOk()->getContent();

        $this->assertStringContainsString('2-1', $html);
    }

    /**
     * Yuklanmagan relation BALAND OVOZDA yiqilsin. Zaxira qiymat ("TBD", null)
     * qaytarsa, eager-load unutilgan sahifa yashil test ostida noto'g'ri
     * ma'lumot ko'rsatardi.
     *
     * RO'YXAT ATAYLAB: Laravel himoyani faqat 2+ qator o'qilganda yoqadi,
     * bitta o'qilgan modelda relation jim yuklanadi (N+1 bo'lmagani uchun).
     */
    public function test_yuklanmagan_relation_jim_otmaydi(): void
    {
        $match = SportMatch::orderBy('id')->get()->first();

        foreach (['displayHomeTeam', 'displayAwayTeam', 'displayLeague'] as $method) {
            try {
                $value = $match->{$method}();
                $this->fail("{$method}() yuklanmagan relation bilan qaytardi: ".var_export($value, true));
            } catch (LazyLoadingViolationException $e) {
                $this->assertSame(SportMatch::class, $e->model);
            }
        }
    }

    /**
     * Deploy oynasi: kesh'da (`home.matches`) hali matn atributli eski model
     * bor. `league` atributi relation'dan ustun tursa sahifa 500 berardi.
     */
    public function test_keshdagi_eski_model_liga_nomini_buzmaydi(): void
    {
        $match = $this->match->fresh('league');
        $match->setRawAttributes(['league' => 'ESKI MATN'] + $match->getAttributes());

        $this->assertSame('Premier League', $match->displayLeague());
    }

    /** Liga nomi ham FK dan kelishi kerak. */
    public function test_liga_nomi_fk_dan_keladi(): void
    {
        $html = $this->get('/en/match/arsenal-vs-chelsea')->assertOk()->getContent();

        $this->assertStringContainsString('Premier League', $html);
    }

    /**
     * Shablonlarda xom matn ustuniga murojaat QAYTIB PAYDO BO'LMASIN.
     *
     * Yangi sahifa qo'shilganda oson unutiladi. Ustun yo'q: dev'da xato
     * chiqadi, production'da esa o'sha joy jimgina bo'sh qoladi.
     */
    public function test_ommaviy_shablonlarda_xom_ustun_qolmagan(): void
    {
        $offenders = [];

        foreach ([resource_path('views/pages'), resource_path('views/components')] as $dir) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir));

            foreach ($files as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                $contents = (string) file_get_contents($file->getPathname());

                // Nimani ushlaymiz va nimani YO'Q:
                //   ✗ `->home_team`            — eski MATN ustuni (shuni qidiramiz)
                //   ✓ `->home_team_id`         — FK, bu normal
                //   ✓ `->home_team_logo_url`   — boshqa ustun
                //   ✓ `->league->name`         — RELATION traversali, matn ustuni emas
                //   ✓ `->league?->name`        — xuddi shunday
                //
                // Oxirgi ikkitasi muhim: `Standing` va `Team` modellarida
                // `league` — bu relation. Ularni ham ushlab olsak, test
                // soxta signal berardi (team/show.blade.php da aynan shu
                // bo'ldi) va asta-sekin unga ishonmay qo'yishardi.
                if (preg_match('/->(home_team|away_team|league|score)\b(?!\s*(\?->|->))(?![\w_])/', $contents)) {
                    $offenders[] = str_replace(resource_path('views/'), '', $file->getPathname());
                }
            }
        }

        $this->assertSame([], $offenders, implode("\n", [
            'Quyidagi shablonlar o\'chirilgan MATN ustuniga murojaat qilyapti.',
            'Production\'da u joy bo\'sh chiqadi — displayHomeTeam() /',
            'displayAwayTeam() / displayLeague() / score_display ishlating:',
            ...array_map(fn ($f) => "  · {$f}", $offenders),
        ]));
    }
}
