<?php

namespace Tests\Feature;

use App\Jobs\TranslateNewsImportJob;
use App\Models\Language;
use App\Models\News;
use App\Models\NewsImport;
use App\Models\NewsTranslation;
use App\Services\LanguageService;
use App\Services\Translation\Contracts\Translator;
use App\Services\Translation\DTO\TranslatedArticle;
use App\Services\Translation\TranslationWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\Fakes\FakeTranslator;
use Tests\TestCase;
use Throwable;

/**
 * QAYTA URINISHDA IKKI MARTA TO'LAMASLIK.
 *
 * ──────────────────────── NIMANI HIMOYA QILADI ────────────────────────
 * Tarjima oqimi ikki qadam: (1) Claude'dan natija olish — PUL KETADI,
 * (2) News + NewsTranslation yozish. 2-qadam yiqilsa job `$tries = 3`
 * bo'yicha qayta urinadi. Himoyasiz holda qayta urinish 1-qadamni ham
 * takrorlardi — ya'ni bitta maqola uchun 2–3 marta to'lov.
 *
 * Shuning uchun natija 1-qadamdan keyin DARHOL diskka yoziladi
 * (`news_imports.translation_payload`), 2-qadam esa undan keyin.
 *
 * Bu testlarning o'lchovi bitta: `FakeTranslator::$calls`. U "Claude'ga
 * necha marta pul to'ladik" degan savolning to'g'ridan-to'g'ri o'lchovi.
 */
class TranslationNoDoublePayTest extends TestCase
{
    use RefreshDatabase;

    private int $uzId;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Cache::flush();

        Language::create(['code' => 'en', 'name' => 'English', 'status' => true, 'is_default' => true, 'sort_order' => 1]);
        $this->uzId = (int) Language::create(['code' => 'uz', 'name' => 'O\'zbek', 'status' => true, 'sort_order' => 2])->id;
        Language::create(['code' => 'ru', 'name' => 'Русский', 'status' => true, 'sort_order' => 3]);

