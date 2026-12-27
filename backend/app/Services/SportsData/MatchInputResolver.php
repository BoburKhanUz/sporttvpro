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
 * `POST /api/v1/matches` tarixan `home_team`, `league` va `score` ni MATN
 * sifatida qabul qiladi. Bazada bunday ustunlar endi yo'q (ROADMAP 5.7),
 * lekin API shartnomasi BUZILMASLIGI kerak.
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
     * mos `*_id` kalitlariga, `score` esa `home_score`/`away_score` ga
     * almashtiriladi. Matn kalitlari natijadan OLIB TASHLANADI — ular ustun
     * emas va modelga berilsa jimgina tashlab yuborilardi.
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

            // `league: null` — ligani olib tashlash so'rovi. Ilgari u matn
            // ustunini tozalardi; e'tiborsiz qoldirsak 200 qaytib, hech narsa
            // o'zgarmasdi.
            if ($leagueName === '') {
                $input['league_id'] = null;
            } else {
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

        if (array_key_exists('score', $input)) {
            [$input['home_score'], $input['away_score']] = $this->parseScore($input['score']);
        }

        return array_diff_key($input, array_flip(['home_team', 'away_team', 'league', 'score']));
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
     * "2-1", "2 : 1", "115 - 122" → [2, 1]. Bo'sh qiymat hisobni tozalaydi.
     *
     * Tanilmagan matn ("TBD") ilgari `score` ustunida saqlanib qolardi. Endi uni
     * qo'yadigan joy yo'q — e'tiborsiz qoldirish o'rniga 422 beramiz.
     *
     * @return array{0: ?int, 1: ?int}
     *
     * @throws ValidationException
     */
    private function parseScore(?string $score): array
    {
        if (blank($score)) {
            return [null, null];
        }

        // 255 — ustun unsignedTinyInteger, admin formasidagi chegara bilan bir xil
        if (! preg_match('/(\d+)\D+(\d+)/', $score, $m) || max((int) $m[1], (int) $m[2]) > 255) {
            throw ValidationException::withMessages([
                'score' => ["Hisob tanilmadi: «{$score}». Kutilgan ko'rinish: 2-1."],
            ]);
        }

        return [(int) $m[1], (int) $m[2]];
    }
}
