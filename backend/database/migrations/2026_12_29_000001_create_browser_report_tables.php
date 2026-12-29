<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('web_vitals', function (Blueprint $table) {
            $table->id();
            $table->string('metric', 8);
            $table->double('value');
            $table->string('page', 60);
            $table->string('device', 10);
            $table->timestamp('created_at')->index();
            // Foizlik (p75) shu tartibda o'qiladi
            $table->index(['metric', 'page', 'device', 'value']);
        });

        Schema::create('csp_violations', function (Blueprint $table) {
            $table->id();
            $table->string('directive', 40);
            $table->string('source', 191);
            $table->string('page', 191)->nullable();
            $table->unsignedBigInteger('hits')->default(0);
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at')->index();
            $table->unique(['directive', 'source']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('csp_violations');
        Schema::dropIfExists('web_vitals');
    }
};
