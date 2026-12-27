<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Qo'shimcha vaqt yoki bullitdagi mag'lubiyat (xokkey). NHL uni oddiy
 * mag'lubiyatdan alohida sanaydi va 1 ochko beradi — usiz g'alaba va
 * mag'lubiyat yig'indisi o'yinlar soniga teng chiqmasdi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('standings', function (Blueprint $table) {
            $table->unsignedSmallInteger('ot_lost')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('standings', function (Blueprint $table) {
            $table->dropColumn('ot_lost');
        });
    }
};
