<?php

namespace Tests\Feature;

use App\Http\Controllers\Webhooks\FulfillsPaidOrder;
use App\Models\AffiliateCommission;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AffiliateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Notification::fake();
        Http::preventStrayRequests();
        Http::fake(['https://api.paystack.co/transaction/initialize' => Http::response([
            'status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.co/authorize/test'],
        ])]);
        config()->set('services.paystack.secret_key', 'sk_test_affiliates');
        config()->set('services.paystack.currency', 'USD');
    }

    public function test_a_referred_sale_pays_the_affiliate_from_the_authors_share_at_the_rate_set_at_checkout(): void
    {
        $product = $this->product(['affiliate_pct' => 20]);
        $affiliate = User::factory()->create(['role' => 'customer', 'affiliate_code' => 'abcd1234']);

        $this->get(route('market.show', $product).'?ref=abcd1234')->assertCookie('forge_ref', 'abcd1234');

        $this->buy($product, 'abcd1234')->assertRedirect();
        $item = OrderItem::sole();

        // 10000 price: platform keeps 30% (3000); author 70% minus affiliate 20% (2000) = 5000.
        $this->assertSame($affiliate->id, $item->affiliate_id);
        $this->assertSame(20, $item->affiliate_pct);
        $this->assertSame(2000, $item->affiliate_cents);
        $this->assertSame(3000, $item->commission_cents);
        $this->assertSame(5000, $item->author_share_cents);

        // The owner raises the rate before the payment webhook arrives: the sale keeps its 20%.
        $product->update(['affiliate_pct' => 40]);
        app(FulfillsPaidOrder::class)->handle(Order::sole());
        app(FulfillsPaidOrder::class)->handle(Order::sole()); // webhook retry

        $commission = AffiliateCommission::sole();
        $this->assertSame(20, $commission->rate_pct);
        $this->assertSame(2000, $commission->amount_cents);
        $this->assertSame('pending', $commission->status);
        $this->assertFalse($commission->isPayable());

        // A sale after the change uses the new rate.
        $this->buy($product, 'abcd1234');
        $this->assertSame(40, OrderItem::latest('id')->first()->affiliate_pct);
        $this->assertSame(4000, OrderItem::latest('id')->first()->affiliate_cents);
    }

    public function test_buyers_and_owners_cannot_earn_on_their_own_purchases_or_scripts(): void
    {
        $product = $this->product();
        $buyer = User::factory()->create(['role' => 'customer', 'affiliate_code' => 'self0001']);
        $product->author->forceFill(['affiliate_code' => 'owner001'])->save();

        $this->buy($product, 'self0001', $buyer);
        $this->buy($product, 'owner001', $buyer);

        $this->assertSame(0, OrderItem::whereNotNull('affiliate_id')->count());
        $this->assertSame(7000, OrderItem::first()->author_share_cents);
    }

    public function test_affiliates_are_skipped_when_the_owner_sets_the_rate_to_zero(): void
    {
        $product = $this->product(['affiliate_pct' => 0]);
        User::factory()->create(['role' => 'customer', 'affiliate_code' => 'abcd1234']);

        $this->buy($product, 'abcd1234');

        $this->assertNull(OrderItem::sole()->affiliate_id);
    }

    public function test_studio_original_commissions_come_out_of_the_studio_share(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'commission_pct' => 70]);
        $product = $this->product(['author_id' => $admin->id, 'is_studio_original' => true, 'affiliate_pct' => 25]);
        User::factory()->create(['role' => 'customer', 'affiliate_code' => 'abcd1234']);

        $this->buy($product, 'abcd1234');
        $item = OrderItem::sole();

        $this->assertSame(2500, $item->affiliate_cents);
        $this->assertSame(7500, $item->commission_cents);
        $this->assertSame(0, $item->author_share_cents);
    }

    public function test_authors_can_change_their_rate_but_not_above_their_own_share(): void
    {
        $product = $this->product();
        $author = $product->author;
        $form = ['title' => 'Nimbus', 'price_cents' => 10000];

        $this->actingAs($author)->put(route('author.products.update', $product), $form + ['affiliate_pct' => 35])
            ->assertSessionHasNoErrors();
        $this->assertSame(35, $product->fresh()->affiliate_pct);

        $this->actingAs($author)->put(route('author.products.update', $product), $form + ['affiliate_pct' => 71])
            ->assertSessionHasErrors('affiliate_pct');
        $this->assertSame(35, $product->fresh()->affiliate_pct);

        $this->actingAs($author)->put(route('author.products.update', $product), $form)->assertSessionHasNoErrors();
        $this->assertSame(35, $product->fresh()->affiliate_pct);
    }

    public function test_new_scripts_default_to_twenty_percent(): void
    {
        $author = User::factory()->create(['role' => 'author', 'commission_pct' => 70]);

        $this->actingAs($author)->post(route('author.products.store'), ['title' => 'New Script', 'price_cents' => 2900]);

        $this->assertSame(20, Product::sole()->affiliate_pct);
    }

    public function test_refunds_reverse_commissions_and_admins_pay_only_after_the_refund_window(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->product();
        User::factory()->create(['role' => 'customer', 'affiliate_code' => 'abcd1234']);

        $this->buy($product, 'abcd1234');
        $this->buy($product, 'abcd1234');
        [$first, $second] = Order::orderBy('id')->get()->all();
        app(FulfillsPaidOrder::class)->handle($first);
        app(FulfillsPaidOrder::class)->handle($second);
        $first->update(['gateway_reference' => null]);
        $commission = AffiliateCommission::where('order_id', $second->id)->sole();

        $this->actingAs($admin)->post(route('admin.affiliates.paid', $commission))->assertSessionHasErrors('commission');
        $this->assertSame('pending', $commission->fresh()->status);

        $this->travel(15)->days();
        $this->actingAs($admin)->get(route('admin.affiliates.index'))->assertOk()->assertSee('$20.00');
        $this->actingAs($admin)->post(route('admin.affiliates.paid', $commission))->assertSessionHasNoErrors();
        $this->assertSame('paid', $commission->fresh()->status);

        $this->actingAs($admin)->post(route('admin.orders.refund', $first));
        $this->assertSame('reversed', AffiliateCommission::where('order_id', $first->id)->sole()->status);
    }

    public function test_affiliate_dashboard_shows_links_and_saves_payout_details(): void
    {
        $product = $this->product(['title' => 'Promotable Script']);
        $customer = User::factory()->create(['role' => 'customer']);

        $this->actingAs($customer)->get(route('account.affiliate.index'))
            ->assertOk()->assertSee('Promotable Script')->assertSee('?ref=', false);
        $this->assertNotNull($customer->fresh()->affiliate_code);

        $this->actingAs($customer)->post(route('account.affiliate.payout-details'), ['affiliate_payout_details' => 'GTBank 0123456789 Ada Obi'])
            ->assertSessionHasNoErrors();
        $this->assertSame('GTBank 0123456789 Ada Obi', $customer->fresh()->affiliate_payout_details);

        $author = User::factory()->create(['role' => 'author']);
        $this->actingAs($author)->get(route('author.affiliate.index'))->assertOk()->assertSee('Promotable Script');
        $this->actingAs($customer)->get(route('market.show', $product))->assertOk()->assertSee('Earn 20% by sharing');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function product(array $overrides = []): Product
    {
        $product = Product::create($overrides + [
            'author_id' => User::factory()->create(['role' => 'author', 'commission_pct' => 70])->id,
            'title' => 'Nimbus', 'slug' => 'nimbus-'.uniqid(), 'price_cents' => 10000, 'status' => 'live', 'current_version' => '1.0.0',
        ]);
        Storage::disk('local')->put($product->downloadPath(), 'private release');

        return $product;
    }

    private function buy(Product $product, string $refCode, ?User $buyer = null): TestResponse
    {
        return $this->actingAs($buyer ?? User::factory()->create(['role' => 'customer']))
            ->withCookie('forge_ref', $refCode)
            ->post(route('checkout.store', $product), ['license_type' => 'regular', 'gateway' => 'paystack']);
    }
}
