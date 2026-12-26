<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `channel_id = NULL` — butun sayt jami. Ikki yo'l bilan buzilardi:
 *
 * 1. FK `nullOnDelete` edi: kanal o'chirilsa uning qatorlari NULL bo'lib,
 *    sayt jamiga qo'shilib ketardi. Endi kanal bilan birga o'chadi — uning
 *    raqamlari jami qatorda baribir bor.
 * 2. unique(hour, channel_id) NULL ni ushlamaydi — qisman indeks kerak.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->deleteStrayTotals();

        Schema::table('analytics_hourly', function (Blueprint $table) {
            $table->dropForeign(['channel_id']);
            // Bir necha uzun hodisa yig'indisi integer'dan oshib, soat
            // Postgres'da umuman yozilmay qolardi
            $table->unsignedBigInteger('total_watch_seconds')->default(0)->change();
        });

        Schema::table('analytics_hourly', function (Blueprint $table) {
            $table->foreign('channel_id')->references('id')->on('channels')->cascadeOnDelete();
        });

        DB::statement('CREATE UNIQUE INDEX analytics_hourly_site_total_unique ON analytics_hourly (hour) WHERE channel_id IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS analytics_hourly_site_total_unique');

        Schema::table('analytics_hourly', function (Blueprint $table) {
            $table->dropForeign(['channel_id']);
            $table->unsignedInteger('total_watch_seconds')->default(0)->change();
        });

        Schema::table('analytics_hourly', function (Blueprint $table) {
            $table->foreign('channel_id')->references('id')->on('channels')->nullOnDelete();
        });
    }

    /**
     * Har soatda bitta NULL qator qoladi: jami qator har bir ko'rsatkich
     * bo'yicha kanal qatoridan kichik bo'la olmaydi, demak eng kattasi — jami.
     */
    private function deleteStrayTotals(): void
    {
        $hours = DB::table('analytics_hourly')
            ->whereNull('channel_id')
            ->groupBy('hour')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('hour');

        foreach ($hours as $hour) {
            $rows = DB::table('analytics_hourly')->whereNull('channel_id')->where('hour', $hour);

            $keep = (clone $rows)
                ->orderByRaw('page_views + stream_plays + stream_errors + unique_viewers DESC')
                ->orderByDesc('total_watch_seconds')
                ->value('id');

            (clone $rows)->where('id', '!=', $keep)->delete();
        }
    }
};
