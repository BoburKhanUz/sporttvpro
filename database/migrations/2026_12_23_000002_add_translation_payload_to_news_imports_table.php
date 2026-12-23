<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tarjima natijasini bazaga yozishdan OLDIN vaqtincha saqlash joyi.
 *
 * ──────────────────────── MUAMMO ────────────────────────
 * Oqim shunday edi:
 *   1. Claude'dan tarjima so'raladi  → PUL KETADI
 *   2. News + NewsTranslation yoziladi
 * Agar 2-qadam yiqilsa (deadlock, unique buzilishi, DB uzilishi), job
 * `pending` ga qaytib QAYTA urinardi va 1-qadamni BOSHIDAN bajarardi —
 * ya'ni bitta maqola uchun ikki (uch) marta to'langan. $tries = 3 bo'lgani
 * uchun eng yomon holatda narx 3×.
 *
 * ──────────────────────── YECHIM ────────────────────────
 * Tarjima kelishi bilan `translation_payload` ga yoziladi, yozish esa
 * keyin bo'ladi. Qayta urinishda job avval shu ustunni o'qiydi: payload
 * bor va barmoq izi mos bo'lsa — API'ga UMUMAN chiqmaydi.
 *
 * NEGA KESH EMAS: kesh (`cache:clear`, Redis restart, TTL) yo'qolishi
 * mumkin. Yo'qolsa pul qayta ketadi — ya'ni kesh bu muammoni YARIM
 * hal qilardi. Pulga tegishli narsa diskda turishi kerak.
 *
 * ──────────────────────── BARMOQ IZI ────────────────────────
 * `translation_fingerprint` = manba matni + maqsadli tillar + model.
 * Ularning biri o'zgarsa saqlangan natija ESKI bo'ladi va QAYTA ISHLATILMAYDI
 * (masalan 4-til qo'shilsa, 3-tillik eski natija to'liq emas). Ya'ni bu
 * optimizatsiya hech qachon noto'g'ri ma'lumot bermaydi.
 *
 * Payload muvaffaqiyatli yozilgach TOZALANADI — jadval shishmasin va
 * maqola matni ikki joyda turmasin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('news_imports', function (Blueprint $table) {
            $table->json('translation_payload')->nullable()->after('metadata');
            $table->string('translation_fingerprint', 64)->nullable()->after('translation_payload');
        });
    }

    public function down(): void
    {
        Schema::table('news_imports', function (Blueprint $table) {
            $table->dropColumn(['translation_payload', 'translation_fingerprint']);
        });
    }
};
