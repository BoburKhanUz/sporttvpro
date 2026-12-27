<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

/**
 * Tarjima kalitlarining butunligi.
 *
 * ──────────────────── NEGA BU TEST BOR ────────────────────
 * Jonli sahifada topilgan xato: `__('Home')` kaliti IKKI XIL ma'noda
 * ishlatilardi —
 *   • navigatsiyada "bosh sahifa" (Bosh sahifa / Главная / Inicio / الرئيسية)
 *   • match kartochkasida "mezbon jamoa"
 * Natijada o'zbekcha sahifada jamoa nomi tagida "BOSH SAHIFA" deb yozilib
 * turardi. Inglizchada xato KO'RINMAYDI, chunki u yerda ikkala ma'no ham
 * bitta so'z — "Home". Ya'ni bu xatoni faqat boshqa tilga qaragan odam
 * sezadi, test esa uni har safar ushlaydi.
 *
 * Yechim: sport konteksti uchun alohida `match.home` / `match.away`
 * kalitlari. Terminlar haqiqiy sport manbalaridan olingan:
 *   ru — "хозяева"/"гости" (sports.ru), ar — "المضيف"/"الضيف" (ar.wikipedia),
 *   es — "local"/"visitante" (es.wikipedia), uz — "mezbon"/"mehmon".
 */
class TranslationKeyIntegrityTest extends TestCase
{
    /** Loyihadagi barcha tillar. */
    private const LOCALES = ['en', 'uz', 'ru', 'es', 'ar'];

    /**
     * Har bir tilda kutilayotgan ANIQ qiymatlar.
     *
     * Ataylab qattiq yozilgan: "bo'sh emas" tekshiruvi yetarli emas edi —
     * xatoning o'zi bo'sh emas, NOTO'G'RI qiymat edi.
     */
    private const EXPECTED = [
        'match.home' => [
            'en' => 'Home',
            'uz' => 'Mezbon',
            'ru' => 'Хозяева',
            'es' => 'Local',
            'ar' => 'المضيف',
        ],
        'match.away' => [
            'en' => 'Away',
            'uz' => 'Mehmon',
            'ru' => 'Гости',
            'es' => 'Visitante',
            'ar' => 'الضيف',
        ],
    ];

    /** @return array<string, mixed> */
    private function load(string $locale): array
    {
        $path = lang_path("{$locale}.json");

        $this->assertFileExists($path, "Til fayli yo'q: {$locale}.json");

        $data = json_decode((string) file_get_contents($path), true);

        $this->assertIsArray($data, "{$locale}.json buzuq JSON.");

        return $data;
    }

    public function test_sport_kaliti_har_bir_tilda_bor_va_togri(): void
    {
        foreach (self::EXPECTED as $key => $byLocale) {
            foreach (self::LOCALES as $locale) {
                $data = $this->load($locale);

                $this->assertArrayHasKey(
                    $key,
                    $data,
                    "{$locale}.json da '{$key}' yo'q — sahifada kalitning O'ZI ".
                    "('{$key}') chiqadi, chunki Laravel topilmagan kalitni shunday qaytaradi."
                );

                $this->assertSame(
                    $byLocale[$locale],
                    $data[$key],
                    "{$locale}.json dagi '{$key}' kutilgan qiymatga mos emas."
                );
            }
        }
    }

    /** `__()` haqiqatan shu qiymatni qaytaradimi (nuqtali kalit JSON'dan o'qiladi). */
    public function test_nuqtali_kalit_json_dan_oqiladi(): void
    {
        foreach (self::EXPECTED as $key => $byLocale) {
            foreach (self::LOCALES as $locale) {
                $this->app->setLocale($locale);
                Lang::setLocale($locale);

                $this->assertSame(
                    $byLocale[$locale],
                    __($key),
                    "__('{$key}') '{$locale}' tilida noto'g'ri qiymat qaytardi."
                );
            }
        }
    }

    /**
     * ASOSIY HIMOYA: sport konteksti navigatsiya kalitini QAYTA ISHLATMASLIGI
     * kerak.
     *
     * `__('Home')` navigatsiya uchun ("bosh sahifa") va u shunday qolishi
     * kerak. Lekin u match kartochkasiga yoki match sahifasiga QAYTIB
     * kelmasin — aynan shu xato bo'lgan edi.
     */
    public function test_sport_viewlari_navigatsiya_kalitini_ishlatmaydi(): void
    {
        $sportViews = [
            'resources/views/pages/home.blade.php',
            'resources/views/pages/match/show.blade.php',
            'resources/views/components/team-match-row.blade.php',
        ];

        foreach ($sportViews as $view) {
            $path = base_path($view);

            $this->assertFileExists($path);

            $source = (string) file_get_contents($path);

            foreach (["__('Home')", '__("Home")', "__('Away')", '__("Away")'] as $needle) {
                $this->assertStringNotContainsString(
                    $needle,
                    $source,
                    "{$view} da {$needle} ishlatilgan. Bu kalit navigatsiyada ".
                    "'bosh sahifa' ma'nosini bildiradi (uz: \"Bosh sahifa\", ru: \"Главная\"), ".
                    "jamoa yorlig'i uchun esa __('match.home') / __('match.away') kerak."
                );
            }
        }
    }

