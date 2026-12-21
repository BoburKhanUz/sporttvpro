<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('streams', function (Blueprint $table) {
            $table->unsignedInteger('fail_count')->default(0)->after('health_status');
            $table->unsignedInteger('latency_ms')->nullable()->after('fail_count');
            $table->unsignedSmallInteger('response_code')->nullable()->after('latency_ms');
        });
    }

    public function down(): void
    {
        Schema::table('streams', function (Blueprint $table) {
            $table->dropColumn(['fail_count', 'latency_ms', 'response_code']);
        });
    }
};
