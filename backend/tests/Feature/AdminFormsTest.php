<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Language;
use App\Models\News;
use App\Models\NewsCategory;
use App\Models\NewsImport;
use App\Models\SportsCategory;
use App\Models\Stream;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Admin panelda brauzerda topilgan xatolar: forma ma'lumotni jimgina yo'qotmasin. */
class AdminFormsTest extends TestCase
{
    use RefreshDatabase;

    private Language $en;

    private Language $uz;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->withoutVite();
        $this->en = Language::create(['code' => 'en', 'name' => 'English', 'direction' => 'ltr', 'status' => true, 'is_default' => true, 'sort_order' => 1]);
        $this->uz = Language::create(['code' => 'uz', 'name' => 'Uzbek', 'direction' => 'ltr', 'status' => true, 'sort_order' => 2]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    private function article(array $en, array $uz): array
    {
        return ['status' => 'published', 'translations' => [
            ['language_id' => $this->en->id] + $en + ['title' => '', 'excerpt' => '', 'content' => '', 'meta_title' => '', 'meta_description' => ''],
            ['language_id' => $this->uz->id] + $uz + ['title' => '', 'excerpt' => '', 'content' => '', 'meta_title' => '', 'meta_description' => ''],
        ]];
    }

    /**
     * Brauzer ichma-ich formani tashlab, maydonlarini tashqisiga qo'shadi: `_method=DELETE`
     * oxirgi bo'lib, "Saqlash" maqolani o'chirardi. Boshqa sahifalarda ham takrorlanmasin.
     */
    public function test_admin_shablonlarida_ichma_ich_forma_yoq(): void
    {
        $files = [...glob(resource_path('views/admin/*/*.blade.php')), ...glob(resource_path('views/admin/*.blade.php'))];
        $this->assertGreaterThan(30, count($files));

        foreach ($files as $file) {
            $depth = 0;
            preg_match_all('~<form\b|</form>~', preg_replace('/\{\{--.*?--\}\}/s', '', file_get_contents($file)), $tags);
            foreach ($tags[0] as $tag) {
                $depth += $tag === '</form>' ? -1 : 1;
                $this->assertLessThan(2, $depth, basename(dirname($file)).'/'.basename($file));
            }
        }
    }

    public function test_yangilikni_bitta_tilda_yozsa_boladi(): void
    {
        $this->post(route('admin.news.store'), $this->article([], ['title' => 'Bir tilli', 'content' => '<p>Matn</p>']))
            ->assertSessionHasNoErrors();

        $this->assertSame([$this->uz->id], News::sole()->translations()->pluck('language_id')->all());
        $this->get('/uz/news')->assertOk()->assertSee('Bir tilli');
        $this->get('/en/news')->assertOk()->assertDontSee('Bir tilli');
    }

    public function test_yarim_toldirilgan_til_xato_beradi_va_matn_yoqolmaydi(): void
    {
        $this->from(route('admin.news.create'))
            ->post(route('admin.news.store'), $this->article(['title' => 'Yozilgan sarlavha', 'content' => '<p>x</p>'], ['title' => 'Matnsiz']))
            ->assertSessionHasErrors('translations.1.content');
        $this->assertStringContainsString('Uzbek', session('errors')->first());

        $this->get(route('admin.news.create'))->assertSee('Yozilgan sarlavha')->assertSee('activeTab: 1', false);
    }

    public function test_bosh_yangilik_saqlanmaydi(): void
    {
        $this->post(route('admin.news.store'), $this->article([], []))->assertSessionHasErrors('translations');
    }

    /** "O'chirilsinmi?" dagi apostrof skriptni sindirib, o'chirish tasdiqsiz bajarilardi. */
    public function test_tasdiqlash_oynasi_apostrofda_sinmaydi(): void
    {
        NewsCategory::create(['name' => 'Futbol', 'slug' => 'futbol', 'is_active' => true]);

        $html = $this->withSession(['admin_locale' => 'uz'])->get(route('admin.news-categories.index'))->assertOk()->getContent();

        $page = new \DOMDocument;
        @$page->loadHTML('<?xml encoding="utf-8">'.$html);
        $handler = (new \DOMXPath($page))->evaluate('string(//main//button[contains(@onclick, "confirm")]/@onclick)');
        $this->assertSame("return confirm('O\\u0027chirilsinmi?')", $handler);
    }

    /** Tarjima qilingan nom saqlansa, bazadagi kalit yo'qolib, qolgan tillarda tarjima chiqmay qolardi. */
    public function test_kategoriya_tahririda_bazadagi_nom_turadi(): void
    {
        $sport = SportsCategory::create(['name' => 'Football', 'slug' => 'football', 'is_active' => true, 'sort_order' => 1]);

        $this->withSession(['admin_locale' => 'ru'])->get(route('admin.sports-categories.edit', $sport))
            ->assertSee('name="name" value="Football"', false);
    }

    public function test_yangilik_kategoriyasi_manzilsiz_saqlansa_eskisi_qoladi(): void
    {
        $category = NewsCategory::create(['name' => 'Transfers', 'slug' => 'transfers', 'is_active' => true]);

        $this->put(route('admin.news-categories.update', $category), ['name' => 'Yangi', 'slug' => '', 'is_active' => 1])->assertRedirect();

        $this->assertSame('transfers', $category->fresh()->slug);
    }

    public function test_nofaol_kanal_oqimi_tahrirda_begona_kanalga_otmaydi(): void
    {
        Channel::create(['name' => 'Aktiv', 'slug' => 'aktiv', 'is_active' => true]);
        $channel = Channel::create(['name' => 'Nofaol', 'slug' => 'nofaol', 'is_active' => false]);
        $stream = Stream::create(['channel_id' => $channel->id, 'label' => 'HD', 'url' => 'https://cdn.example.com/a.m3u8']);

        $this->get(route('admin.streams.edit', $stream))->assertSee('<option value="'.$channel->id.'" selected>', false);
    }

    public function test_asosiy_til_ochirib_qoyilmaydi(): void
    {
        $data = ['code' => 'en', 'name' => 'English', 'direction' => 'ltr'];

        $this->put(route('admin.languages.update', $this->en), $data + ['status' => 0, 'is_default' => 1])->assertSessionHasErrors('status');
        $this->put(route('admin.languages.update', $this->en), $data + ['status' => 1, 'is_default' => 0])->assertSessionHasErrors('is_default');
        $this->put(route('admin.languages.update', $this->uz), ['code' => 'uz', 'name' => 'Uzbek', 'direction' => 'ltr', 'status' => 1, 'is_default' => 1])->assertSessionHasNoErrors();

        $this->assertSame(['uz'], Language::where('is_default', true)->pluck('code')->all());
    }

    public function test_kalitsiz_tarjima_maqolani_yoqotmaydi_va_panelda_korinadi(): void
    {
        Queue::fake();
        config(['translation.enabled' => true, 'translation.driver' => 'claude', 'services.anthropic.key' => '']);
        $import = NewsImport::create(['source_url' => 'https://example.com/1', 'source_name' => 'BBC', 'source_title' => 'T', 'source_content' => 'C', 'status' => 'pending']);

        $this->artisan('news:translate')->assertFailed();

        Queue::assertNothingPushed();
        $this->assertSame('pending', $import->fresh()->status);
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Not configured');
        config(['services.anthropic.key' => 'soxta']);
        $this->get(route('admin.dashboard'))->assertDontSee('Not configured');
    }
}
