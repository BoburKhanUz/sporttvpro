<?php

namespace Tests\Feature;

use App\Models\SportsCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SportsCategorySlugTest extends TestCase
{
    use RefreshDatabase;

    /** Manzil admin panel tiliga bog'liq bo'lmasin. */
    public function test_slug_tarjimadan_emas_xom_nomdan_yasaladi(): void
    {
        app()->setLocale('uz');
        app('translator')->addLines(['*.Football' => 'Futbol'], 'uz');

        $sport = SportsCategory::create(['name' => 'Football']);

        $this->assertSame('Futbol', $sport->name);
        $this->assertSame('football', $sport->slug);
    }
}
