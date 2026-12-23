<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RSS manbalar config'dan BAZAGA.
 *
 * ──────────────────── NEGA ────────────────────
 * 63 ta manba `config/news_sources.php` da qattiq yozilgan edi, ya'ni
 * manba qo'shish, o'chirish yoki URL tuzatish uchun DEPLOY kerak bo'lardi.
 * Ligalar bilan aynan shu muammo bo'lgan va ular allaqachon DB'ga
 * ko'chirilgan (`leagues` jadvali) — manbalar ham shu yo'lni bosadi.
 *
 * ──────────────────── SALOMATLIK USTUNLARI ────────────────────
 * `news:check-sources` buyrug'i 63 ta URL ni tekshiradi, lekin natijani
 * HECH QAYERGA YOZMASDI — faqat konsolga chiqarardi va buyruq umuman
 * schedule qilinmagan edi. Ya'ni manba URL'i o'zgarsa yoki sayt bizni
 * bloklasa, buni faqat kimdir qo'lda tekshirgandagina bilardik.
 *
 * Endi natija shu yerga yoziladi va admin panelda ko'rinadi:
 *   last_checked_at / last_status / last_error / fail_count / last_item_at
 *
 * `fail_count` — `streams` jadvalidagi bilan bir xil naqsh: manba
 * BIR MARTA yiqilgani uchun o'chirilmaydi (RSS hostlari vaqtincha
 * yiqilib turishi odatiy hol), faqat ketma-ket nosozliklardan keyin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('news_sources', function (Blueprint $table) {
            $table->id();

            $table->string('name');
            $table->string('rss', 500);

            // Manba tili. Hozir hammasi 'en', lekin ustun bor — chet tilli
            // manba qo'shilganda tarjima zanjiri shu qiymatga tayanadi.
            $table->string('language', 5)->default('en');

            // Postgres FK ustuniga indeksni AVTOMATIK yaratmaydi (CLAUDE.md),
            // shuning uchun har biriga qo'lda index() qo'yilgan.
            $table->foreignId('sports_category_id')->nullable()
                ->constrained('sports_categories')->nullOnDelete();
            $table->foreignId('news_category_id')->nullable()
                ->constrained('news_categories')->nullOnDelete();

            // Kalit so'zdan tashqari, shu manbaning HAR BIR maqolasiga
            // qo'shiladigan teglar.
            $table->json('default_tags')->nullable();

            $table->boolean('enabled')->default(true)->index();
            $table->integer('sort_order')->default(0);

            /* ── salomatlik (news:check-sources to'ldiradi) ── */
            $table->timestamp('last_checked_at')->nullable();
            $table->unsignedSmallInteger('last_status')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->unsignedInteger('fail_count')->default(0);

            // Oxirgi marta qachon YANGI maqola keldi. Manba texnik jihatdan
            // 200 qaytarib, lekin oylab yangi maqola bermasligi mumkin —
            // bu ham nosozlik, faqat jim turadigani.
            $table->timestamp('last_item_at')->nullable();

            $table->timestamps();

            // RSS URL takrorlanmasin: bir xil manbani ikki marta qo'shib
            // qo'yish = har maqola uchun ikki marta tashqi so'rov.
            $table->unique('rss');

            $table->index(['enabled', 'sort_order']);
            $table->index('sports_category_id');
            $table->index('news_category_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_sources');
    }
};
