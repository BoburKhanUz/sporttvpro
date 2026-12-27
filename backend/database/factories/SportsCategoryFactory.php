<?php

namespace Database\Factories;

use App\Models\SportsCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * DIQQAT: `SportsCategory::$name` accessor'i __() orqali tarjima qiladi, model
 * esa slug'ni SHU accessor'dan yasaydi. Shuning uchun factory slug'ni ATAYIN
 * o'zi beradi — aks holda slug joriy tilga bog'lanib qolardi.
 *
 * @extends Factory<SportsCategory>
 */
class SportsCategoryFactory extends Factory
{
    protected $model = SportsCategory::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->words(2, true));

        return [
            'slug' => Str::slug($name),
            'name' => $name,
            'icon' => null,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    /**
     * Futbol — `config('sports_data.sport_keys')` da 1-ID shu sportga tegishli,
     * ya'ni ComputedProvider 3/1/0 ochko qoidasini oladi.
     */
    public function football(): static
    {
        return $this->state(fn (): array => [
            'slug' => 'football',
            'name' => 'Football',
            'icon' => 'football',
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
