<?php

namespace Tests\Unit\SportsData;

use App\Services\SportsData\DTO\MatchDetailData;
use PHPUnit\Framework\TestCase;

/**
 * Voqealar lentasi va translyatsiya ro'yxatining normallashtirilishi.
 *
 * Kirish ma'lumoti ESPN `summary?event=` javobidan OLINGAN haqiqiy shakl
 * (Fulham–Brentford, 2026-12-12). Tarmoqqa chiqilmaydi.
 *
 * NEGA BU TESTLAR BOR: shablon xom ESPN tuzilmasini bilmasligi kerak,
 * shuning uchun butun mantiq DTO da. Agar ESPN maydon nomini o'zgartirsa
 * (`type.text` → boshqa narsa), bu testlar qizaradi — sahifa emas.
 */
class MatchTimelineTest extends TestCase
{
    /** ESPN `keyEvents[]` ning haqiqiy shakli — qisqartirilgan. */
    private function events(): array
    {
        return [
            ['id' => '1', 'type' => ['text' => 'Kickoff'], 'clock' => ['displayValue' => ''], 'scoringPlay' => false],
            [
                'id' => '2',
                'type' => ['text' => 'Goal'],
                'shortText' => 'Jaidon Anthony Goal',
                'clock' => ['displayValue' => "5'"],
                'scoringPlay' => true,
                'team' => ['displayName' => 'Brentford'],
                'participants' => [['athlete' => ['displayName' => 'Jaidon Anthony']]],
            ],
            ['id' => '3', 'type' => ['text' => 'Start Delay'], 'clock' => ['displayValue' => "7'"]],
            ['id' => '4', 'type' => ['text' => 'End Delay'], 'clock' => ['displayValue' => "8'"]],
            [
                'id' => '5',
                'type' => ['text' => 'Yellow Card'],
                'shortText' => 'Jorge Cuenca Yellow Card',
                'clock' => ['displayValue' => "9'"],
                'scoringPlay' => false,
                'team' => ['displayName' => 'Fulham'],
                'participants' => [['athlete' => ['displayName' => 'Jorge Cuenca']]],
            ],
            [
                'id' => '6',
                'type' => ['text' => 'Substitution'],
                'clock' => ['displayValue' => "60'"],
                'scoringPlay' => false,
                'team' => ['displayName' => 'Fulham'],
                'participants' => [
                    ['athlete' => ['displayName' => 'Player In']],
                    ['athlete' => ['displayName' => 'Player Out']],
                ],
            ],
        ];
    }

    private function data(array $overrides = []): MatchDetailData
    {
        return MatchDetailData::fromArray(array_merge([
            'events' => $this->events(),
            'broadcasts' => [],
        ], $overrides));
    }

    /* ───────────────── lenta ───────────────── */

    /**
     * Texnik shovqin ("Start Delay" / "End Delay") lentaga TUSHMASLIGI
     * kerak — jonli o'yinda ular 12 tagacha bo'lib, lentani bosib ketadi.
     */
    public function test_texnik_shovqin_olib_tashlanadi(): void
    {
        $timeline = $this->data()->timeline();

        $this->assertCount(4, $timeline, 'Shovqin yozuvlari ham lentaga tushib qolgan.');

        foreach ($timeline as $row) {
            $this->assertStringNotContainsStringIgnoringCase('delay', $row['title']);
        }
    }

    public function test_gol_togri_ajratiladi(): void
    {
        $goal = collect($this->data()->timeline())->firstWhere('type', 'goal');

        $this->assertNotNull($goal, 'Gol topilmadi.');
        $this->assertSame("5'", $goal['minute']);
        $this->assertSame('Jaidon Anthony Goal', $goal['title']);
        $this->assertSame('Brentford', $goal['team']);
        $this->assertSame(['Jaidon Anthony'], $goal['players']);
        $this->assertTrue($goal['highlight'], 'Gol ajralib turishi kerak edi.');
        $this->assertSame('fa-futbol', $goal['icon']);
    }

