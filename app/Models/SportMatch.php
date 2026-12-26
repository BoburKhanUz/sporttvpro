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
     * Import qulfi guruhlari: guruh => u himoya qiladigan ustunlar.
     *
     * NEGA GURUH, ALOHIDA USTUN EMAS: bir ma'lumot bir nechta ustunda turadi
     * (home_team_id + home_team, home_score + score). Biri qulflanib, ikkinchisi
     * import bilan yangilansa ikki haqiqat manbai ajralib ketardi. Logo jamoa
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
        'home_team' => ['home_team_id', 'home_team', 'home_team_logo'],
        'away_team' => ['away_team_id', 'away_team', 'away_team_logo'],
        'league' => ['league_id', 'league', 'league_logo', 'season'],
        'score' => ['home_score', 'away_score', 'score'],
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
        'home_team',
        'away_team',
        'home_team_logo',
        'away_team_logo',
        'league',
        'league_logo',
        'venue',
        'kickoff_at',
        'status',
        'score',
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
        $base = Str::slug("{$match->home_team}-vs-{$match->away_team}-live-stream");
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
     * `matches` ga avtomatik yozadigan HAR BIR joy (buyruq, API) ustunni
     * yozishdan oldin shuni so'rashi kerak.
     */
    public function isImportLocked(string $column): bool
    {
        foreach ($this->locked_fields ?? [] as $group) {
            if (in_array($column, self::IMPORT_LOCK_GROUPS[$group] ?? [], true)) {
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

    /**
     * DIQQAT: `league` nomli matn ustuni ham bor va Eloquent'da ustun qiymati
     * relation'dan ustun turadi — ya'ni `$match->league` baribir ESKI MATNNI qaytaradi
     * (shu sabab mavjud view'lar buzilmaydi). Modelga bog'lanish uchun
     * `$match->getRelation('league')` yoki `displayLeague()` dan foydalaning.
     */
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
            'live' => ['label' => 'LIVE', 'class' => 'bg-red-600/20 text-red-400'],
            'scheduled' => ['label' => 'Upcoming', 'class' => 'bg-blue-600/20 text-blue-400'],
            'finished' => ['label' => 'Finished', 'class' => 'bg-slate-600/20 text-slate-400'],
            'postponed' => ['label' => 'Postponed', 'class' => 'bg-amber-600/20 text-amber-400'],
            'cancelled' => ['label' => 'Cancelled', 'class' => 'bg-red-600/20 text-red-400'],
            default => ['label' => ucfirst($this->status), 'class' => 'bg-slate-600/20 text-slate-400'],
        };
    }

    public function getHomeTeamLogoUrlAttribute(): ?string
    {
        if (! $this->home_team_logo) {
            return null;
        }

        return str_starts_with($this->home_team_logo, 'http')
            ? $this->home_team_logo
            : asset('storage/'.$this->home_team_logo);
    }

    public function getAwayTeamLogoUrlAttribute(): ?string
    {
        if (! $this->away_team_logo) {
            return null;
        }

        return str_starts_with($this->away_team_logo, 'http')
            ? $this->away_team_logo
            : asset('storage/'.$this->away_team_logo);
    }

    /* ── O'tish davri: yangi ustunlar ↔ eski matn ustunlari ── */

    /**
     * Yangi home_score ustuni bo'sh bo'lsa, eski "2-1" matnidan birinchi raqamni oladi.
     */
    public function getHomeScoreDisplayAttribute(): ?int
    {
        if ($this->home_score !== null) {
            return $this->home_score;
        }

        return static::parseScoreText($this->score)[0];
    }

    /**
     * Yangi away_score ustuni bo'sh bo'lsa, eski "2-1" matnidan ikkinchi raqamni oladi.
     */
    public function getAwayScoreDisplayAttribute(): ?int
    {
        if ($this->away_score !== null) {
            return $this->away_score;
        }

        return static::parseScoreText($this->score)[1];
    }

    /**
     * Ko'rsatish uchun hisob: "2-1" yoki null.
     */
    public function getScoreDisplayAttribute(): ?string
    {
        $home = $this->home_score_display;
        $away = $this->away_score_display;
        if ($home === null || $away === null) {
            return $this->score ?: null;
        }

        return $home.'-'.$away;
    }

    /**
     * "2-1" / "2 : 1" ko'rinishidagi matnni [home, away] ga ajratadi.
     *
     * @return array{0: ?int, 1: ?int}
     */
    protected static function parseScoreText(?string $score): array
    {
        if (! $score || ! preg_match('/(\d+)\D+(\d+)/', $score, $m)) {
            return [null, null];
        }

        return [(int) $m[1], (int) $m[2]];
    }

    /**
     * home_team_id bog'langan bo'lsa jamoa nomi, aks holda eski matn ustuni.
     * preventLazyLoading yoqilgani uchun relationLoaded() bilan tekshiramiz.
     */
    public function displayHomeTeam(): ?string
    {
        if ($this->home_team_id && $this->relationLoaded('homeTeam') && $this->homeTeam) {
            return $this->homeTeam->name;
        }

        return $this->home_team;
    }

    public function displayAwayTeam(): ?string
    {
        if ($this->away_team_id && $this->relationLoaded('awayTeam') && $this->awayTeam) {
            return $this->awayTeam->name;
        }

        return $this->away_team;
    }

    public function displayLeague(): ?string
    {
        if ($this->league_id && $this->relationLoaded('league')) {
            $league = $this->getRelation('league');
            if ($league) {
                return $league->name;
            }
        }

        return $this->league;
    }
}