    /** Navigatsiya kaliti O'ZGARMAGAN bo'lishi kerak — u to'g'ri ishlayapti. */
    public function test_navigatsiya_kaliti_bosh_sahifani_bildiradi(): void
    {
        $this->assertSame('Bosh sahifa', $this->load('uz')['Home']);
        $this->assertSame('Главная', $this->load('ru')['Home']);
        $this->assertSame('Inicio', $this->load('es')['Home']);

        $header = (string) file_get_contents(base_path('resources/views/components/header.blade.php'));

        $this->assertStringContainsString(
            "__('Home')",
            $header,
            'Navigatsiyadagi "Home" kaliti ham almashtirilib yuborilgan — u yerda u TO\'G\'RI edi.'
        );
    }

    /* ───────────────── o'rin egallagichlar ───────────────── */

    /**
     * `:link` / `:strong` o'rin egallagichlari sahifaga SIZIB CHIQMASIN.
     *
     * JONLI SINOVDA TOPILGAN: `Translator::makeReplacements()` har bir
     * almashtirish kaliti oldiga `':'` ni O'ZI qo'shadi. Shuning uchun
     * `[':/link' => '</a>']` deb yozilsa Laravel `'::/link'` ni qidiradi va
     * hech qachon topmaydi — natijada `:/link` sahifada MATN bo'lib qoladi.
     * To'g'ri kalit — `'/link'`.
     *
     * Xato BARCHA tillarda bor edi (inglizcha ham), ya'ni uni til bilmaslik
     * emas, faqat sahifani ochib o'qish fosh qiladi.
     */
    public function test_orin_egallagich_kaliti_togri_yozilgan(): void
    {
        $views = [
            'resources/views/pages/static/privacy.blade.php',
            'resources/views/pages/static/dmca.blade.php',
            'resources/views/pages/static/terms.blade.php',
        ];

        foreach ($views as $view) {
            $source = (string) file_get_contents(base_path($view));

            foreach ([':/link', ':/strong'] as $wrong) {
                $this->assertStringNotContainsString(
                    "'{$wrong}' =>",
                    $source,
                    "{$view}: almashtirish kaliti '{$wrong}' deb yozilgan. Laravel kalit oldiga "
                    ."':' ni o'zi qo'shadi, ya'ni u '::{$wrong}' ni qidiradi va topmaydi — "
                    .'o\'rin egallagich sahifada matn bo\'lib qoladi. To\'g\'risi: \''
                    .ltrim($wrong, ':')."' => ...",
                );
            }
        }
    }

    /**
     * O'rin egallagich HTML tegiga aylanadigan joyda `{!! !!}` ishlatilsin.
     *
     * JONLI SINOVDA TOPILGAN: privacy sahifasida `{{ }}` turardi, shuning
     * uchun foydalanuvchi "We do <strong class="text-white">not</strong>
     * collect…" degan MATNNI ko'rardi — teg ekranlanib qolardi.
     */
    public function test_html_orin_egallagichi_ekranlanmaydi(): void
    {
        $views = [
            'resources/views/pages/static/privacy.blade.php',
            'resources/views/pages/static/dmca.blade.php',
            'resources/views/pages/static/terms.blade.php',
        ];

        foreach ($views as $view) {
            foreach (file(base_path($view)) as $i => $line) {
                $hasHtmlReplacement = str_contains($line, "'strong' =>") || str_contains($line, "'link' =>");

                if (! $hasHtmlReplacement) {
                    continue;
                }

                $this->assertStringContainsString(
                    '{!!',
                    $line,
                    "{$view}:".($i + 1).' — o\'rin egallagich HTML tegiga aylanadi, lekin satr '
                    .'`{{ }}` bilan chiqarilyapti. Natijada sahifada tegning O\'ZI matn bo\'lib '
                    .'ko\'rinadi. `{!! !!}` ishlating (mazmun qattiq yozilgan, foydalanuvchi '
                    .'kiritmasi yo\'q).',
                );
            }
        }
    }