    public function test_kartochka_va_almashtirish_ajratiladi(): void
    {
        $timeline = collect($this->data()->timeline());

        $card = $timeline->firstWhere('type', 'yellow-card');
        $this->assertNotNull($card);
        $this->assertSame('Fulham', $card['team']);
        $this->assertFalse($card['highlight'], 'Sariq kartochka ajralib turmasligi kerak.');

        $sub = $timeline->firstWhere('type', 'substitution');
        $this->assertNotNull($sub);
        $this->assertSame(['Player In', 'Player Out'], $sub['players']);
    }

    /**
     * Tur ESPN MATNIGA emas, mazmunga qarab aniqlanadi.
     *
     * Shablondagi rang va ikonka shu turga bog'langan, shuning uchun
     * manba so'zni o'zgartirsa ham ko'rinish buzilmasligi kerak.
     */
    public function test_turlar_matn_variantlaridan_qatiy_nazar_aniqlanadi(): void
    {
        $cases = [
            ['Goal - Volley', false, 'goal'],
            ['Own Goal', false, 'own-goal'],
            ['Penalty - Missed', false, 'penalty-miss'],
            ['Red Card', false, 'red-card'],
            ['Halftime', false, 'halftime'],
            // `scoringPlay` bayrog'i matn tanilmasa ham golni belgilaydi.
            ['Some New Scoring Thing', true, 'goal'],
        ];

        foreach ($cases as [$text, $scoring, $expected]) {
            $timeline = $this->data(['events' => [[
                'type' => ['text' => $text],
                'clock' => ['displayValue' => "10'"],
                'scoringPlay' => $scoring,
            ]]])->timeline();

            $this->assertSame($expected, $timeline[0]['type'], "Noto'g'ri tur: {$text}");
        }
    }

    public function test_bosh_events_bosh_lenta_beradi(): void
    {
        $this->assertSame([], $this->data(['events' => []])->timeline());
    }

    /** Buzuq yozuv butun lentani yiqitmasligi kerak. */
    public function test_buzuq_yozuv_otkazib_yuboriladi(): void
    {
        $timeline = $this->data(['events' => [
            'buzuq satr',
            ['type' => ['text' => '']],
            ['type' => ['text' => 'Goal'], 'clock' => ['displayValue' => "1'"], 'scoringPlay' => true],
        ]])->timeline();

        $this->assertCount(1, $timeline);
        $this->assertSame('goal', $timeline[0]['type']);
    }

    /* ───────────────── translyatsiyalar ───────────────── */

    public function test_translyatsiya_nom_boyicha_birlashtiriladi(): void
    {
        $list = $this->data(['broadcasts' => [
            ['media' => ['name' => 'Peacock'], 'region' => 'us', 'type' => ['longName' => 'Streaming']],
            ['media' => ['name' => 'Peacock'], 'region' => 'ca', 'type' => ['longName' => 'Streaming']],
            ['media' => ['shortName' => 'Sky Sports'], 'region' => 'gb'],
        ]])->broadcastList();

        $this->assertCount(2, $list, 'Bir xil kanal ikki marta ko\'rsatildi.');

        $peacock = collect($list)->firstWhere('name', 'Peacock');
        $this->assertSame(['US', 'CA'], $peacock['countries']);
        $this->assertSame('Streaming', $peacock['type']);

        $this->assertSame('Sky Sports', $list[1]['name']);
    }

    public function test_nomsiz_translyatsiya_otkazib_yuboriladi(): void
    {
        $list = $this->data(['broadcasts' => [
            ['media' => ['name' => '']],
            ['region' => 'us'],
            ['media' => ['callLetters' => 'ESPN']],
        ]])->broadcastList();

        $this->assertCount(1, $list);
        $this->assertSame('ESPN', $list[0]['name']);
    }

    public function test_bosh_broadcasts_bosh_royxat_beradi(): void
    {
        $this->assertSame([], $this->data(['broadcasts' => []])->broadcastList());
    }
}
