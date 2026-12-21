<?php

namespace Tests\Feature;

use App\Models\Mosque;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_root_route_shows_unconfigured_screen_when_no_active_mosque_exists(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Layar Display Masjid');
        $response->assertSee(route('login'));
    }

    public function test_the_root_route_renders_public_tv_display_directly_without_pairing(): void
    {
        $mosque = Mosque::factory()->create(['is_active' => true, 'name' => 'Masjid Al-Ikhlas']);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('tvPlayerRoot', false);
        $response->assertSee('data-mode="public"', false);
        $response->assertSee($mosque->name);
        $response->assertSee('Subuh');
        $response->assertSee('Isya');
    }
}
