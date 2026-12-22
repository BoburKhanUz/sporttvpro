<?php

namespace App\Console\Commands;

use App\Jobs\TranslateNewsImportJob;
use App\Models\NewsImport;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * `news_imports` dagi 'pending' qatorlarni tarjima job'iga uzatadi.
 *
 * ──────────────────────── NEGA BU BUYRUQ BOR ────────────────────────
 * Ilgari zanjir shunday edi:
 *   news:parse → news_imports(status=pending) → [TASHQI n8n] → News + NewsTranslation
 * Ya'ni 'pending' qatorlarni repodagi HECH QAYSI kod o'qimas edi. n8n o'chsa,
 * qatorlar jimgina to'planaverardi va buni hech kim sezmasdi. Bu buyruq shu
 * bo'g'inni Laravel queue ichiga qaytaradi. Eski n8n yo'li buzilmaydi —
 * u Api\NewsImportController orqali PARALLEL ishlashda davom etadi.
 *
 * ──────────────────────── BU FAQAT DISPATCHER ────────────────────────
 * Bu yerda tarjimaning o'zi YO'Q: na Claude so'rovi, na News yaratish.
 * Buyruq faqat qatorlarni topadi va TranslateNewsImportJob ga uzatadi.
 * Sabab: cron jarayoni uzoq HTTP so'rovlarni kutib turmasligi kerak —
 * bitta sekin maqola butun jadvalni bloklab qo'yadi.
 *
 * ──────────────────────── IKKI MARTA YUBORMASLIK ────────────────────────
 * Qator 'pending' bo'lib qoladi to job uni olib markProcessing() qilgunicha.
 * Agar navbat tiqilib qolsa (worker o'lgan, Claude sekin), 10 daqiqadan keyin
 * keyingi cron AYNAN SHU qatorni yana yuborardi — ya'ni ikki marta tarjima,
 * ikki marta pul. Shuning uchun har bir id uchun qisqa muddatli kesh qulfi
 * qo'yiladi (Cache::add — atomar). Qulf job'ning holatidan MUSTAQIL, chunki
 * bu buyruq job ichidagi mantiqqa bog'lanmasligi kerak.
 *
 * MUHIM: --limit har so'rov Claude'ga pul degani uchun ataylab past.
 */
class TranslateImportsCommand extends Command
{
    protected $signature = 'news:translate
                            {--limit= : Nechta import yuborilsin (sukut: config translation.dispatch_limit)}
                            {--import= : Faqat bitta import — news_imports.id}
                            {--sync : Queue\'siz, shu yerda darhol bajaradi (debug va test uchun)}';

    protected $description = 'Tarjima kutayotgan news_imports qatorlarini queue job\'iga uzatadi';

    /** config('translation.dispatch_limit') bo'lmasa ishlatiladigan qiymat. */
    private const DEFAULT_LIMIT = 20;

    /**
     * Bitta import qayta yuborilmaydigan oraliq (daqiqa).
     *
     * Jadval har 10 daqiqada ishlaydi, shuning uchun qulf undan uzunroq.
     * Qulf tugaganda qator hamon 'pending' bo'lsa — demak job unga umuman
     * yetib bormagan (worker o'lgan) va qayta yuborish AYNAN to'g'ri xulq.
     */
    private const LOCK_MINUTES = 15;

    /** Bitta import uchun qulf kaliti — kesh prefiksi bilan. */
    public static function lockKey(int $importId): string
    {
        return "news.translate.dispatched.{$importId}";
    }

    private int $dispatched = 0;

    private int $skipped = 0;

    private int $failed = 0;

    /** @var list<array{0: string, 1: string, 2: string, 3: string}> */
    private array $rows = [];

    /**
     * Artisan buyruq NUSXASINI qayta ishlatadi (bitta jarayonda ikki marta
     * chaqirilsa hisoblagichlar oldingi yurishdan qolib ketadi). Aynan shu
     * xato bu loyihada "yolg'on hisobot"ga olib kelgan edi.
     */
    private function resetState(): void
    {
        $this->dispatched = 0;
        $this->skipped = 0;
        $this->failed = 0;
        $this->rows = [];
    }

    public function handle(): int
    {
        $this->resetState();

        if (! (bool) config('translation.enabled', true)) {
            // Bu XATO EMAS: TRANSLATION_ENABLED=false — ataylab o'chirilgan
            // (API kaliti tugagan, xarajat oshib ketgan). Cron qizil bo'lmasin.
            $this->warn('Tarjima o\'chirilgan (config translation.enabled = false) — hech narsa yuborilmadi.');

            return self::SUCCESS;
        }

        $imports = $this->resolveImports();

        if ($imports === null) {
            return self::FAILURE;
        }

        if ($imports->isEmpty()) {
            $this->info('Tarjima kutayotgan import yo\'q.');

            return self::SUCCESS;
        }

        $mode = $this->option('sync') ? 'sync' : 'queue';
        $this->info("Tarjimaga uzatilmoqda: {$imports->count()} ta import [{$mode}]...");

        foreach ($imports as $import) {
            $this->handleImport($import);
        }

        $this->report();

        // Kamida bitta xato bo'lib, birortasi ham uzatilmagan bo'lsa — nosozlik
        return $this->failed > 0 && $this->dispatched === 0 ? self::FAILURE : self::SUCCESS;
    }

    /* ─────────────────────────── qatorlarni tanlash ─────────────────────── */

    /**
     * Uzatiladigan importlar.
     *
     * Ustunlar ATAYLAB cheklangan: `source_content` longText va 20 ta
     * maqolani to'liq yuklash bekor xotira. Job'ga faqat id boradi,
     * jadvalga esa sarlavha kerak.
     *
     * @return Collection<int, NewsImport>|null null — --import topilmadi yoki yaroqsiz
     */
    private function resolveImports(): ?Collection
    {
        // Ustunlar ro'yxatiga TEGMASDAN yangi maydon o'qimang: strict rejimda
        // tanlanmagan atribut MissingAttributeException beradi.
        $columns = ['id', 'source_name', 'source_title', 'status', 'retry_count'];

        if ($needle = $this->option('import')) {
            if (! ctype_digit((string) $needle)) {
                $this->error("--import butun son bo'lishi kerak: {$needle}");

                return null;
            }

            /** @var NewsImport|null $import */
            $import = NewsImport::query()->select($columns)->find((int) $needle);

            if (! $import) {
                $this->error("Import topilmadi: {$needle}");

                return null;
            }

            // 'completed' ni qayta yuborish ikkinchi News yozuvini yasashi
            // mumkin, 'processing' esa hozir ishlab turibdi — ikkalasi ham
            // qo'lda chaqirilganda jimgina bajarilmasligi kerak.
            if (! in_array($import->status, ['pending', 'failed'], true)) {
                $this->error("Import #{$import->id} holati '{$import->status}' — faqat 'pending' yoki 'failed' qayta yuboriladi.");

                if ($import->status === 'processing') {
                    $this->line('  Qotib qolgan bo\'lsa: php artisan imports:reap');
                }

                return null;
            }

            // Job 'pending' bo'lmagan qatorga TEGMAYDI (u ataylab shunday —
            // poygadan himoya). Shuning uchun qo'lda qayta urinishda statusni
            // o'zimiz qaytarmasak, job jimgina chiqib ketadi va operator
            // "yubordim, lekin hech narsa bo'lmadi" holatiga tushadi.
            // retry_count ATAYLAB tozalanmaydi — urinishlar tarixi qolsin.
            if ($import->status === 'failed') {
                $import->update(['status' => 'pending']);

                $this->line("  Import #{$import->id}: 'failed' → 'pending' (qo'lda qayta urinish)");

                Log::info('news:translate — failed import qo\'lda pending ga qaytarildi', [
                    'import_id' => (int) $import->id,
                    'retry_count' => (int) $import->retry_count,
                ]);
            }

            return $import->newCollection([$import]);
        }

        $limit = $this->resolveLimit();

        if ($limit === null) {
            return null;
        }

        return NewsImport::query()
            ->select($columns)
            ->where('status', 'pending')
            ->orderBy('created_at')   // eng eski maqola birinchi — lenta tartibi buzilmasin
            ->limit($limit)
            ->get();
    }

    /** @return int|null null — yaroqsiz qiymat berilgan */
    private function resolveLimit(): ?int
    {
        $option = $this->option('limit');

        $limit = $option === null || $option === ''
            ? (int) config('translation.dispatch_limit', self::DEFAULT_LIMIT)
            : (int) $option;

        if ($limit < 1) {
            $this->error('--limit kamida 1 bo\'lishi kerak.');

            return null;
        }

        return $limit;
    }

    /* ─────────────────────────── bitta import ───────────────────────────── */

    private function handleImport(NewsImport $import): void
    {
        $id = (int) $import->id;
        $title = Str::limit((string) $import->source_title, 60);
        $source = (string) ($import->source_name ?? '—');

        // Qo'lda --import berilganda qulf TEKSHIRILMAYDI: operator nima
        // qilayotganini biladi (masalan, failed qatorni darhol qayta urinish).
        $manual = (bool) $this->option('import');

        if (! $manual && ! $this->lock($id)) {
            $this->skipped++;
            $this->rows[] = [(string) $id, $source, $title, 'o\'tkazildi (yaqinda uzatilgan)'];

            return;
        }

        try {
            if ($this->option('sync')) {
                TranslateNewsImportJob::dispatchSync($id);
            } else {
                TranslateNewsImportJob::dispatch($id);
            }

            $this->dispatched++;
            $this->rows[] = [(string) $id, $source, $title, $this->option('sync') ? 'bajarildi' : 'navbatga qo\'yildi'];
        } catch (Throwable $e) {
            $this->failed++;
            $this->rows[] = [(string) $id, $source, $title, 'XATO: '.Str::limit($e->getMessage(), 60)];

            // Uzatilmagan import keyingi yurishda qayta urinilishi kerak,
            // shuning uchun qulfni DARHOL bo'shatamiz.
            Cache::forget(self::lockKey($id));

            // Xatoni YUTMAYMIZ — aks holda cron yana "hammasi joyida" deb turadi
            Log::error('news:translate — import uzatilmadi', [
                'import_id' => $id,
                'sync' => (bool) $this->option('sync'),
                'error' => $e->getMessage(),
                'exception' => $e::class,
            ]);
        }
    }

    /**
     * Qulfni atomar qo'yadi.
     *
     * Cache::add() faqat kalit yo'q bo'lsa true qaytaradi — ikki parallel
     * worker bir importni bir vaqtda olib ketmasligi uchun aynan shu kerak.
     */
    private function lock(int $importId): bool
    {
        return Cache::add(self::lockKey($importId), true, now()->addMinutes(self::LOCK_MINUTES));
    }

    /* ─────────────────────────── hisobot ───────────────────────────────── */

    private function report(): void
    {
        $this->newLine();
        $this->table(['ID', 'Manba', 'Sarlavha', 'Natija'], $this->rows);

        $this->info(
            "Natija: {$this->dispatched} uzatildi  |  {$this->skipped} o'tkazildi  |  {$this->failed} xato"
        );

        if ($this->skipped > 0) {
            $this->line('  O\'tkazilganlar yaqinda uzatilgan — navbat tiqilgan bo\'lishi mumkin (queue worker tirikmi?).');
        }
    }
}
