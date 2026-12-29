<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\ServiceRequest;
use App\Models\Setting;
use App\Models\User;
use App\Models\Visit;
use App\Support\Analytics;
use App\Support\TrafficSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TrafficTrackingTest extends TestCase
{
    use RefreshDatabase;

    private function product(): Product
    {
        return Product::create([
            'author_id' => User::factory()->create(['role' => 'author'])->id, 'title' => 'Nimbus', 'slug' => 'nimbus',
            'price_cents' => 2000, 'status' => 'live', 'current_version' => '1.0.0',
        ]);
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function arrivals(): array
    {
        return [
            'campaign link' => ['/?utm_source=YouTube&utm_medium=video&utm_campaign=demo', '', 'youtube', 'video'],
            'campaign beats referrer' => ['/?utm_source=newsletter', 'https://www.google.com/', 'newsletter', 'campaign'],
            'chatgpt tagged link' => ['/?utm_source=chatgpt.com', '', 'chatgpt', 'ai'],
            'google ad' => ['/?gclid=abc', 'https://www.google.com/', 'google', 'cpc'],
            'country google search' => ['/', 'https://www.google.com.ng/', 'google', 'organic'],
            'gemini is not google search' => ['/', 'https://gemini.google.com/app', 'gemini', 'ai'],
            'youtube mobile' => ['/', 'https://m.youtube.com/watch?v=1', 'youtube', 'video'],
            'other site' => ['/', 'https://www.blog.example/post', 'blog.example', 'referral'],
            'lookalike domain' => ['/', 'https://notyoutube.com/', 'notyoutube.com', 'referral'],
            'payment page' => ['/', 'https://checkout.stripe.com/pay', 'direct', 'none'],
            'unknown ref code' => ['/?ref=producthunt', '', 'producthunt', 'referral'],
            'nothing' => ['/', '', 'direct', 'none'],
            'array input' => ['/?utm_source[]=x', '', 'direct', 'none'],
        ];
    }

    #[DataProvider('arrivals')]
    public function test_visit_source_is_recognised(string $url, string $referrer, string $source, string $medium): void
    {
        $this->get($url, array_filter(['Referer' => $referrer]));

        $this->assertDatabaseCount('visits', 1);
        $this->assertDatabaseHas('visits', ['source' => $source, 'medium' => $medium]);
    }

    public function test_affiliate_link_is_recorded_as_affiliate_traffic(): void
    {
        User::factory()->create()->forceFill(['affiliate_code' => 'abcd1234'])->save();

        $this->get('/?ref=abcd1234');

        $this->assertDatabaseHas('visits', ['source' => 'affiliate', 'campaign' => 'abcd1234']);
    }

    public function test_one_session_is_one_visit_until_a_new_campaign_arrives(): void
    {
        $this->get('/?utm_source=youtube');
        $this->get('/market', ['Referer' => 'https://www.google.com/']);
        $this->get('/?utm_source=youtube');
        $this->assertDatabaseCount('visits', 1);

        $this->get('/?utm_source=newsletter');
        $this->assertSame(['youtube', 'newsletter'], Visit::orderBy('id')->pluck('source')->all());
    }

    public function test_bots_admins_and_missing_pages_are_not_counted(): void
    {
        $this->get('/', ['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1)']);
        $this->get('/market/nope');
        $this->get('/sitemap.xml');
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/');

        $this->assertDatabaseCount('visits', 0);
    }

    public function test_product_and_checkout_steps_are_marked_on_the_visit(): void
    {
        $product = $this->product();

        $this->get(route('market.show', $product));
        $visit = Visit::sole();
        $this->assertNotNull($visit->product_viewed_at);
        $this->assertNull($visit->checkout_started_at);

        $this->get(route('checkout.create', $product));
        $this->assertNotNull($visit->refresh()->checkout_started_at);
    }

    public function test_order_keeps_the_source_that_brought_the_buyer(): void
    {
        Storage::fake('local');
        config(['services.bachs.secret_key' => 'sk_sandbox_x', 'services.bachs.currency' => 'USD']);
        Http::fake(['*' => Http::response(['checkout_id' => 'cs_1', 'checkout_url' => 'https://pay.example/1'])]);
        $product = $this->product();
        Storage::disk('local')->put($product->downloadPath(), 'zip');

        $this->actingAs(User::factory()->create(['role' => 'customer']))
            ->get(route('market.show', $product).'?utm_source=youtube&utm_medium=video&utm_campaign=channel-a&utm_content=demo-1');
        $this->post(route('checkout.store', $product), ['license_type' => 'regular', 'gateway' => 'bachs'])
            ->assertRedirect('https://pay.example/1');

        $this->assertDatabaseHas('orders', [
            'visit_id' => Visit::sole()->id, 'traffic_source' => 'youtube', 'traffic_medium' => 'video',
            'traffic_campaign' => 'channel-a', 'traffic_content' => 'demo-1',
        ]);
    }

    public function test_sign_up_keeps_its_source_and_is_reported_to_analytics(): void
    {
        Setting::put(Analytics::SETTING, 'G-AB12CD34EF');
        Analytics::forget();
        $this->get('/?utm_source=youtube');

        $this->followingRedirects()->post(route('register'), [
            'name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'long-password', 'intended_role' => 'customer', 'terms' => '1',
        ])->assertSee('gtag(\'event\', "sign_up"', false);

        $this->assertDatabaseHas('users', ['email' => 'ada@example.com', 'traffic_source' => 'youtube']);
    }

    public function test_signed_in_customer_can_send_an_enquiry_without_retyping_contact_details(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $this->actingAs($customer)->get('/hire-us?utm_source=youtube');

        $this->post(route('hire-us.store'), ['project_type' => 'custom_build', 'message' => 'Build me an app'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('service_requests', ['contact_email' => $customer->email, 'traffic_source' => 'youtube']);
    }

    public function test_guest_enquiry_still_needs_contact_details(): void
    {
        $this->post(route('hire-us.store'), ['project_type' => 'custom_build', 'message' => 'Build me an app'])
            ->assertSessionHasErrors(['contact_name', 'contact_email']);

        $this->assertSame(0, ServiceRequest::count());
    }

    public function test_source_is_only_remembered_after_consent(): void
    {
        $this->get('/?utm_source=youtube')->assertCookieMissing(TrafficSource::SOURCE_COOKIE);

        $this->withUnencryptedCookie(TrafficSource::CONSENT_COOKIE, 'granted')->get('/market')
            ->assertCookie(TrafficSource::SOURCE_COOKIE);
    }

    public function test_withdrawing_consent_forgets_the_source(): void
    {
        $this->withUnencryptedCookie(TrafficSource::CONSENT_COOKIE, 'denied')
            ->withCookie(TrafficSource::SOURCE_COOKIE, json_encode(['source' => 'youtube', 'medium' => 'video']))
            ->get('/')->assertCookieExpired(TrafficSource::SOURCE_COOKIE);
    }

    public function test_returning_visitor_keeps_the_remembered_source(): void
    {
        $this->withCookie(TrafficSource::SOURCE_COOKIE, json_encode(['source' => 'youtube', 'medium' => 'video', 'campaign' => 'channel-a']))->get('/');

        $this->assertDatabaseHas('visits', ['source' => 'youtube', 'medium' => 'video', 'campaign' => 'channel-a']);
    }

    public function test_analytics_storage_follows_the_cookie_choice(): void
    {
        Setting::put(Analytics::SETTING, 'G-AB12CD34EF');
        Analytics::forget();

        $this->get('/')->assertSee('analytics_storage: "denied"', false);
        $this->withUnencryptedCookie(TrafficSource::CONSENT_COOKIE, 'granted')->get('/')
            ->assertSee('analytics_storage: "granted"', false);
    }

    public function test_growth_dashboard_totals_sources_and_target(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'created_at' => now()->subYear()]);
        foreach (range(1, 4) as $ignored) {
            Visit::create(['source' => 'youtube', 'medium' => 'video']);
        }
        $order = ['customer_id' => $customer->id, 'type' => 'product', 'subtotal_cents' => 5000, 'total_cents' => 5000, 'traffic_source' => 'youtube', 'traffic_medium' => 'video'];
        Order::create($order + ['status' => 'paid', 'paid_at' => now()]);
        Order::create($order + ['status' => 'pending']);
        Order::create($order + ['status' => 'paid', 'paid_at' => now()->subDays(60)]);

        $response = $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.growth.index', ['order_value' => 50, 'conversion' => 2]));

        $response->assertViewHas('sources', fn ($rows) => $rows->all() === [
            ['label' => 'youtube / video', 'visits' => 4, 'leads' => 0, 'orders' => 1, 'revenue_cents' => 5000],
        ]);
        $response->assertViewHas('targets', [
            ['revenue' => 5000, 'orders' => 100, 'visits' => 5000],
            ['revenue' => 10000, 'orders' => 200, 'visits' => 10000],
        ]);
    }

    public function test_target_starts_from_the_typical_price_before_any_sales(): void
    {
        foreach ([2000, 5500, 75000] as $cents) {
            Product::create(['author_id' => User::factory()->create(['role' => 'author'])->id, 'title' => 'P'.$cents, 'slug' => 'p'.$cents, 'price_cents' => $cents, 'status' => 'live']);
        }

        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.growth.index'))
            ->assertViewHas('orderValue', 55.0)->assertViewHas('conversion', 1.0);
    }

    public function test_growth_dashboard_is_admin_only(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'customer']))->get(route('admin.growth.index'))->assertForbidden();
    }

    public function test_admin_can_paste_the_bing_tag(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->put(route('admin.settings.update'), ['bing_site_verification' => '<meta name="msvalidate.01" content="0123456789ABCDEF0123456789ABCDEF" />'])
            ->assertSessionHasNoErrors();
        auth()->logout();

        $this->get('/')->assertSee('<meta name="msvalidate.01" content="0123456789ABCDEF0123456789ABCDEF">', false);
    }
}
