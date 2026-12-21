<?php

namespace Database\Factories;

use App\Models\League;
use App\Models\SportsCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<League>
 */
class LeagueFactory extends Factory
{
    protected $model = League::class;

    /**
     * Sukut bo'yicha: jadvalli, faol, 'computed' driverdagi liga —
     * ya'ni ComputedProvider testlari uchun tayyor holat.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->words(2, true)).' League';

        return [
            'external_id' => null,
            'sports_category_id' => SportsCategory::factory(),
            // slug'ni o'zimiz beramiz: model ham yasay oladi, lekin testda
            // oldindan ma'lum qiymat qulayroq
            'slug' => Str::slug($name),
            'name' => $name,
            'short_name' => null,
            'country_code' => 'GB',
            'logo' => null,
            'current_season' => '2026-2027',
            'provider' => 'computed',
            'provider_code' => null,
            'tiebreakers' => null,
            'has_standings' => true,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    /** ESPN driveriga ulangan liga: "espn:soccer/eng.1" ko'rinishidagi kod bilan. */
    public function espn(string $code = 'soccer/eng.1'): static
    {
        return $this->state(fn (): array => [
            'provider' => 'espn',
            'provider_code' => $code,
            'external_id' => 'espn:'.$code,
        ]);
    }

    /** Kubok/pley-off — jadvalsiz liga (ComputedProvider bo'sh collection qaytaradi). */
    public function withoutStandings(): static
    {
        return $this->state(fn (): array => ['has_standings' => false]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }

    /**
     * Tenglikni buzish tartibini liga darajasida belgilash.
     *
     * @param  list<string>|array<string, mixed>  $tiebreakers
     */
    public function tiebreakers(array $tiebreakers): static
    {
        return $this->state(fn (): array => ['tiebreakers' => $tiebreakers]);
    }
}
