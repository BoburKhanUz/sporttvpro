<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\News;
use App\Models\NewsTranslation;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * `/api/v1/news` noto'g'ri yoki takror ma'lumotda 500 bermaydi va hech narsani
 * jimgina yo'qotmaydi.
 */
class NewsApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(LanguageSeeder::class);
        config(['app.api_secret' => 'test-api-secret']);
        $this->withToken('test-api-secret');
    }

    /** @param  array<string, mixed>  $overrides */
    private function tr(array $overrides = []): array
    {
        return array_merge(['lang' => 'en', 'title' => 'Big Match', 'content' => '<p>Body</p>'], $overrides);
    }

    /** @param  array<string, mixed>  ...$translations */
    private function create(array ...$translations): TestResponse
    {
        return $this->postJson('/api/v1/news', ['translations' => $translations]);
    }

    private function langId(string $code): int
    {
        return (int) Language::where('code', $code)->value('id');
    }

    /* ── slug ── */

    public function test_takror_sarlavha_yangi_slug_oladi(): void
    {
        $this->create($this->tr())->assertCreated()->assertJsonPath('translations.0.slug', 'big-match');
        $this->create($this->tr())->assertCreated()->assertJsonPath('translations.0.slug', 'big-match-2');
        $this->create($this->tr())->assertCreated()->assertJsonPath('translations.0.slug', 'big-match-3');
    }

    public function test_boshqa_tildagi_bir_xil_slug_band_hisoblanmaydi(): void
    {
        $this->create($this->tr(), $this->tr(['lang' => 'uz']))->assertCreated();

        $this->assertSame(2, NewsTranslation::where('slug', 'big-match')->count());
    }

    public function test_ochirilgan_yangilik_slugi_ham_hisobga_olinadi(): void
    {
        $this->create($this->tr())->assertCreated();
        News::firstOrFail()->delete();

        $this->create($this->tr())->assertCreated()->assertJsonPath('translations.0.slug', 'big-match-2');
    }

    public function test_slugga_aylanmaydigan_sarlavha_bosh_slug_bermaydi(): void
    {
        $this->create($this->tr(['title' => '⚽🔥']))->assertCreated()->assertJsonPath('translations.0.slug', 'news');
        $this->create($this->tr(['title' => '!!!']))->assertCreated()->assertJsonPath('translations.0.slug', 'news-2');
    }

    public function test_aniq_berilgan_band_slug_422_va_yarim_yozuv_qolmaydi(): void
    {
        $this->create($this->tr(['slug' => 'taken']))->assertCreated();

        $this->create($this->tr(['lang' => 'uz']), $this->tr(['slug' => 'taken']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('translations.1.slug');

        $this->assertSame(1, News::count());
        $this->assertSame(1, NewsTranslation::count());
    }

    /** Tekshiruv va INSERT orasida parallel so'rov slugni egallab olgan holat. */
    public function test_parallel_sorov_slugni_egallasa_qayta_urinadi(): void
    {
        $this->create($this->tr(['title' => 'Rival']))->assertCreated();
        $this->collideOnceWith('rival');

        $this->create($this->tr())->assertCreated()->assertJsonPath('translations.0.slug', 'big-match');

        $this->assertSame(2, News::count(), 'Bekor qilingan urinishdan yetim yangilik qoldi.');
    }

    public function test_put_qayta_urinishda_yangilik_maydonlari_yoqolmaydi(): void
    {
        $this->create($this->tr(['lang' => 'uz', 'title' => 'Rival']))->assertCreated();
        $id = $this->create($this->tr())->json('id');
        $this->collideOnceWith('rival');

        $this->putJson("/api/v1/news/{$id}", [
            'source_name' => 'BBC',
            'translations' => [$this->tr(['lang' => 'uz'])],
        ])->assertOk();

        $this->assertSame('BBC', News::findOrFail($id)->source_name);
        $this->assertSame(2, News::findOrFail($id)->translations()->count());
    }

    /** Birinchi INSERT'ni band slugga majburlaydi — bazadan unique xatosi keladi. */
    private function collideOnceWith(string $takenSlug): void
    {
        $done = false;

        NewsTranslation::creating(function (NewsTranslation $t) use (&$done, $takenSlug): void {
            if (! $done) {
                $done = true;
                $t->slug = $takenSlug;
            }
        });
    }

    /* ── validatsiya ── */

    public function test_content_siz_yangi_tarjima_422(): void
    {
        $this->create(['lang' => 'en', 'title' => 'No body'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('translations.0.content');

        $this->assertSame(0, News::count());
    }

    #[DataProvider('badLanguages')]
    public function test_nomalum_yoki_ochirilgan_til_422(string $code): void
    {
        Language::where('code', 'es')->update(['status' => false]);

        $this->create($this->tr(), $this->tr(['lang' => $code]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('translations.1.lang');

        $this->assertSame(0, News::count());

        $id = $this->create($this->tr())->json('id');

        $this->putJson("/api/v1/news/{$id}", ['translations' => [$this->tr(['lang' => $code])]])
            ->assertUnprocessable();
    }

    /** @return array<string, array{string}> */
    public static function badLanguages(): array
    {
        return ['bazada yo\'q' => ['zz'], 'o\'chirilgan' => ['es']];
    }

    public function test_bitta_til_ikki_marta_kelsa_422(): void
    {
        $twice = [$this->tr(['lang' => 'uz']), $this->tr(['lang' => 'uz', 'title' => 'Other'])];

        $this->create(...$twice)->assertUnprocessable()->assertJsonValidationErrors('translations.0.lang');

        $id = $this->create($this->tr())->json('id');
        $this->putJson("/api/v1/news/{$id}", ['translations' => $twice])->assertUnprocessable();
    }

    /** SQLite varchar uzunligini tekshirmaydi — Postgres'da bu 500 edi. */
    public function test_ustundan_uzun_sarlavha_422(): void
    {
        $this->create($this->tr(['title' => str_repeat('a', 256)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('translations.0.title');
    }

    /* ── PUT ── */

    public function test_put_yangi_til_qoshadi_va_slug_yasaydi(): void
    {
        $this->create($this->tr(['lang' => 'uz']))->assertCreated();
        $id = $this->create($this->tr())->json('id');

        $this->putJson("/api/v1/news/{$id}", ['translations' => [$this->tr(['lang' => 'uz'])]])->assertOk();

        $this->assertDatabaseHas('news_translations', [
            'news_id' => $id, 'language_id' => $this->langId('uz'), 'slug' => 'big-match-2',
        ]);
    }

    public function test_put_yangi_til_content_siz_yoki_band_slug_bilan_422(): void
    {
        $this->create($this->tr(['lang' => 'uz', 'slug' => 'taken']))->assertCreated();
        $id = $this->create($this->tr())->json('id');

        $this->putJson("/api/v1/news/{$id}", [
            'source_name' => 'BBC',
            'translations' => [['lang' => 'uz', 'title' => 'X']],
        ])->assertUnprocessable()->assertJsonValidationErrors('translations.0.content');

        $this->putJson("/api/v1/news/{$id}", [
            'translations' => [$this->tr(['lang' => 'uz', 'slug' => 'taken'])],
        ])->assertUnprocessable()->assertJsonValidationErrors('translations.0.slug');

        $this->assertNull(News::findOrFail($id)->source_name, 'Rad etilgan so\'rov yarim yozilib qoldi.');
    }

    public function test_put_mavjud_tarjimada_matn_va_slugni_saqlaydi(): void
    {
        $id = $this->create($this->tr(['excerpt' => 'Short']))->json('id');

        foreach ([[], ['content' => null]] as $extra) {
            $this->putJson("/api/v1/news/{$id}", [
                'translations' => [['lang' => 'en', 'title' => 'Renamed', 'slug' => 'renamed'] + $extra],
            ])->assertOk();

            $t = NewsTranslation::where('news_id', $id)->sole();
            $this->assertSame('Renamed', $t->title);
            $this->assertSame('big-match', $t->slug);
            $this->assertStringContainsString('Body', $t->content);
            $this->assertSame('Short', $t->excerpt);
        }

        $this->putJson("/api/v1/news/{$id}", [
            'translations' => [['lang' => 'en', 'title' => 'Renamed', 'content' => '<p>New</p>', 'excerpt' => null]],
        ])->assertOk();

        $t = NewsTranslation::where('news_id', $id)->sole();
        $this->assertStringContainsString('New', $t->content);
        $this->assertNull($t->excerpt);
    }

    /* ── sahifalash ── */

    #[DataProvider('perPages')]
    public function test_per_page_chegaralanadi(string $query, int $expected): void
    {
        $this->create($this->tr())->assertCreated();
        $this->create($this->tr())->assertCreated();

        $this->getJson('/api/v1/news'.$query)->assertOk()->assertJsonPath('per_page', $expected);
    }

    /** @return array<string, array{string, int}> */
    public static function perPages(): array
    {
        return [
            'sukut' => ['', 20],
            'oddiy' => ['?per_page=50', 50],
            'cheksiz' => ['?per_page=100000', 100],
            'nol' => ['?per_page=0', 1],
            'manfiy' => ['?per_page=-5', 1],
        ];
    }
}
