<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\BuyerNeeds;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BuyerJourneyTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $attributes = []): Product
    {
        return Product::create($attributes + [
            'author_id' => User::factory()->create(['role' => 'author'])->id,
            'title' => 'SwiftDesk', 'slug' => 'swiftdesk', 'price_cents' => 8500, 'status' => 'live',
        ]);
    }

    /**
     * @return array<string, array{?string, ?array{email: string, password: string}}>
     */
    public static function demoLogins(): array
    {
        return [
            'labels' => ['Email: demo@swiftdesk.demo · Password: demo1234', ['email' => 'demo@swiftdesk.demo', 'password' => 'demo1234']],
            'env lines' => ["DEMO_ADMIN_EMAIL=demo@swiftcart.test\nDEMO_ADMIN_PASSWORD=demo12345", ['email' => 'demo@swiftcart.test', 'password' => 'demo12345']],
            'admin label' => ["admin:shop@example.com\r\npassword:123456789", ['email' => 'shop@example.com', 'password' => '123456789']],
            'two accounts' => ["admin@a.test password: one\nuser@a.test password: two", null],
            'a user name' => ['User: demo, password: demo', null],
            'nothing' => [null, null],
        ];
    }

    public function test_a_script_is_still_found_after_search_words_are_added_to_its_name(): void
    {
        Product::create([
            'author_id' => User::factory()->create(['role' => 'author'])->id, 'title' => 'SwiftLms: LMS Script to Sell Online Courses',
            'slug' => 'swiftlms', 'price_cents' => 2000, 'status' => 'live',
        ]);

        $this->assertSame(['Sell your courses online'], BuyerNeeds::live()->pluck('want')->all());
        $this->assertSame('SwiftLms', Product::named('SwiftLms')->sole()->shortName());
        $this->get(route('market.show', 'swiftlms'))->assertSee('<title>SwiftLms: LMS Script to Sell Online Courses |', false);
    }

    #[DataProvider('demoLogins')]
    public function test_demo_logins_are_split_however_they_were_typed(?string $typed, ?array $expected): void
    {
        $this->assertSame($expected, (new Product(['demo_credentials' => $typed]))->demoLogin());
    }

    public function test_the_demo_page_lists_live_scripts_with_a_demo(): void
    {
        $this->product(['demo_url' => 'https://demo.example.com', 'demo_credentials' => 'Email: demo@desk.test Password: demo1234']);
        $this->product(['title' => 'Logged Out', 'slug' => 'logged-out', 'demo_url' => 'https://out.example.com']);
        $this->product(['title' => 'No Demo', 'slug' => 'no-demo']);
        $this->product(['title' => 'Hidden', 'slug' => 'hidden', 'demo_url' => 'https://hidden.example.com', 'status' => 'hidden']);

        $this->get(route('demos'))->assertOk()
            ->assertSee('https://demo.example.com')->assertSee('demo1234')
            ->assertSeeInOrder(['SwiftDesk', 'Logged Out', 'This one has no demo login yet.'])
            ->assertDontSee('No Demo')->assertDontSee('hidden.example.com');
    }

    public function test_the_offer_is_shown_to_people_who_can_use_it(): void
    {
        $product = $this->product();
        $this->get('/')->assertDontSee('class="offer-bar"', false);

        $coupon = Coupon::create(['code' => 'WELCOME10', 'type' => 'percent', 'value' => 10, 'first_purchase_only' => true, 'is_advertised' => true]);

        $this->get('/')->assertSee('class="offer-bar"', false)->assertSee('WELCOME10');
        $this->get(route('market.show', $product))->assertSee('$76.50');

        $buyer = User::factory()->create(['role' => 'customer']);
        $this->actingAs($buyer)->get('/')->assertSee('WELCOME10');
        Order::create(['customer_id' => $buyer->id, 'status' => 'paid', 'total_cents' => 100]);
        $this->get('/')->assertDontSee('WELCOME10');

        auth()->logout();
        $coupon->update(['is_active' => false]);
        $this->get('/')->assertDontSee('WELCOME10');
    }

    public function test_the_deploy_adds_the_offer_and_worldwide_wording_once(): void
    {
        $old = 'Your shop. It suits Nigerian and African merchants, agencies building stores for clients, and more.';
        $product = $this->product(['is_studio_original' => true, 'description' => $old]);
        $coupon = require database_path('migrations/2026_12_31_000011_add_welcome_coupon.php');
        $wording = require database_path('migrations/2026_12_31_000012_word_listings_for_buyers_worldwide.php');

        $coupon->up();
        $coupon->up();
        $wording->up();

        $this->assertSame(['WELCOME10', '10% off', true], [Coupon::sole()->code, Coupon::sole()->label(), Coupon::sole()->first_purchase_only]);
        $this->assertStringContainsString('It suits merchants anywhere in the world, agencies', $product->refresh()->description);

        $wording->down();
        $this->assertSame($old, $product->refresh()->description);
    }

    public function test_buyers_can_ask_or_book_from_a_script_page(): void
    {
        $product = $this->product();

        $this->get(route('market.show', $product))
            ->assertSee(rawurlencode('I have a question about SwiftDesk'), false)
            ->assertSee(route('calls.create', ['script' => 'swiftdesk']), false);
    }
}
