<?php

namespace Tests\Feature;

use App\Http\Controllers\Webhooks\FulfillsPaidOrder;
use App\Models\Bundle;
use App\Models\License;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BundleTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $title, int $cents): Product
    {
        $product = Product::create([
            'author_id' => User::factory()->create(['role' => 'author', 'commission_pct' => 70])->id, 'title' => $title, 'slug' => strtolower($title),
            'price_cents' => $cents, 'status' => 'live', 'current_version' => '1.0.0',
        ]);
        Storage::disk('local')->put($product->downloadPath(), 'zip');

        return $product;
    }

    private function bundle(int $priceCents = 5000): Bundle
    {
        Storage::fake('local');
        $bundle = Bundle::create(['title' => 'Starter pack', 'slug' => 'starter-pack', 'price_cents' => $priceCents, 'is_live' => true]);
        $bundle->products()->attach([$this->product('Alpha', 5500)->id, $this->product('Beta', 1500)->id]);

        return $bundle;
    }

    public function test_buying_a_bundle_gives_a_licence_for_each_script_and_shares_the_price(): void
    {
        Notification::fake();
        config(['services.bachs.secret_key' => 'sk_sandbox_x', 'services.bachs.currency' => 'USD']);
        Http::fake(['*' => Http::response(['checkout_id' => 'cs_1', 'checkout_url' => 'https://pay.example/1'])]);
        $bundle = $this->bundle();
        $customer = User::factory()->create(['role' => 'customer']);

        $this->actingAs($customer)->post(route('bundles.checkout.store', $bundle), ['gateway' => 'bachs'])->assertRedirect('https://pay.example/1');

        $order = Order::sole();
        $this->assertSame([7000, 2000, 5000], [$order->subtotal_cents, $order->discount_cents, $order->total_cents]);
        $this->assertSame([3928, 1072], $order->items()->orderBy('id')->pluck('unit_price_cents')->all());
        $this->assertSame(5000, (int) $order->items()->selectRaw('sum(author_share_cents + commission_cents) as total')->value('total'));

        app(FulfillsPaidOrder::class)->handle($order);
        $this->assertSame(2, License::where('customer_id', $customer->id)->count());
    }

    public function test_bundle_page_shows_the_real_saving(): void
    {
        $this->get(route('bundles.show', $this->bundle()))->assertSee('You save $20')->assertSee('Alpha')->assertSee('Beta');
    }

    public function test_bundle_disappears_when_it_saves_nothing_or_a_script_is_hidden(): void
    {
        $bundle = $this->bundle();
        Product::where('title', 'Beta')->update(['status' => 'hidden']);
        $this->get(route('bundles.show', $bundle))->assertNotFound();

        Product::where('title', 'Beta')->update(['status' => 'live']);
        Product::where('title', 'Alpha')->update(['sale_price_cents' => 3000]);
        $this->get(route('bundles.show', $bundle))->assertNotFound();
        $this->get(route('bundles.index'))->assertDontSee('Starter pack');
    }

    public function test_admin_account_is_told_to_use_a_customer_account(): void
    {
        $bundle = $this->bundle();

        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('bundles.checkout', $bundle))
            ->assertForbidden()->assertSee(route('bundles.checkout', $bundle, false));
    }

    public function test_admin_saves_a_bundle_and_cannot_price_it_above_its_scripts(): void
    {
        Storage::fake('local');
        $ids = [$this->product('Alpha', 5500)->id, $this->product('Beta', 1500)->id];
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->post(route('admin.bundles.store'), ['title' => 'Pack', 'price' => 70, 'products' => $ids])->assertSessionHasErrors('price');
        $this->post(route('admin.bundles.store'), ['title' => 'Pack', 'price' => 49, 'products' => [$ids[0]]])->assertSessionHasErrors('products');
        $this->post(route('admin.bundles.store'), ['title' => 'Pack', 'price' => 49, 'products' => $ids, 'is_live' => 1])->assertSessionHasNoErrors();

        $bundle = Bundle::sole();
        $this->assertTrue($bundle->isAvailable());
        $this->get(route('admin.bundles.edit', $bundle))->assertSee('Edit Pack');
        $this->get(route('seo.llms'))->assertSee('$21 less than buying them separately');
        $this->get(route('seo.sitemap'))->assertSee(route('bundles.show', $bundle));
    }
}
