<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** `code` validatsiyada yo'q edi: forma uni yuborardi, saqlash esa 500 berardi. */
class AdminLanguageFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_til_kodi_bilan_yaratiladi_va_tahrirlanadi(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $data = ['name' => 'German', 'native_name' => 'Deutsch', 'direction' => 'ltr', 'status' => 1];

        $this->post('/admin/languages', $data + ['code' => 'DE'])->assertSessionHasNoErrors();
        $language = Language::where('code', 'de')->sole();

        // O'z kodi dublikat emas
        $this->put("/admin/languages/{$language->id}", ['name' => 'Nemis'] + $data + ['code' => 'de'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Nemis', $language->fresh()->name);

        $this->put("/admin/languages/{$language->id}", $data + ['code' => 'at'])->assertSessionHasNoErrors();
        $this->assertSame('at', $language->fresh()->code);
    }

    public function test_yaroqsiz_til_kodi_rad_etiladi(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Language::create(['code' => 'de', 'name' => 'German', 'direction' => 'ltr']);

        foreach (['', 'd', 'pt-br', '12', 'de'] as $code) {
            $this->post('/admin/languages', ['code' => $code, 'name' => 'X', 'direction' => 'ltr'])
                ->assertSessionHasErrors('code');
        }

        $this->assertSame(1, Language::count());
    }
}
