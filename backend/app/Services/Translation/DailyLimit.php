<?php

namespace App\Services\Translation;

use App\Models\NewsImport;

/**
 * Kuniga nechta maqola tarjima qilinadi — xarajatning qat'iy chegarasi.
 *
 * Hisob KESHDA emas, `news_imports` dan: `cache:clear` chegarani nolga qaytarib,
 * bir kunda ikki kunlik pul sarflatib yuborardi.
 */
final class DailyLimit
{
    /** Chegara yo'q bo'lsa null (0 qo'yilgan yoki lokal model — u tekin). */
    public static function max(): ?int
    {
        $limit = (int) config('translation.daily_limit', 0);

        return $limit > 0 && config('translation.driver') !== 'local' ? $limit : null;
    }

    /** Bugun (UTC) tarjimaga olingan maqolalar, hozir ishlayotganlari bilan. */
    public static function used(): int
    {
        return NewsImport::whereIn('status', ['processing', 'completed', 'failed'])
            ->where('updated_at', '>=', now()->startOfDay())
            ->count();
    }

    /**
     * Yana nechta olish mumkin; null — cheklanmagan.
     *
     * @param  bool  $spread  Kunga teng taqsimlash: aks holda chegara tunda tugab,
     *                        kunduzgi yangiliklar ertagacha kutardi.
     */
    public static function remaining(bool $spread = false): ?int
    {
        $max = self::max();

        if ($max === null) {
            return null;
        }

        $allowed = $spread ? (int) ceil($max * (now()->hour + 1) / 24) : $max;

        return max(0, $allowed - self::used());
    }
}
