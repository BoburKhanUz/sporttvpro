<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Claude Batch API topshiriqlari.
 *
 * NEGA KERAK: Batch API asinxron — so'rov yuborilgach `message_batch` id
 * qaytadi va natija 1 soatdan 24 soatgacha keyin tayyor bo'ladi. Ya'ni
 * jarayon ikki bosqichga bo'linadi (yuborish / yig'ib olish), va orada
 * konteyner qayta ishga tushishi mumkin. Shuning uchun topshiriq DISKDA
 * saqlanishi SHART — aks holda yuborilgan (va PULI TO'LANGAN) batch yo'qoladi
 * va importlar abadiy 'processing' da qoladi.
 *
 * NEGA BATCH: 50% arzon. Yangilik tarjimasi uchun latency muhim emas —
 * `news:parse` baribir 30 daqiqalik tsiklda ishlaydi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('translation_batches', function (Blueprint $table) {
            $table->id();

            // Claude tomonidagi id: "msgbatch_01..." — poll qilish uchun kalit
            $table->string('external_id')->unique();

            // Claude'dagi holat: in_progress | canceling | ended
            // Bizning holat: pending (yuborildi) | completed | failed | expired
            $table->string('processing_status', 30)->default('in_progress');
            $table->string('status', 20)->default('pending');

            // custom_id -> news_imports.id xaritasi.
            // Batch javobi custom_id bo'yicha qaytadi, tartib KAFOLATLANMAGAN —
            // shuning uchun xarita saqlanadi.
            $table->json('import_map');

            // Qaysi model bilan yuborilgan — natija kelganda narx/sifatni
            // tahlil qilish va modelni almashtirganda eski batch'ni ajratish uchun
            $table->string('model', 60);

            $table->unsignedSmallInteger('request_count')->default(0);
            $table->unsignedSmallInteger('succeeded_count')->default(0);
            $table->unsignedSmallInteger('errored_count')->default(0);

            $table->text('error_message')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('polled_at')->nullable();
            $table->timestamp('completed_at')->nullable();

            // Claude batch'ni 29 kundan keyin o'chiradi — undan keyin poll
            // qilish bekor
            $table->timestamp('expires_at')->nullable();

            $table->timestamps();

            // "Tugallanmagan batch'larni ol" so'rovi uchun
            $table->index(['status', 'submitted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translation_batches');
    }
};
