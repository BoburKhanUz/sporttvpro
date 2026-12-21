<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teams', function (Blueprint $table) {
            $table->id();

            // Tashqi manba (ESPN / TheSportsDB) identifikatori
            $table->string('external_id')->nullable()->unique();

            $table->foreignId('sports_category_id')->nullable()->constrained()->nullOnDelete();

            $table->string('slug')->unique();
            $table->string('name');
            $table->string('short_name', 50)->nullable();

            // Muqobil nomlar: ["Arsenal FC","Arsenal London"] — eski matn ustunlardagi
            // nomlarni jamoalarga bog'lash uchun hal qiluvchi ustun
            $table->json('aliases')->nullable();

            $table->string('logo')->nullable();
            $table->char('country_code', 2)->nullable();
            $table->string('venue')->nullable();
            $table->unsignedSmallInteger('founded')->nullable();

            $table->timestamps();

            // Postgres FK ustunlariga indeks avtomatik yaratmaydi — qo'lda qo'shamiz
            $table->index('sports_category_id');
            // Nom bo'yicha moslashtirish (matchByName) tez-tez ishlatiladi
            $table->index(['sports_category_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teams');
    }
};
