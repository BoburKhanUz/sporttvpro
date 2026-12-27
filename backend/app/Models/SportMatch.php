<?php

namespace App\Models;

use Database\Factories\SportMatchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class SportMatch extends Model
{
    /** @use HasFactory<SportMatchFactory> */
    use HasFactory;

    protected $table = 'matches';

    /**
     * Raqibi hali noma'lum tomon (FK null): pley-off juftligi aniqlanmagan
     * yoki jamoa o'chirilgan. Bo'sh joy emas, shu ko'rsatiladi.
     */
    public const UNKNOWN_TEAM = 'TBD';

    /**
     * Import qulfi guruhlari: guruh => u himoya qiladigan ustunlar.
     *
     * NEGA GURUH, ALOHIDA USTUN EMAS: bir ma'lumot bir nechta ustunda turadi
     * (home_score + away_score, league_id + season). Biri qulflanib, ikkinchisi
     * import bilan yangilansa ular bir-biriga zid bo'lib qolardi. Logo jamoa
     * bilan birga, chunki aks holda yangi jamoa yonida eskisining logosi qaytardi.
     *
     * `minute` va `round` ATAYLAB yo'q: admin formasida ular yo'q, daqiqa esa
     * faqat o'yin 'live' bo'lganda ko'rsatiladi.
     *
     * Kalitlar `locked_fields` da saqlanadi — nomini o'zgartirish migratsiya
     * talab qiladi. Importga yangi ustun qo'shsangiz shu yerga ham qo'shing.
     *
     * @var array<string, list<string>>
     */
    public const IMPORT_LOCK_GROUPS = [
        'home_team' => ['home_team_id', 'home_team_logo'],
        'away_team' => ['away_team_id', 'away_team_logo'],
        'league' => ['league_id', 'league_logo', 'season'],
        'score' => ['home_score', 'away_score'],
        'status' => ['status'],
        'kickoff' => ['kickoff_at'],
        'venue' => ['venue'],
        'sport' => ['sports_category_id'],
    ];

    protected $fillable = [
        'external_id',
        'external_source',
        'sports_category_id',
        'channel_id',
        'league_id',
        'home_team_id',
        'away_team_id',
        'slug',
        'home_team_logo',
        'away_team_logo',
        'league_logo',
        'venue',
        'kickoff_at',
        'status',
        'home_score',
        'away_score',
        'season',
        'round',
        'minute',
        'description',
        'meta_title',
        'meta_description',
        'is_featured',
    ];

    protected $casts = [
        'kickoff_at' => 'datetime',
        'is_featured' => 'boolean',
        'home_score' => 'integer',
        'away_score' => 'integer',
        'minute' => 'integer',
        // $fillable da ATAYLAB yo'q: qulfni faqat admin formasi boshqaradi.
        'locked_fields' => 'array',
    ];

    /* ── Auto-slug ── */

    protected static function booted(): void
    {
        static::creating(function (self $match) {
            if (empty($match->slug)) {
                $match->slug = static::generateUniqueSlug($match);
            }
        });
    }

    public static function generateUniqueSlug(self $match): string
    {
        // Relation emas, to'g'ridan-to'g'ri so'rov: saqlanmagan modelda o'qilgan
        // relation keshda qolib, keyin FK almashsa eski jamoani ko'rsatardi.
        $name = fn (?int $teamId): string => ($teamId ? Team::whereKey($teamId)->value('name') : null)
            ?? self::UNKNOWN_TEAM;

        $base = Str::slug("{$name($match->home_team_id)}-vs-{$name($match->away_team_id)}-live-stream");
        $slug = $base;
        $i = 1;
        while (static::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    /* ── Import qulfi ── */

    /**
     * Admin qulflagan guruhga kiruvchi ustunmi?
     *
     * Guruh nomining o'zi ham qabul qilinadi: API hisob va nomni `score`,
     * `home_team`, `league` kalitida yuboradi — bunday ustun yo'q, lekin
     * qulf ularni ham to'xtatishi shart.
     *
     * `matches` ga avtomatik yozadigan HAR BIR joy (buyruq, API) ustunni
     * yozishdan oldin shuni so'rashi kerak.
     */
    public function isImportLocked(string $column): bool
    {
        foreach ($this->locked_fields ?? [] as $group) {
            if ($column === $group || in_array($column, self::IMPORT_LOCK_GROUPS[$group] ?? [], true)) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<int, string>  $groups */
    public function setImportLocks(array $groups): void
    {
        // Bo'sh ro'yxat NULL bo'ladi — "qulf yo'q" ning bitta ko'rinishi bo'lsin.
        $this->locked_fields = array_values(array_unique($groups)) ?: null;
    }

    /* ── Scopes ── */

    public function scopeLive($query)
    {
        return $query->where('status', 'live');
    }

    public function scopeUpcoming($query)
    {
        return $query->where('status', 'scheduled')
            ->where('kickoff_at', '>', now());
    }

    public function scopeToday($query)
    {
        return $query->whereDate('kickoff_at', today());
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    public function scopeActive($query)
    {
        return $query->whereIn('status', ['scheduled', 'live']);
    }

    /* ── Relations ── */

    public function sport(): BelongsTo
    {
        return $this->belongsTo(SportsCategory::class, 'sports_category_id');
    }

    public function primaryChannel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }

    public function channels(): BelongsToMany
    {
        return $this->belongsToMany(Channel::class, 'channel_match', 'match_id', 'channel_id');
    }

    public function league(): BelongsTo
    {
        return $this->belongsTo(League::class, 'league_id');
    }

    public function homeTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'home_team_id');
    }

    public function awayTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'away_team_id');
    }

    /**
     * Batafsil ma'lumot (sostav, forma, H2H, voqealar).
     *
     * ALOHIDA jadvalda: bitta o'yin uchun ~40 KB JSON, va u faqat match
     * sahifasida kerak. `matches` ga qo'shilsa har bir ro'yxat so'rovi
     * o'sha blob'ni ham sudrab yurardi.
     */
    public function detail(): HasOne
    {
        return $this->hasOne(MatchDetail::class, 'match_id');
    }

    /* ── Helpers ── */

    public function getStatusBadgeAttribute(): array
    {
        return match ($this->status) {
            'live' => ['label' => __('LIVE'), 'class' => 'bg-red-600/20 text-red-400'],
            'scheduled' => ['label' => __('Upcoming'), 'class' => 'bg-blue-600/20 text-blue-400'],
            'finished' => ['label' => __('Finished'), 'class' => 'bg-slate-600/20 text-slate-400'],
            'postponed' => ['label' => __('Postponed'), 'class' => 'bg-amber-600/20 text-amber-400'],
            'cancelled' => ['label' => __('Cancelled'), 'class' => 'bg-red-600/20 text-red-400'],
            default => ['label' => ucfirst($this->status), 'class' => 'bg-slate-600/20 text-slate-400'],
        };
    }

    public function getHomeTeamLogoUrlAttribute(): ?string
    {
        if (! $this->home_team_logo) {
            return null;
        }

        return str_starts_with($this->home_team_logo, 'http')
            ? Team::darkLogoUrl($this->home_team_logo)
            : asset('storage/'.$this->home_team_logo);
    }

    public function getAwayTeamLogoUrlAttribute(): ?string
    {
        if (! $this->away_team_logo) {
            return null;
        }

        return str_starts_with($this->away_team_logo, 'http')
            ? Team::darkLogoUrl($this->away_team_logo)
            : asset('storage/'.$this->away_team_logo);
    }

    /* ── Ko'rsatish ── */

    /**
     * Ko'rsatish uchun hisob: "2-1" yoki null.
     */
    public function getScoreDisplayAttribute(): ?string
    {
        if ($this->home_score === null || $this->away_score === null) {
            return null;
        }

        return $this->home_score.'-'.$this->away_score;
    }

    /**
     * Ro'yxatda relation yuklanmagan bo'lsa preventLazyLoading() XATO beradi —
     * bu ataylab. relationLoaded() bilan tekshirib o'tkazib yuborsak, eager-load unutilgan
     * sahifada jamoa nomi jimgina yo'qolardi.
     */
    public function displayHomeTeam(): string
    {
        return $this->homeTeam->name ?? self::UNKNOWN_TEAM;
    }

    public function displayAwayTeam(): string
    {
        return $this->awayTeam->name ?? self::UNKNOWN_TEAM;
    }

    /**
     * getRelationValue(), `$this->league` emas: deploy paytida kesh'dan
     * (`home.matches`) chiqqan eski modelda shu nomli MATN atributi bo'ladi va
     * u relation'dan ustun turib, sahifani yiqitardi.
     */
    public function displayLeague(): ?string
    {
        return $this->getRelationValue('league')?->name;
    }
}
