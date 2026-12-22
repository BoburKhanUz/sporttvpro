<?php

namespace App\Services\Translation\Contracts;

use App\Services\Translation\DTO\TranslatedArticle;
use App\Services\Translation\DTO\TranslationRequest;
use App\Services\Translation\Exceptions\TranslationException;

/**
 * Yangilik tarjimoni uchun yagona shartnoma (Claude, kelajakda DeepL yoki
 * test uchun NullTranslator).
 *
 * ASOSIY QOIDA — SportsDataProvider bilan bir xil: job va controller HECH
 * QACHON API klientiga to'g'ridan-to'g'ri bog'lanmaydi va xom JSON ko'rmaydi.
 * Ular faqat TranslationRequest beradi va TranslatedArticle oladi. Shunda
 * manba o'zgarganda (model almashsa, provider o'lsa) faqat driver almashadi,
 * job va DB yozish mantig'i tegmaydi.
 *
 * XATONI YUTMANG: `catch { return null; }` — taqiqlangan naqsh. Har qanday
 * nosozlikda TranslationException otilsin, va unda isRetryable() to'g'ri
 * qo'yilgan bo'lsin — job aynan shunga qarab release() yoki fail() qiladi.
 * "Bo'sh natija" degan tushuncha bu qatlamda YO'Q: tarjima ya bo'ldi, ya xato.
 */
interface Translator
{
    /**
     * Bitta maqolani BARCHA so'ralgan tillarga tarjima qiladi.
     *
     * BITTA CHAQIRUV = BITTA API SO'ROVI (til boshiga alohida emas).
     * Sabab: manba matni har bir so'rovda qaytadan yuborilsa, 5 til uchun
     * input tokenlar 5 barobar bo'ladi; bitta so'rovda esa matn bir marta
     * yuboriladi va model hamma tilni birdan qaytaradi.
     *
     * KAFOLAT: qaytgan TranslatedArticle da $request->targetLanguages dagi
     * HAR BIR til mavjud bo'ladi va ularning title/body/slug maydonlari bo'sh
     * emas. Shart bajarilmasa metod null yoki yarim natija QAYTARMAYDI —
     * TranslationException::incompleteResponse() otadi. Shu kafolat tufayli
     * chaqiruvchi job natijani tekshirmasdan bazaga yozishi mumkin.
     *
     * @throws TranslationException Tarmoq, API, JSON yoki validatsiya xatosi.
     *                              isRetryable() ni TEKSHIRING: true bo'lsa
     *                              release(), false bo'lsa fail().
     */
    public function translate(TranslationRequest $request): TranslatedArticle;

    /**
     * Shu driver berilgan maqsadli tilga tarjima qila oladimi?
     *
     * Hech qanday tarmoq so'rovi YUBORMASIN — faqat konfiguratsiya/ro'yxat
     * tekshiruvi (SportsDataProvider::supports() bilan bir xil shart).
     *
     * $targetLanguage — `languages.code` dagi qiymat: 'uz', 'ru', 'es', 'ar'.
     * Katta-kichik harfga BOG'LIQ BO'LMASIN.
     */
    public function supports(string $targetLanguage): bool;

    /**
     * Driver kodi — kichik harfda, `config('translation.driver')` dagi qiymat
     * bilan BIR XIL: 'claude', 'deepl', 'null'.
     *
     * Log'larda va news_imports.metadata ichida "kim tarjima qilgan" ni
     * belgilash uchun ishlatiladi.
     */
    public function name(): string;
}
