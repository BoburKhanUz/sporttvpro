<?php

namespace Database\Factories;

use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Team>
 */
class TeamFactory extends Factory
{
    protected $model = Team::class;

    /**
     * `slug` ATAYIN berilmaydi — Team::booted() uni nomdan o'zi yasaydi,
     * shu bilan avtomatik slug mantiqi ham sinovdan o'tadi.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->words(2, true));

        return [
            // ComputedProvider::teamKey() shu qiymatni StandingRow::$externalTeamId
            // ga qo'yadi; null bo'lsa 'local:{id}' ga tushadi (->local() holati).
            'external_id' => 'espn:'.fake()->unique()->numerify('######'),
            'sports_category_id' => null,
            'name' => $name,
            'short_name' => null,
            'aliases' => null,
            'logo' => null,
            'country_code' => 'GB',
            'venue' => null,
            'founded' => null,
        ];
    }

    /** Tashqi manbada yo'q jamoa — teamKey() 'local:{id}' qaytaradi. */
    public function local(): static
    {
        return $this->state(fn (): array => ['external_id' => null]);
    }

    /** Aniq nom bilan (testda jadval tartibini tekshirish uchun). */
    public function named(string $name, ?string $shortName = null): static
    {
        return $this->state(fn (): array => [
            'name' => $name,
            'short_name' => $shortName,
            'slug' => Str::slug($name),
        ]);
    }

    /** @param  list<string>  $aliases */
    public function aliases(array $aliases): static
    {
        return $this->state(fn (): array => ['aliases' => $aliases]);
    }
}
