<?php

namespace Tests\Feature;

use App\Models\SportMatch;
use App\Models\Team;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * O'yin vaqti tashrifchining O'Z mintaqasida ko'rsatiladi.
 *
 * ──────────────────── NIMANI HIMOYA QILADI ────────────────────
 * `kickoff_at` bazada UTC'da saqlanadi va ilgari ekranga SHUNDAYLIGICHA
 * chiqardi. 16 ta ko'rsatish joyidan faqat 2 tasida "UTC" yozuvi bor edi —
 * qolganida shunchaki "00:30". Natijada vaqt BIRORTA HAM tashrifchi uchun
 * to'g'ri emasdi: 00:30 UTC Toshkentda 05:30, Moskvada 03:30.
 *
 * Shu testlar ikki narsani qo'riqlaydi:
 *   1. Shablonlarda XOM `kickoff_at->format()` QAYTIB PAYDO BO'LMASIN —
 *      aks holda yangi sahifa yana belgisiz UTC ko'rsatadi.
 *   2. JS o'chiq bo'lsa ham matn YO'LDAN OZDIRMASIN: "UTC" yozuvi qolsin.
 *
 * O'girishning o'zi brauzerda (`resources/js/local-time.js`), chunki
 * sahifalar kesh'lanadi — serverda o'girsak keshni mintaqa bo'yicha
 * bo'lishga to'g'ri kelardi. TIL ≠ MINTAQA: rus tilida o'qiydigan
 * toshkentlik `ru` locale'da, lekin UTC+5 da; shuning uchun mintaqa
 * `Intl` orqali operatsion tizimdan olinadi, locale'dan emas.
 */
class LocalTimeComponentTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Shablonlarda xom `kickoff_at->format()` qolmasligi kerak.
     *
     * Bu test butun himoyaning poydevori: bitta shablon komponentdan
     * chetlab o'tsa, o'sha sahifada vaqt yana belgisiz UTC bo'lib qoladi
     * va buni ko'z bilan sezish qiyin.
     */
    public function test_shablonlarda_xom_format_qolmagan(): void
    {
        $offenders = [];

        foreach ([resource_path('views/pages'), resource_path('views/components')] as $dir) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir));

            foreach ($files as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                // Admin paneli ataylab chetda: u yerda vaqt UTC'da
                // tahrirlanadi va mahalliylashtirish chalkashlik keltiradi.
                if (str_contains($file->getPathname(), '/admin/')) {
                    continue;
                }

                $contents = (string) file_get_contents($file->getPathname());

                if (preg_match('/kickoff_at->format\(/', $contents)) {
                    $offenders[] = str_replace(resource_path('views/'), '', $file->getPathname());
                }
            }
        }

        $this->assertSame([], $offenders, implode("\n", [
            'Quyidagi shablonlar vaqtni XOM `kickoff_at->format()` bilan chiqaryapti.',
            "Ular tashrifchiga belgisiz UTC ko'rsatadi — <x-local-time> ishlating:",
            ...array_map(fn ($f) => "  · {$f}", $offenders),
        ]));
    }

    /** Komponent `<time datetime>` ni ISO8601 da beradi — JS shuni o'qiydi. */
    public function test_komponent_iso8601_datetime_beradi(): void
    {
        $at = now()->setTimezone('UTC')->setDate(2026, 12, 24)->setTime(0, 30);

        $html = $this->blade('<x-local-time :at="$at" variant="time" />', ['at' => $at]);

        $html->assertSee('datetime="'.$at->toIso8601String().'"', false);
        $html->assertSee('data-local-time="time"', false);
    }

    /**
     * JS o'chiq bo'lsa zaxira matn "UTC" yozuvi BILAN qolishi shart.
     *
     * Belgisiz "00:30" — yo'ldan ozdiruvchi: foydalanuvchi uni o'z vaqti
     * deb o'qiydi. "00:30 UTC" esa to'g'ri, shunchaki o'girilmagan.
     */
    public function test_js_siz_zaxira_matnda_utc_yozuvi_bor(): void
    {
        $at = now()->setTimezone('UTC')->setTime(0, 30);

        $this->blade('<x-local-time :at="$at" variant="time" />', ['at' => $at])
            ->assertSee('00:30 UTC');

        $this->blade('<x-local-time :at="$at" variant="datetime-short" />', ['at' => $at])
            ->assertSee('UTC');
    }

    /** Sana variantlarida UTC yozuvi KERAK EMAS — sana mintaqadan deyarli mustaqil. */
    public function test_sana_variantlari_utc_yozuvisiz(): void
    {
        $at = now()->setTimezone('UTC')->setDate(2026, 12, 24)->setTime(12, 0);

        $this->blade('<x-local-time :at="$at" variant="date" />', ['at' => $at])
            ->assertSee('Dec 24, 2026')
            ->assertDontSee('UTC');
    }

    /** Haqiqiy sahifada komponent chiqadimi. */
    public function test_oyinlar_sahifasida_komponent_chiqadi(): void
    {
        $this->seed(LanguageSeeder::class);

        SportMatch::create([
            'home_team_id' => Team::factory()->named('Arsenal')->create()->id,
            'away_team_id' => Team::factory()->named('Chelsea')->create()->id,
            'slug' => 'arsenal-vs-chelsea',
            'kickoff_at' => now()->addDay()->setTime(0, 30),
            'status' => 'scheduled',
        ]);

        $html = $this->get('/en/matches')->assertOk()->getContent();

        $this->assertStringContainsString('data-local-time', $html);
        $this->assertStringContainsString('UTC', $html, 'Zaxira matnda UTC yozuvi yo\'q.');
    }

    /** Noma'lum variant yiqitmasligi kerak — vaqt variantiga tushsin. */
    public function test_nomalum_variant_vaqtga_tushadi(): void
    {
        $at = now()->setTimezone('UTC')->setTime(9, 5);

        $this->blade('<x-local-time :at="$at" variant="allaqanday" />', ['at' => $at])
            ->assertSee('09:05 UTC');
    }
}
