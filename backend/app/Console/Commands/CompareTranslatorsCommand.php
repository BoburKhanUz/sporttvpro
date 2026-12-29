<?php

namespace App\Console\Commands;

use App\Models\NewsImport;
use App\Services\Translation\DTO\TranslationRequest;
use App\Services\Translation\Exceptions\TranslationException;
use App\Services\Translation\OpenRouterTranslator;
use Illuminate\Console\Command;

/** Bitta maqolani har bir modelda tarjima qilib ko'rsatadi: sifatni narx emas, ko'z hal qiladi. */
class CompareTranslatorsCommand extends Command
{
    protected $signature = 'translation:compare
                            {--import= : news_imports.id (sukut: eng yangisi)}
                            {--lang=uz : Qaysi tilga}
                            {--models= : Vergul bilan (sukut: config dagi hamma model)}';

    protected $description = 'Bitta maqolani OpenRouter modellarida solishtiradi — bazaga hech narsa yozmaydi';

    public function handle(): int
    {
        $import = NewsImport::with('sport')
            ->when($this->option('import'), fn ($q, $id) => $q->whereKey((int) $id))
            ->latest('id')
            ->first();

        if ($import === null) {
            $this->error('Import topilmadi. Avval: php artisan news:parse');

            return self::FAILURE;
        }

        $models = $this->option('models')
            ? array_filter(array_map('trim', explode(',', (string) $this->option('models'))))
            : (array) config('translation.openrouter.models');
        $request = TranslationRequest::fromImport($import, [(string) $this->option('lang')]);

        $this->line("MANBA #{$import->id}: {$import->source_title}");
        $ok = 0;

        foreach ($models as $model) {
            $this->newLine();
            $this->info("━━ {$model}");

            $config = (array) config('translation');
            $config['openrouter']['models'] = [$model];

            try {
                $article = (new OpenRouterTranslator($config, (string) config('services.openrouter.key')))->translate($request);
            } catch (TranslationException $e) {
                $this->error($e->getMessage());

                continue;
            }

            $ok++;
            $text = $article->forLanguage((string) $this->option('lang'));
            $this->line($text['title']);
            $this->line($text['body']);
            $this->comment(sprintf('%.0f soniya, $%.5f', $article->meta['duration_ms'] / 1000, $article->meta['cost_usd']));
        }

        return $ok > 0 ? self::SUCCESS : self::FAILURE;
    }
}
