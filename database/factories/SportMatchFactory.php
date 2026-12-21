<?php

namespace Database\Factories;

use App\Models\League;
use App\Models\SportMatch;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * `matches` jadvali o'tish davrida: FK ustunlar (home_team_id/away_team_id/
 * league_id) ham, ESKI matn ustunlar (home_team/away_team/league/score) ham bor.
 * Matn ustunlari NOT NULL, shuning uchun factory ikkalasini ham BIR XIL
 * qiymat bilan to'ldiradi — aks holda `displayHomeTeam()` fallback'i testda
 * boshqa nom qaytarib adashtirardi.
 *
 * `slug` ATAYIN berilmaydi — SportMatch::booted() uni jamoa nomlaridan yasaydi.
 *
 * @extends Factory<SportMatch>
 */
class SportMatchFactory extends Factory
{
    protected $model = SportMatch::class;

    /**
     * Sukut: TUGAGAN o'yin, hisobi to'ldirilgan — ya'ni ComputedProvider
     * jadvalga qo'shadigan holat.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $homeScore = fake()->numberBetween(0, 4);
        $awayScore = fake()->numberBetween(0, 4);

        return [
            'external_id' => null,
            'sports_category_id' => null,
            'channel_id' => null,
            'league_id' => League::factory(),
            'home_team_id' => Team::factory(),
            'away_team_id' => Team::factory(),

            // Eski matn ustunlari — FK allaqachon id'ga aylangan bo'ladi,
            // shuning uchun closure ichida nomni o'qiy olamiz.
            'home_team' => fn (array $attrs): string => $this->teamName($attrs['home_team_id'] ?? null),
            'away_team' => fn (array $attrs): string => $this->teamName($attrs['away_team_id'] ?? null),
            'home_team_logo' => null,
            'away_team_logo' => null,
            'league' => fn (array $attrs): ?string => $attrs['league_id']
                ? League::find($attrs['league_id'])?->name
                : null,
            'league_logo' => null,

            'venue' => null,
            'kickoff_at' => fake()->dateTimeBetween('-60 days', '-1 day'),
            'status' => 'finished',
            'score' => $homeScore.'-'.$awayScore,
            'home_score' => $homeScore,
            'away_score' => $awayScore,
            'season' => '2026-2027',
            'round' => null,
            'minute' => null,

            'description' => null,
            'meta_title' => null,
            'meta_description' => null,
            'is_featured' => false,
        ];
    }

    /** Ikkala jamoani ham FK va matn ustunlariga bir vaqtda o'rnatadi. */
    public function between(Team $home, Team $away): static
    {
        return $this->state(fn (): array => [
            'home_team_id' => $home->getKey(),
            'away_team_id' => $away->getKey(),
            'home_team' => $home->name,
            'away_team' => $away->name,
            'home_team_logo' => $home->logo,
            'away_team_logo' => $away->logo,
        ]);
    }

    /** Ligani FK va matn ustuniga o'rnatadi; mavsumni ham moslashtiradi. */
    public function inLeague(League $league, ?string $season = null): static
    {
        return $this->state(fn (): array => [
            'league_id' => $league->getKey(),
            'league' => $league->name,
            'sports_category_id' => $league->sports_category_id,
            'season' => $season ?? $league->current_season ?? '2026-2027',
        ]);
    }

    /** Tugagan o'yin, aniq hisob bilan. */
    public function finished(int $homeScore, int $awayScore): static
    {
        return $this->state(fn (): array => [
            'status' => 'finished',
            'home_score' => $homeScore,
            'away_score' => $awayScore,
            'score' => $homeScore.'-'.$awayScore,
            'minute' => null,
        ]);
    }

    /** Hali o'ynalmagan o'yin — hisob YO'Q. */
    public function scheduled(): static
    {
        return $this->state(fn (): array => [
            'status' => 'scheduled',
            'home_score' => null,
            'away_score' => null,
            'score' => null,
            'minute' => null,
            'kickoff_at' => fake()->dateTimeBetween('+1 day', '+30 days'),
        ]);
    }

    /** Jonli o'yin — hisobi BOR, lekin jadvalga kirmasligi kerak. */
    public function live(int $homeScore, int $awayScore, int $minute = 57): static
    {
        return $this->state(fn (): array => [
            'status' => 'live',
            'home_score' => $homeScore,
            'away_score' => $awayScore,
            'score' => $homeScore.'-'.$awayScore,
            'minute' => $minute,
            'kickoff_at' => now()->subHour(),
        ]);
    }

    /** Hisobi faqat ESKI matn ustunida ("2-1") — o'tish davri holati. */
    public function legacyScore(string $score): static
    {
        return $this->state(fn (): array => [
            'status' => 'finished',
            'home_score' => null,
            'away_score' => null,
            'score' => $score,
        ]);
    }

    /** Hisobsiz tugagan o'yin — ma'lumot to'liq emas, jadvalga kirmaydi. */
    public function finishedWithoutScore(): static
    {
        return $this->state(fn (): array => [
            'status' => 'finished',
            'home_score' => null,
            'away_score' => null,
            'score' => null,
        ]);
    }

    public function at(string $kickoffAt): static
    {
        return $this->state(fn (): array => ['kickoff_at' => $kickoffAt]);
    }

    private function teamName(int|string|null $teamId): string
    {
        if ($teamId === null) {
            return fake()->unique()->city();
        }

        return Team::find($teamId)?->name ?? fake()->unique()->city();
    }
}
