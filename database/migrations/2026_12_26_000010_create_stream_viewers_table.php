<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hozir ko'rayotganlar: sessiya + kanal uchun BITTA yangilanadigan qator.
 *
 * `analytics_events` ga yozilmaydi — har daqiqalik signal u yerda har
 * tomoshabin uchun soatiga 60 qator bo'lardi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stream_viewers', function (Blueprint $table) {
            // Alohida FK indeksi shart emas: channel_id kalitning birinchi ustuni
            $table->foreignId('channel_id')->constrained()->cascadeOnDelete();
            $table->string('session_id', 64);
            $table->timestamp('last_seen_at')->index();

            $table->primary(['channel_id', 'session_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stream_viewers');
    }
};
