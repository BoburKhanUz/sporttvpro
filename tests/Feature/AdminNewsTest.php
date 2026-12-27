<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\News;
use App\Models\User;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminNewsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(LanguageSeeder::class);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->freezeSecond();
    }

    /** @param array<string, string> $titles til => sarlavha */
    private function form(array $titles, array $extra = []): array
    {
        return $extra + [
            'status' => 'published',
            'published_at' => '',
            'translations' => collect($titles)->map(fn (string $title, string $code) => [
                'language_id' => Language::where('code', $code)->value('id'),
                'title' => $title,
                'content' => '<p>Matn</p>',
            ])->values()->all(),
        ];
    }

    private function slug(News $news, string $code): string
    {
        return $news->translations()->where('language_id', Language::where('code', $code)->value('id'))->value('slug');
    }

    private function create(array $titles, array $extra = []): News
    {
        $this->post(route('admin.news.store'), $this->form($titles, $extra))->assertSessionHasNoErrors()->assertRedirect();

        return News::latest('id')->firstOrFail();
    }

    public function test_sarlavha_tahriri_havolani_ozgartirmaydi(): void
    {
        $news = $this->create(['en' => 'Old title']);

        $this->put(route('admin.news.update', $news), $this->form(['en' => 'New title', 'uz' => 'Yangi til']))
            ->assertSessionHasNoErrors();

        $this->assertSame('old-title', $this->slug($news, 'en'));
        $this->assertSame('yangi-til', $this->slug($news, 'uz'));
        $this->get("/en/news/{$news->id}-old-title.html")->assertOk()->assertSee('New title');
    }

    public function test_bir_xil_sarlavha_takror_slug_bermaydi(): void
    {
        $first = $this->create(['en' => 'Same']);
        $second = $this->create(['en' => 'Same']);

        $this->assertSame(['same', 'same-2'], [$this->slug($first, 'en'), $this->slug($second, 'en')]);
    }

    public function test_sanasiz_published_darhol_chiqadi(): void
    {
        $news = $this->create(['en' => 'Now']);

        $this->assertTrue($news->published_at->equalTo(now()));
        $this->get("/en/news/{$news->id}-now.html")->assertOk();
    }

    public function test_qoralamaga_sana_qoyilmaydi_chop_etilganda_qoyiladi(): void
    {
        $news = $this->create(['en' => 'Draft'], ['status' => 'draft']);
        $this->assertNull($news->published_at);

        $this->put(route('admin.news.update', $news), $this->form(['en' => 'Draft']));

        $this->assertTrue($news->fresh()->published_at->equalTo(now()));
    }

    /** Eski maqola sanasi o'chirilsa u bugungi bo'lib ro'yxat boshiga chiqmasin. */
    public function test_sana_ochirilsa_eskisi_qoladi(): void
    {
        $news = $this->create(['en' => 'Old'], ['published_at' => '2026-01-05T10:00']);

        $this->put(route('admin.news.update', $news), $this->form(['en' => 'Old']));

        $this->assertSame('2026-01-05 10:00:00', $news->fresh()->published_at->toDateTimeString());
    }
}
