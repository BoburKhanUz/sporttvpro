<?php

namespace App\Services\SportsData;

use App\Models\League;
use App\Models\SportMatch;
use App\Models\Team;
use Illuminate\Validation\ValidationException;

/**
 * Tashqi so'rovdagi jamoa/liga NOMLARINI FK larga aylantiradi.
 *
 * ──────────────────── NEGA KERAK ────────────────────
 * `POST /api/v1/matches` tarixan `home_team` ni MATN sifatida qabul
 * qiladi va u to'g'ridan-to'g'ri `matches.home_team` ustuniga yozilardi.
 * 5.7 bo'yicha o'sha matn ustunlari olib tashlanadi, lekin API shartnomasi
 * BUZILMASLIGI kerak (CLAUDE.md: eski API orqaga moslik uchun ishlaydi).
 *
 * Yechim: API hamon nom qabul qiladi, lekin bu qatlam uni `teams` va
 * `leagues` yozuvlariga bog'laydi.
 *
 * ──────────────── TOPILMASA — XATO, JIM EMAS ────────────────
 * Jamoa topilmasa `422` qaytariladi va QAYSI nom tanilmagani aytiladi.
 * Avtomatik yaratmaymiz: tashqi API'dan kelgan har xil yozilish
 * ("Arsenal", "Arsenal FC", "arsenal") `teams` jadvalini uchta alohida
 * jamoa bilan to'ldirib yuborardi va keyin uni qo'lda tozalashga to'g'ri
 * kelardi.
 *
 * Bu XULQ O'ZGARISHI va u ataylab: ilgari noto'g'ri yozilgan nom
 * shunchaki matn bo'lib saqlanaverardi — ya'ni o'yin bazada bor-u,
 * birorta jamoa sahifasiga bog'lanmasdi va buni hech kim sezmasdi.
 * Endi xato darhol ko'rinadi.
 */
class MatchInputResolver
{
    /**
     * Nomlarni FK larga aylantiradi.
     *
     * Kirish massivida `home_team` / `away_team` / `league` bo'lsa, ular
     * mos `*_id` kalitlariga almashtiriladi. Nom maydonlari natijada
     * QOLDIRILADI — chaqiruvchi ularni o'zi hal qiladi (o'tish davrida
     * eski ustunlar hali to'ldirilishi mumkin).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function resolve(array $input, ?SportMatch $existing = null): array
    {
        $sportId = $input['sports_category_id']
            ?? $existing?->sports_category_id;

        foreach (['home_team' => 'home_team_id', 'away_team' => 'away_team_id'] as $nameKey => $idKey) {
            if (! array_key_exists($nameKey, $input)) {
                continue;
            }

            $name = trim((string) $input[$nameKey]);

            if ($name === '') {
                continue;
            }

            $team = Team::matchByName($name, $sportId);

            if ($team === null) {
                throw ValidationException::withMessages([
                    $nameKey => [
                        "Jamoa topilmadi: «{$name}». ".
                        'Avval uni admin paneldan qo\'shing yoki mavjud jamoaga alias sifatida biriktiring.',
                    ],
                ]);
            }

            $input[$idKey] = $team->getKey();
        }

        if (array_key_exists('league', $input)) {
            $leagueName = trim((string) $input['league']);

            if ($leagueName !== '') {
                $league = $this->matchLeague($leagueName, $sportId);

                if ($league === null) {
                    throw ValidationException::withMessages([
                        'league' => [
                            "Liga topilmadi: «{$leagueName}». ".
                            'Avval uni admin paneldan qo\'shing yoki mavjud ligaga alias sifatida biriktiring.',
                        ],
                    ]);
                }

                $input['league_id'] = $league->getKey();
            }
        }

        // "2-1" matnini sonlarga ajratamiz — `score` ustuni ketganda ham
        // API shu formatni qabul qilaverishi kerak.
        if (array_key_exists('score', $input) && filled($input['score'])) {
            [$home, $away] = $this->parseScore((string) $input['score']);

            if ($home !== null) {
                $input['home_score'] = $home;
                $input['away_score'] = $away;
            }
        }

        return $input;
    }

    /**
     * Liga nomi bo'yicha qidiradi: aniq nom, qisqa nom, keyin `aliases`.
     *
     * `Team::matchByName()` bilan bir xil mantiq — ligada ham `aliases`
     * bor (2026-12-23 da qo'shilgan).
     */
    private function matchLeague(string $name, ?int $sportId): ?League
    {
        return League::query()
            ->when($sportId !== null, fn ($q) => $q->where('sports_category_id', $sportId))
            ->where(function ($q) use ($name) {
                $q->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                    ->orWhereRaw('LOWER(short_name) = ?', [mb_strtolower($name)])
                    // Postgres jsonb: massiv ichida qiymat bormi.
                    ->orWhereJsonContains('aliases', $name);
            })
            ->first();
    }

    /**
     * "2-1", "2 : 1", "115 - 122" → [2, 1].
     *
     * @return array{0: ?int, 1: ?int}
     */
    private function parseScore(string $score): array
    {
        if (! preg_match('/(\d+)\D+(\d+)/', $score, $m)) {
            return [null, null];
        }

        return [(int) $m[1], (int) $m[2]];
    }
}
