<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ban, faolsizlantirish va login limiti. */
class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true, 'password' => 'maxfiy-parol']);
    }

    /* ───────────────── ban ───────────────── */

    public function test_ban_qilingan_admin_kira_olmaydi(): void
    {
        $admin = $this->admin();
        $login = ['email' => $admin->email, 'password' => 'maxfiy-parol'];

        // Avval bansiz ishlashini ko'ramiz — aks holda test noto'g'ri
        // parol tufayli ham "yashil" bo'lardi.
        $this->post('/admin/login', $login)->assertRedirect(route('admin.dashboard'));
        $this->post('/admin/logout');
        $this->assertGuest();

        $admin->ban('sabab');

        $this->post('/admin/login', $login)->assertSessionHasErrors('email');
        $this->assertGuest();

        $admin->unban();
        $this->post('/admin/login', $login)->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_ochiq_sessiya_ban_bilan_darhol_yopiladi(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin')->assertOk();

        $admin->ban();

        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->assertGuest();
    }

    /** Admin formasi statusni 'active' qiladi, banned_at esa qoladi — ban yechilmasin. */
    public function test_status_active_banni_yechmaydi(): void
    {
        $admin = $this->admin();
        $admin->ban();
        $admin->update(['status' => 'active']);

        $this->actingAs($admin)->get('/admin')->assertRedirect(route('admin.login'));
        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'maxfiy-parol']);
        $this->assertGuest();
    }

    /* ───────────────── inactive ───────────────── */

    public function test_inactive_admin_kira_olmaydi(): void
    {
        $admin = $this->admin();
        $login = ['email' => $admin->email, 'password' => 'maxfiy-parol', 'remember' => '1'];

        $admin->update(['status' => 'inactive']);
        $this->post('/admin/login', $login)->assertSessionHasErrors([
            'email' => __('The provided credentials do not match our records.'),
        ]);
        $this->assertGuest();

        $admin->update(['status' => 'active']);
        $this->post('/admin/login', $login)->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_ochiq_sessiya_inactive_bilan_darhol_yopiladi(): void
    {
        $admin = $this->admin();
        $token = $admin->getRememberToken();
        $this->actingAs($admin)->get('/admin')->assertOk();

        $admin->update(['status' => 'inactive']);

        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->assertGuest();
        $this->assertNotSame($token, $admin->fresh()->getRememberToken(), '"remember" cookie hali yaroqli');
    }

    /** Migratsiya izohida "suspended" ham bor: notanish qiymat hech kimni qulflamasin. */
    public function test_notanish_status_adminni_qulflamaydi(): void
    {
        $admin = $this->admin();
        $admin->update(['status' => 'suspended']);

        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'maxfiy-parol'])
            ->assertRedirect(route('admin.dashboard'));
        $this->get('/admin')->assertOk();
        $this->assertTrue(User::activeAdmins()->whereKey($admin->id)->exists());
    }

    /* ───────────────── login limiti ───────────────── */

    /** @return list<int> */
    private function attempts(string $remote, callable $forwardedFor): array
    {
        return array_map(fn (int $i) => $this
            ->withServerVariables(['REMOTE_ADDR' => $remote])
            ->withHeaders(['X-Forwarded-For' => $forwardedFor($i)])
            ->post('/admin/login', ['email' => 'a@b.test', 'password' => 'x'])
            ->status(), range(1, 7));
    }

    public function test_togridan_togri_ulanish_xff_bilan_limitni_chetlab_otolmaydi(): void
    {
        $this->assertSame([302, 302, 302, 302, 302, 429, 429], $this->attempts('203.0.113.9', fn ($i) => "9.9.9.{$i}"));
    }

    /** Haqiqiy zanjir: mijoz → Cloudflare → host proxy → Docker. Soxta qism chapda. */
    public function test_cloudflare_zanjirida_soxta_xff_hisobga_olinmaydi(): void
    {
        $this->assertSame([302, 302, 302, 302, 302, 429, 429],
            $this->attempts('172.18.0.1', fn ($i) => "9.9.9.{$i}, 203.0.113.9, 173.245.48.5"));
    }

    /** Aks holda bitta hujumchi hammani bloklab qo'yardi. */
    public function test_cloudflare_ortidagi_har_xil_mijozlar_alohida_sanaladi(): void
    {
        $this->assertSame(array_fill(0, 7, 302),
            $this->attempts('172.18.0.1', fn ($i) => "203.0.113.{$i}, 173.245.48.5"));
    }

    /**
     * Ichma-ich <form> HTML'da taqiqlangan: brauzer ichkisining ochilishini
     * tashlab yuboradi, yopilishi esa TASHQI formani yopadi — Unban noto'g'ri
     * manzilga ketardi, Save esa hech narsa yubormasdi.
     */
    public function test_ban_qilingan_foydalanuvchi_sahifasida_formalar_ichma_ich_emas(): void
    {
        $user = User::factory()->create();
        $user->ban('sabab');

        $html = $this->actingAs($this->admin())->get(route('admin.users.edit', $user))->assertOk()->getContent();

        $depth = 0;
        preg_match_all('~<(/?)form\b~', $html, $tags);
        foreach ($tags[1] as $closing) {
            $depth += $closing === '/' ? -1 : 1;
            $this->assertLessThanOrEqual(1, $depth, 'Forma ichida forma bor.');
        }

        $this->assertSame(0, $depth);
        $this->assertStringContainsString('form="unban-form"', $html);
        $this->assertStringContainsString('action="'.route('admin.users.unban', $user).'"', $html);
    }

    /** Bazada qo'lda 'banned' qilingan yozuvda banned_at bo'sh bo'lishi mumkin. */
    public function test_sanasiz_ban_sahifani_yiqitmaydi(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['status' => 'banned', 'banned_at' => null])->save();

        $this->actingAs($this->admin())->get(route('admin.users.edit', $user))->assertOk();
    }
}
