<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ad slots — positions on site (header_banner, sidebar_ad, player_below, etc.)
        Schema::create('ad_slots', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->enum('type', ['banner', 'native', 'video', 'popup', 'interstitial'])->default('banner');
            $table->unsignedInteger('max_width')->nullable();
            $table->unsignedInteger('max_height')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Ad networks — main entity (Google AdSense, Yandex RTB, etc.)
        Schema::create('ad_networks', function (Blueprint $table) {
            $table->id();
            $table->string('name')->comment('Display name: Yandex RTB — UZ/RU');
            $table->string('network_name')->default('custom')->comment('google_adsense, yandex_rtb, adsterra, etc.');
            $table->json('country_codes')->nullable()->comment('["UZ","RU","KZ"] or null = all countries');
            $table->boolean('is_fallback')->default(false)->comment('Show if no country-specific match found');
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('priority')->default(0)->comment('Higher = preferred');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->decimal('rpm_estimate', 8, 4)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Ad placements — which ad code goes in which slot for which network
        Schema::create('ad_placements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ad_network_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ad_slot_id')->constrained()->cascadeOnDelete();
            $table->longText('ad_code')->comment('HTML/JS snippet');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['ad_network_id', 'ad_slot_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_placements');
        Schema::dropIfExists('ad_networks');
        Schema::dropIfExists('ad_slots');
    }
};
