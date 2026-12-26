<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureUserIsAdmin;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Panelga kira oladigan oxirgi admin hech bir yo'l bilan yo'qolmasin. */
class LastAdminTest extends TestCase
{
    use RefreshDatabase;

    private Role $adminRole;

    private Role $editorRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminRole = Role::create(['slug' => 'admin', 'name' => 'Admin']);
        $this->editorRole = Role::create(['slug' => 'editor', 'name' => 'Editor']);
    }

    private function admin(array $attributes = []): User
    {
        return User::factory()->create(['is_admin' => true, ...$attributes]);
    }

    private function roleAdmin(): User
    {
        $user = User::factory()->create(['is_admin' => false]);
        $user->assignRole('admin');

        return $user;
    }

    /** Formaning to'liq yuborilishi. */
    private function submit(User $user, array $overrides = [])
    {
        return $this->put(route('admin.users.update', $user), [
            'name' => 'Yangi ism',
            'email' => $user->email,
            'status' => 'active',
            'is_admin' => '1',
            ...$overrides,
        ]);
    }

    /* ───────────────── o'z formasi ───────────────── */

    #[DataProvider('selfLockouts')]
    public function test_yagona_admin_ozini_qulflay_olmaydi(array $overrides): void
    {
        $admin = $this->admin(['name' => 'Eski ism']);
        $this->actingAs($admin);

        $this->submit($admin, $overrides)->assertSessionHasErrors('is_admin');

        $admin->refresh();
        $this->assertTrue($admin->is_admin);
        $this->assertSame('active', $admin->status);
        // Yarim saqlangan forma ham bo'lmasin.
        $this->assertSame('Eski ism', $admin->name);
        $this->get('/admin')->assertOk();
    }

    public static function selfLockouts(): array
    {
        return [
            'is_admin olib tashlandi' => [['is_admin' => '0']],
            'inactive qilindi' => [['status' => 'inactive']],
        ];
    }

    public function test_yagona_admin_oddiy_tahrirni_saqlay_oladi(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin);
        $this->submit($admin)->assertSessionHasNoErrors();

        $this->assertSame('Yangi ism', $admin->fresh()->name);
    }

    public function test_boshqa_faol_admin_bolsa_adminlikdan_voz_kechish_mumkin(): void
    {
        $admin = $this->admin();
        $this->admin();

        $this->actingAs($admin);
        $this->submit($admin, ['is_admin' => '0'])->assertSessionHasNoErrors();

        $this->assertFalse($admin->fresh()->is_admin);
    }

    /* ───────────────── rol orqali adminlik ───────────────── */

    public function test_rol_orqali_yagona_admin_rolini_yoqota_olmaydi(): void
    {
        $admin = $this->roleAdmin();
        $this->actingAs($admin);

        $this->submit($admin, ['is_admin' => '0', 'roles' => [$this->editorRole->id]])
            ->assertSessionHasErrors('is_admin');

        $this->assertSame(['admin'], $admin->roles()->pluck('slug')->all());
        $this->get('/admin')->assertOk();
    }

    public function test_adminlikni_ustundan_rolga_kochirish_mumkin(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin);
        $this->submit($admin, ['is_admin' => '0', 'roles' => [$this->adminRole->id]])
            ->assertSessionHasNoErrors();

        $this->get('/admin')->assertOk();
    }

    public function test_rol_orqali_admin_ham_qolgan_admin_hisoblanadi(): void
    {
        $admin = $this->admin();
        $this->roleAdmin();

        $this->actingAs($admin);
        $this->submit($admin, ['is_admin' => '0'])->assertSessionHasNoErrors();
    }

    /* ───────────────── kira olmaydigan adminlar ───────────────── */

    #[DataProvider('blockedStates')]
    public function test_kira_olmaydigan_admin_zaxira_hisoblanmaydi(array $state): void
    {
        $admin = $this->admin();
        $this->admin($state);

        $this->actingAs($admin);
        $this->submit($admin, ['is_admin' => '0'])->assertSessionHasErrors('is_admin');

        $this->assertTrue($admin->fresh()->is_admin);
    }

    public static function blockedStates(): array
    {
        return [
            'inactive' => [['status' => 'inactive']],
            'ban' => [['status' => 'banned', 'banned_at' => '2026-01-01 00:00:00']],
            "ban, status 'active' ga qaytgan" => [['status' => 'active', 'banned_at' => '2026-01-01 00:00:00']],
        ];
    }

    /* ───────────────── ban va o'chirish ───────────────── */

    /**
     * Poyga: so'rov middleware'dan o'tgach uning egasi boshqa admin tomonidan
     * olib tashlandi, ya'ni nishon — oxirgi admin.
     */
    #[DataProvider('removals')]
    public function test_oxirgi_admin_ban_yoki_ochirish_bilan_yoqolmaydi(string $method, string $route): void
    {
        $target = $this->admin();
        $actor = $this->admin();
        $this->withoutMiddleware(EnsureUserIsAdmin::class);
        $this->actingAs($actor);
        User::whereKey($actor->id)->update(['is_admin' => false]);

        $this->call($method, route($route, $target->id))->assertSessionHasErrors('is_admin');

        $this->assertTrue(User::activeAdmins()->whereKey($target->id)->exists());
    }

    #[DataProvider('removals')]
    public function test_boshqa_admin_qolsa_ban_va_ochirish_ishlaydi(string $method, string $route): void
    {
        $target = $this->admin();
        $actor = $this->admin();

        $this->actingAs($actor)->call($method, route($route, $target))->assertSessionHasNoErrors();

        $this->assertSame([$actor->id], User::activeAdmins()->pluck('id')->all());
    }

    public static function removals(): array
    {
        return [
            'ban' => ['POST', 'admin.users.ban'],
            'delete' => ['DELETE', 'admin.users.destroy'],
        ];
    }

    /** Qulf o'zgarishdan OLDIN olinishi shart, keyin olinsa poygani to'smaydi. */
    public function test_adminlar_ozgarishdan_oldin_qulflanadi(): void
    {
        $target = $this->admin();
        $this->actingAs($this->admin());

        DB::enableQueryLog();
        $this->post(route('admin.users.ban', $target))->assertSessionHasNoErrors();
        $sql = collect(DB::getQueryLog())->pluck('query');

        $isLock = fn (string $q) => str_starts_with($q, 'select "id" from "users"') && str_contains($q, 'order by "id"');
        $lock = $sql->search($isLock);
        $write = $sql->search(fn (string $q) => str_starts_with($q, 'update "users"') && str_contains($q, '"banned_at"'));

        $this->assertIsInt($lock);
        $this->assertIsInt($write);
        $this->assertLessThan($write, $lock);

        // SQLite grammatikasi "for update" ni tashlab yuboradi.
        if (DB::getDriverName() === 'pgsql') {
            $this->assertStringEndsWith('for update', $sql[$lock]);
        }
    }
}
