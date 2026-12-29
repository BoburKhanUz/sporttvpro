<?php

namespace App\Services\Translation;

use App\Models\NewsImport;
use App\Services\Translation\Contracts\Translator;
use App\Services\Translation\DTO\TranslationRequest;
use App\Services\Translation\Exceptions\TranslationException;
use Illuminate\Support\Facades\Storage;

/**
 * Ko'p maqolali sinov: natijalar diskda qoladi, qayta ishga tushirilsa davom etadi.
 *
 * Davom etish shart: bepul model kuniga 50 so'rov beradi, 100 maqola bir kunga
 * sig'maydi — boshidan boshlansa Haiku'ga ikkinchi marta pul ketardi.
 */
class TranslationBenchmark
{
    public const DIR = 'translation-bench';

    /** Ketma-ket shuncha xatodan keyin model to'xtatiladi: limit tugagan yoki model o'lgan. */
    private const MAX_FAILURES = 3;

    /** 1M token narxi, $: Claude API narxni javobda bermaydi. */
    private const HAIKU_PRICES = ['input_tokens' => 0.10, 'cache_creation_input_tokens' => 0.20, 'cache_read_input_tokens' => 0.01, 'output_tokens' => 0.50];

    /**
     * To'plam faylda qotiriladi: sinov o'rtasida yangi yangilik kelsa, modellar
     * turli maqolalarda sinalib qolardi.
     *
     * @return list<int>
     */
    public function importIds(int $count): array
    {
        $file = self::DIR.'/maqolalar.json';
        $saved = (array) json_decode((string) Storage::get($file), true);
        $exists = NewsImport::whereKey($saved)->pluck('id')->all();
        $ids = array_values(array_filter($saved, fn ($id): bool => in_array($id, $exists, true)));

        if (count($ids) < $count) {
            $fresh = NewsImport::whereNotIn('id', $ids)->whereNotNull('source_content')->where('source_content', '!=', '')
                ->orderByDesc('id')->limit($count - count($ids))->pluck('id')->all();
            $ids = [...$ids, ...$fresh];
            Storage::put($file, (string) json_encode($ids));
        }

        return array_slice($ids, 0, $count);
    }

    /**
     * @param  list<int>  $ids
     * @param  list<string>  $languages
     * @param  callable(string): void  $progress
     * @return array<string, mixed> Bitta model bo'yicha yakun
     */
    public function run(string $model, Translator $translator, array $ids, array $languages, callable $progress): array
    {
        $stats = ['done' => 0, 'errors' => [], 'stopped' => false, 'seconds' => 0.0, 'cost' => 0.0, 'lost_scores' => 0, 'wrong_script' => 0];
        $streak = 0;

        foreach ($ids as $i => $id) {
            $result = $this->load($model, $id, $languages);

            if ($result === null) {
                $request = TranslationRequest::fromImport(NewsImport::with('sport')->findOrFail($id), $languages);

                try {
                    $article = $translator->translate($request);
                } catch (TranslationException $e) {
                    $reason = (string) ($e->context()['reason'] ?? 'unknown');
                    $stats['errors'][$reason] = ($stats['errors'][$reason] ?? 0) + 1;
                    $progress(sprintf('  %d/%d #%d XATO: %s', $i + 1, count($ids), $id, $e->getMessage()));

                    // Uzun maqola so'rov yuborilmasdan rad etiladi — bu model aybi emas.
                    $streak += $reason === 'too_long' ? 0 : 1;

                    if ($streak >= self::MAX_FAILURES || in_array($reason, ['authentication', 'no_credits'], true)) {
                        $stats['stopped'] = true;
                        break;
                    }

                    continue;
                }

                $streak = 0;
                $result = ['source' => $request->sourceTitle."\n".$request->sourceContent, 'meta' => $article->meta, 'translations' => []];

                foreach ($article->languages() as $code) {
                    $result['translations'][$code] = $article->forLanguage($code);
                }

                Storage::put($this->path($model, $id), (string) json_encode($result, JSON_UNESCAPED_UNICODE));
                $progress(sprintf('  %d/%d #%d %.0f soniya', $i + 1, count($ids), $id, $result['meta']['duration_ms'] / 1000));
            }

            $stats['done']++;
            $stats['seconds'] += $result['meta']['duration_ms'] / 1000;
            $stats['cost'] += $this->cost($model, $result['meta']);

            foreach ($result['translations'] as $code => $text) {
                $body = $text['title']."\n".$text['body'];
                $stats['lost_scores'] += (int) $this->losesScore($result['source'], $body);
                $stats['wrong_script'] += (int) $this->wrongScript($code, $body);
            }
        }

        return $stats;
    }

    /**
     * @param  list<string>  $languages
     * @return array<string, mixed>|null
     */
    public function load(string $model, int $id, array $languages): ?array
    {
        $result = json_decode((string) Storage::get($this->path($model, $id)), true);

        // Til keyin qo'shilgan bo'lsa eski natija chala — qayta so'raladi.
        return is_array($result) && array_diff($languages, array_keys($result['translations'])) === [] ? $result : null;
    }

    private function path(string $model, int $id): string
    {
        return self::DIR.'/'.preg_replace('/[^a-z0-9.-]+/i', '_', $model)."/{$id}.json";
    }

    /** @param  array<string, mixed>  $meta */
    private function cost(string $model, array $meta): float
    {
        if (isset($meta['cost_usd'])) {
            return (float) $meta['cost_usd'];
        }

        if (! str_contains($model, 'haiku-5-5')) {
            return 0.0;
        }

        $cost = 0.0;

        foreach (self::HAIKU_PRICES as $key => $price) {
            $cost += (int) ($meta[$key] ?? 0) * $price / 1_000_000;
        }

        return $cost;
    }

    /** Manbadagi hisob (2-1, 2:1, 2–1) tarjimada yo'q. */
    private function losesScore(string $source, string $text): bool
    {
        return array_diff($this->scores($source), $this->scores($text)) !== [];
    }

    /** @return list<string> */
    private function scores(string $text): array
    {
        // Arabcha matnda ٢-١ ham to'g'ri yozuv.
        $text = strtr($text, array_combine(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], array_map(strval(...), range(0, 9))));
        preg_match_all('/(?<![\d:.\/–-])(\d{1,3})\s?[-–:]\s?(\d{1,3})(?![\d:.\/–-]*\d)/u', $text, $m, PREG_SET_ORDER);

        // O'ngdan chapga yoziladigan matnda hisob teskari kelishi mumkin.
        return array_values(array_unique(array_map(fn (array $s): string => min($s[1], $s[2]).'-'.max($s[1], $s[2]), $m)));
    }

    private function wrongScript(string $code, string $text): bool
    {
        $script = ['ar' => 'Arabic', 'ru' => 'Cyrillic'][$code] ?? 'Latin';
        $letters = preg_match_all('/\p{L}/u', $text);

        return $letters > 0 && preg_match_all('/\p{'.$script.'}/u', $text) < $letters / 2;
    }
}
