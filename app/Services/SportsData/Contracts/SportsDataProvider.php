<?php

namespace App\Services\SportsData\Contracts;

use App\Models\League;
use App\Models\SportMatch;
use App\Services\SportsData\DTO\FixtureData;
use App\Services\SportsData\DTO\MatchDetailData;
use App\Services\SportsData\DTO\StandingRow;
use App\Services\SportsData\Exceptions\ProviderException;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * Sport ma'lumotlari manbai uchun yagona shartnoma (ESPN, Wikipedia,
 * ComputedProvider, TheSportsDB...).
 *
 * ASOSIY QOIDA: controller va view HECH QACHON provider'ga to'g'ridan-to'g'ri
 * bog'lanmaydi va xom JSON ko'rmaydi — faqat DTO'larni ko'radi. Shunda manba
 * o'zgarganda (ESPN formatni o'zgartirsa, kalit o'lsa) faqat driver almashadi,
 * qolgan kod tegmaydi.
 *
 * XATONI YUTMANG: `catch { return []; }` — taqiqlangan naqsh. Tarmoq/parse
 * xatosida ProviderException otilsin. Bo'sh Collection FAQAT "manba haqiqatan
 * ham bo'sh javob berdi" degani bo'lsin — aks holda sinxron komandasi bazadagi
 * haqiqiy jadvalni eskirgan deb hisoblab o'chirib yuborishi mumkin.
 */
interface SportsDataProvider
{
    /**
     * Liganing turnir jadvali.
     *
     * $season — League::$current_season formatida ("2026-2027" yoki "2026");
     * driver uni o'z manbasining formatiga o'zi aylantiradi.
     *
     * Tartib KAFOLATLANMAYDI — chaqiruvchi `group` + `position` bo'yicha saralaydi.
     * Liga jadvalsiz bo'lsa (kubok, `has_standings = false`) bo'sh Collection.
     *
     * @return Collection<int, StandingRow>
     *
     * @throws ProviderException
     */
    public function standings(League $league, string $season): Collection;

    /**
     * Berilgan sana oralig'idagi o'yinlar (o'tgan va kelajakdagi).
     *
     * $period — driver har bir KUN uchun alohida so'rov yuborishi mumkin (ESPN
     * scoreboard bitta kunni qaytaradi), shuning uchun oraliqni keng bermang:
     * PoliteClient rate limiti bor.
     *
     * @return Collection<int, FixtureData>
     *
     * @throws ProviderException
     */
    public function fixtures(League $league, CarbonPeriod $period): Collection;

    /**
     * Ayni damda jonli efirdagi o'yinlar (hisob + daqiqa).
     *
     * Tez-tez (har 1-2 daqiqada) chaqiriladi — driver iloji boricha bitta so'rov
     * bilan cheklansin va keshni qisqa (10-30s) ushlasin.
     * Natijadagi hamma element `status === 'live'` bo'lishi kutiladi.
     *
     * @return Collection<int, FixtureData>
     *
     * @throws ProviderException
     */
    public function liveScores(League $league): Collection;

    /**
     * Bitta o'yinning batafsil ma'lumoti (sostav, voqealar, translyatsiya).
     *
     * null = manbada bu o'yin TOPILMADI (external_id yo'q yoki boshqa
     * provider'dan kelgan). Bloklar bo'sh bo'lishi xato emas —
     * MatchDetailData::isEmpty() ga qarang.
     *
     * @throws ProviderException
     */
    public function matchDetail(SportMatch $match): ?MatchDetailData;

    /**
     * Shu driver berilgan liga bilan ishlay oladimi?
     *
     * SportsDataManager driverni tanlashda shuni tekshiradi. Odatda
     * `$league->provider === $this->name() && filled($league->provider_code)`.
     * Hech qanday tarmoq so'rovi YUBORMASIN — faqat konfiguratsiya tekshiruvi.
     */
    public function supports(League $league): bool;

    /**
     * Driver kodi — kichik harfda, `leagues.provider` va `standings.source`
     * ustunlariga yoziladigan qiymat bilan BIR XIL: 'espn', 'wikipedia',
     * 'computed', 'thesportsdb'. Ustun uzunligi 20 belgi.
     */
    public function name(): string;
}
