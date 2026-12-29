<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ServiceProject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DollarPriceFieldsTest extends TestCase
{
    use RefreshDatabase;

    private function product(User $author): Product
    {
        return Product::create([
            'author_id' => $author->id, 'title' => 'MiniMail', 'slug' => 'minimail', 'price_cents' => 5550, 'status' => 'live',
            'extended_price_cents' => 20000, 'support_6m_cents' => 300,
        ]);
    }

    public function test_the_admin_form_shows_and_saves_dollars(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->product($admin);

        $this->actingAs($admin)->get(route('admin.products.edit', $product))->assertOk()
            ->assertSee('name="usd[price_cents]" value="55.50"', false)
            ->assertSee('name="usd[extended_price_cents]" value="200"', false)
            ->assertDontSee('(cents)');

        $this->actingAs($admin)->put(route('admin.products.update', $product), [
            'title' => 'MiniMail', 'status' => 'live',
            'usd' => ['price_cents' => '29.99', 'extended_price_cents' => '', 'support_6m_cents' => '15', 'installation_fee_cents' => '0.1', 'anchor_price_cents' => '10', 'sale_price_cents' => '19.99'],
        ])->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame([2999, null, 1500, 10, 1000, 1999], [
            $product->price_cents, $product->extended_price_cents, $product->support_6m_cents,
            $product->installation_fee_cents, $product->anchor_price_cents, $product->sale_price_cents,
        ]);
    }

    public function test_wrong_amounts_are_refused_and_the_typed_value_stays(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->product($admin);
        $url = route('admin.products.update', $product);
        $edit = route('admin.products.edit', $product);

        foreach (['-5', '1.999', 'abc'] as $amount) {
            $this->actingAs($admin)->from($edit)->put($url, ['title' => 'MiniMail', 'status' => 'live', 'usd' => ['price_cents' => $amount]])
                ->assertSessionHasErrors('usd.price_cents');
        }
        $this->actingAs($admin)->put($url, ['title' => 'MiniMail', 'status' => 'live', 'usd' => ['price_cents' => '']])->assertSessionHasErrors('price_cents');
        $this->actingAs($admin)->from($edit)->followingRedirects()
            ->put($url, ['title' => 'MiniMail', 'status' => 'live', 'usd' => ['price_cents' => '20', 'sale_price_cents' => '25']])
            ->assertSee('The sale price must be lower than the regular price.')
            ->assertSee('name="usd[sale_price_cents]" value="25"', false);

        $this->assertSame(5550, $product->fresh()->price_cents);
    }

    public function test_the_author_and_project_forms_use_dollars_too(): void
    {
        $author = User::factory()->create(['role' => 'author']);
        $product = $this->product($author);

        $this->actingAs($author)->get(route('author.products.edit', $product))->assertOk()->assertSee('value="55.50"', false)->assertDontSee('(cents)');
        $this->actingAs($author)->put(route('author.products.update', $product), ['title' => 'MiniMail', 'usd' => ['price_cents' => '49']])->assertSessionHasNoErrors();
        $this->assertSame(4900, $product->fresh()->price_cents);

        $this->actingAs($author)->get(route('author.acquisitions.create'))->assertOk()->assertSee('usd[asking_price_cents]', false)->assertDontSee('(cents)');
        $this->actingAs($author)->post(route('author.acquisitions.store'), [
            'title' => 'Shop', 'acquisition_sale_type' => 'fixed', 'usd' => ['asking_price_cents' => '2500', 'monthly_revenue_cents' => '120.50'],
        ])->assertSessionHasNoErrors();
        $listing = Product::where('title', 'Shop')->sole();
        $this->assertSame([250000, 12050], [$listing->asking_price_cents, $listing->monthly_revenue_cents]);

        $admin = User::factory()->create(['role' => 'admin']);
        $project = ServiceProject::create(['customer_id' => $author->id, 'title' => 'Setup', 'status' => 'active', 'value_cents' => 45000]);
        $this->actingAs($admin)->get(route('admin.projects.show', $project))->assertOk()->assertSee('name="usd[value_cents]" value="450"', false);
        $this->actingAs($admin)->put(route('admin.projects.update', $project), ['status' => 'active', 'usd' => ['value_cents' => '500']])->assertSessionHasNoErrors();
        $this->assertSame(50000, $project->fresh()->value_cents);
    }
}
