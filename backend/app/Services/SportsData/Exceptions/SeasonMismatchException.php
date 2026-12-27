<?php

namespace App\Services\SportsData\Exceptions;

/**
 * Manba biz so'ragan mavsumni emas, BOSHQASINI qaytardi.
 *
 * NEGA ALOHIDA KLASS: manba buzilmagan, zaxira hisobga tushish kerak emas —
 * shunchaki yangi mavsum boshlangan. ESPN parametrsiz so'rovga doim o'zining
 * joriy mavsumini beradi; tekshirmasak, yangi mavsum jadvali eski mavsum
 * nomi ostida yozilib, o'tgan yil yakunini butunlay o'chirib yuborardi.
 */
class SeasonMismatchException extends ProviderException
{
    public string $expected = '';

    public string $actual = '';

    /** Ikkala mavsum ham League::$current_season formatida ("2026-2027" yoki "2026"). */
    public static function make(string $expected, string $actual, string $url = ''): static
    {
        $exception = new static(
            "Manba boshqa mavsum jadvalini qaytardi: so'ralgan {$expected}, kelgan {$actual}",
            ['url' => $url, 'expected' => $expected, 'actual' => $actual, 'reason' => 'season_mismatch'],
        );

        $exception->expected = $expected;
        $exception->actual = $actual;

        return $exception;
    }

    /** Manbadagi mavsum biznikidan yangimi (ya'ni almashtirish vaqti keldimi). */
    public function sourceIsNewer(): bool
    {
        return (int) substr($this->actual, 0, 4) > (int) substr($this->expected, 0, 4);
    }
}
