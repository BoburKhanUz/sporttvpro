<?php

namespace App\Console\Commands;

use Anthropic\Client as AnthropicClient;
use App\Models\NewsImport;
use App\Services\LanguageService;
use App\Services\Translation\ClaudeTranslator;
use App\Services\Translation\Contracts\Translator;
use App\Services\Translation\DTO\TranslationRequest;
use App\Services\Translation\Exceptions\TranslationException;
use App\Services\Translation\OpenRouterTranslator;
use App\Services\Translation\TranslationBenchmark;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/** Bitta maqolani har bir modelda tarjima qilib ko'rsatadi: sifatni narx emas, ko'z hal qiladi. */
class CompareTranslatorsCommand extends Command
{
    /** Shu prefiksli model OpenRouter'siz, ANTHROPIC_API_KEY bilan to'g'ridan-to'g'ri chaqiriladi. */
    private const DIRECT = 'claude:';

    protected $signature = 'translation:compare
                            {--import= : news_imports.id (sukut: eng yangisi)}
                            {--count=1 : Nechta maqola; 1 dan ko\'p bo\'lsa yakuniy jadval, to\'xtasa davom etadi}
                            {--lang= : Tillar, vergul bilan (sukut: hamma faol til)}
                            {--models= : Vergul bilan; to\'g\'ridan-to\'g\'ri Claude — claude:claude-haiku-5-5 (sukut: kaliti borlarining hammasi)}';

    protected $description = 'Bitta maqolani modellarda solishtiradi — bazaga hech narsa yozmaydi';

    public function handle(LanguageService $languages): int
    {
        if ((int) $this->option('count') > 1) {
            return $this->benchmark(new TranslationBenchmark, $languages);
        }

        $import = NewsImport::with('sport')
            ->when($this->option('import'), fn ($q, $id) => $q->whereKey((int) $id))
            ->latest('id')
            ->first();

        if ($import === null) {
            $this->error('Import topilmadi. Avval: php artisan news:parse');

            return self::FAILURE;
        }

        $models = $this->listOption('models') ?: $this->availableModels();

        if ($models === []) {
            $this->error('Kalit yo\'q: .env ga ANTHROPIC_API_KEY yoki OPENROUTER_API_KEY qo\'ying.');

            return self::FAILURE;
        }

        $request = TranslationRequest::fromImport($import, $this->listOption('lang') ?: $languages->getEnabledCodes());
        $report = "# Manba #{$import->id}: {$import->source_title}\n\n{$import->source_content}\n";
        $ok = 0;

        foreach ($models as $model) {
            $this->line("{$model} ...");
            $report .= "\n---\n\n# {$model}\n";

            try {
                $article = $this->translator($model)->translate($request);
            } catch (TranslationException $e) {
                $this->error($e->getMessage());
                $report .= "\nXATO: {$e->getMessage()}\n";

                continue;
            }

            $ok++;
            $summary = sprintf(
                '%.0f soniya, kirish %d / chiqish %d token%s',
                $article->meta['duration_ms'] / 1000,
                $article->meta['total_input_tokens'] ?? $article->meta['input_tokens'],
                $article->meta['output_tokens'],
                isset($article->meta['cost_usd']) ? sprintf(', $%.5f', $article->meta['cost_usd']) : '',
            );
            $this->info($summary);
            $report .= "\n{$summary}\n";

            foreach ($article->languages() as $code) {
                $text = $article->forLanguage($code);
                $report .= "\n## [{$code}] {$text['title']}\n\n{$text['body']}\n";
            }
        }

        // 5 til × bir necha model terminalga sig'maydi, fayldan yonma-yon o'qish oson.
        $path = storage_path('app/translation-compare.md');
        File::put($path, $report);
        $this->newLine();
        $this->line("Matnlar: {$path}");

        return $ok > 0 ? self::SUCCESS : self::FAILURE;
    }

    private function benchmark(TranslationBenchmark $benchmark, LanguageService $languages): int
    {
        $models = $this->listOption('models') ?: $this->availableModels();
        $codes = $this->listOption('lang') ?: $languages->getEnabledCodes();
        $ids = $benchmark->importIds((int) $this->option('count'));

        if ($models === [] || $ids === []) {
            $this->error($ids === [] ? 'Import topilmadi. Avval: php artisan news:parse' : 'Kalit yo\'q: ANTHROPIC_API_KEY yoki OPENROUTER_API_KEY.');

            return self::FAILURE;
        }

        if (count($ids) < (int) $this->option('count')) {
            $this->warn('Bazada faqat '.count($ids).' ta maqola bor. Ko\'paytirish: php artisan news:parse');
        }

        $headers = ['Model', 'Tayyor', 'Xato', 'O\'rtacha vaqt', 'Jami narx', 'Hisob tushib qolgan', 'Alifbo noto\'g\'ri'];
        $rows = [];
        $stopped = false;

        foreach ($models as $model) {
            $this->info($model);
            $stats = $benchmark->run($model, $this->translator($model), $ids, $codes, fn (string $line) => $this->line($line));
            $stopped = $stopped || $stats['stopped'];
            $texts = $stats['done'] * count($codes);
            $errors = implode(', ', array_map(fn ($reason, $n) => "{$reason}: {$n}", array_keys($stats['errors']), $stats['errors']));
            $rows[] = [
                $model,
                $stats['done'].'/'.count($ids),
                ($errors ?: '0').($stats['stopped'] ? ' (to\'xtatildi)' : ''),
                $stats['done'] > 0 ? sprintf('%.0f s', $stats['seconds'] / $stats['done']) : '—',
                sprintf('$%.4f', $stats['cost']),
                "{$stats['lost_scores']}/{$texts}",
                "{$stats['wrong_script']}/{$texts}",
            ];
        }

        $this->table($headers, $rows);

        $report = '| '.implode(' | ', $headers)." |\n|".str_repeat('---|', count($headers))."\n";
        $report .= implode('', array_map(fn (array $row) => '| '.implode(' | ', $row)." |\n", $rows));
        $samples = 0;

        // Namuna faqat hamma model tarjima qilgan maqoladan: aks holda taqqoslab bo'lmaydi.
        foreach ($ids as $id) {
            $results = array_filter(array_map(fn (string $model) => $benchmark->load($model, $id, $codes), $models));

            if (count($results) < count($models)) {
                continue;
            }

            $report .= "\n---\n\n# Maqola #{$id}\n\n{$results[0]['source']}\n";

            foreach ($codes as $code) {
                foreach ($models as $i => $model) {
                    $text = $results[$i]['translations'][$code];
                    $report .= "\n## [{$code}] {$model}\n\n**{$text['title']}**\n\n{$text['body']}\n";
                }
            }

            if (++$samples === 5) {
                break;
            }
        }

        $path = storage_path('app/translation-compare.md');
        File::put($path, $report);
        $this->line("Jadval va {$samples} ta namuna: {$path}");

        if ($stopped) {
            $this->warn('Ba\'zi model to\'xtatildi (limit yoki kalit). Keyinroq shu buyruqni qayta bering — tayyorlari qayta so\'ralmaydi.');
        }

        return array_sum(array_map(fn (array $row) => (int) $row[1], $rows)) > 0 ? self::SUCCESS : self::FAILURE;
    }

    /** @return list<string> */
    private function availableModels(): array
    {
        return [
            ...(filled(config('services.anthropic.key')) ? [self::DIRECT.config('translation.model')] : []),
            ...(filled(config('services.openrouter.key')) ? (array) config('translation.openrouter.models') : []),
        ];
    }

    private function translator(string $model): Translator
    {
        $config = (array) config('translation');

        if (str_starts_with($model, self::DIRECT)) {
            $config['model'] = substr($model, strlen(self::DIRECT));

            return new ClaudeTranslator(app(AnthropicClient::class), $config);
        }

        $config['openrouter']['models'] = [$model];

        return new OpenRouterTranslator($config, (string) config('services.openrouter.key'));
    }

    /** @return list<string> */
    private function listOption(string $name): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->option($name)))));
    }
}
