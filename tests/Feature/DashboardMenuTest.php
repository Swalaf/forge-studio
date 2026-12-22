<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardMenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_dashboard_has_the_slide_over_menu_button(): void
    {
        foreach (['customer' => 'account.settings.edit', 'author' => 'author.settings.edit', 'admin' => 'admin.settings.edit'] as $role => $route) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get(route($route))
                ->assertOk()
                ->assertSee('data-dash-nav-toggle', false)
                ->assertSee('aria-controls="dash-sidebar"', false)
                ->assertSee('class="dash-backdrop"', false)
                ->assertSee('<div class="dash-topbar-title">Settings</div>', false);
        }
    }
}
