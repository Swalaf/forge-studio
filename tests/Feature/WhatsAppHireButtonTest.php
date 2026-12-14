<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WhatsAppHireButtonTest extends TestCase
{
    use RefreshDatabase;

    public function test_storefront_pages_show_the_floating_hire_me_whatsapp_button(): void
    {
        foreach (['/', '/market'] as $uri) {
            $this->get($uri)
                ->assertOk()
                ->assertSee('href="https://wa.me/2347011401387"', false)
                ->assertSee('target="_blank"', false)
                ->assertSee('rel="noopener noreferrer"', false)
                ->assertSee('aria-label="Hire me on WhatsApp (opens in a new tab)"', false)
                ->assertSee('Hire me');
        }
    }

    public function test_the_whatsapp_number_can_be_configured(): void
    {
        config(['services.whatsapp.number' => '+234 801 234 5678']);

        $this->get('/')->assertSee('href="https://wa.me/2348012345678"', false);
    }

    public function test_the_button_is_hidden_when_no_number_is_configured(): void
    {
        config(['services.whatsapp.number' => '']);

        $this->get('/')->assertDontSee('whatsapp-float', false);
    }

    public function test_the_admin_console_does_not_show_the_button(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertDontSee('wa.me/2347011401387', false);
    }
}
