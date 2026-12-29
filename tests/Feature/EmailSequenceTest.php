<?php

namespace Tests\Feature;

use App\Models\EmailStep;
use App\Models\Lead;
use App\Models\License;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\SequenceEmail;
use App\Services\Leads\SequenceSender;
use App\Support\LeadOffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EmailSequenceTest extends TestCase
{
    use RefreshDatabase;

    private function enable(string $key): void
    {
        Notification::fake();
        Setting::put('postal_address', '1 Market Road, Lagos');
        LeadOffer::forget();
        EmailStep::where('key', $key)->update(['is_enabled' => true]);
    }

    private function send(): int
    {
        return app(SequenceSender::class)->sendDue();
    }

    private function product(string $title = 'Nimbus'): Product
    {
        return Product::create([
            'author_id' => User::factory()->create(['role' => 'author'])->id, 'title' => $title, 'slug' => strtolower($title),
            'price_cents' => 2000, 'status' => 'live',
        ]);
    }

    private function order(Product $product, array $attributes, ?User $customer = null): Order
    {
        $order = new Order(['customer_id' => ($customer ?? User::factory()->create(['role' => 'customer', 'name' => 'Ada Obi']))->id, 'type' => 'product', 'total_cents' => 2000]);
        $order->forceFill($attributes)->save();
        $order->items()->create(['product_id' => $product->id, 'description' => $product->title]);

        return $order;
    }

    private function lead(array $attributes = []): Lead
    {
        return Lead::create($attributes + ['email' => 'ada@example.com', 'name' => 'Ada Obi', 'origin' => 'offer', 'confirmed_at' => now()->subHours(25)]);
    }

    public function test_nothing_is_sent_while_emails_are_off(): void
    {
        $this->enable('none');
        $this->lead();

        $this->assertSame(0, $this->send());
        Notification::assertNothingSent();
    }

    public function test_welcome_email_goes_once_to_confirmed_subscribers_only(): void
    {
        $this->enable('welcome-1');
        $this->lead();
        $this->lead(['email' => 'unconfirmed@example.com', 'confirmed_at' => null]);
        $this->lead(['email' => 'left@example.com', 'unsubscribed_at' => now()]);
        $this->lead(['email' => 'too-soon@example.com', 'confirmed_at' => now()->subHours(2)]);
        $this->lead(['email' => 'long-ago@example.com', 'confirmed_at' => now()->subDays(30)]);

        $this->assertSame(1, $this->send());
        $this->travel(25)->hours();
        $this->assertSame(1, $this->send(), 'Only the subscriber who has now become due.');

        Notification::assertSentOnDemand(SequenceEmail::class, fn ($mail) => $mail->email === 'ada@example.com' && $mail->values['name'] === 'Ada');
        Notification::assertSentOnDemandTimes(SequenceEmail::class, 2);
    }

    public function test_nobody_gets_two_emails_in_a_day(): void
    {
        $this->enable('welcome-1');
        EmailStep::where('key', 'welcome-2')->update(['is_enabled' => true, 'delay_hours' => 24]);
        $this->lead();

        $this->assertSame(1, $this->send());
        $this->assertSame(0, $this->send());

        $this->travel(25)->hours();
        $this->assertSame(1, $this->send());
    }

    public function test_unfinished_checkout_is_followed_up_unless_the_buyer_came_back(): void
    {
        $this->enable('abandoned-1');
        $product = $this->product();
        $left = $this->order($product, ['status' => 'expired', 'created_at' => now()->subHours(30)]);
        $returned = $this->order($product, ['status' => 'pending', 'created_at' => now()->subHours(30)]);
        $this->order($product, ['status' => 'paid', 'paid_at' => now()->subHours(29), 'created_at' => now()->subHours(29)], $returned->customer);

        $this->assertSame(1, $this->send());

        Notification::assertSentOnDemand(SequenceEmail::class, fn ($mail) => $mail->email === $left->customer->email && $mail->url === route('market.show', $product));
    }

    public function test_next_script_email_never_suggests_something_they_own(): void
    {
        $this->enable('upsell-1');
        $order = $this->order($this->product(), ['status' => 'paid', 'paid_at' => now()->subDays(15)]);
        $owned = $this->product('Owned');
        License::create(['product_id' => $owned->id, 'customer_id' => $order->customer_id, 'license_key' => 'K-1', 'license_type' => 'regular', 'status' => 'active']);
        $this->assertSame(0, $this->send());

        $this->product('Fresh');
        $this->assertSame(1, $this->send());

        Notification::assertSentOnDemand(SequenceEmail::class, fn ($mail) => $mail->values['suggestion'] === 'Fresh');
    }

    public function test_refunded_orders_get_no_follow_up(): void
    {
        $this->enable('post-purchase-1');
        $this->order($this->product(), ['status' => 'refunded', 'paid_at' => now()->subDays(4)]);

        $this->assertSame(0, $this->send());
    }

    public function test_email_has_tracking_address_and_one_click_unsubscribe(): void
    {
        $this->enable('abandoned-1');
        $mail = new SequenceEmail('abandoned-1', 'ada@example.com', ['name' => 'Ada', 'product' => 'Nimbus <b>'], 'https://shop.example/market/nimbus');

        $message = $mail->toMail(new AnonymousNotifiable);
        $html = (string) $message->render();

        $this->assertSame('Did something go wrong with your Nimbus <b> order?', $message->subject);
        $this->assertStringContainsString('utm_campaign=abandoned-1', $message->actionUrl);
        $this->assertStringContainsString('1 Market Road, Lagos', $html);
        $this->assertStringContainsString('/unsubscribe?email=ada%40example.com', $html);
        $this->assertStringNotContainsString('Nimbus <b>', $html);
        $this->assertStringNotContainsString('{', $message->subject);
    }

    public function test_queued_email_is_dropped_after_unsubscribing(): void
    {
        $this->lead(['unsubscribed_at' => now()]);

        $this->assertFalse((new SequenceEmail('welcome-1', 'ada@example.com', [], '/'))->shouldSend(new AnonymousNotifiable, 'mail'));
    }

    public function test_admin_needs_a_postal_address_before_switching_an_email_on(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $step = EmailStep::where('key', 'welcome-1')->sole();
        $form = ['subject' => 'Hello', 'body' => 'Hi {name},', 'button' => 'Go', 'delay_hours' => 5, 'is_enabled' => 1];
        $this->actingAs($admin);

        $this->put(route('admin.emails.steps.update', $step), $form)->assertSessionHasErrors('is_enabled');
        $this->assertFalse($step->refresh()->is_enabled);

        $this->put(route('admin.emails.offer'), ['postal_address' => '1 Market Road, Lagos'])->assertSessionHasNoErrors();
        $this->put(route('admin.emails.steps.update', $step), $form)->assertSessionHasNoErrors();
        $this->assertTrue($step->refresh()->is_enabled);
        $this->get(route('admin.emails.index'))->assertSee('Hello');
    }

    public function test_test_email_goes_only_to_the_admin(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->lead();

        $this->actingAs($admin)->post(route('admin.emails.steps.test', EmailStep::first()));

        Notification::assertSentOnDemandTimes(SequenceEmail::class, 1);
        Notification::assertSentOnDemand(SequenceEmail::class, fn ($mail, $channels, $to) => $to->routes['mail'] === $admin->email);
    }
}