    /**
     * Tarjimada o'rin egallagichlar manbadagi bilan BIR XIL bo'lsin.
     *
     * Tarjimon `:link` ni tushirib qoldirsa havola umuman hosil bo'lmaydi,
     * `:/link` ni tushirsa esa teg yopilmay butun sahifa qolgan qismi
     * havolaga aylanadi.
     */
    public function test_tarjimalarda_orin_egallagichlar_saqlangan(): void
    {
        // DIQQAT — bu yerda `\b` (so'z chegarasi) ISHLATILMAYDI. PCRE uni
        // BAYTLAR bo'yicha hisoblaydi: `:linkcontact` da keyingi belgi lotincha
        // 'c' bo'lgani uchun chegara YO'Q, `:linkконтактную` da esa kirillcha
        // harf bayt darajasida "so'z emas" sanalib chegara BOR deb topiladi.
        // Natijada bir xil tuzilishdagi ingliz va rus satrlari turlicha
        // o'qilardi. Shuning uchun oddiy, alifbodan mustaqil SANASH.
        $tokens = [':/link', ':link', ':/strong', ':strong'];

        foreach (self::LOCALES as $locale) {
            foreach ($this->load($locale) as $key => $value) {
                $key = (string) $key;

                if (! is_string($value) || ! str_contains($key, ':link') && ! str_contains($key, ':strong')) {
                    continue;
                }

                foreach ($tokens as $token) {
                    // `:link` ni sanashda `:/link` ni ikki marta hisoblamaslik
                    // uchun avval yopuvchi shaklni olib tashlaymiz.
                    $strip = static fn (string $s): string => $token[1] === '/'
                        ? $s
                        : str_replace('/'.ltrim($token, ':'), '', $s);

                    $this->assertSame(
                        substr_count($strip($key), $token),
                        substr_count($strip($value), $token),
                        "{$locale}.json: '{$token}' o'rin egallagichi soni manbaga mos emas — "
                        .'havola yoki teg buziladi.'."\n  kalit: ".mb_substr($key, 0, 70),
                    );
                }
            }
        }
    }

    /**
     * Ingliz BO'LMAGAN tillarda kalitlar to'plami bir xil bo'lsin.
     *
     * Topilmagan kalitni Laravel jimgina kalitning O'ZI bilan almashtiradi —
     * ya'ni yetishmayotgan tarjima xato bermaydi, sahifada shunchaki
     * inglizcha matn chiqadi. Buni faqat o'sha tilda o'qiydigan odam sezadi,
     * shuning uchun tekshiruv testga chiqarilgan.
     *
     * `en.json` ATAYLAB chetlab o'tiladi: JSON tarjimalarida kalitning o'zi
     * inglizcha matn, shuning uchun `en.json` da kalit bo'lmasligi mutlaqo
     * normal — natija baribir to'g'ri inglizcha satr bo'ladi. Shu sababli
     * etalon sifatida `en.json` emas, BARCHA tillarning birlashmasi olinadi.
     */
    public function test_ingliz_bolmagan_tillarda_kalitlar_toplami_bir_xil(): void
    {
        $others = array_values(array_diff(self::LOCALES, ['en']));

        $union = [];
        foreach ($others as $locale) {
            $union = array_merge($union, array_keys($this->load($locale)));
        }
        $union = array_values(array_unique($union));
        sort($union);

        foreach ($others as $locale) {
            $missing = array_values(array_diff($union, array_keys($this->load($locale))));
            sort($missing);

            $this->assertSame(
                [],
                $missing,
                "{$locale}.json da ".count($missing).' ta kalit yetishmaydi — '
                ."bu sahifalar '{$locale}' tilida INGLIZCHA chiqadi. Birinchilari: "
                .implode(' | ', array_slice($missing, 0, 5))
            );
        }
    }

    /** Tarjimasi unutilgan kalit xato bermaydi — sahifada jimgina inglizcha turadi. */
    public function test_ommaviy_sahifalardagi_har_bir_matn_tarjima_qilingan(): void
    {
        $keys = [];
        foreach (File::allFiles(resource_path('views')) as $file) {
            if (str_starts_with($file->getRelativePathname(), 'admin')) {
                continue;
            }
            preg_match_all("/__\(\s*'((?:[^'\\\\]|\\\\.)*)'/", $file->getContents(), $found);
            array_push($keys, ...array_map(fn ($key) => str_replace("\\'", "'", $key), $found[1]));
        }

        $this->assertGreaterThan(100, count(array_unique($keys)));
        foreach (['uz', 'ru', 'es', 'ar'] as $locale) {
            $this->assertSame([], array_values(array_diff(array_unique($keys), array_keys($this->load($locale)))), $locale);
        }
    }
}
