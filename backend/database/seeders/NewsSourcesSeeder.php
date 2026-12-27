<?php

namespace Database\Seeders;

use App\Models\NewsSource;
use App\Models\SportsCategory;
use Illuminate\Database\Seeder;

/**
 * `config/news_sources.php` dagi 63 ta manbani bazaga ko'chiradi.
 *
 * IDEMPOTENT: `rss` bo'yicha topiladi, ya'ni qayta ishga tushirsa
 * dublikat yasamaydi. Shu sababli uni mavjud bazada ham bemalol
 * ishlatish mumkin.
 *
 * SALOMATLIK USTUNLARIGA TEGMAYDI: `last_checked_at`, `fail_count` va
 * boshqalarni `news:check-sources` to'ldiradi. Seeder ularni qayta
 * yozsa, har deploydan keyin salomatlik tarixi nolga tushardi.
 *
 * Config fayli ATAYLAB o'chirilmadi — u shu seeder uchun manba bo'lib
 * qoladi va yangi muhitni nolda ko'tarishga imkon beradi.
 */
class NewsSourcesSeeder extends Seeder
{
    public function run(): void
    {
        $sources = (array) config('news_sources.sources', []);

        if ($sources === []) {
            $this->command?->warn('config/news_sources.php bo\'sh — hech narsa ko\'chirilmadi.');

            return;
        }

        // ──────────────── DUBLIKAT URL — JIM QOLMAYMIZ ────────────────
        // Birinchi ko'chirishda config'da IKKITA dublikat URL topildi:
        //   • "Sky Sports – Basketball"  → futbol lentasiga ishora qilardi
        //   • "BBC Sport – Ice Hockey"   → qishki sport lentasiga
        // Nusxa-ko'chirishda URL almashtirilmagan. Oqibati: basketbol va
        // xokkey maqolalari HECH QACHON kelmagan, futbol maqolalari esa
        // ikki marta so'ralib noto'g'ri teglanardi.
        //
        // Bunday holat JIMGINA "yangilash" bo'lib o'tib ketardi,
        // shuning uchun endi ataylab ogohlantiramiz.
        $byUrl = [];
        foreach ($sources as $source) {
            $url = trim((string) ($source['rss'] ?? ''));
            if ($url !== '') {
                $byUrl[$url][] = (string) ($source['name'] ?? '?');
            }
        }

        foreach (array_filter($byUrl, fn ($names) => count($names) > 1) as $url => $names) {
            $this->command?->warn("DUBLIKAT RSS URL: {$url}");
            foreach ($names as $name) {
                $this->command?->warn("   · {$name}");
            }
            $this->command?->warn('   Faqat OXIRGISI saqlanadi — URL nusxa-ko\'chirishda almashtirilmagan bo\'lishi mumkin.');
        }

        $sportIds = SportsCategory::pluck('id', 'slug');

        $created = 0;
        $updated = 0;

        foreach ($sources as $index => $source) {
            $rss = trim((string) ($source['rss'] ?? ''));

            if ($rss === '') {
                continue;
            }

            $sport = $source['sport'] ?? null;
            if ($sport !== null && ! isset($sportIds[$sport])) {
                $this->command?->warn("Sport topilmadi: {$sport} ({$source['name']}) — manba sportsiz yoziladi.");
            }

            $model = NewsSource::firstOrNew(['rss' => $rss]);

            // Admin panelda o'chirilgan manba qayta seed'da yoqilib qolmasin
            if (! $model->exists) {
                $model->enabled = (bool) ($source['enabled'] ?? true);
            }

            $model->fill(
                [
                    'name' => (string) ($source['name'] ?? $rss),
                    'language' => (string) ($source['language'] ?? 'en'),
                    'sports_category_id' => $sport === null ? null : ($sportIds[$sport] ?? null),
                    'news_category_id' => $source['news_category_id'] ?? null,
                    'default_tags' => $source['default_tags'] ?? [],
                    // Config'dagi tartib saqlanadi — u sport bo'yicha
                    // guruhlangan va shu tartib admin panelda ham mantiqiy.
                    'sort_order' => $index,
                ],
            )->save();

            $model->wasRecentlyCreated ? $created++ : $updated++;
        }

        $this->command?->info("news_sources: {$created} ta yangi, {$updated} ta yangilandi.");
    }
}
