<?php

namespace Tests\Feature;

use App\Models\SportMatch;
use App\Services\Live\LiveScoreboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Skorbord so'rovi faqat MAVJUD ustunlarni so'rashi kerak.
 *
 * SQLite `"yo'q_ustun"` ni satr deb qabul qiladi va xato bermaydi, Postgres
 * esa so'rovni yiqitadi. `homeTeam:id,...,logo_url` (accessor!) aynan shunday
 * o'tib ketgan: testlar yashil, production'da jonli o'yin paytida bosh sahifa
 * 500. Shu sabab natijani emas, SO'ROVDAGI USTUN NOMLARINI tekshiramiz.
 */
class ColumnSelectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_skorbord_faqat_mavjud_ustunlarni_soraydi(): void
    {
        SportMatch::factory()->live(1, 0)->create();

        DB::enableQueryLog();
        app(LiveScoreboard::class)->refresh();

        $checked = 0;
        foreach (DB::getQueryLog() as $query) {
            if (! preg_match('/^select (.+?) from "(teams|leagues)"/', $query['query'], $m)) {
                continue;
            }

            foreach (explode(', ', $m[1]) as $column) {
                $name = trim($column, '"');
                $this->assertTrue(Schema::hasColumn($m[2], $name), "{$m[2]}.{$name} ustuni yo'q — Postgres'da 500.");
                $checked++;
            }
        }

        $this->assertGreaterThan(0, $checked, 'Hech qanday so\'rov tekshirilmadi — test ma\'nosiz.');
    }
}
