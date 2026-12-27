<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Yetishmayotgan indekslar.
 *
 * Postgres MySQL'dan farqli o'laroq FK ustunlariga indeks AVTOMATIK yaratmaydi —
 * shuning uchun quyidagi FK va pivot ustunlari seq scan'ga tushib qolgan edi.
 * Har bir indeks auditda haqiqiy so'rov bilan tasdiqlangan.
 *
 * DIQQAT: matches jadvalidagi indekslar bu yerda EMAS (000003 migratsiyasida).
 */
return new class extends Migration
{
    /**
     * Qo'shiladigan oddiy btree indekslar: jadval => [ustun => izoh].
     */
    private const INDEXES = [
        // CategoryController, LiveController, ChannelController — kategoriya bo'yicha kanal filtri
        'channels' => ['sports_category_id'],

        // NewsController (sport bo'yicha filtr) + SportsCategory::scopeHasNews,
        // NewsController (yangilik rukni bo'yicha filtr)
        'news' => ['sports_category_id', 'news_category_id'],

        // PK ['match_id','channel_id'] faqat match_id bo'yicha ishlaydi;
        // teskari yo'nalish (kanal -> matchlar) seq scan qilardi
        'channel_match' => ['channel_id'],

        // PK ['news_id','news_tag_id'] — xuddi shu muammo, NewsController::byTag uchun
        'news_tag_pivot' => ['news_tag_id'],

        // Admin\UserController whereHas('roles') — role_user da PK ['user_id','role_id']
        'role_user' => ['role_id'],

        // unique ['hour','channel_id'] bor, lekin faqat channel_id bo'yicha
        // (AnalyticsController kanal statistikasi) indeks yo'q edi
        'analytics_hourly' => ['channel_id'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $columns) {
            foreach ($columns as $column) {
                if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                    continue;
                }

                $name = "{$table}_{$column}_index";

                // Dublikat yaratmaymiz: na nom bo'yicha, na aynan shu ustunlar to'plami bo'yicha
                if (Schema::hasIndex($table, $name) || Schema::hasIndex($table, [$column])) {
                    continue;
                }

                Schema::table($table, function (Blueprint $t) use ($column, $name) {
                    $t->index($column, $name);
                });
            }
        }

        $this->addSourceUrlIndex();
        $this->dropRedundantTranslationIndex();
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $columns) {
            foreach ($columns as $column) {
                if (! Schema::hasTable($table)) {
                    continue;
                }

                $name = "{$table}_{$column}_index";

                if (! Schema::hasIndex($table, $name)) {
                    continue;
                }

                Schema::table($table, function (Blueprint $t) use ($name) {
                    $t->dropIndex($name);
                });
            }
        }

        if (Schema::hasTable('news_imports')
            && Schema::hasIndex('news_imports', 'news_imports_source_url_index')) {
            Schema::table('news_imports', function (Blueprint $t) {
                $t->dropIndex('news_imports_source_url_index');
            });
        }

        // news_translations dagi olib tashlangan indeksni qaytaramiz (rollback to'liq bo'lishi uchun)
        if (Schema::hasTable('news_translations')
            && ! Schema::hasIndex('news_translations', 'news_translations_language_id_slug_index')) {
            Schema::table('news_translations', function (Blueprint $t) {
                $t->index(['language_id', 'slug'], 'news_translations_language_id_slug_index');
            });
        }
    }

    /**
     * news_imports.source_url — ParseNewsCommand har 30 daqiqada
     * `NewsImport::where('source_url', $url)->exists()` bilan to'liq jadvalni skan qiladi.
     *
     * Ustun TEXT turida, shuning uchun oddiy btree indeks Postgres'da
     * 2704 baytlik sahifa cheklovига urilishi mumkin (uzun URL'larda INSERT xato beradi).
     * Yechim: hash indeks — faqat 32-bitlik heshni saqlaydi, hajm cheklovi yo'q
     * va `=` taqqoslashda planner uni to'g'ridan-to'g'ri ishlatadi
     * (PG 10+ dan boshlab WAL'ga yoziladi, ya'ni crash-safe va replikatsiyaga mos).
     */
    private function addSourceUrlIndex(): void
    {
        if (! Schema::hasTable('news_imports') || ! Schema::hasColumn('news_imports', 'source_url')) {
            return;
        }

        if (Schema::hasIndex('news_imports', 'news_imports_source_url_index')) {
            return;
        }

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('CREATE INDEX IF NOT EXISTS news_imports_source_url_index ON news_imports USING hash (source_url)');

            return;
        }

        // SQLite/MySQL uchun (testlar sqlite'da ishlaydi) — oddiy indeks
        Schema::table('news_imports', function (Blueprint $t) {
            $t->index('source_url', 'news_imports_source_url_index');
        });
    }

    /**
     * news_translations da ham unique(['language_id','slug']), ham index(['language_id','slug']) bor.
     * Ikkinchisi birinchisining aniq prefiksi — hech qachon ishlatilmaydi,
     * faqat har bir INSERT/UPDATE ni sekinlashtiradi va joy egallaydi.
     */
    private function dropRedundantTranslationIndex(): void
    {
        if (! Schema::hasTable('news_translations')) {
            return;
        }

        if (! Schema::hasIndex('news_translations', 'news_translations_language_id_slug_index')) {
            return;
        }

        Schema::table('news_translations', function (Blueprint $t) {
            $t->dropIndex('news_translations_language_id_slug_index');
        });
    }
};
