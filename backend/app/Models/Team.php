<?php

namespace App\Models;

use Database\Factories\TeamFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Team extends Model
{
    /** @use HasFactory<TeamFactory> */
    use HasFactory;

    /**
     * Oddiy logosi qorong'i fonda ko'rinmaydigan, "500-dark" varianti esa
     * borligi tekshirilgan futbol klublari (ESPN id): Tottenham, Juventus,
     * Al Sadd, Ararat-Armenia, Internazionale.
     *
     * @var list<string>
     */
    protected const SOCCER_DARK_LOGOS = ['367', '111', '7135', '20024', '110'];

    protected $fillable = [
        'external_id',
        'sports_category_id',
        'slug',
        'name',
        'short_name',
        'aliases',
        'logo',
        'country_code',
        'venue',
        'founded',
    ];

    protected $casts = [
        'aliases' => 'array',
        'founded' => 'integer',
    ];

    /**
     * Klub nomlaridagi ma'nosiz prefiks/suffikslar — normallashtirishda olib tashlanadi.
     * Masalan: "Arsenal FC" va "FC Arsenal" → "arsenal".
     */
    private const CLUB_AFFIXES = [
        'fc', 'afc', 'cf', 'sc', 'ac', 'ad', 'cd', 'ud', 'rc', 'cp', 'sd',
        'fk', 'nk', 'hk', 'bk', 'sk', 'mfk', 'pfc', 'pfk', 'if', 'as', 'ss', 'ssc',
        'sv', 'tsv', 'bsc', 'vfl', 'vfb', 'fsv', 'club', 'calcio',
    ];

    /**
     * Manbalar bir klubni boshqacha yozadi: ESPN "Pakhtakor", Vikipediya
     * "Paxtakor". Normallashtirish buni topa olmaydi va har sinxronda
     * ikkinchi yozuv yaratilardi. Kalit va qiymat normallashtirilgan.
     */
    private const SAME_CLUB = [
        'pakhtakor' => 'paxtakor',
        'neftchi fergana' => 'neftchi',
    ];

    /**
     * Normallashtirilgan nom → team id xaritasi (so'rov davomida keshlanadi).
     * Backfill minglab nomni moslashtirgani uchun har safar DB o'qimaymiz.
     *
     * @var array<string, array<string, int>>
     */
    protected static array $nameMapCache = [];

    /* ── Auto-slug ── */

    protected static function booted(): void
    {
        static::creating(function (self $team) {
            if (empty($team->slug)) {
                $team->slug = static::generateUniqueSlug($team->name);
            }
        });

        // Jamoa qo'shilsa/o'zgarsa nom keshi eskiradi — tozalaymiz
        static::saved(fn () => static::flushNameMapCache());
        static::deleted(fn () => static::flushNameMapCache());
    }

    public static function generateUniqueSlug(string $name): string
    {
        $slug = Str::slug($name) ?: 'team';
        $original = $slug;
        $i = 1;
        while (static::where('slug', $slug)->exists()) {
            $slug = $original.'-'.$i++;
        }

        return $slug;
    }

    /* ── Scopes ── */

    public function scopeForSport($query, ?int $sportId)
    {
        return $sportId ? $query->where('sports_category_id', $sportId) : $query;
    }

    /* ── Relations ── */

    public function sport(): BelongsTo
    {
        return $this->belongsTo(SportsCategory::class, 'sports_category_id');
    }

    public function homeMatches(): HasMany
    {
        return $this->hasMany(SportMatch::class, 'home_team_id');
    }

    public function awayMatches(): HasMany
    {
        return $this->hasMany(SportMatch::class, 'away_team_id');
    }

    public function standings(): HasMany
    {
        return $this->hasMany(Standing::class, 'team_id');
    }

    /* ── Nom bo'yicha moslashtirish ── */

    /**
     * Matn ko'rinishidagi jamoa nomini (API so'rovi yoki ESPN javobi)
     * `teams` yozuviga bog'laydi. Uch bosqichda qidiradi:
     *   1) aniq nom / qisqa nom
     *   2) `aliases` JSON ichidan (Postgres: jsonb @>)
     *   3) normallashtirilgan taqqoslash ("Brighton & Hove" ↔ "Brighton and Hove")
     */
    public static function matchByName(string $name, ?int $sportId = null): ?self
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        if ($name === '') {
            return null;
        }

        // 1) Aniq moslik
        $team = static::query()
            ->forSport($sportId)
            ->where(fn ($q) => $q->where('name', $name)->orWhere('short_name', $name))
            ->first();

        if ($team) {
            return $team;
        }

        // 2) Muqobil nomlar ichidan
        $team = static::query()
            ->forSport($sportId)
            ->whereJsonContains('aliases', $name)
            ->first();

        if ($team) {
            return $team;
        }

        // 3) Normallashtirilgan taqqoslash
        $needle = static::normalizeName($name);
        if ($needle === '') {
            return null;
        }

        $id = static::nameMap($sportId)[$needle] ?? null;

        return $id ? static::find($id) : null;
    }

    /**
     * Nomni taqqoslash uchun soddalashtiradi: kichik harf, diakritiksiz,
     * "&" → "and", tinish belgilarisiz, klub prefiks/suffikslarisiz.
     */
    public static function normalizeName(string $name): string
    {
        $value = Str::ascii(Str::lower(trim($name)));
        $value = str_replace('&', ' and ', $value);
        $value = preg_replace('/[^a-z0-9]+/', ' ', $value) ?? '';
        $value = trim(preg_replace('/\s+/', ' ', $value) ?? '');

        if ($value === '') {
            return '';
        }

        $words = explode(' ', $value);

        // Prefikslar: "fc barcelona" → "barcelona"
        while (count($words) > 1 && in_array($words[0], self::CLUB_AFFIXES, true)) {
            array_shift($words);
        }
        // Suffikslar: "arsenal fc" → "arsenal"
        while (count($words) > 1 && in_array(end($words), self::CLUB_AFFIXES, true)) {
            array_pop($words);
        }

        $normalized = implode(' ', $words);

        return self::SAME_CLUB[$normalized] ?? $normalized;
    }

    /**
     * Normallashtirilgan nom → id xaritasi (nom, qisqa nom va barcha aliaslar).
     *
     * @return array<string, int>
     */
    protected static function nameMap(?int $sportId): array
    {
        $key = $sportId === null ? 'all' : (string) $sportId;

        if (isset(static::$nameMapCache[$key])) {
            return static::$nameMapCache[$key];
        }

        $map = [];

        static::query()
            ->forSport($sportId)
            ->select(['id', 'name', 'short_name', 'aliases'])
            ->cursor()
            ->each(function (self $team) use (&$map) {
                $candidates = array_merge(
                    [$team->name, $team->short_name],
                    $team->aliases ?? []
                );

                foreach ($candidates as $candidate) {
                    if (! is_string($candidate)) {
                        continue;
                    }
                    $normalized = static::normalizeName($candidate);
                    // Birinchi topilgan jamoa ustunlikka ega — ziddiyatda ustiga yozmaymiz
                    if ($normalized !== '' && ! isset($map[$normalized])) {
                        $map[$normalized] = $team->id;
                    }
                }
            });

        return static::$nameMapCache[$key] = $map;
    }

    public static function flushNameMapCache(): void
    {
        static::$nameMapCache = [];
    }

    /* ── Helpers ── */

    public function getLogoUrlAttribute(): ?string
    {
        if (! $this->logo) {
            return null;
        }

        return str_starts_with($this->logo, 'http')
            ? static::darkLogoUrl($this->logo)
            : asset('storage/'.$this->logo);
    }

    /**
     * ESPN logosining qorong'i fon uchun varianti (sayt foni qorong'i:
     * Tottenham yoki Juventus'ning oddiy logosi unda ko'rinmaydi).
     *
     * Bazaga emas, KO'RSATISHDA almashtiriladi: matches:fetch oddiy
     * variantni beradi va bazadagi qiymatni har safar qaytarib yozardi.
     *
     * AQSh ligalarida variant hamma jamoada bor. Futbolda esa ayrimlarida
     * 404, shuning uchun faqat tekshirilganlari ro'yxatda.
     */
    public static function darkLogoUrl(string $url): string
    {
        if (preg_match('~^https://a\.espncdn\.com/i/teamlogos/(\w+)/500/(\w+)\.png$~', $url, $m) !== 1) {
            return $url;
        }

        $hasDark = in_array($m[1], ['nba', 'nfl', 'nhl', 'mlb'], true)
            || ($m[1] === 'soccer' && in_array($m[2], self::SOCCER_DARK_LOGOS, true));

        return $hasDark ? str_replace('/500/', '/500-dark/', $url) : $url;
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->short_name ?: $this->name;
    }
}
