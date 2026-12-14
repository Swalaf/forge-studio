<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FaviconTest extends TestCase
{
    use RefreshDatabase;

    public function test_storefront_and_dashboard_layouts_link_the_favicons(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->get('/')->assertOk()->assertSee('favicon.svg', false)->assertSee('apple-touch-icon.png', false);
        $this->get('/login')->assertOk()->assertSee('favicon.svg', false);
        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('favicon-32x32.png', false);
    }

    public function test_the_favicon_files_exist(): void
    {
        foreach (['favicon.ico', 'favicon.svg', 'favicon-16x16.png', 'favicon-32x32.png', 'apple-touch-icon.png'] as $file) {
            $this->assertFileExists(public_path($file));
            $this->assertGreaterThan(0, filesize(public_path($file)), "$file is empty");
        }
    }
}
