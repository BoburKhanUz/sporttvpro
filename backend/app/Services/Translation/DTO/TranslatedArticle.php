<?php

namespace App\Services\Translation\DTO;

use InvalidArgumentException;

/**
 * Tarjima natijasi: har bir til uchun tayyor sarlavha, slug, matn va meta.
 *
 * Bu DTO `news_translations` jadvalining qatorlariga mos keladi — bitta
 * TranslatedArticle = bitta News uchun N ta NewsTranslation qatori.
 *
 * USTUN NOMLARI MOS KELMAYDI — DIQQAT:
 *   DTO `body`            → ustun `content`
 *   DTO `metaDescription` → ustun `meta_description`
 * Shuning uchun bazaga yozishda toArray() EMAS, aynan
 * toTranslationAttributes() ishlatilsin — u to'g'ri ustun nomlarini beradi.
 */
final readonly class TranslatedArticle
{
    /**
     * Bitta til uchun MAJBURIY kalitlar. Validatsiya shu ro'yxatga tayanadi.
     *
     * @var list<string>
     */
    public const FIELDS = ['title', 'slug', 'body', 'meta_description'];

    /**
     * Til kodi → tarjima maydonlari.
     *
     * Tuzilma: ['uz' => ['title' => ..., 'slug' => ..., 'body' => ...,
     *                    'meta_description' => ...], 'ru' => [...]]
     *
     * Til kodlari DOIM kichik harfda saqlanadi — konstruktor normallashtiradi,
     * shunda forLanguage('UZ') ham, forLanguage('uz') ham ishlaydi.
     *
     * @var array<string, array{title: string, slug: string, body: string, meta_description: string}>
     */
    public array $translations;

    /**
     * Tarjima haqidagi texnik ma'lumot: qaysi model, qancha token, kesh
     * o'qildimi. `news_imports.metadata` (json) ga yozish uchun.
     *
     * Tarjima MAZMUNIGA tegishli emas, shuning uchun alohida saqlanadi va
     * forLanguage() natijasiga aralashmaydi.
     *
     * @var array<string, mixed>
     */
    public array $meta;

    /**
     * @param  array<string, array<string, mixed>>  $translations
     * @param  array<string, mixed>  $meta
     *
     * @throws InvalidArgumentException Agar biror til uchun majburiy maydon
     *                                  yetishmasa. Bu DEVELOPER xatosi (DTO
     *                                  noto'g'ri yig'ilgan), API xatosi emas —
     *                                  shuning uchun TranslationException emas.
     *                                  API javobi validatsiyasini
     *                                  ClaudeTranslator o'zi qiladi.
     */
    public function __construct(array $translations, array $meta = [])
    {
        $normalized = [];

        foreach ($translations as $code => $fields) {
            $code = mb_strtolower(trim((string) $code));

            if ($code === '') {
                throw new InvalidArgumentException('TranslatedArticle: til kodi bo\'sh bo\'lishi mumkin emas.');
            }

            $missing = array_values(array_filter(
                self::FIELDS,
                static fn (string $field): bool => ! isset($fields[$field]) || ! is_string($fields[$field]),
            ));

            if ($missing !== []) {
                throw new InvalidArgumentException(
                    "TranslatedArticle: '{$code}' tili uchun maydonlar yetishmayapti yoki matn emas: "
                    .implode(', ', $missing)
                );
            }

            $normalized[$code] = [
                'title' => $fields['title'],
                'slug' => $fields['slug'],
                'body' => $fields['body'],
                'meta_description' => $fields['meta_description'],
            ];
        }

        $this->translations = $normalized;
        $this->meta = $meta;
    }

    /* ─────────────────────────────────────────────────────
     * O'qish
     * ───────────────────────────────────────────────────── */

    /**
     * Bitta til uchun tarjima.
     *
     * null = SHU TIL TARJIMA QILINMAGAN. Chaqiruvchi buni tekshirsin va
     * `continue` qilsin — bo'sh qator yozmasin.
     *
     * @return array{title: string, slug: string, body: string, meta_description: string}|null
     */
    public function forLanguage(string $code): ?array
    {
        return $this->translations[mb_strtolower(trim($code))] ?? null;
    }

    /**
     * Mavjud til kodlari ro'yxati: ['uz', 'ru'].
     *
     * @return list<string>
     */
    public function languages(): array
    {
        return array_keys($this->translations);
    }

    public function has(string $code): bool
    {
        return isset($this->translations[mb_strtolower(trim($code))]);
    }

    public function isEmpty(): bool
    {
        return $this->translations === [];
    }

    public function count(): int
    {
        return count($this->translations);
    }

    /**
     * Berilgan tillardan qaysilari natijada YO'Q.
     *
     * ClaudeTranslator validatsiyada, job esa yozishdan oldin tekshirishda
     * ishlatadi.
     *
     * @param  list<string>  $expected
     * @return list<string>
     */
    public function missingFrom(array $expected): array
    {
        return array_values(array_filter(
            array_map(static fn (string $c): string => mb_strtolower(trim($c)), $expected),
            fn (string $code): bool => ! isset($this->translations[$code]),
        ));
    }

    /* ─────────────────────────────────────────────────────
     * Bazaga yozish
     * ───────────────────────────────────────────────────── */

    /**
     * `news_translations` qatoriga yozish uchun massiv — USTUN NOMLARI bilan.
     *
     * Aynan shu metod DTO nomlarini ustun nomlariga tarjima qiladi:
     *   body → content, meta_description → meta_description.
     *
     * `excerpt` ham to'ldiriladi (meta_description dan) — ustun mavjud va
     * news-card'lar uni o'qiydi; bo'sh qoldirsak kartochkalarda matn
     * ko'rinmaydi. `meta_title` esa sarlavhaning o'zi.
     *
     * Bu yerda YO'Q (chaqiruvchi qo'shadi): news_id.
     *
     * Ishlatish:
     *   NewsTranslation::updateOrCreate(
     *       ['news_id' => $news->id, 'language_id' => $languageId],
     *       $article->toTranslationAttributes('uz', $languageId),
     *   );
     *
     * @return array<string, int|string>
     *
     * @throws InvalidArgumentException Agar til natijada bo'lmasa — jimgina
     *                                  bo'sh massiv qaytarish xavfli: NOT NULL
     *                                  ustunlar bilan DB xatosi yoki bo'sh
     *                                  maqola paydo bo'ladi.
     */
    public function toTranslationAttributes(string $code, int $languageId): array
    {
        $fields = $this->forLanguage($code);

        if ($fields === null) {
            throw new InvalidArgumentException(
                "TranslatedArticle: '{$code}' tili uchun tarjima yo'q. "
                .'Avval forLanguage() yoki has() bilan tekshiring. '
                .'Mavjud tillar: '.(implode(', ', $this->languages()) ?: '—')
            );
        }

        return [
            'language_id' => $languageId,
            'title' => $fields['title'],
            'slug' => $fields['slug'],
            'content' => $fields['body'],
            'excerpt' => $fields['meta_description'],
            'meta_title' => $fields['title'],
            'meta_description' => $fields['meta_description'],
        ];
    }

    /* ─────────────────────────────────────────────────────
     * Serializatsiya — job natijani navbatda/bazada saqlashi uchun
     * ───────────────────────────────────────────────────── */

    /**
     * To'liq holat: tarjimalar + meta. fromArray() bilan juft.
     *
     * DIQQAT: bu BAZAGA YOZISH massivi EMAS (ustun nomlari boshqa) —
     * buning uchun toTranslationAttributes() ishlating.
     *
     * @return array{translations: array<string, array<string, string>>, meta: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'translations' => $this->translations,
            'meta' => $this->meta,
        ];
    }

    /**
     * toArray() natijasidan (yoki news_imports.metadata json'idan) qayta yig'ish.
     *
     * Ikkala formatni ham qabul qiladi:
     *   ['translations' => [...], 'meta' => [...]]   — to'liq
     *   ['uz' => [...], 'ru' => [...]]               — faqat tarjimalar
     * Sabab: job natijani ba'zan yalang'och saqlashi mumkin, qayta o'qishda
     * esa format haqida o'ylamaslik kerak.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidArgumentException Tuzilma buzuq bo'lsa.
     */
    public static function fromArray(array $data): self
    {
        if (isset($data['translations']) && is_array($data['translations'])) {
            /** @var array<string, array<string, mixed>> $translations */
            $translations = $data['translations'];
            /** @var array<string, mixed> $meta */
            $meta = (isset($data['meta']) && is_array($data['meta'])) ? $data['meta'] : [];

            return new self($translations, $meta);
        }

        /** @var array<string, array<string, mixed>> $data */
        return new self($data);
    }

    /**
     * Meta ma'lumotni to'ldirgan nusxa (readonly — joyida o'zgartirib bo'lmaydi).
     *
     * @param  array<string, mixed>  $meta
     */
    public function withMeta(array $meta): self
    {
        return new self($this->translations, array_merge($this->meta, $meta));
    }
}
