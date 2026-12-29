<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Support\Seo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $attrs = []): Product
    {
        $author = User::factory()->create(['role' => 'author', 'name' => 'Swiftmynd']);
        $category = Category::firstOrCreate(['slug' => 'email-marketing'], ['name' => 'Email Marketing']);

        return Product::create(array_merge([
            'author_id' => $author->id, 'category_id' => $category->id, 'title' => 'MiniMail', 'slug' => 'minimail',
            'tagline' => 'Self-hosted email marketing platform', 'description' => 'Send campaigns from your own server.',
            'price_cents' => 2000, 'status' => 'live', 'current_version' => '1.0.2',
        ], $attrs));
    }

    public function test_product_page_has_description_canonical_open_graph_and_structured_data(): void
    {
        Setting::put('site_name', 'SwiftForge');
        Seo::forget();
        $product = $this->product();
        foreach ([['invite', 5], ['invite', 4], ['whatsapp', 1]] as [$source, $rating]) {
            $product->reviews()->create(['rating' => $rating, 'body' => 'From '.$source.' '.$rating, 'source' => $source, 'status' => 'published']);
        }
        $product->reviews()->create(['rating' => 1, 'body' => 'Still waiting', 'source' => 'invite', 'status' => 'pending']);

        $this->get(route('market.show', $product))
            ->assertOk()
            ->assertSee('| SwiftForge</title>', false)
            ->assertSee('<meta name="description" content="Self-hosted email marketing platform">', false)
            ->assertSee('<link rel="canonical" href="'.route('market.show', $product).'">', false)
            ->assertSee('<meta property="og:type" content="product">', false)
            ->assertSee('"@type":["Product","SoftwareApplication"]', false)
            ->assertSee('"price":"20.00","priceCurrency":"USD"', false)
            ->assertSee('"softwareVersion":"1.0.2"', false)
            // Search engines hear only about published reviews written on this site.
            ->assertSee('"ratingValue":4.5,"ratingCount":2', false)
            ->assertDontSee('"reviewBody":"From whatsapp', false)
            ->assertSee('"@type":"BreadcrumbList"', false);
    }

    public function test_sitemap_lists_live_products_and_categories_only(): void
    {
        $product = $this->product();
        $this->product(['title' => 'Draft thing', 'slug' => 'draft-thing', 'status' => 'draft', 'category_id' => null]);

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee('<loc>'.route('market.show', $product).'</loc>', false)
            ->assertSee('category=email-marketing', false)
            ->assertSee(route('developers.licensing'), false)
            ->assertDontSee('draft-thing', false);
    }

    public function test_llms_txt_describes_the_marketplace_and_lists_products(): void
    {
        $this->product();

        $this->get('/llms.txt')
            ->assertOk()
            ->assertSee('## Scripts for sale')
            ->assertSee('[MiniMail]('.route('market.show', 'minimail').')', false)
            ->assertSee('Price: $20');
    }

    public function test_search_results_and_checkout_are_not_indexed(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $product = $this->product();

        $this->get(route('market.browse', ['q' => 'mail']))->assertSee('content="noindex, follow"', false);
        $this->get(route('market.browse'))->assertSee('index, follow', false)->assertDontSee('noindex', false);
        $this->actingAs($customer)->get(route('checkout.create', $product))->assertSee('content="noindex, nofollow"', false);
    }

    public function test_admin_can_paste_the_search_console_tag(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'google_site_verification' => '<meta name="google-site-verification" content="AbC123_xyz-456DEF" />',
        ])->assertSessionHasNoErrors();

        $this->assertSame('AbC123_xyz-456DEF', Setting::get(Seo::VERIFICATION_SETTING));
        auth()->logout();
        $this->get(route('home'))->assertOk()->assertSee('<meta name="google-site-verification" content="AbC123_xyz-456DEF">', false);
    }
}
