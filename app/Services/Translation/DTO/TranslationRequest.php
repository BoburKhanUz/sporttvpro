<?php

namespace App\Services\Translation\DTO;

use App\Models\NewsImport;

/**
 * Tarjimaga yuboriladigan bitta maqola — `news_imports` qatorining
 * normallashtirilgan ko'rinishi.
 *
 * NEGA DTO, NEGA MODEL EMAS: Translator Eloquent modelga bog'lanmasin.
 * Shunda tarjimonni test qilish uchun bazaga yozish shart emas, va kelajakda
 * boshqa manbadan (masalan, RSS yoki qo'lda kiritilgan matn) kelgan maqolani
 * ham xuddi shu interfeysdan o'tkazsa bo'ladi.
 */
final readonly class TranslationRequest
{
    public function __construct(
        // Manba sarlavhasi. `news_imports.source_title` (maks. 500 belgi).
        public string $sourceTitle,

        // Manba matni — to'liq maqola tanasi. `news_imports.source_content`
        // (longText). HTML bo'lishi ham mumkin, oddiy matn ham.
        public string $sourceContent,

        // Manba tili — ISO kodi: 'en'. `news_imports.source_language`
        // (sukut 'en'). Modelga "qaysi tildan o'giryapsan" deb aytish uchun.
        public string $sourceLanguage,

        /**
         * Maqsadli tillar ro'yxati: ['uz', 'ru', 'es'].
         *
         * BO'SH BO'LMASIN — bo'sh ro'yxat bilan tarjima so'rash mantiqsiz va
         * ClaudeTranslator uni TranslationException::misconfigured() bilan
         * rad etadi (jimgina bo'sh natija qaytarmaydi).
         *
         * Manba tili bu ro'yxatda bo'lmasligi KUTILADI — uni chiqarib
         * tashlashni chaqiruvchi (yoki self::withoutSourceLanguage()) qiladi.
         *
         * @var list<string>
         */
        public array $targetLanguages,

        // Sport konteksti: 'Football', 'Basketball', 'Formula 1'.
        // `sports_categories.name` dan olinadi. TARJIMA SIFATINI OSHIRADI:
        // masalan inglizcha "draw" futbolda "durrang", lekin boshqa kontekstda
        // "qur'a tashlash" bo'ladi — kontekstsiz model adashishi mumkin.
        public ?string $sportContext = null,

        // Manba havolasi — atribut (manbaga ishora) uchun.
        // Promptda modelga "bu matn shu saytdan" deb aytiladi; model uni
        // matn ichiga QO'SHMAYDI, havolani keyin tizimning o'zi qo'yadi.
        public ?string $sourceUrl = null,

        // Manba nashri nomi: "BBC Sport", "ESPN". `news_imports.source_name`.
        public ?string $sourceName = null,
    ) {}

    /**
     * `news_imports` qatoridan DTO yasash.
     *
     * $targetLanguages — odatda LanguageService::getEnabledCodes() yoki
     * config('translation.target_languages').
     *
     * DIQQAT: `sports_categories` relation'i EAGER-LOAD qilingan bo'lsin.
     * Loyihada Model::preventLazyLoading() yoqilgan, shuning uchun
     * `$import->sport` ni shu yerda lazy o'qish dev'da xato otadi.
     * To'g'ri chaqiruv:
     *   NewsImport::with('sport')->where('status','pending')->get()
     *
     * @param  list<string>  $targetLanguages
     */
    public static function fromImport(NewsImport $import, array $targetLanguages): self
    {
        return new self(
            sourceTitle: (string) $import->source_title,
            sourceContent: (string) $import->source_content,
            sourceLanguage: (string) ($import->source_language ?: 'en'),
            targetLanguages: array_values($targetLanguages),
            // `sport` relation'i yuklanmagan bo'lsa null — preventLazyLoading
            // xato otmasligi uchun relationLoaded() bilan tekshiramiz.
            sportContext: $import->relationLoaded('sport') ? $import->sport?->name : null,
            sourceUrl: $import->source_url,
            sourceName: $import->source_name,
        );
    }

    /**
     * Manba tilini maqsadli tillardan chiqarib tashlagan nusxa.
     *
     * NEGA KERAK: maqola inglizcha kelsa va `languages` jadvalida 'en' ham
     * yoqilgan bo'lsa, uni yana inglizchaga "tarjima" qilish bekorga token
     * sarflash. config('translation.skip_source_language') shuni boshqaradi.
     */
    public function withoutSourceLanguage(): self
    {
        $source = mb_strtolower($this->sourceLanguage);

        $filtered = array_values(array_filter(
            $this->targetLanguages,
            static fn (string $code): bool => mb_strtolower($code) !== $source,
        ));

        return new self(
            sourceTitle: $this->sourceTitle,
            sourceContent: $this->sourceContent,
            sourceLanguage: $this->sourceLanguage,
            targetLanguages: $filtered,
            sportContext: $this->sportContext,
            sourceUrl: $this->sourceUrl,
            sourceName: $this->sourceName,
        );
    }

    /**
     * Maqsadli tillarni berilgan ro'yxat bilan almashtirgan nusxa
     * (masalan, driver qo'llab-quvvatlamaydigan tillarni olib tashlagandan keyin).
     *
     * @param  list<string>  $languages
     */
    public function withTargetLanguages(array $languages): self
    {
        return new self(
            sourceTitle: $this->sourceTitle,
            sourceContent: $this->sourceContent,
            sourceLanguage: $this->sourceLanguage,
            targetLanguages: array_values($languages),
            sportContext: $this->sportContext,
            sourceUrl: $this->sourceUrl,
            sourceName: $this->sourceName,
        );
    }

    /**
     * Maqolada umuman tarjima qiladigan narsa bormi?
     * Sarlavha ham, matn ham bo'sh bo'lsa — manba parse'i buzilgan.
     */
    public function isEmpty(): bool
    {
        return trim($this->sourceTitle) === '' && trim($this->sourceContent) === '';
    }

    /**
     * Manba matnining taxminiy hajmi — log va xarajat baholash uchun.
     * Bu TOKEN EMAS, belgilar soni; aniq token kerak bo'lsa API ning
     * count_tokens endpoint'i ishlatiladi.
     */
    public function sourceLength(): int
    {
        return mb_strlen($this->sourceTitle) + mb_strlen($this->sourceContent);
    }

    /**
     * Log kontekstiga qo'shish uchun — matnning O'ZINI log'ga yozmasdan.
     * (Butun maqolani har log qatoriga yozib yubormaslik uchun.)
     *
     * @return array<string, mixed>
     */
    public function logContext(): array
    {
        return [
            'source_url' => $this->sourceUrl,
            'source_name' => $this->sourceName,
            'source_language' => $this->sourceLanguage,
            'target_languages' => $this->targetLanguages,
            'sport_context' => $this->sportContext,
            'source_length' => $this->sourceLength(),
        ];
    }
}
