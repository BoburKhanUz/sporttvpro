<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\League;
use App\Models\SportMatch;
use App\Models\SportsCategory;
use App\Models\Stream;
use App\Models\Team;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Ommaviy sahifalar eski MATN ustunlarisiz ham ishlashi kerak.
 *
 * ──────────────────── NEGA BU TEST BOR ────────────────────
 * `matches` jadvalida ikkita haqiqat manbai yonma-yon turibdi:
 *     home_team / away_team / league / score   ← eski MATN ustunlari
 *     home_team_id / away_team_id / league_id  ← FK lar
 *     home_score / away_score                  ← sonlar
 *
 * 5.7 — eski ustunlarni olib tashlash. Lekin ularni o'chirishdan oldin
 * sahifalar FK YO'LIDAN ishlashini ISBOTLASH kerak, aks holda ustun
 * yo'qolgach jamoa nomlari JIMGINA g'oyib bo'lardi: `displayHomeTeam()`
 * relation yuklanmagan bo'lsa `null` qaytaradi va bu xato bermaydi.
 *
 * Shu test aynan shuni modellashtiradi: matn ustunlari BO'SHATILADI
 * (ustun hali bor, lekin qiymati yo'q — o'chirilgandan keyingi holatning
 * aynan o'zi) va sahifalar baribir jamoa nomini ko'rsatishi tekshiriladi.
 *
 * Agar bu testlar yashil bo'lsa — ustunlarni o'chirish XAVFSIZ.
 * Agar qizarsa — qaysi sahifa eager-load qilmayotgani ko'rinadi.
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
            // Eski matn ustunlari ATAYLAB to'ldiriladi...
            'home_team' => 'ESKI MATN UY',
            'away_team' => 'ESKI MATN MEHMON',
            'league' => 'ESKI MATN LIGA',
            'score' => '9-9',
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

        $far = SportMatch::create([
            'slug' => 'fulham-vs-brentford',
            'sports_category_id' => $sport->id,
            'home_team_id' => $farHome->id,
            'away_team_id' => $farAway->id,
            'league_id' => $league->id,
            'status' => 'scheduled',
            'kickoff_at' => now()->addHours(10),
            'home_team' => 'ESKI MATN UY 2',
            'away_team' => 'ESKI MATN MEHMON 2',
        ]);

        DB::table('matches')->where('id', $far->id)->update([
            'home_team' => '', 'away_team' => '', 'league' => '', 'score' => '',
        ]);

        // ...va darhol BO'SHATILADI. Ustunlar hali bor, lekin qiymatsiz —
        // ya'ni o'chirilgandan keyingi holatning aynan o'zi.
        // `DB::table` ATAYLAB: model mutatorlari va observerlari aralashmasin.
        DB::table('matches')->where('id', $this->match->id)->update([
            // BO'SH SATR, null emas: `home_team` va `away_team` ustunlari
            // NOT NULL. Ko'rsatish nuqtai nazaridan farqi yo'q — ikkalasi
            // ham "qiymat yo'q" degani va `displayHomeTeam()` uni qaytarsa
            // sahifada bo'shliq ko'rinadi.
            'home_team' => '',
            'away_team' => '',
            'league' => '',
            'score' => '',
        ]);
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
     * Jamoa nomlari matn ustunisiz ham chiqishi SHART.
     *
     * @dataProvider pages
     */
    public function test_sahifa_matn_ustunisiz_jamoa_nomini_korsatadi(string $url): void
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
    public function test_kanal_sahifasi_matn_ustunisiz_ishlaydi(): void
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

        $this->match->forceFill(['channel_id' => $channel->id])->save();

        $html = $this->get('/en/channel/bein-sports')->assertOk()->getContent();

        $this->assertStringContainsString('Arsenal', $html,
            'ChannelController homeTeam ni eager-load qilmayapti.');
        $this->assertStringContainsString('Chelsea', $html,
            'ChannelController awayTeam ni eager-load qilmayapti.');
        $this->assertStringNotContainsString('ESKI MATN', $html);
    }

    /** Eski matn hech qayerda ko'rinmasligi kerak (u bo'shatilgan). */
    public function test_eski_matn_qiymatlari_korinmaydi(): void
    {
        foreach (['/en', '/en/matches', '/en/match/arsenal-vs-chelsea'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertStringNotContainsString('ESKI MATN', $html,
                "«{$url}» hamon eski matn ustuniga tayanyapti.");
        }
    }

    /** Hisob `home_score`/`away_score` dan yasalishi kerak, `score` matnidan emas. */
    public function test_hisob_sonlardan_yasaladi(): void
    {
        $fresh = $this->match->fresh();

        $this->assertSame('2-1', $fresh->score_display);

        $html = $this->get('/en/match/arsenal-vs-chelsea')->assertOk()->getContent();

        $this->assertStringContainsString('2-1', $html);
        // "9-9" — bo'shatilgan `score` ustunidagi qiymat edi.
        $this->assertStringNotContainsString('9-9', $html);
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
     * Yangi sahifa qo'shilganda oson unutiladi, natijada o'sha sahifa
     * ustunlar o'chirilgach bo'shab qoladi.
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
            'Quyidagi shablonlar eski MATN ustuniga murojaat qilyapti.',
            'Ular ustunlar o\'chirilgach bo\'shab qoladi — displayHomeTeam() /',
            'displayAwayTeam() / displayLeague() / score_display ishlating:',
            ...array_map(fn ($f) => "  · {$f}", $offenders),
        ]));
    }
}
