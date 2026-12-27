<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('channels', function (Blueprint $table) {
            $table->string('country_code', 5)->nullable()->after('description');
            $table->string('country_name', 100)->nullable()->after('country_code');
            $table->string('broadcast_language', 50)->nullable()->after('country_name');
        });
    }

    public function down(): void
    {
        Schema::table('channels', function (Blueprint $table) {
            $table->dropColumn(['country_code', 'country_name', 'broadcast_language']);
        });
    }
};
