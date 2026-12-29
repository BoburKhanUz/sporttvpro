<?php

namespace App\Support;

/**
 * ISO 3166-1 alpha-2 davlat kodlari.
 *
 * Ro'yxatsiz noto'g'ri yozilgan kod ("UZB", "UK") xato bermasdi: reklama yo hech
 * kimga chiqmasdi, yo hamma davlatga ochilib ketardi.
 */
final class CountryCodes
{
    private const ALL = 'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ '
        .'CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR '
        .'GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP '
        .'KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ '
        .'NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW '
        .'SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ '
        // XK (Kosovo) rasmiy ro'yxatda yo'q, lekin Cloudflare aynan shuni yuboradi.
        .'UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS XK YE YT ZA ZM ZW';

    /** Yaroqli kod yoki null. Cloudflare'ning XX (noma'lum) va T1 (Tor) qiymatlari ham null. */
    public static function normalize(?string $code): ?string
    {
        $code = strtoupper(trim((string) $code));

        return strlen($code) === 2 && str_contains(' '.self::ALL.' ', " {$code} ") ? $code : null;
    }

    /**
     * Admin yozgan matnni kodlarga ajratadi: vergul, probel, nuqta-vergul yoki yangi qator.
     *
     * @return array{0: list<string>, 1: list<string>} [yaroqli kodlar, tushunilmagan so'zlar]
     */
    public static function parse(?string $input): array
    {
        $valid = $unknown = [];

        foreach (preg_split('/[\s,;]+/u', (string) $input, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            // "UK" ni hamma yozadi, ISO kodi esa GB.
            $code = self::normalize(strtoupper($word) === 'UK' ? 'GB' : $word);
            $code === null ? $unknown[] = $word : $valid[] = $code;
        }

        return [array_values(array_unique($valid)), $unknown];
    }
}
