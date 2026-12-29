<?php

namespace App\Support;

/**
 * Logoni ko'rsatiladigan o'lchamiga yaqin variantda so'raydi.
 *
 * ESPN logolari 500×500 px. Jadvalda ular 20 px joyda turadi: bitta jadval
 * sahifasi shu sababdan 2 MB edi. ESPN'ning o'z kichraytirgichi (`combiner`)
 * o'sha hostda, ya'ni yangi tashqi bog'liqlik qo'shilmaydi.
 */
class LogoUrl
{
    /** @param  int  $display  Ekrandagi eng katta tomoni, CSS pikselda. */
    public static function at(?string $url, int $display): ?string
    {
        if ($url === null || preg_match('~^https://a\.espncdn\.com(/i/[\w./-]+\.png)$~', $url, $m) !== 1) {
            return $url;
        }

        // Faqat ikki o'lcham: bitta logo har sahifada boshqa manzil bo'lsa,
        // brauzer keshi ishlamay qoladi. Ikki baravar — zich ekranlar uchun.
        $px = $display <= 40 ? 80 : 160;

        return "https://a.espncdn.com/combiner/i?img={$m[1]}&w={$px}&h={$px}";
    }
}
