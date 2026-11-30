<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Services\Licensing\LicenseSigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductLicensingDetailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_author_sees_the_slug_and_client_setup_as_soon_as_a_draft_exists(): void
    {
        $pair = LicenseSigner::generateKeyPair();
        config()->set('licensing.signing_secret_key', $pair['secret']);
        config()->set('licensing.signing_public_key', $pair['public']);
        $author = User::factory()->create(['role' => 'author']);

        $this->actingAs($author)->post(route('author.products.store'), [
            'title' => 'Bulk Mailer Pro', 'price_cents' => 2900,
        ])->assertRedirect();

        $product = Product::sole();

        $this->actingAs($author)->get(route('author.products.edit', $product))
            ->assertOk()
            ->assertSee('Connect your script to Forge licensing')
            ->assertSee($product->slug)
            ->assertSee("'product'      =&gt; '".$product->slug."'", false)
            ->assertSee($pair['public'])
            ->assertDontSee($pair['secret']);
    }

    public function test_new_listing_form_has_no_licensing_panel_yet(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'author']))
            ->get(route('author.products.create'))
            ->assertOk()
            ->assertDontSee('Connect your script to Forge licensing');
    }

    public function test_admin_product_page_shows_the_slug_too(): void
    {
        $product = Product::create([
            'author_id' => User::factory()->create(['role' => 'author'])->id,
            'title' => 'Nimbus', 'slug' => 'nimbus-ab12c', 'price_cents' => 8900, 'status' => 'draft',
        ]);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.products.edit', $product))
            ->assertOk()
            ->assertSee('nimbus-ab12c');
    }
}
