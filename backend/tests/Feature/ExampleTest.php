<?php

namespace Tests\Feature;

use App\Models\Language;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_redirects_to_locale(): void
    {
        // Ildiz yo'li locale aniqlab redirect qiladi — buning uchun kamida bitta
        // yoqilgan til kerak (LanguageService DB dan o'qiydi, hardcode emas).
        Language::create([
            'code' => 'en',
            'name' => 'English',
            'native_name' => 'English',
            'status' => true,
            'is_default' => true,
            'sort_order' => 1,
        ]);

        $response = $this->get('/');

        $response->assertRedirect();
    }
}