        config([
            'translation.enabled' => true,
            'translation.model' => 'claude-opus-4-8',
            'translation.target_languages' => ['uz'],
            'translation.skip_source_language' => true,
            'monitoring.telegram.enabled' => false,
        ]);
    }

    private function makeImport(): NewsImport
    {
        return NewsImport::create([
            'source_url' => 'https://example.com/news/'.uniqid(),
            'source_name' => 'ESPN',
            'source_title' => 'Arsenal beat Chelsea 2:1',
            'source_content' => 'Full article body here.',
            'source_published_at' => now()->subHour(),
            'source_language' => 'en',
            'status' => 'pending',
        ]);
    }

    private function runJob(int $importId, Translator $translator): void
    {
        $job = (new TranslateNewsImportJob($importId))->withFakeQueueInteractions();

        $this->app->call([$job, 'handle'], ['translator' => $translator]);
    }

    /**
     * `persist()` ni boshqariladigan tarzda yiqitadigan writer.
     *
     * `rememberTranslation()`/`recallTranslation()` HAQIQIY qoladi — aynan
     * shular sinalyapti; faqat bazaga yozish qadami soxtalashtiriladi
     * (haqiqiy deadlock'ni testda keltirib chiqarish ishonchsiz).
     */
    private function failingWriter(int $failTimes): TranslationWriter
    {
        return new class($failTimes) extends TranslationWriter
        {
            public int $persistAttempts = 0;

            public function __construct(private int $failTimes) {}

            public function persist($import, $article, $languages): ?int
            {
                $this->persistAttempts++;

                if ($this->persistAttempts <= $this->failTimes) {
                    throw new RuntimeException('SQLSTATE[40001]: deadlock detected');
                }

                return parent::persist($import, $article, $languages);
            }
        };
    }

    /* ───────────────── asosiy kafolat ───────────────── */

    public function test_yozish_yiqilsa_natija_diskka_saqlanadi(): void
    {
        $import = $this->makeImport();
        $translator = new FakeTranslator;

        $this->app->instance(TranslationWriter::class, $this->failingWriter(1));

        try {
            $this->runJob($import->id, $translator);
            $this->fail('persist() yiqilgan bo\'lsa job exception otishi kerak edi');
        } catch (Throwable $e) {
            $this->assertStringContainsString('deadlock', $e->getMessage());
        }

        $import->refresh();

        $this->assertSame(1, $translator->calls);
        $this->assertSame('pending', $import->status, 'qayta urinish uchun pending ga qaytmadi');
        $this->assertIsArray($import->translation_payload, 'tarjima diskka saqlanmadi — qayta urinishda pul 2× ketardi');
        $this->assertArrayHasKey('uz', $import->translation_payload['translations']);
        $this->assertSame('Sarlavha (uz)', $import->translation_payload['translations']['uz']['title']);
        $this->assertNotNull($import->translation_fingerprint);

        // Hech narsa nashr etilmagan — himoya nashr o'rnini bosmaydi.
        $this->assertSame(0, News::count());
    }

    /** ENG MUHIM TEST: ikkinchi urinish Claude'ga QAYTA CHIQMAYDI. */
    public function test_qayta_urinish_claude_ga_qayta_tolamaydi(): void
    {
        $import = $this->makeImport();
        $translator = new FakeTranslator;

        // 1-urinish: tarjima keladi, yozish yiqiladi.
        $this->app->instance(TranslationWriter::class, $this->failingWriter(1));

        try {
            $this->runJob($import->id, $translator);
        } catch (Throwable) {
            // kutilgan
        }

        $this->assertSame(1, $translator->calls);

        // 2-urinish: writer endi sog'lom. Job SHU TRANSLATOR nusxasini oladi —
        // hisoblagich o'smasa, demak API'ga chiqilmadi.
        $this->app->instance(TranslationWriter::class, new TranslationWriter);

        $this->runJob($import->id, $translator);

        $this->assertSame(
            1,
            $translator->calls,
            'qayta urinishda tarjima QAYTA so\'ralgan — pul ikki marta ketdi'
        );

        $import->refresh();

        $this->assertSame('completed', $import->status);
        $this->assertNotNull($import->news_id);

        // Natija saqlangan nusxadan kelgani uchun matn ham o'sha.
        $translation = NewsTranslation::where('news_id', $import->news_id)
            ->where('language_id', $this->uzId)
            ->sole();

        $this->assertSame('Sarlavha (uz)', $translation->title);
        $this->assertSame('<p>Matn (uz)</p>', $translation->content);
    }

    /** Muvaffaqiyatli yozilgach oraliq nusxa TOZALANADI. */
    public function test_nashrdan_keyin_oraliq_nusxa_tozalanadi(): void
    {
        $import = $this->makeImport();

        $this->runJob($import->id, new FakeTranslator);

        $import->refresh();

        $this->assertSame('completed', $import->status);
        $this->assertNull($import->translation_payload, 'maqola matni ikki joyda qoldi');
        $this->assertNull($import->translation_fingerprint);
    }

    /* ───────────────── barmoq izi: eskirgan nusxa ishlatilmaydi ───────────────── */

    /**
     * Til qo'shilsa saqlangan nusxa CHALA bo'ladi (eski natijada yangi til
     * yo'q). Shunday holatda uni ishlatish arzonroq, lekin NOTO'G'RI —
     * shuning uchun qayta so'raladi.
     */
    public function test_til_qoshilsa_saqlangan_nusxa_ishlatilmaydi(): void
    {
        $import = $this->makeImport();
        $translator = new FakeTranslator;

        $this->app->instance(TranslationWriter::class, $this->failingWriter(1));

        try {
            $this->runJob($import->id, $translator);
        } catch (Throwable) {
        }

        $this->assertSame(1, $translator->calls);
        $this->assertSame(['uz'], array_keys($import->refresh()->translation_payload['translations']));

        // Operator 'ru' ni qo'shdi.
        config(['translation.target_languages' => ['uz', 'ru']]);

        $this->app->instance(TranslationWriter::class, new TranslationWriter);
        $this->runJob($import->id, $translator);

        $this->assertSame(2, $translator->calls, 'chala nusxa ishlatildi — "ru" tarjimasiz qolardi');

        $import->refresh();
        $this->assertSame(
            2,
            NewsTranslation::where('news_id', $import->news_id)->count(),
            'ikkala til ham yozilmadi'
        );
    }

    /** Model almashsa ham nusxa eskiradi — sifat boshqacha bo'ladi. */
    public function test_model_almashsa_saqlangan_nusxa_ishlatilmaydi(): void
    {
        $import = $this->makeImport();
        $translator = new FakeTranslator;

        $this->app->instance(TranslationWriter::class, $this->failingWriter(1));

        try {
            $this->runJob($import->id, $translator);
        } catch (Throwable) {
        }

        config(['translation.model' => 'claude-haiku-4-5']);

        $this->app->instance(TranslationWriter::class, new TranslationWriter);
        $this->runJob($import->id, $translator);

        $this->assertSame(2, $translator->calls);
    }

    /** Tillar tartibi o'zgarishi MAZMUNNI o'zgartirmaydi — bejiz to'lamaymiz. */
    public function test_tillar_tartibi_barmoq_izini_ozgartirmaydi(): void
    {
        config(['translation.target_languages' => ['uz', 'ru']]);

        $import = $this->makeImport();
        $translator = new FakeTranslator;

        $this->app->instance(TranslationWriter::class, $this->failingWriter(1));

        try {
            $this->runJob($import->id, $translator);
        } catch (Throwable) {
        }

        $this->assertSame(1, $translator->calls);

        config(['translation.target_languages' => ['ru', 'uz']]);

        $this->app->instance(TranslationWriter::class, new TranslationWriter);
        $this->runJob($import->id, $translator);

        $this->assertSame(1, $translator->calls, 'faqat tartib o\'zgargani uchun qayta to\'landi');
    }

    /* ───────────────── buzuq nusxa ───────────────── */

    /**
     * Buzuq payload bilan maqola yozishdan ko'ra qayta to'lagan afzal —
     * chala maqola saytda qoladi, qayta to'lov esa bir martalik.
     */
    public function test_buzuq_nusxa_bilan_maqola_yozilmaydi(): void
    {
        $import = $this->makeImport();
        $translator = new FakeTranslator;

        $writer = new TranslationWriter;
        $request = $writer->buildRequest($import, $this->app->make(LanguageService::class));

        $import->forceFill([
            // 'slug' va 'body' yo'q — TranslatedArticle::fromArray() otadi.
            'translation_payload' => ['translations' => ['uz' => ['title' => 'Faqat sarlavha']]],
            'translation_fingerprint' => $writer->fingerprintFor($request),
        ])->save();

        $this->runJob($import->id, $translator);

        $this->assertSame(1, $translator->calls, 'buzuq nusxa qayta so\'rovni to\'smadi');

        $import->refresh();
        $this->assertSame('completed', $import->status);

        $translation = NewsTranslation::where('news_id', $import->news_id)->sole();
        $this->assertSame('Sarlavha (uz)', $translation->title);
    }

    /** Bo'sh nusxa ham qayta so'rovni to'smaydi. */
    public function test_bosh_nusxa_qayta_sorovni_tosmaydi(): void
    {
        $import = $this->makeImport();
        $translator = new FakeTranslator;

        $import->forceFill([
            'translation_payload' => ['translations' => []],
            'translation_fingerprint' => 'nimadir',
        ])->save();

        $this->runJob($import->id, $translator);

        $this->assertSame(1, $translator->calls);
        $this->assertSame('completed', $import->refresh()->status);
    }

    /* ───────────────── saqlash xatosi tarjimani yo'qotmaydi ───────────────── */

    /**
     * Oraliq SAQLASH yiqilsa (masalan ustun yo'q) tarjima YO'QOLMASLIGI
     * kerak: himoya mexanizmining o'zi asosiy oqimni buzmasin.
     */
    public function test_oraliq_saqlash_yiqilsa_ham_maqola_nashr_etiladi(): void
    {
        $import = $this->makeImport();
        $translator = new FakeTranslator;

        // DIQQAT: `rememberTranslation()` ning O'ZI emas, uning ichidagi
        // yozish qadami yiqitiladi — aks holda metod bilan birga undagi
        // himoya ham yo'qolib, test hech narsani sinamay qolardi.
        $this->app->instance(TranslationWriter::class, new class extends TranslationWriter
        {
            protected function storePayload($import, array $payload, string $fingerprint): void
            {
                throw new RuntimeException('no such column: translation_payload');
            }
        });

        $this->runJob($import->id, $translator);

        $this->assertSame(1, $translator->calls);
        $this->assertSame('completed', $import->refresh()->status);
        $this->assertSame(1, News::count());
    }

    /* ───────────────── fingerprint birligi ───────────────── */

    public function test_bir_xil_sorov_bir_xil_barmoq_izi(): void
    {
        $writer = new TranslationWriter;
        $languages = $this->app->make(LanguageService::class);

        $a = $writer->buildRequest($this->makeImport(), $languages);
        $b = $writer->buildRequest($this->makeImport(), $languages);

        // Matn bir xil, faqat source_url farq qiladi — u barmoq izida yo'q.
        $this->assertSame($writer->fingerprintFor($a), $writer->fingerprintFor($b));
    }

    public function test_manba_matni_ozgarsa_barmoq_izi_ozgaradi(): void
    {
        $writer = new TranslationWriter;
        $languages = $this->app->make(LanguageService::class);

        $import = $this->makeImport();
        $before = $writer->fingerprintFor($writer->buildRequest($import, $languages));

        $import->update(['source_content' => 'Maqola yangilandi — yangi faktlar.']);
        $after = $writer->fingerprintFor($writer->buildRequest($import->fresh(), $languages));

        $this->assertNotSame($before, $after);
    }
}
