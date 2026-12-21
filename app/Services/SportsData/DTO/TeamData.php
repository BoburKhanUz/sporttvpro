<?php

namespace App\Services\SportsData\DTO;

/**
 * Jamoa — provider javobidan normallashtirilgan ko'rinish.
 *
 * ESPN manbalari: `/teams` ro'yxati va `/standings` ichidagi `entry.team` bloki
 * (`id`, `displayName`, `abbreviation`, `logos[].href`, `venue.fullName`).
 *
 * `slug`, `aliases` va `sports_category_id` bu DTO'da YO'Q — ularni sinxron
 * komandasi hal qiladi (slug Team modelining `creating` hook'ida avtomatik
 * yasaladi, aliases esa eski matn nomlarni bog'lash uchun backfill paytida
 * to'ldiriladi).
 */
final readonly class TeamData
{
    public function __construct(
        // Provider'dagi id: "espn:359" yoki xom "359".
        // Team.external_id ustuniga yoziladi (unique).
        public string $externalId,

        // To'liq nom: "Arsenal", "Manchester City". ESPN: `displayName`.
        public string $name,

        // Qisqa nom / abbreviatura, ustun maks. 50 belgi: "ARS", "Man City".
        // ESPN: `abbreviation` yoki `shortDisplayName`.
        public ?string $shortName = null,

        // Logotipning to'liq URL'i. ESPN: `logos[0].href`.
        // Team::$logo_url accessor'i http bilan boshlansa uni o'zgarishsiz qaytaradi.
        public ?string $logo = null,

        // ISO-3166 alpha-2, KATTA harfda: "GB", "ES", "UZ".
        // Ustun char(2) — 2 belgidan uzun qiymat DB xatosi beradi.
        public ?string $countryCode = null,

        // Uy stadioni: "Emirates Stadium". ESPN: `venue.fullName`.
        public ?string $venue = null,

        // Tashkil topgan yil: 1886. ESPN bermaydi — odatda Wikipedia driver to'ldiradi.
        public ?int $founded = null,
    ) {}

    /**
     * Team modeliga yozish uchun massiv.
     * Kalitlar `teams` jadvalining ustun nomlari bilan BIR XIL.
     *
     * Bu yerda YO'Q: slug (model o'zi yasaydi), aliases, sports_category_id.
     *
     * DIQQAT: `upsert()` model event'larini ishga tushirmaydi, ya'ni slug
     * avtomatik yasalmaydi va NOT NULL unique ustun bo'sh qoladi. Shuning uchun
     * `Team::updateOrCreate(['external_id' => $dto->externalId], $dto->toArray())`
     * ishlatilsin — u `creating` hook'ini ishga tushiradi.
     *
     * @return array<string, int|string|null>
     */
    public function toArray(): array
    {
        return [
            'external_id' => $this->externalId,
            'name' => $this->name,
            'short_name' => $this->shortName,
            'logo' => $this->logo,
            'country_code' => $this->countryCode,
            'venue' => $this->venue,
            'founded' => $this->founded,
        ];
    }

    /**
     * NULL maydonlarsiz massiv — mavjud jamoani yangilashda allaqachon
     * to'ldirilgan qiymatlarni (venue, founded) kambag'al javob bilan
     * o'chirib yubormaslik uchun.
     *
     * @return array<string, int|string>
     */
    public function toArrayWithoutNulls(): array
    {
        return array_filter($this->toArray(), static fn ($value) => $value !== null);
    }

    public function displayName(): string
    {
        return $this->shortName ?: $this->name;
    }
}
