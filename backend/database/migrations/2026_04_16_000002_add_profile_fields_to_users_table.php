<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable()->unique()->after('name');
            $table->string('avatar')->nullable()->after('username');
            $table->text('bio')->nullable()->after('avatar');
            $table->string('status')->default('active')->after('bio'); // active, banned, suspended
            $table->timestamp('last_active_at')->nullable()->after('status');
            $table->timestamp('banned_at')->nullable()->after('last_active_at');
            $table->string('ban_reason')->nullable()->after('banned_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Indeks ustundan OLDIN. Postgres ustun bilan birga indeksni
            // o'zi o'chiradi, SQLite esa yo'q — "no such column: username"
            // bilan yiqiladi. Testlar SQLite'da ishlaydi.
            $table->dropUnique('users_username_unique');

            $table->dropColumn([
                'username',
                'avatar',
                'bio',
                'status',
                'last_active_at',
                'banned_at',
                'ban_reason',
            ]);
        });
    }
};
