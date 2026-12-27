<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Sukutda false: Referer talab qiladigan yoki manzili ko'rinmasligi
        // kerak bo'lgan mavjud oqimlar brauzerga ochilib qolmasin.
        Schema::table('streams', function (Blueprint $table) {
            $table->boolean('is_direct')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('streams', function (Blueprint $table) {
            $table->dropColumn('is_direct');
        });
    }
};
