<?php

namespace Tests\Feature;

use App\Models\License;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Notifications\PaymentNotCompleted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class BachsGatewayTest extends TestCase
{
    use RefreshDatabase;

    private string $sessionStatus = 'open';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Notification::fake();
        config()->set('services.bachs.secret_key', 'sk_sandbox_test');
        config()->set('services.bachs.webhook_secret', 'whsec_test');

        Http::preventStrayRequests();
        Http::fake([
            'https://sandbox-api.bachs.io/v1/checkout-sessions' => Http::response([
                'checkout_id' => 'chk_test123', 'checkout_url' => 'https://checkout.bachs.io/c/tok', 'status' => 'open',
            ], 201),
            'https://sandbox-api.bachs.io/v1/checkout-sessions/chk_test123' => fn () => Http::response([
                'checkout_id' => 'chk_test123', 'status' => $this->sessionStatus,
            ]),
        ]);
    }

    public function test_checkout_creates_a_usd_bachs_session_for_the_order_total(): void
    {
        $product = $this->product(['installation_fee_cents' => 2500]);

        $this->buy($product, ['installation' => '1'])->assertRedirect('https://checkout.bachs.io/c/tok');

        $order = Order::sole();
        $this->assertSame('bachs', $order->payment_gateway);
        $this->assertSame('chk_test123', $order->gateway_reference);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://sandbox-api.bachs.io/v1/checkout-sessions'
            && $r->hasHeader('Authorization', 'Bearer sk_sandbox_test')
            && $r['pricing'] === ['currency' => 'USD', 'amount' => '125.00']
            && $r['billing_currency'] === 'USD'
            && ! isset($r['payment_method_types'])
            && $r['success_url'] === route('checkout.success', $order));
    }

    public function test_payment_methods_can_be_limited_to_dollar_options(): void
    {
        config()->set('services.bachs.payment_methods', 'USD_CARD, CRYPTO');

        $this->buy($this->product());

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1/checkout-sessions')
            && $r['payment_method_types'] === ['USD_CARD', 'CRYPTO']);
    }

    public function test_a_signed_webhook_fulfils_the_order_only_once_bachs_confirms_the_checkout(): void
    {
        $this->buy($this->product());
        $order = Order::sole();

        $this->webhook(['type' => 'collection.succeeded', 'data' => ['checkout_id' => 'chk_test123']])->assertOk();
        $this->assertSame('pending', $order->fresh()->status);

        $this->sessionStatus = 'completed';
        $this->webhook(['type' => 'collection.succeeded', 'data' => ['checkout_id' => 'chk_test123']])->assertOk();
        $this->webhook(['type' => 'checkout.completed', 'data' => ['checkout_id' => 'chk_test123']])->assertOk();

        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame(1, License::count());
    }

    public function test_webhooks_with_a_bad_or_stale_signature_are_rejected(): void
    {
        $this->buy($this->product());
        $this->sessionStatus = 'completed';
        $body = json_encode(['type' => 'collection.succeeded', 'data' => ['checkout_id' => 'chk_test123']]);

        $this->call('POST', route('webhooks.bachs'), [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_X_BACHS_SIGNATURE_V2' => 't='.time().',v1='.str_repeat('0', 64)], $body)->assertStatus(400);

        $old = time() - 600;
        $this->call('POST', route('webhooks.bachs'), [], [], [], ['CONTENT_TYPE' => 'application/json',
            'HTTP_X_BACHS_SIGNATURE_V2' => 't='.$old.',v1='.hash_hmac('sha256', $old.'.'.$body, 'whsec_test')], $body)->assertStatus(400);

        $this->assertSame('pending', Order::sole()->status);
    }

    public function test_the_success_page_confirms_a_completed_checkout_if_the_webhook_is_late(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $this->buy($this->product(), [], $customer);
        $this->sessionStatus = 'completed';

        $this->actingAs($customer)->get(route('checkout.success', Order::sole()).'?checkout_id=chk_test123')->assertOk();

        $this->assertSame('paid', Order::sole()->status);
    }

    public function test_failed_underpaid_and_expired_payments_are_recorded_and_the_buyer_is_told_once(): void
    {
        $this->buy($this->product());
        $order = Order::sole();

        $this->webhook(['type' => 'collection.failed', 'data' => ['checkout_id' => 'chk_test123']])->assertOk();
        $this->webhook(['type' => 'collection.failed', 'data' => ['checkout_id' => 'chk_test123']])->assertOk();
        $this->assertSame('failed', $order->fresh()->status);
        Notification::assertSentToTimes($order->customer, PaymentNotCompleted::class, 1);

        $this->webhook(['type' => 'collection.underpaid', 'data' => ['checkout_id' => 'chk_test123']])->assertOk();
        $this->assertSame('underpaid', $order->fresh()->status);

        // An underpaid crypto checkout is not overwritten by expiry.
        $this->webhook(['type' => 'checkout.expired', 'data' => ['checkout_id' => 'chk_test123']])->assertOk();
        $this->assertSame('underpaid', $order->fresh()->status);
        $this->assertSame(0, License::count());
    }

    public function test_a_successful_retry_after_a_failed_attempt_still_fulfils(): void
    {
        $this->buy($this->product());
        $this->webhook(['type' => 'collection.failed', 'data' => ['checkout_id' => 'chk_test123']]);

        $this->sessionStatus = 'completed';
        $this->webhook(['type' => 'collection.succeeded', 'data' => ['checkout_id' => 'chk_test123']]);

        $this->assertSame('paid', Order::sole()->status);
        $this->assertSame(1, License::count());
    }

    public function test_an_abandoned_checkout_expires_and_a_bachs_refund_marks_the_order_refunded(): void
    {
        $this->buy($this->product());
        $this->webhook(['type' => 'checkout.expired', 'data' => ['checkout_id' => 'chk_test123']]);
        $this->assertSame('expired', Order::sole()->status);
        Notification::assertSentTo(Order::sole()->customer, PaymentNotCompleted::class, fn ($n) => $n->reason === 'expired');

        Order::sole()->update(['status' => 'paid']);
        $this->webhook(['id' => 'evt_1', 'type' => 'refund.paid', 'data' => ['checkout_id' => 'chk_test123']])->assertOk();
        $this->assertSame('refunded', Order::sole()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.refunded', 'subject_id' => Order::sole()->id]);
    }

    public function test_bachs_is_offered_at_checkout_when_configured(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'customer']))->get(route('checkout.create', $this->product()))
            ->assertOk()->assertSee('value="bachs"', false)->assertSee('crypto');
    }

    public function test_payment_webhooks_are_accepted_with_the_csrf_check_switched_on(): void
    {
        $this->buy($this->product());
        auth()->logout();

        // The real CSRF middleware skips itself in tests; this copy does not, like production.
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });

        $this->sessionStatus = 'completed';

        $this->webhook(['type' => 'collection.succeeded', 'data' => ['checkout_id' => 'chk_test123']])->assertOk();
        $this->assertSame('paid', Order::sole()->fresh()->status);

        foreach (['webhooks.stripe', 'webhooks.paystack'] as $name) {
            $this->assertNotSame(419, $this->call('POST', route($name), [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')->getStatusCode(), $name);
        }

        // Ordinary forms are still protected.
        $this->post(route('login'), ['email' => 'a@b.test', 'password' => 'x'])->assertStatus(419);
    }

    public function test_reconcile_command_fulfils_orders_paid_while_webhooks_were_missed(): void
    {
        $this->buy($this->product());
        $order = Order::sole();

        $this->artisan('orders:reconcile-bachs')->expectsOutputToContain('0 fulfilled')->assertSuccessful();
        $this->assertSame('pending', $order->fresh()->status);

        $this->sessionStatus = 'completed';
        $this->artisan('orders:reconcile-bachs')->expectsOutputToContain('1 fulfilled')->assertSuccessful();
        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame(1, License::count());

        $this->artisan('orders:reconcile-bachs')->expectsOutputToContain('Checked 0 unpaid')->assertSuccessful();
        $this->assertSame(1, License::count());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function webhook(array $payload): TestResponse
    {
        $body = json_encode($payload);
        $ts = time();

        return $this->call('POST', route('webhooks.bachs'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_BACHS_SIGNATURE_V2' => 't='.$ts.',v1='.hash_hmac('sha256', $ts.'.'.$body, 'whsec_test'),
        ], $body);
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

    /**
     * @param  array<string, mixed>  $extra
     */
    private function buy(Product $product, array $extra = [], ?User $buyer = null): TestResponse
    {
        return $this->actingAs($buyer ?? User::factory()->create(['role' => 'customer']))
            ->post(route('checkout.store', $product), $extra + ['license_type' => 'regular', 'gateway' => 'bachs']);
    }
}
