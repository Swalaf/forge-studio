<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductDemoDetailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_author_adds_documentation_and_demo_login_that_buyers_see_on_the_product_page(): void
    {
        $author = User::factory()->create(['role' => 'author']);
        $product = Product::create([
            'author_id' => $author->id, 'title' => 'SwiftDesk', 'slug' => 'swiftdesk', 'price_cents' => 4900, 'status' => 'live',
        ]);

        $this->actingAs($author)->get(route('author.products.edit', $product))
            ->assertOk()->assertSee('Documentation URL')->assertSee('Demo login details');

        $this->actingAs($author)->put(route('author.products.update', $product), [
            'title' => 'SwiftDesk', 'price_cents' => 4900,
            'demo_url' => 'https://demo.example.com',
            'documentation_url' => 'https://docs.example.com/swiftdesk',
            'demo_credentials' => "Admin: admin@demo.com / demo123\nUser: user@demo.com / demo123",
        ])->assertSessionHasNoErrors();

        auth()->logout();
        $this->get(route('market.show', $product->fresh()))
            ->assertOk()
            ->assertSee('https://docs.example.com/swiftdesk')
            ->assertSee('Demo login')
            ->assertSee('Admin: admin@demo.com / demo123');
    }

    public function test_documentation_must_be_a_url(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = Product::create(['author_id' => $admin->id, 'title' => 'Kit', 'slug' => 'kit', 'price_cents' => 100, 'status' => 'draft', 'is_studio_original' => true]);

        $this->actingAs($admin)->put(route('admin.products.update', $product), [
            'title' => 'Kit', 'price_cents' => 100, 'status' => 'draft', 'documentation_url' => 'not a link',
        ])->assertSessionHasErrors('documentation_url');
    }
}
