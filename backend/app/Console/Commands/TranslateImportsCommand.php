<?php

namespace App\Console\Commands;

use App\Jobs\TranslateNewsImportJob;
use App\Models\NewsImport;
use App\Services\Translation\BatchTranslationService;
use App\Services\Translation\DailyLimit;
use App\Services\Translation\TranslationSetup;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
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
                            {--sync : Queue\'siz, shu yerda darhol bajaradi (debug va test uchun)}
                            {--dry-run : Hech narsa uzatmaydi — faqat nima yuborilishini ko\'rsatadi}
                            {--batch : Claude Batch API orqali yuboradi (50% arzon, natija soatlardan keyin)}';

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

    /** Lokal navbatda maqola o'z o'rnini soatlab kutishi mumkin — bu nosozlik emas. */
    private const LOCAL_LOCK_MINUTES = 360;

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

        if (($missing = TranslationSetup::missing()) !== null && ! $this->option('dry-run')) {
            // Kalitsiz yuborilsa har maqola 401 oladi va `failed` bo'lib qoladi —
            // kalit qo'yilgandan keyin ham o'zi qayta tarjima qilinmasdi.
            $this->error("{$missing} qo'yilmagan — maqolalar 'pending' da kutib turadi.");

            return self::FAILURE;
        }

        if (! $this->isClaude() && $this->option('batch')) {
            // Batch faqat Claude'da bor: jimgina yuborilsa "tekin" rejimda pul ketardi.
            $this->error('--batch faqat TRANSLATION_DRIVER=claude bilan ishlaydi.');

            return self::FAILURE;
        }

        // Qo'lda (--import, --sync) chaqirilganda butun kunlik qoldiq ochiq, cron esa
        // uni kun bo'yi taqsimlaydi.
        $remaining = DailyLimit::remaining(spread: ! $this->option('import') && ! $this->option('sync'));

        if ($remaining === 0) {
            $this->warn('Tarjima chegarasi: bugun '.DailyLimit::used().'/'.DailyLimit::max().' maqola olindi (TRANSLATION_DAILY_LIMIT). Qolganlari navbatda kutadi.');

            return self::SUCCESS;
        }

        $imports = $this->resolveImports($remaining);

        if ($imports === null) {
            return self::FAILURE;
        }

        if ($imports->isEmpty()) {
            $this->info('Tarjima kutayotgan import yo\'q.');

            return self::SUCCESS;
        }

        $useBatch = $this->batchRequested();

        $mode = match (true) {
            (bool) $this->option('dry-run') => 'DRY-RUN',
            $useBatch => 'BATCH',
            (bool) $this->option('sync') => 'sync',
            default => 'queue',
        };
        $this->info("Tarjimaga uzatilmoqda: {$imports->count()} ta import [{$mode}]...");

        // BATCH yo'li tubdan boshqacha: bitta so'rovda HAMMASI yuboriladi,
        // har bir import uchun alohida emas. Shuning uchun alohida tarmoq.
        if ($useBatch && ! $this->option('dry-run')) {
            return $this->submitBatch($imports);
        }

        foreach ($imports as $import) {
            $this->handleImport($import);
        }

        $this->report();

        // Kamida bitta xato bo'lib, birortasi ham uzatilmagan bo'lsa — nosozlik
        return $this->failed > 0 && $this->dispatched === 0 ? self::FAILURE : self::SUCCESS;
    }

    /* ─────────────────────────── batch yo'li ───────────────────────────── */

    /**
     * Batch yo'lidan foydalanamizmi.
     *
     * Ikki manba: `--batch` bayrog'i YOKI `translation.batch.enabled`.
     * Config varianti cron uchun: `routes/console.php` dagi buyruqni
     * o'zgartirmasdan, faqat `TRANSLATION_BATCH_ENABLED=true` bilan butun
     * oqimni arzon rejimga o'tkazish mumkin.
     *
     * Bayroq config'ni BOSADI, lekin teskarisi yo'q — ya'ni
     * `--batch` har doim yoqadi, o'chirish esa config orqali.
     */
    private function batchRequested(): bool
    {
        return $this->isClaude()
            && ((bool) $this->option('batch') || (bool) config('translation.batch.enabled', false));
    }

    private function isClaude(): bool
    {
        return config('translation.driver', 'claude') === 'claude';
    }

    private function isLocal(): bool
    {
        return config('translation.driver') === 'local';
    }

    /**
     * Barcha importlarni BITTA Claude batch'i qilib yuboradi.
     *
     * Natija darhol kelmaydi — `translation:collect-batches` uni keyinroq
     * (odatda 1 soat ichida) yig'ib oladi. Shuning uchun bu yerda News
     * yaratilmaydi.
     *
     * Qulf QO'YILMAYDI: `submit()` importlarni ATOMAR da'vo qiladi
     * ('pending' → 'processing'), ya'ni keyingi cron ularni baribir
     * ko'rmaydi. Qulf qo'shilsa ikki himoya ustma-ust tushardi va qulf
     * tugaganda qator hamon 'processing' bo'lib, operator sababni
     * tushunmay qolardi.
     *
     * @param  Collection<int, NewsImport>  $imports
     */
    private function submitBatch(Collection $imports): int
    {
        /** @var list<int> $ids */
        $ids = $imports->pluck('id')->map(fn ($id): int => (int) $id)->all();

        try {
            $record = app(BatchTranslationService::class)->submit($ids);
        } catch (Throwable $e) {
            $this->error('Batch yuborilmadi: '.Str::limit($e->getMessage(), 120));

            // Xatoni YUTMAYMIZ — aks holda cron "hammasi joyida" deb turadi.
            Log::error('news:translate --batch — batch yuborilmadi', [
                'import_ids' => $ids,
                'error' => $e->getMessage(),
                'exception' => $e::class,
            ]);

            return self::FAILURE;
        }

        if ($record === null) {
            // Bironta import da'vo qilinmadi (hammasini boshqa worker olib
            // ketgan yoki hammasi yaroqsiz) — bu xato emas.
            $this->warn('Batch yuborilmadi: da\'vo qilinadigan import topilmadi.');

            return self::SUCCESS;
        }

        $this->newLine();
        $this->info("Batch yuborildi: {$record->external_id}");
        $this->line("  so'rovlar: {$record->request_count}");
        $this->line('  natija: php artisan translation:collect-batches');
        $this->line('  Batch odatda 1 soat ichida tugaydi (kafolat — 24 soat).');

        return self::SUCCESS;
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
    private function resolveImports(?int $remaining): ?Collection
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

        if ($this->isLocal()) {
            return $this->newestForLocal($columns, $limit);
        }

        return NewsImport::query()
            ->select($columns)
            ->where('status', 'pending')
            // Chegarasiz: eng eskisi birinchi, lenta tartibi buzilmasin. Chegara bilan hammasiga
            // yetmaydi — eskisidan boshlansa sayt har kuni ko'proq kechikkan xabar chiqarardi.
            ->orderBy('created_at', $remaining === null ? 'asc' : 'desc')
            ->orderBy('id', $remaining === null ? 'asc' : 'desc')
            ->limit($remaining === null ? $limit : min($limit, $remaining))
            ->get();
    }

    /**
     * Lokal model kelgan maqolalardan sekinroq, ya'ni qarz faqat o'sadi. Eng
     * eskisidan boshlansa sayt har kuni ko'proq kechikkan xabar chiqarardi —
     * shuning uchun eng yangisi olinadi va navbat sayoz ushlanadi.
     *
     * @param  list<string>  $columns
     * @return Collection<int, NewsImport>
     */
    private function newestForLocal(array $columns, int $limit): Collection
    {
        if (! $this->option('sync') && ! $this->option('dry-run')) {
            $free = (int) config('translation.local.queue_depth', 3) - Queue::connection('translation')->size();
            $limit = min($limit, max(0, $free));
        }

        return NewsImport::query()
            ->select($columns)
            ->where('status', 'pending')
            ->where('created_at', '>=', now()->subHours((int) config('translation.local.max_age_hours', 24)))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /** @return int|null null — yaroqsiz qiymat berilgan */
    private function resolveLimit(): ?int
    {
        $option = $this->option('limit');

        // Batch yo'lida boshqa sukut: `batch.size`. Sabab — batch ikki
        // barobar arzon, shuning uchun partiya kattaroq bo'lishi mantiqiy.
        // `dispatch_limit` esa har so'rov to'liq narxda bo'lgan sync yo'l
        // uchun ataylab past qo'yilgan; ikkalasini aralashtirib yuborsak,
        // operator "20 ta" deb o'ylagan holda boshqa chegara ishlardi.
        $default = $this->batchRequested()
            ? (int) config('translation.batch.size', self::DEFAULT_LIMIT)
            : (int) config('translation.dispatch_limit', self::DEFAULT_LIMIT);

        $limit = $option === null || $option === ''
            ? $default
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

        // --dry-run: hech narsa uzatilmaydi, QULF HAM QO'YILMAYDI.
        // Qulf qo'yilsa keyingi haqiqiy yurish shu importni "yaqinda
        // uzatilgan" deb o'tkazib yuborardi — ya'ni dry-run tarjimani
        // kechiktirib qo'yardi. Aynan shu sabab bu tekshiruv lock() dan OLDIN.
        if ($this->option('dry-run')) {
            $this->dispatched++;
            $this->rows[] = [(string) $id, $source, $title, '[dry-run] uzatilardi'];

            return;
        }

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
        return Cache::add(self::lockKey($importId), true, now()->addMinutes($this->isLocal() ? self::LOCAL_LOCK_MINUTES : self::LOCK_MINUTES));
    }

    /* ─────────────────────────── hisobot ───────────────────────────────── */

    private function report(): void
    {
        $this->newLine();
        $this->table(['ID', 'Manba', 'Sarlavha', 'Natija'], $this->rows);

        $verb = $this->option('dry-run') ? 'uzatilardi' : 'uzatildi';

        $this->info(
            "Natija: {$this->dispatched} {$verb}  |  {$this->skipped} o'tkazildi  |  {$this->failed} xato"
        );

        if ($this->skipped > 0) {
            $this->line('  O\'tkazilganlar yaqinda uzatilgan — navbat tiqilgan bo\'lishi mumkin (queue worker tirikmi?).');
        }

        if ($this->option('dry-run')) {
            $this->newLine();
            $this->comment('[DRY-RUN] Hech narsa uzatilmadi, qulf qo\'yilmadi, Claude API ga so\'rov ketmadi.');
        }
    }
}
