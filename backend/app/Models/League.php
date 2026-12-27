<?php

namespace App\Models;

use App\Services\SportsData\SportsDataManager;
use Database\Factories\LeagueFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class League extends Model
{
    /** @use HasFactory<LeagueFactory> */
    use HasFactory;

    protected $fillable = [
        'external_id',
        'sports_category_id',
        'slug',
        'name',
        'short_name',
        'aliases',
        'country_code',
        'logo',
        'current_season',
        'provider',
        'provider_code',
        'tiebreakers',
        'has_standings',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        // `teams.aliases` bilan bir xil shakl — qidirish mantig'i ham bir xil.
        'aliases' => 'array',
        'tiebreakers' => 'array',
        'has_standings' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /* ── Auto-slug ── */

    protected static function booted(): void
    {
        static::creating(function (self $league) {
            if (empty($league->slug)) {
                $league->slug = static::generateUniqueSlug($league->name);
            }
        });
    }

    /** ESPN kodidan aniqlangan sport kaliti ("american_football") yoki null. */
    public function espnSportKey(): ?string
    {
        return config('sports_data.espn_sport_keys')[Str::before((string) $this->provider_code, '/')] ?? null;
    }

    /** Qo'shimcha vaqtdagi mag'lubiyat alohida sanaladimi (xokkey)? Unda durang yo'q. */
    public function hasOvertimeLosses(): bool
    {
        return app(SportsDataManager::class)->sportKey($this) === 'hockey';
    }

    /**
     * Jadval ochko bilan emas, g'alaba foizi bilan tuziladimi (NBA, NFL, MLB)?
     * Bunday ligada manba ochko bermaydi va ustunda hammada 0 turardi.
     */
    public function usesWinPercent(): bool
    {
        $first = app(SportsDataManager::class)->tiebreakers($this)[0] ?? '';

        return str_starts_with($first, 'win_pct');
    }

    /**
     * DIQQAT: bu yerda atayin `name` xom qiymati ishlatiladi.
     * SportsCategory'da `name` accessor'i __() orqali tarjima qiladi va slug
     * joriy tildan yasalib ketadi — League'da bunday accessor YO'Q, shuning
     * uchun slug har doim bir xil (tildan mustaqil) chiqadi.
     */
    public static function generateUniqueSlug(string $name): string
    {
        $slug = Str::slug($name);
        $original = $slug;
        $i = 1;
        while (static::where('slug', $slug)->exists()) {
            $slug = $original.'-'.$i++;
        }

        return $slug;
    }

    /* ── Scopes ── */

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeWithStandings($query)
    {
        return $query->where('has_standings', true);
    }

    /* ── Relations ── */

    public function sport(): BelongsTo
    {
        return $this->belongsTo(SportsCategory::class, 'sports_category_id');
    }

    public function matches(): HasMany
    {
        return $this->hasMany(SportMatch::class, 'league_id');
    }

    public function standings(): HasMany
    {
        return $this->hasMany(Standing::class, 'league_id');
    }

    /* ── Helpers ── */

    /** standings:sync manbada ko'rgan yangiroq mavsum shu kalitda turadi. */
    public function newSeasonCacheKey(): string
    {
        return "standings.new-season.{$this->getKey()}";
    }

    /**
     * Mavsum almashtirishni kutayaptimi: manbadagi yangi mavsum yoki null.
     *
     * Faqat joriysidan YANGI bo'lsa qaytadi — admin almashtirgandan keyin
     * kesh hali tirik bo'lsa ham eslatma yo'qoladi.
     */
    public function pendingSeason(): ?string
    {
        $season = Cache::get($this->newSeasonCacheKey());

        return is_string($season) && $season > (string) $this->current_season ? $season : null;
    }

    /**
     * Mavsum yili kalendar bo'yicha o'tib ketganmi.
     *
     * Wikipedia'dagi liga uchun yagona belgi shu: ESPN'dan farqli, u yangi
     * mavsumni o'zi bildirmaydi — sahifa nomidagi yilni biz qo'yamiz.
     */
    public function seasonLooksOutdated(): bool
    {
        return preg_match('/(\d{4})$/', (string) $this->current_season, $m) === 1
            && (int) $m[1] < now()->year;
    }

    public function getLogoUrlAttribute(): ?string
    {
        if (! $this->logo) {
            return config('league_logos')[$this->slug] ?? null;
        }

        // Provider'dan kelgan logo to'liq URL bo'lishi mumkin
        return str_starts_with($this->logo, 'http')
            ? $this->logo
            : asset('storage/'.$this->logo);
    }
}
