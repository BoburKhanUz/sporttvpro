<?php

namespace Tests\Fakes;

use App\Services\Translation\Contracts\Translator;
use App\Services\Translation\DTO\TranslatedArticle;
use App\Services\Translation\DTO\TranslationRequest;
use Throwable;

/**
 * Soxta tarjimon — TARMOQQA CHIQMAYDI.
 *
 * Claude SDK klienti umuman yaratilmaydi: job `Translator` interfeysini
 * konteynerdan oladi, biz esa handle() ga shu soxta nusxani beramiz.
 * Ya'ni test HTTP qatlamiga ham, SDK ga ham tegmaydi.
 */
final class FakeTranslator implements Translator
{
    public int $calls = 0;

    public ?TranslationRequest $lastRequest = null;

    public function __construct(
        private TranslatedArticle|Throwable|null $result = null,
    ) {}

    public function translate(TranslationRequest $request): TranslatedArticle
    {
        $this->calls++;
        $this->lastRequest = $request;

        if ($this->result instanceof Throwable) {
            throw $this->result;
        }

        if ($this->result instanceof TranslatedArticle) {
            return $this->result;
        }

        // Sukut: so'ralgan har bir til uchun to'g'ri tuzilgan natija.
        $translations = [];

        foreach ($request->targetLanguages as $code) {
            $translations[$code] = [
                'title' => "Sarlavha ({$code})",
                'slug' => "sarlavha-{$code}",
                'body' => "Matn ({$code})",
                'meta_description' => "Tavsif ({$code})",
            ];
        }

        return new TranslatedArticle($translations, ['driver' => 'fake', 'model' => 'fake-model']);
    }

    public function supports(string $targetLanguage): bool
    {
        return true;
    }

    public function name(): string
    {
        return 'fake';
    }
}
